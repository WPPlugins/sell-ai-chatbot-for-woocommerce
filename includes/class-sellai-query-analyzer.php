<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Query_Analyzer
 *
 * Analyzes raw user input and produces a normalized, structured query
 * that the product search pipeline can work with.
 *
 * Entirely language-agnostic: no hardcoded industry dictionaries,
 * no hardcoded product names. Works for any WooCommerce store.
 *
 * The analyzer covers:
 *   1. Normalization — strips universal intent prefixes ("szukam", "show me", etc.)
 *   2. Keyword extraction — meaningful tokens after normalization
 *   3. Price parsing — regex across multiple languages
 *   4. Category hint — live WC taxonomy lookup (not a static list)
 *   5. Synonym expansion — auto-generated from store's own WC data
 */
class SellAI_Query_Analyzer {

    // ── Universal intent prefixes (multi-language, language-agnostic search words)
    // These are NOT product keywords — they express user intent, not product attributes.
    // Removing them improves keyword precision without losing product signal.
    private static $intent_prefixes = [
        // Polish
        'szukam','szukam czegoś','szukam produktu','szukam towaru','szukałem','szukałam',
        'pokaż mi','pokaż','pokaż proszę','czy macie','czy mają','czy jest','czy są',
        'mam ochotę na','chcę kupić','chcę dostać','chciałbym','chciałabym','chcę',
        'potrzebuję','potrzebuje','potrzebny mi','potrzebna mi','potrzebne mi',
        'polecacie coś na','polecacie','polec mi','polecasz','polec coś',
        'macie coś na','macie coś do','macie coś w stylu','macie coś podobnego do',
        'macie','mielibyście','czy sprzedajecie','sprzedajecie','dajcie mi',
        'poproszę o','poproszę','proszę o','proszę pokazać','proszę mi polecić',
        'co macie','co masz','co polecacie','co polecasz',
        'interesuje mnie','interesują mnie','patrzę na','szukam czegoś jak',
        'coś podobnego do','podobne do','takie jak','w stylu',
        // English
        'i am looking for','im looking for','looking for','i need','need a','need an','need some',
        'show me','can you show','do you have','do you sell','have you got',
        'i want to buy','i want','want a','want an','want some','i would like',
        'i\'d like','can i get','can i buy','is there','are there','do you carry',
        'got any','got some','find me','help me find','looking to buy',
        'searching for','search for','give me','suggest me','recommend me',
        'any recommendations for','recommend a','recommend an','recommend some',
        "what's available","what is available",'tell me about','what about',
        // German
        'ich suche','suche','zeig mir','zeigen sie mir','haben sie','habt ihr',
        'ich brauche','brauche','ich möchte','möchte','ich hätte gerne',
        'gibt es','gibt\'s','empfehlen sie','können sie mir','ich will',
        // French
        'je cherche','cherche','montrez-moi','avez-vous','vous avez',
        "j'ai besoin de","j'ai besoin d'",'je voudrais','je veux','pouvez-vous me',
        "qu'est-ce que vous avez",'recommandez-moi',
        // Spanish
        'estoy buscando','busco','muéstrame','tienes','tienen','tienen algo',
        'necesito','quiero comprar','quiero','me gustaría','me recomiendas',
        'hay algo','buscar','recomiéndame',
        // Ukrainian / Russian
        'шукаю','покажіть','покажи','є у вас','чи є','хочу купити','хочу',
        'мені потрібно','потрібно','ищу','покажите','есть ли','хочу купить',
        'мне нужно','нужно',
    ];

