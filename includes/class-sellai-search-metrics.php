<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Search_Metrics — search quality metrics.
 *
 * Every product search is recorded as one row of the search log table
 * (SellAI_Search_Log::log_search(): action 'search' or 'search_zero'), so the
 * metrics can be aggregated with SQL for any date range: number of searches,
 * zero-result rate and the queries that found nothing.
 *
 * Up to 1.4.6 the metrics lived in the 'sellai_search_metrics' option (reset
 * every day) with intermediate counts in a 'sellai_search_metrics_pending'
 * transient. The pending counts were never read back by record() and nothing
 * flushed them, so most searches were lost. Both are removed on upgrade
 * (delete_legacy_data()).
 */
class SellAI_Search_Metrics {

    /** Option used up to 1.4.6 (deleted on upgrade). */
    const OPTION_KEY = 'sellai_search_metrics';

    /** Transient used up to 1.4.6 (deleted on upgrade). */
    const LEGACY_PENDING_KEY = 'sellai_search_metrics_pending';

    /**
     * Record a completed product search.
     *
     * @param string $query        Search query (normalized).
     * @param int    $result_count Number of products the query matched.
     * @param string $session_id   Chat session ID (optional).
     */
    public static function record( string $query, int $result_count, string $session_id = '' ): void {
        if ( class_exists( 'SellAI_Search_Log' ) ) {
            SellAI_Search_Log::log_search( $query, $result_count, $session_id );
        }
    }

    /**
     * Aggregated metrics for a date range (site time, both days inclusive).
     *
     * @param string $from  First day, Y-m-d.
     * @param string $to    Last day, Y-m-d.
     * @param int    $limit Number of zero-result queries to return.
     * @return array{searches: int, zero_results: int, zero_result_rate: float, zero_queries: array<int, array{query: string, count: int}>}
     */
    public static function get_stats( string $from, string $to, int $limit = 10 ): array {
        global $wpdb;
        $table = $wpdb->prefix . SellAI_Search_Log::TABLE_SUFFIX;
        $start = $from . ' 00:00:00';
        $end   = gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) ) . ' 00:00:00';

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT COUNT(*) AS searches, COALESCE(SUM(action = %s), 0) AS zero_results
             FROM {$table}
             WHERE action IN (%s, %s) AND created_at >= %s AND created_at < %s",
            SellAI_Search_Log::ACTION_SEARCH_ZERO,
            SellAI_Search_Log::ACTION_SEARCH, SellAI_Search_Log::ACTION_SEARCH_ZERO,
            $start, $end
        ) );
        $searches = (int) ( $row->searches ?? 0 );
        $zero     = (int) ( $row->zero_results ?? 0 );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT query, COUNT(*) AS cnt FROM {$table}
             WHERE action = %s AND created_at >= %s AND created_at < %s
             GROUP BY query ORDER BY cnt DESC LIMIT %d",
            SellAI_Search_Log::ACTION_SEARCH_ZERO, $start, $end, max( 1, $limit )
        ) );

        $zero_queries = [];
        foreach ( (array) $rows as $r ) {
            $zero_queries[] = [ 'query' => (string) $r->query, 'count' => (int) $r->cnt ];
        }

        return [
            'searches'         => $searches,
            'zero_results'     => $zero,
            'zero_result_rate' => $searches > 0 ? round( $zero / $searches * 100, 1 ) : 0.0,
            'zero_queries'     => $zero_queries,
        ];
    }

    /**
     * Remove the option / transient used up to 1.4.6.
     */
    public static function delete_legacy_data(): void {
        delete_option( self::OPTION_KEY );
        delete_transient( self::LEGACY_PENDING_KEY );
    }
}
