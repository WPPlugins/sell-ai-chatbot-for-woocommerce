<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
/**
 * Privacy (GDPR) integration
 * – Personal data exporters and erasers (Tools → Export / Erase Personal Data)
 * – Suggested privacy policy text (Settings → Privacy)
 *
 * Leads are matched by email address. Everything else is matched through the
 * data subject's chat sessions: the sessions of their leads (leads store the
 * email address and the session ID), the chat sessions stored on their
 * WooCommerce orders (order meta '_sellai_session'; orders found by billing
 * email and by customer user ID) and, when a WordPress user has that email,
 * the sessions of that user's conversations plus rows stored with the user ID.
 * This covers chat logs, conversation summaries, product interest, search log
 * entries and conversion events (clicks, add-to-cart, chat-assisted orders).
 *
 * The order meta itself is exported, and erased last (the other erasers need
 * it to find the sessions). WooCommerce's own order eraser / anonymiser also
 * removes it (woocommerce_privacy_remove_order_personal_data_meta). The
 * erasers are registered before WooCommerce's, which anonymises the billing
 * email the orders are found by.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Privacy {

    const PER_PAGE = 100;

    /** Order meta holding the chat session of a chat-assisted order (SellAI_Conversion::SESSION_META). */
    const ORDER_SESSION_META = '_sellai_session';

    /** Orders read per wc_get_orders() call, and at most this many calls per lookup. */
    const ORDER_PAGE      = 100;
    const ORDER_MAX_PAGES = 20;

    /** @var array<string, array<int, string>> Subject's orders with a chat session, per email (this request). */
    private static $orders = [];

    public static function init() {
        add_filter( 'wp_privacy_personal_data_exporters', [ __CLASS__, 'register_exporters' ] );
        // Before WooCommerce's erasers (priority 10), which anonymise the billing email.
        add_filter( 'wp_privacy_personal_data_erasers',   [ __CLASS__, 'register_erasers' ], 5 );
        add_action( 'admin_init',                         [ __CLASS__, 'add_privacy_policy_content' ] );
        // WooCommerce's order eraser / anonymiser removes the chat session too.
        add_filter( 'woocommerce_privacy_remove_order_personal_data_meta',       [ __CLASS__, 'wc_order_meta_to_remove' ] );
        add_filter( 'woocommerce_privacy_remove_order_personal_data_meta_value', [ __CLASS__, 'wc_order_meta_value' ], 10, 2 );
    }

    /* ── Registration ─────────────────────────────────────────────────── */

    public static function register_exporters( array $exporters ): array {
        $exporters['sellai-leads'] = [
            'exporter_friendly_name' => __( 'Sell.AI chatbot leads', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'               => [ __CLASS__, 'export_leads' ],
        ];
        $exporters['sellai-chat-logs'] = [
            'exporter_friendly_name' => __( 'Sell.AI chat messages', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'               => [ __CLASS__, 'export_chat_logs' ],
        ];
        $exporters['sellai-feedback'] = [
            'exporter_friendly_name' => __( 'Sell.AI chatbot answer ratings', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'               => [ __CLASS__, 'export_feedback' ],
        ];
        $exporters['sellai-conversations'] = [
            'exporter_friendly_name' => __( 'Sell.AI conversation summaries', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'               => [ __CLASS__, 'export_conversations' ],
        ];
        $exporters['sellai-product-interest'] = [
            'exporter_friendly_name' => __( 'Sell.AI viewed products', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'               => [ __CLASS__, 'export_product_interest' ],
        ];
        $exporters['sellai-search-log'] = [
            'exporter_friendly_name' => __( 'Sell.AI chatbot searches', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'               => [ __CLASS__, 'export_search_log' ],
        ];
        $exporters['sellai-conversions'] = [
            'exporter_friendly_name' => __( 'Sell.AI chatbot product clicks and orders', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'               => [ __CLASS__, 'export_conversions' ],
        ];
        $exporters['sellai-order-sessions'] = [
            'exporter_friendly_name' => __( 'Sell.AI chat sessions of orders', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'               => [ __CLASS__, 'export_order_sessions' ],
        ];
        return $exporters;
    }

    /**
     * Erasers run in registration order. The other rows are found through
     * the sessions of the subject's leads, conversations and orders, so
     * conversations, leads and finally the order sessions are erased last.
     */
    public static function register_erasers( array $erasers ): array {
        $erasers['sellai-chat-logs'] = [
            'eraser_friendly_name' => __( 'Sell.AI chat messages', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_chat_logs' ],
        ];
        $erasers['sellai-feedback'] = [
            'eraser_friendly_name' => __( 'Sell.AI chatbot answer ratings', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_feedback' ],
        ];
        $erasers['sellai-product-interest'] = [
            'eraser_friendly_name' => __( 'Sell.AI viewed products', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_product_interest' ],
        ];
        $erasers['sellai-search-log'] = [
            'eraser_friendly_name' => __( 'Sell.AI chatbot searches', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_search_log' ],
        ];
        $erasers['sellai-conversions'] = [
            'eraser_friendly_name' => __( 'Sell.AI chatbot product clicks and orders', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_conversions' ],
        ];
        $erasers['sellai-conversations'] = [
            'eraser_friendly_name' => __( 'Sell.AI conversation summaries', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_conversations' ],
        ];
        $erasers['sellai-leads'] = [
            'eraser_friendly_name' => __( 'Sell.AI chatbot leads', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_leads' ],
        ];
        $erasers['sellai-order-sessions'] = [
            'eraser_friendly_name' => __( 'Sell.AI chat sessions of orders', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_order_sessions' ],
        ];
        return $erasers;
    }

    /* ── Exporters ────────────────────────────────────────────────────── */

    public static function export_leads( string $email, int $page = 1 ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sellai_leads WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d",
            $email, self::PER_PAGE, self::offset( $page )
        ), ARRAY_A );

        $items = [];
        foreach ( $rows as $row ) {
            $fields = [
                __( 'Email', 'sell-ai-chatbot-for-woocommerce' )   => $row['email'],
                __( 'Name', 'sell-ai-chatbot-for-woocommerce' )    => $row['name'],
                __( 'Context', 'sell-ai-chatbot-for-woocommerce' ) => $row['context'],
                __( 'Status', 'sell-ai-chatbot-for-woocommerce' )  => $row['status'],
                __( 'Consent', 'sell-ai-chatbot-for-woocommerce' ) => $row['consent_at'] ?? '',
                __( 'Date', 'sell-ai-chatbot-for-woocommerce' )    => $row['created_at'],
            ];
            // 2.0 enquiry fields (internal notes stay with the shop).
            foreach ( [
                'phone'   => __( 'Phone', 'sell-ai-chatbot-for-woocommerce' ),
                'subject' => __( 'About', 'sell-ai-chatbot-for-woocommerce' ),
                'details' => __( 'Details', 'sell-ai-chatbot-for-woocommerce' ),
                'summary' => __( 'Conversation summary (AI)', 'sell-ai-chatbot-for-woocommerce' ),
            ] as $col => $label ) {
                if ( isset( $row[ $col ] ) && (string) $row[ $col ] !== '' ) {
                    $fields[ $label ] = $row[ $col ];
                }
            }
            $items[] = self::item( 'sellai-leads', __( 'Chatbot leads', 'sell-ai-chatbot-for-woocommerce' ), 'sellai-lead-' . $row['id'], $fields );
        }
        return [ 'data' => $items, 'done' => count( $rows ) < self::PER_PAGE ];
    }

    public static function export_chat_logs( string $email, int $page = 1 ): array {
        global $wpdb;
        [ $where, $args ] = self::subject_where( $email, true );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, session_id, role, message, created_at FROM {$wpdb->prefix}sellai_chat_logs
             WHERE {$where}
             ORDER BY id ASC LIMIT %d OFFSET %d",
            array_merge( $args, [ self::PER_PAGE, self::offset( $page ) ] )
        ), ARRAY_A );

        $items = [];
        foreach ( $rows as $row ) {
            $items[] = self::item( 'sellai-chat-logs', __( 'Chatbot messages', 'sell-ai-chatbot-for-woocommerce' ), 'sellai-log-' . $row['id'], [
                __( 'Session', 'sell-ai-chatbot-for-woocommerce' ) => $row['session_id'],
                __( 'Role', 'sell-ai-chatbot-for-woocommerce' )    => $row['role'],
                __( 'Message', 'sell-ai-chatbot-for-woocommerce' ) => $row['message'],
                __( 'Date', 'sell-ai-chatbot-for-woocommerce' )    => $row['created_at'],
            ] );
        }
        return [ 'data' => $items, 'done' => count( $rows ) < self::PER_PAGE ];
    }

    public static function export_conversations( string $email, int $page = 1 ): array {
        global $wpdb;
        [ $where, $args ] = self::subject_where( $email, true, false );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, session_id, summary, intent, product_ids, message_count, last_message_at
             FROM {$wpdb->prefix}sellai_conversations
             WHERE {$where} ORDER BY id ASC LIMIT %d OFFSET %d",
            array_merge( $args, [ self::PER_PAGE, self::offset( $page ) ] )
        ), ARRAY_A );

        $items = [];
        foreach ( $rows as $row ) {
            $items[] = self::item( 'sellai-conversations', __( 'Chatbot conversation summaries', 'sell-ai-chatbot-for-woocommerce' ), 'sellai-conversation-' . $row['id'], [
                __( 'Session', 'sell-ai-chatbot-for-woocommerce' )       => $row['session_id'],
                __( 'Summary', 'sell-ai-chatbot-for-woocommerce' )       => (string) $row['summary'],
                __( 'Intent', 'sell-ai-chatbot-for-woocommerce' )        => $row['intent'],
                __( 'Products shown', 'sell-ai-chatbot-for-woocommerce' ) => $row['product_ids'],
                __( 'Messages', 'sell-ai-chatbot-for-woocommerce' )      => $row['message_count'],
                __( 'Last message', 'sell-ai-chatbot-for-woocommerce' )  => $row['last_message_at'],
            ] );
        }
        return [ 'data' => $items, 'done' => count( $rows ) < self::PER_PAGE ];
    }

    public static function export_product_interest( string $email, int $page = 1 ): array {
        global $wpdb;
        [ $where, $args ] = self::subject_where( $email, true );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, session_id, product_id, interaction, created_at FROM {$wpdb->prefix}sellai_product_interest
             WHERE {$where}
             ORDER BY id ASC LIMIT %d OFFSET %d",
            array_merge( $args, [ self::PER_PAGE, self::offset( $page ) ] )
        ), ARRAY_A );

        $items = [];
        foreach ( $rows as $row ) {
            $items[] = self::item( 'sellai-product-interest', __( 'Chatbot viewed products', 'sell-ai-chatbot-for-woocommerce' ), 'sellai-interest-' . $row['id'], [
                __( 'Session', 'sell-ai-chatbot-for-woocommerce' )     => $row['session_id'],
                __( 'Product ID', 'sell-ai-chatbot-for-woocommerce' )  => $row['product_id'],
                __( 'Interaction', 'sell-ai-chatbot-for-woocommerce' ) => $row['interaction'],
                __( 'Date', 'sell-ai-chatbot-for-woocommerce' )        => $row['created_at'],
            ] );
        }
        return [ 'data' => $items, 'done' => count( $rows ) < self::PER_PAGE ];
    }

    public static function export_search_log( string $email, int $page = 1 ): array {
        global $wpdb;
        [ $where, $args ] = self::subject_where( $email, false );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, session_id, query, product_id, action, created_at FROM {$wpdb->prefix}sellai_search_log
             WHERE {$where}
             ORDER BY id ASC LIMIT %d OFFSET %d",
            array_merge( $args, [ self::PER_PAGE, self::offset( $page ) ] )
        ), ARRAY_A );

        $items = [];
        foreach ( (array) $rows as $row ) {
            $items[] = self::item( 'sellai-search-log', __( 'Chatbot searches', 'sell-ai-chatbot-for-woocommerce' ), 'sellai-search-' . $row['id'], [
                __( 'Session', 'sell-ai-chatbot-for-woocommerce' )    => $row['session_id'],
                __( 'Search', 'sell-ai-chatbot-for-woocommerce' )     => $row['query'],
                __( 'Product ID', 'sell-ai-chatbot-for-woocommerce' ) => $row['product_id'],
                __( 'Action', 'sell-ai-chatbot-for-woocommerce' )     => $row['action'],
                __( 'Date', 'sell-ai-chatbot-for-woocommerce' )       => $row['created_at'],
            ] );
        }
        return [ 'data' => $items, 'done' => count( (array) $rows ) < self::PER_PAGE ];
    }

    public static function export_conversions( string $email, int $page = 1 ): array {
        global $wpdb;
        [ $where, $args ] = self::subject_where( $email, false );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, session_id, event_type, product_id, order_id, order_value, created_at FROM {$wpdb->prefix}sellai_conversions
             WHERE {$where}
             ORDER BY id ASC LIMIT %d OFFSET %d",
            array_merge( $args, [ self::PER_PAGE, self::offset( $page ) ] )
        ), ARRAY_A );

        $items = [];
        foreach ( (array) $rows as $row ) {
            $items[] = self::item( 'sellai-conversions', __( 'Chatbot product clicks and orders', 'sell-ai-chatbot-for-woocommerce' ), 'sellai-conversion-' . $row['id'], [
                __( 'Session', 'sell-ai-chatbot-for-woocommerce' )     => $row['session_id'],
                __( 'Event', 'sell-ai-chatbot-for-woocommerce' )       => $row['event_type'],
                __( 'Product ID', 'sell-ai-chatbot-for-woocommerce' )  => $row['product_id'],
                __( 'Order ID', 'sell-ai-chatbot-for-woocommerce' )    => $row['order_id'],
                __( 'Order value', 'sell-ai-chatbot-for-woocommerce' ) => $row['order_value'],
                __( 'Date', 'sell-ai-chatbot-for-woocommerce' )        => $row['created_at'],
            ] );
        }
        return [ 'data' => $items, 'done' => count( (array) $rows ) < self::PER_PAGE ];
    }

    /**
     * Chat session stored on each of the subject's orders.
     */
    public static function export_order_sessions( string $email, int $page = 1 ): array {
        $orders = self::subject_orders( $email );
        $items  = [];
        foreach ( array_slice( $orders, self::offset( $page ), self::PER_PAGE, true ) as $order_id => $session_id ) {
            $items[] = self::item( 'sellai-order-sessions', __( 'Chatbot sessions of orders', 'sell-ai-chatbot-for-woocommerce' ), 'sellai-order-' . $order_id, [
                __( 'Order ID', 'sell-ai-chatbot-for-woocommerce' ) => $order_id,
                __( 'Session', 'sell-ai-chatbot-for-woocommerce' )  => $session_id,
            ] );
        }
        return [ 'data' => $items, 'done' => self::offset( $page ) + self::PER_PAGE >= count( $orders ) ];
    }

    /* ── Erasers (delete in batches; WordPress calls again until done) ─ */

    public static function erase_leads( string $email, int $page = 1 ): array {
        global $wpdb;
        $removed = (int) $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}sellai_leads WHERE email = %s LIMIT %d",
            $email, self::PER_PAGE
        ) );
        return self::erase_result( $removed );
    }

    public static function erase_chat_logs( string $email, int $page = 1 ): array {
        return self::erase_rows( 'sellai_chat_logs', $email, true );
    }

    /** Answer ratings and their comments (2.1). */
    public static function erase_feedback( string $email, int $page = 1 ): array {
        if ( ! class_exists( 'SellAI_Feedback' ) || ! SellAI_Feedback::ready() ) return self::erase_result( 0 );
        return self::erase_rows( SellAI_Feedback::TABLE, $email, false );
    }

    public static function export_feedback( string $email, int $page = 1 ): array {
        if ( ! class_exists( 'SellAI_Feedback' ) || ! SellAI_Feedback::ready() ) return [ 'data' => [], 'done' => true ];
        global $wpdb;
        [ $where, $args ] = self::subject_where( $email, false );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, session_id, rating, comment, created_at FROM {$wpdb->prefix}" . SellAI_Feedback::TABLE . "
             WHERE {$where} ORDER BY id ASC LIMIT %d OFFSET %d",
            array_merge( $args, [ self::PER_PAGE, self::offset( $page ) ] )
        ), ARRAY_A );
        $items = [];
        foreach ( (array) $rows as $row ) {
            $items[] = self::item( 'sellai-feedback', __( 'Chatbot answer ratings', 'sell-ai-chatbot-for-woocommerce' ), 'sellai-feedback-' . $row['id'], [
                __( 'Session', 'sell-ai-chatbot-for-woocommerce' ) => $row['session_id'],
                __( 'Rating', 'sell-ai-chatbot-for-woocommerce' )  => (int) $row['rating'] > 0 ? __( 'Helpful', 'sell-ai-chatbot-for-woocommerce' ) : __( 'Not helpful', 'sell-ai-chatbot-for-woocommerce' ),
                __( 'Comment', 'sell-ai-chatbot-for-woocommerce' ) => $row['comment'],
                __( 'Date', 'sell-ai-chatbot-for-woocommerce' )    => $row['created_at'],
            ] );
        }
        return [ 'data' => $items, 'done' => count( (array) $rows ) < self::PER_PAGE ];
    }

    public static function erase_product_interest( string $email, int $page = 1 ): array {
        return self::erase_rows( 'sellai_product_interest', $email, true );
    }

    public static function erase_search_log( string $email, int $page = 1 ): array {
        return self::erase_rows( 'sellai_search_log', $email, false );
    }

    public static function erase_conversions( string $email, int $page = 1 ): array {
        return self::erase_rows( 'sellai_conversions', $email, false );
    }

    /**
     * Conversations go after every table matched through their sessions
     * (MySQL cannot delete from a table it selects the sessions from).
     */
    public static function erase_conversations( string $email, int $page = 1 ): array {
        return self::erase_rows( 'sellai_conversations', $email, true, false );
    }

    /**
     * Remove the chat session from the subject's orders (registered last:
     * the other erasers find rows through these sessions).
     */
    public static function erase_order_sessions( string $email, int $page = 1 ): array {
        $orders  = self::subject_orders( $email ); // Only orders that still have the meta.
        $removed = 0;
        foreach ( array_slice( array_keys( $orders ), 0, self::PER_PAGE ) as $order_id ) {
            $order = wc_get_order( $order_id );
            if ( ! $order ) {
                continue;
            }
            $order->delete_meta_data( self::ORDER_SESSION_META );
            $order->save();
            $removed++;
        }
        unset( self::$orders[ $email ] );
        return [
            'items_removed'  => $removed > 0,
            'items_retained' => false,
            'messages'       => [],
            // Nothing removable left (or nothing could be removed: stop instead of looping).
            'done'           => count( $orders ) <= self::PER_PAGE || $removed === 0,
        ];
    }

    /**
     * woocommerce_privacy_remove_order_personal_data_meta: WooCommerce's
     * order eraser also handles the chat session.
     *
     * @param mixed $meta Meta key => data type.
     * @return mixed
     */
    public static function wc_order_meta_to_remove( $meta ) {
        if ( is_array( $meta ) ) {
            $meta[ self::ORDER_SESSION_META ] = 'text';
        }
        return $meta;
    }

    /**
     * woocommerce_privacy_remove_order_personal_data_meta_value: an empty
     * value makes WooCommerce delete the meta instead of storing "[deleted]".
     *
     * @param mixed  $anon_value Anonymised value.
     * @param string $meta_key   Meta key.
     * @return mixed
     */
    public static function wc_order_meta_value( $anon_value, $meta_key = '' ) {
        return $meta_key === self::ORDER_SESSION_META ? '' : $anon_value;
    }

    /**
     * Delete a batch of the subject's rows from a plugin table.
     */
    private static function erase_rows( string $table, string $email, bool $has_user_id, bool $via_conversations = true ): array {
        global $wpdb;
        [ $where, $args ] = self::subject_where( $email, $has_user_id, $via_conversations );
        $removed = (int) $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}{$table} WHERE {$where} LIMIT %d",
            array_merge( $args, [ self::PER_PAGE ] )
        ) );
        return self::erase_result( $removed );
    }

    /* ── Privacy policy text ──────────────────────────────────────────── */

    public static function add_privacy_policy_content() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) return;

        $content  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for stores that use the Sell.AI chatbot. Adjust it to your configuration (logging, lead capture, retention periods).', 'sell-ai-chatbot-for-woocommerce' ) . '</p>';
        $content .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'sell-ai-chatbot-for-woocommerce' ) . ' </strong>';
        $content .= esc_html__( 'Our store uses an AI shopping assistant (chatbot). When you use it, the messages you type are processed to answer your questions and to recommend products.', 'sell-ai-chatbot-for-woocommerce' ) . '</p>';
        $content .= '<p>' . esc_html__( 'To generate answers we send the following data to OpenAI (OpenAI, L.L.C., USA) acting as our processor: your chat messages, information about our products, the contents of your shopping cart and, if you are logged in, short summaries of your previous chat sessions. We do not send your name or email address to OpenAI.', 'sell-ai-chatbot-for-woocommerce' ) . '</p>';
        $content .= '<p>' . esc_html( sprintf(
            /* translators: %d: cookie lifetime in days */
            __( 'We store on our server: a random chat session identifier in a cookie (sellai_session, %d days), chat messages (if conversation logging is enabled), the products shown to you, and — for logged-in customers — conversation summaries linked to your account. If you leave your email address in the chat form (with your consent), we store it together with your name, the product context and the time of consent to contact you about your request.', 'sell-ai-chatbot-for-woocommerce' ),
            class_exists( 'SellAI_Session' ) ? SellAI_Session::cookie_lifetime_days() : 7
        ) ) . '</p>';
        $content .= '<p>' . esc_html( sprintf(
            /* translators: %d: number of days */
            __( 'To measure how the assistant helps, we record, together with the chat session identifier, the search terms you type in the chat (as normalised text) and which products you view, click or add to your cart. These records are kept for %d days for statistics, also when conversation logging is turned off.', 'sell-ai-chatbot-for-woocommerce' ),
            class_exists( 'SellAI_Conversion' ) ? SellAI_Conversion::ANALYTICS_RETENTION_DAYS : 365
        ) ) . ' '
            . esc_html( sprintf(
                /* translators: %d: number of days */
                __( 'If you place an order within %d days after chatting, the chat session identifier is saved with your order (order attribution). It is a random identifier: no name, email address or message text is added to the order.', 'sell-ai-chatbot-for-woocommerce' ),
                class_exists( 'SellAI_Conversion' ) ? SellAI_Conversion::attribution_window_days() : 7
            ) ) . '</p>';
        $content .= '<p>' . esc_html__( 'If you rate an answer of the assistant (thumbs up or down) and optionally add a comment, we store the rating and the comment with the chat session identifier to improve the assistant.', 'sell-ai-chatbot-for-woocommerce' ) . '</p>';
        /**
         * Whether the store can run A/B tests of the assistant (Sell.AI Pro),
         * which adds the 'sellai_ab' cookie to the suggested text.
         *
         * @since 1.5.0
         *
         * @param bool $available Default false.
         */
        if ( apply_filters( 'sellai_ab_testing_available', false ) ) {
            $content .= '<p>' . esc_html( sprintf(
                /* translators: %d: cookie lifetime in days */
                __( 'When we test two or three versions of the assistant (A/B test), a cookie (sellai_ab, at most %d days, until the test ends) remembers which version your browser was shown. It holds only the test number and a letter (for example "3:B") and no personal data. Chats, add-to-cart clicks, leads and chat-assisted orders are counted per version through the chat session identifier, and how often each version was shown is counted per day without any identifier.', 'sell-ai-chatbot-for-woocommerce' ),
                30
            ) ) . '</p>';
        }
        $content .= '<p>' . esc_html( self::retention_text() ) . ' '
            . esc_html__( 'You can request an export or erasure of this data using the contact details in this policy.', 'sell-ai-chatbot-for-woocommerce' ) . '</p>';

        wp_add_privacy_policy_content( __( 'Sell.AI Chatbot for WooCommerce', 'sell-ai-chatbot-for-woocommerce' ), wp_kses_post( $content ) );
    }

    /**
     * Retention sentences of the suggested text, from the current settings:
     * chat messages (only when logging is on), email leads and conversation
     * history, where 0 days means kept until deleted.
     */
    public static function retention_text(): string {
        $lines = [];
        if ( SellAI_Options::get( 'enable_logging', 1 ) ) {
            $lines[] = sprintf(
                /* translators: %d: number of days */
                __( 'Chat messages are deleted automatically after %d days.', 'sell-ai-chatbot-for-woocommerce' ),
                max( 1, (int) SellAI_Options::get( 'log_retention_days', 30 ) )
            );
        }
        $lead_days = (int) SellAI_Options::get( 'lead_retention_days', 0 );
        if ( $lead_days > 0 ) {
            /* translators: %d: number of days */
            $lines[] = sprintf( __( 'Email addresses left in the chat form are deleted automatically after %d days.', 'sell-ai-chatbot-for-woocommerce' ), $lead_days );
        } else {
            $lines[] = __( 'Email addresses left in the chat form are kept until they are deleted.', 'sell-ai-chatbot-for-woocommerce' );
        }
        $history_days = (int) SellAI_Options::get( 'history_retention_days', 0 );
        if ( $history_days > 0 ) {
            /* translators: %d: number of days */
            $lines[] = sprintf( __( 'Conversation summaries and the products shown to you are deleted automatically after %d days.', 'sell-ai-chatbot-for-woocommerce' ), $history_days );
        } else {
            $lines[] = __( 'Conversation summaries and the products shown to you are kept until they are deleted.', 'sell-ai-chatbot-for-woocommerce' );
        }
        return implode( ' ', $lines );
    }

    /* ── Helpers ──────────────────────────────────────────────────────── */

    private static function user_id( string $email ): int {
        $user = get_user_by( 'email', $email );
        return $user ? (int) $user->ID : 0;
    }

    /**
     * Condition (and its prepare() arguments) matching the data subject's rows:
     * stored with their WordPress user ID, or belonging to one of their chat
     * sessions — sessions of their leads (by email) and of their conversations
     * (by user ID). Without a WordPress user only the lead sessions match.
     *
     * @param string $email             Email address of the request.
     * @param bool   $has_user_id       Table has a user_id column.
     * @param bool   $via_conversations Match the sessions of the user's conversations.
     * @return array{0: string, 1: array}
     */
    private static function subject_where( string $email, bool $has_user_id, bool $via_conversations = true ): array {
        global $wpdb;
        $user_id = self::user_id( $email );
        $parts   = [];
        $args    = [];
        if ( $user_id && $has_user_id ) {
            $parts[] = 'user_id = %d';
            $args[]  = $user_id;
        }
        if ( $user_id && $via_conversations ) {
            $parts[] = "session_id IN ( SELECT session_id FROM {$wpdb->prefix}sellai_conversations WHERE user_id = %d )";
            $args[]  = $user_id;
        }
        $parts[] = "session_id IN ( SELECT session_id FROM {$wpdb->prefix}sellai_leads WHERE email = %s AND session_id <> '' )";
        $args[]  = $email;
        $order_sessions = array_values( array_unique( self::subject_orders( $email ) ) );
        if ( $order_sessions ) {
            $parts[] = 'session_id IN ( ' . implode( ', ', array_fill( 0, count( $order_sessions ), '%s' ) ) . ' )';
            $args    = array_merge( $args, $order_sessions );
        }
        return [ '( ' . implode( ' OR ', $parts ) . ' )', $args ];
    }

    /**
     * The subject's WooCommerce orders that carry a chat session: found by
     * billing email and by customer user ID, read in pages of ORDER_PAGE
     * (at most ORDER_MAX_PAGES per lookup). Cached for the request.
     *
     * @return array<int, string> Order ID => chat session ID, by order ID.
     */
    public static function subject_orders( string $email ): array {
        if ( isset( self::$orders[ $email ] ) ) {
            return self::$orders[ $email ];
        }
        $found = [];
        if ( $email !== '' && function_exists( 'wc_get_orders' ) ) {
            $queries = [ [ 'billing_email' => $email ] ];
            $user_id = self::user_id( $email );
            if ( $user_id ) {
                $queries[] = [ 'customer_id' => $user_id ];
            }
            foreach ( $queries as $query ) {
                for ( $page = 1; $page <= self::ORDER_MAX_PAGES; $page++ ) {
                    $orders = (array) wc_get_orders( $query + [
                        'type'    => 'shop_order',
                        'limit'   => self::ORDER_PAGE,
                        'paged'   => $page,
                        'orderby' => 'ID',
                        'order'   => 'ASC',
                    ] );
                    foreach ( $orders as $order ) {
                        if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) continue;
                        $session = (string) $order->get_meta( self::ORDER_SESSION_META );
                        if ( $session !== '' ) {
                            $found[ (int) $order->get_id() ] = $session;
                        }
                    }
                    if ( count( $orders ) < self::ORDER_PAGE ) break;
                }
            }
        }
        ksort( $found );
        return self::$orders[ $email ] = $found;
    }

    private static function offset( int $page ): int {
        return max( 0, $page - 1 ) * self::PER_PAGE;
    }

    private static function item( string $group_id, string $group_label, string $item_id, array $fields ): array {
        $data = [];
        foreach ( $fields as $name => $value ) {
            $data[] = [ 'name' => $name, 'value' => (string) $value ];
        }
        return [
            'group_id'    => $group_id,
            'group_label' => $group_label,
            'item_id'     => $item_id,
            'data'        => $data,
        ];
    }

    private static function erase_result( int $removed ): array {
        return [
            'items_removed'  => $removed > 0,
            'items_retained' => false,
            'messages'       => [],
            'done'           => $removed < self::PER_PAGE,
        ];
    }
}
