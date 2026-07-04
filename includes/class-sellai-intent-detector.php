<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Intent_Detector — Use-Case Query Intent Detection
 *
 * Detects when a user query describes a USE CASE rather than a product name.
 * Examples:
 *   "instalacja podtynkowa"     → use-case (flush-mount installation)
 *   "coś do ładowania samochodu" → use-case (something for car charging)
 *   "lampka do biurka"           → use-case (desk lamp)
 *
 * Intent detection is 100% generic — no hardcoded product types.
 * Uses heuristics + embeddings similarity against WC categories.
 *
 * Results are used by SellAI_Result_Ranker to:
 *   - Boost products in detected intent categories (+50)
 *   - Penalize products in unrelated categories (-80)
 */
class SellAI_Intent_Detector {

    /** @var string Transient key for category embeddings cache */
    const CAT_EMBEDDINGS_KEY = 'sellai_cat_embeddings';
    const CAT_EMBEDDINGS_TTL = 4 * HOUR_IN_SECONDS;

    /**
     * Detect shopping intent from a user query.
     *
     * @param  string $query       Original user query.
     * @param  array  $query_data  Analyzed query data from SellAI_Query_Analyzer.
     * @return array {
     *   is_intent:          bool,    — true if query appears to be a use-case query
     *   intent_categories:  array,   — [ { term_id, name, slug, similarity } ] top matching categories
     * }
     */
    public static function detect( string $query, array $query_data = [] ): array {
        $result = [
            'is_intent'         => false,
            'intent_categories' => [],
        ];

        if ( ! $query || mb_strlen( trim( $query ) ) < 5 ) return $result;

        // Step 1: Check heuristics — does the query look like a use-case?
        $is_intent = self::is_use_case_query( $query, $query_data );
        $result['is_intent'] = $is_intent;

        // Step 2: Find best matching categories via embeddings
        // Run regardless of intent heuristic — category matching is always useful
        $intent_cats = self::find_intent_categories( $query );
        $result['intent_categories'] = $intent_cats;

        return $result;
    }

    /**
     * Heuristic check: is the query a use-case description?
     *
     * Generic indicators (no hardcoded product types):
     *   - Contains purpose/usage prepositions ("do", "na", "for", "to", "zum", "pour")
     *   - Has ≥ 2 meaningful words
     *   - No SKU-like tokens (letter+digit combos)
     *   - Does not match any WC category name directly
     */
    private static function is_use_case_query( string $query, array $query_data ): bool {
        $lower = mb_strtolower( trim( $query ) );
        $words = preg_split( '/\s+/u', $lower );
        $word_count = count( $words );

        // Too short to be a use-case
        if ( $word_count < 2 ) return false;

        // Contains SKU-like tokens — specific product query
        if ( preg_match( '/[A-Z]{2,}\d|\d[A-Z]{2,}|[A-Z]\d{2,}|\d{3,}[A-Z]/i', $query ) ) {
            return false;
        }

        // Already matched a WC category — it's a product category query, not a use-case
        $cat_slug = $query_data['category_slug'] ?? '';
        if ( $cat_slug ) return false;

        // Check for purpose/usage prepositions (generic, multi-language)
        $purpose_patterns = [
            // Polish
            '/\b(do|na|dla|pod|coś\s+do|coś\s+na|coś\s+dla)\b/u',
            // English
            '/\b(for|to|something\s+for|used\s+for|meant\s+for)\b/u',
            // German
            '/\b(für|zum|zur|etwas\s+für|etwas\s+zum)\b/u',
            // French
            '/\b(pour|quelque\s+chose\s+pour)\b/u',
            // Spanish
            '/\b(para|algo\s+para)\b/u',
        ];

        foreach ( $purpose_patterns as $pattern ) {
            if ( preg_match( $pattern, $lower ) ) {
                return true;
            }
        }

        // Multi-word query with no direct category match = likely descriptive
        if ( $word_count >= 3 && ! $cat_slug ) {
            return true;
        }

        return false;
    }

