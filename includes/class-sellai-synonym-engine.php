<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Synonym_Engine
 *
 * Central synonym system for query expansion.
 * Sources: WordPress filter → WC taxonomy terms → Knowledge Base DB.
 *
 * No hardcoded synonyms. All synonym data comes from:
 *   1. User-defined via apply_filters('woo_ai_search_synonyms')
 *   2. WooCommerce taxonomy terms (categories, tags, attributes)
 *   3. Knowledge Base DB synonym_pair entries (admin-editable, persistent)
 */
class SellAI_Synonym_Engine {

    /**
     * Expand a keyword list with synonyms from all sources.
     *
     * Returns a merged array of original keywords + synonym expansions.
     * Duplicates removed, originals first.
     *
     * @param  array  $keywords   Stemmed/normalized keywords.
     * @param  array  $raw_tokens Original (unstemmed) tokens for broader matching.
     * @return array  Expanded keyword list.
     */
    public static function expand( array $keywords, array $raw_tokens = [] ): array {
        if ( empty( $keywords ) && empty( $raw_tokens ) ) return [];

        $all_keywords = array_unique( array_merge( $keywords, $raw_tokens ) );
        $expanded = $all_keywords;

        // Source 1: WordPress filter (user-defined synonyms)
        $user_synonyms = self::get_user_synonyms();
        foreach ( $all_keywords as $kw ) {
            $extras = self::match_synonym_map( $kw, $user_synonyms );
            $expanded = array_merge( $expanded, $extras );
        }

        // Source 2: WC taxonomy terms (existing logic from Query Analyzer)
        $store_synonyms = self::get_store_synonyms( $all_keywords );
        foreach ( $store_synonyms as $extras ) {
            $expanded = array_merge( $expanded, $extras );
        }

        // Source 3: Knowledge Base DB synonym pairs (persistent, admin-editable)
        if ( class_exists( 'SellAI_Knowledge_Base' ) ) {
            foreach ( $all_keywords as $kw ) {
                $kb_synonyms = SellAI_Knowledge_Base::get_synonyms( $kw );
                if ( ! empty( $kb_synonyms ) ) {
                    $expanded = array_merge( $expanded, $kb_synonyms );
                }
            }
        }

        // Extension point (K): Pro can merge an AI-built synonym map. Sources are
        // combined above; this runs before the final dedup/limit below.
        // No listeners by default = $expanded returned unchanged.
        $expanded = apply_filters( 'sellai_expand_synonyms', $expanded, $all_keywords );

        // Deduplicate, lowercase, remove short
        $expanded = array_map( 'mb_strtolower', $expanded );
        $expanded = array_filter( $expanded, fn( $w ) => mb_strlen( $w ) >= 2 );
        $expanded = array_values( array_unique( $expanded ) );

        // Limit to prevent query explosion
        return array_slice( $expanded, 0, 30 );
    }

    /**
     * Get user-defined synonyms via WordPress filter.
     * Returns: [ 'canonical_term' => ['synonym1', 'synonym2', ...], ... ]
     */
    private static function get_user_synonyms(): array {
        /**
         * Filter to define custom search synonyms.
         *
         * Structure: [ 'canonical_term' => ['synonym1', 'synonym2'], ... ]
         * Example:
         *   [ 'socket' => ['gniazdo','kontakt','power outlet','wall socket'],
         *     'switch' => ['łącznik','włącznik','light switch'] ]
         *
         * @param array $synonyms Empty default — users add their own.
         */
        return apply_filters( 'sellai_search_synonyms', [] );
    }

    /**
     * Match a keyword against a synonym map.
     * Returns all terms from groups where the keyword matches.
     * Matching is bidirectional: keyword in group values → return canonical + values.
     */
    private static function match_synonym_map( string $keyword, array $map ): array {
        $kw_lower = mb_strtolower( $keyword );
        $results = [];

        foreach ( $map as $canonical => $synonyms ) {
            $canonical_lower = mb_strtolower( $canonical );
            $synonyms_lower  = array_map( 'mb_strtolower', (array) $synonyms );

            // Check if keyword matches canonical or any synonym (partial for ≥4 chars)
            $matched = false;

            if ( $kw_lower === $canonical_lower ) {
                $matched = true;
            } elseif ( in_array( $kw_lower, $synonyms_lower, true ) ) {
                $matched = true;
            } elseif ( mb_strlen( $kw_lower ) >= 4 ) {
                // Bidirectional prefix match: keyword starts with canonical/synonym
                // OR canonical/synonym starts with keyword.
                // This handles inflected forms: "włącznika" matches "włącznik"
                // (keyword starts with canonical), and "włącznik" matches "włącznika"
                // (canonical starts with keyword). Language-agnostic.
                $kw_len = mb_strlen( $kw_lower );

                // Keyword is prefix of canonical (or vice versa)
                if ( mb_strpos( $canonical_lower, $kw_lower ) === 0 ) {
                    $matched = true;
                } elseif ( $kw_len > mb_strlen( $canonical_lower ) && mb_strpos( $kw_lower, $canonical_lower ) === 0 ) {
                    $matched = true;
                }

                if ( ! $matched ) {
                    foreach ( $synonyms_lower as $syn ) {
                        if ( mb_strpos( $syn, $kw_lower ) === 0 ) {
                            $matched = true;
                            break;
                        }
                        // Keyword starts with synonym (inflected form)
                        if ( $kw_len > mb_strlen( $syn ) && mb_strpos( $kw_lower, $syn ) === 0 ) {
                            $matched = true;
                            break;
                        }
                    }
                }

                // ASCII fallback: retry with diacritics removed
                if ( ! $matched ) {
                    $kw_ascii = mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $kw_lower ) );
                    if ( $kw_ascii !== $kw_lower ) {
                        $can_ascii = mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $canonical_lower ) );
                        if ( $kw_ascii === $can_ascii
                            || mb_strpos( $can_ascii, $kw_ascii ) === 0
                            || ( mb_strlen( $kw_ascii ) > mb_strlen( $can_ascii ) && mb_strpos( $kw_ascii, $can_ascii ) === 0 ) ) {
                            $matched = true;
                        }
                        if ( ! $matched ) {
                            foreach ( $synonyms_lower as $syn ) {
                                $syn_ascii = mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $syn ) );
                                if ( $kw_ascii === $syn_ascii
                                    || mb_strpos( $syn_ascii, $kw_ascii ) === 0
                                    || ( mb_strlen( $kw_ascii ) > mb_strlen( $syn_ascii ) && mb_strpos( $kw_ascii, $syn_ascii ) === 0 ) ) {
                                    $matched = true;
                                    break;
                                }
                            }
                        }
                    }
                }
            }

            if ( $matched ) {
                $results[] = $canonical;
                $results   = array_merge( $results, (array) $synonyms );
            }
        }

        return $results;
    }

    /**
     * Get synonyms from WC taxonomy terms.
     * Migrated from SellAI_Query_Analyzer::get_store_synonyms().
     *
     * @param  array $keywords  Normalized keywords.
     * @return array [ keyword => [extra_terms], ... ]
     */
    public static function get_store_synonyms( array $keywords ): array {
        if ( empty( $keywords ) ) return [];

        // Use existing Query Analyzer method for backward compatibility
        return SellAI_Query_Analyzer::get_store_synonyms( $keywords );
    }

    /**
     * Clear all synonym caches.
     * Call when taxonomy terms change.
     */
    public static function clear_cache(): void {
        SellAI_Query_Analyzer::clear_cache();
    }
}
