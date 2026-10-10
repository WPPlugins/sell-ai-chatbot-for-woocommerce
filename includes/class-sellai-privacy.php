<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
/**
 * Privacy (GDPR) integration
 * – Personal data exporters and erasers (Tools → Export / Erase Personal Data)
 * – Suggested privacy policy text (Settings → Privacy)
 *
 * Leads are matched by email address. Chat logs, conversation summaries and
 * product interest are matched through the WordPress user with that email
 * (user_id) and the chat sessions that belong to that user.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Privacy {

    const PER_PAGE = 100;

    public static function init() {
        add_filter( 'wp_privacy_personal_data_exporters', [ __CLASS__, 'register_exporters' ] );
        add_filter( 'wp_privacy_personal_data_erasers',   [ __CLASS__, 'register_erasers' ] );
        add_action( 'admin_init',                         [ __CLASS__, 'add_privacy_policy_content' ] );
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
        $exporters['sellai-conversations'] = [
            'exporter_friendly_name' => __( 'Sell.AI conversation summaries', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'               => [ __CLASS__, 'export_conversations' ],
        ];
        $exporters['sellai-product-interest'] = [
            'exporter_friendly_name' => __( 'Sell.AI viewed products', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'               => [ __CLASS__, 'export_product_interest' ],
        ];
        return $exporters;
    }

    /**
     * Erasers run in registration order: chat logs and product interest are
     * matched through the user's conversation sessions, so conversations go last.
     */
    public static function register_erasers( array $erasers ): array {
        $erasers['sellai-leads'] = [
            'eraser_friendly_name' => __( 'Sell.AI chatbot leads', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_leads' ],
        ];
        $erasers['sellai-chat-logs'] = [
            'eraser_friendly_name' => __( 'Sell.AI chat messages', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_chat_logs' ],
        ];
        $erasers['sellai-product-interest'] = [
            'eraser_friendly_name' => __( 'Sell.AI viewed products', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_product_interest' ],
        ];
        $erasers['sellai-conversations'] = [
            'eraser_friendly_name' => __( 'Sell.AI conversation summaries', 'sell-ai-chatbot-for-woocommerce' ),
            'callback'             => [ __CLASS__, 'erase_conversations' ],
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
            $items[] = self::item( 'sellai-leads', __( 'Chatbot leads', 'sell-ai-chatbot-for-woocommerce' ), 'sellai-lead-' . $row['id'], [
                __( 'Email', 'sell-ai-chatbot-for-woocommerce' )   => $row['email'],
                __( 'Name', 'sell-ai-chatbot-for-woocommerce' )    => $row['name'],
                __( 'Context', 'sell-ai-chatbot-for-woocommerce' ) => $row['context'],
                __( 'Status', 'sell-ai-chatbot-for-woocommerce' )  => $row['status'],
                __( 'Consent', 'sell-ai-chatbot-for-woocommerce' ) => $row['consent_at'] ?? '',
                __( 'Date', 'sell-ai-chatbot-for-woocommerce' )    => $row['created_at'],
            ] );
        }
        return [ 'data' => $items, 'done' => count( $rows ) < self::PER_PAGE ];
    }

    public static function export_chat_logs( string $email, int $page = 1 ): array {
        $user_id = self::user_id( $email );
        if ( ! $user_id ) return [ 'data' => [], 'done' => true ];

        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, session_id, role, message, created_at FROM {$wpdb->prefix}sellai_chat_logs
             WHERE " . self::user_sessions_where() . "
             ORDER BY id ASC LIMIT %d OFFSET %d",
            $user_id, $user_id, self::PER_PAGE, self::offset( $page )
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
        $user_id = self::user_id( $email );
        if ( ! $user_id ) return [ 'data' => [], 'done' => true ];

        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, session_id, summary, intent, product_ids, message_count, last_message_at
             FROM {$wpdb->prefix}sellai_conversations
             WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d",
            $user_id, self::PER_PAGE, self::offset( $page )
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
        $user_id = self::user_id( $email );
        if ( ! $user_id ) return [ 'data' => [], 'done' => true ];

        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, session_id, product_id, interaction, created_at FROM {$wpdb->prefix}sellai_product_interest
             WHERE " . self::user_sessions_where() . "
             ORDER BY id ASC LIMIT %d OFFSET %d",
            $user_id, $user_id, self::PER_PAGE, self::offset( $page )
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
        $user_id = self::user_id( $email );
        if ( ! $user_id ) return self::erase_result( 0 );

        global $wpdb;
        $removed = (int) $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}sellai_chat_logs WHERE " . self::user_sessions_where() . " LIMIT %d",
            $user_id, $user_id, self::PER_PAGE
        ) );
        return self::erase_result( $removed );
    }

    public static function erase_product_interest( string $email, int $page = 1 ): array {
        $user_id = self::user_id( $email );
        if ( ! $user_id ) return self::erase_result( 0 );

        global $wpdb;
        $removed = (int) $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}sellai_product_interest WHERE " . self::user_sessions_where() . " LIMIT %d",
            $user_id, $user_id, self::PER_PAGE
        ) );
        return self::erase_result( $removed );
    }

    public static function erase_conversations( string $email, int $page = 1 ): array {
        $user_id = self::user_id( $email );
        if ( ! $user_id ) return self::erase_result( 0 );

        global $wpdb;
        $removed = (int) $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}sellai_conversations WHERE user_id = %d LIMIT %d",
            $user_id, self::PER_PAGE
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
        $content .= '<p>' . esc_html__( 'We store on our server: a random chat session identifier in a cookie (sellai_session, 7 days), chat messages (if conversation logging is enabled), the products shown to you, and — for logged-in customers — conversation summaries linked to your account. If you leave your email address in the chat form (with your consent), we store it together with your name, the product context and the time of consent to contact you about your request.', 'sell-ai-chatbot-for-woocommerce' ) . '</p>';
        $content .= '<p>' . esc_html__( 'Chat logs, conversation summaries and email leads are deleted automatically after the retention periods configured by the store. You can request an export or erasure of this data using the contact details in this policy.', 'sell-ai-chatbot-for-woocommerce' ) . '</p>';

        wp_add_privacy_policy_content( __( 'Sell.AI Chatbot for WooCommerce', 'sell-ai-chatbot-for-woocommerce' ), wp_kses_post( $content ) );
    }

    /* ── Helpers ──────────────────────────────────────────────────────── */

    private static function user_id( string $email ): int {
        $user = get_user_by( 'email', $email );
        return $user ? (int) $user->ID : 0;
    }

    /**
     * Rows of the user: stored with their user_id, or belonging to one of their
     * conversation sessions (messages sent before logging in). Takes two %d (user ID).
     */
    private static function user_sessions_where(): string {
        global $wpdb;
        return "( user_id = %d OR session_id IN ( SELECT session_id FROM {$wpdb->prefix}sellai_conversations WHERE user_id = %d ) )";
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