    /**
     * Find WC product categories that best match the query semantically.
     *
     * Uses embeddings to compare query against category names + descriptions.
     * Returns top-3 categories with similarity > 0.4.
     *
     * @param  string $query  User query.
     * @return array  [ { term_id, name, slug, similarity } ]
     */
    public static function find_intent_categories( string $query ): array {
        if ( ! class_exists( 'SellAI_Embeddings' ) || ! SellAI_Embeddings::is_ready() ) {
            return self::find_intent_categories_keyword_fallback( $query );
        }

        $api_key = SellAI_Options::get( 'openai_api_key', '' );
        if ( ! $api_key ) {
            return self::find_intent_categories_keyword_fallback( $query );
        }

        // Get query embedding
        $query_embedding = self::get_query_embedding( $query, $api_key );
        if ( ! $query_embedding ) {
            return self::find_intent_categories_keyword_fallback( $query );
        }

        // Get category embeddings (cached)
        $cat_embeddings = self::get_category_embeddings( $api_key );
        if ( empty( $cat_embeddings ) ) {
            return self::find_intent_categories_keyword_fallback( $query );
        }

        // Compare query vs each category
        $scores = [];
        foreach ( $cat_embeddings as $cat ) {
            $sim = self::cosine_similarity( $query_embedding, $cat['embedding'] );
            if ( $sim > 0.4 ) {
                $scores[] = [
                    'term_id'    => $cat['term_id'],
                    'name'       => $cat['name'],
                    'slug'       => $cat['slug'],
                    'similarity' => round( $sim, 4 ),
                ];
            }
        }

        // Sort by similarity DESC
        usort( $scores, fn( $a, $b ) => $b['similarity'] <=> $a['similarity'] );

        return array_slice( $scores, 0, 3 );
    }

    /**
     * Keyword-based fallback when embeddings are not available.
     * Match query tokens against category names using string similarity.
     */
    private static function find_intent_categories_keyword_fallback( string $query ): array {
        $lower = mb_strtolower( trim( $query ) );
        $terms = get_terms( [
            'taxonomy'   => 'product_cat',
            'hide_empty' => true,
            'fields'     => 'all',
            'number'     => 200,
        ] );

        if ( is_wp_error( $terms ) || empty( $terms ) ) return [];

        $results = [];
        foreach ( $terms as $term ) {
            $cat_lower = mb_strtolower( $term->name );
            if ( mb_strlen( $cat_lower ) < 3 ) continue;

            // Check for token overlap
            $cat_words = preg_split( '/[\s\-\/,]+/u', $cat_lower );
            $query_words = preg_split( '/[\s\-\/,]+/u', $lower );

            $overlap = 0;
            foreach ( $cat_words as $cw ) {
                if ( mb_strlen( $cw ) < 3 ) continue;
                foreach ( $query_words as $qw ) {
                    if ( mb_strlen( $qw ) < 3 ) continue;
                    // Prefix match (stem-friendly)
                    $min_len = min( mb_strlen( $cw ), mb_strlen( $qw ) );
                    $check_len = max( 3, $min_len - 2 );
                    if ( mb_substr( $cw, 0, $check_len ) === mb_substr( $qw, 0, $check_len ) ) {
                        $overlap++;
                        break;
                    }
                }
            }

            if ( $overlap > 0 ) {
                $similarity = $overlap / max( count( $cat_words ), count( $query_words ) );
                if ( $similarity > 0.3 ) {
                    $results[] = [
                        'term_id'    => $term->term_id,
                        'name'       => $term->name,
                        'slug'       => $term->slug,
                        'similarity' => round( $similarity, 4 ),
                    ];
                }
            }
        }

        usort( $results, fn( $a, $b ) => $b['similarity'] <=> $a['similarity'] );
        return array_slice( $results, 0, 3 );
    }

    /**
     * Get embedding vector for a query string.
     * Shared cache — same embedding is reused by Intent Detector, Product Cluster, and Embeddings::search().
     * Public so other classes can reuse without duplicate API calls.
     */
    public static function get_query_embedding( string $query, string $api_key = '' ): ?array {
        if ( ! $api_key ) {
            $api_key = SellAI_Options::get( 'openai_api_key', '' );
            if ( ! $api_key ) return null;
        }
        $cache_key = 'sellai_intent_qemb_' . md5( mb_strtolower( trim( $query ) ) );
        $cached = get_transient( $cache_key );
        if ( $cached !== false && is_array( $cached ) ) return $cached;

        $embedding = null;
        $max_retries = 3;
        for ( $attempt = 1; $attempt <= $max_retries; $attempt++ ) {
            $response = wp_remote_post( 'https://api.openai.com/v1/embeddings', [
                'timeout' => 15,
                'headers' => [
                    'Authorization' => 'Bearer ' . $api_key,
                    'Content-Type'  => 'application/json',
                ],
                'body' => wp_json_encode( [
                    'model' => 'text-embedding-3-small',
                    'input' => mb_substr( $query, 0, 500 ),
                ] ),
            ] );

            if ( is_wp_error( $response ) ) {
                if ( $attempt < $max_retries ) { usleep( $attempt * 500000 ); continue; }
                return null;
            }

            $status = (int) wp_remote_retrieve_response_code( $response );
            if ( $status === 429 ) {
                if ( $attempt < $max_retries ) { usleep( $attempt * 1000000 ); continue; }
                return null;
            }

            $body = json_decode( wp_remote_retrieve_body( $response ), true );
            if ( ! empty( $body['data'][0]['embedding'] ) ) {
                $embedding = $body['data'][0]['embedding'];
                break;
            }

            if ( $attempt < $max_retries ) { usleep( $attempt * 500000 ); continue; }
            return null;
        }

        if ( ! $embedding ) return null;

        set_transient( $cache_key, $embedding, 15 * MINUTE_IN_SECONDS );
        return $embedding;
    }

