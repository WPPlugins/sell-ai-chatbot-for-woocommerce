<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Product_Selector — Final Product Selection Layer
 *
 * This component is the LAST step before AI response generation.
 * It decides which products are shown to the user based on:
 *   1. Minimum relevance score threshold
 *   2. Query coverage filter
 *   3. Stock prioritization
 *   4. Final product limit
 *
 * The AI does NOT choose products — this selector does.
 * The AI only describes the products already chosen by this layer.
 *
 * Pipeline position:
 *   query → normalization → search sources → ranking → PRODUCT SELECTOR → AI response → UI
 */
class SellAI_Product_Selector {

    /** @var float Minimum relevance score to include a product */
    const MIN_SCORE = 30.0;

    /** @var float Minimum query coverage to include a product */
    const MIN_COVERAGE = 0.2;

    /** @var int Maximum products to display */
    const MAX_PRODUCTS = 6;

    /**
     * Select final products from ranked candidates.
     *
     * @param  array $ranked      Ranked results from SellAI_Result_Ranker [ { product_id, score } ]
     * @param  array $query_data  Query analysis data (raw_tokens, keywords, normalized, etc.)
     * @param  array $options     Optional overrides: min_score, min_coverage, max_products
     * @return array {
     *   products:         array  [ { product_id, score, coverage, stock_status } ],
     *   filtered_count:   int,    — how many products were filtered out
     *   total_candidates: int,    — total candidates before filtering
     *   has_results:      bool,   — whether any products passed selection
     *   all_out_of_stock: bool,   — whether all selected products are out of stock
     *   is_approximate:   bool,   — true when strict filters matched nothing, top-ranked used instead
     * }
     */
    public static function select( array $ranked, array $query_data, array $options = [] ): array {
        $min_score    = $options['min_score']    ?? self::MIN_SCORE;
        $min_coverage = $options['min_coverage'] ?? self::MIN_COVERAGE;
        $max_products = $options['max_products'] ?? self::MAX_PRODUCTS;

        $result = [
            'products'          => [],
            'filtered_count'    => 0,
            'total_candidates'  => count( $ranked ),
            'has_results'       => false,
            'all_out_of_stock'  => false,
            'is_approximate'    => false,
            'oos_exact_matches' => [],
        ];

        if ( empty( $ranked ) ) return $result;

        // Build search term sets for coverage calculation
        $primary_terms = $query_data['raw_tokens'] ?? $query_data['keywords'] ?? [];
        $primary_terms = array_filter( $primary_terms, fn( $t ) => mb_strlen( $t ) >= 2 );

        // Exclude price-value tokens and currency symbols from coverage —
        // they match the price filter, not product text fields.
        if ( ! empty( $query_data['has_price'] ) ) {
            $price_tokens = [];
            if ( $query_data['price_min'] !== null ) $price_tokens[] = (string) intval( $query_data['price_min'] );
            if ( $query_data['price_max'] !== null ) $price_tokens[] = (string) intval( $query_data['price_max'] );
            $currency_tokens = [ 'zł', 'zl', 'pln', '€', 'eur', '$', 'usd', 'gbp', '£', 'czk', 'kč', 'kc' ];
            $exclude = array_merge( $price_tokens, $currency_tokens );
            $primary_terms = array_filter( $primary_terms, fn( $t ) => ! in_array( mb_strtolower( $t ), $exclude, true ) );
        }

        $term_count    = max( 1, count( $primary_terms ) );

        // Step 1: Calculate coverage for each candidate and apply filters
        $candidates = [];
        foreach ( $ranked as $r ) {
            $pid   = (int) $r['product_id'];
            $score = (float) $r['score'];

            // 1a. Minimum score filter
            if ( $score < $min_score ) {
                $result['filtered_count']++;
                continue;
            }

            // 1b. Calculate query coverage for this product
            $coverage = self::calculate_coverage( $pid, $primary_terms, $term_count );

            // 1c. Coverage filter
            if ( $coverage < $min_coverage ) {
                $result['filtered_count']++;
                continue;
            }

            // 1d. Get stock status
            $stock_status = self::get_stock_status( $pid );

            $candidates[] = [
                'product_id'   => $pid,
                'score'        => $score,
                'coverage'     => $coverage,
                'stock_status' => $stock_status,
                'in_stock'     => ( $stock_status === 'instock' ),
            ];
        }

        // ── SOFT FALLBACK: when strict filters reject everything, use top-ranked results ──
        // Still require minimum TITLE coverage to prevent completely unrelated products
        // from appearing. AI keywords are excluded from fallback coverage because they
        // may contain contextual terms (e.g. "kable" on a charging station).
        if ( empty( $candidates ) && ! empty( $ranked ) ) {
            $result['is_approximate'] = true;
            $fallback_min_coverage = max( 0.5, $min_coverage );
            foreach ( array_slice( $ranked, 0, $max_products * 3 ) as $r ) {
                $pid = (int) $r['product_id'];
                // Use title+category coverage only (not AI keywords) to avoid false matches
                $title_cov = self::calculate_title_coverage( $pid, $primary_terms, $term_count );
                if ( $title_cov < $fallback_min_coverage ) continue;

                $stock_status = self::get_stock_status( $pid );
                $candidates[] = [
                    'product_id'   => $pid,
                    'score'        => (float) $r['score'],
                    'coverage'     => $title_cov,
                    'stock_status' => $stock_status,
                    'in_stock'     => ( $stock_status === 'instock' ),
                ];
                if ( count( $candidates ) >= $max_products ) break;
            }
        }

        // Step 2: Stock prioritization — in-stock first, then out-of-stock
        $in_stock     = array_filter( $candidates, fn( $c ) => $c['in_stock'] );
        $out_of_stock = array_filter( $candidates, fn( $c ) => ! $c['in_stock'] );

        // Re-index
        $in_stock     = array_values( $in_stock );
        $out_of_stock = array_values( $out_of_stock );

        // Detect OOS exact matches: OOS candidates that scored HIGHER than the best in-stock product.
        // These are products that precisely match the query but happen to be out of stock.
        $oos_exact_matches = [];
        if ( ! empty( $in_stock ) && ! empty( $out_of_stock ) ) {
            $best_instock_score = $in_stock[0]['score'];
            foreach ( array_slice( $out_of_stock, 0, 3 ) as $oos ) {
                if ( $oos['score'] > $best_instock_score ) {
                    $oos_exact_matches[] = $oos;
                }
            }
        }

        // Step 3: Build final selection
        $selected = [];

        if ( ! empty( $in_stock ) ) {
            // We have in-stock products — prefer them
            $selected = array_slice( $in_stock, 0, $max_products );
        }

        // If we have fewer than max_products, fill with out-of-stock
        $remaining_slots = $max_products - count( $selected );
        if ( $remaining_slots > 0 && ! empty( $out_of_stock ) ) {
            if ( empty( $in_stock ) ) {
                $selected = array_merge( $selected, array_slice( $out_of_stock, 0, $remaining_slots ) );
            }
        }

        $result['products']          = $selected;
        $result['has_results']       = ! empty( $selected );
        $result['all_out_of_stock']  = ! empty( $selected ) && empty( $in_stock );
        $result['oos_exact_matches'] = $oos_exact_matches;

        // Add behavior score boost if available
        if ( class_exists( 'SellAI_Search_Log' ) ) {
            $query_str = $query_data['normalized'] ?? implode( ' ', $primary_terms );
            $result['products'] = self::apply_behavior_boost( $result['products'], $query_str );
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            $selected_ids = array_column( $result['products'], 'product_id' );
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only, guarded by WP_DEBUG.
            error_log( sprintf(
                '[SellAI] Product Selector: %d candidates → %d filtered → %d selected [%s]',
                $result['total_candidates'],
                $result['filtered_count'],
                count( $result['products'] ),
                implode( ', ', $selected_ids )
            ) );
        }

        return $result;
    }

