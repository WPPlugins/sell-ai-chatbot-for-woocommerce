<?php
/**
 * Enquiries tab (sellai_leads): list (WP_List_Table), detail view with status
 * and internal notes, CSV export — as in Sell.AI Services.
 *
 * @package WooAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * List of enquiries.
 */
class SellAI_Leads_Table extends WP_List_Table {

    /** @var string Status filter. */
    private $status = '';

    public function __construct() {
        parent::__construct( [
            'singular' => 'enquiry',
            'plural'   => 'enquiries',
            'ajax'     => false,
        ] );
        $status       = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $this->status = in_array( $status, SellAI_Leads::STATUSES, true ) ? $status : '';
    }

    protected function get_views() {
        $base  = SellAI_Admin_Leads::url();
        $views = [
            'all' => sprintf( '<a href="%s"%s>%s <span class="count">(%s)</span></a>', esc_url( $base ), '' === $this->status ? ' class="current"' : '', esc_html__( 'All', 'sell-ai-chatbot-for-woocommerce' ), esc_html( number_format_i18n( SellAI_Leads::count() ) ) ),
        ];
        foreach ( SellAI_Leads::status_labels() as $slug => $label ) {
            $views[ $slug ] = sprintf( '<a href="%s"%s>%s <span class="count">(%s)</span></a>', esc_url( add_query_arg( 'status', $slug, $base ) ), $slug === $this->status ? ' class="current"' : '', esc_html( $label ), esc_html( number_format_i18n( SellAI_Leads::count( [ 'status' => $slug ] ) ) ) );
        }
        return $views;
    }

    public function get_columns() {
        return [
            'cb'         => '<input type="checkbox">',
            'name'       => __( 'Name', 'sell-ai-chatbot-for-woocommerce' ),
            'subject'    => __( 'Enquiry', 'sell-ai-chatbot-for-woocommerce' ),
            'contact'    => __( 'Contact', 'sell-ai-chatbot-for-woocommerce' ),
            'status'     => __( 'Status', 'sell-ai-chatbot-for-woocommerce' ),
            'created_at' => __( 'Date', 'sell-ai-chatbot-for-woocommerce' ),
        ];
    }

    protected function get_sortable_columns() {
        return [
            'name'       => [ 'name', false ],
            'status'     => [ 'status', false ],
            'created_at' => [ 'created_at', true ],
        ];
    }

    protected function get_bulk_actions() {
        $actions = [];
        foreach ( SellAI_Leads::status_labels() as $slug => $label ) {
            /* translators: %s: status name */
            $actions[ 'status_' . $slug ] = sprintf( __( 'Mark as: %s', 'sell-ai-chatbot-for-woocommerce' ), $label );
        }
        $actions['delete'] = __( 'Delete', 'sell-ai-chatbot-for-woocommerce' );
        return $actions;
    }

