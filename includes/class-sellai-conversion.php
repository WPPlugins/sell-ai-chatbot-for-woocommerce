<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
/**
 * Conversion Tracking
 * Tracks: chat_started, product_viewed, add_to_cart, order_placed
 * Links sessions to WooCommerce orders via session_id cookie.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Conversion {

    public static function init() {
        // Track order placement
        add_action( 'woocommerce_thankyou',            [ __CLASS__, 'track_order' ], 10, 1 );
        add_action( 'woocommerce_payment_complete',    [ __CLASS__, 'track_order' ], 10, 1 );

        // AJAX tracking from frontend
        add_action( 'wp_ajax_sellai_track',        [ __CLASS__, 'handle_track' ] );
        add_action( 'wp_ajax_nopriv_sellai_track', [ __CLASS__, 'handle_track' ] );

        // Admin: export endpoint
        add_action( 'wp_ajax_sellai_export_conversions', [ __CLASS__, 'export_csv' ] );
    }

    // ---- Track order ----------------------------------------------------------

    public static function track_order( int $order_id ) {
        if ( ! $order_id ) return;
        $order      = wc_get_order( $order_id );
        if ( ! $order ) return;

        $session_id = SellAI_Session::get_cookie_session_id();

        if ( ! $session_id ) return;

        global $wpdb;

        // Only attribute if this session had an actual chat conversation
        $l        = $wpdb->prefix . 'sellai_chat_logs';
        $has_chat = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$l} WHERE session_id = %s LIMIT 1",
            $session_id
        ) );
        if ( ! $has_chat ) return;

        // Avoid double-tracking (order meta API — HPOS compatible)
        if ( $order->get_meta( '_sellai_tracked' ) ) return;
        $order->update_meta_data( '_sellai_tracked', 1 );
        $order->save();
        $wpdb->insert(
            $wpdb->prefix . 'sellai_conversions',
            [
                'session_id'  => $session_id,
                'event_type'  => 'order_placed',
                'order_id'    => $order_id,
                'order_value' => (float) $order->get_total(),
                'created_at'  => current_time( 'mysql' ),
            ],
            [ '%s', '%s', '%d', '%f', '%s' ]
        );

        // Behavioural ranking: purchases are recorded only here, server-side.
        if ( class_exists( 'SellAI_Search_Log' ) ) {
            $product_ids = [];
            foreach ( $order->get_items() as $item ) {
                if ( $item instanceof WC_Order_Item_Product ) {
                    $product_ids[] = (int) $item->get_product_id();
                }
            }
            SellAI_Search_Log::log_purchases( $session_id, $product_ids );
        }
    }

    // ---- AJAX tracking (add_to_cart, chat_started, product_viewed) -----------

    public static function handle_track() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );

        $event      = sanitize_text_field( wp_unslash( $_POST['event']      ?? '' ) );
        $product_id = intval( wp_unslash( $_POST['product_id'] ?? 0 ) );
        $session_id = SellAI_Session::get_session_id();

        $allowed_events = [ 'chat_started', 'product_viewed', 'add_to_cart' ];
        if ( ! in_array( $event, $allowed_events ) ) {
            wp_send_json_error();
        }

        global $wpdb;
        $wpdb->insert(
            $wpdb->prefix . 'sellai_conversions',
            [
                'session_id' => $session_id,
                'event_type' => $event,
                'product_id' => $product_id,
                'created_at' => current_time( 'mysql' ),
            ],
            [ '%s', '%s', '%d', '%s' ]
        );

        wp_send_json_success();
    }

    // ---- Stats for analytics page --------------------------------------------

    public static function get_stats( int $days = 30 ): array {
        global $wpdb;
        $t = $wpdb->prefix . 'sellai_conversions';
        $l = $wpdb->prefix . 'sellai_chat_logs';

        $since      = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );
        $prev_since = gmdate( 'Y-m-d', strtotime( "-{$days} days", strtotime( $since ) ) );

        // Sessions that started a chat
        $chat_sessions = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id) FROM {$l} WHERE DATE(created_at) >= %s",
            $since
        ) );

        // Sessions that placed an order
        $order_sessions = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id) FROM {$t} WHERE event_type = 'order_placed' AND DATE(created_at) >= %s",
            $since
        ) );

        // Revenue attributed to chat sessions
        $revenue = (float) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(order_value),0) FROM {$t} WHERE event_type = 'order_placed' AND DATE(created_at) >= %s",
            $since
        ) );

        // Add to cart events
        $cart_events = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$t} WHERE event_type = 'add_to_cart' AND DATE(created_at) >= %s",
            $since
        ) );

        // Conversion rate
        $conv_rate = $chat_sessions > 0 ? round( ( $order_sessions / $chat_sessions ) * 100, 1 ) : 0;

        // Daily revenue data
        $daily = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(created_at) as date,
                    COUNT(DISTINCT session_id) as orders,
                    SUM(order_value) as revenue
             FROM {$t}
             WHERE event_type = 'order_placed' AND DATE(created_at) >= %s
             GROUP BY DATE(created_at) ORDER BY date ASC",
            $since
        ) );

        // Top products added to cart
        $top_products = $wpdb->get_results( $wpdb->prepare(
            "SELECT product_id, COUNT(*) as count
             FROM {$t}
             WHERE event_type = 'add_to_cart' AND product_id > 0 AND DATE(created_at) >= %s
             GROUP BY product_id ORDER BY count DESC LIMIT 5",
            $since
        ) );

        // Total sessions and daily activity from chat logs
        $total_sessions = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id) FROM {$l} WHERE DATE(created_at) >= %s", $since
        ) );
        $today_sessions = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT session_id) FROM {$l} WHERE DATE(created_at) = CURDATE()"
        );
        $total_tokens = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(tokens_used),0) FROM {$l} WHERE role='assistant' AND DATE(created_at) >= %s", $since
        ) );
        $daily_data = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(created_at) as date, COUNT(DISTINCT session_id) as sessions
             FROM {$l} WHERE DATE(created_at) >= %s
             GROUP BY DATE(created_at) ORDER BY date ASC",
            $since
        ) );

        // Top questions (most common user messages, clustered by first 60 chars)
        $top_questions = $wpdb->get_results( $wpdb->prepare(
            "SELECT SUBSTRING(message, 1, 80) as question, COUNT(*) as count
             FROM {$l}
             WHERE role='user' AND DATE(created_at) >= %s AND LENGTH(message) > 5
             GROUP BY SUBSTRING(message, 1, 60)
             ORDER BY count DESC LIMIT 10",
            $since
        ) );

        // Intent breakdown from conversations table
        $intent_stats = [];
        if ( class_exists( 'SellAI_Conversations' ) ) {
            global $wpdb;
            $ct = $wpdb->prefix . SellAI_Conversations::TABLE_CONV;
            $intent_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT intent, COUNT(*) as count FROM {$ct}
                 WHERE last_message_at >= %s GROUP BY intent ORDER BY count DESC",
                gmdate( 'Y-m-d', strtotime( "-{$days} days" ) )
            ) );
            foreach ( $intent_rows as $row ) {
                $intent_stats[ $row->intent ] = (int) $row->count;
            }
        }

        // Previous-period metrics for delta comparison
        $prev_sessions = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id) FROM {$l} WHERE DATE(created_at) >= %s AND DATE(created_at) < %s",
            $prev_since, $since
        ) );
        $prev_order_sessions = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id) FROM {$t} WHERE event_type = 'order_placed' AND DATE(created_at) >= %s AND DATE(created_at) < %s",
            $prev_since, $since
        ) );
        $prev_revenue = (float) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(order_value),0) FROM {$t} WHERE event_type = 'order_placed' AND DATE(created_at) >= %s AND DATE(created_at) < %s",
            $prev_since, $since
        ) );
        $prev_cart_events = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$t} WHERE event_type = 'add_to_cart' AND DATE(created_at) >= %s AND DATE(created_at) < %s",
            $prev_since, $since
        ) );
        $prev_conv_rate = $prev_sessions > 0 ? round( ( $prev_order_sessions / $prev_sessions ) * 100, 1 ) : 0;

        // Wishlist events
        $wishlist_events = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$t} WHERE event_type = 'wishlist_add' AND DATE(created_at) >= %s", $since
        ) );

        // Comparison events
        $compare_events = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$t} WHERE event_type = 'compare' AND DATE(created_at) >= %s", $since
        ) );

        // API cost estimate — per-model pricing (input ~0.35x tokens, output ~0.65x of total logged)
        // GPT-5: $1.25/1M input, $10.00/1M output
        // GPT-5-mini: $0.25/1M input, $2.00/1M output
        // We log only output tokens; estimate input as ~50% of output for system prompts
        $model = SellAI_Options::get( 'openai_model', 'gpt-5' );
        // USD per 1M tokens (input / output).
        $pricing = [
            'gpt-5'        => [ 'in' => 1.25,  'out' => 10.00 ],
            'gpt-5-mini'   => [ 'in' => 0.25,  'out' => 2.00  ],
            'gpt-4o'       => [ 'in' => 2.50,  'out' => 10.00 ],
            'gpt-4o-mini'  => [ 'in' => 0.15,  'out' => 0.60  ],
            'gpt-4-turbo'  => [ 'in' => 10.00, 'out' => 30.00 ],
            'gpt-4'        => [ 'in' => 30.00, 'out' => 60.00 ],
        ];
        $rates       = $pricing[ $model ] ?? $pricing['gpt-5'];
        $out_tokens  = $total_tokens;
        $in_tokens   = (int) ( $total_tokens * 0.5 ); // estimated
        $est_api_cost = round(
            ( $in_tokens  / 1_000_000 * $rates['in'] ) +
            ( $out_tokens / 1_000_000 * $rates['out'] ),
            4
        );

        // Daily token breakdown for cost chart
        $daily_tokens = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(created_at) as date, COALESCE(SUM(tokens_used),0) as tokens
             FROM {$l} WHERE role='assistant' AND DATE(created_at) >= %s
             GROUP BY DATE(created_at) ORDER BY date ASC",
            $since
        ) );

        // Total messages sent in period
        $total_messages = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$l} WHERE role='user' AND DATE(created_at) >= %s", $since
        ) );
        $avg_tokens_per_msg = $total_messages > 0 ? round( $total_tokens / $total_messages ) : 0;

        return compact(
            'chat_sessions', 'order_sessions', 'revenue', 'cart_events', 'conv_rate',
            'daily', 'top_products',
            'total_sessions', 'today_sessions', 'total_tokens', 'daily_data',
            'top_questions', 'intent_stats', 'wishlist_events', 'compare_events',
            'est_api_cost', 'daily_tokens', 'total_messages', 'avg_tokens_per_msg', 'model',
            'prev_sessions', 'prev_revenue', 'prev_cart_events', 'prev_conv_rate'
        );
    }

    // ---- CSV Export ----------------------------------------------------------

    public static function export_csv() {
        if ( ! sellai_can_manage() ) wp_die( 'Unauthorized' );
        check_admin_referer( 'sellai_export_conversions' );

        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}sellai_conversions ORDER BY created_at DESC",
            ARRAY_A
        );

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=sellai-conversions-' . gmdate( 'Y-m-d' ) . '.csv' );

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        fputcsv( $out, [ 'ID', 'Session ID', 'Event', 'Product ID', 'Order ID', 'Order Value', 'Date' ] );
        foreach ( $rows as $row ) {
            fputcsv( $out, array_map( 'sellai_csv_cell', [
                $row['id'], $row['session_id'], $row['event_type'],
                $row['product_id'], $row['order_id'], $row['order_value'], $row['created_at'],
            ] ) );
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }
}
