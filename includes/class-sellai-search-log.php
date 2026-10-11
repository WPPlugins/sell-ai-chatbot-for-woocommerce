<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Search_Log — Behavioral Ranking & Search Event Tracking
 *
 * Tracks user interactions with chatbot search results to improve future rankings.
 * Creates table: wp_sellai_search_log
 *
 * Action types and weights:
 *   view         → product card was displayed (implicit)
 *   click        → user clicked product link     (+5)
 *   add_to_cart  → user added to cart via chatbot (+15)
 *   purchase     → order completed after chatbot  (+25)
 *
 * The behavior score is used by SellAI_Product_Selector to boost
 * products that historically performed well for similar queries.
 *
 * Since 1.5.0 every product search also adds one row without a product
 * (product_id 0, see log_search()): action 'search' when the query matched
 * products, 'search_zero' when it matched none. These rows have no behaviour
 * weight; they feed the search metrics (SellAI_Search_Metrics) and the Pro
 * analytics (search volume, zero-result rate, top queries).
 */
class SellAI_Search_Log {

    /** @var string Table name suffix */
    const TABLE_SUFFIX = 'sellai_search_log';

    /** Search row: the query matched at least one product. */
    const ACTION_SEARCH = 'search';

    /** Search row: the query matched no product. */
    const ACTION_SEARCH_ZERO = 'search_zero';

    /** @var bool|null Whether the table exists (checked once per request). */
    private static $table_exists = null;

    /** @var array Action weights for behavior score */
    const ACTION_WEIGHTS = [
        'view'        => 0,
        'click'       => 5,
        'add_to_cart' => 15,
        'purchase'    => 25,
    ];

    /** @var int Days of data to consider for behavior score */
    const SCORE_WINDOW_DAYS = 90;

    /**
     * Create the search log table.
     */
    public static function create_table(): void {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;
        $c     = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( "CREATE TABLE IF NOT EXISTS {$table} (
            id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            query       VARCHAR(500) NOT NULL,
            product_id  BIGINT(20) UNSIGNED NOT NULL,
            action      VARCHAR(32) NOT NULL DEFAULT 'view',
            session_id  VARCHAR(64) DEFAULT '',
            created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_query_product (query(100), product_id),
            KEY idx_product_action (product_id, action),
            KEY idx_created_at (created_at)
        ) {$c};" );
    }