    /**
     * Calculate query coverage for a product — how many query terms match the product.
     *
     * @param  int   $product_id    Product ID.
     * @param  array $primary_terms Query tokens.
     * @param  int   $term_count    Total query term count.
     * @return float Coverage 0.0 to 1.0.
     */
    private static function calculate_coverage( int $product_id, array $primary_terms, int $term_count ): float {
        if ( $term_count === 0 || empty( $primary_terms ) ) return 1.0;

        // Get product text from ranker cache or load it
        $product_text = self::get_product_searchable_text( $product_id );
        if ( ! $product_text ) return 0.0;

        $field_words = preg_split( '/[\s,;:\/\-]+/u', $product_text );
        $field_words_set = array_flip( $field_words );

        $matched = 0;
        foreach ( $primary_terms as $term ) {
            if ( mb_strlen( $term ) < 2 ) continue;

            // Exact word match
            if ( isset( $field_words_set[ $term ] ) ) {
                $matched++;
                continue;
            }

            // Prefix match (term ≥ 3 chars)
            $term_len = mb_strlen( $term );
            if ( $term_len >= 3 ) {
                $found = false;
                foreach ( $field_words as $word ) {
                    if ( mb_strlen( $word ) >= $term_len && mb_substr( $word, 0, $term_len ) === $term ) {
                        $found = true;
                        break;
                    }
                }
                if ( $found ) {
                    $matched++;
                    continue;
                }
            }

            // Contains match for longer terms (≥ 5 chars)
            if ( $term_len >= 5 && mb_strpos( $product_text, $term ) !== false ) {
                $matched++;
            }
        }

        return min( 1.0, $matched / $term_count );
    }