    /**
     * Full analysis of a user query.
     *
     * Returns:
     *   original          string    — unchanged input
     *   normalized         string    — after stripping intent prefixes + full normalization
     *   keywords           array     — meaningful tokens (≥ 3 chars)
     *   stemmed_keywords   array     — stemmed tokens (via SellAI_Query_Normalizer)
     *   expanded_keywords  array     — keywords expanded with synonyms
     *   price_min          float|null
     *   price_max          float|null
     *   category_slug      string    — best WC category slug match ('' = none found)
     *   has_price          bool      — shortcut flag
     *   language           string    — detected language code
     */
    public static function analyze( string $query ): array {
        // Step 1: Strip intent prefixes (existing logic)
        $intent_stripped = self::normalize( $query );

        // Step 2: Full normalization via new normalizer
        $norm_result = SellAI_Query_Normalizer::normalize( $intent_stripped );

        // Step 3: Extract keywords (existing method for backward compat)
        $keywords = self::extract_keywords( $intent_stripped );

        // Step 4: Get stemmed keywords from normalizer
        $stemmed = $norm_result['stemmed'];

        // Step 5: Merge keywords + stemmed for broader search
        $all_keywords = array_values( array_unique( array_merge( $keywords, $stemmed ) ) );

        // Step 6: Price and category detection (on original query)
        $price         = self::extract_price( $query );
        $category_slug = self::detect_category( $intent_stripped );

        // Step 7: Strip detected price values from keyword list to avoid noise.
        // e.g. "rozdzielnic do 200 zł" → price_max=200, but "200" must not remain
        // as a search keyword or it will match unrelated products containing that number.
        if ( $price['max'] !== null ) {
            $pv = (string) (int) $price['max'];
            $all_keywords = array_values( array_filter( $all_keywords, fn( $k ) => $k !== $pv ) );
        }
        if ( $price['min'] !== null ) {
            $pv = (string) (int) $price['min'];
            $all_keywords = array_values( array_filter( $all_keywords, fn( $k ) => $k !== $pv ) );
        }

        // Step 8: Expand with synonyms
        $expanded = SellAI_Synonym_Engine::expand( $all_keywords, $norm_result['tokens'] );

        // Step 9: Re-try category detection using synonym-expanded terms.
        // Synonym expansion pulls WC taxonomy terms, so "rozdzielnicy" (genitive)
        // may expand to include "rozdzielnice" (the actual category name) → exact match.
        // This is more semantically correct than pure prefix/string matching.
        if ( ! $category_slug && ! empty( $expanded ) ) {
            $category_slug = self::detect_category( implode( ' ', $expanded ) );
        }

        return [
            'original'          => $query,
            'normalized'        => $intent_stripped,
            'normalized_clean'  => $norm_result['normalized'],
            'keywords'          => $all_keywords,
            'stemmed_keywords'  => $stemmed,
            'expanded_keywords' => $expanded,
            'raw_tokens'        => $norm_result['tokens'],
            'price_min'         => $price['min'],
            'price_max'         => $price['max'],
            'category_slug'     => $category_slug,
            'has_price'         => ( $price['min'] !== null || $price['max'] !== null ),
            'language'          => $norm_result['language'],
        ];
    }

    /**
     * Normalize query: strip universal intent prefixes, collapse whitespace.
     * Keeps all product keywords intact; only removes "searching intent" preamble.
     */
    public static function normalize( string $query ): string {
        if ( ! $query ) return '';
        $q = trim( $query );

        // Sort longest first so we don't partially strip shorter prefixes first
        $sorted = self::$intent_prefixes;
        usort( $sorted, fn( $a, $b ) => mb_strlen( $b ) - mb_strlen( $a ) );

        $lower = mb_strtolower( $q );
        foreach ( $sorted as $prefix ) {
            $plen = mb_strlen( $prefix );
            if ( mb_substr( $lower, 0, $plen ) === $prefix ) {
                // Check that the next char after prefix is whitespace or end
                $next = mb_substr( $lower, $plen, 1 );
                if ( $next === '' || $next === ' ' || $next === ',' || $next === ':' ) {
                    $q = mb_substr( $q, $plen );
                    $q = ltrim( $q, " \t\n\r,:" );
                    // Rebuild lower for next pass (a query may start with multiple prefixes)
                    $lower = mb_strtolower( $q );
                }
            }
        }

        // Remove leading/trailing punctuation, collapse multiple spaces
        $q = preg_replace( '/\s+/', ' ', $q );
        $q = trim( $q, " \t.,;:?!" );

        // Capitalize first letter to keep natural presentation
        return mb_strlen( $q ) > 0 ? mb_strtoupper( mb_substr( $q, 0, 1 ) ) . mb_substr( $q, 1 ) : '';
    }

