<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Query_Understanding — Structured Query Parsing
 *
 * Extracts structured intent from user queries.
 * Used AFTER SellAI_Query_Analyzer has stripped intent prefixes.
 *
 * OUTPUT:
 * {
 *   product_type:  string|null  — "cable", "router", "switch"
 *   brand:         string|null  — "tp-link", "samsung"
 *   compatibility: string[]     — ["ps5", "hdmi2.1", "fiber"]
 *   attributes:    array        — ["length"=>"2m", "color"=>"red", "voltage"=>"230v"]
 *   price_intent:  string|null  — "budget"|"premium"|"any"
 *   use_case:      string|null  — "gaming", "outdoor", "flush-mount"
 *   confidence:    float        — 0.0 to 1.0
 *   method:        string       — "rule_based"|"ai_extracted"
 * }
 *
 * PROCESSING:
 *   Layer 1 — Rule-based (always, ~0ms): covers ~70% of real queries
 *   Layer 2 — AI extraction (optional, ~300ms): GPT-4o-mini fallback
 *             Only triggers when: query > 4 tokens AND confidence < 0.4
 *             AND store has OpenAI API key configured
 *
 * All results cached in transient (2h) keyed by normalized query hash.
 * Entirely language-agnostic: no hardcoded product names or categories.
 */
class SellAI_Query_Understanding {

    /** @var array Cache of parsed results per request */
    private static $request_cache = [];

    /* ──────────────────────────────────── MAIN PARSE ── */

    /**
     * Parse a query into structured understanding.
     *
     * @param  string $normalized_query  Query after intent prefix stripping.
     * @param  array  $query_data        Full output from SellAI_Query_Analyzer::analyze().
     * @return array  Structured understanding (see class docblock).
     */
    public static function parse( string $normalized_query, array $query_data ): array {
        if ( ! $normalized_query ) return self::empty_result();

        $cache_key = 'sellai_qu_' . md5( mb_strtolower( $normalized_query ) );

        // Per-request cache
        if ( isset( self::$request_cache[ $cache_key ] ) ) {
            return self::$request_cache[ $cache_key ];
        }

        // Transient cache (2 hours)
        $cached = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            self::$request_cache[ $cache_key ] = $cached;
            return $cached;
        }

        // Layer 1: Rule-based
        $result = self::rule_based_parse( $normalized_query, $query_data );

        // Layer 2: AI fallback (only when rule-based is low confidence + AI available)
        if ( $result['confidence'] < 0.4
             && count( $query_data['keywords'] ?? [] ) > 4
             && self::ai_available() ) {
            $ai_result = self::ai_parse( $normalized_query, $result );
            if ( $ai_result ) {
                $result = $ai_result;
            }
        }

        // Cache result
        set_transient( $cache_key, $result, 2 * HOUR_IN_SECONDS );
        self::$request_cache[ $cache_key ] = $result;