    /**
     * Log a search interaction event.
     *
     * @param string $query      Normalized search query.
     * @param int    $product_id Product ID.
     * @param string $action     Action type: view, click, add_to_cart, purchase.
     * @param string $session_id Session ID (optional).
     */
    public static function log_event( string $query, int $product_id, string $action, string $session_id = '' ): void {
        if ( ! $query || ! $product_id ) return;
        if ( ! isset( self::ACTION_WEIGHTS[ $action ] ) ) return;

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        // Check if table exists before inserting
        $table_exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s",
            DB_NAME, $table
        ) );
        if ( ! $table_exists ) return;

        $wpdb->insert( $table, [
            'query'      => mb_substr( mb_strtolower( trim( $query ) ), 0, 500 ),
            'product_id' => $product_id,
            'action'     => $action,
            'session_id' => $session_id,
            'created_at' => current_time( 'mysql' ),
        ], [ '%s', '%d', '%s', '%s', '%s' ] );
    }

    /**
     * Log one product search (one row per search, product_id 0).
     *
     * @param string $query        Normalized search query.
     * @param int    $result_count Number of products the query matched.
     * @param string $session_id   Session ID (optional).
     */
    public static function log_search( string $query, int $result_count, string $session_id = '' ): void {
        $query = mb_substr( mb_strtolower( trim( $query ) ), 0, 500 );
        if ( $query === '' || ! self::table_exists() ) return;

        global $wpdb;
        $wpdb->insert( $wpdb->prefix . self::TABLE_SUFFIX, [
            'query'      => $query,
            'product_id' => 0,
            'action'     => $result_count > 0 ? self::ACTION_SEARCH : self::ACTION_SEARCH_ZERO,
            'session_id' => $session_id,
            'created_at' => current_time( 'mysql' ),
        ], [ '%s', '%d', '%s', '%s', '%s' ] );
    }

    /**
     * Whether the search log table exists (cached for the request).
     */
    private static function table_exists(): bool {
        if ( self::$table_exists === null ) {
            global $wpdb;
            self::$table_exists = (bool) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s",
                DB_NAME, $wpdb->prefix . self::TABLE_SUFFIX
            ) );
        }
        return self::$table_exists;
    }

    /**
     * Log multiple product views at once (batch insert).
     *
     * @param string $query       Normalized search query.
     * @param array  $product_ids Product IDs.
     * @param string $session_id  Session ID.
     */
    public static function log_views( string $query, array $product_ids, string $session_id = '' ): void {
        foreach ( $product_ids as $pid ) {
            self::log_event( $query, (int) $pid, 'view', $session_id );
        }
    }

    /**
     * Get behavior score for a specific query-product pair.
     *
     * Score = (clicks × 5) + (add_to_cart × 15) + (purchase × 25)
     * Only considers events from the last SCORE_WINDOW_DAYS days.
     *
     * @param  string $query      Search query.
     * @param  int    $product_id Product ID.
     * @return float  Behavior score.
     */
    public static function get_behavior_score( string $query, int $product_id ): float {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        // Check if table exists
        $table_exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s",
            DB_NAME, $table
        ) );
        if ( ! $table_exists ) return 0.0;

        $query_normalized = mb_strtolower( trim( $query ) );
        $cutoff_date      = gmdate( 'Y-m-d H:i:s', time() - ( self::SCORE_WINDOW_DAYS * DAY_IN_SECONDS ) );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT action, COUNT(*) as cnt
             FROM {$table}
             WHERE query = %s AND product_id = %d AND created_at >= %s
             GROUP BY action",
            $query_normalized,
            $product_id,
            $cutoff_date
        ) );

        if ( empty( $rows ) ) return 0.0;

        $score = 0.0;
        foreach ( $rows as $row ) {
            $weight = self::ACTION_WEIGHTS[ $row->action ] ?? 0;
            $score += (int) $row->cnt * $weight;
        }

        return $score;
    }

    /**
     * Get behavior scores for multiple products at once (batch query).
     *
     * @param  string $query       Search query.
     * @param  array  $product_ids Product IDs.
     * @return array  [ product_id => score ]
     */
    public static function get_behavior_scores( string $query, array $product_ids ): array {
        if ( empty( $product_ids ) || ! $query ) return [];

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        // Check if table exists
        $table_exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s",
            DB_NAME, $table
        ) );
        if ( ! $table_exists ) return [];

        $query_normalized = mb_strtolower( trim( $query ) );
        $cutoff_date      = gmdate( 'Y-m-d H:i:s', time() - ( self::SCORE_WINDOW_DAYS * DAY_IN_SECONDS ) );
        $product_ids     = array_values( array_map( 'intval', $product_ids ) );
        $id_placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );

        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $id_placeholders contains %d × count($product_ids); array_merge passes all args
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT product_id, action, COUNT(*) as cnt
             FROM {$table}
             WHERE query = %s AND product_id IN ({$id_placeholders}) AND created_at >= %s
             GROUP BY product_id, action",
            array_merge( [ $query_normalized ], $product_ids, [ $cutoff_date ] )
        ) );

        $scores = [];
        foreach ( $rows as $row ) {
            $pid    = (int) $row->product_id;
            $weight = self::ACTION_WEIGHTS[ $row->action ] ?? 0;
            if ( ! isset( $scores[ $pid ] ) ) $scores[ $pid ] = 0.0;
            $scores[ $pid ] += (int) $row->cnt * $weight;
        }

        return $scores;
    }

    /**
     * Record purchases of products that the chatbot showed in this session.
     * Called server-side from order tracking; each product is attributed to the
     * most recent query under which it was shown.
     *
     * @param string $session_id  Chat session ID linked to the order.
     * @param int[]  $product_ids Purchased product IDs.
     */
    public static function log_purchases( string $session_id, array $product_ids ): void {
        if ( ! $session_id || empty( $product_ids ) ) return;

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        foreach ( array_unique( array_map( 'intval', $product_ids ) ) as $pid ) {
            $query = $wpdb->get_var( $wpdb->prepare(
                "SELECT query FROM {$table}
                 WHERE session_id = %s AND product_id = %d AND action = 'view'
                 ORDER BY id DESC LIMIT 1",
                $session_id,
                $pid
            ) );
            if ( $query ) {
                self::log_event( (string) $query, $pid, 'purchase', $session_id );
            }
        }
    }

    /**
     * Prune old search log entries.
     * Called by cron to keep the table manageable.
     *
     * @param int $retention_days Days to keep (default: 365).
     */
    public static function prune( int $retention_days = 365 ): void {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        $table_exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s",
            DB_NAME, $table
        ) );
        if ( ! $table_exists ) return;

        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$table} WHERE created_at < DATE_SUB( NOW(), INTERVAL %d DAY )",
            $retention_days
        ) );
    }
}