    /**
     * Calculate query coverage using ONLY title + category names (no AI keywords).
     * Used in soft fallback to prevent false positives from over-broad AI keywords.
     */
    private static function calculate_title_coverage( int $product_id, array $primary_terms, int $term_count ): float {
        if ( $term_count === 0 || empty( $primary_terms ) ) return 1.0;

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- per-product title coverage calc; result not cached to keep logic simple.
        $title = $wpdb->get_var( $wpdb->prepare(
            "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d AND post_status = 'publish'",
            $product_id
        ) );
        if ( ! $title ) return 0.0;

        // Add category/tag names
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $tax_names = $wpdb->get_col( $wpdb->prepare(
            "SELECT t.name FROM {$wpdb->term_relationships} tr
             INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
             INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
             WHERE tr.object_id = %d AND tt.taxonomy IN ('product_cat', 'product_tag')",
            $product_id
        ) );

        $text = mb_strtolower( $title . ' ' . implode( ' ', $tax_names ) );
        $field_words = preg_split( '/[\s,;:\/\-]+/u', $text );
        $field_words_set = array_flip( $field_words );

        $matched = 0;
        foreach ( $primary_terms as $term ) {
            if ( mb_strlen( $term ) < 2 ) continue;
            if ( isset( $field_words_set[ $term ] ) ) { $matched++; continue; }

            $term_len = mb_strlen( $term );
            if ( $term_len >= 3 ) {
                foreach ( $field_words as $word ) {
                    if ( mb_strlen( $word ) >= $term_len && mb_substr( $word, 0, $term_len ) === $term ) {
                        $matched++;
                        break;
                    }
                }
            }
        }
        return min( 1.0, $matched / $term_count );
    }

    /**
     * Get all searchable text for a product (title + AI keywords + categories + AI description).
     */
    private static function get_product_searchable_text( int $product_id ): string {
        static $text_cache = [];

        if ( isset( $text_cache[ $product_id ] ) ) return $text_cache[ $product_id ];

        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- per-product text; cached in $text_cache above.
        $title = $wpdb->get_var( $wpdb->prepare(
            "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d AND post_status = 'publish'",
            $product_id
        ) );
        if ( ! $title ) {
            $text_cache[ $product_id ] = '';
            return '';
        }

        // Get AI keywords and description
        $meta_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT meta_key, meta_value FROM {$wpdb->postmeta}
             WHERE post_id = %d AND meta_key IN ('_sellai_keywords', '_sellai_ai_desc')",
            $product_id
        ) );
        $ai_keywords = '';
        $ai_desc     = '';
        foreach ( $meta_rows as $row ) {
            if ( $row->meta_key === '_sellai_keywords' ) $ai_keywords = $row->meta_value;
            if ( $row->meta_key === '_sellai_ai_desc' )  $ai_desc     = $row->meta_value;
        }

        // Get category/tag names
        $tax_names = $wpdb->get_col( $wpdb->prepare(
            "SELECT t.name FROM {$wpdb->term_relationships} tr
             INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
             INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
             WHERE tr.object_id = %d AND tt.taxonomy IN ('product_cat', 'product_tag')",
            $product_id
        ) );

        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $text = mb_strtolower( implode( ' ', array_filter( [
            $title,
            $ai_keywords,
            implode( ' ', $tax_names ),
            $ai_desc,
        ] ) ) );

        $text_cache[ $product_id ] = $text;
        return $text;
    }

    /**
     * Get stock status for a product.
     */
    private static function get_stock_status( int $product_id ): string {
        $product = wc_get_product( $product_id );
        if ( ! $product ) return 'outofstock';

        return $product->get_stock_status(); // 'instock', 'outofstock', 'onbackorder'
    }

    /**
     * Apply behavior score boost from search log data.
     *
     * @param  array  $products Selected products.
     * @param  string $query    Normalized query string.
     * @return array  Products with behavior_score added and re-sorted.
     */
    private static function apply_behavior_boost( array $products, string $query ): array {
        if ( ! class_exists( 'SellAI_Search_Log' ) ) return $products;

        foreach ( $products as &$product ) {
            $behavior_score = SellAI_Search_Log::get_behavior_score(
                $query,
                $product['product_id']
            );
            $product['behavior_score'] = $behavior_score;
            $product['score'] += $behavior_score;
        }
        unset( $product );

        // Re-sort by boosted score
        usort( $products, fn( $a, $b ) => $b['score'] <=> $a['score'] );

        return $products;
    }

    /**
     * Get product IDs from selection result.
     * Convenience method for pipeline integration.
     */
    public static function get_selected_ids( array $selection_result ): array {
        return array_column( $selection_result['products'] ?? [], 'product_id' );
    }
}
