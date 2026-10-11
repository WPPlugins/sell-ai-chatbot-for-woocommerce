<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
/**
 * Conversion Tracking
 * Tracks: chat_started, product_viewed, product_click, add_to_cart, order_placed
 *
 * Order attribution: when an order is created at checkout, the visitor's chat
 * session ID (first-party cookie 'sellai_session', set by the chat widget) is
 * stored in the order meta '_sellai_session' — only if that session had a chat
 * within the attribution window (filter 'sellai_attribution_window_days',
 * default 7 days). Nothing else is stored. The meta is written through the
 * WC_Order API (HPOS compatible). On the thank-you page / payment completion
 * (or the first later status change) the order is recorded once as an
 * 'order_placed' event.
 *
 * Revenue: each 'order_placed' row keeps the order's current status, currency
 * and refunded amount (columns order_status / order_currency / refunded_value),
 * updated on status changes, refunds, trash and deletion. Revenue counts only
 * rows whose status is in revenue_statuses() (paid statuses + on-hold) and
 * subtracts refunds, so cancelled, failed and refunded orders drop out.
 *
 * Renewal, resubscribe and switch orders of WooCommerce Subscriptions are
 * never chat-assisted, and an order is recorded only when it was created
 * within the attribution window of the session's chat. The session meta is
 * not copied to subscriptions or their renewals.
 *
 * Widget events ('sellai_track') are stored at most once per session + event
 * + product + day (duplicates are acknowledged without any write) and only
 * for products visitors can see. Clicks, add-to-cart and chat starts are
 * throttled per session and per IP; product views are only throttled in a
 * persistent object cache (never with option writes).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Conversion {

    /** Order meta holding the chat session ID of a chat-assisted order. */
    const SESSION_META = '_sellai_session';

    /** Order meta marking an order already recorded as 'order_placed'. */
    const TRACKED_META = '_sellai_tracked';

    /**
     * Days widget events (sellai_conversions) and search log rows are kept
     * for analytics, whether conversation logging is on or off
     * (sellai_cleanup_expired_data()).
     */
    const ANALYTICS_RETENTION_DAYS = 365;

    /** Default attribution window in days (filter 'sellai_attribution_window_days'). */
    const ATTRIBUTION_DAYS = 7;

    /** Events the widget may report through the public 'sellai_track' endpoint. */
    const TRACK_EVENTS = [ 'chat_started', 'product_viewed', 'product_click', 'add_to_cart' ];

    /** Widget event of an A/B test impression (Sell.AI Pro); see handle_track(). */
    const AB_IMPRESSION = 'ab_impression';

    /** Events that are about one product (a visible product ID is required). */
    const PRODUCT_EVENTS = [ 'product_viewed', 'product_click', 'add_to_cart' ];

    /** Events only possible inside an existing chat (product cards). */
    const CHAT_EVENTS = [ 'product_click', 'add_to_cart' ];

    /** Default widget event limits per hour (filter 'sellai_track_rate_limits'). */
    const TRACK_LIMITS = [ 'session' => 120, 'ip' => 600 ];

    /** Schema of the order columns of sellai_conversions (option SCHEMA_OPTION). */
    const SCHEMA_VERSION = 1;
    const SCHEMA_OPTION  = 'sellai_conversions_schema';

    /** Cron hook filling the order columns of rows recorded before they existed. */
    const BACKFILL_HOOK  = 'sellai_backfill_order_status';
    const BACKFILL_BATCH = 100;

    public static function init() {
        // Attribute the order to a chat session when it is created (classic + block checkout).
        add_action( 'woocommerce_checkout_order_created',            [ __CLASS__, 'attribute_order' ], 10, 1 );
        add_action( 'woocommerce_store_api_checkout_order_processed', [ __CLASS__, 'attribute_order' ], 10, 1 );

        // Track order placement
        add_action( 'woocommerce_thankyou',            [ __CLASS__, 'track_order' ], 10, 1 );
        add_action( 'woocommerce_payment_complete',    [ __CLASS__, 'track_order' ], 10, 1 );

        // Keep status, currency and refunds of recorded orders current.
        add_action( 'woocommerce_order_status_changed', [ __CLASS__, 'on_order_changed' ], 10, 1 );
        add_action( 'woocommerce_order_refunded',       [ __CLASS__, 'on_order_changed' ], 10, 1 );
        add_action( 'woocommerce_refund_deleted',       [ __CLASS__, 'on_refund_deleted' ], 10, 2 );
        add_action( 'woocommerce_trash_order',          [ __CLASS__, 'on_order_trashed' ], 10, 1 );
        add_action( 'woocommerce_untrash_order',        [ __CLASS__, 'on_order_changed' ], 10, 1 );
        add_action( 'woocommerce_delete_order',         [ __CLASS__, 'on_order_deleted' ], 10, 1 );
        add_action( self::BACKFILL_HOOK,                [ __CLASS__, 'backfill_order_columns' ] );

        // AJAX tracking from frontend
        add_action( 'wp_ajax_sellai_track',        [ __CLASS__, 'handle_track' ] );
        add_action( 'wp_ajax_nopriv_sellai_track', [ __CLASS__, 'handle_track' ] );

        // Admin: export endpoint
        add_action( 'wp_ajax_sellai_export_conversions', [ __CLASS__, 'export_csv' ] );

        // WooCommerce Subscriptions: keep the chat session off subscriptions and renewals.
        add_action( 'init', [ __CLASS__, 'register_subscription_filters' ] );

        // The order columns of existing installs are added by SellAI_DB_Upgrade
        // (wp-admin, cron or WP-CLI only, never on a visitor request).
    }

    // ---- Schema ---------------------------------------------------------------

    /**
     * Fill the order columns of rows recorded before they existed, in the
     * background (called by SellAI_DB_Upgrade once the columns exist).
     */
    public static function schedule_backfill(): void {
        if ( ! wp_next_scheduled( self::BACKFILL_HOOK ) ) {
            wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::BACKFILL_HOOK );
        }
    }

    /**
     * Whether sellai_conversions has the order columns.
     */
    public static function has_order_columns(): bool {
        return (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA_VERSION;
    }

    /**
     * Cron: fill status / currency / refunds of order rows recorded before
     * the columns existed, BACKFILL_BATCH orders per run.
     */
    public static function backfill_order_columns(): void {
        if ( ! self::has_order_columns() ) return;
        global $wpdb;
        $ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT order_id FROM {$wpdb->prefix}sellai_conversions
             WHERE event_type = 'order_placed' AND order_status IS NULL LIMIT %d",
            self::BACKFILL_BATCH
        ) );
        foreach ( (array) $ids as $id ) {
            $order = (int) $id > 0 ? wc_get_order( (int) $id ) : false;
            if ( $order ) {
                self::sync_order( $order, (int) $id );
            } else {
                self::set_order_status( (int) $id, 'deleted' );
            }
        }
        if ( count( (array) $ids ) === self::BACKFILL_BATCH ) {
            wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::BACKFILL_HOOK );
        }
    }

    // ---- Revenue ----------------------------------------------------------------

    /**
     * Order statuses (without 'wc-') that count as chat-assisted revenue:
     * WooCommerce's paid statuses plus on-hold.
     *
     * @return string[]
     */
    public static function revenue_statuses(): array {
        $statuses = function_exists( 'wc_get_is_paid_statuses' ) ? (array) wc_get_is_paid_statuses() : [ 'processing', 'completed' ];
        $statuses[] = 'on-hold';
        /**
         * Filter the order statuses counted as chat-assisted orders / revenue.
         *
         * @param string[] $statuses Status slugs without the 'wc-' prefix.
         */
        $statuses = (array) apply_filters( 'sellai_revenue_order_statuses', $statuses );
        $clean    = [];
        foreach ( $statuses as $status ) {
            $status = sanitize_key( preg_replace( '/^wc-/', '', (string) $status ) );
            if ( $status !== '' ) $clean[ $status ] = $status;
        }
        return array_values( $clean );
    }

    /**
     * SQL condition selecting 'order_placed' rows that count as revenue
     * (prepared; no condition before the order columns exist).
     */
    public static function revenue_where(): string {
        $statuses = self::revenue_statuses();
        if ( ! self::has_order_columns() ) return "event_type = 'order_placed'";
        if ( ! $statuses ) return '1 = 0';
        global $wpdb;
        $in = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
        return $wpdb->prepare( "event_type = 'order_placed' AND order_status IN ({$in})", $statuses );
    }

    /**
     * SQL expression of a row's revenue: order total minus refunds.
     */
    public static function revenue_value_sql(): string {
        return self::has_order_columns() ? 'GREATEST(order_value - refunded_value, 0)' : 'order_value';
    }

    /**
     * SQL expression of a row's currency ('' before the order columns exist).
     */
    public static function currency_sql(): string {
        return self::has_order_columns() ? "COALESCE(order_currency, '')" : "''";
    }

    // ---- Order attribution ----------------------------------------------------

    /**
     * Attribution window in days; 0 disables order attribution.
     */
    public static function attribution_window_days(): int {
        /**
         * Filter the order attribution window.
         *
         * An order is attributed to the chat when the visitor chatted within
         * this many days before checkout. The chat session cookie lives for
         * max( 7, window ) days (SellAI_Session::cookie_lifetime_days()), so a
         * longer window keeps the cookie long enough. 0 disables attribution.
         *
         * @param int $days Window in days (default 7).
         */
        $days = (int) apply_filters( 'sellai_attribution_window_days', self::ATTRIBUTION_DAYS );
        return max( 0, min( 365, $days ) );
    }

    /**
     * Whether the chat session had a chat within the $days days before $at
     * (default: now). Checks the conversation record (kept even when message
     * logging is off) and, for FAQ-only chats, the message log.
     *
     * @param string      $session_id Chat session ID.
     * @param int         $days       Window in days.
     * @param string|null $at         End of the window, site time 'Y-m-d H:i:s' (default now);
     *                                when given, the chat must also have started by then.
     */
    public static function session_had_chat( string $session_id, int $days, ?string $at = null ): bool {
        if ( $session_id === '' || $days < 1 ) return false;

        global $wpdb;
        $end   = strtotime( $at ?? current_time( 'mysql' ) );
        $since = gmdate( 'Y-m-d H:i:s', $end - $days * DAY_IN_SECONDS );
        $until = gmdate( 'Y-m-d H:i:s', $end );

        $c = $wpdb->prefix . 'sellai_conversations';
        $q = $at === null
            ? $wpdb->prepare( "SELECT COUNT(*) FROM {$c} WHERE session_id = %s AND last_message_at >= %s", $session_id, $since )
            : $wpdb->prepare( "SELECT COUNT(*) FROM {$c} WHERE session_id = %s AND last_message_at >= %s AND created_at <= %s", $session_id, $since, $until );
        if ( (int) $wpdb->get_var( $q ) ) {
            return true;
        }

        $l = $wpdb->prefix . 'sellai_chat_logs';
        $q = $at === null
            ? $wpdb->prepare( "SELECT COUNT(*) FROM {$l} WHERE session_id = %s AND created_at >= %s", $session_id, $since )
            : $wpdb->prepare( "SELECT COUNT(*) FROM {$l} WHERE session_id = %s AND created_at >= %s AND created_at <= %s", $session_id, $since, $until );
        return (bool) $wpdb->get_var( $q );
    }

    /**
     * Whether an order was created within the attribution window of the
     * session's chat (the chat started before the order and its last message
     * was at most the window before it). Orders without a creation date pass.
     *
     * @param WC_Order $order      Order.
     * @param string   $session_id Chat session ID stored on the order.
     */
    public static function order_in_window( $order, string $session_id ): bool {
        $created = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
        if ( ! is_object( $created ) || ! method_exists( $created, 'date' ) ) {
            return true;
        }
        // WC_DateTime::date() formats in the site timezone, like current_time( 'mysql' ).
        return self::session_had_chat( $session_id, self::attribution_window_days(), (string) $created->date( 'Y-m-d H:i:s' ) );
    }

    /**
     * Whether an order is a WooCommerce Subscriptions renewal, resubscribe
     * or switch order: created for an existing subscription, never by the chat.
     *
     * @param WC_Order|mixed $order Order.
     */
    public static function is_subscription_follow_up( $order ): bool {
        foreach ( [ 'wcs_order_contains_renewal', 'wcs_order_contains_resubscribe', 'wcs_order_contains_switch' ] as $fn ) {
            if ( function_exists( $fn ) && $fn( $order ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * WooCommerce Subscriptions copies order meta to the subscription and
     * from there to every renewal / resubscribe order: exclude the chat
     * session and the tracked flag (only when Subscriptions is active; the
     * data filters of current versions, the meta filters of older ones).
     */
    public static function register_subscription_filters(): void {
        if ( ! function_exists( 'wcs_order_contains_renewal' ) ) {
            return;
        }
        $types = [ 'subscription', 'renewal_order', 'resubscribe_order' ];
        if ( class_exists( 'WC_Subscriptions_Data_Copier' ) ) {
            foreach ( $types as $type ) {
                add_filter( "wc_subscriptions_{$type}_data", [ __CLASS__, 'exclude_copied_data' ] );
            }
        } else {
            foreach ( $types as $type ) {
                add_filter( "wcs_{$type}_meta", [ __CLASS__, 'exclude_copied_meta' ] );
            }
        }
    }

    /**
     * wc_subscriptions_{type}_data: meta key => value.
     *
     * @param mixed $data Data copied to the new object.
     * @return mixed
     */
    public static function exclude_copied_data( $data ) {
        if ( is_array( $data ) ) {
            unset( $data[ self::SESSION_META ], $data[ self::TRACKED_META ] );
        }
        return $data;
    }

    /**
     * wcs_{type}_meta (older Subscriptions): rows with 'meta_key'.
     *
     * @param mixed $meta Meta rows copied to the new object.
     * @return mixed
     */
    public static function exclude_copied_meta( $meta ) {
        if ( ! is_array( $meta ) ) {
            return $meta;
        }
        return array_values( array_filter( $meta, static function ( $row ) {
            $key = is_array( $row ) ? ( $row['meta_key'] ?? '' ) : ( is_object( $row ) ? ( $row->meta_key ?? '' ) : '' );
            return ! in_array( $key, [ self::SESSION_META, self::TRACKED_META ], true );
        } ) );
    }

    /**
     * Store the visitor's chat session ID on a new checkout order when the
     * visitor chatted within the attribution window.
     *
     * @param WC_Order|mixed $order Order created at checkout.
     */
    public static function attribute_order( $order ): void {
        if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) ) return;
        if ( (string) $order->get_meta( self::SESSION_META ) !== '' ) return;
        if ( self::is_subscription_follow_up( $order ) ) return;

        $session_id = SellAI_Session::get_cookie_session_id();
        if ( ! self::session_had_chat( $session_id, self::attribution_window_days() ) ) return;

        $order->update_meta_data( self::SESSION_META, $session_id );
        $order->save();
    }

    // ---- Track order ----------------------------------------------------------

    public static function track_order( int $order_id ) {
        if ( ! $order_id ) return;
        $order      = wc_get_order( $order_id );
        if ( ! $order ) return;

        // Avoid double-tracking (order meta API — HPOS compatible)
        if ( $order->get_meta( self::TRACKED_META ) ) return;
        if ( self::is_subscription_follow_up( $order ) ) return;

        // Session stored at checkout; orders created before 1.5.0 (or by a
        // checkout that bypassed the hooks) fall back to the visitor's cookie.
        $session_id = (string) $order->get_meta( self::SESSION_META );
        if ( $session_id === '' ) {
            $session_id = SellAI_Session::get_cookie_session_id();
            if ( ! self::session_had_chat( $session_id, self::attribution_window_days() ) ) return;
            $order->update_meta_data( self::SESSION_META, $session_id );
        } elseif ( ! self::order_in_window( $order, $session_id ) ) {
            return;
        }

        self::record_order( $order, $order_id, $session_id );
    }

    /**
     * Record an attributed order once as 'order_placed' with its current
     * status, currency and refunds.
     *
     * @param WC_Order $order      Order.
     * @param int      $order_id   Order ID.
     * @param string   $session_id Chat session ID.
     */
    private static function record_order( $order, int $order_id, string $session_id ): void {
        $inserted = self::insert_order_row( $order, $order_id, $session_id );
        if ( $inserted === null ) {
            return; // Query failed: not marked, so a later hook retries.
        }

        $order->update_meta_data( self::TRACKED_META, 1 );
        $order->save();

        // Another request (thank-you page, payment callback, status change)
        // recorded the order at the same time: nothing more to do.
        if ( ! $inserted ) {
            return;
        }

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

    /**
     * Insert the 'order_placed' row of an order unless it exists, in one
     * statement (INSERT … SELECT … WHERE NOT EXISTS), so the three entry
     * points racing each other store it once.
     *
     * @return bool|null True = inserted, false = already recorded, null = query failed.
     */
    private static function insert_order_row( $order, int $order_id, string $session_id ): ?bool {
        global $wpdb;
        $t   = $wpdb->prefix . 'sellai_conversions';
        $row = [
            'session_id'  => [ '%s', $session_id ],
            'event_type'  => [ '%s', 'order_placed' ],
            'order_id'    => [ '%d', $order_id ],
            'order_value' => [ '%f', (float) $order->get_total() ],
            'created_at'  => [ '%s', current_time( 'mysql' ) ],
        ];
        if ( self::has_order_columns() ) {
            $cols = self::order_columns( $order );
            $row += [
                'order_status'   => [ '%s', $cols['order_status'] ],
                'order_currency' => [ '%s', $cols['order_currency'] ],
                'refunded_value' => [ '%f', $cols['refunded_value'] ],
            ];
        }
        $select = [];
        $args   = [];
        foreach ( $row as $column => [ $format, $value ] ) {
            $select[] = "{$format} AS {$column}";
            $args[]   = $value;
        }
        $args[]  = $order_id;
        $columns = implode( ', ', array_keys( $row ) );
        $result  = $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$t} ({$columns})
             SELECT * FROM ( SELECT " . implode( ', ', $select ) . " ) AS sellai_new
             WHERE NOT EXISTS ( SELECT 1 FROM {$t} WHERE event_type = 'order_placed' AND order_id = %d )",
            $args
        ) );
        if ( $result === false ) {
            return null;
        }
        return (int) $result > 0;
    }

    /**
     * Status, currency and refunded amount of an order, for its row.
     *
     * @param WC_Order $order Order.
     * @return array{order_status: string, order_currency: string, refunded_value: float}
     */
    private static function order_columns( $order ): array {
        return [
            'order_status'   => sanitize_key( (string) $order->get_status() ),
            'order_currency' => strtoupper( substr( (string) $order->get_currency(), 0, 3 ) ),
            'refunded_value' => round( (float) $order->get_total_refunded(), 2 ),
        ];
    }

    /**
     * Status change, refund or restore of an order: record an attributed order
     * that has not been recorded yet (only from the stored session — never
     * from the cookie of whoever changes the order), otherwise update its row.
     *
     * @param int|WC_Order $order_id Order ID (or order).
     */
    public static function on_order_changed( $order_id ): void {
        $order = is_object( $order_id ) ? $order_id : wc_get_order( (int) $order_id );
        if ( ! $order || ! method_exists( $order, 'get_meta' ) ) return;
        $order_id = is_object( $order_id ) ? (int) $order->get_id() : (int) $order_id;

        if ( $order->get_meta( self::TRACKED_META ) ) {
            self::sync_order( $order, $order_id );
            return;
        }
        $session_id = (string) $order->get_meta( self::SESSION_META );
        if ( $session_id === '' || self::is_subscription_follow_up( $order ) || ! self::order_in_window( $order, $session_id ) ) {
            return;
        }
        self::record_order( $order, $order_id, $session_id );
    }

    /**
     * A refund was deleted: recompute the order's refunded amount.
     *
     * @param int $refund_id Refund ID.
     * @param int $order_id  Parent order ID.
     */
    public static function on_refund_deleted( $refund_id, $order_id = 0 ): void {
        if ( $order_id ) self::on_order_changed( (int) $order_id );
    }

    /**
     * Order moved to the trash: no longer counted.
     *
     * @param int $order_id Order ID.
     */
    public static function on_order_trashed( $order_id ): void {
        self::set_order_status( (int) $order_id, 'trash' );
    }

    /**
     * Order deleted permanently: no longer counted.
     *
     * @param int $order_id Order ID.
     */
    public static function on_order_deleted( $order_id ): void {
        self::set_order_status( (int) $order_id, 'deleted' );
    }

    /**
     * Update the 'order_placed' row of an order from the order.
     *
     * @param WC_Order $order    Order.
     * @param int      $order_id Order ID (default: $order->get_id()).
     */
    public static function sync_order( $order, int $order_id = 0 ): void {
        if ( ! self::has_order_columns() ) return;
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'sellai_conversions',
            self::order_columns( $order ),
            [ 'order_id' => $order_id ?: (int) $order->get_id(), 'event_type' => 'order_placed' ],
            [ '%s', '%s', '%f' ],
            [ '%d', '%s' ]
        );
    }

    /**
     * Set the stored status of an order's row (trash / deleted).
     */
    private static function set_order_status( int $order_id, string $status ): void {
        if ( $order_id < 1 || ! self::has_order_columns() ) return;
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'sellai_conversions',
            [ 'order_status' => $status ],
            [ 'order_id' => $order_id, 'event_type' => 'order_placed' ],
            [ '%s' ],
            [ '%d', '%s' ]
        );
    }

    // ---- AJAX tracking (chat_started, product_viewed, product_click, add_to_cart)

    public static function handle_track() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );

        $event      = sanitize_text_field( wp_unslash( $_POST['event'] ?? '' ) );
        $product_id = absint( wp_unslash( $_POST['product_id'] ?? 0 ) );

        // A/B test impression (Sell.AI Pro): the widget was shown with a test
        // variant. Counted by the add-on in a daily aggregate — no session
        // cookie, no row in sellai_conversions.
        if ( $event === self::AB_IMPRESSION ) {
            /**
             * Count an A/B test impression reported by the widget.
             *
             * The add-on validates the variant against its running experiment,
             * rate-limits and stores it. Without an add-on nothing is counted.
             *
             * @since 1.5.0
             *
             * @param bool $counted Whether the impression was counted (default false).
             */
            $counted = (bool) apply_filters( 'sellai_track_ab_impression', false );
            if ( $counted ) {
                wp_send_json_success();
            }
            wp_send_json_error();
        }

        if ( ! in_array( $event, self::TRACK_EVENTS, true ) ) {
            wp_send_json_error();
        }

        // Only products visitors can see; product events need one.
        if ( $product_id && ! self::is_trackable_product( $product_id ) ) {
            $product_id = 0;
        }
        if ( ! $product_id && in_array( $event, self::PRODUCT_EVENTS, true ) ) {
            wp_send_json_error();
        }

        // Product cards exist only inside a chat, which has set the session
        // cookie: clicks / add-to-cart without it are not real chat events.
        if ( in_array( $event, self::CHAT_EVENTS, true ) ) {
            $session_id = SellAI_Session::get_cookie_session_id();
            if ( $session_id === '' ) {
                wp_send_json_error();
            }
        } else {
            $session_id = SellAI_Session::get_session_id();
        }

        // At most once per session + event + product + day. Checked first,
        // so a repeated event costs no write at all.
        if ( self::tracked_today( $session_id, $event, $product_id ) ) {
            wp_send_json_success( [ 'duplicate' => true ] );
        }

        if ( self::track_throttled( $session_id, $event ) ) {
            wp_send_json_error( [ 'rate_limited' => true ] );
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

    /**
     * Whether a product exists and is visible to visitors.
     */
    private static function is_trackable_product( int $product_id ): bool {
        return class_exists( 'SellAI_Product_Context' )
            && SellAI_Product_Context::is_public_product( wc_get_product( $product_id ) );
    }

    /** Object cache group of the widget event counters. */
    const TRACK_CACHE_GROUP = 'sellai_track';

    /**
     * Count a widget event against the per-session and per-IP hourly limits;
     * true when over a limit. The IP comes from SellAI_Ajax::get_client_ip()
     * (filter 'sellai_client_ip'). Counters live in the persistent object
     * cache when there is one, else in transients (like the chat rate
     * limits). Product views are deduplicated per session + product + day
     * and are not counted in transients (no option write per page view):
     * they are throttled only with a persistent object cache.
     */
    private static function track_throttled( string $session_id, string $event = '' ): bool {
        $cache = self::ext_object_cache();
        if ( $event === 'product_viewed' && ! $cache ) {
            return false;
        }
        /**
         * Filter the widget event limits per hour.
         *
         * @param array{session: int, ip: int} $limits 0 disables a limit.
         */
        $limits = (array) apply_filters( 'sellai_track_rate_limits', self::TRACK_LIMITS );
        $keys   = [];
        if ( (int) ( $limits['session'] ?? 0 ) > 0 ) {
            $keys[ 'sellai_trk_s_' . md5( $session_id ) ] = (int) $limits['session'];
        }
        if ( (int) ( $limits['ip'] ?? 0 ) > 0 ) {
            $keys[ 'sellai_trk_ip_' . md5( SellAI_Ajax::get_client_ip() ) ] = (int) $limits['ip'];
        }
        foreach ( $keys as $key => $max ) {
            $count = $cache ? (int) wp_cache_get( $key, self::TRACK_CACHE_GROUP ) : (int) get_transient( $key );
            if ( $count >= $max ) {
                return true;
            }
        }
        foreach ( $keys as $key => $max ) {
            if ( $cache ) {
                // incr keeps the expiry of the first add: a fixed one-hour window.
                if ( false === wp_cache_incr( $key, 1, self::TRACK_CACHE_GROUP ) && ! wp_cache_add( $key, 1, self::TRACK_CACHE_GROUP, HOUR_IN_SECONDS ) ) {
                    wp_cache_incr( $key, 1, self::TRACK_CACHE_GROUP );
                }
            } else {
                set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
            }
        }
        return false;
    }

    /**
     * Whether a persistent object cache (Redis, Memcached, …) is in use.
     */
    private static function ext_object_cache(): bool {
        return function_exists( 'wp_using_ext_object_cache' ) && (bool) wp_using_ext_object_cache();
    }

    /**
     * Whether the same event was already stored today for this session and product.
     */
    private static function tracked_today( string $session_id, string $event, int $product_id ): bool {
        global $wpdb;
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sellai_conversions
             WHERE session_id = %s AND event_type = %s AND product_id = %d AND created_at >= %s LIMIT 1",
            $session_id, $event, $product_id, substr( current_time( 'mysql' ), 0, 10 ) . ' 00:00:00'
        ) );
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
        fputcsv( $out, [ 'ID', 'Session ID', 'Event', 'Product ID', 'Order ID', 'Order Value', 'Date' ], ',', '"', '\\' );
        foreach ( $rows as $row ) {
            fputcsv( $out, array_map( 'sellai_csv_cell', [
                $row['id'], $row['session_id'], $row['event_type'],
                $row['product_id'], $row['order_id'], $row['order_value'], $row['created_at'],
            ] ), ',', '"', '\\' );
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }
}