    /**
     * Get embeddings for all WC product categories.
     * Cached in transient for 4 hours.
     *
     * Each category is embedded using: "Category: {name}"
     * This gives semantic meaning to category names for comparison with queries.
     */
    private static function get_category_embeddings( string $api_key ): array {
        $cached = get_transient( self::CAT_EMBEDDINGS_KEY );
        if ( $cached !== false && is_array( $cached ) ) return $cached;

        $terms = get_terms( [
            'taxonomy'   => 'product_cat',
            'hide_empty' => true,
            'fields'     => 'all',
            'number'     => 100,
        ] );

        if ( is_wp_error( $terms ) || empty( $terms ) ) return [];

        // Build texts for batch embedding
        $texts = [];
        $term_data = [];
        foreach ( $terms as $term ) {
            $text = $term->name;
            if ( $term->description ) {
                $text .= ': ' . mb_substr( wp_strip_all_tags( $term->description ), 0, 200 );
            }
            $texts[] = $text;
            $term_data[] = [
                'term_id' => $term->term_id,
                'name'    => $term->name,
                'slug'    => $term->slug,
            ];
        }

        if ( empty( $texts ) ) return [];

        // Batch embed all categories with retry logic
        $body = null;
        for ( $attempt = 1; $attempt <= 3; $attempt++ ) {
            $response = wp_remote_post( 'https://api.openai.com/v1/embeddings', [
                'timeout' => 30,
                'headers' => [
                    'Authorization' => 'Bearer ' . $api_key,
                    'Content-Type'  => 'application/json',
                ],
                'body' => wp_json_encode( [
                    'model' => 'text-embedding-3-small',
                    'input' => $texts,
                ] ),
            ] );

            if ( is_wp_error( $response ) ) {
                if ( $attempt < 3 ) { usleep( $attempt * 500000 ); continue; }
                return [];
            }

            $status = (int) wp_remote_retrieve_response_code( $response );
            if ( $status === 429 ) {
                if ( $attempt < 3 ) { usleep( $attempt * 1000000 ); continue; }
                return [];
            }

            $body = json_decode( wp_remote_retrieve_body( $response ), true );
            if ( ! empty( $body['data'] ) ) break;

            if ( $attempt < 3 ) { usleep( $attempt * 500000 ); continue; }
            return [];
        }

        if ( empty( $body['data'] ) ) return [];

        $result = [];
        foreach ( $body['data'] as $item ) {
            $idx = $item['index'] ?? null;
            if ( $idx === null || ! isset( $term_data[ $idx ] ) ) continue;
            $result[] = array_merge( $term_data[ $idx ], [
                'embedding' => $item['embedding'],
            ] );
        }

        set_transient( self::CAT_EMBEDDINGS_KEY, $result, self::CAT_EMBEDDINGS_TTL );
        return $result;
    }

    /**
     * Cosine similarity between two vectors.
     */
    private static function cosine_similarity( array $a, array $b ): float {
        $dot = 0.0;
        $norm_a = 0.0;
        $norm_b = 0.0;
        $len = min( count( $a ), count( $b ) );

        for ( $i = 0; $i < $len; $i++ ) {
            $dot    += $a[ $i ] * $b[ $i ];
            $norm_a += $a[ $i ] * $a[ $i ];
            $norm_b += $b[ $i ] * $b[ $i ];
        }

        $denom = sqrt( $norm_a ) * sqrt( $norm_b );
        return $denom > 0 ? $dot / $denom : 0.0;
    }

    /**
     * Clear intent caches (call when categories change).
     */
    public static function clear_cache(): void {
        delete_transient( self::CAT_EMBEDDINGS_KEY );
    }
}
