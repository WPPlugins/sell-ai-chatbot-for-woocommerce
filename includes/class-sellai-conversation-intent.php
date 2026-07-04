<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Conversation_Intent — Conversation-Level Query Intent Classifier
 *
 * Classifies user queries into high-level conversation intents.
 * Used by SellAI_Response_Strategy to choose the correct intro message.
 *
 * NOTE: This is DIFFERENT from SellAI_Intent_Detector (which detects
 * use-case/purpose intent for the search ranker pipeline).
 * This class classifies the QUERY TYPE for conversation response selection.
 */
class SellAI_Conversation_Intent {

    // ── Intent constants ────────────────────────────────────────────────────

    /** Single product code / SKU lookup. Example: "szukam 419134" */
    const SKU_SEARCH          = 'SKU_SEARCH';

    /** Multiple product codes in one message. Example: "419134 i 402024" */
    const MULTI_SKU_SEARCH    = 'MULTI_SKU_SEARCH';

    /** Quantity + SKU list. Example: "5x 419134 10x AM-N12110-00" */
    const ORDER_LIST          = 'ORDER_LIST';

    /** Regular product search by name / description / category. */
    const GENERAL_PRODUCT_SEARCH = 'GENERAL_PRODUCT_SEARCH';

    /** Search returned approximate / closest-match results. */
    const UNCERTAIN_MATCH     = 'UNCERTAIN_MATCH';

    /** Search returned zero products. */
    const NO_RESULTS          = 'NO_RESULTS';

    /**
     * User refined previous results with a price/budget limit.
     * Example: "200 zł", "$200", "100-500 EUR".
     * Detected by structural number+currency patterns — language-agnostic.
     */
    const PRICE_CONSTRAINT    = 'PRICE_CONSTRAINT';

    // ───────────────────────────────────────────────────────────────────────

    /**
     * Classify a query into a conversation intent.
     *
     * Call AFTER search, once product_count is known.
     *
     * @param  string $query                  Original user query (unstripped).
     * @param  array  $analysis               Result from SellAI_Query_Analyzer::analyze().
     * @param  int    $product_count          Products found by the search engine (-1 = unknown).
     * @param  bool   $is_approximate         Whether SellAI_Product_Selector fell back to approximate results.
     * @param  bool   $has_previous_products  True when session has previously shown products.
     * @return array {
     *   intent:     string,
     *   sku_count:  int,
     *   quantities: array [ ['qty'=>int,'sku'=>string] ],
     * }
     */
    public static function classify(
        string $query,
        array  $analysis               = [],
        int    $product_count          = -1,
        bool   $is_approximate         = false,
        bool   $has_previous_products  = false
    ): array {

        $result = [
            'intent'     => self::GENERAL_PRODUCT_SEARCH,
            'sku_count'  => 0,
            'quantities' => [],
        ];

        // 0. PRICE_CONSTRAINT — structural price-only message refining a previous query
        // Detection: number+currency pattern, no meaningful product tokens, previous products exist.
        // Language-agnostic: relies solely on number+currency structure, not keywords.
        if (
            $has_previous_products
            && class_exists( 'SellAI_Query_Analyzer' )
            && SellAI_Query_Analyzer::is_price_only_tokens( $query, $analysis )
        ) {
            $result['intent'] = ( $product_count === 0 ) ? self::NO_RESULTS : self::PRICE_CONSTRAINT;
            return $result;
        }

        // 1. ORDER LIST — Nx SKU pattern takes highest priority
        $quantities = self::extract_order_quantities( $query );
        if ( ! empty( $quantities ) ) {
            $result['intent']     = ( $product_count === 0 ) ? self::NO_RESULTS : self::ORDER_LIST;
            $result['quantities'] = $quantities;
            $result['sku_count']  = count( $quantities );
            return $result;
        }

        // 2. SKU token count
        $sku_tokens = self::extract_sku_tokens( $query );
        $sku_count  = count( $sku_tokens );
        $result['sku_count'] = $sku_count;

        if ( $sku_count >= 2 ) {
            $result['intent'] = ( $product_count === 0 ) ? self::NO_RESULTS : self::MULTI_SKU_SEARCH;
            return $result;
        }

        if ( $sku_count === 1 ) {
            $result['intent'] = ( $product_count === 0 ) ? self::NO_RESULTS : self::SKU_SEARCH;
            return $result;
        }

        // 3. Post-search fallback (regular product search)
        if ( $product_count === 0 ) {
            $result['intent'] = self::NO_RESULTS;
            return $result;
        }

        if ( $is_approximate ) {
            $result['intent'] = self::UNCERTAIN_MATCH;
            return $result;
        }

        // Default
        return $result;
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /**
     * Extract SKU-like tokens from a query string.
     * Mirrors the token extraction in search_by_sku() — no code duplication needed
     * because this is a pure classification helper (no DB calls).
     *
     * @return string[]
     */
    public static function extract_sku_tokens( string $query ): array {
        $tokens = [];
        preg_match_all( '/([A-Z0-9][A-Z0-9\-\/\.]{2,30})/i', $query, $matches );
        foreach ( $matches[1] as $tok ) {
            // Skip common words (all lowercase letters like "oraz", "szukam")
            if ( ctype_alpha( $tok ) && $tok === strtolower( $tok ) ) continue;
            if ( strlen( $tok ) < 3 ) continue;
            $tokens[] = $tok;
        }
        return array_values( array_unique( $tokens ) );
    }

    /**
     * Extract quantity + SKU pairs for ORDER_LIST detection.
     * Matches: "5x 419134", "10x AM-N12110-00", "3 szt 419134", "2 sztuki B10".
     *
     * @return array [ [ 'qty' => int, 'sku' => string ], ... ]
     */
    public static function extract_order_quantities( string $query ): array {
        $items = [];

        // Pattern: number + optional unit word + SKU
        if ( preg_match_all(
            '/(\d+)\s*(?:x|szt\.?|sztuk|sztuki|pcs?\.?|kpl\.?|un\.?)?\s+([A-Z0-9][A-Z0-9\-\/\.]{2,30})/i',
            $query,
            $matches,
            PREG_SET_ORDER
        ) ) {
            foreach ( $matches as $m ) {
                $sku = $m[2];
                // Skip all-lowercase-alpha tokens (common words)
                if ( ctype_alpha( $sku ) && $sku === strtolower( $sku ) ) continue;
                $items[] = [ 'qty' => (int) $m[1], 'sku' => $sku ];
            }
        }

        // Only treat as order list if there are at least 2 lines OR explicitly uses qty > 1
        if ( count( $items ) < 2 ) {
            // Single item with qty > 1 still counts
            if ( count( $items ) === 1 && $items[0]['qty'] > 1 ) {
                return $items;
            }
            return [];
        }

        return $items;
    }
}
