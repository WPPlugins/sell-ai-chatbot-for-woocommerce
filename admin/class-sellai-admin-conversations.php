<?php
/**
 * Conversations tab: list (WP_List_Table) and detail view, as in Sell.AI
 * Services. A conversation is a chat session of the sellai_chat_logs table;
 * the sellai_conversations row adds the summary, the products and the
 * contact status (lead_level / lead_contact, 2.0.0).
 *
 * @package WooAIChatbot
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
// Rationale: plugin tables only; names are $wpdb->prefix + constants, values prepared.

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * List of chat sessions.
 */
class SellAI_Conversations_Table extends WP_List_Table {

    public function __construct() {
        parent::__construct( [
            'singular' => 'conversation',
            'plural'   => 'conversations',
            'ajax'     => false,
        ] );
    }

    public function get_columns() {
        return [
            'cb'            => '<input type="checkbox">',
            'first_message' => __( 'First message', 'sell-ai-chatbot-for-woocommerce' ),
            'lead'          => __( 'Contact', 'sell-ai-chatbot-for-woocommerce' ),
            'products'      => __( 'Products', 'sell-ai-chatbot-for-woocommerce' ),
            'message_count' => __( 'Messages', 'sell-ai-chatbot-for-woocommerce' ),
            'last_at'       => __( 'Last message', 'sell-ai-chatbot-for-woocommerce' ),
        ];
    }

    protected function get_sortable_columns() {
        return [
            'message_count' => [ 'message_count', true ],
            'last_at'       => [ 'last_at', true ],
        ];
    }

    protected function get_bulk_actions() {
        return [ 'delete' => __( 'Delete', 'sell-ai-chatbot-for-woocommerce' ) ];
    }

