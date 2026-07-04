<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Search_Metrics — Lightweight Search Quality Monitoring
 *
 * Tracks search performance metrics in wp_options (no extra tables):
 *   - Total searches
 *   - Zero-result rate (queries returning 0 products)
 *   - Average result count
 *   - Top zero-result queries (for optimization insights)
 *   - Average response time
 *
 * Data stored in a single option, rotated daily.
 * Viewable in admin panel.
 * Zero overhead: only writes on search completion.
 */
class SellAI_Search_Metrics {

    const OPTION_KEY = 'sellai_search_metrics';
    const MAX_ZERO_QUERIES = 50;

    /**
     * Record a completed search.
     *
     * @param string $query        Original user query.
     * @param int    $result_count Number of products returned.
     * @param float  $duration_ms  Search duration in milliseconds.
     */
    public static function record( string $query, int $result_count, float $duration_ms = 0.0 ): void {
        $metrics = self::get_metrics();
        $today = wp_date( 'Y-m-d' );

        // Reset daily counters if day changed
        if ( ( $metrics['date'] ?? '' ) !== $today ) {
            $metrics = self::fresh_metrics( $today );
        }

        $metrics['total_searches']++;
        $metrics['total_results'] += $result_count;

        if ( $result_count === 0 ) {
            $metrics['zero_result_count']++;
            // Track zero-result queries (keep last N unique)
            $q_lower = mb_strtolower( mb_substr( trim( $query ), 0, 100 ) );
            if ( ! in_array( $q_lower, $metrics['zero_queries'], true ) ) {
                $metrics['zero_queries'][] = $q_lower;
                if ( count( $metrics['zero_queries'] ) > self::MAX_ZERO_QUERIES ) {
                    $metrics['zero_queries'] = array_slice( $metrics['zero_queries'], -self::MAX_ZERO_QUERIES );
                }
            }
        }

        if ( $duration_ms > 0 ) {
            $metrics['total_duration_ms'] += $duration_ms;
        }

        // Write at most every 5 searches to reduce DB writes
        if ( $metrics['total_searches'] % 5 === 0 || $result_count === 0 ) {
            update_option( self::OPTION_KEY, $metrics, false );
        } else {
            // Use non-autoloaded transient for intermediate updates
            set_transient( self::OPTION_KEY . '_pending', $metrics, HOUR_IN_SECONDS );
        }
    }

    /**
     * Get current metrics.
     */
    public static function get_metrics(): array {
        $metrics = get_option( self::OPTION_KEY, [] );
        if ( empty( $metrics ) ) {
            // Check pending transient
            $pending = get_transient( self::OPTION_KEY . '_pending' );
            if ( is_array( $pending ) && ! empty( $pending ) ) {
                return $pending;
            }
            return self::fresh_metrics( wp_date( 'Y-m-d' ) );
        }
        return $metrics;
    }

    /**
     * Get formatted stats for admin display.
     */
    public static function get_stats(): array {
        $m = self::get_metrics();
        $total = max( 1, $m['total_searches'] );

        return [
            'date'              => $m['date'],
            'total_searches'    => $m['total_searches'],
            'zero_result_rate'  => round( $m['zero_result_count'] / $total * 100, 1 ),
            'avg_results'       => round( $m['total_results'] / $total, 1 ),
            'avg_duration_ms'   => $m['total_searches'] > 0
                ? round( $m['total_duration_ms'] / $total, 0 )
                : 0,
            'zero_queries'      => $m['zero_queries'],
        ];
    }

    /**
     * Flush pending metrics to option.
     */
    public static function flush(): void {
        $pending = get_transient( self::OPTION_KEY . '_pending' );
        if ( is_array( $pending ) && ! empty( $pending ) ) {
            update_option( self::OPTION_KEY, $pending, false );
            delete_transient( self::OPTION_KEY . '_pending' );
        }
    }

    /**
     * Create fresh daily metrics structure.
     */
    private static function fresh_metrics( string $date ): array {
        return [
            'date'              => $date,
            'total_searches'    => 0,
            'zero_result_count' => 0,
            'total_results'     => 0,
            'total_duration_ms' => 0.0,
            'zero_queries'      => [],
        ];
    }
}