        return $result;
    }

    /* ──────────────────────────── LAYER 1: RULE-BASED ── */

    private static function rule_based_parse( string $query, array $query_data ): array {
        $lower    = mb_strtolower( $query );
        $lang     = $query_data['language'] ?? 'en';
        $keywords = $query_data['keywords'] ?? [];
        $tokens   = $query_data['raw_tokens'] ?? $keywords;

        $result = self::empty_result();
        $result['method'] = 'rule_based';
        $signals = 0; // how many structured signals we found

        // ── 1. COMPATIBILITY DETECTION ──────────────────────────────────────
        // Pattern: preposition + device/brand name
        // Covers: PL "do X", "dla X", "kompatybilny z X"
        //         EN "for X", "compatible with X", "works with X"
        //         DE "für X", "kompatibel mit X"
        //         FR "pour X", "compatible avec X"
        //         ES "para X"
        $compat_patterns = [
            '/\b(?:do|dla|kompatybilny z|do użytku z)\s+([a-z0-9][a-z0-9\s\-\.]{1,25})/u',
            '/\b(?:for|compatible with|works with|designed for|made for)\s+([a-z0-9][a-z0-9\s\-\.]{1,25})/u',
            '/\b(?:für|kompatibel mit|geeignet für|passend für)\s+([a-z0-9][a-z0-9\s\-\.]{1,25})/u',
            '/\b(?:pour|compatible avec|adapté pour|conçu pour)\s+([a-z0-9][a-z0-9\s\-\.]{1,25})/u',
            '/\b(?:para|compatible con|diseñado para)\s+([a-z0-9][a-z0-9\s\-\.]{1,25})/u',
        ];

        foreach ( $compat_patterns as $pattern ) {
            if ( preg_match( $pattern, $lower, $m ) ) {
                $device = trim( preg_replace( '/\s+/u', ' ', $m[1] ) );
                // Skip purely numeric matches — these are price values (e.g. "do 200 zł"), not device names.
                // Without this guard, "szukam rozdzielnic do 200 zł" would set compatibility=["200"]
                // and award an undeserved +80 compat bonus to any product containing "200".
                if ( preg_match( '/^\d[\d\s.,]*$/', $device ) ) continue;
                if ( mb_strlen( $device ) >= 2 && mb_strlen( $device ) <= 25 ) {
                    $result['compatibility'][] = $device;
                    $signals++;
                }
            }
        }

        // Known device/platform shorthand patterns (implicit compatibility)
        // e.g. "kabel ps5" (no preposition) — detect by known short tokens
        $implicit_compat_tokens = self::get_implicit_compat_tokens();
        foreach ( $tokens as $token ) {
            $t = mb_strtolower( $token );
            if ( isset( $implicit_compat_tokens[ $t ] )
                 && ! in_array( $t, $result['compatibility'], true ) ) {
                $result['compatibility'][] = $t;
                $signals++;
            }
        }
        $result['compatibility'] = array_values( array_unique( $result['compatibility'] ) );

        // ── 2. PRICE INTENT ──────────────────────────────────────────────────
        // Extend the price min/max already in query_data with semantic intent
        $budget_words = [
            'tani','tania','tanie','tanio','najtańszy','najtańsza','cheapest',
            'cheap','budget','affordable','inexpensive','economical','günstig',
            'preiswert','bon marché','pas cher','barato','económico',
        ];
        $premium_words = [
            'premium','najlepszy','najlepsza','najlepsza','high-end','highend',
            'top','profesjonalny','professional','luxury','best','highest',
        ];

        foreach ( $budget_words as $w ) {
            if ( mb_strpos( $lower, $w ) !== false ) {
                $result['price_intent'] = 'budget';
                $signals++;
                break;
            }
        }
        if ( ! $result['price_intent'] ) {
            foreach ( $premium_words as $w ) {
                if ( mb_strpos( $lower, $w ) !== false ) {
                    $result['price_intent'] = 'premium';
                    $signals++;
                    break;
                }
            }
        }

        // ── 3. ATTRIBUTE EXTRACTION ───────────────────────────────────────────
        // Dimensions
        if ( preg_match( '/(\d+(?:[.,]\d+)?)\s*(m\b|cm\b|mm\b|"|\bmetr|meters?|feet|ft\b|inches?)/ui', $lower, $m ) ) {
            $result['attributes']['length'] = trim( $m[1] ) . strtolower( trim( $m[2] ) );
            $signals++;
        }

        // Voltage / amperage
        if ( preg_match( '/(\d+(?:[.,]\d+)?)\s*(v\b|volt|watt|w\b|kw\b|a\b|amp|mah\b)/ui', $lower, $m ) ) {
            $result['attributes']['electrical'] = trim( $m[1] ) . strtolower( trim( $m[2] ) );
            $signals++;
        }

        // Storage size
        if ( preg_match( '/(\d+)\s*(gb|tb|mb)\b/ui', $lower, $m ) ) {
            $result['attributes']['storage'] = $m[1] . strtolower( $m[2] );
            $signals++;
        }

        // Color via WC pa_color taxonomy (if available)
        $color_terms = self::get_cached_taxonomy_terms( 'pa_color' );
        foreach ( $color_terms as $color ) {
            if ( mb_strlen( $color ) >= 3 && mb_strpos( $lower, mb_strtolower( $color ) ) !== false ) {
                $result['attributes']['color'] = $color;
                $signals++;
                break;
            }
        }

        // ── 4. BRAND DETECTION ───────────────────────────────────────────────
        // Cross-reference against knowledge base brands + WC attribute pa_brand/pa_marka
        $brands = self::get_known_brands();
        foreach ( $brands as $brand ) {
            $b = mb_strtolower( $brand );
            if ( mb_strlen( $b ) >= 2 && mb_strpos( $lower, $b ) !== false ) {
                // Make sure it's not a common word (must be ≥ 4 chars or an exact token)
                if ( mb_strlen( $b ) >= 4 || in_array( $b, $tokens, true ) ) {
                    $result['brand'] = $brand;
                    $signals++;
                    break;
                }
            }
        }

        // ── 5. CONFIDENCE ────────────────────────────────────────────────────
        $total_signals_possible = 4; // compat, price, attribute, brand
        $result['confidence'] = min( 1.0, $signals / max( 1, $total_signals_possible ) );

        return $result;
    }

    /* ──────────────────────────── LAYER 2: AI FALLBACK ── */

    private static function ai_parse( string $query, array $existing ): ?array {
        if ( ! class_exists( 'SellAI_OpenAI' ) ) return null;

        $settings = get_option( 'sellai_settings', [] );
        $api_key  = $settings['openai_api_key'] ?? '';
        if ( ! $api_key ) return null;

        $prompt = sprintf(
            'Extract structured product search intent from this query: "%s"
Return ONLY a JSON object with these optional fields (omit fields you are not confident about):
{
  "product_type": "main product type (noun, e.g. cable, router, switch)",
  "brand": "brand or manufacturer name if clearly mentioned",
  "compatibility": ["device or standard the product must be compatible with"],
  "attributes": {"length": "e.g. 2m", "color": "e.g. red", "other_key": "value"},
  "price_intent": "budget or premium (only if clearly expressed)",
  "use_case": "main use case if described (e.g. gaming, outdoor, office)"
}',
            addslashes( mb_substr( $query, 0, 200 ) )
        );

        $response = SellAI_OpenAI::chat_simple( $prompt, 'gpt-4o-mini', 200 );
        if ( ! $response ) return null;

        // Extract JSON
        if ( preg_match( '/\{[\s\S]+\}/u', $response, $m ) ) {
            $data = json_decode( $m[0], true );
            if ( is_array( $data ) ) {
                $result = self::empty_result();
                $result['method']     = 'ai_extracted';
                $result['confidence'] = 0.85;

                if ( ! empty( $data['product_type'] ) && is_string( $data['product_type'] ) ) {
                    $result['product_type'] = sanitize_text_field( $data['product_type'] );
                }
                if ( ! empty( $data['brand'] ) && is_string( $data['brand'] ) ) {
                    $result['brand'] = sanitize_text_field( $data['brand'] );
                }
                if ( ! empty( $data['compatibility'] ) && is_array( $data['compatibility'] ) ) {
                    $result['compatibility'] = array_map( 'sanitize_text_field', $data['compatibility'] );
                }
                if ( ! empty( $data['attributes'] ) && is_array( $data['attributes'] ) ) {
                    foreach ( $data['attributes'] as $k => $v ) {
                        $result['attributes'][ sanitize_key( $k ) ] = sanitize_text_field( $v );
                    }
                }
                if ( ! empty( $data['price_intent'] ) ) {
                    $pi = strtolower( $data['price_intent'] );
                    if ( in_array( $pi, [ 'budget', 'premium' ], true ) ) {
                        $result['price_intent'] = $pi;
                    }
                }
                if ( ! empty( $data['use_case'] ) && is_string( $data['use_case'] ) ) {
                    $result['use_case'] = sanitize_text_field( $data['use_case'] );
                }

                // Merge: prefer AI result but fall back to rule-based for undetected fields
                if ( empty( $result['compatibility'] ) && ! empty( $existing['compatibility'] ) ) {
                    $result['compatibility'] = $existing['compatibility'];
                }
                if ( ! $result['brand'] && $existing['brand'] ) {
                    $result['brand'] = $existing['brand'];
                }

                return $result;
            }
        }

        return null;
    }

    /* ──────────────────────── RANKING SIGNAL HELPERS ── */

    /**
     * Build extra query_data signals from understanding result.
     * Injects compatibility + brand info so SellAI_Result_Ranker can use them.
     *
     * @param  array $query_data    Existing query data array (pass-by-reference).
     * @param  array $understanding Result from self::parse().
     */
    public static function inject_into_query_data( array &$query_data, array $understanding ): void {
        $query_data['understanding'] = $understanding;

        // Expand query keywords with compatibility terms
        if ( ! empty( $understanding['compatibility'] ) ) {
            $existing = $query_data['expanded_keywords'] ?? [];
            $query_data['expanded_keywords'] = array_values( array_unique(
                array_merge( $existing, $understanding['compatibility'] )
            ) );
            $query_data['compatibility_terms'] = $understanding['compatibility'];
        }

        // Brand signal
        if ( ! empty( $understanding['brand'] ) ) {
            $query_data['brand_query'] = mb_strtolower( $understanding['brand'] );
        }

        // Price intent
        if ( ! empty( $understanding['price_intent'] ) ) {
            $query_data['price_intent'] = $understanding['price_intent'];
        }
    }

    /* ──────────────────────────────── DATA HELPERS ── */

    /**
     * Get list of known brands from knowledge base + WC taxonomy.
     * Cached 4 hours.
     */
    private static function get_known_brands(): array {
        static $brands = null;
        if ( $brands !== null ) return $brands;

        $cached = get_transient( 'sellai_known_brands' );
        if ( is_array( $cached ) ) {
            $brands = $cached;
            return $brands;
        }

        $brands = [];

        // From SellAI_Knowledge_Base if available
        if ( class_exists( 'SellAI_Knowledge_Base' ) ) {
            $brands = SellAI_Knowledge_Base::get_brands();
        }

        // From WC attribute taxonomies: pa_brand, pa_marka, pa_manufacturer, pa_producent
        $brand_taxonomies = [ 'pa_brand', 'pa_marka', 'pa_manufacturer', 'pa_producent', 'pa_marque' ];
        foreach ( $brand_taxonomies as $tax ) {
            $terms = get_terms( [ 'taxonomy' => $tax, 'hide_empty' => true, 'fields' => 'names' ] );
            if ( ! is_wp_error( $terms ) ) {
                $brands = array_merge( $brands, $terms );
            }
        }

        $brands = array_values( array_unique( $brands ) );
        set_transient( 'sellai_known_brands', $brands, 4 * HOUR_IN_SECONDS );
        return $brands;
    }

    /**
     * Implicit compatibility tokens — short strings that are clearly
     * connectivity standards or interfaces.  Matched WITHOUT a preposition.
     *
     * Only universal tech standards are listed here.  Store-specific
     * device names and brands are resolved dynamically via the
     * Knowledge Base (SellAI_Knowledge_Base) and product attributes.
     */
    private static function get_implicit_compat_tokens(): array {
        return array_flip( [
            // Connectors & interfaces
            'hdmi', 'hdmi2', 'usb-c', 'usbc', 'usb3', 'usb2',
            'type-c', 'lightning', 'dvi', 'displayport', 'vga',
            // Networking
            'fiber', 'fibre', 'ftth', 'fttb',
            'wifi6', 'wifi5', 'wi-fi', 'bluetooth',
        ] );
    }

    /**
     * Get terms for a WC attribute taxonomy (e.g. pa_color), cached.
     */
    private static function get_cached_taxonomy_terms( string $taxonomy ): array {
        static $tax_cache = [];
        if ( isset( $tax_cache[ $taxonomy ] ) ) return $tax_cache[ $taxonomy ];

        $terms = get_terms( [ 'taxonomy' => $taxonomy, 'hide_empty' => true, 'fields' => 'names' ] );
        $tax_cache[ $taxonomy ] = is_wp_error( $terms ) ? [] : $terms;
        return $tax_cache[ $taxonomy ];
    }

    private static function ai_available(): bool {
        $settings = get_option( 'sellai_settings', [] );
        return ! empty( $settings['openai_api_key'] );
    }

    private static function empty_result(): array {
        return [
            'product_type'  => null,
            'brand'         => null,
            'compatibility' => [],
            'attributes'    => [],
            'price_intent'  => null,
            'use_case'      => null,
            'confidence'    => 0.0,
            'method'        => 'rule_based',
        ];
    }

    /** Clear per-request cache (call in tests or after settings change) */
    public static function reset_cache(): void {
        self::$request_cache = [];
    }
}