    /**
     * Whether the "Missed contacts" view is selected.
     */
    public static function missed_view(): bool {
        return isset( $_REQUEST['view'] ) && 'missed' === sanitize_key( wp_unslash( $_REQUEST['view'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

    protected function get_views() {
        $on   = self::missed_view();
        $base = admin_url( 'admin.php?page=sellai-conversations' );
        $views = [
            'all' => '<a href="' . esc_url( $base ) . '"' . ( $on ? '' : ' class="current" aria-current="page"' ) . '>' . esc_html__( 'All', 'sell-ai-chatbot-for-woocommerce' ) . '</a>',
        ];
        if ( SellAI_Conversations::has_lead_columns() ) {
            $views['missed'] = '<a href="' . esc_url( add_query_arg( 'view', 'missed', $base ) ) . '"' . ( $on ? ' class="current" aria-current="page"' : '' ) . '>'
                . esc_html__( 'Missed contacts', 'sell-ai-chatbot-for-woocommerce' )
                . ' <span class="count">(' . esc_html( number_format_i18n( SellAI_Conversations::count_missed() ) ) . ')</span></a>';
        }
        return $views;
    }

    public function prepare_items() {
        $per_page = 20;
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $result = SellAI_Admin_Conversations::query( [
            'search'   => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '',
            'missed'   => self::missed_view(),
            'orderby'  => isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'last_at',
            'order'    => isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( $_REQUEST['order'] ) ) : 'desc',
            'per_page' => $per_page,
            'page'     => $this->get_pagenum(),
        ] );
        // phpcs:enable
        $this->items           = $result['rows'];
        $this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns(), 'first_message' ];
        $this->set_pagination_args( [
            'total_items' => $result['total'],
            'per_page'    => $per_page,
            'total_pages' => (int) ceil( $result['total'] / $per_page ),
        ] );
    }

    protected function column_cb( $item ) {
        return '<input type="checkbox" name="sessions[]" value="' . esc_attr( (string) $item['session_id'] ) . '">';
    }

    protected function column_first_message( $item ) {
        $url  = SellAI_Admin_Conversations::url( (string) $item['session_id'] );
        $text = '' !== (string) $item['first_message'] ? (string) $item['first_message'] : __( '(no messages)', 'sell-ai-chatbot-for-woocommerce' );
        $out  = '<strong><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( wp_trim_words( $text, 14 ) ) . '</a></strong>';
        if ( ! empty( $item['summary'] ) ) {
            $out .= '<p class="description sellai-row-summary">' . esc_html( wp_trim_words( (string) $item['summary'], 30 ) ) . '</p>';
        }
        $out .= $this->row_actions( [ 'view' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View', 'sell-ai-chatbot-for-woocommerce' ) . '</a>' ] );
        return $out;
    }

    protected function column_default( $item, $column_name ) {
        switch ( $column_name ) {
            case 'lead':
                return SellAI_Admin_Conversations::lead_badge( $item );
            case 'products':
                return SellAI_Admin_Conversations::products_html( (string) ( $item['product_ids'] ?? '' ), 3 );
            case 'message_count':
                return esc_html( number_format_i18n( (int) $item['message_count'] ) );
            case 'last_at':
                return esc_html( SellAI_Admin_Conversations::date( (string) $item['last_at'] ) );
        }
        return '';
    }

    public function no_items() {
        if ( self::missed_view() ) {
            esc_html_e( 'No missed contacts. Every customer who wanted to be contacted sent an enquiry.', 'sell-ai-chatbot-for-woocommerce' );
            return;
        }
        esc_html_e( 'No conversations yet.', 'sell-ai-chatbot-for-woocommerce' );
    }
}

/**
 * Renders the Conversations tab and handles deletion.
 */
class SellAI_Admin_Conversations {

    const PAGE = 'sellai-conversations';

    public static function init(): void {
        add_action( 'admin_init', [ __CLASS__, 'handle_actions' ] );
    }

    /**
     * URL of a conversation (or of the list).
     */
    public static function url( string $session_id = '' ): string {
        $args = [ 'page' => self::PAGE ];
        if ( $session_id !== '' ) {
            $args['session'] = $session_id;
        }
        return add_query_arg( $args, admin_url( 'admin.php' ) );
    }

    /**
     * Sessions of the chat log, newest first.
     *
     * @param array $args search, missed, orderby, order, per_page, page.
     * @return array{rows: array<int,array>, total: int}
     */
    public static function query( array $args ): array {
        global $wpdb;
        $logs  = $wpdb->prefix . 'sellai_chat_logs';
        $conv  = $wpdb->prefix . SellAI_Conversations::TABLE_CONV;
        $leads = $wpdb->prefix . 'sellai_leads';
        $lead_cols = SellAI_Conversations::has_lead_columns();

        $where = [];
        if ( '' !== (string) ( $args['search'] ?? '' ) ) {
            $where[] = $wpdb->prepare( "l.session_id IN ( SELECT s.session_id FROM {$logs} s WHERE s.message LIKE %s )", '%' . $wpdb->esc_like( (string) $args['search'] ) . '%' );
        }
        if ( ! empty( $args['missed'] ) && $lead_cols ) {
            $where[] = "c.lead_level > 0 AND NOT EXISTS ( SELECT 1 FROM {$leads} e WHERE e.session_id = l.session_id )";
        }
        $where_sql = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';
        $orderby   = 'message_count' === ( $args['orderby'] ?? '' ) ? 'message_count' : 'last_at';
        $order     = 'asc' === strtolower( (string) ( $args['order'] ?? 'desc' ) ) ? 'ASC' : 'DESC';
        $per_page  = max( 1, (int) ( $args['per_page'] ?? 20 ) );
        $offset    = ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * $per_page;
        $lead_sel  = $lead_cols ? 'MAX(c.lead_level) AS lead_level, MAX(c.lead_contact) AS lead_contact' : '0 AS lead_level, \'\' AS lead_contact';

        $total = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT l.session_id) FROM {$logs} l LEFT JOIN {$conv} c ON c.session_id = l.session_id {$where_sql}" );
        $rows  = $wpdb->get_results( $wpdb->prepare(
            "SELECT l.session_id, MIN(l.created_at) AS started_at, MAX(l.created_at) AS last_at, COUNT(*) AS message_count,
                    MAX(l.user_id) AS user_id, MAX(c.summary) AS summary, MAX(c.product_ids) AS product_ids, {$lead_sel},
                    ( SELECT COUNT(*) FROM {$leads} e WHERE e.session_id = l.session_id ) AS enquiries
             FROM {$logs} l LEFT JOIN {$conv} c ON c.session_id = l.session_id
             {$where_sql}
             GROUP BY l.session_id ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
            $per_page,
            $offset
        ), ARRAY_A );

        foreach ( $rows as &$row ) {
            $row['first_message'] = (string) $wpdb->get_var( $wpdb->prepare(
                "SELECT message FROM {$logs} WHERE session_id = %s AND role = 'user' ORDER BY id ASC LIMIT 1",
                $row['session_id']
            ) );
        }
        unset( $row );

        return [ 'rows' => (array) $rows, 'total' => $total ];
    }

    /**
     * Contact status: enquiry sent, contact typed in the chat, or wanted contact.
     *
     * @param array $item Row (lead_level, lead_contact, enquiries).
     */
    public static function lead_badge( array $item ): string {
        $lead = (int) ( $item['lead_level'] ?? 0 );
        if ( (int) ( $item['enquiries'] ?? 0 ) > 0 ) {
            return '<span class="sellai-lead is-sent">' . esc_html__( 'Enquiry sent', 'sell-ai-chatbot-for-woocommerce' ) . '</span>';
        }
        if ( 2 === $lead ) {
            $contact = (string) ( $item['lead_contact'] ?? '' );
            return '<span class="sellai-lead is-contact">' . esc_html__( 'Left contact in chat', 'sell-ai-chatbot-for-woocommerce' ) . '</span>'
                . ( '' !== $contact ? '<br>' . self::contact_link( $contact ) : '' );
        }
        if ( 1 === $lead ) {
            return '<span class="sellai-lead is-missed">' . esc_html__( 'Wanted contact, no enquiry', 'sell-ai-chatbot-for-woocommerce' ) . '</span>';
        }
        return '<span aria-hidden="true">—</span>';
    }

    /**
     * Phone or e-mail as a mailto:/tel: link.
     */
    public static function contact_link( string $contact ): string {
        if ( is_email( $contact ) ) {
            return '<a href="' . esc_url( 'mailto:' . $contact ) . '">' . esc_html( $contact ) . '</a>';
        }
        return '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $contact ) ) . '">' . esc_html( $contact ) . '</a>';
    }

    /**
     * Local date of a datetime stored in the site's time zone.
     */
    public static function date( string $local ): string {
        return '' !== $local ? (string) mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $local ) : '';
    }

    /**
     * Links to the products shown in a conversation.
     *
     * @param string $ids Comma-separated product IDs.
     * @param int    $max Most products listed.
     */
    public static function products_html( string $ids, int $max ): string {
        $ids = array_values( array_filter( array_map( 'intval', explode( ',', $ids ) ) ) );
        if ( ! $ids || ! function_exists( 'wc_get_product' ) ) {
            return '<span aria-hidden="true">—</span>';
        }
        $out = [];
        foreach ( array_slice( $ids, 0, $max ) as $id ) {
            $product = wc_get_product( $id );
            if ( $product ) {
                $out[] = '<a href="' . esc_url( (string) get_edit_post_link( $product->get_parent_id() ?: $id ) ) . '">' . esc_html( $product->get_name() ) . '</a>';
            }
        }
        if ( count( $ids ) > $max ) {
            /* translators: %d: number of further products */
            $out[] = esc_html( sprintf( __( '+%d more', 'sell-ai-chatbot-for-woocommerce' ), count( $ids ) - $max ) );
        }
        return $out ? implode( ', ', $out ) : '<span aria-hidden="true">—</span>';
    }

    /**
     * A chat message as safe HTML: escaped text with **bold**, links and
     * line breaks; assistant directives (PRODUCT:[ID:…]) removed.
     */
    public static function text( string $text, string $role ): string {
        if ( 'assistant' === $role && class_exists( 'SellAI_Product_Context' ) ) {
            $text = SellAI_Product_Context::clean_message( $text );
        }
        $html = esc_html( $text );
        $html = (string) preg_replace( '/\*\*([^*\n]{1,300})\*\*/', '<strong>$1</strong>', $html );
        $html = (string) preg_replace_callback(
            '/\[([^\]\n]{1,200})\]\((https?:\/\/[^\s)]{1,500})\)/',
            static function ( $m ) {
                return '<a href="' . esc_url( html_entity_decode( $m[2] ) ) . '" target="_blank" rel="noopener nofollow">' . $m[1] . '</a>';
            },
            $html
        );
        return nl2br( $html );
    }

    /**
     * Delete conversations: chat log, conversation row, product interest.
     *
     * @param string[] $sessions Session IDs.
     */
    public static function delete( array $sessions ): int {
        global $wpdb;
        $sessions = array_values( array_filter( array_map( static function ( $s ) {
            return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s );
        }, $sessions ) ) );
        if ( ! $sessions ) {
            return 0;
        }
        $in = implode( ',', array_fill( 0, count( $sessions ), '%s' ) );
        $n  = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sellai_chat_logs WHERE session_id IN ({$in})", ...$sessions ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}" . SellAI_Conversations::TABLE_CONV . " WHERE session_id IN ({$in})", ...$sessions ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        if ( defined( 'SellAI_Conversations::TABLE_INTEREST' ) ) {
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}" . SellAI_Conversations::TABLE_INTEREST . " WHERE session_id IN ({$in})", ...$sessions ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        }
        if ( class_exists( 'SellAI_Feedback' ) ) {
            SellAI_Feedback::delete_sessions( $sessions );
        }
        return $n;
    }

    /**
     * Bulk and single delete (before output, so we can redirect).
     */
    public static function handle_actions(): void {
        // phpcs:disable WordPress.Security.NonceVerification
        $page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : '';
        $post = 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' );
        if ( self::PAGE !== $page || ! $post ) {
            return;
        }
        $action = isset( $_POST['action'] ) && '-1' !== $_POST['action'] ? sanitize_key( wp_unslash( $_POST['action'] ) ) : ( isset( $_POST['action2'] ) ? sanitize_key( wp_unslash( $_POST['action2'] ) ) : '' );
        // phpcs:enable
        if ( 'delete' !== $action && 'sellai_delete_conversation' !== $action ) {
            return;
        }
        if ( ! sellai_can_manage() ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-chatbot-for-woocommerce' ), 403 );
        }
        if ( 'delete' === $action ) {
            check_admin_referer( 'bulk-conversations' );
            $sessions = isset( $_POST['sessions'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['sessions'] ) ) : [];
        } else {
            check_admin_referer( 'sellai_delete_conversation' );
            $sessions = isset( $_POST['session'] ) ? [ sanitize_text_field( wp_unslash( $_POST['session'] ) ) ] : [];
        }
        self::delete( $sessions );
        wp_safe_redirect( add_query_arg( 'sellai_msg', 'deleted', self::url() ) );
        exit;
    }

    /**
     * Output of the tab.
     */
    public static function render(): void {
        $session = isset( $_GET['session'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', sanitize_text_field( wp_unslash( $_GET['session'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        SellAI_Admin::page_header( self::PAGE );
        if ( isset( $_GET['sellai_msg'] ) && 'deleted' === $_GET['sellai_msg'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Deleted.', 'sell-ai-chatbot-for-woocommerce' ) . '</p></div>';
        }
        if ( '' !== $session ) {
            self::render_detail( $session );
        } else {
            $table = new SellAI_Conversations_Table();
            $table->prepare_items();
            $table->views();
            ?>
            <form method="get">
                <input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
                <?php if ( SellAI_Conversations_Table::missed_view() ) : ?>
                    <input type="hidden" name="view" value="missed">
                <?php endif; ?>
                <?php $table->search_box( __( 'Search messages', 'sell-ai-chatbot-for-woocommerce' ), 'sellai-search' ); ?>
            </form>
            <form method="post">
                <?php $table->display(); ?>
            </form>
            <?php
        }
        SellAI_Admin::page_footer();
    }

    /**
     * One conversation: messages on the left, details on the right.
     */
    private static function render_detail( string $session ): void {
        global $wpdb;
        $messages = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, role, message, tokens_used, created_at FROM {$wpdb->prefix}sellai_chat_logs WHERE session_id = %s ORDER BY id ASC",
            $session
        ), ARRAY_A );
        if ( ! $messages ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'Conversation not found.', 'sell-ai-chatbot-for-woocommerce' ) . '</p></div>';
            return;
        }
        $conv   = (array) $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}" . SellAI_Conversations::TABLE_CONV . ' WHERE session_id = %s', $session ), ARRAY_A );
        $leads  = $wpdb->get_results( $wpdb->prepare( "SELECT id, name, email, phone, status, created_at FROM {$wpdb->prefix}sellai_leads WHERE session_id = %s ORDER BY id DESC", $session ), ARRAY_A );
        $tokens = array_sum( array_map( 'intval', wp_list_pluck( $messages, 'tokens_used' ) ) );
        $user   = (int) ( $conv['user_id'] ?? 0 ) > 0 ? get_userdata( (int) $conv['user_id'] ) : false;
        $item   = $conv + [ 'enquiries' => count( (array) $leads ) ];
        $rated  = class_exists( 'SellAI_Feedback' ) ? SellAI_Feedback::for_session( $session ) : [];
        ?>
        <p><a href="<?php echo esc_url( self::url() ); ?>">&larr; <?php esc_html_e( 'All conversations', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
        <div class="sellai-grid">
            <div class="sa-card">
                <h2><?php esc_html_e( 'Messages', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
                <div class="sellai-transcript">
                    <?php foreach ( $messages as $m ) : ?>
                        <div class="sellai-line sellai-line-<?php echo 'user' === $m['role'] ? 'user' : 'assistant'; ?>">
                            <div class="sellai-line-meta">
                                <?php echo 'user' === $m['role'] ? esc_html__( 'Customer', 'sell-ai-chatbot-for-woocommerce' ) : esc_html__( 'Assistant', 'sell-ai-chatbot-for-woocommerce' ); ?>
                                · <?php echo esc_html( self::date( (string) $m['created_at'] ) ); ?>
                                <?php if ( isset( $rated[ (int) $m['id'] ] ) ) : $sellai_fb = $rated[ (int) $m['id'] ]; ?>
                                    · <span class="sellai-rating sellai-rating-<?php echo $sellai_fb['rating'] > 0 ? 'up' : 'down'; ?>"><?php echo $sellai_fb['rating'] > 0 ? '👍 ' . esc_html__( 'Helpful', 'sell-ai-chatbot-for-woocommerce' ) : '👎 ' . esc_html__( 'Not helpful', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="sellai-line-text"><?php echo self::text( (string) $m['message'], (string) $m['role'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in text(). ?></div>
                            <?php if ( isset( $rated[ (int) $m['id'] ] ) && '' !== $rated[ (int) $m['id'] ]['comment'] ) : ?>
                                <div class="sellai-rating-comment"><?php echo esc_html( sprintf( /* translators: %s: customer's comment on an answer */ __( 'Customer\'s comment: %s', 'sell-ai-chatbot-for-woocommerce' ), $rated[ (int) $m['id'] ]['comment'] ) ); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <div class="sa-card">
                    <h2><?php esc_html_e( 'Details', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
                    <dl class="sellai-dl">
                        <?php if ( (int) ( $item['lead_level'] ?? 0 ) > 0 || $leads ) : ?>
                            <dt><?php esc_html_e( 'Contact', 'sell-ai-chatbot-for-woocommerce' ); ?></dt>
                            <dd><?php echo self::lead_badge( $item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in lead_badge(). ?></dd>
                        <?php endif; ?>
                        <?php if ( $user ) : ?>
                            <dt><?php esc_html_e( 'Customer account', 'sell-ai-chatbot-for-woocommerce' ); ?></dt>
                            <dd><a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>"><?php echo esc_html( $user->display_name ); ?></a></dd>
                        <?php endif; ?>
                        <dt><?php esc_html_e( 'Started', 'sell-ai-chatbot-for-woocommerce' ); ?></dt>
                        <dd><?php echo esc_html( self::date( (string) $messages[0]['created_at'] ) ); ?></dd>
                        <dt><?php esc_html_e( 'Last message', 'sell-ai-chatbot-for-woocommerce' ); ?></dt>
                        <dd><?php echo esc_html( self::date( (string) end( $messages )['created_at'] ) ); ?></dd>
                        <dt><?php esc_html_e( 'Messages', 'sell-ai-chatbot-for-woocommerce' ); ?></dt>
                        <dd><?php echo esc_html( number_format_i18n( count( $messages ) ) ); ?></dd>
                        <dt><?php esc_html_e( 'Tokens', 'sell-ai-chatbot-for-woocommerce' ); ?></dt>
                        <dd><?php echo esc_html( number_format_i18n( $tokens ) ); ?></dd>
                        <?php if ( ! empty( $conv['page_url'] ) ) : ?>
                            <dt><?php esc_html_e( 'Page', 'sell-ai-chatbot-for-woocommerce' ); ?></dt>
                            <dd><a href="<?php echo esc_url( $conv['page_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) wp_parse_url( $conv['page_url'], PHP_URL_PATH ) ); ?></a></dd>
                        <?php endif; ?>
                        <?php if ( ! empty( $conv['product_ids'] ) ) : ?>
                            <dt><?php esc_html_e( 'Products', 'sell-ai-chatbot-for-woocommerce' ); ?></dt>
                            <dd><?php echo self::products_html( (string) $conv['product_ids'], 10 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in products_html(). ?></dd>
                        <?php endif; ?>
                        <?php if ( ! empty( $conv['summary'] ) ) : ?>
                            <dt><?php esc_html_e( 'Summary', 'sell-ai-chatbot-for-woocommerce' ); ?></dt>
                            <dd><?php echo esc_html( (string) $conv['summary'] ); ?></dd>
                        <?php endif; ?>
                    </dl>
                    <?php if ( $leads ) : ?>
                        <h3><?php esc_html_e( 'Enquiries', 'sell-ai-chatbot-for-woocommerce' ); ?></h3>
                        <ul class="sellai-plain-list">
                            <?php foreach ( $leads as $lead ) : ?>
                                <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-leads&lead=' . (int) $lead['id'] ) ); ?>">#<?php echo (int) $lead['id']; ?> <?php echo esc_html( $lead['name'] !== '' ? $lead['name'] : ( $lead['email'] !== '' ? $lead['email'] : $lead['phone'] ) ); ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php
                    /**
                     * Fires in the details box of a conversation.
                     *
                     * @since 2.0.0
                     *
                     * @param string $session Session ID.
                     * @param array  $conv    Conversation row ([] when none).
                     */
                    do_action( 'sellai_conversation_sidebar', $session, $conv );
                    ?>
                    <form method="post" class="sellai-delete-form">
                        <input type="hidden" name="action" value="sellai_delete_conversation">
                        <input type="hidden" name="session" value="<?php echo esc_attr( $session ); ?>">
                        <?php wp_nonce_field( 'sellai_delete_conversation' ); ?>
                        <button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete conversation', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
}
