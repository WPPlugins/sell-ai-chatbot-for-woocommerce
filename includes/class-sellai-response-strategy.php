<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Response_Strategy — Dynamic Response Prompt Injector
 *
 * Generates a "## RESPONSE CONTEXT" section that is PREPENDED to the
 * system prompt.  This section instructs the AI which intro phrase to use
 * based on the detected conversation intent and product count.
 *
 * The AI still writes the full response — this class only constrains the
 * *style* of the opening sentence to avoid the generic "Oto Twoje produkty".
 *
 * Usage (in handle_chat / handle_chat_stream, AFTER build_system_prompt()):
 *
 *   $catalog_ids   = SellAI_Product_Context::get_last_catalog_ids();
 *   $product_count = count( $catalog_ids );
 *   $is_approx     = SellAI_Product_Context::is_approximate();
 *   $intent        = SellAI_Conversation_Intent::classify( $user_message, $analysis, $product_count, $is_approx );
 *   $system        = SellAI_Response_Strategy::get_prompt_injection( $intent, $product_count ) . $system;
 */
class SellAI_Response_Strategy {

    /**
     * Build the ## RESPONSE CONTEXT section to prepend to the system prompt.
     *
     * @param  array $intent_result  From SellAI_Conversation_Intent::classify().
     * @param  int   $product_count  Number of products in the catalog.
     * @return string
     */
    public static function get_prompt_injection( array $intent_result, int $product_count, array $oos_match_ids = [] ): string {

        $intent     = $intent_result['intent']     ?? SellAI_Conversation_Intent::GENERAL_PRODUCT_SEARCH;
        $sku_count  = $intent_result['sku_count']  ?? 0;
        $quantities = $intent_result['quantities'] ?? [];

        $p  = "## RESPONSE CONTEXT — OVERRIDE ALL PREVIOUS PATTERNS\n";
        $p .= "⚠ YOUR VERY FIRST SENTENCE (before any PRODUCT tags) MUST match the REQUIRED OPENING below.\n";
        $p .= "This overrides any phrase from conversation history. Do NOT copy old openings from previous turns.\n";
        $p .= "Adapt the example to the customer's detected language.\n\n";

        // ── OOS exact match notice ───────────────────────────────────────────
        if ( ! empty( $oos_match_ids ) ) {
            $p .= "## OUT-OF-STOCK EXACT MATCH NOTICE\n";
            $p .= "Products marked OUTOFSTOCK in the catalog EXACTLY match the customer's query but are currently unavailable.\n";
            $p .= "REQUIRED: Acknowledge them by name as matching products, state they are out of stock,\n";
            $p .= "then present the remaining INSTOCK products as available alternatives.\n";
            $p .= "REQUIRED OPENING (overrides the switch cases below):\n";
            $p .= "  PL: 'Znalazłem [nazwa produktu], jednak [jest/są] aktualnie niedostępn[y/e] na magazynie. Oto dostępne alternatywy:'\n";
            $p .= "  EN: 'I found [product name] matching your query, but [it is/they are] currently out of stock. Here are available alternatives:'\n";
            $p .= "  DE: 'Ich habe [Produktname] gefunden, aber [es ist/sie sind] derzeit nicht auf Lager. Hier sind verfügbare Alternativen:'\n";
            $p .= "NEVER say the store does not carry this product type — it does, just not currently in stock.\n\n";
        }

        switch ( $intent ) {

            // ── SKU / catalog code search ────────────────────────────────────
            case SellAI_Conversation_Intent::SKU_SEARCH:
                $p .= "QUERY TYPE: Customer searched by exact product code / SKU.\n";
                $p .= "PRODUCTS FOUND: {$product_count}\n";
                $p .= "REQUIRED OPENING:\n";
                $p .= "  PL: 'Znalazłem produkt o podanym kodzie.'\n";
                $p .= "  EN: 'I found the product with that code.'\n";
                $p .= "  DE: 'Ich habe das Produkt mit dem angegebenen Code gefunden.'\n";
                $p .= "Do NOT start with 'Oto Twoje produkty', 'Here are your products' or similar.\n";
                break;

            // ── Multiple SKUs / codes in one message ─────────────────────────
            case SellAI_Conversation_Intent::MULTI_SKU_SEARCH:
                $p .= "QUERY TYPE: Customer searched for MULTIPLE product codes simultaneously.\n";
                $p .= "PRODUCTS FOUND: {$product_count} (one per code requested)\n";
                $p .= "REQUIRED OPENING:\n";
                $p .= "  PL: 'Znalazłem produkty o podanych kodach.'\n";
                $p .= "  EN: 'I found the products for the requested codes.'\n";
                $p .= "  DE: 'Ich habe die Produkte zu den angegebenen Codes gefunden.'\n";
                $p .= "List ALL found products. Do not reduce or filter the list.\n";
                $p .= "Do NOT start with 'Oto Twoje produkty' or similar generic phrases.\n";
                break;

            // ── Order list (Nx SKU pattern) ──────────────────────────────────
            case SellAI_Conversation_Intent::ORDER_LIST:
                $line_count = count( $quantities );
                $p .= "QUERY TYPE: Customer submitted an ORDER LIST with quantities ({$line_count} line item(s)).\n";
                $p .= "PRODUCTS FOUND: {$product_count}\n";
                $p .= "REQUIRED OPENING:\n";
                $p .= "  PL: 'Widzę listę produktów z ilościami. Sprawdzam dostępność:'\n";
                $p .= "  EN: 'I see an order list with quantities. Checking availability:'\n";
                $p .= "  DE: 'Ich sehe eine Bestellliste mit Mengen. Ich prüfe die Verfügbarkeit:'\n";
                $p .= "When listing products, honour the quantities from the customer's list.\n";
                $p .= "Do NOT start with 'Oto Twoje produkty' or similar.\n";
                break;

            // ── No results ───────────────────────────────────────────────────
            case SellAI_Conversation_Intent::NO_RESULTS:
                $p .= "QUERY TYPE: Search returned NO exact match. Catalog may contain approximate alternatives.\n";
                $p .= "REQUIRED OPENING:\n";
                $p .= "  PL: 'Nie znalazłem dokładnie takiego produktu. Oto najbardziej zbliżone produkty:'\n";
                $p .= "  EN: 'I could not find an exact match. Here are the closest products I found:'\n";
                $p .= "  DE: 'Ich konnte kein genaues Ergebnis finden. Hier sind die ähnlichsten Produkte:'\n";
                $p .= "Show any catalog products as alternatives. Never say 'we don't have it'.\n";
                break;

            // ── Approximate / closest-match results ─────────────────────────
            case SellAI_Conversation_Intent::UNCERTAIN_MATCH:
                $p .= "QUERY TYPE: No exact match — results are approximate/closest alternatives.\n";
                $p .= "PRODUCTS FOUND: {$product_count} (approximate)\n";
                $p .= "REQUIRED OPENING:\n";
                $p .= "  PL: 'Nie znalazłem dokładnie tego, czego szukasz. Oto najbardziej zbliżone produkty:'\n";
                $p .= "  EN: 'I did not find an exact match. Here are the most similar products available:'\n";
                $p .= "  DE: 'Ich habe kein genaues Ergebnis gefunden. Hier sind die ähnlichsten Produkte:'\n";
                $p .= "Present all catalog products as similar alternatives.\n";
                break;

            // ── Price constraint refinement ───────────────────────────────────
            case SellAI_Conversation_Intent::PRICE_CONSTRAINT:
                if ( $product_count === 0 ) {
                    $p .= "QUERY TYPE: PRICE CONSTRAINT — customer set a budget/price limit on their previous search.\n";
                    $p .= "RESULT: No products found within that price range.\n";
                    $p .= "REQUIRED OPENING:\n";
                    $p .= "  PL: 'Niestety nie znalazłem produktów w tej cenie.'\n";
                    $p .= "  EN: 'Unfortunately I did not find any products within that budget.'\n";
                    $p .= "  DE: 'Leider habe ich keine Produkte in diesem Preisrahmen gefunden.'\n";
                    $p .= "After the opening, suggest alternatives: a slightly higher budget, smaller/simpler\n";
                    $p .= "models, or related products from adjacent categories.\n";
                    $p .= "NEVER say the store does not carry the product type.\n";
                } else {
                    $p .= "QUERY TYPE: PRICE CONSTRAINT — customer refined their previous search with a price/budget limit.\n";
                    $p .= "PRODUCTS FOUND: {$product_count} (filtered by price)\n";
                    $p .= "REQUIRED OPENING:\n";
                    $p .= "  PL: 'Znalazłem produkty dostępne w podanym budżecie:'\n";
                    $p .= "  EN: 'Here are the products available within your budget:'\n";
                    $p .= "  DE: 'Hier sind die Produkte im angegebenen Preisrahmen:'\n";
                    $p .= "Do NOT say 'I found X matching products' — say 'within your budget' or equivalent.\n";
                    $p .= "Do NOT start a new search. These are FILTERED results from the previous query.\n";
                }
                break;

            // ── General product search (default) ─────────────────────────────
            case SellAI_Conversation_Intent::GENERAL_PRODUCT_SEARCH:
            default:
                if ( $product_count === 0 ) {
                    $p .= "QUERY TYPE: General search — no products found.\n";
                    $p .= "REQUIRED OPENING: Inform customer politely that no match was found and suggest\n";
                    $p .= "  alternative keywords or ask clarifying questions.\n";
                } elseif ( $product_count === 1 ) {
                    $p .= "QUERY TYPE: General product search — exactly 1 result.\n";
                    $p .= "REQUIRED OPENING:\n";
                    $p .= "  PL: 'Znalazłem jeden pasujący produkt.'\n";
                    $p .= "  EN: 'I found one matching product.'\n";
                    $p .= "  DE: 'Ich habe ein passendes Produkt gefunden.'\n";
                } else {
                    $p .= "QUERY TYPE: General product search — {$product_count} results.\n";
                    $p .= "REQUIRED OPENING:\n";
                    $p .= "  PL: 'Znalazłem " . self::product_phrase_pl( $product_count ) . "'\n";
                    $p .= "  EN: 'I found {$product_count} matching products.'\n";
                    $p .= "  DE: 'Ich habe {$product_count} passende Produkte gefunden.'\n";
                }
                $p .= "Do NOT use the phrase 'Oto Twoje produkty', 'Oto produkty' or 'Here are your products'.\n";
                break;
        }

        $p .= "\nFORBIDDEN OPENING PHRASES — starting with ANY of these is an error:\n";
        $p .= "  - 'Oto Twoje produkty'\n";
        $p .= "  - 'Oto produkty, które znalazłem'\n";
        $p .= "  - 'Oto produkty, które znalazłem dla Ciebie'\n";
        $p .= "  - 'Here are your products'\n";
        $p .= "  - 'Here are the products I found'\n";
        $p .= "  - 'Voici les produits'\n";
        $p .= "  - 'Hier sind die Produkte'\n";
        $p .= "After the REQUIRED OPENING above, continue normally.\n\n";

        return $p;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Polish grammatical product count phrase. */
    private static function product_phrase_pl( int $n ): string {
        if ( $n === 1 ) return '1 pasujący produkt.';
        if ( $n >= 2 && $n <= 4 ) return "{$n} pasujące produkty.";
        return "{$n} pasujących produktów.";
    }
}
