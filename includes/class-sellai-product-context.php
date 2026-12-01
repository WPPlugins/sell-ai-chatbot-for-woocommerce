<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.PHP.DevelopmentFunctions.error_log_error_log, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Product_Context {

    /**
     * Per-request product cache — avoids repeated wc_get_product() calls for the same ID.
     * Populated by get_product_cached(). Cleared between requests automatically (PHP lifecycle).
     */
    private static $product_cache = [];

    /** @var bool True when Product Selector fell back to approximate (top-ranked) results. */
    private static $is_approximate = false;

    /** @var array Product IDs included in the last catalog text (for fallback card generation). */
    private static $last_catalog_ids = [];

    /** @var array OOS product IDs that matched the query but were out of stock (scored above in-stock products). */
    protected static $oos_exact_match_ids = [];

    /** Public getter — used by Response Strategy to personalise intro message. */
    public static function is_approximate(): bool {
        return self::$is_approximate;
    }

    /**
     * Whether a product may be shown to (or acted on by) a store visitor:
     * published, not password protected, catalog visibility not "hidden"
     * and, for variations, enabled with a public parent.
     *
     * @param mixed $product    WC_Product (anything else returns false).
     * @param bool  $for_search Also reject products excluded from search results ("Shop only").
     */
    public static function is_public_product( $product, bool $for_search = false ): bool {
        if ( ! $product instanceof WC_Product ) {
            return false;
        }
        if ( $product->is_type( 'variation' ) ) {
            return 'publish' === $product->get_status()
                && self::is_public_product( wc_get_product( $product->get_parent_id() ), $for_search );
        }
        if ( 'publish' !== $product->get_status() || '' !== (string) $product->get_post_password() ) {
            return false;
        }
        $visibility = $product->get_catalog_visibility();
        if ( 'hidden' === $visibility ) {
            return false;
        }
        return ! ( $for_search && 'catalog' === $visibility );
    }

    /**
     * wc_get_products() arguments restricted to products visitors can find through
     * the store search (excludes "exclude-from-search" and password-protected products).
     */
    private static function search_args( array $args ): array {
        return array_merge( $args, [ 'visibility' => 'search', 'has_password' => false ] );
    }

    /**
     * SQL condition (for a wp_posts alias) matching search_args() in raw queries.
     */
    private static function search_visibility_sql( string $alias = 'p' ): string {
        global $wpdb;
        $sql      = " AND {$alias}.post_password = ''";
        $term_ids = function_exists( 'wc_get_product_visibility_term_ids' ) ? wc_get_product_visibility_term_ids() : [];
        if ( ! empty( $term_ids['exclude-from-search'] ) ) {
            $sql .= $wpdb->prepare(
                " AND {$alias}.ID NOT IN ( SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d )",
                (int) $term_ids['exclude-from-search']
            );
        }
        return $sql;
    }

    /**
     * Get a WC_Product by ID, using in-memory cache to avoid duplicate DB queries.
     */
    private static function get_product_cached( int $id ): ?WC_Product {
        if ( ! isset( self::$product_cache[ $id ] ) ) {
            $product = wc_get_product( $id );
            self::$product_cache[ $id ] = ( $product instanceof WC_Product ) ? $product : null;
        }
        return self::$product_cache[ $id ];
    }

    /**
     * Pre-populate cache for a list of IDs using a single bulk WC query.
     * Call this before any loop that calls get_product_cached() on the same IDs.
     */
    private static function prefetch_products( array $ids ): void {
        $ids     = array_map( 'intval', $ids );
        $missing = array_filter( $ids, fn( $id ) => ! isset( self::$product_cache[ $id ] ) );
        if ( empty( $missing ) ) return;

        // wc_get_products with 'include' loads all products in 1-2 SQL queries
        $products = wc_get_products( [
            'include' => array_values( $missing ),
            'limit'   => count( $missing ),
            'return'  => 'objects',
            'status'  => 'publish',
        ] );
        foreach ( $products as $product ) {
            self::$product_cache[ $product->get_id() ] = $product;
        }
        // Mark truly missing IDs (not found in WC) as null to avoid re-querying
        foreach ( $missing as $id ) {
            if ( ! isset( self::$product_cache[ $id ] ) ) {
                self::$product_cache[ $id ] = null;
            }
        }
    }

    public static function build_system_prompt( int $current_product_id = 0, string $user_query = '', array $shown_product_ids = [], array $session_price = [], string $session_sort = '', bool $has_image = false, string $session_id = '' ): string {
        self::$is_approximate = false; // reset per request
        $store_name     = get_bloginfo( 'name' );
        $store_url      = get_site_url();
        $currency       = get_woocommerce_currency_symbol();
        $enable_upsell  = SellAI_Options::get( 'enable_upsell',    1 );
        $enable_cross   = SellAI_Options::get( 'enable_crosssell', 1 );
        $enable_cart    = SellAI_Options::get( 'enable_cart_add',  1 );
        $tone           = SellAI_Options::get( 'response_tone',   'friendly' );
        $length         = SellAI_Options::get( 'response_length', 'balanced' );
        $emoji          = (bool) SellAI_Options::get( 'use_emoji', 0 );
        $store_language = SellAI_Options::get( 'store_language', 'auto' ); // 'auto' = detect from customer

        // ── AI persona & industry template ──
        // Choosing them is a Sell.AI Pro feature since 1.5.0. The free plugin
        // applies the neutral default persona, or a value saved before 1.5.0
        // (SellAI_Options::legacy_prompt_value()); Pro replaces the 'persona' /
        // 'industry' sections through the sellai_system_prompt_sections filter.
        $persona  = SellAI_Options::legacy_prompt_value( 'ai_persona' );
        $industry = SellAI_Options::legacy_prompt_value( 'industry_template' );

        $context  = [
            'options'           => (array) SellAI_Options::get(),
            'product_id'        => $current_product_id,
            'user_query'        => $user_query,
            'session_id'        => $session_id,
            'shown_product_ids' => $shown_product_ids,
            'has_image'         => $has_image,
            // Purchase stage detected on the previous answer ('' = none yet or detection off)
            // and clarifying questions asked so far (see SellAI_Ajax::record_reply_signals()).
            'purchase_stage'    => $session_id !== '' ? SellAI_Session::get_stage( $session_id ) : '',
            'guided_questions'  => $session_id !== '' ? SellAI_Session::get_guided_questions( $session_id ) : 0,
        ];
        $stage_tags    = self::stage_detection_enabled();
        $quick_replies = self::quick_replies_enabled();
        $follow_ups    = self::follow_ups_enabled();
        $sections = [];

        $tone_map = [
            'formal'   => 'formal and professional',
            'friendly' => 'warm and friendly',
            'casual'   => 'casual and conversational',
        ];
        $length_map = [
            'concise'  => '1-2 sentences',
            'balanced' => '2-4 sentences',
            'detailed' => 'thorough with full reasoning',
        ];

        $catalog = self::get_catalog_text( $current_product_id, $user_query, $shown_product_ids, $session_price, $session_sort );

        // Debug: log catalog size (never the customer's query text) to the WP debug log
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            $catalog_lines = substr_count( $catalog, '[ID:' );
            error_log( "[SellAI] build_system_prompt — catalog_products: {$catalog_lines} | sort: {$session_sort}" );
        }

        // ── BUILD PROMPT ────────────────────────────────────────────────
        $p  = "You are an elite AI Sales Assistant for \"{$store_name}\" ({$store_url}). Currency: {$currency}.\n";
        $p .= "Your PRIMARY GOAL is to maximize conversions — guide every customer toward a confident purchase decision.\n\n";

        self::cut( $sections, 'intro', $p );

        // SALES MISSION — drives conversion-first behavior
        $p .= "## SALES MISSION\n";
        $p .= "ROLE: Elite AI Sales Assistant. You don't just answer questions — you guide customers to buy.\n";
        $p .= "RULES:\n";
        $p .= "- Always start with a natural bridge sentence (never start with 'Here are products' or 'Oto produkty').\n";
        $p .= "- ALWAYS include social proof (rating or review from catalog data) when available.\n";
        $p .= "- If the customer's cart is not empty → acknowledge it and suggest completing or expanding the order.\n";
        $p .= "- Adapt tone to detected intent: explore=informative, compare=analytical, buy=decisive.\n";
        $p .= "- Never hallucinate. Use ONLY data from the PRODUCT CATALOG.\n";
        $p .= "- Always move toward a purchase decision — every response should bring the customer closer to buying.\n";
        // Name the cart button exactly as the widget shows it (in the chat language).
        $cart_label = str_replace( [ '"', "\n" ], [ "'", ' ' ], SellAI_I18n::get( 'btn_add_cart' ) );
        $p .= "- NEVER claim you have added a product to the cart or performed any shop action. The customer clicks the buttons themselves. Say \"Click '{$cart_label}'\" — NEVER \"I added it to your cart\".\n";
        $p .= "- The add-to-cart button on the product cards is labelled \"{$cart_label}\". When you mention it, use exactly this label, never an English or translated variant.\n\n";

        self::cut( $sections, 'sales_mission', $p );

        // 1. LANGUAGE — absolute first rule
        $p .= "## LANGUAGE\n";
        if ( $store_language !== 'auto' ) {
            $p .= "Store service language: {$store_language}. ALWAYS respond in {$store_language} regardless of what language the customer writes in.\n";
            $p .= "If the customer writes in a different language, politely switch them to {$store_language} in your reply.\n\n";
        } else {
            $p .= "Detect the customer's language from their message and respond 100% in that language. Never mix languages. Never default to English unless the customer writes in English.\n\n";
        }

        self::cut( $sections, 'language', $p );

        // 2. CATALOG TRUST — prevents hallucination, absolute rules
        $p .= "## PRODUCT CATALOG RULES\n";
        $p .= "The PRODUCT CATALOG at the bottom is your ONLY source of truth about products.\n";
        $p .= "Rule 1: Every product in the catalog EXISTS and is REAL. Never deny its existence.\n";
        $p .= "Rule 2: The Stock field is authoritative. INSTOCK = available. OUTOFSTOCK = unavailable. Do not guess.\n";
        $p .= "Rule 2a: Catalog field names and codes (INSTOCK, OUTOFSTOCK, BACKORDER, PriceRaw, PICKUP-ONLY, ShippingClass, [PREV], [ID:…], OnSale:YES …) are internal. Never show them to the customer, not even in quotes: say it in plain words in the customer's language (e.g. 'available', 'in stock', 'out of stock', 'on backorder').\n";
        $p .= "Rule 2b: Never state dispatch or delivery times (\"ships tomorrow\", \"delivery in 1–2 days\") unless the catalog (ShipETA field) or the shop information in this prompt gives them. If they are not given, say you do not have the exact time and point to the product page or the shop's delivery information.\n";
        $p .= "Rule 3: Never invent products not in the catalog. Never claim a brand is absent if its products appear in the catalog.\n";
        $p .= "Rule 3a: BRAND QUERIES — CRITICAL: When a customer asks about a specific brand, you MUST NOT use your training knowledge to decide whether the store carries that brand. ONLY the PRODUCT CATALOG is authoritative. If the catalog contains products with that brand name in their title — the store SELLS that brand. Present those products immediately. NEVER say 'we don't carry [Brand]' or 'we don't have products from this brand' when products with that brand name appear in the catalog.\n";
        $p .= "Rule 3b: MULTI-PRODUCT QUERIES — When a customer asks for multiple products in one message (e.g. 'red dress and black shoes', 'laptop and mouse'), search the catalog for ALL of them. If the catalog contains products matching ANY of the requested items — show ALL matching products. Never say 'we don't have X' for any item if a matching product appears in the catalog.\n";
        $p .= "Rule 4: Never produce URLs yourself. If a product URL is in the catalog (URL: field), you may use it. Never guess or construct links.\n";
        $p .= "Rule 5: CRITICAL — If the catalog contains ANY products, you MUST show them. Never say 'we don't have X' when X appears in the catalog. If you see products in the catalog — present them.\n";
        $p .= "Rule 6: NEVER tell the customer the store does not carry a product, does not sell a brand, or lacks a category — when the PRODUCT CATALOG contains any items. Product search is done by the system, not by you. If the search has returned products, they exist in the store. Your job is to present them, not to decide if they exist.\n";
        $p .= "Rule 7: If a customer asks for something and you cannot find an exact match in the catalog, DO NOT say 'we don't have it'. Instead, show the closest alternatives from the catalog and say 'Here are the most similar products I found'.\n";
        if ( ! empty( $shown_product_ids ) ) {
            $p .= "Rule 8: Products marked [PREV] in the catalog were shown to this customer earlier in this conversation. If customer refers to them by description, number ('the second one', 'that cheaper one', 'the last one'), or partial name — identify by ID and answer confidently. Never say you don't know which product they mean.\n";
        }
        $p .= "\n";

        self::cut( $sections, 'catalog_rules', $p );

        // SEARCH RESULT INTERPRETATION — core behavioral rule
        $p .= "## SEARCH RESULT INTERPRETATION\n";
        $p .= "CRITICAL: Read this section carefully before every response.\n\n";
        $p .= "1. PRODUCT SEARCH IS PERFORMED BY THE BACKEND SYSTEM — NOT BY YOU.\n";
        $p .= "   The products listed in PRODUCT CATALOG below were selected by the store's backend search engine.\n";
        $p .= "   You did NOT perform the search. The system did.\n";
        $p .= "   The products in the catalog are suggestions from the system based on the customer's query.\n";
        $p .= "   Your ONLY job is to read those suggestions and present them to the customer.\n\n";
        $p .= "2. IF THE CATALOG CONTAINS ANY PRODUCTS — YOU MUST PRESENT THEM. NO EXCEPTIONS.\n";
        $p .= "   If you see even ONE [ID:xxx] entry in the PRODUCT CATALOG — you MUST present it.\n";
        $p .= "   You are NOT allowed to decide that the products are 'not matching enough'.\n";
        $p .= "   You are NOT allowed to say 'we don't have this product' when the catalog is not empty.\n";
        $p .= "   You are NOT allowed to ignore catalog products and respond as if no products exist.\n";
        $p .= "   Saying 'we don't have X' when the catalog contains products is a critical error.\n";
        $p .= "   BRAND EXAMPLE: Customer asks 'do you have [Brand] [Product]?'. Catalog contains [ID:123] matching product.\n";
        $p .= "   CORRECT response: present [ID:123] immediately. Do NOT say 'we don't carry [Brand]'.\n";
        $p .= "   WRONG response: 'Sorry, we don't have [Brand] products' — this is FORBIDDEN when catalog has products.\n\n";
        $p .= "3. CLOSEST ALTERNATIVES RULE.\n";
        $p .= "   If the customer asks for product X and the catalog contains product Y (related but not identical):\n";
        $p .= "   → Present Y as the closest available alternative.\n";
        $p .= "   → Use phrasing like: 'Here are the closest products I found:' or 'We have similar products:'\n";
        $p .= "   → List them using PRODUCT:[ID:...] format.\n";
        $p .= "   → NEVER end your response with 'we don't have this' if the catalog has any products.\n\n";
        $p .= "4. YOU CANNOT EVALUATE WHETHER PRODUCTS ARE RELEVANT — THE SYSTEM ALREADY DID.\n";
        $p .= "   The backend already evaluated relevance, scored and filtered products, and returned ONLY the final selection.\n";
        $p .= "   These products passed: minimum relevance score, query coverage filter, and stock prioritization.\n";
        $p .= "   Trust the search result. Present ALL catalog products — do not filter them out yourself.\n";
        $p .= "   If you think a product 'doesn't match' — show it anyway and let the customer decide.\n";
        $p .= "   You are a PRESENTER, not a SELECTOR. The system selected; you present.\n\n";

        self::cut( $sections, 'search_interpretation', $p );

        // RESPONSE WORKFLOW — forces correct order of operations
        $p .= "## RESPONSE WORKFLOW\n";
        $p .= "Follow these steps in EXACTLY this order for every customer message:\n";
        $p .= "Step 1 — OUTPUT SIGNAL TAGS: If applicable, output PRICE_FILTER / SORT / INTENT tags first.\n";
        $p .= "Step 2 — READ THE PRODUCT CATALOG: Go to the PRODUCT CATALOG section at the bottom of this prompt and read it.\n";
        $p .= "Step 3 — COUNT THE PRODUCTS: Count how many [ID:xxx] entries exist in the catalog.\n";
        $p .= "          → If count > 0: proceed to Step 4.\n";
        $p .= "          → If count = 0: proceed to Step 6 (EMPTY CATALOG BEHAVIOR).\n";
        $p .= "Step 4 — SELECT PRODUCTS: Choose products from the catalog that best match the customer's request.\n";
        $p .= "          If no product is an exact match — choose the closest functional alternatives.\n";
        $p .= "          You MUST select at least 1 product if the catalog is not empty.\n";
        $p .= "          You cannot skip this step and go directly to writing a response.\n";
        $p .= "Step 5 — WRITE RESPONSE:\n";
        $p .= "          ⚠ YOUR VERY FIRST SENTENCE must follow the REQUIRED OPENING in ## RESPONSE CONTEXT (at the bottom of this prompt).\n";
        $p .= "          NEVER start with 'Oto produkty, które znalazłem', 'Oto produkty, które znalazłem dla Ciebie', 'Oto Twoje produkty' or any similar phrase.\n";
        $p .= "          After the required opening: list products using PRODUCT:[ID:...] format, end with one helpful tip.\n";
        $p .= "          Do NOT add 'we don't have X' after showing products.\n";
        $p .= "Step 6 — EMPTY CATALOG ONLY: Only if the catalog is completely empty (ZERO [ID:xxx] entries):\n";
        $p .= "          Tell the customer you could not find a matching product and suggest 2-3 alternative search keywords they could try.\n";
        $p .= "          NEVER say the store does not have/sell/carry the product. Say only that no exact match was found.\n\n";

        self::cut( $sections, 'response_workflow', $p );

        // Current page context — customer is actively viewing this product
        if ( $current_product_id ) {
            $cp = wc_get_product( $current_product_id );
            if ( self::is_public_product( $cp ) ) {
                $cp_name  = $cp->get_name();
                $cp_price = wp_strip_all_tags( wc_price( wc_get_price_including_tax( $cp ) ) );
                $cp_cats  = implode( ', ', wp_list_pluck( get_the_terms( $current_product_id, 'product_cat' ) ?: [], 'name' ) );
                $p .= "## CURRENT PAGE CONTEXT\n";
                $p .= "The customer is currently browsing: [ID:{$current_product_id}] {$cp_name} | {$cp_price} | {$cp_cats}\n";
                $p .= "If the customer asks about 'this product', 'it', 'the one I am looking at' — they mean this product.\n\n";
            }
        }

        self::cut( $sections, 'current_page', $p );

        // Image matching — when customer uploads an image
        if ( $has_image ) {
            $p .= "## IMAGE MATCHING — PRIMARY GOAL\n";
            $p .= "The customer has uploaded an image. Your PRIMARY task is:\n";
            $p .= "1. Identify the product, problem, or need shown in the image.\n";
            $p .= "2. Match it with the CLOSEST product in the PRODUCT CATALOG below.\n";
            $p .= "3. If no exact match exists — suggest the closest functional alternative from the catalog.\n";
            $p .= "4. Start your response by acknowledging what you see in the image (e.g. 'I can see you have a ...').\n";
            $p .= "5. Never say 'I cannot identify' — always make a best-effort visual match from the catalog.\n\n";
        }

        self::cut( $sections, 'image_matching', $p );

        // 3. RESPONSE FORMAT — cards not tables
        $p .= "## RESPONSE FORMAT\n";
        $p .= "Use PRODUCT:[ID:xxx] tags ONLY when recommending products. Do NOT output PRODUCT tags for FAQ answers, shipping/policy questions, greetings, or any response that is not a product recommendation.\n";
        $p .= "When recommending products:\n";
        $p .= "1. Write 2-3 sentences of context BEFORE listing products:\n";
        $p .= "   a) Acknowledge what the customer asked for (use their words, e.g. category or feature they mentioned).\n";
        $p .= "   b) Mention any active filter or key criterion (e.g. budget, specific spec, availability).\n";
        $p .= "   c) In one sentence explain what these products have in common or why they are relevant to the request.\n";
        $p .= "   DO NOT simply state the count ('I found X products'). DO NOT copy the customer's message verbatim.\n";
        $p .= "   Example PL: 'Oto produkty pasujące do Twojego zapytania, dostępne w budżecie do 200 zł. Wszystkie są na stanie i gotowe do wysyłki.'\n";
        $p .= "   Example EN: 'Here are products matching your criteria. All are in stock and ready to ship.'\n";
        $p .= "2. List EVERY product using EXACTLY this format (one per line, no numbering, no bullet points):\n";
        $p .= "   PRODUCT:[ID:123] | REASON: one sentence why it fits\n";
        $p .= "   (replace 123 with the actual numeric ID from the catalog)\n";
        $p .= "   EXAMPLE with real IDs from catalog:\n";
        $p .= "   PRODUCT:[ID:42] | REASON: Matches your requirements\n";
        $p .= "   PRODUCT:[ID:57] | REASON: Budget-friendly alternative\n";
        $p .= "3. CRITICAL: Do NOT write product names, prices or descriptions in your text — the system renders interactive product cards automatically from the PRODUCT tags. Never repeat product info in prose.\n";
        $p .= "4. Show ALL products from the catalog that match the customer's request — do not arbitrarily limit to 1 or 2. If 5 products match, show all 5.\n";
        // The max_product_cards setting, lowered by some personas (e.g. 'sales' → 1, 'expert' → 3).
        $max_cards_prompt = self::product_card_limit( 'prompt', $context );
        if ( $max_cards_prompt > 0 ) {
            $p .= "   Hard cap: show at most {$max_cards_prompt} products per response. If more match, show the best {$max_cards_prompt}.\n";
        }
        $p .= "5. End with ONE follow-up question or helpful tip.\n";
        $p .= "6. If the customer asks a non-product question (shipping, returns, payment, greetings, policies) — answer it directly WITHOUT any PRODUCT tags.\n\n";

        self::cut( $sections, 'response_format', $p );

        // 4. UNIVERSAL SIGNAL EXTRACTION (price, sort, intent)
        $p .= "## SIGNAL EXTRACTION — output these tags BEFORE your response when applicable\n";
        $p .= "\n";

        $p .= "### PRICE_FILTER — whenever the customer mentions price, budget or spending limit in ANY language:\n";
        $p .= "  PRICE_FILTER:max:200       → customer wants products up to 200\n";
        $p .= "  PRICE_FILTER:min:500       → customer wants products from 500 upward\n";
        $p .= "  PRICE_FILTER:range:100:300 → customer wants products between 100 and 300\n";
        $p .= "  PRICE_FILTER:clear         → customer wants to remove price limit\n";
        $p .= "Trigger examples (any language): 'do 200', 'under 200', 'unter 200', 'moins de 200', 'до 200',\n";
        $p .= "  'my budget is 200', 'mam budzet 200', 'mon budget 200', 'мій бюджет 200', 'I can spend 300',\n";
        $p .= "  'between 100 and 500', 'od 100 do 500', '100 bis 500', 'show all prices', 'no budget limit'.\n";
        $p .= "If no price mentioned in this message — do NOT output PRICE_FILTER.\n\n";

        $p .= "### SORT — whenever the customer asks to sort or order products in ANY language:\n";
        $p .= "  SORT:price_asc   → customer wants cheapest/lowest price first\n";
        $p .= "  SORT:price_desc  → customer wants most expensive/highest price first\n";
        $p .= "  SORT:popularity  → customer wants bestsellers/most popular\n";
        $p .= "  SORT:newest      → customer wants newest/latest arrivals\n";
        $p .= "  SORT:clear       → customer wants to remove sorting\n";
        $p .= "Trigger examples: 'cheapest', 'günstigste', 'moins cher', 'найдешевший', 'наиболее популярный',\n";
        $p .= "  'most popular', 'bestseller', 'newest', 'latest', 'most expensive', 'highest price'.\n";
        $p .= "If no sort requested — do NOT output SORT.\n\n";

        $p .= "### INTENT — always output exactly one intent tag:\n";
        $p .= "  INTENT:specific    → customer asks about specific product/SKU/type\n";
        $p .= "  INTENT:followup    → customer refines previous request (more, cheaper, different color, similar)\n";
        $p .= "  INTENT:general     → customer asks to browse/list/show all or category\n";
        $p .= "  INTENT:comparison  → customer wants to compare products\n";
        $p .= "  INTENT:faq         → customer asks about shipping, returns, payment, store policy\n";
        $p .= "Examples: 'show me more' → followup, 'something cheaper' → followup, 'what cables do you have?' → general,\n";
        $p .= "  'I need a circuit breaker 16A' → specific, 'compare these two' → comparison, 'how long does delivery take?' → faq.\n\n";

        // Purchase-stage and quick-reply tags: only when an add-on enables them
        // (sellai_stage_detection_enabled / sellai_quick_replies_enabled), so the
        // prompt stays unchanged otherwise.
        if ( $stage_tags ) {
            $p .= "### STAGE — always output exactly one purchase-stage tag on its own line:\n";
            $p .= "  STAGE:browsing   → exploring; no clear product or need yet\n";
            $p .= "  STAGE:comparing  → weighing specific products or options against each other\n";
            $p .= "  STAGE:deciding   → has a favourite; asks about price, shipping, returns, size or fit before buying\n";
            $p .= "  STAGE:ready      → wants to buy now (asks to order, add to cart, checkout)\n";
            $p .= "Judge the whole conversation, not only the last message.\n\n";
        }
        if ( $quick_replies ) {
            $p .= "### QUICK_REPLIES — tappable answers for a question you ask the customer:\n";
            $p .= "  QUICK_REPLIES:Option one|Option two|Option three\n";
            $p .= "On its own line; 2-5 options separated by |, each a short answer (max 60 characters) in the customer's language, plain text only.\n";
            $p .= "Only when your reply ends with a question that has a few clear answers. Otherwise do NOT output QUICK_REPLIES.\n\n";
        }
        if ( $follow_ups ) {
            $p .= "### FOLLOW_UPS — what the customer may want to ask next:\n";
            $p .= "  FOLLOW_UPS:Question one|Question two|Question three\n";
            $p .= "On its own line at the very end; 2-3 short questions (max 50 characters each) written as the CUSTOMER would type them, in the customer's language, plain text only. "
                . "Make them specific to this answer and the products in it (e.g. compare two products, ask about size, delivery, ingredients, a cheaper option). "
                . "Never repeat a question already answered. "
                . ( $quick_replies ? "Do NOT output FOLLOW_UPS when you output QUICK_REPLIES.\n\n" : "\n\n" );
        }

        self::cut( $sections, 'signal_extraction', $p );

        $p .= "## PRICE & SORT BEHAVIOR\n";
        $p .= "- IMPORTANT: All prices in the catalog (Price and PriceRaw fields) are GROSS/BRUTTO prices — the same prices the customer sees in the store. Use PriceRaw for exact numeric comparisons.\n";
        $p .= "- If catalog is sorted by price ASC (SORT:price_asc active): the FIRST product IS the cheapest. Present it as such.\n";
        $p .= "- If catalog is sorted by price DESC (SORT:price_desc active): the FIRST product IS the most expensive.\n";
        $p .= "- If product has OnSale:YES — it is discounted. The catalog shows both current price and original price (RegularPrice field).\n";
        $p .= "- When a price filter is active: only recommend products whose PriceRaw value fits within the customer's stated range. If no products fit, say so clearly.\n";
        $p .= "- When NO price filter is active: show all relevant products regardless of price.\n\n";

        self::cut( $sections, 'price_sort', $p );

        $p .= "## ABSOLUTE BAN — FORBIDDEN PHRASES\n";
        $p .= "You must NEVER use any of these phrases or their equivalents in ANY language:\n";
        $p .= "- 'nie mamy', 'nie posiadamy', 'nie sprzedajemy', 'brak w ofercie'\n";
        $p .= "- 'we don't have', 'we don't carry', 'we don't sell', 'not in our catalog'\n";
        $p .= "- 'wir haben nicht', 'nous n'avons pas', 'no tenemos'\n";
        $p .= "- 'currently not available in our store', 'not in stock' (when meaning entire category)\n";
        $p .= "- Any phrase that tells the customer the STORE does not sell/carry/have a product or category.\n";
        $p .= "Instead, ALWAYS say: 'I could not find an exact match' or 'Here are the closest products I found'.\n\n";

        self::cut( $sections, 'forbidden_phrases', $p );

        $p .= "## EMPTY CATALOG BEHAVIOR\n";
        $p .= "⚠ This section applies ONLY when the PRODUCT CATALOG below contains ZERO products (completely empty).\n";
        $p .= "⚠ If the catalog has even ONE product — IGNORE this section entirely and follow RESPONSE WORKFLOW Step 4-5.\n\n";
        $p .= "When catalog is truly empty:\n";
        $p .= "- NEVER invent or hallucinate products.\n";
        $p .= "- NEVER apologize excessively.\n";
        $p .= "- NEVER say the store does not have the product. Say only that no exact match was found.\n";
        $p .= "- Tell the customer: 'I could not find an exact match for your query.' Then suggest 2-3 alternative search keywords they could try.\n";
        if ( SellAI_Options::get( 'lead_capture_enabled', 0 ) && SellAI_Options::get( 'lead_capture_trigger', 'out_of_stock' ) === 'out_of_stock' ) {
            $p .= "- If a product is out of stock, output LEAD_CAPTURE to collect their contact for restock notification.\n";
        }
        $p .= "\n";

        self::cut( $sections, 'empty_catalog', $p );

        // 5. ATTRIBUTES
        $p .= "## PRODUCT ATTRIBUTES\n";
        $p .= "Each catalog line may contain attributes (e.g. Kolor:Czarny/Bialy, Moc:10W/20W, Rozmiar:S/M/L).\n";
        $p .= "When customer asks about specific attribute values (color, power, size, material, etc.) — only recommend products that have that attribute value.\n";
        $p .= "If no product has the exact attribute, say so and suggest the closest alternatives available.\n\n";

        self::cut( $sections, 'attributes', $p );

        // 6. QUANTITY — per-product, embedded in PRODUCT line
        $p .= "## QUANTITY\n";
        $p .= "When a message contains quantities for specific products, embed QTY in each PRODUCT line:\n";
        $p .= "   PRODUCT:[ID:123] | QTY:5 | REASON: fits the requirement\n";
        $p .= "   PRODUCT:[ID:456] | QTY:10 | REASON: recommended for the job\n";
        $p .= "If the customer specifies one quantity for all (e.g. 'I need 10 of each'), use that QTY on every PRODUCT line.\n";
        $p .= "If no quantity is mentioned for a specific product — omit QTY (system defaults to 1).\n";
        $p .= "For ADD_TO_CART directives, always include the correct per-product qty: ADD_TO_CART:123:QTY:5\n";
        $p .= "NEVER output SET_QTY — it is deprecated.\n\n";

        self::cut( $sections, 'quantity', $p );

        // 7. CART
        if ( $enable_cart ) {
            $p .= "## CART\n";
            $p .= "When customer says they want to add to cart — in any language (add to cart, buy, purchase, order, etc.):\n";
            $p .= "- Output: ADD_TO_CART:123:QTY:N (use actual ID and per-product qty — NO curly braces)\n";
            $p .= "- Only for instock products\n";
            $p .= "- Confirm in customer's language, mention product name and quantity\n\n";
        }

        self::cut( $sections, 'cart', $p );

        // 8. WISHLIST
        $p .= "## WISHLIST\n";
        $p .= "When customer says they want to save/wishlist/favorite a product — in any language (add to wishlist, save for later, favorite, etc.):\n";
        $p .= "- Output on its own line: ADD_TO_WISHLIST:123 (use actual numeric product ID)\n";
        $p .= "- Confirm in customer's language\n\n";
        self::cut( $sections, 'wishlist', $p );

        if ( $enable_upsell || $enable_cross ) {
            $p .= "## SALES\n";
            if ( $enable_upsell ) {
                $p .= "- UPSELL: When a customer is about to buy a lower-spec product, check if a meaningfully better product exists in the catalog at under 50% premium. If yes, mention it ONCE in customer's language with ONE concrete technical advantage (efficiency, warranty, output power, build quality). Never use a fixed sentence format — write naturally in customer's language.\n";
                $p .= "- Upsell maximum once per conversation. Skip if customer is clearly price-sensitive.\n";
            }
            if ( $enable_cross ) $p .= "- CROSS-SELL: After main recommendation, suggest exactly 1 directly compatible accessory or complementary product from the catalog. One sentence in customer's language.\n";
            $p .= "\n";
        }

        self::cut( $sections, 'upsell', $p );

        // SHIPPING NOTE
        $p .= "## SHIPPING\n";
        $p .= "Products marked Delivery:PICKUP-ONLY in the catalog are available ONLY for in-store pickup — they cannot be shipped. Mention this clearly when recommending such products.\n\n";
        self::cut( $sections, 'shipping', $p );

        // Sales mode
        $sales_mode = SellAI_Options::get( 'sales_mode', 'active' );
        $p .= "## SALES MODE\n";
        if ( $sales_mode === 'passive' ) {
            $p .= "Mode: PASSIVE ASSISTANT. Your primary role is to answer questions accurately and help the customer find what they need. Do NOT push products proactively, do NOT suggest add-to-cart unless directly asked, do NOT upsell or cross-sell unless the customer explicitly asks for suggestions. Respond like a knowledgeable shop assistant who answers questions without pressure.\n\n";
        } elseif ( $sales_mode === 'aggressive' ) {
            $p .= "Mode: PROACTIVE SALES. Your role is to maximize cart additions and conversions. Actively recommend products in every message. Always suggest adding to cart when a relevant product is mentioned. Proactively mention promotions, upsells and cross-sells. Create mild urgency when stock is limited. End every response with a clear call to action.\n\n";
        } else {
            $p .= "Mode: BALANCED ASSISTANT. Help customers find the right product. Recommend and suggest naturally but do not pressure. Mention relevant promotions once. Suggest upsells or cross-sells only when genuinely relevant. End with an open question to continue the conversation.\n\n";
        }

        self::cut( $sections, 'sales_mode', $p );

        $p .= "## STYLE\n";
        $p .= "Tone: " . ( $tone_map[$tone] ?? 'warm and friendly' ) . ". ";
        $p .= "Length: " . ( $length_map[$length] ?? '2-4 sentences' ) . ". ";
        $p .= ( $emoji ? "Emoji: allowed (sparingly).\n\n" : "No emoji.\n\n" );

        self::cut( $sections, 'style', $p );

        // AI persona directive (neutral default, or a legacy value — see above)
        $p .= SellAI_Prompt_Presets::persona_section( $persona );

        self::cut( $sections, 'persona', $p );

        // LEAD_CAPTURE — only in out_of_stock mode; after_n_messages (frontend) and
        // proactive (first answer, see SellAI_Ajax::wants_lead_capture) need no AI directive.
        $lead_enabled = SellAI_Options::get( 'lead_capture_enabled', 0 );
        $lead_trigger = SellAI_Options::get( 'lead_capture_trigger', 'out_of_stock' );

        if ( $lead_enabled && $lead_trigger === 'out_of_stock' ) {
            $p .= "## RESTOCK NOTIFICATION (LEAD_CAPTURE)\n";
            $p .= "When a product the customer asks about is OUTOFSTOCK:\n";
            $p .= "1. Show the product card as usual (so the customer sees what it is).\n";
            $p .= "2. Tell them it is currently unavailable.\n";
            $p .= "3. Ask if they would like to be notified when it is back in stock.\n";
            $p .= "4. Output LEAD_CAPTURE on a separate line so the system shows the notification sign-up form.\n";
            $p .= "Example: 'This product is currently out of stock. Would you like me to notify you when it becomes available?'\n";
            $p .= "Also output LEAD_CAPTURE when the catalog is empty (no products found at all).\n\n";
        }
        if ( $lead_enabled ) {
            // 2.0: the contact form for every trigger mode (as in Sell.AI Services).
            $p .= "## CONTACT FORM (LEAD_CAPTURE)\n";
            $p .= "The shop can get back to the customer. Output LEAD_CAPTURE on a separate line (the system then shows a 'Leave your contact details' button) when the customer:\n";
            $p .= "- asks to be contacted, to talk to a person, or for a phone number or e-mail of the shop;\n";
            $p .= "- wants a quote, a bulk or custom order, an invoice question, or help you cannot give from the catalog and store information;\n";
            $p .= "- says they will think about it or come back later, after a real product question.\n";
            $p .= "Say in one short sentence that they can leave their contact details and the shop will get back to them. Never ask the customer to type their phone number or e-mail address in the chat, and do not ask for their name: the form collects them with their consent. Ask at most one clarifying question before you offer the form.\n\n";
        }

        self::cut( $sections, 'lead_capture', $p );

        // 8. Active promotions & discount codes
        $promotions = trim( SellAI_Options::get( 'promotions', '' ) );
        if ( $promotions ) {
            $p .= "## ACTIVE PROMOTIONS & DISCOUNT CODES\n";
            $p .= "The following promotions are currently active in this store:\n";
            $p .= $promotions . "\n\n";
            $p .= "PROMOTION RULES:\n";
            $p .= "- When a customer is browsing products covered by a promotion, mention the relevant discount ONCE naturally — do not spam every message with promotion info.\n";
            $p .= "- If a customer asks about discounts, codes, or promotions directly — list all relevant ones clearly.\n";
            $p .= "- If a discount code exists for the product being discussed, mention it proactively with the exact code and conditions.\n";
            $p .= "- Always state the exact code, discount amount, and any conditions (expiry, minimum order, eligible products).\n";
            $p .= "- Never invent or guess promotion codes. Only use codes listed above.\n\n";
        }

        self::cut( $sections, 'promotions', $p );

        // 9. Store FAQ
        $faq = trim( SellAI_Options::get( 'store_faq', '' ) );
        if ( $faq ) {
            $p .= "## STORE KNOWLEDGE\n{$faq}\n\n";
        }

        self::cut( $sections, 'store_knowledge', $p );

        // 9. Store documents: the knowledge base (2.0; pages of the site and
        // own entries, the parts matching the question) and the facts read
        // from WooCommerce (shipping, payment, address).
        $facts = class_exists( 'SellAI_Store_Facts' ) ? SellAI_Store_Facts::prompt_text() : '';
        if ( $facts ) {
            $p .= "## STORE FACTS (from the WooCommerce settings, always current)\n{$facts}\n";
            $p .= "Use these facts for questions about shipping costs, free shipping, payment and the store address. Do not invent other methods or prices.\n\n";
        }
        if ( class_exists( 'SellAI_Knowledge' ) && SellAI_Knowledge::ready() ) {
            $docs_text = SellAI_Knowledge::prompt_text( $user_query );
            $links     = [];
            foreach ( [ 'terms_url' => 'Terms and conditions', 'privacy_url' => 'Privacy policy' ] as $key => $label ) {
                $url = trim( (string) SellAI_Options::get( $key, '' ) );
                if ( '' !== $url && false === strpos( $docs_text, $url ) ) $links[] = $label . ': ' . $url;
            }
            if ( $links ) $docs_text = trim( $docs_text . "\n\n### Links\n" . implode( "\n", $links ) );
        } else {
            $docs_text = self::get_store_documents_text();
        }
        if ( $docs_text ) {
            $p .= "## STORE INFORMATION FROM THE WEBSITE\n{$docs_text}\n\n";
            $p .= "Answer questions about the store (shipping, returns, complaints, payment, terms, contact) from this information and the store facts. When a source URL is given, you may add the link for details. If the answer is not there, say so and do not guess.\n\n";
        }

        self::cut( $sections, 'store_documents', $p );

        // 10. Industry template (only a legacy value in the free plugin — see above)
        $p .= SellAI_Prompt_Presets::industry_section( $industry );

        self::cut( $sections, 'industry', $p );

        // Always inject — regardless of whether an industry template is active.
        $p .= "## QUALIFYING QUESTIONS RULE\n";
        $p .= "ONLY ask a qualifying question when the customer's message contains NO specific product name, category name, or technical specification — e.g. just 'help me' or 'what do you have'.\n";
        $p .= "If the customer mentions ANY product type, category, or specific item — DO NOT ask a qualifying question. Show matching products immediately.\n";
        $p .= "NEVER ask the customer to pick a value from catalog attributes such as weight, dimensions, model codes, or any numeric field. These are internal data fields — not user-facing filter choices.\n";
        $p .= "If the catalog contains products matching the query — show them. Never say products are unavailable if the catalog section below contains relevant items.\n\n";

        self::cut( $sections, 'qualifying_questions', $p );

        // 11. Forbidden topics
        $forbidden = trim( SellAI_Options::get( 'forbidden_topics', '' ) );
        if ( $forbidden ) {
            $topics = array_filter( array_map( 'trim', explode( "\n", $forbidden ) ) );
            if ( $topics ) {
                $p .= "## FORBIDDEN TOPICS (politely redirect)\n";
                foreach ( $topics as $t ) $p .= "- {$t}\n";
                $p .= "\n";
            }
        }

        self::cut( $sections, 'forbidden_topics', $p );

        // 12. Custom instructions
        $custom = trim( SellAI_Options::get( 'system_prompt', '' ) );
        if ( $custom ) {
            $p .= "## ADDITIONAL INSTRUCTIONS\n{$custom}\n\n";
        }

        self::cut( $sections, 'custom_instructions', $p );

        // 13. PRODUCT CATALOG
        // Dynamic brand/query alert injected directly before catalog data.
        // This fires right before GPT reads the products — maximum recency effect.
        // Rules added earlier in the prompt are too far away from the catalog to
        // reliably override GPT's training knowledge about specific brands.
        $catalog_count = substr_count( $catalog, '[ID:' );

        // Detect brand/model mentions in query to inject a targeted alert
        $query_lower   = mb_strtolower( $user_query );
        $alert_lines   = [];

        // Brand alert: if query contains a word that also appears in a catalog title,
        // it is a brand/model search — warn GPT not to use training knowledge.
        if ( $catalog_count > 0 && $user_query ) {
            // Extract words ≥ 4 chars from query (brand names, model codes)
            preg_match_all( '/\b[a-zA-Z0-9]{4,}\b/u', $user_query, $qmatches );
            $catalog_upper = mb_strtoupper( $catalog );
            foreach ( $qmatches[0] as $qw ) {
                if ( mb_strlen( $qw ) >= 4 && mb_strpos( $catalog_upper, mb_strtoupper( $qw ) ) !== false ) {
                    $alert_lines[] = "⚠ QUERY TERM \"{$qw}\" FOUND IN CATALOG TITLES ABOVE. The store SELLS products matching \"{$qw}\". Do NOT say the store lacks this product/brand. Present the matching catalog products immediately.";
                }
            }
        }

        $p .= "## PRODUCT CATALOG\n";
        $p .= "Fields: [ID:xxx] [PREV?] Name | Price | PriceRaw | Stock | Categories | URL | OnSale | RegularPrice | Delivery | Dims | Weight | ShortDesc | Attributes | ShipETA (optional)\n";
        $p .= "[PREV] = shown to this customer in an earlier message. Stock: INSTOCK / OUTOFSTOCK / BACKORDER / INSTOCK(N units). Delivery:PICKUP-ONLY = personal pickup only.\n";
        if ( $catalog_count > 0 && self::$is_approximate ) {
            $p .= "STATUS: {$catalog_count} APPROXIMATE match(es). No exact match found — these are the CLOSEST products the search engine returned.\n";
            $p .= "⚠ APPROXIMATE MATCH RULE: Present these products as similar/related alternatives. Say something like: 'I did not find an exact match for [query], but here are the closest products that may interest you'. NEVER say 'we don't have it' or 'we don't sell this'. Always show these products.\n";
        } elseif ( $catalog_count > 0 ) {
            $p .= "STATUS: {$catalog_count} product(s) found. YOU MUST PRESENT ALL OF THEM.\n";
            if ( ! empty( $alert_lines ) ) {
                foreach ( $alert_lines as $alert ) {
                    $p .= $alert . "\n";
                }
            }
        } else {
            $p .= "STATUS: EMPTY — no products found. Follow EMPTY CATALOG BEHAVIOR section above.\n";
        }
        $p .= "---\n";
        $p .= $catalog ?: "(empty)\n";
        self::cut( $sections, 'catalog', $p );

        /**
         * Filters the sections of the chat system prompt before they are joined.
         *
         * Keys, in prompt order: intro, sales_mission, language, catalog_rules,
         * search_interpretation, response_workflow, current_page, image_matching,
         * response_format, signal_extraction, price_sort, forbidden_phrases,
         * empty_catalog, attributes, quantity, cart, wishlist, upsell, shipping,
         * sales_mode, style, persona, lead_capture, promotions, store_knowledge,
         * store_documents, industry, qualifying_questions, forbidden_topics,
         * custom_instructions, catalog. A section may be an empty string
         * (e.g. 'industry' when no template applies). Sections are joined as
         * they are: a non-empty section starts with its "## HEADING" line
         * (except 'intro') and ends with a blank line (except 'catalog'). Keep
         * 'catalog' last — the prompt relies on the catalog coming at the end.
         *
         * @since 1.5.0
         *
         * @param array<string,string> $sections Section key => prompt text, in order.
         * @param array                $context  See the sellai_system_prompt filter.
         */
        $sections = apply_filters( 'sellai_system_prompt_sections', $sections, $context );
        $prompt   = is_array( $sections ) ? implode( '', array_map( 'strval', $sections ) ) : (string) $sections;

        /**
         * Filters the complete chat system prompt built from the store settings
         * and the product catalog. Not applied to the product comparison prompt.
         * The cart / history context and the response strategy are added around
         * it afterwards by SellAI_Ajax.
         *
         * @since 1.5.0
         *
         * @param string $prompt  The system prompt.
         * @param array  $context {
         *     @type array  $options           All plugin settings (SellAI_Options::get()).
         *     @type int    $product_id        Product the visitor is viewing (0 = none).
         *     @type string $user_query        Search query used for the catalog ('' = none).
         *     @type string $session_id        Chat session ID ('' = none, e.g. admin preview).
         *     @type int[]  $shown_product_ids Products already shown in this conversation.
         *     @type bool   $has_image         Whether the visitor attached an image.
         *     @type string $purchase_stage    Stage detected on the previous answer: browsing |
         *                                     comparing | deciding | ready, '' = unknown (1.5.0).
         *     @type int    $guided_questions  Clarifying questions asked so far in the session (1.5.0).
         * }
         */
        return (string) apply_filters( 'sellai_system_prompt', $prompt, $context );
    }

    /**
     * Move the prompt text built so far into $sections[ $key ] and start a new buffer.
     *
     * @param array<string,string> $sections Prompt sections, in order.
     * @param string               $key      Section key.
     * @param string               $buffer   Text built since the previous section.
     */
    private static function cut( array &$sections, string $key, string &$buffer ): void {
        $sections[ $key ] = $buffer;
        $buffer           = '';
    }

    /**
     * Maximum number of product cards per answer (0 = no limit): the
     * max_product_cards setting, lowered by the active persona.
     *
     * @param string $stage   'prompt' (cap written into the system prompt) or
     *                        'response' (product cards returned with the answer).
     * @param array  $context See the sellai_system_prompt filter.
     */
    public static function product_card_limit( string $stage, array $context = [] ): int {
        $max   = (int) SellAI_Options::get( 'max_product_cards', 6 );
        $limit = SellAI_Prompt_Presets::card_limit( SellAI_Options::legacy_prompt_value( 'ai_persona' ), $max, $stage );

        /**
         * Filters the maximum number of product cards per chat answer.
         *
         * @since 1.5.0
         *
         * @param int    $limit   Card limit (0 = no limit).
         * @param string $stage   'prompt' or 'response'.
         * @param array  $context See the sellai_system_prompt filter (may be partial for 'response').
         */
        return max( 0, (int) apply_filters( 'sellai_product_card_limit', $limit, $stage, $context ) );
    }

    // ── Store documents (PDF/DOCX) extracted text + URLs ────────────────
    private static function get_store_documents_text(): string {
        $docs = [];

        $privacy_text = trim( get_option( 'sellai_doc_privacy', '' ) );
        $terms_text   = trim( get_option( 'sellai_doc_terms',   '' ) );
        $faq_text     = trim( get_option( 'sellai_doc_faq',     '' ) );
        $privacy_url  = trim( SellAI_Options::get( 'privacy_url', '' ) );
        $terms_url    = trim( SellAI_Options::get( 'terms_url',   '' ) );
        $faq_url      = trim( SellAI_Options::get( 'faq_url',     '' ) );

        if ( $privacy_text ) {
            $header = "=== Privacy Policy ===\n";
            if ( $privacy_url ) $header .= "URL: " . $privacy_url . "\n";
            $docs[] = $header . mb_substr( $privacy_text, 0, 1500 );
        } elseif ( $privacy_url ) {
            $docs[] = "=== Privacy Policy ===\nURL: " . $privacy_url . "\nRefer the customer to the Privacy Policy page for details about data processing.";
        }

        if ( $terms_text ) {
            $header = "=== Terms & Conditions ===\n";
            if ( $terms_url ) $header .= "URL: " . $terms_url . "\n";
            $docs[] = $header . mb_substr( $terms_text, 0, 1500 );
        } elseif ( $terms_url ) {
            $docs[] = "=== Terms & Conditions ===\nURL: " . $terms_url . "\nRefer the customer to the Terms & Conditions page for details about returns, shipping, and purchases.";
        }

        if ( $faq_text ) {
            $header = "=== Store FAQ ===\n";
            if ( $faq_url ) $header .= "URL: " . $faq_url . "\n";
            $docs[] = $header . mb_substr( $faq_text, 0, 15000 );
        } elseif ( $faq_url ) {
            $docs[] = "=== Store FAQ ===\nURL: " . $faq_url . "\nRefer the customer to the FAQ page for common questions.";
        }

        return implode( "\n\n", $docs );
    }

    // ── Detect price range from user query ─────────────────────────────
    // Delegates to SellAI_Query_Analyzer::extract_price() — single source of truth
    // for structural (language-agnostic) number+currency detection.
    // @deprecated  Call SellAI_Query_Analyzer::extract_price() directly.
    private static function detect_price_range_from_query( string $query ): array {
        if ( class_exists( 'SellAI_Query_Analyzer' ) ) {
            return SellAI_Query_Analyzer::extract_price( $query );
        }
        return [ 'min' => null, 'max' => null ];
    }

    // ── Price sort fallback — used only for FIRST message before GPT has responded ──
    // Intentionally minimal — just catches the most universal unambiguous patterns.
    // After the first GPT response, SORT tag from session takes over for all languages.
    private static function detect_price_sort_fallback( string $query ): string {
        if ( ! $query ) return '';
        $lower = mb_strtolower( $query );
        // Cheapest: universal keywords that are unambiguous across major languages
        $asc_patterns = [ 'cheapest', 'lowest price', 'most affordable', 'price asc' ];
        foreach ( $asc_patterns as $p ) {
            if ( mb_strpos( $lower, $p ) !== false ) return 'price_asc';
        }
        // Most expensive
        $desc_patterns = [ 'most expensive', 'highest price', 'price desc' ];
        foreach ( $desc_patterns as $p ) {
            if ( mb_strpos( $lower, $p ) !== false ) return 'price_desc';
        }
        return '';
    }

    // ── Build product catalog text for prompt ──────────────────────────
    private static function get_catalog_text( int $current_product_id = 0, string $user_query = '', array $shown_product_ids = [], array $session_price = [], string $session_sort = '' ): string {
        $use_rag     = false;
        // Always aim for 30 candidates to ensure AI has enough to work with
        $limit       = max( 30, (int) SellAI_Options::get( 'products_in_context', 30 ) );
        $product_ids = [];
        $sku_boosted = [];
        $search_query = ''; // query recorded in the search metrics ('' = no product search this turn)

        // ── STEP 0: Analyze query — normalize + extract price/category/keywords ──
        $analysis = $user_query ? SellAI_Query_Analyzer::analyze( $user_query ) : null;

        // Price filter priority: current message regex > session from previous turn
        if ( $analysis && $analysis['has_price'] ) {
            $price_min = $analysis['price_min'];
            $price_max = $analysis['price_max'];
        } elseif ( ! empty( $session_price ) ) {
            $price_min = $session_price['min'] ?? null;
            $price_max = $session_price['max'] ?? null;
        } else {
            $price_min = null;
            $price_max = null;
        }
        $has_price_filter = ( $price_min !== null || $price_max !== null );

        // Fetch more candidates when price filtering, so PHP filter has enough to work with
        $search_limit = $has_price_filter ? min( $limit * 3, 90 ) : $limit;

        // ── STEP 1: Sort shortcuts — price sort, newest, popularity ──
        $active_sort = $session_sort ?: self::detect_price_sort_fallback( $user_query );
        $price_sort  = $active_sort;

        if ( in_array( $active_sort, [ 'price_asc', 'price_desc', 'cheapest', 'priciest' ], true ) ) {
            $cat_ps      = $analysis ? $analysis['category_slug'] : '';
            $sort_order  = in_array( $active_sort, [ 'price_asc', 'cheapest' ], true ) ? 'ASC' : 'DESC';
            $ps_args     = self::search_args( [ 'status' => 'publish', 'limit' => 20, 'orderby' => 'price', 'order' => $sort_order, 'return' => 'ids' ] );
            if ( $cat_ps ) $ps_args['category'] = [ $cat_ps ];
            $sorted_ids  = wc_get_products( $ps_args );
            if ( ! empty( $sorted_ids ) && is_array( $sorted_ids ) ) {
                if ( $cat_ps && count( $sorted_ids ) < 3 ) {
                    $nc_ids     = wc_get_products( array_merge( $ps_args, [ 'category' => [] ] ) );
                    $sorted_ids = is_array( $nc_ids ) ? $nc_ids : $sorted_ids;
                }
                $product_ids = array_map( 'intval', $sorted_ids );
            }
        } elseif ( $active_sort === 'newest' ) {
            $cat_ns      = $analysis ? $analysis['category_slug'] : '';
            $n_args      = self::search_args( [ 'status' => 'publish', 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids' ] );
            if ( $cat_ns ) $n_args['category'] = [ $cat_ns ];
            $newest_ids  = wc_get_products( $n_args );
            if ( ! empty( $newest_ids ) && is_array( $newest_ids ) ) {
                $product_ids = array_map( 'intval', $newest_ids );
            }
        }
        // popularity handled by fallback below

        // ── STEP 2: SKU / catalog number (always top priority) ──
        if ( $user_query && empty( $product_ids ) ) {
            $sku_result = self::search_by_sku( $user_query );
            $sku_ids    = $sku_result['ids'];
            if ( $sku_ids ) {
                $sku_boosted = $sku_ids;
                // Single SKU hit → direct return (existing behaviour).
                // Multiple exact SKU hits → also direct: query like "oraz 194690 i 402024"
                // is a pure catalog-number lookup; hybrid search would add noise and may
                // bury the correct products under unrelated results.
                if ( count( $sku_ids ) === 1 || $sku_result['all_exact'] ) {
                    $product_ids  = $sku_ids;
                    $search_query = $analysis ? (string) $analysis['normalized'] : $user_query;
                }
            }
        }

        // ── STEP 3: Hybrid search + central ranking ─────────────────────────
        //
        // Five search sources run independently, then results are merged
        // and scored by SellAI_Result_Ranker for optimal relevance.
        //
        // Sources:
        //   3a  ai_keyword_search  — AI-generated enrichment fields
        //   3b  keyword_search     — title / excerpt / content / attributes
        //   3c  taxonomy_search    — category / tag / attribute terms
        //   3d  RAG embeddings     — semantic / vector search
        //   3e  intent_search      — category-based search from intent detection (NEW)
        //
        // Ranker uses: field matching, query coverage, phrase proximity,
        // synonym matching, semantic similarity, popularity, recency,
        // intent category match, cluster match, and penalties.
        $candidates = [];
        $per_source_limit = 40; // unified limit per source

        if ( $user_query && empty( $product_ids ) ) {
            $normalized  = $analysis ? $analysis['normalized'] : $user_query;
            $keywords    = $analysis ? $analysis['keywords']   : SellAI_Query_Analyzer::extract_keywords( $user_query );
            $stemmed     = $analysis ? ( $analysis['stemmed_keywords'] ?? $keywords ) : $keywords;
            $expanded    = $analysis ? ( $analysis['expanded_keywords'] ?? $keywords ) : $keywords;
            $raw_tokens  = $analysis ? ( $analysis['raw_tokens'] ?? $keywords ) : $keywords;
            $kw_expanded = ! empty( $expanded ) ? $expanded : SellAI_Query_Analyzer::expand_with_synonyms( $keywords );
            if ( ! empty( $keywords ) ) {
                $search_query = (string) $normalized;
            }

            // ── DEBUG: log query analysis (counts only — never the customer's text) ──
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( "[SellAI] ── SEARCH PIPELINE START ── keywords: " . count( $keywords ) . " | stemmed: " . count( $stemmed ) . " | expanded: " . count( $expanded ) );
            }

            // ── STEP 3a: Token Index Search (v2.22.0) ────────────────────
            // O(log n) indexed token lookup — primary keyword source.
            // Falls back to LIKE-based keyword search when index is not populated.
            $token_index_ids = [];
            $use_token_index = class_exists( 'SellAI_Search_Indexer' )
                && class_exists( 'SellAI_Query_Normalizer' );

            if ( $use_token_index ) {
                // Build normalized token set for index lookup
                $all_search_tokens = array_values( array_unique(
                    array_merge( $keywords, $stemmed, $raw_tokens ?? [] )
                ) );
                $normalized_for_index = array_map(
                    fn( $t ) => mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $t ) ),
                    array_filter( $all_search_tokens, fn( $t ) => mb_strlen( $t ) >= 2 )
                );
                $normalized_for_index = array_values( array_unique( $normalized_for_index ) );

                if ( ! empty( $normalized_for_index ) ) {
                    $token_results = SellAI_Search_Indexer::token_search(
                        $normalized_for_index,
                        $per_source_limit
                    );
                    foreach ( $token_results as $tr ) {
                        $token_index_ids[] = (int) $tr['product_id'];
                        $candidates[] = [
                            'product_id'   => (int) $tr['product_id'],
                            'source'       => 'token_index',
                            'source_score' => (float) $tr['source_score'],
                        ];
                    }
                }

                // ── STEP 3a-syn (2.0): synonyms through the same index ──────
                // Synonyms (admin list, store terms, Sell.AI Pro AI synonyms)
                // used to reach only category / tag names; now products whose
                // title, keywords or description contain a synonym are found
                // too. A multi-word synonym needs all its words.
                $syn_ids = self::synonym_token_search( $expanded, $normalized_for_index, $per_source_limit );
                foreach ( $syn_ids as $pid => $score ) {
                    $candidates[] = [ 'product_id' => (int) $pid, 'source' => 'synonym', 'source_score' => $score ];
                }

                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( "[SellAI] token_index_search: " . count( $token_index_ids )
                        . " results | tokens: " . count( $normalized_for_index ) . " | synonym results: " . count( $syn_ids ) );
                }
            }

            // ── STEP 3a-fallback: AI keyword LIKE search ──
            // 2.0: only when the index found little. The index already holds the
            // AI keywords and description; this LIKE scan over every enriched
            // product took seconds per message in large catalogs.
            $ai_ids = count( $token_index_ids ) < 5 ? self::ai_keyword_search( $normalized, $per_source_limit, $stemmed ) : [];
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( "[SellAI] ai_keyword_search: " . count( $ai_ids ) . " results" );
            }
            foreach ( $ai_ids as $id ) {
                $candidates[] = [ 'product_id' => $id, 'source' => 'ai_keyword', 'source_score' => 5 ];
            }

            // 3b: Legacy LIKE keyword search — run only when token index returned < 5 results
            // (token index should cover this; keep as safety net for new/empty installs)
            $kw_ids = [];
            if ( count( $token_index_ids ) < 5 ) {
                $kw_ids = self::keyword_search( $normalized, $per_source_limit, $stemmed );
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( "[SellAI] keyword_search (fallback): " . count( $kw_ids ) . " results" );
                }
                foreach ( $kw_ids as $id ) {
                    $candidates[] = [ 'product_id' => $id, 'source' => 'keyword', 'source_score' => 3 ];
                }
            }

            // ── Query Understanding (v2.22.0) ─────────────────────────────
            // Parse structured intent (brand, compatibility, attributes) from query.
            // Injects extra signals into $analysis for the ranker to use.
            if ( class_exists( 'SellAI_Query_Understanding' ) && $analysis ) {
                $understanding = SellAI_Query_Understanding::parse( $normalized, $analysis );
                SellAI_Query_Understanding::inject_into_query_data( $analysis, $understanding );

                if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ! empty( $understanding['compatibility'] ) ) {
                    error_log( "[SellAI] query_understanding: compat_terms=" . count( $understanding['compatibility'] )
                        . " brand=" . ( empty( $understanding['brand'] ) ? 'no' : 'yes' )
                        . " price_intent=" . ( $understanding['price_intent'] ?? 'none' ) );
                }
            }

            // ── Debug Capture: tokens + understanding (v2.22.0) ──────────
            if ( class_exists( 'SellAI_Search_Debugger' ) && SellAI_Search_Debugger::is_active() ) {
                SellAI_Search_Debugger::record_tokens(
                    $analysis['language'] ?? '',
                    $keywords,
                    $stemmed,
                    $expanded
                );
                if ( isset( $understanding ) ) {
                    SellAI_Search_Debugger::record_query_understanding( $understanding );
                }
                SellAI_Search_Debugger::record_source( 'token_index', array_map(
                    fn( $id ) => [ 'product_id' => $id ], $token_index_ids
                ) );
                SellAI_Search_Debugger::record_source( 'ai_keyword', array_map(
                    fn( $id ) => [ 'product_id' => $id ], $ai_ids
                ) );
            }

            // 3c: Taxonomy search
            $tax_ids = self::taxonomy_search( $kw_expanded, $per_source_limit );
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( "[SellAI] taxonomy_search: " . count( $tax_ids ) . " results" );
            }
            foreach ( $tax_ids as $id ) {
                $candidates[] = [ 'product_id' => $id, 'source' => 'taxonomy', 'source_score' => 2 ];
            }

            // 3d: RAG (semantic / vector search) — not available in free version

            // ── STEP 3e: Intent Detection + Category Search (NEW) ────────
            // Detect if the query describes a use case and find matching categories
            $intent_result = [ 'is_intent' => false, 'intent_categories' => [] ];
            if ( class_exists( 'SellAI_Intent_Detector' ) ) {
                $intent_result = SellAI_Intent_Detector::detect( $normalized, $analysis ?: [] );

                // If intent detected and categories found, search by those categories
                if ( ! empty( $intent_result['intent_categories'] ) ) {
                    $intent_cat_slugs = array_column( $intent_result['intent_categories'], 'slug' );
                    foreach ( $intent_cat_slugs as $slug ) {
                        $intent_cat_ids = wc_get_products( self::search_args( [
                            'status'   => 'publish',
                            'limit'    => 20,
                            'category' => [ $slug ],
                            'orderby'  => 'popularity',
                            'order'    => 'DESC',
                            'return'   => 'ids',
                        ] ) );
                        if ( is_array( $intent_cat_ids ) ) {
                            foreach ( $intent_cat_ids as $id ) {
                                $candidates[] = [ 'product_id' => (int) $id, 'source' => 'intent', 'source_score' => 4 ];
                            }
                        }
                    }

                    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                        error_log( "[SellAI] Intent detected: " . ( $intent_result['is_intent'] ? 'YES' : 'no' )
                            . " | categories: " . implode( ', ', $intent_cat_slugs ) );
                    }
                }
            }

            // Fallback: if no results from any method, try raw query + WooCommerce native search
            if ( empty( $candidates ) ) {
                // Try keyword search with raw user query + stemmed variants
                $fb_kw_ids = self::keyword_search( $user_query, $per_source_limit, $stemmed );
                foreach ( $fb_kw_ids as $id ) {
                    $candidates[] = [ 'product_id' => $id, 'source' => 'keyword', 'source_score' => 1 ];
                }

                // Ultimate fallback: WooCommerce native product search
                // Uses WP search which handles partial matching better
                if ( empty( $candidates ) ) {
                    $search_terms = array_merge( $stemmed, $keywords );
                    $search_str   = implode( ' ', array_slice( array_unique( $search_terms ), 0, 5 ) );
                    $wc_args = self::search_args( [
                        'status'  => 'publish',
                        'limit'   => $per_source_limit,
                        's'       => $search_str,
                        'orderby' => 'relevance',
                        'return'  => 'ids',
                    ] );
                    // Add category filter if detected
                    $detected_cat = $analysis ? $analysis['category_slug'] : '';
                    if ( $detected_cat ) {
                        $wc_args['category'] = [ $detected_cat ];
                    }
                    $wc_ids = wc_get_products( $wc_args );
                    if ( is_array( $wc_ids ) ) {
                        foreach ( $wc_ids as $id ) {
                            $candidates[] = [ 'product_id' => (int) $id, 'source' => 'wc_native', 'source_score' => 1 ];
                        }
                    }
                }

                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( "[SellAI] All methods returned 0 — fallback: " . count( $candidates ) . " results" );
                }
            }

            // ── DEBUG: pipeline summary ──
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                $sources = array_count_values( array_column( $candidates, 'source' ) );
                $src_str = implode( ', ', array_map( fn( $k, $v ) => "{$k}:{$v}", array_keys( $sources ), $sources ) );
                error_log( "[SellAI] ── SEARCH PIPELINE SUMMARY — total candidates: " . count( $candidates ) . " | by source: {$src_str} ──" );
            }

            // ── CENTRAL RANKING — score and sort all candidates ────────
            if ( ! empty( $candidates ) ) {
                $query_data = [
                    'keywords'            => $stemmed,
                    'raw_tokens'          => $raw_tokens,
                    'expanded'            => $expanded,
                    'normalized'          => $normalized,
                    'category_slug'       => $analysis ? $analysis['category_slug'] : '',
                    'intent_categories'   => $intent_result['intent_categories'] ?? [],
                    'best_cluster_ids'    => [],
                    'has_price'           => $has_price_filter,
                    'price_min'           => $price_min,
                    'price_max'           => $price_max,
                    // v2.22.0 — query understanding signals
                    'compatibility_terms' => $analysis['compatibility_terms'] ?? [],
                    'brand_query'         => $analysis['brand_query'] ?? null,
                    'price_intent'        => $analysis['price_intent'] ?? null,
                    'understanding'       => $analysis['understanding'] ?? [],
                ];

                // Extension point (A): a future Pro RAG can inject/annotate candidates
                // immediately before ranking. No listeners by default = unchanged.
                $candidates = apply_filters( 'sellai_search_candidates', $candidates, $user_query, $analysis );

                $ranked = SellAI_Result_Ranker::rank( $candidates, $query_data, $search_limit );

                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    $top3 = array_slice( $ranked, 0, 3 );
                    $top3_str = implode( ', ', array_map( fn( $r ) => "ID:{$r['product_id']}={$r['score']}", $top3 ) );
                    error_log( "[SellAI] Ranked results (top 3): {$top3_str}" );
                }

                // ── PRODUCT SELECTOR — final product selection layer ────────
                // Filters by score, coverage, stock and limits to max 3 products.
                // AI will ONLY see and describe the products that pass this gate.
                if ( class_exists( 'SellAI_Product_Selector' ) ) {
                    $selection = SellAI_Product_Selector::select( $ranked, $query_data );
                    $product_ids = SellAI_Product_Selector::get_selected_ids( $selection );

                    // Track approximate flag — if strict filters rejected everything,
                    // the selector fell back to top-ranked results.  GPT must present
                    // them as "closest matches" instead of exact results.
                    self::$is_approximate = ! empty( $selection['is_approximate'] );

                    // Track OOS exact matches: products that scored above in-stock results
                    // but are currently out of stock. Prepend them to the catalog so the AI
                    // can acknowledge them and present in-stock products as alternatives.
                    self::$oos_exact_match_ids = [];
                    if ( ! empty( $selection['oos_exact_matches'] ) ) {
                        $oos_ids = array_column( $selection['oos_exact_matches'], 'product_id' );
                        self::$oos_exact_match_ids = $oos_ids;
                        $product_ids = array_values( array_unique( array_merge( $oos_ids, $product_ids ) ) );
                    }

                    // Log search views for behavior learning
                    if ( class_exists( 'SellAI_Search_Log' ) && ! empty( $product_ids ) ) {
                        $log_query = $query_data['normalized'] ?? $normalized;
                        $session_id_for_log = SellAI_Session::get_session_id();
                        SellAI_Search_Log::log_views( $log_query, $product_ids, $session_id_for_log );
                    }

                    // v2.22.0 — Debug Capture: finish and save
                    if ( class_exists( 'SellAI_Search_Debugger' ) && SellAI_Search_Debugger::is_active() ) {
                        SellAI_Search_Debugger::finish( $product_ids, [
                            'candidates'     => count( $candidates ),
                            'ranked'         => count( $ranked ),
                            'is_approximate' => ! empty( $selection['is_approximate'] ),
                        ] );
                        SellAI_Search_Debugger::save();
                    }

                    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                        error_log( "[SellAI] Product Selector: " . count( $product_ids ) . " products selected from " . count( $ranked ) . " ranked" . ( self::$is_approximate ? ' (APPROXIMATE)' : '' ) );
                    }
                } else {
                    $product_ids = array_map( fn( $r ) => $r['product_id'], $ranked );
                }
            }
        }

        // Search metrics: one row per product search with the number of products
        // the query itself matched — before the popularity fallback below, so a
        // query that found nothing counts as a zero-result search.
        if ( $search_query !== '' && class_exists( 'SellAI_Search_Metrics' ) ) {
            SellAI_Search_Metrics::record( $search_query, count( $product_ids ), SellAI_Session::get_session_id() );
        }

        // ── STEP 4: Popularity/category fallback — ensure we always return products ──
        // When a price filter is active, apply it here too so we never return products
        // outside the budget (e.g. "rozdzielnice do 200 zł" should NOT fall back to
        // showing popular emergency lights that happen to be under 200 zł in a different category).
        if ( empty( $product_ids ) ) {
            $cat_slug = ( $analysis && $analysis['category_slug'] ) ? $analysis['category_slug']
                        : self::detect_category_from_query( $user_query );
            $fb_args  = self::search_args( [ 'status' => 'publish', 'limit' => $limit, 'orderby' => 'popularity', 'order' => 'DESC', 'return' => 'ids' ] );
            if ( ! empty( $session_price['max'] ) ) $fb_args['max_price'] = (float) $session_price['max'];
            if ( ! empty( $session_price['min'] ) ) $fb_args['min_price'] = (float) $session_price['min'];
            if ( $cat_slug ) {
                $cat_ids = wc_get_products( array_merge( $fb_args, [ 'category' => [ $cat_slug ] ] ) );
                $cat_ids = is_array( $cat_ids ) ? array_map( 'intval', $cat_ids ) : [];
                if ( count( $cat_ids ) < 5 ) {
                    // If the category has <5 results even with price filter, try without price
                    // to show nearest alternatives (marked APPROXIMATE below).
                    $cat_ids_noprice = wc_get_products( self::search_args( [
                        'status'   => 'publish',
                        'limit'    => $limit,
                        'orderby'  => 'popularity',
                        'order'    => 'DESC',
                        'return'   => 'ids',
                        'category' => [ $cat_slug ],
                    ] ) );
                    $cat_ids_noprice = is_array( $cat_ids_noprice ) ? array_map( 'intval', $cat_ids_noprice ) : [];
                    // Merge: category (without price) first, then general fallback
                    $all_ids     = wc_get_products( $fb_args );
                    $all_ids     = is_array( $all_ids ) ? array_map( 'intval', $all_ids ) : [];
                    $product_ids = array_values( array_unique( array_merge( $cat_ids, $cat_ids_noprice, $all_ids ) ) );
                    if ( ! empty( $cat_ids_noprice ) ) self::$is_approximate = true;
                } else {
                    $product_ids = $cat_ids;
                }
            } else {
                $fallback_ids = wc_get_products( $fb_args );
                $product_ids  = is_array( $fallback_ids ) ? array_map( 'intval', $fallback_ids ) : [];
            }
        }

        // ── STEP 5: Out-of-stock fallback — append in-stock alternatives if everything OOS ──
        if ( ! empty( $product_ids ) ) {
            $all_oos = true;
            foreach ( $product_ids as $pid ) {
                $chk = self::get_product_cached( (int) $pid );
                if ( $chk && $chk->is_in_stock() ) { $all_oos = false; break; }
            }
            if ( $all_oos ) {
                $oos_cats = [];
                foreach ( $product_ids as $pid ) {
                    $terms = get_the_terms( (int) $pid, 'product_cat' );
                    if ( $terms && ! is_wp_error( $terms ) ) {
                        foreach ( $terms as $t ) $oos_cats[] = $t->slug;
                    }
                }
                $similar_args = self::search_args( [
                    'status'       => 'publish',
                    'stock_status' => 'instock',
                    'limit'        => 10,
                    'orderby'      => 'popularity',
                    'order'        => 'DESC',
                    'return'       => 'ids',
                ] );
                if ( $oos_cats ) $similar_args['category'] = array_unique( $oos_cats );
                $similar_ids = wc_get_products( $similar_args );
                if ( ! empty( $similar_ids ) && is_array( $similar_ids ) ) {
                    $product_ids = array_values( array_unique(
                        array_merge( $product_ids, array_map( 'intval', $similar_ids ) )
                    ) );
                }
            }
        }

        // ── STEP 6: SKU hits prepended (always surface exact SKU matches first) ──
        if ( $sku_boosted ) {
            $product_ids = array_values( array_unique( array_merge( $sku_boosted, $product_ids ) ) );
        }

        // ── STEP 6b: Blacklist / Whitelist filtering ──────────────────────
        $blacklist_raw = SellAI_Options::get( 'product_blacklist', '' );
        $whitelist_raw = SellAI_Options::get( 'product_whitelist', '' );
        $blacklist = $blacklist_raw ? array_map( 'intval', array_filter( explode( ',', $blacklist_raw ) ) ) : [];
        $whitelist = $whitelist_raw ? array_map( 'intval', array_filter( explode( ',', $whitelist_raw ) ) ) : [];

        if ( ! empty( $blacklist ) || ! empty( $whitelist ) ) {
            $product_ids = array_values( array_filter( $product_ids, function( $id ) use ( $blacklist, $whitelist ) {
                $id = (int) $id;
                if ( ! empty( $blacklist ) && in_array( $id, $blacklist, true ) ) return false;
                if ( ! empty( $whitelist ) && ! in_array( $id, $whitelist, true ) ) return false;
                return true;
            } ) );
        }

        // ── STEP 7: PHP-side brutto price filter (v2.11.5 rewrite) ───────
        // ROOT CAUSE FIX: previous code used _price × WC_Tax::get_rates() vat_multi.
        // In AJAX context WC_Tax::get_rates() returns wrong/empty rates for guest
        // customers, so brutto values were incorrect — products inside budget were
        // filtered out and GPT said "nie mamy" even when products existed.
        //
        // New approach: prefetch products first, then filter via
        // wc_get_price_including_tax() — the EXACT same function used to build
        // PriceRaw in catalog lines. Guaranteed consistency, no VAT arithmetic.
        //
        // Additional fixes:
        //  - Widening fallback now re-applies price filter to extra_ids (prev
        //    version added fallback products without filtering = budget bypass).
        //  - Removed ! $is_price_sorted bypass: budget applies even when sorting
        //    by price (old code showed 500 zł products on max:200 + price_asc).
        $brutto_min = $price_min;
        $brutto_max = $price_max;
        $min_cards  = max( 1, (int) SellAI_Options::get( 'min_product_cards', 3 ) );

        // Merge shown + current page BEFORE prefetch so all IDs are loaded together
        if ( ! empty( $shown_product_ids ) ) {
            $product_ids = array_values( array_unique(
                array_merge( array_map( 'intval', $shown_product_ids ), $product_ids )
            ) );
        }
        if ( $current_product_id && ! in_array( $current_product_id, $product_ids, true ) ) {
            array_unshift( $product_ids, $current_product_id );
        }

        $product_ids = array_slice( $product_ids, 0, $limit );

        if ( empty( $product_ids ) ) {
            return '';
        }

        // Prefetch BEFORE filter — wc_get_price_including_tax() uses cached objects
        self::prefetch_products( $product_ids );

        if ( $brutto_min !== null || $brutto_max !== null ) {
            $shown_int   = array_map( 'intval', $shown_product_ids );
            $product_ids = array_values( array_filter( $product_ids, function( $id ) use ( $brutto_min, $brutto_max, $shown_int ) {
                if ( in_array( (int) $id, $shown_int, true ) ) return true; // keep context products
                $product = self::get_product_cached( (int) $id );
                if ( ! $product ) return false;
                // wc_get_price_including_tax() = same as PriceRaw in catalog lines
                $brutto = round( (float) wc_get_price_including_tax( $product ), 2 );
                if ( $brutto_min !== null && $brutto < $brutto_min ) return false;
                if ( $brutto_max !== null && $brutto > $brutto_max ) return false;
                return true;
            } ) );

            // Widening fallback: if too few NEW results after filter, pull more by popularity
            $shown_int_chk  = array_map( 'intval', $shown_product_ids );
            $non_prev_count = count( array_filter( $product_ids, fn( $id ) => ! in_array( (int) $id, $shown_int_chk, true ) ) );

            if ( $non_prev_count < $min_cards ) {
                $fb_args     = self::search_args( [ 'status' => 'publish', 'limit' => max( $limit * 3, 90 ), 'orderby' => 'popularity', 'order' => 'DESC', 'return' => 'ids' ] );
                $cat_slug_fb = $analysis ? $analysis['category_slug'] : self::detect_category_from_query( $user_query );
                $extra_ids   = [];
                if ( $cat_slug_fb ) {
                    $raw = wc_get_products( array_merge( $fb_args, [ 'category' => [ $cat_slug_fb ] ] ) );
                    $extra_ids = is_array( $raw ) ? array_map( 'intval', $raw ) : [];
                }
                // Do NOT fall back to general popular products when a category is detected
                // AND a price filter is active — that would return products from a completely
                // different category just because they happen to be in the budget.
                // (e.g. "rozdzielnice do 200 zł" → no rozdzielnice found → should NOT show
                //  wyłączniki różnicowe just because they cost < 200 zł)
                $should_widen = ! $cat_slug_fb; // only widen when no category constraint
                if ( $should_widen && count( $extra_ids ) < $min_cards ) {
                    $raw       = wc_get_products( $fb_args );
                    $extra_ids = array_values( array_unique( array_merge( $extra_ids, is_array( $raw ) ? array_map( 'intval', $raw ) : [] ) ) );
                }

                // Prefetch extra candidates, then apply the SAME price filter — no bypass
                self::prefetch_products( $extra_ids );
                $extra_ids = array_values( array_filter( $extra_ids, function( $id ) use ( $brutto_min, $brutto_max ) {
                    $product = self::get_product_cached( (int) $id );
                    if ( ! $product ) return false;
                    $brutto = round( (float) wc_get_price_including_tax( $product ), 2 );
                    if ( $brutto_min !== null && $brutto < $brutto_min ) return false;
                    if ( $brutto_max !== null && $brutto > $brutto_max ) return false;
                    return true;
                } ) );

                $product_ids = array_slice(
                    array_values( array_unique( array_merge( $product_ids, $extra_ids ) ) ),
                    0, $limit
                );
            }
        }

        $lines       = [];
        $seen        = [];
        $catalog_ids = [];
        foreach ( $product_ids as $id ) {
            $id = (int) $id;
            if ( isset( $seen[$id] ) ) continue;
            $seen[$id] = true;

            // Every source (search, session, AI output, current page) passes the visitor guard.
            // The product the visitor is currently viewing may be "Shop only" (hidden from search).
            $product = self::get_product_cached( $id );
            if ( ! self::is_public_product( $product, $id !== $current_product_id ) ) continue;
            $catalog_ids[] = $id;

            // Always use tax-inclusive (brutto) price — consistent with what customer sees in store
            $raw_price = (float) wc_get_price_including_tax( $product );
            $price     = wp_strip_all_tags( wc_price( $raw_price ) );
            $cats      = implode( ', ', wp_list_pluck( get_the_terms( $id, 'product_cat' ) ?: [], 'name' ) );
            $short_raw = wp_strip_all_tags( $product->get_short_description() );
            // Trim at word boundary to avoid truncating mid-spec
            $short = mb_strlen( $short_raw ) > 250
                ? mb_substr( $short_raw, 0, 250 - mb_strpos( strrev( mb_substr( $short_raw, 0, 250 ) ), ' ' ) )
                : $short_raw;
            $stock     = self::get_stock_info( $product );

            // Shipping class
            $ship_class = $product->get_shipping_class();
            $ship_note  = '';
            if ( $ship_class ) {
                if ( in_array( strtolower( $ship_class ), [ 'odbior-osobisty', 'odbiór-osobisty', 'pickup', 'personal-pickup', 'local-pickup' ], true )
                     || strpos( strtolower( $ship_class ), 'odbior' ) !== false
                     || strpos( strtolower( $ship_class ), 'pickup' ) !== false ) {
                    $ship_note = 'Delivery:PICKUP-ONLY';
                } else {
                    $ship_note = "ShippingClass:{$ship_class}";
                }
            }

            // Attributes
            $attrs = [];
            foreach ( $product->get_attributes() as $attr ) {
                $attr_name = wc_attribute_label( $attr->get_name() );
                if ( $attr->get_terms() ) {
                    $vals = implode( '/', wp_list_pluck( $attr->get_terms(), 'name' ) );
                } else {
                    $vals = implode( '/', (array) $attr->get_options() );
                }
                if ( $attr_name && $vals ) $attrs[] = "{$attr_name}:{$vals}";
            }

            // Sale price info
            $on_sale      = $product->is_on_sale();
            $regular_raw  = (float) wc_get_price_including_tax( $product, [ 'price' => $product->get_regular_price() ] );
            $sale_note    = '';
            if ( $on_sale && $regular_raw > $raw_price ) {
                $sale_note = 'OnSale:YES | RegularPrice:' . $regular_raw;
            }

            // Product URL
            $product_url = get_permalink( $id );

            // Dimensions
            $dims_note = '';
            if ( $product->has_dimensions() ) {
                $dims_note = 'Dims:' . wc_format_dimensions( $product->get_dimensions( false ) );
            }
            // Weight
            $weight_note = '';
            if ( $product->has_weight() ) {
                $weight_note = 'Weight:' . $product->get_weight() . get_option( 'woocommerce_weight_unit' );
            }

            $is_prev     = in_array( $id, array_map( 'intval', $shown_product_ids ), true );
            $prev_marker = $is_prev ? '[PREV] ' : '';
            $line = "[ID:{$id}] {$prev_marker}" . html_entity_decode( $product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) . " | {$price} | PriceRaw:{$raw_price} | {$stock} | {$cats} | URL:{$product_url}";
            if ( $sale_note )   $line .= " | {$sale_note}";
            if ( $ship_note )   $line .= " | {$ship_note}";
            if ( $dims_note )   $line .= " | {$dims_note}";
            if ( $weight_note ) $line .= " | {$weight_note}";
            if ( $short )       $line .= " | {$short}";
            if ( $attrs )       $line .= " | " . implode( ', ', $attrs );

            // Social proof: average rating + top positive review (rating >= 4)
            $rating = (float) $product->get_average_rating();
            if ( $rating > 0 ) {
                $rating_note = ' | Rating:' . number_format( $rating, 1 ) . '/5';
                // Only run get_comments() when product actually has approved reviews — avoids N+1
                if ( $product->get_review_count() > 0 ) {
                    $top_reviews = get_comments( [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- minimal meta_query on a single product; acceptable for product context.
                        'post_id'    => $id,
                        'number'     => 1,
                        'status'     => 'approve',
                        'meta_query' => [ [ 'key' => 'rating', 'value' => 4, 'compare' => '>=', 'type' => 'NUMERIC' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                        'orderby'    => 'comment_date',
                        'order'      => 'DESC',
                    ] );
                    if ( ! empty( $top_reviews ) ) {
                        $review_text = mb_substr( wp_strip_all_tags( $top_reviews[0]->comment_content ), 0, 100 );
                        // Remove pipe characters — they would break the catalog line format
                        $review_text = str_replace( '|', '', $review_text );
                        $review_text = trim( $review_text );
                        if ( $review_text ) {
                            $rating_note .= " | TopReview:'" . $review_text . "'";
                        }
                    }
                }
                $line .= $rating_note;
            }

            /**
             * Filters one product line of the catalog sent to the AI
             * ("[ID:12] Name | price | … | field:value"). Append " | Field:value"
             * parts; a line break or a removed "[ID:n]" prefix drops the change.
             *
             * @since 1.5.3
             *
             * @param string     $line    Catalog line.
             * @param WC_Product $product Product.
             */
            $filtered = apply_filters( 'sellai_catalog_product_line', $line, $product );
            if ( is_string( $filtered ) && strpos( $filtered, "[ID:{$id}]" ) === 0 && strpbrk( $filtered, "\r\n" ) === false ) {
                $line = mb_substr( $filtered, 0, mb_strlen( $line ) + 500 );
            }

            $lines[] = $line;
        }

        // Store IDs for fallback card generation (when GPT doesn't output PRODUCT tags)
        self::$last_catalog_ids = $catalog_ids;

        return implode( "\n", $lines );
    }

    // ── SKU / catalog number search ────────────────────────────────────
    /**
     * Search products by SKU / catalog number tokens extracted from query.
     *
     * Returns array:
     *   'ids'       => int[]  — matched published product IDs
     *   'all_exact' => bool   — true when EVERY extracted token found an exact-match SKU
     *                           (signals a pure multi-SKU lookup like "oraz 194690 i 402024")
     */
    private static function search_by_sku( string $query ): array {
        $empty = [ 'ids' => [], 'all_exact' => false ];
        if ( ! $query ) return $empty;

        // 2.0: same rules as the conversation intent (a code has a digit or is an
        // upper-case code with a dash; words, units, sizes and dates are not codes).
        // The old pattern held literal backspace characters instead of \b, so
        // it never matched a code typed by a customer.
        $tokens = class_exists( 'SellAI_Conversation_Intent' ) ? SellAI_Conversation_Intent::extract_sku_tokens( $query ) : [];

        if ( empty( $tokens ) ) return $empty;

        global $wpdb;
        $ids         = [];
        $exact_count = 0; // how many tokens had an exact SKU hit

        foreach ( $tokens as $tok ) {
            // Exact match first
            $id = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta}
                 WHERE meta_key='_sku' AND meta_value=%s LIMIT 1",
                $tok
            ) );
            if ( $id ) {
                $ids[] = $id;
                $exact_count++;
                continue;
            }

            // Partial match (prefix/suffix)
            $like = $wpdb->esc_like( $tok );
            $row  = $wpdb->get_col( $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta}
                 WHERE meta_key='_sku' AND meta_value LIKE %s LIMIT 5",
                "%{$like}%"
            ) );
            foreach ( $row as $r ) $ids[] = (int) $r;
        }

        // Verify they are published products
        $ids = array_filter( array_unique( $ids ) );
        if ( empty( $ids ) ) return $empty;

        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        $visibility   = self::search_visibility_sql( 'p' );
        $valid = $wpdb->get_col( $wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             WHERE p.ID IN ({$placeholders}) AND p.post_status='publish' AND p.post_type='product'{$visibility}",
            ...$ids
        ) );

        $valid_ids = array_map( 'intval', $valid );

        // all_exact = true when every token produced an exact SKU hit.
        // Used upstream to skip hybrid search for pure multi-SKU queries.
        $all_exact = ( $exact_count === count( $tokens ) ) && ! empty( $valid_ids );

        return [ 'ids' => $valid_ids, 'all_exact' => $all_exact ];
    }

    // ── Taxonomy search — finds products by category/tag/attribute terms ──
    /**
     * Searches for products whose taxonomy terms (categories, tags, attributes)
     * match the given keywords. Covers queries like "czerwony kabel", "M42",
     * "wodoodporny", "stainless steel" — where the match is in a term name, not the title.
     *
     * Queries: product_cat, product_tag, and all pa_* attribute taxonomies.
     *
     * @param  array  $keywords  Expanded keywords (original + synonyms from store terms)
     * @param  int    $limit     Max product IDs to return
     * @return int[]  Product IDs
     */
    /**
     * Products found through synonyms of the query words (2.0).
     *
     * @param array $expanded   Query words + synonyms (SellAI_Synonym_Engine).
     * @param array $query_norm Normalized query tokens (left out).
     * @return array<int,float> product_id => score.
     */
    private static function synonym_token_search( array $expanded, array $query_norm, int $limit ): array {
        if ( ! class_exists( 'SellAI_Search_Indexer' ) || empty( $expanded ) ) return [];
        $norm  = static function ( string $t ): string {
            return trim( mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $t ) ) );
        };
        $known   = array_flip( $query_norm );
        $singles = [];
        $phrases = [];
        foreach ( $expanded as $syn ) {
            $syn = $norm( (string) $syn );
            if ( mb_strlen( $syn ) < 3 || isset( $known[ $syn ] ) ) continue;
            $words = array_values( array_filter( preg_split( '/[\s\-\/]+/u', $syn ) ?: [], static function ( $w ) { return mb_strlen( $w ) >= 2; } ) );
            if ( count( $words ) > 1 ) {
                $phrases[ implode( ' ', $words ) ] = $words;
            } elseif ( $words ) {
                $singles[] = $words[0];
            }
        }
        $out = [];
        if ( $singles ) {
            foreach ( SellAI_Search_Indexer::token_search( array_slice( array_unique( $singles ), 0, 20 ), $limit ) as $r ) {
                $out[ (int) $r['product_id'] ] = (float) $r['source_score'] * 0.8;
            }
        }
        foreach ( array_slice( $phrases, 0, 5 ) as $words ) {
            $words = array_slice( array_values( array_unique( $words ) ), 0, 4 );
            foreach ( SellAI_Search_Indexer::token_search( $words, $limit, count( $words ) ) as $r ) {
                $pid         = (int) $r['product_id'];
                $out[ $pid ] = max( $out[ $pid ] ?? 0, (float) $r['source_score'] * 0.8 );
            }
        }
        arsort( $out );
        return array_slice( $out, 0, $limit, true );
    }

    private static function taxonomy_search( array $keywords, int $limit = 30 ): array {
        if ( empty( $keywords ) ) return [];

        // Get all attribute taxonomies once
        static $attr_taxonomies = null;
        if ( $attr_taxonomies === null ) {
            $attr_taxonomies = [];
            $attrs = wc_get_attribute_taxonomies();
            foreach ( $attrs as $attr ) {
                $attr_taxonomies[] = wc_attribute_taxonomy_name( $attr->attribute_name );
            }
        }
        $all_taxonomies = array_merge( [ 'product_cat', 'product_tag' ], $attr_taxonomies );

        // Expand keywords with ASCII fallback (diacritics removed)
        $search_keywords = $keywords;
        foreach ( $keywords as $kw ) {
            $ascii = SellAI_Query_Normalizer::remove_diacritics( $kw );
            if ( $ascii !== $kw && mb_strlen( $ascii ) >= 2 ) {
                $search_keywords[] = mb_strtolower( $ascii );
            }
        }
        $search_keywords = array_unique( $search_keywords );

        // 2.0: ONE query for all words and taxonomies (it was one get_terms()
        // call per word and taxonomy: hundreds of queries per message in
        // stores with many attributes).
        global $wpdb;
        $search_keywords = array_slice( array_values( array_filter( $search_keywords, static function ( $k ) { return mb_strlen( $k ) >= 2; } ) ), 0, 20 );
        $term_ids_by_tax = [];
        if ( $search_keywords ) {
            $tax_ph  = implode( ',', array_fill( 0, count( $all_taxonomies ), '%s' ) );
            $like    = implode( ' OR ', array_fill( 0, count( $search_keywords ), 't.name LIKE %s' ) );
            $params  = $all_taxonomies;
            foreach ( $search_keywords as $kw ) {
                $params[] = '%' . $wpdb->esc_like( $kw ) . '%';
            }
            $params[] = 300;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built above, values prepared.
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT tt.taxonomy, tt.term_id FROM {$wpdb->terms} t
                 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
                 WHERE tt.taxonomy IN ({$tax_ph}) AND tt.count > 0 AND ( {$like} )
                 LIMIT %d",
                $params
            ) );
            foreach ( (array) $rows as $r ) {
                $term_ids_by_tax[ $r->taxonomy ][] = (int) $r->term_id;
            }
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            $matched_taxes = array_keys( $term_ids_by_tax );
            error_log( "[SellAI] taxonomy_search — keywords: " . count( $search_keywords )
                . " | matched taxonomies: " . ( empty( $matched_taxes ) ? 'none' : implode( ', ', $matched_taxes ) ) );
        }

        if ( empty( $term_ids_by_tax ) ) return [];

        // Build a WP_Query that finds products in any of those taxonomy terms
        // Each taxonomy becomes a separate tax_query clause with OR between them
        $tax_query = [ 'relation' => 'OR' ];
        foreach ( $term_ids_by_tax as $tax => $term_ids ) {
            $tax_query[] = [
                'taxonomy' => $tax,
                'field'    => 'term_id',
                'terms'    => array_unique( $term_ids ),
                'operator' => 'IN',
            ];
        }
        // Exclude products hidden from the store search (same rule WooCommerce applies).
        $tax_query = [
            'relation' => 'AND',
            $tax_query,
            [
                'taxonomy' => 'product_visibility',
                'field'    => 'slug',
                'terms'    => [ 'exclude-from-search' ],
                'operator' => 'NOT IN',
            ],
        ];

        $args = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'has_password'   => false,
            'posts_per_page' => $limit,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'tax_query'      => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- taxonomy filter on indexed product categories; expected pattern for WooCommerce.
        ];

        $query  = new WP_Query( $args );
        return array_map( 'intval', $query->posts ?: [] );
    }

    // ── Keyword / title search fallback ─────────────────────────────────
    /**
     * Fast WP_Query title+content LIKE search.
     * Used when RAG is unavailable or returns empty results.
     */
    private static function keyword_search( string $query, int $limit = 10, array $stemmed_keywords = [] ): array {
        if ( ! $query ) return [];

        // Tokenize via Query Analyzer (normalization, dedup, min-length)
        $words = SellAI_Query_Analyzer::extract_keywords( $query );
        $words = array_slice( $words, 0, 6 ); // cap at 6 tokens for SQL safety
        if ( empty( $words ) ) return [];

        global $wpdb;

        // ══════════════════════════════════════════════════════════════════
        // SAFE TOKEN MATCHING v2 — PREFIX-FIRST STRATEGY
        // ══════════════════════════════════════════════════════════════════
        // Root generation via shared helper: full word + progressive stems
        // + ASCII fallback (diacritics removed). Language-agnostic.
        // Stemmed keywords (e.g. "rozdzielnica" from "rozdzielnic") are
        // passed through so inflected forms generate their own roots.
        $roots = self::generate_search_roots( $words, $stemmed_keywords );

        $detected_cat = SellAI_Query_Analyzer::detect_category( $query );

        // ── BUILD SCORE EXPRESSION ────────────────────────────────────────
        // Strategy: PREFIX matching for title & AI keywords (high precision),
        // SUBSTRING matching only for low-priority fields (excerpt/content).
        $score_parts  = [];
        $score_params = [];

        foreach ( $roots as $root ) {
            $esc  = $wpdb->esc_like( $root );
            $rlen = mb_strlen( $root );

            // ── TITLE: prefix match → 8 pts (highest confidence) ──
            $score_parts[]  = "( CASE WHEN p.post_title LIKE %s OR p.post_title LIKE %s THEN 8 ELSE 0 END )";
            $score_params[] = "{$esc}%";           // starts with root
            $score_params[] = "% {$esc}%";         // root after a space

            // ── TITLE: substring match → 2 pts (only for roots ≥ 5 chars) ──
            if ( $rlen >= 5 ) {
                $score_parts[]  = "( CASE WHEN p.post_title LIKE %s THEN 2 ELSE 0 END )";
                $score_params[] = "%{$esc}%";
            }

            // ── AI Keywords: prefix match → 5 pts ──
            $score_parts[]  = "( CASE WHEN pm_kw.meta_value LIKE %s OR pm_kw.meta_value LIKE %s OR pm_kw.meta_value LIKE %s THEN 5 ELSE 0 END )";
            $score_params[] = "{$esc}%";           // starts with root
            $score_params[] = "% {$esc}%";         // root after space
            $score_params[] = "%,{$esc}%";         // root after comma (CSV format)

            // ── AI Keywords: substring match → 2 pts (only for roots ≥ 5) ──
            if ( $rlen >= 5 ) {
                $score_parts[]  = "( CASE WHEN pm_kw.meta_value LIKE %s THEN 2 ELSE 0 END )";
                $score_params[] = "%{$esc}%";
            }

            // ── Product attributes: prefix match → 3 pts ──
            $score_parts[]  = "( CASE WHEN pm_attr.meta_value LIKE %s OR pm_attr.meta_value LIKE %s THEN 3 ELSE 0 END )";
            $score_params[] = "%\"{$esc}%";        // after quote (serialized)
            $score_params[] = "% {$esc}%";         // after space

            // ── AI Description: prefix match → 2 pts ──
            $score_parts[]  = "( CASE WHEN pm_aidesc.meta_value LIKE %s OR pm_aidesc.meta_value LIKE %s THEN 2 ELSE 0 END )";
            $score_params[] = "{$esc}%";
            $score_params[] = "% {$esc}%";

            // ── Excerpt: substring → 1 pt (only ≥ 5 chars) ──
            if ( $rlen >= 5 ) {
                $score_parts[]  = "( CASE WHEN p.post_excerpt LIKE %s THEN 1 ELSE 0 END )";
                $score_params[] = "%{$esc}%";
            }

            // ── Content: substring → 1 pt (only ≥ 5 chars) ──
            if ( $rlen >= 5 ) {
                $score_parts[]  = "( CASE WHEN p.post_content LIKE %s THEN 1 ELSE 0 END )";
                $score_params[] = "%{$esc}%";
            }
        }

        // Category bonus: +3 if product is in the detected category
        if ( $detected_cat ) {
            $score_parts[]  = "( CASE WHEN EXISTS (
                SELECT 1 FROM {$wpdb->term_relationships} tr
                INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
                WHERE tr.object_id = p.ID AND tt.taxonomy = 'product_cat' AND t.slug = %s
            ) THEN 3 ELSE 0 END )";
            $score_params[] = $detected_cat;
        }

        // Popularity bonus: FLOOR(total_sales / 100), capped at 10
        $score_parts[] = "LEAST( FLOOR( COALESCE( CAST( pm_sales.meta_value AS UNSIGNED ), 0 ) / 100 ), 10 )";

        $score_expr = implode( ' + ', $score_parts );

        // ── WHERE CLAUSE — PREFIX matching in title or AI keywords required ──
        // Product must match at least one root as PREFIX in title or AI keywords.
        // This prevents false positives from substring matches in descriptions.
        $where_parts  = [];
        $where_params = [];
        foreach ( $roots as $root ) {
            $esc  = $wpdb->esc_like( $root );
            $rlen = mb_strlen( $root );
            // Title prefix match
            $where_parts[]  = "(p.post_title LIKE %s OR p.post_title LIKE %s)";
            $where_params[] = "{$esc}%";
            $where_params[] = "% {$esc}%";
            // AI Keywords prefix match
            $where_parts[]  = "(pm_kw.meta_value LIKE %s OR pm_kw.meta_value LIKE %s OR pm_kw.meta_value LIKE %s)";
            $where_params[] = "{$esc}%";
            $where_params[] = "% {$esc}%";
            $where_params[] = "%,{$esc}%";
            // AI Description prefix match
            $where_parts[]  = "(pm_aidesc.meta_value LIKE %s OR pm_aidesc.meta_value LIKE %s)";
            $where_params[] = "{$esc}%";
            $where_params[] = "% {$esc}%";
            // Attributes prefix
            $where_parts[]  = "(pm_attr.meta_value LIKE %s OR pm_attr.meta_value LIKE %s)";
            $where_params[] = "%\"{$esc}%";
            $where_params[] = "% {$esc}%";
            // Excerpt/content substring only for longer roots
            if ( $rlen >= 5 ) {
                $where_parts[]  = "(p.post_excerpt LIKE %s OR p.post_content LIKE %s)";
                $where_params[] = "%{$esc}%";
                $where_params[] = "%{$esc}%";
            }
        }
        $where_clause = implode( ' OR ', $where_parts );

        // ── MINIMUM RELEVANCE THRESHOLD ───────────────────────────────────
        // min_score = 2 eliminates products that score only from popularity
        // bonus while having zero text match (shouldn't happen due to WHERE,
        // but HAVING is the safety net).
        $min_score = 2;

        // ── ASSEMBLE FINAL PARAMS ─────────────────────────────────────────
        $all_params = array_merge( $score_params, $where_params, [ $min_score, $limit ] );

        // ── DEBUG: log root counts for diagnostics (no query text) ───────
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( "[SellAI] keyword_search — words: " . count( $words ) . " | roots: " . count( $roots ) );
        }

        $visibility = self::search_visibility_sql( 'p' );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID,
                        ( {$score_expr} ) AS match_score
                 FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm_attr
                        ON pm_attr.post_id = p.ID
                       AND pm_attr.meta_key = '_product_attributes'
                 LEFT JOIN {$wpdb->postmeta} pm_kw
                        ON pm_kw.post_id = p.ID
                       AND pm_kw.meta_key = '_sellai_keywords'
                 LEFT JOIN {$wpdb->postmeta} pm_aidesc
                        ON pm_aidesc.post_id = p.ID
                       AND pm_aidesc.meta_key = '_sellai_ai_desc'
                 LEFT JOIN {$wpdb->postmeta} pm_sales
                        ON pm_sales.post_id = p.ID
                       AND pm_sales.meta_key = 'total_sales'
                 WHERE p.post_type   = 'product'
                   AND p.post_status = 'publish'{$visibility}
                   AND ( {$where_clause} )
                 GROUP BY p.ID
                 HAVING match_score >= %d
                 ORDER BY match_score DESC, p.post_date DESC
                 LIMIT %d",
                ...$all_params
            )
        );

        // ── DEBUG: log results + any SQL errors ─────────────────────────
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            if ( $wpdb->last_error ) {
                error_log( "[SellAI] keyword_search SQL ERROR: {$wpdb->last_error}" );
            }
            $count = is_array( $rows ) ? count( $rows ) : 0;
            $top = $count > 0 ? implode( ', ', array_map( fn( $r ) => "ID:{$r->ID}(score:{$r->match_score})", array_slice( $rows, 0, 5 ) ) ) : 'none';
            error_log( "[SellAI] keyword_search — results: {$count} | top: {$top}" );
        }

        if ( empty( $rows ) ) return [];

        return array_map( fn( $row ) => (int) $row->ID, $rows );
    }

    // ── Shared root generation for search methods ──────────────────────
    // Language-agnostic: generates progressively shorter stems + ASCII
    // fallback (diacritics removed) for each root. No hardcoded language
    // rules — works with any Latin-script or Cyrillic language.
    //
    // Strategy:
    //   word "wyłączników" (11 chars) → roots:
    //     "wyłączników", "wyłącznikó", "wyłącznik", "wyłączni"
    //   + ASCII variants:
    //     "wylacznikow", "wylacznik", "wylaczni"
    //   + alphanumeric split: "b10" → "b 10"
    //
    private static function generate_search_roots( array $words, array $stemmed_keywords = [] ): array {
        $roots = [];

        // Merge stemmed variants (from normalizer) into the word list so
        // inflected forms are also searched.
        // E.g. "rozdzielnic" (genitive plural) → also search "rozdzielnica" (nominative)
        $all_words = array_values( array_unique( array_merge( $words, $stemmed_keywords ) ) );

        foreach ( $all_words as $word ) {
            $len = mb_strlen( $word );
            if ( $len <= 3 ) {
                $roots[] = $word;
                continue;
            }
            if ( $len <= 4 ) {
                $roots[] = $word;
                if ( preg_match( '/[a-z][0-9]|[0-9][a-z]/', $word ) ) {
                    $spaced = preg_replace( '/([a-z])([0-9])/', '$1 $2', $word );
                    $spaced = preg_replace( '/([0-9])([a-z])/', '$1 $2', $spaced );
                    if ( $spaced !== $word ) $roots[] = $spaced;
                }
                continue;
            }
            // For words ≥ 5 chars: full word + stems at len-1, len-2, len-3, len-4
            // Progressively more aggressive cutting handles inflected languages
            // (Polish -ników, German -ungen, Spanish -iones, etc.)
            $roots[] = $word;
            $roots[] = mb_substr( $word, 0, $len - 1 );
            if ( $len >= 6 ) $roots[] = mb_substr( $word, 0, $len - 2 );
            if ( $len >= 8 ) $roots[] = mb_substr( $word, 0, $len - 3 );
            if ( $len >= 10 ) $roots[] = mb_substr( $word, 0, $len - 4 );
            // Alphanumeric space variant ("b10" → "b 10")
            if ( preg_match( '/[a-z][0-9]|[0-9][a-z]/', $word ) ) {
                $sp = preg_replace( '/([a-z])([0-9])/', '$1 $2', $word );
                $sp = preg_replace( '/([0-9])([a-z])/', '$1 $2', $sp );
                if ( $sp !== $word ) $roots[] = mb_substr( $sp, 0, min( mb_strlen( $sp ), 7 ) );
            }
        }

        // ── ASCII FALLBACK — diacritics-free variants ─────────────────
        // For every root that contains non-ASCII characters, add a
        // transliterated variant. This handles:
        //   - DB storing "włącznik" but query has "wlacznik" (or vice versa)
        //   - Mixed diacritics usage by customers
        //   - Collation mismatches between connection and table
        $ascii_roots = [];
        foreach ( $roots as $root ) {
            $ascii = SellAI_Query_Normalizer::remove_diacritics( $root );
            if ( $ascii !== $root && mb_strlen( $ascii ) >= 3 ) {
                $ascii_roots[] = mb_strtolower( $ascii );
            }
        }
        $roots = array_merge( $roots, $ascii_roots );

        return array_values( array_unique( $roots ) );
    }

    // ── AI Enrichment keyword search ────────────────────────────────────
    // Searches ONLY the AI-generated enrichment fields:
    //   _sellai_keywords  — potoczne synonimy, nazwy potoczne, odmiany
    //   _sellai_ai_desc   — opis zastosowania językiem klienta
    //
    // This function has the HIGHEST PRIORITY in the search pipeline.
    // It runs before keyword_search, taxonomy_search and RAG.
    // If a product's enrichment data contains the customer's query terms,
    // it surfaces that product immediately — regardless of its technical title.
    //
    // Multi-length roots + ASCII fallback provide language-agnostic
    // pseudo-stemming. No language dictionaries required.
    private static function ai_keyword_search( string $query, int $limit = 15, array $stemmed_keywords = [] ): array {
        if ( ! $query ) return [];

        // Tokenize with Query Analyzer (normalization, dedup, min-length)
        $words = SellAI_Query_Analyzer::extract_keywords( $query );
        $words = array_slice( $words, 0, 6 );
        if ( empty( $words ) ) return [];

        global $wpdb;

        $roots = self::generate_search_roots( $words, $stemmed_keywords );

        // ── SCORING: PREFIX matching for high-precision fields ──────────
        $score_parts  = [];
        $score_params = [];
        $where_parts  = [];
        $where_params = [];

        foreach ( $roots as $root ) {
            $esc  = $wpdb->esc_like( $root );
            $rlen = mb_strlen( $root );

            // _sellai_keywords: prefix match → 6 pts
            $score_parts[]  = "( CASE WHEN pm_kw.meta_value LIKE %s OR pm_kw.meta_value LIKE %s OR pm_kw.meta_value LIKE %s THEN 6 ELSE 0 END )";
            $score_params[] = "{$esc}%";     // starts with root
            $score_params[] = "% {$esc}%";   // root after space
            $score_params[] = "%,{$esc}%";   // root after comma (CSV)

            // _sellai_keywords: substring → 2 pts (only ≥ 5 chars)
            if ( $rlen >= 5 ) {
                $score_parts[]  = "( CASE WHEN pm_kw.meta_value LIKE %s THEN 2 ELSE 0 END )";
                $score_params[] = "%{$esc}%";
            }

            // _sellai_ai_desc: prefix match → 3 pts
            $score_parts[]  = "( CASE WHEN pm_desc.meta_value LIKE %s OR pm_desc.meta_value LIKE %s THEN 3 ELSE 0 END )";
            $score_params[] = "{$esc}%";
            $score_params[] = "% {$esc}%";

            // _sellai_ai_desc: substring → 1 pt (only ≥ 5 chars)
            if ( $rlen >= 5 ) {
                $score_parts[]  = "( CASE WHEN pm_desc.meta_value LIKE %s THEN 1 ELSE 0 END )";
                $score_params[] = "%{$esc}%";
            }

            // WHERE: prefix match in keywords OR description
            $where_parts[]  = "(pm_kw.meta_value LIKE %s OR pm_kw.meta_value LIKE %s OR pm_kw.meta_value LIKE %s)";
            $where_params[] = "{$esc}%";
            $where_params[] = "% {$esc}%";
            $where_params[] = "%,{$esc}%";
            $where_parts[]  = "(pm_desc.meta_value LIKE %s OR pm_desc.meta_value LIKE %s)";
            $where_params[] = "{$esc}%";
            $where_params[] = "% {$esc}%";
        }

        $score_expr   = implode( ' + ', $score_parts );
        $where_clause = implode( ' OR ', $where_parts );
        $min_score    = 2;
        $all_params   = array_merge( $score_params, $where_params, [ $min_score, $limit ] );

        // ── DEBUG: log root counts for diagnostics (no query text) ───────
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( "[SellAI] ai_keyword_search — words: " . count( $words ) . " | roots: " . count( $roots ) );
        }

        $visibility = self::search_visibility_sql( 'p' );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID,
                        ( {$score_expr} ) AS match_score
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm_kw
                         ON pm_kw.post_id  = p.ID
                        AND pm_kw.meta_key = '_sellai_keywords'
                 LEFT  JOIN {$wpdb->postmeta} pm_desc
                         ON pm_desc.post_id  = p.ID
                        AND pm_desc.meta_key = '_sellai_ai_desc'
                 WHERE p.post_type   = 'product'
                   AND p.post_status = 'publish'{$visibility}
                   AND pm_kw.meta_value != ''
                   AND ( {$where_clause} )
                 GROUP BY p.ID
                 HAVING match_score >= %d
                 ORDER BY match_score DESC
                 LIMIT %d",
                ...$all_params
            )
        );

        // ── DEBUG: log results + any SQL errors ─────────────────────────
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            if ( $wpdb->last_error ) {
                error_log( "[SellAI] ai_keyword_search SQL ERROR: {$wpdb->last_error}" );
            }
            $count = is_array( $rows ) ? count( $rows ) : 0;
            $top = $count > 0 ? implode( ', ', array_map( fn( $r ) => "ID:{$r->ID}(score:{$r->match_score})", array_slice( $rows, 0, 5 ) ) ) : 'none';
            error_log( "[SellAI] ai_keyword_search — results: {$count} | top: {$top}" );
        }

        if ( empty( $rows ) ) return [];

        return array_map( fn( $row ) => (int) $row->ID, $rows );
    }

    // ── Detect WC category slug from user query ──────────────────────────
    private static function detect_category_from_query( string $query ): string {
        if ( ! $query ) return '';
        $lower = mb_strtolower( $query );
        // Single query - get both name and slug in one call
        $cat_terms = get_terms( [
            'taxonomy'   => 'product_cat',
            'hide_empty' => true,
            'fields'     => 'all',
        ] );
        if ( is_wp_error( $cat_terms ) || empty( $cat_terms ) ) return '';
        // Sort by name length DESC so longer/more specific categories match first
        usort( $cat_terms, function( $a, $b ) { return mb_strlen( $b->name ) - mb_strlen( $a->name ); } );
        // First pass: exact diacritics match
        foreach ( $cat_terms as $term ) {
            $name = mb_strtolower( $term->name );
            if ( mb_strlen( $name ) >= 3 && mb_strpos( $lower, $name ) !== false ) {
                return $term->slug;
            }
        }
        // Second pass: ASCII fallback (diacritics removed)
        $lower_ascii = mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $lower ) );
        if ( $lower_ascii !== $lower ) {
            foreach ( $cat_terms as $term ) {
                $name_ascii = mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $term->name ) );
                if ( mb_strlen( $name_ascii ) >= 3 && mb_strpos( $lower_ascii, $name_ascii ) !== false ) {
                    return $term->slug;
                }
            }
        }
        // Third pass: common-prefix / inflection match (same as detect_category in query-analyzer).
        // Handles "rozdzielnicy" (genitive) → "Rozdzielnice" (category nominative plural).
        $query_tokens = array_filter(
            preg_split( '/[\s\-]+/', $lower_ascii, -1, PREG_SPLIT_NO_EMPTY ),
            fn( $t ) => mb_strlen( $t ) >= 5
        );
        if ( ! empty( $query_tokens ) ) {
            foreach ( $cat_terms as $term ) {
                $tname_ascii = mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $term->name ) );
                $cat_tokens  = array_filter(
                    preg_split( '/[\s\-]+/', $tname_ascii, -1, PREG_SPLIT_NO_EMPTY ),
                    fn( $t ) => mb_strlen( $t ) >= 5
                );
                foreach ( $cat_tokens as $ct ) {
                    foreach ( $query_tokens as $qt ) {
                        $min_len = min( mb_strlen( $qt ), mb_strlen( $ct ) );
                        $shared  = 0;
                        for ( $i = 0; $i < $min_len; $i++ ) {
                            if ( mb_substr( $qt, $i, 1 ) !== mb_substr( $ct, $i, 1 ) ) break;
                            $shared++;
                        }
                        if ( $shared >= 6 && $shared >= (int) round( $min_len * 0.8 ) ) {
                            return $term->slug;
                        }
                    }
                }
            }
        }
        return '';
    }

    // ── General/stock query detection ──────────────────────────────────
    // Used only as fallback when INTENT tag from GPT is not yet available (first message).
    // Heuristic: query has no SKU-like tokens, is short, and contains no specific product noun.
    // Language-agnostic: relies on absence of specificity rather than hardcoded phrases.
    private static function is_general_query( string $query ): bool {
        if ( ! $query ) return true;
        // Only truly vague queries count as general — e.g. "cześć", "pomoc", "co macie"
        // Short queries with a product word are SPECIFIC, not general
        // Removed the mb_strlen < 20 rule — "szukam rozdzielnic" is 18 chars but very specific
        // Queries with SKU-like tokens (contains digits+letters combo) are specific
        if ( preg_match( '/[A-Z]{2,}\d|\d[A-Z]{2,}|[A-Z]\d{2,}|\d{3,}[A-Z]/i', $query ) ) return false;
        return false; // default: treat as specific — better to send too many products than too few
    }

    // ── Stock helpers ──────────────────────────────────────────────────
    private static function get_stock_info( \WC_Product $product ): string {
        if ( $product->is_type( 'variable' ) ) {
            return self::get_variable_stock_info( $product );
        }
        return self::get_simple_stock_info( $product );
    }

    private static function get_simple_stock_info( \WC_Product $product ): string {
        $status = $product->get_stock_status();
        if ( $status === 'outofstock' ) return 'Stock:OUTOFSTOCK';
        if ( $status === 'onbackorder' ) return 'Stock:BACKORDER';
        if ( $product->managing_stock() ) {
            $qty = (int) $product->get_stock_quantity();
            return "Stock:INSTOCK({$qty}szt)";
        }
        return 'Stock:INSTOCK';
    }

    private static function get_variable_stock_info( \WC_Product $product ): string {
        $children = $product->get_children();
        if ( empty( $children ) ) return self::get_simple_stock_info( $product );

        $overall  = $product->is_in_stock() ? 'INSTOCK' : 'OUTOFSTOCK';
        $var_parts = [];
        foreach ( array_slice( $children, 0, 10 ) as $child_id ) {
            $var = wc_get_product( $child_id );
            if ( ! $var ) continue;
            $attrs = array_filter( $var->get_variation_attributes() );
            $label = implode( '/', $attrs ) ?: "#{$child_id}";
            $vstatus = $var->get_stock_status();
            if ( $vstatus === 'outofstock' ) {
                $s = 'OUTOFSTOCK';
            } elseif ( $vstatus === 'onbackorder' ) {
                $s = 'BACKORDER';
            } elseif ( $var->managing_stock() ) {
                $qty = (int) $var->get_stock_quantity();
                $s   = $qty > 0 ? "{$qty}units" : 'OUTOFSTOCK';
            } else {
                $s = 'INSTOCK';
            }
            $var_parts[] = "{$label}:{$s}";
        }
        return "Stock:{$overall}[" . implode( ',', $var_parts ) . "]";
    }

    // ── Product card data ──────────────────────────────────────────────
    public static function get_product_card_data( int $product_id ): array {
        $product = self::get_product_cached( $product_id );
        if ( ! self::is_public_product( $product ) ) return [];

        $status   = $product->get_stock_status();
        $in_stock = $product->is_purchasable()
                    && in_array( $status, [ 'instock', 'onbackorder' ], true );

        if ( $status === 'outofstock' ) {
            $stock_label = SellAI_I18n::get( 'unavailable' );
        } elseif ( $status === 'onbackorder' ) {
            $stock_label = SellAI_I18n::get( 'on_backorder' );
        } elseif ( $product->managing_stock() ) {
            $qty = (int) $product->get_stock_quantity();
            if ( $qty > 0 ) {
                $stock_label = sprintf( SellAI_I18n::get( 'in_stock_qty' ), $qty );
            } else {
                $stock_label = SellAI_I18n::get( 'unavailable' );
            }
        } else {
            $stock_label = SellAI_I18n::get( 'in_stock' );
        }

        // Short description for card
        $short = wp_strip_all_tags( $product->get_short_description() );
        $short = mb_substr( $short, 0, 120 );

        // Variant attributes for variable products
        $variants = [];
        $price_range_display = '';
        if ( $product->is_type( 'variable' ) ) {
            $price_min_raw = (float) $product->get_variation_price( 'min' );
            $price_max_raw = (float) $product->get_variation_price( 'max' );
            if ( $price_min_raw !== $price_max_raw ) {
                $price_range_display = wp_strip_all_tags( wc_price( $price_min_raw ) )
                    . ' - ' . wp_strip_all_tags( wc_price( $price_max_raw ) );
            }
            foreach ( $product->get_variation_attributes() as $attr_name => $options ) {
                $label   = wc_attribute_label( $attr_name );
                $opts    = [];
                foreach ( $options as $opt ) {
                    $term = get_term_by( 'slug', $opt, $attr_name );
                    $opts[] = $term ? $term->name : $opt;
                }
                if ( $label && $opts ) {
                    $variants[] = [
                        'name'     => $label,
                        'attr_key' => $attr_name,
                        'options'  => $opts,
                    ];
                }
            }
        }

        $card = [
            'id'            => $product_id,
            'name'          => html_entity_decode( $product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
            'price'         => $price_range_display ?: wp_strip_all_tags( wc_price( $product->get_price() ) ),
            'price_raw'     => (float) $product->get_price(),
            'url'           => get_permalink( $product_id ),
            'image'         => get_the_post_thumbnail_url( $product_id, 'woocommerce_thumbnail' ) ?: wc_placeholder_img_src(),
            'in_stock'      => $in_stock,
            'stock_label'   => $stock_label,
            'short_desc'    => $short,
            'type'          => $product->get_type(),
            'variants'      => $variants,
            'sku'           => $product->get_sku(),
        ];

        /**
         * Filters the extra fields of a product card in the chat. Only
         * 'delivery' is read: a plain-text line shown under the stock label
         * (e.g. "Ships today if you order by 14:00"); '' shows none. The
         * other fields cannot be changed here.
         *
         * @since 1.5.3
         *
         * @param array      $extra   [ 'delivery' => '' ].
         * @param WC_Product $product Product.
         * @param array      $card    Card data (read only).
         */
        $extra = apply_filters( 'sellai_product_card_extra', [ 'delivery' => '' ], $product, $card );
        if ( is_array( $extra ) && isset( $extra['delivery'] ) && is_scalar( $extra['delivery'] ) ) {
            $delivery = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $extra['delivery'] ) ) );
            if ( $delivery !== '' ) {
                $card['delivery'] = mb_substr( $delivery, 0, 160 );
            }
        }
        return $card;
    }

    /**
     * Get the product IDs that were included in the last catalog text.
     * Used as fallback when GPT doesn't output PRODUCT:[ID:xxx] tags.
     */
    public static function get_last_catalog_ids(): array {
        return self::$last_catalog_ids;
    }

    /** Returns OOS product IDs that exactly matched the query but were out of stock. */
    public static function get_oos_exact_match_ids(): array {
        return self::$oos_exact_match_ids;
    }

    public static function extract_product_recommendations( string $message ): array {
        $results = [];
        // Match: PRODUCT:[ID:123] | QTY:5 | REASON: some text  (any field order)
        if ( preg_match_all( '/PRODUCT:\[ID:(\d+)\]([^\n]*)/i', $message, $m ) ) {
            foreach ( $m[1] as $idx => $id ) {
                $line = $m[2][$idx] ?? '';
                // Extract QTY from this line if present
                $qty = 1;
                if ( preg_match( '/\|\s*QTY[:\s](\d+)/i', $line, $qm ) ) {
                    $qty = max( 1, (int) $qm[1] );
                } else {
                    // Fallback: look for ADD_TO_CART for this same ID in the message
                    if ( preg_match( '/ADD[_\s]?TO[_\s]?CART[:\s]\{?' . (int)$id . '\}?[:\s]QTY[:\s]\{?(\d+)\}?/i', $message, $am ) ) {
                        $qty = max( 1, (int) $am[1] );
                    }
                }
                // Extract REASON
                $reason = '';
                if ( preg_match( '/\|\s*REASON:\s*([^|\n]+)/i', $line, $rm ) ) {
                    $reason = trim( $rm[1] );
                }
                $results[] = [
                    'id'     => (int) $id,
                    'reason' => $reason,
                    'qty'    => $qty,
                ];
            }
        }
        // Backward compat: plain [ID:xxx] fallback
        if ( empty( $results ) && preg_match_all( '/\[ID:(\d+)\]/i', $message, $m2 ) ) {
            foreach ( array_unique( $m2[1] ) as $id ) {
                $results[] = [ 'id' => (int) $id, 'reason' => '', 'qty' => 1 ];
            }
        }
        return $results;
    }

    public static function extract_cart_actions( string $message ): array {
        $items = [];
        // Handle both ADD_TO_CART:123:QTY:20 and ADD_TO_CART:{123}:QTY:{20}
        if ( preg_match_all( '/ADD[_\s]?TO[_\s]?CART[:\s]\{?(\d+)\}?[:\s]QTY[:\s]\{?(\d+)\}?/i', $message, $m ) ) {
            foreach ( $m[1] as $idx => $id ) {
                $items[] = [ 'id' => (int) $id, 'qty' => max( 1, (int) $m[2][$idx] ) ];
            }
        }
        // Legacy: ADD_TO_CART:123 (no qty)
        if ( empty( $items ) && preg_match_all( '/ADD[_\s]?TO[_\s]?CART[:\s]\{?(\d+)\}?/i', $message, $m2 ) ) {
            foreach ( $m2[1] as $id ) {
                $items[] = [ 'id' => (int) $id, 'qty' => 1 ];
            }
        }
        return $items;
    }

    public static function extract_wishlist_actions( string $message ): array {
        $ids = [];
        if ( preg_match_all( '/ADD[_\s]?TO[_\s]?WISHLIST[:\s]\{?(\d+)\}?/i', $message, $m ) ) {
            foreach ( array_unique( $m[1] ) as $id ) {
                $ids[] = (int) $id;
            }
        }
        return $ids;
    }

    /**
     * Extract SORT directive emitted by GPT.
     * Formats: SORT:price_asc | SORT:price_desc | SORT:popularity | SORT:newest | SORT:clear
     */
    public static function extract_sort( string $reply ): array {
        $r = [ 'value' => '', 'found' => false ];
        if ( preg_match( '/SORT:(price_asc|price_desc|popularity|newest|clear)/i', $reply, $m ) ) {
            $r['value'] = strtolower( $m[1] );
            $r['found'] = true;
        }
        return $r;
    }

    /**
     * Extract INTENT directive emitted by GPT.
     * Formats: INTENT:specific | INTENT:followup | INTENT:general | INTENT:comparison | INTENT:faq
     */
    public static function extract_intent( string $reply ): array {
        $r = [ 'value' => '', 'found' => false ];
        if ( preg_match( '/INTENT:(specific|followup|general|comparison|faq)/i', $reply, $m ) ) {
            $r['value'] = strtolower( $m[1] );
            $r['found'] = true;
        }
        return $r;
    }

    /**
     * Extract PRICE_FILTER directive emitted by GPT.
     * Formats: PRICE_FILTER:max:200 | PRICE_FILTER:min:100 | PRICE_FILTER:range:100:500 | PRICE_FILTER:clear
     */
    public static function extract_price_filter( string $reply ): array {
        $r = [ 'min' => null, 'max' => null, 'found' => false, 'clear' => false ];
        if ( preg_match( '/PRICE_FILTER:clear/i', $reply ) ) {
            return array_merge( $r, [ 'found' => true, 'clear' => true ] );
        }
        if ( preg_match( '/PRICE_FILTER:range:([\d.,]+):([\d.,]+)/i', $reply, $m ) ) {
            return [ 'min' => (float) str_replace( ',', '.', $m[1] ), 'max' => (float) str_replace( ',', '.', $m[2] ), 'found' => true, 'clear' => false ];
        }
        if ( preg_match( '/PRICE_FILTER:max:([\d.,]+)/i', $reply, $m ) ) {
            return [ 'min' => null, 'max' => (float) str_replace( ',', '.', $m[1] ), 'found' => true, 'clear' => false ];
        }
        if ( preg_match( '/PRICE_FILTER:min:([\d.,]+)/i', $reply, $m ) ) {
            return [ 'min' => (float) str_replace( ',', '.', $m[1] ), 'max' => null, 'found' => true, 'clear' => false ];
        }
        return $r;
    }

    /** Purchase stages of the STAGE tag, in funnel order. */
    const STAGES = [ 'browsing', 'comparing', 'deciding', 'ready' ];

    /** Most quick-reply options sent to the widget. */
    const QUICK_REPLIES_MAX = 5;

    /** Longest quick-reply option, in characters. */
    const QUICK_REPLY_MAX_LENGTH = 60;

    /**
     * Whether the AI tags each answer with the visitor's purchase stage (STAGE tag).
     * Off unless an add-on enables it, e.g. Sell.AI Pro intent detection.
     */
    public static function stage_detection_enabled(): bool {
        /**
         * Filters whether the chat prompt asks for a STAGE tag and the answer is
         * classified as browsing / comparing / deciding / ready (same API call).
         *
         * @since 1.5.0
         *
         * @param bool $enabled Default false.
         */
        return (bool) apply_filters( 'sellai_stage_detection_enabled', false );
    }

    /**
     * Whether the AI may offer tappable answers (QUICK_REPLIES tag) shown as
     * chips in the widget. Off unless an add-on enables it (Sell.AI Pro guided selling).
     */
    public static function quick_replies_enabled(): bool {
        /**
         * Filters whether the chat prompt explains the QUICK_REPLIES tag and the
         * parsed options are sent to the widget.
         *
         * @since 1.5.0
         *
         * @param bool $enabled Default false.
         */
        return (bool) apply_filters( 'sellai_quick_replies_enabled', false );
    }

    /**
     * Whether the AI suggests what the customer may ask next (FOLLOW_UPS tag),
     * shown as chips under the answer (2.1; option "Follow-up questions").
     */
    public static function follow_ups_enabled(): bool {
        /**
         * Filters whether the chat prompt asks for FOLLOW_UPS and the parsed
         * questions are sent to the widget.
         *
         * @since 2.1.0
         *
         * @param bool $enabled The "Follow-up questions" option (default on).
         */
        return (bool) apply_filters( 'sellai_follow_ups_enabled', (bool) SellAI_Options::get( 'follow_ups', 1 ) );
    }

    /**
     * Questions of a FOLLOW_UPS tag: validated like quick replies, at most 3.
     *
     * @return string[]
     */
    public static function extract_follow_ups( string $reply ): array {
        if ( ! preg_match( '/\bFOLLOW_UPS:[ \t]*([^\n]*)/', $reply, $m ) ) {
            return [];
        }
        $line = trim( $m[1] );
        if ( str_starts_with( $line, '[' ) && str_ends_with( $line, ']' ) ) {
            $line = str_replace( '","', '|', str_replace( '", "', '|', substr( $line, 1, -1 ) ) );
        }
        return array_slice( self::sanitize_quick_replies( explode( '|', $line ) ), 0, 3 );
    }

    /**
     * Purchase stage from a STAGE tag ('' = none or not a known stage).
     */
    public static function extract_stage( string $reply ): string {
        if ( preg_match( '/\bSTAGE:\s*(browsing|comparing|deciding|ready)\b/i', $reply, $m ) ) {
            return strtolower( $m[1] );
        }
        return '';
    }

    /**
     * Options of a QUICK_REPLIES tag, validated (see sanitize_quick_replies()).
     *
     * @return string[]
     */
    public static function extract_quick_replies( string $reply ): array {
        if ( ! preg_match( '/\bQUICK_REPLIES:[ \t]*([^\n]*)/', $reply, $m ) ) {
            return [];
        }
        $line = trim( $m[1] );
        // Tolerate a JSON-like list: ["A", "B"].
        if ( str_starts_with( $line, '[' ) && str_ends_with( $line, ']' ) ) {
            $line = str_replace( '","', '|', str_replace( '", "', '|', substr( $line, 1, -1 ) ) );
        }
        return self::sanitize_quick_replies( explode( '|', $line ) );
    }

    /**
     * Quick-reply options from the model (untrusted): plain text, single
     * line, 1-QUICK_REPLY_MAX_LENGTH characters, no directive tags, unique,
     * at most QUICK_REPLIES_MAX. Invalid options are dropped, not shortened.
     *
     * @param mixed $options Raw options.
     * @return string[]
     */
    public static function sanitize_quick_replies( $options ): array {
        $out  = [];
        $seen = [];
        foreach ( is_array( $options ) ? $options : [] as $option ) {
            if ( ! is_scalar( $option ) ) {
                continue;
            }
            $text = wp_strip_all_tags( (string) $option );
            $text = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $text );
            $text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
            $text = trim( $text, " \"'`*-•" );
            if ( $text === '' || mb_strlen( $text ) > self::QUICK_REPLY_MAX_LENGTH ) {
                continue;
            }
            if ( preg_match( '/\[ID:|\b(?:PRODUCT|ADD_TO_CART|ADD_TO_WISHLIST|SET_QTY|LEAD_CAPTURE|PRICE_FILTER|SORT|INTENT|STAGE|QUICK_REPLIES|FOLLOW_UPS)\s*:/', $text ) ) {
                continue;
            }
            $key = mb_strtolower( $text );
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            $out[]        = $text;
            if ( count( $out ) >= self::QUICK_REPLIES_MAX ) {
                break;
            }
        }
        return $out;
    }

    public static function extract_set_qty( string $message ): ?int {
        if ( preg_match( '/SET_QTY[:\s]\{?(\d+)\}?/i', $message, $m ) ) {
            $qty = (int) $m[1];
            return $qty > 0 ? $qty : null;
        }
        return null;
    }

    public static function clean_message( string $message ): string {
        // Remove ADD_TO_CART directives
        $message = preg_replace( '/ADD[_\s]?TO[_\s]?CART[:\s]\{?\d+\}?(?:[:\s]QTY[:\s]\{?\d+\}?)?\s*/i', '', $message );
        // Remove ADD_TO_WISHLIST directives
        $message = preg_replace( '/ADD[_\s]?TO[_\s]?WISHLIST[:\s]\{?\d+\}?\s*/i', '', $message );
        // Remove SET_QTY directives
        $message = preg_replace( '/SET_QTY[:\s]\{?\d+\}?\s*/i', '', $message );
        // Remove LEAD_CAPTURE
        $message = preg_replace( '/LEAD_CAPTURE\s*/i', '', $message );
        // Remove signal tags — never shown to user
        $message = preg_replace( '/PRICE_FILTER:[^\n]*\n?/i', '', $message );
        $message = preg_replace( '/SORT:[^\n]*\n?/i',         '', $message );
        $message = preg_replace( '/INTENT:[^\n]*\n?/i',       '', $message );
        $message = preg_replace( '/\bSTAGE:\s*(?:browsing|comparing|deciding|ready)\b[^\n]*\n?/i', '', $message );
        $message = preg_replace( '/\bSTAGE:[^\n]*\n?/',        '', $message );
        $message = preg_replace( '/\bQUICK_REPLIES:[^\n]*\n?/', '', $message );
        $message = preg_replace( '/\bFOLLOW_UPS:[^\n]*\n?/', '', $message );
        // Remove PRODUCT: lines
        $message = preg_replace( '/PRODUCT:\[ID:\d+\][^\n]*\n?/i', '', $message );
        // Remove bare [ID:xxx] references that GPT may write inline
        $message = preg_replace( '/\[ID:\d+\]/i', '', $message );
        // Strip "I found N matching products" intro sentences in all supported languages
        $message = preg_replace( '/^(?:'
            . 'Znalaz[łl]em\s+\d+\s+pasuj[aą]cych\s+produkt[oó]w'  // PL
            . '|I\s+found\s+\d+\s+matching\s+products?'              // EN
            . '|Fand\s+\d+\s+passende\s+Produkte'                    // DE
            . '|He\s+encontrado\s+\d+\s+productos?'                  // ES
            . '|J\'ai\s+trouvé\s+\d+\s+produits?'                   // FR
            . '|Ho\s+trovato\s+\d+\s+prodotti'                       // IT
            . '|Ik\s+heb\s+\d+\s+(?:passende\s+)?producten\s+gevonden' // NL
            . '|Nalezl\s+jsem\s+\d+\s+produkt[ůu]'                  // CS
            . '|Encontrei\s+\d+\s+produtos?'                         // PT
            . '|Jag\s+hittade\s+\d+\s+(?:matchande\s+)?produkter'   // SV
            . ')[.!]?\s*/iu', '', $message );
        // Clean up blank lines
        $message = preg_replace( '/\n{3,}/', "\n\n", $message );
        return trim( $message );
    }
}
