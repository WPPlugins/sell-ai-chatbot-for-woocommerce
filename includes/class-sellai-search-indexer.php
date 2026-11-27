<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Search_Indexer — Token-Based Inverted Search Index
 *
 * Replaces O(n) SQL LIKE queries with O(log n) indexed token lookups.
 *
 * TABLE: wp_sellai_search_index
 *   product_id      — product this token belongs to
 *   token           — raw token (original casing)
 *   normalized_token — lowercase + diacritics-stripped form
 *   source_field    — which product field contributed this token
 *   weight          — field base weight (higher = higher-priority field)
 *   language        — detected language of this token ('' = universal)
 *   token_type      — exact | stem | synonym
 *
 * FIELD WEIGHTS (match class-sellai-result-ranker.php):
 *   title        => 150
 *   ai_keywords  => 100
 *   category     => 70
 *   tag          => 70
 *   ai_desc      => 40
 *   attribute    => 35
 *   description  => 10
 *
 * INDEXING MODES:
 *   Full reindex   — build_full_index()   — Action Scheduler batches
 *   Single product — index_product()      — incremental on save_post
 *   Delete product — delete_product()     — on trash/delete
 *
 * SYNC HEALTH:
 *   Nightly reconciliation finds products where post_modified > last_indexed_at
 *   Admin "Diagnostics" shows count of out-of-sync products.
 *
 * SEARCH:
 *   token_search(array $normalized_tokens, int $limit): array
 *   Returns [ ['product_id' => X, 'source_score' => Y, 'source' => 'token_index'] ]
 */
class SellAI_Search_Indexer {

    const TABLE        = 'sellai_search_index';
    const AS_HOOK      = 'sellai_token_index_batch';
    const PROGRESS_KEY = 'sellai_token_index_progress';
    const LOCK_KEY     = 'sellai_token_index_running';
    const BATCH_SIZE   = 100;

    /** Field base weights — must match SellAI_Result_Ranker */
    private static $field_weights = [
        'title'       => 150,
        'ai_keywords' => 100,
        'category'    => 70,
        'tag'         => 70,
        'ai_desc'     => 40,
        'attribute'   => 35,
        'description' => 10,
    ];

    /* ──────────────────────────────────── INIT ── */

    public static function init(): void {
        // Incremental update on product save
        add_action( 'woocommerce_update_product', [ __CLASS__, 'schedule_index_product' ], 20, 1 );
        add_action( 'woocommerce_new_product',    [ __CLASS__, 'schedule_index_product' ], 20, 1 );
        // Delete from index on trash/delete
        add_action( 'before_delete_post', [ __CLASS__, 'delete_product' ], 10, 1 );
        add_action( 'wp_trash_post',      [ __CLASS__, 'delete_product' ], 10, 1 );
        // Also re-index when AI enrichment meta is updated
        add_action( 'updated_post_meta', [ __CLASS__, 'on_meta_update' ], 10, 3 );
        add_action( 'added_post_meta',   [ __CLASS__, 'on_meta_update' ], 10, 3 );
        // Action Scheduler batch handler
        add_action( self::AS_HOOK, [ __CLASS__, 'run_batch' ] );
        // 2.0: the single-product job must have a handler in every request (it
        // runs later, in Action Scheduler / WP-Cron), not only in the request
        // that scheduled it — before, edits and new products were never indexed.
        add_action( self::SINGLE_HOOK, [ __CLASS__, 'index_product' ] );
        // Daily: index missing products, drop rows of removed ones.
        add_action( self::RECONCILE_HOOK, [ __CLASS__, 'reconcile' ] );
        add_action( 'init', [ __CLASS__, 'schedule_reconcile' ] );
    }

    const SINGLE_HOOK    = 'sellai_token_index_single';
    const RECONCILE_HOOK = 'sellai_search_reconcile';
    const HEALTH_CACHE   = 'sellai_index_health';