    /**
     * Check if the message starts with an intent prefix (e.g. "szukam", "looking for").
     * Messages with intent prefixes are NEW product searches, not follow-ups.
     */
    public static function has_intent_prefix( string $query ): bool {
        if ( ! $query ) return false;
        $lower = mb_strtolower( trim( $query ) );

        $sorted = self::$intent_prefixes;
        usort( $sorted, fn( $a, $b ) => mb_strlen( $b ) - mb_strlen( $a ) );

        foreach ( $sorted as $prefix ) {
            $plen = mb_strlen( $prefix );
            if ( mb_substr( $lower, 0, $plen ) === $prefix ) {
                $next = mb_substr( $lower, $plen, 1 );
                if ( $next === '' || $next === ' ' || $next === ',' || $next === ':' ) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Extract meaningful keywords from a normalized query string.
     * Returns lowercased tokens, ≥ 3 chars, deduped.
     * No stopword list — RAG handles semantic relevance.
     */
    public static function extract_keywords( string $normalized_query ): array {
        if ( ! $normalized_query ) return [];
        // Split on whitespace and common punctuation
        $tokens = preg_split( '/[\s\-\/,;:]+/u', mb_strtolower( $normalized_query ) );
        $keywords = [];
        foreach ( $tokens as $t ) {
            $t = trim( $t, '.,;:?"\'()[]{}'  );
            if ( mb_strlen( $t ) < 3 ) continue;
            $keywords[] = $t;

            // ── ALPHANUMERIC SPLIT (e.g. "b10" → also "b 10") ──────────────
            // Electrical part codes are written inconsistently:
            //   user types "b10", catalog title says "B 10A" (with space)
            //   user types "16a", catalog says "16 A" or "16A"
            // We generate a spaced variant by inserting a space at every
            // letter→digit or digit→letter boundary, then add it as an
            // extra keyword so LIKE '%b 10%' also runs alongside '%b10%'.
            // Pattern: one or more letters followed by digits, or vice-versa.
            if ( preg_match( '/[a-z][0-9]|[0-9][a-z]/', $t ) ) {
                // Insert space at each letter↔digit boundary
                $spaced = preg_replace( '/([a-z])([0-9])/', '$1 $2', $t );
                $spaced = preg_replace( '/([0-9])([a-z])/', '$1 $2', $spaced );
                if ( $spaced !== $t && mb_strlen( $spaced ) >= 3 ) {
                    $keywords[] = $spaced; // "b 10", "16 a", "10 ka" etc.
                }
            }
        }
        // ── COMPOUND PRODUCT CODE RECONSTRUCTION ──────────────────────────────
        // Problem: "b 10 legrand" splits into ["b"(1), "10"(2), "legrand"(7)].
        //          "b" and "10" are both below the 3-char minimum → discarded.
        //          Only "legrand" survives, producing wrong/irrelevant search results.
        //
        // Fix: scan raw token pairs in the original string. When a 1–3 char letter
        // token is immediately followed by a 1–4 char digit token (optional trailing
        // letter for suffixes like "16A", "63M"), combine them into a compound code
        // and add it as an additional keyword.
        //
        // Examples: "b 10" → "b10", "c 16" → "c16", "3 p" → "3p", "16 a" → "16a"
        // This runs on the RAW normalized input (before split-by-punctuation) to
        // correctly handle space-separated pairs.
        $raw_tokens = preg_split( '/\s+/u', mb_strtolower( $normalized_query ), -1, PREG_SPLIT_NO_EMPTY );
        for ( $i = 0, $n = count( $raw_tokens ) - 1; $i < $n; $i++ ) {
            $t1 = trim( $raw_tokens[ $i ],     '.,;:?"\'()[]{}-' );
            $t2 = trim( $raw_tokens[ $i + 1 ], '.,;:?"\'()[]{}-' );
            // Pattern A: 1-3 letters + 1-4 digits (optional trailing letter): b10, c16, 3p
            if ( preg_match( '/^[a-z]{1,3}$/u', $t1 ) && preg_match( '/^\d{1,4}[a-z]?$/u', $t2 ) ) {
                $compound = $t1 . $t2;
                if ( mb_strlen( $compound ) >= 2 ) {
                    $keywords[] = $compound;
                }
            }
            // Pattern B: 1-4 digits + 1-3 letters: 16a, 32b, 10ka
            if ( preg_match( '/^\d{1,4}$/u', $t1 ) && preg_match( '/^[a-z]{1,3}$/u', $t2 ) ) {
                $compound = $t1 . $t2;
                if ( mb_strlen( $compound ) >= 2 ) {
                    $keywords[] = $compound;
                }
            }
        }

        return array_values( array_unique( $keywords ) );
    }

    /**
     * Extract price range from query using purely structural (language-agnostic) patterns.
     *
     * Detects ONLY number + currency symbol/code combinations — no language-specific
     * keywords ("do", "max", "unter", "budget", etc.).  This makes the method work
     * correctly across all languages and locales.
     *
     * Supported patterns (all case-insensitive):
     *   Group 1 — range:   100-500 zł,  100–500 EUR,  $100-$500
     *   Group 2 — symbol before number:  $200,  €300,  £150
     *   Group 3 — number before currency code/symbol:  200 zł,  200EUR,  300$,  200 pln
     *
     * Default direction: MAX (customer expressing a budget cap).
     * Range: sets both min and max.
     */
    public static function extract_price( string $query ): array {
        $lower = mb_strtolower( $query );
        $min   = null;
        $max   = null;

        // Shared sub-patterns
        $num      = '(\d[\d\s,.]*)';
        $sym      = '(?:\$|€|£|¥)';
        $iso      = '(?:zł|zl|pln|eur?o?|usd?|gbp|czk|kč|kc|chf|nok|sek|dkk)';
        $any_cur  = "(?:{$sym}|{$iso})";

        // Group 1 — numeric range with optional trailing currency:  100-500 zł  /  100–500
        // Must have a clear separator between two numbers (dash or en-dash).
        if ( preg_match(
            '/' . $num . '\s*[-–]\s*' . $num . '(?:\s*' . $any_cur . ')?/iu',
            $lower, $m
        ) ) {
            $a = (float) preg_replace( '/[\s,]/', '', $m[1] );
            $b = (float) preg_replace( '/[\s,]/', '', $m[2] );
            if ( $a > 0 && $b > 0 ) {
                $min = min( $a, $b );
                $max = max( $a, $b );
                return compact( 'min', 'max' );
            }
        }

        // Group 2 — currency symbol BEFORE number:  $200,  €300,  £150
        if ( preg_match( '/' . $sym . '\s*' . $num . '/u', $lower, $m ) ) {
            $max = (float) preg_replace( '/[\s,]/', '', $m[1] );
            return compact( 'min', 'max' );
        }

        // Group 3 — number BEFORE currency code or symbol:  200 zł,  200EUR,  300$,  200 PLN
        if ( preg_match( '/' . $num . '\s*' . $any_cur . '/iu', $lower, $m ) ) {
            $max = (float) preg_replace( '/[\s,]/', '', $m[1] );
            return compact( 'min', 'max' );
        }

        return compact( 'min', 'max' );
    }

    /**
     * Detect whether a message contains ONLY a price expression (no product keywords).
     *
     * Strips structural price expressions (number + currency) and counts remaining
     * tokens of ≥ 4 chars. Returns true when ≤ 1 such token remains.
     *
     * Examples:
     *   "200 zł"                       → true  (0 non-price tokens)
     *   "$200"                         → true  (0 non-price tokens)
     *   "mam tylko 200 zł"             → true  ("tylko"=5 is the only ≥4-char token)
     *   "do 200 zł"                    → true  ("do"=2 chars → filtered out)
     *   "szukam rozdzielnic do 200 zł" → false ("szukam","rozdzielnic" = 2 tokens ≥4 chars)
     *
     * @param string $query    Raw user message.
     * @param array  $analysis Result from self::analyze($query).
     */
    public static function is_price_only_tokens( string $query, array $analysis ): bool {
        if ( ! $analysis['has_price'] ) return false;

        // Strip structural price expressions from the text
        $stripped = $query;
        // Remove: currency symbol + number  (e.g. "$200", "€300")
        $stripped = preg_replace( '/(?:\$|€|£|¥)\s*\d[\d\s,.]*/u', ' ', $stripped );
        // Remove: number + currency code/symbol  (e.g. "200 zł", "200EUR", "300$")
        $stripped = preg_replace(
            '/\d[\d\s,.]*\s*(?:zł|zl|pln|eur?o?|usd?|gbp|czk|kč|kc|chf|nok|sek|dkk|\$|€|£|¥)/iu',
            ' ', $stripped
        );
        $stripped = trim( preg_replace( '/\s+/u', ' ', $stripped ) );

        // Count remaining tokens with ≥ 4 chars (likely product keywords)
        $meaningful = 0;
        foreach ( preg_split( '/\s+/u', $stripped, -1, PREG_SPLIT_NO_EMPTY ) as $t ) {
            if ( mb_strlen( $t ) >= 4 ) {
                $meaningful++;
            }
        }

        return $meaningful <= 1;
    }

    /**
     * Detect whether a message is a PRICE CONSTRAINT on the previous query.
     *
     * Returns true when ALL three conditions hold:
     *  1. A structural price was detected in $analysis (number + currency).
     *  2. The session has previously shown products ($shown_ids non-empty).
     *  3. After stripping the price expression, ≤ 1 token of ≥ 4 chars remains
     *     (message carries no new product search terms).
     *
     * @param string $query      Raw user message.
     * @param array  $analysis   Result from self::analyze($query).
     * @param array  $shown_ids  Previously shown product IDs from SellAI_Session.
     */
    public static function is_price_constraint_message(
        string $query,
        array  $analysis,
        array  $shown_ids
    ): bool {
        // Must have a previous product query to refine
        if ( empty( $shown_ids ) ) return false;

        return self::is_price_only_tokens( $query, $analysis );
    }

    /**
     * Detect a WC product_cat slug by matching keywords against live category names.
     * Sorts by name length DESC to prefer more specific categories.
     * Result is cached per request in a static variable.
     */
    public static function detect_category( string $normalized_query ): string {
        if ( ! $normalized_query ) return '';
        static $cat_cache = [];
        $lower = mb_strtolower( $normalized_query );
        if ( isset( $cat_cache[ $lower ] ) ) return $cat_cache[ $lower ];

        $terms = get_terms( [
            'taxonomy'   => 'product_cat',
            'hide_empty' => true,
            'fields'     => 'all',
        ] );
        if ( is_wp_error( $terms ) || empty( $terms ) ) {
            $cat_cache[ $lower ] = '';
            return '';
        }

        usort( $terms, fn( $a, $b ) => mb_strlen( $b->name ) - mb_strlen( $a->name ) );

        // First pass: exact diacritics match
        foreach ( $terms as $term ) {
            $name = mb_strtolower( $term->name );
            if ( mb_strlen( $name ) >= 3 && mb_strpos( $lower, $name ) !== false ) {
                $cat_cache[ $lower ] = $term->slug;
                return $term->slug;
            }
        }

        // Second pass: ASCII fallback (diacritics removed)
        $lower_ascii = mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $lower ) );
        if ( $lower_ascii !== $lower ) {
            foreach ( $terms as $term ) {
                $name_ascii = mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $term->name ) );
                if ( mb_strlen( $name_ascii ) >= 3 && mb_strpos( $lower_ascii, $name_ascii ) !== false ) {
                    $cat_cache[ $lower ] = $term->slug;
                    return $term->slug;
                }
            }
        }

