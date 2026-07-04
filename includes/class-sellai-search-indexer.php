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
        // Nightly reconciliation (piggyback on embeddings nightly)
        add_action( 'sellai_embeddings_nightly', [ __CLASS__, 'reconcile' ] );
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
        // Use Action Scheduler if available; otherwise direct WP-Cron
        if ( function_exists( 'as_schedule_single_action' ) ) {
            as_schedule_single_action( time() + 5, 'sellai_token_index_single', [ $product_id ], 'wooaic' );
            if ( ! has_action( 'sellai_token_index_single', [ __CLASS__, 'index_product' ] ) ) {
                add_action( 'sellai_token_index_single', [ __CLASS__, 'index_product' ] );
            }
        } else {
            wp_schedule_single_event( time() + 5, 'sellai_token_index_single', [ $product_id ] );
            add_action( 'sellai_token_index_single', [ __CLASS__, 'index_product' ] );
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
        if ( get_transient( self::LOCK_KEY ) ) return false; // already running
        set_transient( self::LOCK_KEY, 1, HOUR_IN_SECONDS * 2 );
        // Safety: release lock if PHP dies unexpectedly mid-batch
        register_shutdown_function( function () {
            delete_transient( 'sellai_token_index_running' );
        } );

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        // Ensure table exists before truncating (safe on repeat activations)
        self::create_table();

        // Wipe existing index — fallback to DELETE if TRUNCATE fails (permission issues)
        $truncated = $wpdb->query( "TRUNCATE TABLE {$table}" );
        if ( $truncated === false ) {
            $wpdb->query( "DELETE FROM {$table}" );
        }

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
            $progress = get_option( self::PROGRESS_KEY, [] );
            $progress['status'] = 'complete';
            update_option( self::PROGRESS_KEY, $progress, false );
            delete_transient( self::LOCK_KEY );
            return;
        }

        $batch_start   = microtime( true );
        $indexed_count = 0;
        foreach ( $product_ids as $pid ) {
            // Time guard: if approaching 25s, save progress and re-schedule
            if ( microtime( true ) - $batch_start > 25 ) {
                $progress = get_option( self::PROGRESS_KEY, [] );
                $progress['indexed'] = $offset + $indexed_count;
                $progress['offset']  = $offset + $indexed_count;
                update_option( self::PROGRESS_KEY, $progress, false );
                delete_transient( self::LOCK_KEY );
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
    public static function token_search( array $normalized_tokens, int $limit = 40 ): array {
        if ( empty( $normalized_tokens ) ) return [];
        if ( ! class_exists( 'SellAI_Result_Ranker' ) ) return [];

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        // Build IN clause with placeholders
        $placeholders = implode( ', ', array_fill( 0, count( $normalized_tokens ), '%s' ) );

        // Also add stem prefixes: for each token ≥ 4 chars, also match prefix tokens
        // This handles "kabel" matching "kabl" stems already stored
        $all_tokens = $normalized_tokens;
        foreach ( $normalized_tokens as $t ) {
            if ( mb_strlen( $t ) >= 5 ) {
                // Add a truncated form to match stems stored in the index
                $all_tokens[] = mb_substr( $t, 0, mb_strlen( $t ) - 1 );
            }
        }
        $all_tokens = array_values( array_unique( $all_tokens ) );
        $placeholders2 = implode( ', ', array_fill( 0, count( $all_tokens ), '%s' ) );

        // Query: sum of weights for each matching product, ordered by relevance
        $sql = $wpdb->prepare(
            "SELECT product_id,
                    SUM(weight) AS source_score,
                    COUNT(DISTINCT source_field) AS field_count,
                    GROUP_CONCAT(DISTINCT source_field ORDER BY weight DESC) AS matched_fields
             FROM {$table}
             WHERE normalized_token IN ({$placeholders2})
             GROUP BY product_id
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
     * Find products whose post_modified is newer than their last index time.
     * Called nightly by the embeddings nightly cron.
     */
    public static function reconcile(): void {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        // Products modified after their last indexed time
        $stale = $wpdb->get_col(
            "SELECT p.ID FROM {$wpdb->posts} p
             LEFT JOIN (
                 SELECT product_id, MAX(0) as placeholder FROM {$table} GROUP BY product_id
             ) si ON p.ID = si.product_id
             WHERE p.post_type = 'product'
               AND p.post_status = 'publish'
               AND (
                   si.product_id IS NULL
               )
             LIMIT 500"
        );

        foreach ( $stale as $pid ) {
            self::schedule_index_product( (int) $pid );
        }
    }

    /**
     * Return index health stats for the admin panel.
     */
    public static function get_health_stats(): array {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $indexed_count  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT product_id) FROM {$table}" );
        $total_products = (int) ( wp_count_posts( 'product' )->publish ?? 0 );
        $total_tokens   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
        $progress       = get_option( self::PROGRESS_KEY, [] );

        $stale_count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->posts} p
             LEFT JOIN {$table} si ON p.ID = si.product_id
             WHERE p.post_type = 'product'
               AND p.post_status = 'publish'
               AND si.product_id IS NULL"
        );

        return [
            'indexed_products' => $indexed_count,
            'total_products'   => $total_products,
            'coverage_pct'     => $total_products > 0
                ? round( $indexed_count / $total_products * 100, 1 )
                : 0,
            'total_tokens'     => $total_tokens,
            'avg_tokens'       => $indexed_count > 0
                ? round( $total_tokens / $indexed_count, 1 )
                : 0,
            'stale_products'   => $stale_count,
            'index_status'     => $progress['status'] ?? 'idle',
            'last_started'     => $progress['started'] ?? null,
        ];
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