    /** Schedule the daily reconciliation once. */
    public static function schedule_reconcile(): void {
        if ( ! wp_next_scheduled( self::RECONCILE_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::RECONCILE_HOOK );
        }
    }

    /* ──────────────────────────────── TABLE CREATION ── */

    public static function create_table(): void {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $c     = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( "CREATE TABLE IF NOT EXISTS {$table} (
            id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id       BIGINT UNSIGNED NOT NULL,
            token            VARCHAR(100)    NOT NULL,
            normalized_token VARCHAR(100)    NOT NULL,
            source_field     VARCHAR(20)     NOT NULL DEFAULT 'title',
            weight           SMALLINT UNSIGNED NOT NULL DEFAULT 10,
            language         VARCHAR(5)      NOT NULL DEFAULT '',
            token_type       VARCHAR(10)     NOT NULL DEFAULT 'exact',
            PRIMARY KEY (id),
            INDEX idx_token     (normalized_token(50)),
            INDEX idx_product   (product_id),
            INDEX idx_combined  (normalized_token(50), weight)
        ) ENGINE=InnoDB {$c};" );
    }

    /* ─────────────────────── HOOKS: incremental updates ── */

    public static function schedule_index_product( int $product_id ): void {
        if ( ! self::is_product( $product_id ) ) return;
        // One pending job per product (stock updates, imports and bulk edits
        // save the same product many times).
        if ( function_exists( 'as_schedule_single_action' ) ) {
            if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::SINGLE_HOOK, [ $product_id ], 'wooaic' ) ) return;
            as_schedule_single_action( time() + 5, self::SINGLE_HOOK, [ $product_id ], 'wooaic' );
        } elseif ( ! wp_next_scheduled( self::SINGLE_HOOK, [ $product_id ] ) ) {
            wp_schedule_single_event( time() + 5, self::SINGLE_HOOK, [ $product_id ] );
        }
    }

    public static function on_meta_update( $meta_id, $post_id, $meta_key ): void {
        if ( in_array( $meta_key, [ '_sellai_keywords', '_sellai_ai_desc' ], true ) ) {
            self::schedule_index_product( (int) $post_id );
        }
    }

    public static function delete_product( int $post_id ): void {
        if ( ! self::is_product( $post_id ) ) return;
        global $wpdb;
        $wpdb->delete( $wpdb->prefix . self::TABLE, [ 'product_id' => $post_id ], [ '%d' ] );
    }

    /* ───────────────────────────── FULL INDEX BUILD ── */

    /**
     * Kick off a full index rebuild.
     * Wipes the table and enqueues batches via Action Scheduler.
     */
    public static function build_full_index(): bool {
        // The lock expires by itself if a batch dies; each batch renews it.
        if ( get_transient( self::LOCK_KEY ) ) return false; // already running
        set_transient( self::LOCK_KEY, 1, HOUR_IN_SECONDS );

        // 2.0: the index is NOT emptied first. Every product is re-indexed in
        // place (index_product replaces its rows), so search keeps working
        // during a rebuild of a large catalog; rows of removed products are
        // dropped at the end.
        self::create_table();

        $total = (int) wp_count_posts( 'product' )->publish;
        update_option( self::PROGRESS_KEY, [
            'total'     => $total,
            'indexed'   => 0,
            'offset'    => 0,
            'started'   => current_time( 'mysql' ),
            'status'    => 'running',
        ], false );

        self::enqueue_batch( 0 );
        return true;
    }

    private static function enqueue_batch( int $offset ): void {
        if ( function_exists( 'as_schedule_single_action' ) ) {
            as_schedule_single_action( time(), self::AS_HOOK, [ $offset ], 'wooaic' );
        } else {
            wp_schedule_single_event( time(), self::AS_HOOK, [ $offset ] );
        }
    }

    public static function run_batch( int $offset = 0 ): void {
        $product_ids = self::get_product_ids( $offset, self::BATCH_SIZE );

        if ( empty( $product_ids ) ) {
            // Done
            self::delete_orphans();
            $progress = get_option( self::PROGRESS_KEY, [] );
            $progress['status'] = 'complete';
            update_option( self::PROGRESS_KEY, $progress, false );
            delete_transient( self::LOCK_KEY );
            delete_transient( self::HEALTH_CACHE );
            return;
        }
        set_transient( self::LOCK_KEY, 1, HOUR_IN_SECONDS );

        $batch_start   = microtime( true );
        $indexed_count = 0;
        foreach ( $product_ids as $pid ) {
            // Time guard: if approaching 25s, save progress and re-schedule
            if ( microtime( true ) - $batch_start > 25 ) {
                $progress = get_option( self::PROGRESS_KEY, [] );
                $progress['indexed'] = $offset + $indexed_count;
                $progress['offset']  = $offset + $indexed_count;
                update_option( self::PROGRESS_KEY, $progress, false );
                self::enqueue_batch( $offset + $indexed_count );
                return;
            }
            try {
                self::index_product( (int) $pid );
                $indexed_count++;
            } catch ( \Throwable $e ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only, guarded by WP_DEBUG.
                    error_log( 'SellAI Search Indexer: failed to index product ' . $pid . ' — ' . $e->getMessage() );
                }
            }
        }

        $progress = get_option( self::PROGRESS_KEY, [] );
        $progress['indexed'] = $offset + $indexed_count;
        $progress['offset']  = $offset + self::BATCH_SIZE;
        update_option( self::PROGRESS_KEY, $progress, false );

        self::enqueue_batch( $offset + self::BATCH_SIZE );
    }

    /* ───────────────────────────── INDEX SINGLE PRODUCT ── */

    /**
     * Build index rows for one product. Delete existing rows first.
     */
    public static function index_product( int $product_id ): void {
        if ( ! self::is_product( $product_id ) ) return;

        $post = get_post( $product_id );
        if ( ! $post || $post->post_status !== 'publish' ) {
            self::delete_product( $product_id );
            return;
        }

        $lang = SellAI_Query_Normalizer::detect_language( $post->post_title );

        // Gather all field texts
        $fields = self::collect_product_fields( $product_id, $post, $lang );

        // Build rows
        $rows = [];
        foreach ( $fields as $field => $texts ) {
            $weight = self::$field_weights[ $field ] ?? 10;
            foreach ( $texts as $text ) {
                if ( ! $text ) continue;
                $tokens = self::tokenize_field( $text, $field, $lang );
                foreach ( $tokens as $entry ) {
                    $rows[] = [
                        'product_id'      => $product_id,
                        'token'           => mb_substr( $entry['token'], 0, 100 ),
                        'normalized_token'=> mb_substr( $entry['normalized'], 0, 100 ),
                        'source_field'    => $field,
                        'weight'          => $weight,
                        'language'        => $lang,
                        'token_type'      => $entry['type'],
                    ];
                }
            }
        }

        // Replace old rows in a transaction-safe way
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $wpdb->delete( $table, [ 'product_id' => $product_id ], [ '%d' ] );

        if ( empty( $rows ) ) return;

        // Deduplicate by (normalized_token, source_field, token_type)
        $seen = [];
        $unique_rows = [];
        foreach ( $rows as $r ) {
            $key = $r['normalized_token'] . '|' . $r['source_field'] . '|' . $r['token_type'];
            if ( ! isset( $seen[ $key ] ) ) {
                $seen[ $key ] = true;
                $unique_rows[] = $r;
            }
        }

        // Batch insert (250 rows per query max)
        foreach ( array_chunk( $unique_rows, 250 ) as $chunk ) {
            self::batch_insert( $table, $chunk );
        }
    }

    /* ─────────────────────────── FIELD COLLECTION ── */

    private static function collect_product_fields( int $pid, \WP_Post $post, string $lang ): array {
        $fields = [];

        // Title
        $fields['title'] = [ $post->post_title ];

        // AI Keywords
        $ai_kw = get_post_meta( $pid, '_sellai_keywords', true );
        if ( $ai_kw ) $fields['ai_keywords'] = [ $ai_kw ];

        // AI Description
        $ai_desc = get_post_meta( $pid, '_sellai_ai_desc', true );
        if ( $ai_desc ) $fields['ai_desc'] = [ mb_substr( $ai_desc, 0, 400 ) ];

        // Short description
        $excerpt = wp_strip_all_tags( $post->post_excerpt );
        if ( $excerpt ) $fields['description'][] = mb_substr( $excerpt, 0, 300 );

        // Long description (first 300 chars only — low value)
        $content = wp_strip_all_tags( $post->post_content );
        if ( $content ) $fields['description'][] = mb_substr( $content, 0, 300 );

        // Categories
        $cats = get_the_terms( $pid, 'product_cat' );
        if ( $cats && ! is_wp_error( $cats ) ) {
            foreach ( $cats as $cat ) {
                $fields['category'][] = $cat->name;
                if ( $cat->slug && $cat->slug !== $cat->name ) {
                    $fields['category'][] = str_replace( '-', ' ', $cat->slug );
                }
            }
        }

        // Tags
        $tags = get_the_terms( $pid, 'product_tag' );
        if ( $tags && ! is_wp_error( $tags ) ) {
            foreach ( $tags as $tag ) {
                $fields['tag'][] = $tag->name;
            }
        }

        // Attributes (pa_* taxonomies + custom)
        global $wpdb;
        $pa_like   = $wpdb->esc_like( 'pa_' ) . '%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- per-product attribute lookup, caching handled by caller.
        $attr_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT t.name FROM {$wpdb->term_relationships} tr
             INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
             INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
             WHERE tr.object_id = %d AND tt.taxonomy LIKE %s",
            $pid,
            $pa_like
        ) );
        foreach ( $attr_rows as $r ) {
            $fields['attribute'][] = $r->name;
        }

        // Custom text attributes (stored in _product_attributes)
        $raw_attrs = get_post_meta( $pid, '_product_attributes', true );
        if ( is_array( $raw_attrs ) ) {
            foreach ( $raw_attrs as $attr ) {
                if ( ! empty( $attr['value'] ) && is_string( $attr['value'] ) ) {
                    $fields['attribute'][] = $attr['value'];
                }
                if ( ! empty( $attr['name'] ) && is_string( $attr['name'] )
                     && strpos( $attr['name'], 'pa_' ) === false ) {
                    $fields['attribute'][] = $attr['name'];
                }
            }
        }

        return $fields;
    }

    /* ─────────────────────────── TOKENIZATION ── */

    /**
     * Tokenize a text field into [ ['token'=>X, 'normalized'=>Y, 'type'=>Z] ] entries.
     * Generates: exact tokens, stems, and alphanumeric variants.
     * n-grams are NOT stored in the index (used at query time via fuzzy matching).
     */
    private static function tokenize_field( string $text, string $field, string $lang ): array {
        if ( ! $text || ! class_exists( 'SellAI_Query_Normalizer' ) ) return [];

        $norm = SellAI_Query_Normalizer::normalize( $text );
        $tokens = $norm['tokens'] ?? [];
        $stemmed = $norm['stemmed'] ?? [];
        $variants = $norm['alphanumeric_variants'] ?? [];

        $rows = [];

        // For AI keywords: also treat each comma-separated phrase as a single token
        if ( $field === 'ai_keywords' ) {
            $phrases = array_map( 'trim', explode( ',', $text ) );
            foreach ( $phrases as $phrase ) {
                if ( mb_strlen( $phrase ) < 2 ) continue;
                $normalized_phrase = mb_strtolower(
                    SellAI_Query_Normalizer::remove_diacritics( $phrase )
                );
                // Multi-word phrases stored as-is (for phrase matching)
                if ( mb_strpos( $phrase, ' ' ) !== false ) {
                    $rows[] = [
                        'token'      => mb_substr( $phrase, 0, 100 ),
                        'normalized' => mb_substr( $normalized_phrase, 0, 100 ),
                        'type'       => 'exact',
                    ];
                }
            }
        }

        // Exact tokens
        foreach ( $tokens as $t ) {
            if ( mb_strlen( $t ) < 2 ) continue;
            $rows[] = [
                'token'      => $t,
                'normalized' => mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $t ) ),
                'type'       => 'exact',
            ];
        }

        // Stem tokens (only those different from originals)
        $token_set = array_flip( $tokens );
        foreach ( $stemmed as $s ) {
            if ( mb_strlen( $s ) < 3 ) continue;
            if ( isset( $token_set[ $s ] ) ) continue; // already in exact set
            $rows[] = [
                'token'      => $s,
                'normalized' => mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $s ) ),
                'type'       => 'stem',
            ];
        }

        // Alphanumeric variants (e.g. "b10" → "b 10")
        foreach ( $variants as $v ) {
            if ( mb_strlen( $v ) < 2 ) continue;
            $rows[] = [
                'token'      => $v,
                'normalized' => mb_strtolower( SellAI_Query_Normalizer::remove_diacritics( $v ) ),
                'type'       => 'exact',
            ];
        }

        return $rows;
    }

    /* ─────────────────────────────── SEARCH ── */

    /**
     * Search the token index for given normalized query tokens.
     *
     * @param  array $normalized_tokens  Lowercase, diacritics-stripped tokens from query.
     * @param  int   $limit              Max number of products to return.
     * @return array  [ ['product_id' => X, 'source_score' => Y, 'source' => 'token_index'] ]
     */
    public static function token_search( array $normalized_tokens, int $limit = 40, int $require_all = 0 ): array {
        if ( empty( $normalized_tokens ) ) return [];
        if ( ! class_exists( 'SellAI_Result_Ranker' ) ) return [];

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        // Also add stem prefixes: for each token ≥ 5 chars, also match the
        // token without its last letter ("kabel" → "kabe" stems stored).
        // Not for phrase lookups ($require_all), which count distinct words.
        $all_tokens = array_slice( array_values( array_unique( $normalized_tokens ) ), 0, 40 );
        if ( ! $require_all ) {
            foreach ( $all_tokens as $t ) {
                if ( mb_strlen( $t ) >= 5 ) {
                    $all_tokens[] = mb_substr( $t, 0, mb_strlen( $t ) - 1 );
                }
            }
        }
        $all_tokens    = array_values( array_unique( $all_tokens ) );
        $placeholders2 = implode( ', ', array_fill( 0, count( $all_tokens ), '%s' ) );
        $having        = $require_all > 0 ? $wpdb->prepare( ' HAVING COUNT(DISTINCT normalized_token) >= %d', $require_all ) : '';

        // Query: sum of weights for each matching product, ordered by relevance
        $sql = $wpdb->prepare(
            "SELECT product_id,
                    SUM(weight) AS source_score,
                    COUNT(DISTINCT source_field) AS field_count,
                    GROUP_CONCAT(DISTINCT source_field ORDER BY weight DESC) AS matched_fields
             FROM {$table}
             WHERE normalized_token IN ({$placeholders2})
             GROUP BY product_id{$having}
             ORDER BY source_score DESC
             LIMIT %d",
            array_merge( $all_tokens, [ $limit * 3 ] ) // over-fetch to allow post-filtering
        );

        $rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( empty( $rows ) ) return [];

        $results = [];
        foreach ( $rows as $row ) {
            $results[] = [
                'product_id'    => (int) $row->product_id,
                'source_score'  => (float) $row->source_score,
                'source'        => 'token_index',
                'field_count'   => (int) $row->field_count,
                'matched_fields'=> $row->matched_fields,
            ];
        }

        return array_slice( $results, 0, $limit );
    }

    /* ──────────────────────────── SYNC HEALTH / RECONCILE ── */

    /**
     * Daily: schedule products that are missing from the index (new products
     * whose job was lost, imports without hooks) and drop rows of products
     * that are no longer published.
     */
    public static function reconcile(): void {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $missing = $wpdb->get_col(
            "SELECT p.ID FROM {$wpdb->posts} p
             WHERE p.post_type = 'product' AND p.post_status = 'publish'
               AND NOT EXISTS ( SELECT 1 FROM {$table} si WHERE si.product_id = p.ID )
             ORDER BY p.ID ASC
             LIMIT 2000"
        );
        foreach ( $missing as $pid ) {
            self::schedule_index_product( (int) $pid );
        }
        self::delete_orphans();
        delete_transient( self::HEALTH_CACHE );
    }

    /** Remove index rows of products that are not published any more. */
    public static function delete_orphans(): void {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $wpdb->query(
            "DELETE si FROM {$table} si
             LEFT JOIN {$wpdb->posts} p ON p.ID = si.product_id AND p.post_type = 'product' AND p.post_status = 'publish'
             WHERE p.ID IS NULL"
        );
    }

    /**
     * Index health for the admin panel. Cached for 10 minutes: counting the
     * rows of a large index on every page load slows the panel down.
     */
    public static function get_health_stats( bool $fresh = false ): array {
        $cached = $fresh ? false : get_transient( self::HEALTH_CACHE );
        if ( is_array( $cached ) ) {
            $cached['index_status'] = ( get_option( self::PROGRESS_KEY, [] )['status'] ?? 'idle' );
            return $cached;
        }

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $indexed_count  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT product_id) FROM {$table}" );
        $total_products = (int) ( wp_count_posts( 'product' )->publish ?? 0 );
        $total_tokens   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
        $progress       = get_option( self::PROGRESS_KEY, [] );

        $stale_count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->posts} p
             WHERE p.post_type = 'product' AND p.post_status = 'publish'
               AND NOT EXISTS ( SELECT 1 FROM {$table} si WHERE si.product_id = p.ID )"
        );

        $stats = [
            'indexed_products' => $indexed_count,
            'total_products'   => $total_products,
            'coverage_pct'     => $total_products > 0 ? round( min( $indexed_count, $total_products ) / $total_products * 100, 1 ) : 0,
            'total_tokens'     => $total_tokens,
            'avg_tokens'       => $indexed_count > 0 ? round( $total_tokens / $indexed_count, 1 ) : 0,
            'stale_products'   => $stale_count,
            'index_status'     => $progress['status'] ?? 'idle',
            'last_started'     => $progress['started'] ?? null,
        ];
        set_transient( self::HEALTH_CACHE, $stats, 10 * MINUTE_IN_SECONDS );
        return $stats;
    }

    /* ──────────────────────────────── HELPERS ── */

    private static function get_product_ids( int $offset, int $limit ): array {
        global $wpdb;
        return $wpdb->get_col( $wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
             WHERE post_type = 'product' AND post_status = 'publish'
             ORDER BY ID ASC
             LIMIT %d OFFSET %d",
            $limit, $offset
        ) );
    }

    private static function is_product( int $post_id ): bool {
        return get_post_type( $post_id ) === 'product';
    }

    private static function batch_insert( string $table, array $rows ): void {
        if ( empty( $rows ) ) return;
        global $wpdb;

        $values  = [];
        $placeholders = [];

        foreach ( $rows as $r ) {
            $placeholders[] = '(%d, %s, %s, %s, %d, %s, %s)';
            $values[] = $r['product_id'];
            $values[] = $r['token'];
            $values[] = $r['normalized_token'];
            $values[] = $r['source_field'];
            $values[] = $r['weight'];
            $values[] = $r['language'];
            $values[] = $r['token_type'];
        }

        $wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $placeholders contains only the literal string '(%d,%s,…)' built in a controlled loop; not user input. All row values are parameterized via $wpdb->prepare().
            $wpdb->prepare(
                'INSERT INTO ' . esc_sql( $table ) . ' (product_id, token, normalized_token, source_field, weight, language, token_type) VALUES '
                . implode( ', ', $placeholders ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- same as above.
                $values
            )
        );
    }
}