    public function prepare_items() {
        $per_page = 20;
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $args = [
            'status'  => $this->status,
            'search'  => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '',
            'orderby' => isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'created_at',
            'order'   => isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( $_REQUEST['order'] ) ) : 'desc',
        ];
        // phpcs:enable
        $total                 = SellAI_Leads::count( $args );
        $this->items           = SellAI_Leads::query( $args + [ 'per_page' => $per_page, 'page' => $this->get_pagenum() ] );
        $this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns(), 'name' ];
        $this->set_pagination_args( [ 'total_items' => $total, 'per_page' => $per_page, 'total_pages' => (int) ceil( $total / $per_page ) ] );
    }

    protected function column_cb( $item ) {
        return '<input type="checkbox" name="ids[]" value="' . esc_attr( (string) $item['id'] ) . '">';
    }

    protected function column_name( $item ) {
        $url  = SellAI_Admin_Leads::url( (int) $item['id'] );
        $name = '' !== (string) $item['name'] ? (string) $item['name'] : __( '(no name)', 'sell-ai-chatbot-for-woocommerce' );
        $out  = '<strong><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a></strong>';
        return $out . $this->row_actions( [ 'view' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View', 'sell-ai-chatbot-for-woocommerce' ) . '</a>' ] );
    }

    protected function column_default( $item, $column_name ) {
        switch ( $column_name ) {
            case 'subject':
                $subject = (string) $item['subject'];
                $details = (string) $item['details'];
                $out     = '' !== $subject ? '<strong>' . esc_html( $subject ) . '</strong>' : '';
                if ( '' !== $details ) {
                    $out .= ( '' !== $out ? '<br>' : '' ) . esc_html( wp_trim_words( $details, 16 ) );
                }
                return '' !== $out ? $out : '—';
            case 'contact':
                $out = [];
                if ( '' !== (string) $item['phone'] ) {
                    $out[] = SellAI_Admin_Conversations::contact_link( (string) $item['phone'] );
                }
                if ( '' !== (string) $item['email'] ) {
                    $out[] = SellAI_Admin_Conversations::contact_link( (string) $item['email'] );
                }
                return $out ? implode( '<br>', $out ) : '—';
            case 'status':
                return SellAI_Admin_Leads::status_badge( (string) $item['status'] );
            case 'created_at':
                return esc_html( SellAI_Admin_Conversations::date( (string) $item['created_at'] ) );
        }
        return '';
    }

    public function no_items() {
        esc_html_e( 'No enquiries yet. Customers leave their contact details in the chat when they want help from a person.', 'sell-ai-chatbot-for-woocommerce' );
    }
}

/**
 * Renders the Enquiries tab and handles its actions.
 */
class SellAI_Admin_Leads {

    const PAGE = 'sellai-leads';

    public static function init(): void {
        add_action( 'admin_init', [ __CLASS__, 'handle_actions' ] );
        add_action( 'admin_post_sellai_lead_save', [ __CLASS__, 'save' ] );
    }

    /**
     * URL of an enquiry (or of the list).
     */
    public static function url( int $id = 0, array $args = [] ): string {
        $query = [ 'page' => self::PAGE ];
        if ( $id > 0 ) {
            $query['lead'] = $id;
        }
        return add_query_arg( array_merge( $query, $args ), admin_url( 'admin.php' ) );
    }

    public static function status_badge( string $status ): string {
        $labels = SellAI_Leads::status_labels();
        return '<span class="sellai-status sellai-status-' . esc_attr( $status ) . '">' . esc_html( $labels[ $status ] ?? $status ) . '</span>';
    }

    /**
     * Bulk status change and delete (before output, so we can redirect).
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
        $status = 0 === strpos( $action, 'status_' ) ? substr( $action, 7 ) : '';
        if ( 'delete' !== $action && 'sellai_lead_delete' !== $action && ! in_array( $status, SellAI_Leads::STATUSES, true ) ) {
            return;
        }
        if ( ! sellai_can_manage() ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-chatbot-for-woocommerce' ), 403 );
        }
        if ( 'sellai_lead_delete' === $action ) {
            check_admin_referer( 'sellai_lead_delete' );
            $ids = isset( $_POST['id'] ) ? [ absint( wp_unslash( $_POST['id'] ) ) ] : [];
        } else {
            check_admin_referer( 'bulk-enquiries' );
            $ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : [];
        }
        if ( '' !== $status ) {
            foreach ( $ids as $id ) {
                SellAI_Leads::update( $id, [ 'status' => $status ] );
            }
            $msg = 'updated';
        } else {
            SellAI_Leads::delete( $ids );
            $msg = 'deleted';
        }
        wp_safe_redirect( self::url( 0, [ 'sellai_msg' => $msg ] ) );
        exit;
    }

    /**
     * Save status and notes of one enquiry.
     */
    public static function save(): void {
        if ( ! sellai_can_manage() ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-chatbot-for-woocommerce' ), 403 );
        }
        $id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
        check_admin_referer( 'sellai_lead_save_' . $id );
        SellAI_Leads::update( $id, [
            'status' => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'new',
            'notes'  => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
        ] );
        wp_safe_redirect( self::url( $id, [ 'sellai_msg' => 'updated' ] ) );
        exit;
    }

    /**
     * Output of the tab.
     */
    public static function render(): void {
        $id  = isset( $_GET['lead'] ) ? absint( wp_unslash( $_GET['lead'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $msg = isset( $_GET['sellai_msg'] ) ? sanitize_key( wp_unslash( $_GET['sellai_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        SellAI_Admin::page_header( self::PAGE );
        if ( 'updated' === $msg ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'sell-ai-chatbot-for-woocommerce' ) . '</p></div>';
        } elseif ( 'deleted' === $msg ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Deleted.', 'sell-ai-chatbot-for-woocommerce' ) . '</p></div>';
        }
        if ( $id > 0 ) {
            self::render_detail( $id );
        } else {
            self::render_list();
        }
        SellAI_Admin::page_footer();
    }

    private static function render_list(): void {
        if ( ! SellAI_Options::get( 'lead_capture_enabled', 0 ) ) {
            echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The contact form in the chat is off, so customers cannot leave their details.', 'sell-ai-chatbot-for-woocommerce' )
                . ' <a href="' . esc_url( admin_url( 'admin.php?page=sellai-settings&tab=contact' ) ) . '">' . esc_html__( 'Turn it on in Settings →', 'sell-ai-chatbot-for-woocommerce' ) . '</a></p></div>';
        }
        $missed = SellAI_Conversations::count_missed( gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - 7 * DAY_IN_SECONDS ) );
        if ( $missed > 0 ) {
            echo '<p class="sellai-missed">' . esc_html( sprintf(
                /* translators: %s: number of conversations */
                _n( '%s customer in the last 7 days wanted to be contacted but did not send an enquiry.', '%s customers in the last 7 days wanted to be contacted but did not send an enquiry.', $missed, 'sell-ai-chatbot-for-woocommerce' ),
                number_format_i18n( $missed )
            ) ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=sellai-conversations&view=missed' ) ) . '">' . esc_html__( 'See missed contacts →', 'sell-ai-chatbot-for-woocommerce' ) . '</a></p>';
        }
        $table = new SellAI_Leads_Table();
        $table->prepare_items();
        $table->views();
        ?>
        <form method="get">
            <input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
            <?php $table->search_box( __( 'Search enquiries', 'sell-ai-chatbot-for-woocommerce' ), 'sellai-lead-search' ); ?>
        </form>
        <form method="post">
            <?php $table->display(); ?>
        </form>
        <p>
            <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=sellai_export_leads' ), 'sellai_export_leads' ) ); ?>"><?php esc_html_e( 'Export to CSV', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
        </p>
        <?php
    }

    /**
     * Detail: enquiry and conversation on the left, status and notes on the right.
     */
    private static function render_detail( int $id ): void {
        $e = SellAI_Leads::get( $id );
        if ( ! $e ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'Enquiry not found.', 'sell-ai-chatbot-for-woocommerce' ) . '</p></div>';
            return;
        }
        $contact = SellAI_Leads::contact_labels();
        /* translators: %s: shop name */
        $mail_subject = sprintf( __( 'Your enquiry – %s', 'sell-ai-chatbot-for-woocommerce' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
        global $wpdb;
        $messages = '' !== (string) $e['session_id'] ? $wpdb->get_results( $wpdb->prepare( "SELECT role, message FROM {$wpdb->prefix}sellai_chat_logs WHERE session_id = %s ORDER BY id ASC LIMIT 60", $e['session_id'] ), ARRAY_A ) : []; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        ?>
        <p><a href="<?php echo esc_url( self::url() ); ?>">&larr; <?php esc_html_e( 'All enquiries', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
        <div class="sellai-grid">
            <div>
                <div class="sa-card">
                    <h2><?php echo esc_html( sprintf( /* translators: %d: enquiry number */ __( 'Enquiry #%d', 'sell-ai-chatbot-for-woocommerce' ), $id ) ); ?> <?php echo self::status_badge( (string) $e['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in status_badge(). ?></h2>
                    <dl class="sellai-dl">
                        <dt><?php esc_html_e( 'Name', 'sell-ai-chatbot-for-woocommerce' ); ?></dt><dd><?php echo esc_html( '' !== $e['name'] ? $e['name'] : '—' ); ?></dd>
                        <?php if ( '' !== $e['phone'] ) : ?>
                            <dt><?php esc_html_e( 'Phone', 'sell-ai-chatbot-for-woocommerce' ); ?></dt><dd><?php echo SellAI_Admin_Conversations::contact_link( $e['phone'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in contact_link(). ?></dd>
                        <?php endif; ?>
                        <?php if ( '' !== $e['email'] ) : ?>
                            <dt><?php esc_html_e( 'E-mail', 'sell-ai-chatbot-for-woocommerce' ); ?></dt><dd><?php echo SellAI_Admin_Conversations::contact_link( $e['email'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in contact_link(). ?></dd>
                        <?php endif; ?>
                        <dt><?php esc_html_e( 'Preferred contact', 'sell-ai-chatbot-for-woocommerce' ); ?></dt><dd><?php echo esc_html( $contact[ $e['contact_pref'] ] ?? $e['contact_pref'] ); ?></dd>
                        <dt><?php esc_html_e( 'About', 'sell-ai-chatbot-for-woocommerce' ); ?></dt><dd><?php echo esc_html( '' !== $e['subject'] ? $e['subject'] : '—' ); ?></dd>
                        <dt><?php esc_html_e( 'Received', 'sell-ai-chatbot-for-woocommerce' ); ?></dt><dd><?php echo esc_html( SellAI_Admin_Conversations::date( (string) $e['created_at'] ) ); ?></dd>
                        <?php if ( '' !== (string) $e['page_url'] ) : ?>
                            <dt><?php esc_html_e( 'Page', 'sell-ai-chatbot-for-woocommerce' ); ?></dt><dd><a href="<?php echo esc_url( $e['page_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) wp_parse_url( $e['page_url'], PHP_URL_PATH ) ); ?></a></dd>
                        <?php endif; ?>
                    </dl>
                    <?php if ( '' !== $e['details'] ) : ?>
                        <h3><?php esc_html_e( 'Details', 'sell-ai-chatbot-for-woocommerce' ); ?></h3>
                        <p><?php echo nl2br( esc_html( $e['details'] ) ); ?></p>
                    <?php endif; ?>
                    <?php if ( '' !== $e['summary'] ) : ?>
                        <h3><?php esc_html_e( 'Conversation summary (AI)', 'sell-ai-chatbot-for-woocommerce' ); ?></h3>
                        <p><?php echo nl2br( esc_html( $e['summary'] ) ); ?></p>
                    <?php endif; ?>
                    <?php if ( '' !== $e['email'] ) : ?>
                        <p><a class="button button-primary" href="<?php echo esc_url( 'mailto:' . rawurlencode( $e['email'] ) . '?subject=' . rawurlencode( $mail_subject ) ); ?>"><?php esc_html_e( 'Reply by e-mail', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
                    <?php endif; ?>
                    <?php if ( ! empty( $e['consent_at'] ) ) : ?>
                        <p class="description"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Consent to data processing given on %s.', 'sell-ai-chatbot-for-woocommerce' ), SellAI_Admin_Conversations::date( (string) $e['consent_at'] ) ) ); ?></p>
                    <?php endif; ?>
                </div>
                <?php if ( $messages ) : ?>
                    <div class="sa-card">
                        <h2><?php esc_html_e( 'Conversation', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
                        <div class="sellai-transcript">
                            <?php foreach ( $messages as $m ) : ?>
                                <div class="sellai-line sellai-line-<?php echo 'user' === $m['role'] ? 'user' : 'assistant'; ?>">
                                    <div class="sellai-line-text"><?php echo SellAI_Admin_Conversations::text( (string) $m['message'], (string) $m['role'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in text(). ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p><a href="<?php echo esc_url( SellAI_Admin_Conversations::url( (string) $e['session_id'] ) ); ?>"><?php esc_html_e( 'Open the conversation →', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
                    </div>
                <?php endif; ?>
            </div>
            <div>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sa-card">
                    <input type="hidden" name="action" value="sellai_lead_save">
                    <input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
                    <?php wp_nonce_field( 'sellai_lead_save_' . $id ); ?>
                    <h2><?php esc_html_e( 'Status', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
                    <p>
                        <label class="screen-reader-text" for="sellai-lead-status"><?php esc_html_e( 'Status', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
                        <select id="sellai-lead-status" name="status" class="widefat">
                            <?php foreach ( SellAI_Leads::status_labels() as $slug => $label ) : ?>
                                <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $e['status'], $slug ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </p>
                    <?php if ( SellAI_Leads::has_enquiry_columns() ) : ?>
                        <p>
                            <label for="sellai-lead-notes"><strong><?php esc_html_e( 'Internal notes', 'sell-ai-chatbot-for-woocommerce' ); ?></strong></label>
                            <textarea id="sellai-lead-notes" name="notes" rows="5" class="widefat"><?php echo esc_textarea( (string) $e['notes'] ); ?></textarea>
                        </p>
                    <?php endif; ?>
                    <?php submit_button( __( 'Save', 'sell-ai-chatbot-for-woocommerce' ), 'primary', 'submit', false ); ?>
                </form>
                <?php
                /**
                 * Fires in the sidebar of an enquiry (add-ons: CRM, webhooks).
                 *
                 * @since 2.0.0
                 *
                 * @param array $e Enquiry row.
                 */
                do_action( 'sellai_lead_sidebar', $e );
                ?>
                <form method="post" class="sa-card sellai-delete-form">
                    <input type="hidden" name="action" value="sellai_lead_delete">
                    <input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
                    <?php wp_nonce_field( 'sellai_lead_delete' ); ?>
                    <button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete enquiry', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                </form>
            </div>
        </div>
        <?php
    }
}