        // Third pass: common-prefix / inflection match.
        // Handles Polish (and other) declension: "rozdzielnicy" (genitive) should
        // match category "Rozdzielnice" (nominative plural) — they share the
        // 11-char prefix "rozdzielnic".
        //
        // v3.0.0 — Universal minimum-prefix heuristic (replaces hardcoded 6):
        //   min_prefix = max(3, floor(min_token_length × 0.6))
        //
        // This naturally scales with word length:
        //   5-char token ("kabla"): min_prefix = max(3, floor(5×0.6)) = 3
        //     → "kabla" vs "kable": shared "kabl"=4 ≥ 3 ✓ (genitive detects category)
        //   7-char token: min_prefix = max(3, floor(7×0.6)) = 4
        //   10-char token: min_prefix = max(3, floor(10×0.6)) = 6
        //   12-char token ("rozdzielnicy"): min_prefix = max(3, floor(12×0.6)) = 7
        //     → shared "rozdzielnic"=11 ≥ 7 ✓ (existing long-word matching preserved)
        //
        // The 80% coverage requirement is kept as a second guard to prevent
        // short random prefixes from matching unrelated long words.
        $query_tokens = array_filter(
            preg_split( '/[\s\-]+/', $lower_ascii, -1, PREG_SPLIT_NO_EMPTY ),
            fn( $t ) => mb_strlen( $t ) >= 3
        );
        if ( ! empty( $query_tokens ) ) {
            foreach ( $terms as $term ) {
                $tname_ascii = mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $term->name ) );
                $cat_tokens  = array_filter(
                    preg_split( '/[\s\-]+/', $tname_ascii, -1, PREG_SPLIT_NO_EMPTY ),
                    fn( $t ) => mb_strlen( $t ) >= 3
                );
                foreach ( $cat_tokens as $ct ) {
                    foreach ( $query_tokens as $qt ) {
                        // Compute shared prefix length (ASCII, case-insensitive already)
                        $min_len = min( mb_strlen( $qt ), mb_strlen( $ct ) );
                        $shared  = 0;
                        for ( $i = 0; $i < $min_len; $i++ ) {
                            if ( mb_substr( $qt, $i, 1 ) !== mb_substr( $ct, $i, 1 ) ) break;
                            $shared++;
                        }
                        // Universal minimum-prefix: scales with token length,
                        // avoids hardcoded thresholds that break short inflected words.
                        $min_prefix = max( 3, (int) floor( $min_len * 0.6 ) );
                        // Match if shared prefix meets minimum AND covers ≥ 80% of shorter token
                        if ( $shared >= $min_prefix && $shared >= (int) round( $min_len * 0.8 ) ) {
                            $cat_cache[ $lower ] = $term->slug;
                            return $term->slug;
                        }
                    }
                }
            }
        }

        $cat_cache[ $lower ] = '';
        return '';
    }

    /**
     * Build a synonym map for the store's own WC data (no hardcoded lists).
     *
     * For each keyword, this method finds matching taxonomy terms in:
     *   - product_cat (categories)
     *   - product_tag (tags)
     *   - pa_* (product attributes: colors, sizes, materials, etc.)
     *
     * The returned array maps keyword → [ extra_terms_to_also_search ]
     * e.g. "czerwony" → ["red", "Red", "Czerwony"] (from pa_color terms)
     *
     * This enables searching by attribute ("czerwony kabel") to find products
     * tagged with that attribute even if the title only says "Kabel 10m".
     *
     * Cached in a WordPress transient (1 hour) to avoid repeated taxonomy queries.
     *
     * @param  array  $keywords  normalized lowercase keywords
     * @return array  $synonyms  [ keyword => [extra_search_terms] ]
     */
    public static function get_store_synonyms( array $keywords ): array {
        if ( empty( $keywords ) ) return [];

        // Build (or load) the store's full taxonomy term map from cache
        $cache_key  = 'sellai_store_term_map';
        $term_map   = get_transient( $cache_key );

        if ( false === $term_map ) {
            $term_map = self::build_term_map();
            set_transient( $cache_key, $term_map, HOUR_IN_SECONDS );
        }

        if ( empty( $term_map ) ) return [];

        $synonyms = [];
        foreach ( $keywords as $keyword ) {
            $extras = [];
            $kw_lower = mb_strtolower( $keyword );
            $kw_ascii = mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $kw_lower ) );
            foreach ( $term_map as $term_data ) {
                $term_name_lower = mb_strtolower( $term_data['name'] );
                $matched = false;

                // Match if keyword is contained in term name or vice versa (partial match)
                if ( mb_strlen( $kw_lower ) >= 3
                     && ( mb_strpos( $term_name_lower, $kw_lower ) !== false
                          || mb_strpos( $kw_lower, $term_name_lower ) !== false ) ) {
                    $matched = true;
                }

                // ASCII fallback: retry with diacritics removed (handles collation mismatches)
                if ( ! $matched && $kw_ascii !== $kw_lower && mb_strlen( $kw_ascii ) >= 3 ) {
                    $term_ascii = mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $term_name_lower ) );
                    if ( mb_strpos( $term_ascii, $kw_ascii ) !== false
                         || mb_strpos( $kw_ascii, $term_ascii ) !== false ) {
                        $matched = true;
                    }
                }

                if ( $matched ) {
                    // Add the original term name + slug as extra search terms
                    $extras[] = $term_data['name'];
                    if ( $term_data['slug'] !== $term_data['name'] ) {
                        $extras[] = str_replace( '-', ' ', $term_data['slug'] );
                    }
                }
            }
            if ( ! empty( $extras ) ) {
                $synonyms[ $keyword ] = array_values( array_unique( $extras ) );
            }
        }
        return $synonyms;
    }

    /**
     * Build the store's full term map across all product taxonomies.
     * Returns array of [ name, slug, taxonomy ] for every term.
     */
    private static function build_term_map(): array {
        // Get all product taxonomies: product_cat, product_tag, and all pa_* attributes
        $taxonomies = [ 'product_cat', 'product_tag' ];
        $attr_taxonomies = wc_get_attribute_taxonomies();
        foreach ( $attr_taxonomies as $attr ) {
            $taxonomies[] = wc_attribute_taxonomy_name( $attr->attribute_name );
        }

        $map = [];
        foreach ( $taxonomies as $tax ) {
            $terms = get_terms( [
                'taxonomy'   => $tax,
                'hide_empty' => true,
                'number'     => 500, // reasonable cap for large stores
                'fields'     => 'all',
            ] );
            if ( is_wp_error( $terms ) || empty( $terms ) ) continue;
            foreach ( $terms as $term ) {
                if ( mb_strlen( $term->name ) < 2 ) continue;
                $map[] = [
                    'name'     => $term->name,
                    'slug'     => $term->slug,
                    'taxonomy' => $tax,
                    'term_id'  => $term->term_id,
                ];
            }
        }
        return $map;
    }

    /**
     * Expand a keyword list with store synonyms.
     * Returns merged array of original keywords + any extra terms found.
     * Duplicates removed, order preserved (originals first).
     */
    public static function expand_with_synonyms( array $keywords ): array {
        $synonyms = self::get_store_synonyms( $keywords );
        $expanded = $keywords;
        foreach ( $synonyms as $extras ) {
            foreach ( $extras as $extra ) {
                $lower = mb_strtolower( $extra );
                if ( ! in_array( $lower, $expanded, true ) ) {
                    $expanded[] = $lower;
                }
            }
        }
        return array_values( $expanded );
    }

    /**
     * Clear the store term map cache (call after product save / taxonomy change).
     */
    public static function clear_cache(): void {
        delete_transient( 'sellai_store_term_map' );
    }
}
