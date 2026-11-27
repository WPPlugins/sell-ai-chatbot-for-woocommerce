<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Result_Ranker — Production-Grade Multi-Signal Relevance Ranking v3
 *
 * Inspired by BM25 / Elasticsearch / Amazon A9 ranking signals.
 *
 * SCORING MODEL (per product):
 * ═══════════════════════════════════════════════════════════════
 *
 * 1. FIELD MATCHING — each field scored independently with term coverage:
 *    Title:          base 150 × coverage × match_quality
 *    AI Keywords:    base 100 × coverage × match_quality
 *    Category/Tags:  base  70 × coverage × match_quality
 *    AI Description: base  40 × coverage × match_quality
 *    Excerpt:        base  20 × coverage × match_quality (only if has_strong_signal)
 *    Content:        base  10 × coverage × match_quality (only if has_strong_signal)
 *
 *    coverage = matched_terms / total_query_terms  (0.0 to 1.0)
 *    match_quality: exact_word=1.0, prefix=0.85, stem=0.65, contains=0.3
 *
 * 2. PHRASE PROXIMITY — bonus when query words appear adjacent in product data
 *    Adjacent words found:  +30
 *    All query in phrase:   +50
 *
 * 3. QUERY COVERAGE BONUS — global coverage across ALL fields
 *    coverage × 40 (max +40)
 *    Scaled penalty when coverage < 50%: -(0.5 - coverage) × 60
 *
 * 4. MULTI-SOURCE BONUS — found by multiple search methods
 *    2 sources: +15, 3 sources: +25, 4 sources: +35
 *
 * 5. POPULARITY — logarithmic scale from total_sales
 *    min(ln(total_sales + 1) × 3, 20)
 *
 * 6. RECENCY BONUS — products added in last 30 days
 *    +5 for products < 30 days old
 *
 * 8. INTENT CATEGORY MATCH — from SellAI_Intent_Detector
 *    +50 if product is in detected intent category
 *
 * 9. CLUSTER MATCH — from SellAI_Product_Cluster
 *    +40 if product is in the best-matching cluster
 *
 * 10. PENALTIES (v3.0.0 — tightened category enforcement):
 *    Description-only match (no title/keywords/category): -60
 *    Wrong category (detected vs product):               -150  ← raised from -80
 *    Low coverage (< 50% terms matched):   scaled -(0.5-cov)×60
 *    Intent conflict:                                    -80
 *
 * v3.0.0 CATEGORY PENALTY LOGIC:
 *    Previous: penalty skipped if ANY strong field match (title OR AI kw OR taxonomy).
 *    New:      penalty skipped ONLY if TITLE match quality ≥ 0.65 (exact/prefix/stem).
 *    Rationale: products are often tagged with keywords of their parent system
 *    (e.g. a circuit breaker tagged "rozdzielnica" because it's installed inside one).
 *    Only a genuine title match signals the product IS the queried object.
 *
 * All weights filterable via 'sellai_ranking_weights' hook.
 * Industry-agnostic. Data-driven only.
 */
class SellAI_Result_Ranker {

    /** @var array Default scoring weights — overridable via filter */
    private static $weights = null;

    /** @var array Per-request product data cache */
    private static $product_data_cache = [];

    /**
     * Get scoring weights (cached, filterable).
     */
    private static function weights(): array {
        if ( self::$weights === null ) {
            self::$weights = apply_filters( 'sellai_ranking_weights', [
                // Field matching bases
                'title_base'             => 150,
                'ai_keywords_base'       => 100,
                'taxonomy_base'          => 70,
                'ai_desc_base'           => 40,
                'excerpt_base'           => 20,
                'content_base'           => 10,
                // Phrase proximity
                'phrase_adjacent'        => 30,
                'phrase_full'            => 50,
                // Query coverage (NEW)
                'coverage_bonus'         => 40,
                'coverage_penalty_factor' => 60,
                // Multi-source
                'multi_source_2'         => 15,
                'multi_source_3'         => 25,
                'multi_source_4'         => 35,
                // Popularity
                'popularity_max'         => 20,
                'popularity_factor'      => 3,
                // Recency (NEW)
                'recency_bonus'          => 5,
                'recency_days'           => 30,
                // Intent & Cluster (NEW)
                'intent_category_bonus'  => 50,
                'intent_conflict_penalty' => -80,
                'cluster_match_bonus'    => 40,
                // Existing
                'synonym_bonus'          => 30,
                // v2.22.0 — BM25 field length normalization
                'bm25_field_norm'        => 0.5,  // factor applied to title length norm
                // v2.22.0 — Query Understanding bonuses
                'brand_match_bonus'      => 60,    // query mentions a brand, product has it
                'compat_match_bonus'     => 80,    // query mentions compatibility device, product has it
                'attribute_match_bonus'  => 40,    // exact attribute value matched
                // Cap on total bonus signals (prevents outlier scores)
                'bonus_cap'              => 200,
                // Penalties
                'penalty_desc_only'      => -60,
                // v3.0.0: raised from -80 — must overcome AI-keyword false positives
                // (products tagged with context keywords of a parent product/system)
                'penalty_wrong_cat'      => -150,
            ] );
        }
        return self::$weights;
    }

    /**
     * Rank candidates from all search sources.
     *
     * @param  array $candidates  [ { product_id, source, source_score } ]
     * @param  array $query_data  { keywords, raw_tokens, stemmed, expanded, normalized, category_slug,
     *                              intent_categories?, best_cluster_ids? }
     * @param  int   $limit       Max results.
     * @return array  Sorted [ { product_id, score } ]
     */
    public static function rank( array $candidates, array $query_data, int $limit = 30 ): array {
        if ( empty( $candidates ) ) return [];

        // Deduplicate candidates, track which sources found each product
        $by_product = [];
        foreach ( $candidates as $c ) {
            $pid = (int) $c['product_id'];
            if ( ! isset( $by_product[ $pid ] ) ) {
                $by_product[ $pid ] = $c;
                $by_product[ $pid ]['sources'] = [ $c['source'] ];
            } else {
                $by_product[ $pid ]['sources'][] = $c['source'];
                if ( ( $c['source_score'] ?? 0 ) > ( $by_product[ $pid ]['source_score'] ?? 0 ) ) {
                    $by_product[ $pid ]['source_score'] = $c['source_score'];
                }
            }
        }

        // Deduplicate sources
        foreach ( $by_product as &$entry ) {
            $entry['sources'] = array_values( array_unique( $entry['sources'] ) );
        }
        unset( $entry );

        // Prefetch all product data in bulk
        self::prefetch_product_data( array_keys( $by_product ) );

        // Build search term sets for matching
        $search_sets = self::build_search_sets( $query_data );

        // Score each product
        $scored = [];
        foreach ( $by_product as $pid => $candidate ) {
            $score = self::compute_score( $pid, $query_data, $candidate, $search_sets );
            // Extension point (B): candidate array added as trailing arg so a future
            // Pro scorer can inspect the full candidate. Existing listeners ignore it.
            $score = apply_filters( 'sellai_relevance_score', $score, $pid, $query_data, $candidate );

            $scored[] = [ 'product_id' => $pid, 'score' => $score ];
        }

        // Sort: score DESC, then newest first on tie
        usort( $scored, function( $a, $b ) {
            $diff = $b['score'] - $a['score'];
            if ( abs( $diff ) > 0.01 ) return $diff > 0 ? 1 : -1;
            return $b['product_id'] <=> $a['product_id'];
        } );

        // Quality gate: remove products with score ≤ 0
        $scored = array_filter( $scored, fn( $s ) => $s['score'] > 0 );

        return array_slice( array_values( $scored ), 0, $limit );
    }

    /**
     * Build search term sets for efficient matching.
     */
    private static function build_search_sets( array $query_data ): array {
        $raw     = $query_data['raw_tokens'] ?? [];
        $stemmed = $query_data['stemmed'] ?? $query_data['keywords'] ?? [];
        $keywords = $query_data['keywords'] ?? [];

        // Primary terms: exact forms the user typed
        $primary = array_unique( array_merge( $raw, $keywords ) );
        $primary = array_filter( $primary, fn( $t ) => mb_strlen( $t ) >= 2 );

        // Extended terms: stems + primary
        $extended = array_unique( array_merge( $primary, $stemmed ) );
        $extended = array_filter( $extended, fn( $t ) => mb_strlen( $t ) >= 2 );

        // Synonym-only terms
        $expanded = $query_data['expanded'] ?? [];
        $synonym_only = array_diff( $expanded, $extended );

        // Normalized query for phrase matching
        $phrase = mb_strtolower( $query_data['normalized'] ?? implode( ' ', $primary ) );

        return [
            'primary'      => array_values( $primary ),
            'extended'     => array_values( $extended ),
            'synonym_only' => array_values( $synonym_only ),
            'phrase'       => $phrase,
            'term_count'   => max( 1, count( $primary ) ),
        ];
    }

    /**
     * Compute relevance score for a single product.
     */
    public static function compute_score( int $product_id, array $query_data, array $candidate, array $search_sets ): float {
        $w    = self::weights();
        $data = self::get_product_data( $product_id );
        if ( empty( $data ) ) return 0.0;

        $score = 0.0;
        $primary    = $search_sets['primary'];
        $extended   = $search_sets['extended'];
        $syn_only   = $search_sets['synonym_only'];
        $phrase     = $search_sets['phrase'];
        $term_count = $search_sets['term_count'];

        // ══════════════════════════════════════════════════════════════
        // 1. FIELD MATCHING — multi-quality term matching per field
        // ══════════════════════════════════════════════════════════════

        $title_result = self::match_field( $data['title_lower'], $primary, $extended );
        // BM25-style field length normalization: shorter titles score proportionally higher
        $title_len_norm = 1.0 / log( max( 2, $data['title_word_count'] ) + 1 );
        $title_score  = $w['title_base'] * $title_result['coverage'] * $title_result['quality']
                      * ( 1.0 + $title_len_norm * ( $w['bm25_field_norm'] ?? 0.5 ) );
        $score += $title_score;

        $aikw_result = self::match_field( $data['ai_keywords_lower'], $primary, $extended );
        $aikw_score  = $w['ai_keywords_base'] * $aikw_result['coverage'] * $aikw_result['quality'];
        $score += $aikw_score;

        $tax_result = self::match_field( $data['cats_tags_lower'], $primary, $extended );
        $tax_score  = $w['taxonomy_base'] * $tax_result['coverage'] * $tax_result['quality'];
        $score += $tax_score;

        $aidesc_result = self::match_field( $data['ai_desc_lower'], $primary, $extended );
        $score += $w['ai_desc_base'] * $aidesc_result['coverage'] * $aidesc_result['quality'];

        // Strong signal = match in title, AI keywords, or taxonomy
        $has_strong = ( $title_result['matched'] > 0 )
                   || ( $aikw_result['matched'] > 0 )
                   || ( $tax_result['matched'] > 0 );

        // Excerpt/content only count if there's already a strong signal
        if ( $has_strong ) {
            $exc_result = self::match_field( $data['description_lower'], $primary, $extended );
            $score += $w['excerpt_base'] * $exc_result['coverage'] * $exc_result['quality'];
        }

        // ══════════════════════════════════════════════════════════════
        // 2. PHRASE PROXIMITY — adjacent query words in product data
        // ══════════════════════════════════════════════════════════════

        if ( $term_count >= 2 && mb_strlen( $phrase ) >= 5 ) {
            $all_text = $data['title_lower'] . ' ' . $data['ai_keywords_lower'] . ' '
                      . $data['cats_tags_lower'] . ' ' . $data['ai_desc_lower'];

            if ( mb_strpos( $all_text, $phrase ) !== false ) {
                $score += $w['phrase_full'];
            } else {
                $phrase_words = preg_split( '/\s+/', $phrase );
                $adjacents = 0;
                for ( $i = 0; $i < count( $phrase_words ) - 1; $i++ ) {
                    $pair = $phrase_words[ $i ] . ' ' . $phrase_words[ $i + 1 ];
                    if ( mb_strpos( $all_text, $pair ) !== false ) {
                        $adjacents++;
                    }
                }
                if ( $adjacents > 0 ) {
                    $score += $w['phrase_adjacent'] * min( 1.0, $adjacents / max( 1, count( $phrase_words ) - 1 ) );
                }
            }
        }

        // ══════════════════════════════════════════════════════════════
        // 3. QUERY COVERAGE BONUS (NEW) — global coverage across all fields
        // ══════════════════════════════════════════════════════════════

        // Count how many unique primary terms match ANYWHERE in the product
        $all_product_text = $data['title_lower'] . ' ' . $data['ai_keywords_lower'] . ' '
                          . $data['cats_tags_lower'] . ' ' . $data['ai_desc_lower'] . ' '
                          . $data['description_lower'];

        $field_words_all = preg_split( '/[\s,;:\/\-]+/u', $all_product_text );
        $field_words_all_set = array_flip( $field_words_all );

        $global_matched = 0;
        foreach ( $primary as $term ) {
            if ( mb_strlen( $term ) < 2 ) continue;
            $q = self::match_term_in_field( $term, $all_product_text, $field_words_all, $field_words_all_set );
            if ( $q > 0 ) $global_matched++;
        }

        // Also check extended (stemmed) terms for unmatched primaries
        if ( $global_matched < $term_count ) {
            $stem_only = array_diff( $extended, $primary );
            foreach ( $stem_only as $stem ) {
                if ( mb_strlen( $stem ) < 3 ) continue;
                if ( self::match_term_in_field( $stem, $all_product_text, $field_words_all, $field_words_all_set ) > 0 ) {
                    $global_matched++;
                    if ( $global_matched >= $term_count ) break;
                }
            }
        }

        // 2.0: a synonym of a query word counts as that word ("pendrive"
        // asked, "flash drive" in the title), otherwise products found only
        // through synonyms got the low-coverage penalty and were dropped.
        $syn_in_title = false;
        $syn_matched  = false;
        if ( ! empty( $syn_only ) ) {
            $syn_target = $data['title_lower'] . ' ' . $data['ai_keywords_lower'] . ' ' . $data['cats_tags_lower'];
            foreach ( $syn_only as $syn ) {
                $syn = mb_strtolower( (string) $syn );
                if ( mb_strlen( $syn ) < 3 ) continue;
                if ( mb_strpos( $data['title_lower'], $syn ) !== false ) {
                    $syn_in_title = true;
                    $syn_matched  = true;
                    break;
                }
                if ( mb_strpos( $syn_target, $syn ) !== false ) {
                    $syn_matched = true;
                }
            }
            if ( $syn_matched && $global_matched < $term_count ) {
                $global_matched++;
            }
        }

        $global_coverage = min( 1.0, $global_matched / $term_count );

        // Coverage bonus: reward products matching more query terms
        $score += $w['coverage_bonus'] * $global_coverage;

        // Coverage penalty: penalize products matching < 50% of query terms
        if ( $term_count >= 2 && $global_coverage < 0.5 ) {
            $score -= ( 0.5 - $global_coverage ) * $w['coverage_penalty_factor'];
        }

        // ══════════════════════════════════════════════════════════════
        // 4. SYNONYM MATCHING — bonus for synonym-only matches
        // ══════════════════════════════════════════════════════════════

        if ( $syn_in_title ) {
            $score += $w['synonym_bonus'] * 3; // A synonym in the title is almost a title match.
        } elseif ( $syn_matched ) {
            $score += $w['synonym_bonus'];
        }

        // ══════════════════════════════════════════════════════════════
        // 5. MULTI-SOURCE BONUS — product found by multiple methods
        // ══════════════════════════════════════════════════════════════

        $source_count = count( $candidate['sources'] ?? [] );
        if ( $source_count >= 4 ) $score += $w['multi_source_4'];
        elseif ( $source_count >= 3 ) $score += $w['multi_source_3'];
        elseif ( $source_count >= 2 ) $score += $w['multi_source_2'];

        // ══════════════════════════════════════════════════════════════
        // 6. POPULARITY — logarithmic scale
        // ══════════════════════════════════════════════════════════════

        $sales = $data['total_sales'];
        if ( $sales > 0 ) {
            $score += min( log( $sales + 1 ) * $w['popularity_factor'], $w['popularity_max'] );
        }

        // ══════════════════════════════════════════════════════════════
        // 8. RECENCY BONUS (NEW) — recently added products
        // ══════════════════════════════════════════════════════════════

        $post_date = $data['post_date'] ?? '';
        if ( $post_date ) {
            $days_old = ( time() - strtotime( $post_date ) ) / DAY_IN_SECONDS;
            if ( $days_old >= 0 && $days_old <= $w['recency_days'] ) {
                $score += $w['recency_bonus'];
            }
        }

        // ══════════════════════════════════════════════════════════════
        // 9. INTENT CATEGORY MATCH (NEW)
        // ══════════════════════════════════════════════════════════════
        // If intent detection found relevant categories, boost/penalize

        $intent_categories = $query_data['intent_categories'] ?? [];
        if ( ! empty( $intent_categories ) && ! empty( $data['category_ids'] ) ) {
            $intent_cat_ids = array_column( $intent_categories, 'term_id' );
            if ( ! empty( array_intersect( $data['category_ids'], $intent_cat_ids ) ) ) {
                $score += $w['intent_category_bonus'];
            } elseif ( $title_result['matched'] === 0 ) {
                // v3.0.0: apply conflict penalty when product has NO title match.
                // Previously used !$has_strong — too permissive (AI keyword matches bypass it).
                $score += $w['intent_conflict_penalty'];
            }
        }

        // ══════════════════════════════════════════════════════════════
        // 10. CLUSTER MATCH (NEW)
        // ══════════════════════════════════════════════════════════════
        // If clustering found a best-matching cluster, boost products in it

        $best_cluster_ids = $query_data['best_cluster_ids'] ?? [];
        if ( ! empty( $best_cluster_ids ) && in_array( $product_id, $best_cluster_ids, true ) ) {
            $score += $w['cluster_match_bonus'];
        }

        // ══════════════════════════════════════════════════════════════
        // 11. QUERY UNDERSTANDING BONUSES (v2.22.0)
        // ══════════════════════════════════════════════════════════════

        $bonus_from_understanding = 0.0;

        // 11a. Compatibility match bonus
        $compat_terms = $query_data['compatibility_terms'] ?? [];
        if ( ! empty( $compat_terms ) ) {
            $all_product_text_compat = $data['title_lower'] . ' ' . $data['ai_keywords_lower']
                                     . ' ' . $data['cats_tags_lower'] . ' ' . $data['description_lower'];
            foreach ( $compat_terms as $ct ) {
                if ( mb_strlen( $ct ) >= 2 && mb_strpos( $all_product_text_compat, mb_strtolower( $ct ) ) !== false ) {
                    $bonus_from_understanding += $w['compat_match_bonus'];
                    break; // one bonus per product (avoid double-counting)
                }
            }
        }

        // 11b. Brand match bonus
        $brand_query = $query_data['brand_query'] ?? null;
        if ( $brand_query && mb_strlen( $brand_query ) >= 2 ) {
            $all_product_text_brand = $data['title_lower'] . ' ' . $data['ai_keywords_lower'];
            if ( mb_strpos( $all_product_text_brand, $brand_query ) !== false ) {
                $bonus_from_understanding += $w['brand_match_bonus'];
            }
        }

        // Cap total bonus from understanding signals
        $bonus_cap = $w['bonus_cap'] ?? 200;
        $bonus_from_understanding = min( $bonus_from_understanding, $bonus_cap );
        $score += $bonus_from_understanding;

        // ══════════════════════════════════════════════════════════════
        // 12. PENALTIES
        // ══════════════════════════════════════════════════════════════

        // 12a. Description-only penalty
        $penalty_applied = 0.0;
        if ( ! $has_strong && ! $syn_matched && $score > 0 ) {
            $penalty_applied += $w['penalty_desc_only'];
            $score += $w['penalty_desc_only'];
        }

        // 12b. Wrong category penalty (v3.0.0)
        //
        // Penalty applies whenever a category was detected — UNLESS the product
        // title matches the query with quality ≥ 0.65 (exact/prefix/stem).
        //
        // Why change from the previous !$has_strong guard?
        //   AI-keyword and taxonomy matches are often contextual, not identity matches.
        //   Example: a circuit breaker may have "rozdzielnica" in AI keywords because
        //   it is installed INSIDE a distribution board — but it IS NOT a distribution
        //   board. Only a genuine title match signals the product is the queried object.
        //
        // Threshold 0.65 = exact word (1.0), prefix match (0.85), or stem match (0.65).
        // Fuzzy (0.2) and contains (0.3) quality matches do NOT exempt from penalty.
        $cat_slug        = $query_data['category_slug'] ?? '';
        $cat_penalty_val = 0.0;
        if ( $cat_slug ) {
            $cat_penalty_val = self::compute_category_penalty( $data, $cat_slug );
            if ( $cat_penalty_val < 0 ) {
                $has_title_strong = ( $title_result['matched'] > 0
                                      && $title_result['quality'] >= 0.65 ) || $syn_in_title;
                if ( ! $has_title_strong ) {
                    $penalty_applied += $cat_penalty_val;
                    $score           += $cat_penalty_val;
                }
            }
        }

        $final_score = round( max( 0, $score ), 2 );

        // ── Debug Capture (v3.0.0) ─────────────────────────────────
        if ( class_exists( 'SellAI_Search_Debugger' ) && SellAI_Search_Debugger::is_active() ) {
            $title_strong_flag = ( $title_result['matched'] > 0
                                   && $title_result['quality'] >= 0.65 );
            SellAI_Search_Debugger::record_score_breakdown(
                $product_id,
                $final_score,
                [
                    'title_match'        => round( $title_score, 2 ),
                    'title_quality'      => round( $title_result['quality'], 2 ),
                    'title_strong'       => $title_strong_flag ? 'YES' : 'no',
                    'ai_kw_match'        => round( $aikw_score, 2 ),
                    'taxonomy_match'     => round( $tax_score, 2 ),
                    'phrase_bonus'       => 0.0, // captured inline above
                    'coverage_bonus'     => round( $w['coverage_bonus'] * $global_coverage, 2 ),
                    'global_coverage'    => round( $global_coverage, 2 ),
                    'multi_source'       => $source_count >= 4 ? $w['multi_source_4']
                                         : ( $source_count >= 3 ? $w['multi_source_3']
                                         : ( $source_count >= 2 ? $w['multi_source_2'] : 0.0 ) ),
                    'intent_cat_bonus'   => 0.0, // captured inline
                    'cluster_bonus'      => 0.0, // captured inline
                    'understanding_bonus'=> round( $bonus_from_understanding, 2 ),
                    'category_penalty'   => round( $cat_penalty_val, 2 ),
                    'penalties_total'    => round( $penalty_applied, 2 ),
                    // backward compat alias
                    'penalties'          => round( $penalty_applied, 2 ),
                ],
                $candidate['sources'] ?? []
            );
        }

        return $final_score;
    }

    /**
     * Match search terms against a text field.
     * Returns coverage (0-1), quality (0-1), and matched count.
     *
     * Match quality levels:
     *   exact_word  = 1.0 (term matches a whole word)
     *   prefix      = 0.85 (term is prefix of a word)
     *   stem_match  = 0.65 (stemmed form matches)
     *   contains    = 0.3  (term found in field, restricted to ≥5 chars + 50% word coverage)
     *   fuzzy       = 0.2  (n-gram similarity > 0.5, catches typos)
     */
    private static function match_field( string $field_text, array $primary_terms, array $extended_terms ): array {
        $result = [ 'coverage' => 0.0, 'quality' => 0.0, 'matched' => 0 ];
        if ( ! $field_text || empty( $primary_terms ) ) return $result;

        $total = count( $primary_terms );
        $matched = 0;
        $quality_sum = 0.0;

        // Split field into words for word-boundary matching
        $field_words = preg_split( '/[\s,;:\/\-]+/u', $field_text );
        $field_words_set = array_flip( $field_words );

        foreach ( $primary_terms as $term ) {
            if ( mb_strlen( $term ) < 2 ) continue;
            $q = self::match_term_in_field( $term, $field_text, $field_words, $field_words_set );
            if ( $q > 0 ) {
                $matched++;
                $quality_sum += $q;
            }
        }

        // Also check extended (stemmed) terms for any unmatched primaries
        if ( $matched < $total ) {
            $stem_only = array_diff( $extended_terms, $primary_terms );
            foreach ( $stem_only as $stem ) {
                if ( mb_strlen( $stem ) < 3 ) continue;
                $q = self::match_term_in_field( $stem, $field_text, $field_words, $field_words_set );
                if ( $q > 0 ) {
                    $matched++;
                    $quality_sum += $q * 0.65; // stem match quality discount
                    if ( $matched >= $total ) break;
                }
            }
        }

        $matched = min( $matched, $total );
        $result['matched']  = $matched;
        $result['coverage'] = $matched / $total;
        $result['quality']  = $matched > 0 ? $quality_sum / $matched : 0.0;

        return $result;
    }

    /**
     * Match a single term against field text.
     * Returns quality score: 1.0 (exact word), 0.85 (prefix), 0.3 (contains), 0.2 (fuzzy/typo), 0.0 (no match).
     *
     * Contains match is restricted:
     *   - Only for terms ≥ 5 chars (prevents "rozd" matching in "rozłącznik")
     *   - Term must cover ≥ 50% of the matched word's length
     */
    private static function match_term_in_field( string $term, string $field_text, array $field_words, array $field_words_set ): float {
        // Exact word match
        if ( isset( $field_words_set[ $term ] ) ) {
            return 1.0;
        }

        // Prefix match: term is the beginning of a word in the field
        $term_len = mb_strlen( $term );
        if ( $term_len >= 3 ) {
            foreach ( $field_words as $word ) {
                if ( mb_strlen( $word ) >= $term_len && mb_substr( $word, 0, $term_len ) === $term ) {
                    return 0.85;
                }
            }
        }

        // Contains match: term appears anywhere in field — RESTRICTED
        // Only for ≥ 5 chars AND must cover ≥ 50% of the word it appears in
        if ( $term_len >= 5 && mb_strpos( $field_text, $term ) !== false ) {
            foreach ( $field_words as $word ) {
                $word_len = mb_strlen( $word );
                if ( $word_len >= $term_len && mb_strpos( $word, $term ) !== false ) {
                    if ( $term_len / $word_len >= 0.5 ) {
                        return 0.3;
                    }
                }
            }
        }

        // Fuzzy match via n-gram similarity — catches typos ("rozdzeilnica" → "rozdzielnica")
        // Only for terms ≥ 4 chars, requires Jaccard similarity > 0.5
        if ( $term_len >= 4 && class_exists( 'SellAI_Query_Normalizer' ) ) {
            foreach ( $field_words as $word ) {
                $word_len = mb_strlen( $word );
                if ( $word_len < 4 ) continue;
                // Only compare words of similar length (±30%)
                if ( $word_len < $term_len * 0.7 || $word_len > $term_len * 1.3 ) continue;
                $sim = SellAI_Query_Normalizer::ngram_similarity( $term, $word );
                if ( $sim > 0.5 ) {
                    return 0.2;
                }
            }
        }

        return 0.0;
    }

    /**
     * Compute category penalty.
     */
    private static function compute_category_penalty( array $product_data, string $cat_slug ): float {
        if ( ! $cat_slug ) return 0.0;

        $target_term = get_term_by( 'slug', $cat_slug, 'product_cat' );
        if ( ! $target_term ) return 0.0;

        $target_ids = [ $target_term->term_id ];
        $children = get_term_children( $target_term->term_id, 'product_cat' );
        if ( ! is_wp_error( $children ) ) {
            $target_ids = array_merge( $target_ids, $children );
        }

        $product_cat_ids = $product_data['category_ids'] ?? [];
        if ( ! empty( array_intersect( $product_cat_ids, $target_ids ) ) ) {
            return 0.0; // Product is in target category — no penalty
        }

        return (float) self::weights()['penalty_wrong_cat'];
    }

    /**
     * Prefetch product data for scoring — bulk DB queries.
     */
    private static function prefetch_product_data( array $product_ids ): void {
        if ( empty( $product_ids ) ) return;

        $missing = array_filter( $product_ids, fn( $id ) => ! isset( self::$product_data_cache[ $id ] ) );
        if ( empty( $missing ) ) return;

        global $wpdb;
        $missing         = array_values( array_map( 'intval', $missing ) );
        $id_placeholders = implode( ',', array_fill( 0, count( $missing ), '%d' ) );
        // $id_placeholders contains %d × count($missing) — PHPCS cannot resolve interpolated variables.
        // phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.LikeWildcardsInQuery

        // Posts (include post_date for recency)
        $posts = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_title, post_excerpt, post_content, post_date
                 FROM {$wpdb->posts} WHERE ID IN ({$id_placeholders}) AND post_status='publish'",
                $missing
            ),
            OBJECT_K
        );

        // Meta
        $meta_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
                 WHERE post_id IN ({$id_placeholders})
                   AND meta_key IN ('_sellai_keywords','_sellai_ai_desc','total_sales','_product_attributes')",
                $missing
            )
        );
        $meta = [];
        foreach ( $meta_rows as $r ) {
            $meta[ (int) $r->post_id ][ $r->meta_key ] = $r->meta_value;
        }

        // Categories (IDs)
        $cat_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr
                 INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                 WHERE tr.object_id IN ({$id_placeholders}) AND tt.taxonomy='product_cat'",
                $missing
            )
        );
        $cats = [];
        foreach ( $cat_rows as $r ) {
            $cats[ (int) $r->object_id ][] = (int) $r->term_id;
        }

        // Category + Tag names
        $name_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT tr.object_id, t.name FROM {$wpdb->term_relationships} tr
                 INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                 INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
                 WHERE tr.object_id IN ({$id_placeholders}) AND tt.taxonomy IN ('product_cat','product_tag')",
                $missing
            )
        );
        $names = [];
        foreach ( $name_rows as $r ) {
            $names[ (int) $r->object_id ][] = $r->name;
        }

        // Attribute taxonomy values — LIKE pa\_% (esc_like escapes the literal underscore)
        $like_pa        = $wpdb->esc_like( 'pa_' ) . '%';
        $attr_name_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT tr.object_id, t.name FROM {$wpdb->term_relationships} tr
                 INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                 INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
                 WHERE tr.object_id IN ({$id_placeholders}) AND tt.taxonomy LIKE %s",
                array_merge( $missing, [ $like_pa ] )
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.LikeWildcardsInQuery
        foreach ( $attr_name_rows as $r ) {
            $names[ (int) $r->object_id ][] = $r->name;
        }

        // Build cache
        foreach ( $missing as $pid ) {
            $post = $posts[ $pid ] ?? null;
            $m    = $meta[ $pid ] ?? [];
            $title   = $post ? $post->post_title : '';
            $excerpt = $post ? wp_strip_all_tags( $post->post_excerpt ) : '';
            $content = $post ? wp_strip_all_tags( mb_substr( $post->post_content, 0, 800 ) ) : '';
            $ai_kw_raw = $m['_sellai_keywords'] ?? '';

            $title_lower = mb_strtolower( $title );
            self::$product_data_cache[ $pid ] = [
                'title_lower'       => $title_lower,
                'title_word_count'  => max( 1, count( preg_split( '/\s+/u', $title_lower ) ) ),
                'ai_keywords_lower' => mb_strtolower( $ai_kw_raw ),
                'ai_desc_lower'     => mb_strtolower( $m['_sellai_ai_desc'] ?? '' ),
                'description_lower' => mb_strtolower( $excerpt . ' ' . $content ),
                'cats_tags_lower'   => mb_strtolower( implode( ' ', $names[ $pid ] ?? [] ) ),
                'category_ids'      => $cats[ $pid ] ?? [],
                'total_sales'       => (int) ( $m['total_sales'] ?? 0 ),
                'attributes_lower'  => mb_strtolower( $m['_product_attributes'] ?? '' ),
                'post_date'         => $post ? $post->post_date : '',
            ];
        }
    }

    private static function get_product_data( int $pid ): array {
        return self::$product_data_cache[ $pid ] ?? [];
    }

    public static function reset_cache(): void {
        self::$product_data_cache = [];
        self::$weights = null;
    }
}
