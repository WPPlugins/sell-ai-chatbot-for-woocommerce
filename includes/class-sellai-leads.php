<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
/**
 * Lead Capture
 * – AI detects when a customer wants an out-of-stock / unavailable product
 * – Chatbot asks for email and stores lead
 * – Admin can export leads as CSV
 * – Optional: send notification email to store owner
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Leads {

    const SCHEMA_VERSION = 2;

    /** Max lead submissions per visitor session / per IP within THROTTLE_WINDOW. */
    const MAX_PER_SESSION = 3;
    const MAX_PER_IP      = 10;
    const THROTTLE_WINDOW = HOUR_IN_SECONDS;

    public static function init() {
        add_action( 'wp_ajax_sellai_save_lead',        [ __CLASS__, 'handle_save' ] );
        add_action( 'wp_ajax_nopriv_sellai_save_lead', [ __CLASS__, 'handle_save' ] );

        add_action( 'wp_ajax_sellai_export_leads', [ __CLASS__, 'export_csv' ] );
        add_action( 'wp_ajax_sellai_update_lead_status', [ __CLASS__, 'handle_status_update' ] );

        if ( (int) get_option( 'sellai_leads_schema', 0 ) < self::SCHEMA_VERSION && ! get_transient( 'sellai_leads_schema_retry' ) ) {
            self::create_table();
        }
    }

    // ---- Schema --------------------------------------------------------------

    public static function create_table() {
        global $wpdb;
        $table = $wpdb->prefix . 'sellai_leads';
        $c     = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta( "CREATE TABLE IF NOT EXISTS {$table} (
            id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            email       VARCHAR(200) NOT NULL,
            name        VARCHAR(200) DEFAULT '',
            session_id  VARCHAR(64)  NOT NULL,
            context     TEXT,
            status      VARCHAR(20)  DEFAULT 'new',
            consent_at  DATETIME     NULL DEFAULT NULL,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY email (email), KEY status (status)
        ) $c;" );

        // Existing installs: add the consent column (CREATE TABLE IF NOT EXISTS does not alter).
        if ( self::add_column( $table, 'consent_at', 'DATETIME NULL DEFAULT NULL AFTER status' ) ) {
            update_option( 'sellai_leads_schema', self::SCHEMA_VERSION );
        } else {
            // ALTER not possible right now (e.g. missing privileges) — retry later, not on every request.
            set_transient( 'sellai_leads_schema_retry', 1, HOUR_IN_SECONDS );
        }
    }

    /**
     * Add a column unless it exists. Concurrent requests may both try the ALTER;
     * the loser's "duplicate column" error is expected and silenced, and the
     * column is checked again afterwards.
     *
     * @return bool Whether the column exists now.
     */
    private static function add_column( string $table, string $column, string $definition ): bool {
        global $wpdb;
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", $column ) ) ) {
            return true;
        }
        $suppress = $wpdb->suppress_errors( true );
        $wpdb->query( "ALTER TABLE {$table} ADD COLUMN {$column} {$definition}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time column migration on a plugin-owned table.
        $wpdb->suppress_errors( $suppress );
        return (bool) $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", $column ) );
    }

    // ---- Save lead -----------------------------------------------------------

    /**
     * Anonymous endpoint: stores a new lead with the visitor's consent.
     * Never modifies an existing lead; a known email is acknowledged without changes.
     */
    public static function handle_save() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );

        if ( ! SellAI_Options::get( 'lead_capture_enabled', 0 ) ) {
            wp_send_json_error( [ 'message' => __( 'Lead capture is disabled.', 'sell-ai-chatbot-for-woocommerce' ) ] );
        }

        // Every field must be a plain string (email[]=… would otherwise reach trim() and fatal).
        foreach ( [ 'email', 'name', 'context', 'consent' ] as $field ) {
            if ( isset( $_POST[ $field ] ) && ! is_string( $_POST[ $field ] ) ) {
                wp_send_json_error( [ 'message' => SellAI_I18n::get( 'lead_invalid_email' ) ] );
            }
        }

        $raw_email  = trim( (string) wp_unslash( $_POST['email'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated with is_email() and sanitize_email() below.
        $email      = sanitize_email( $raw_email );
        $name       = mb_substr( sanitize_text_field( (string) wp_unslash( $_POST['name'] ?? '' ) ), 0, 200 );
        $context    = mb_substr( sanitize_textarea_field( (string) wp_unslash( $_POST['context'] ?? '' ) ), 0, 1000 );
        $consent    = ! empty( $_POST['consent'] );
        $session_id = SellAI_Session::get_session_id();

        if ( $email === '' || $email !== $raw_email || strlen( $email ) > 200 || ! is_email( $email ) ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'lead_invalid_email' ) ] );
        }
        if ( ! $consent ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'lead_consent_required' ) ] );
        }
        if ( self::is_throttled( $session_id ) ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'rate_limit_hour' ) ] );
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$wpdb->prefix}sellai_leads` WHERE email = %s", $email ) );

        if ( ! $existing ) {
            $now = current_time( 'mysql' );
            $wpdb->insert( $wpdb->prefix . 'sellai_leads', [
                'email'      => $email,
                'name'       => $name,
                'session_id' => $session_id,
                'context'    => $context,
                'status'     => 'new',
                'consent_at' => $now,
                'created_at' => $now,
            ], [ '%s', '%s', '%s', '%s', '%s', '%s', '%s' ] );

            // Notify store owner
            if ( SellAI_Options::get( 'lead_notify_admin', 1 ) ) {
                self::notify_admin( $email, $name, $context );
            }

            // Add lead to newsletter/CRM if Mailchimp tag is set (hook for extensions)
            do_action( 'sellai_lead_captured', $email, $name, $context, $session_id );
        }

        // Same response for new and known addresses — the endpoint does not reveal stored emails.
        wp_send_json_success( [ 'message' => SellAI_I18n::get( 'lead_success' ) ] );
    }

    /**
     * Count this submission against the per-session and per-IP limits.
     */
    private static function is_throttled( string $session_id ): bool {
        $keys = [
            'sellai_lead_s_' . md5( $session_id )                    => self::MAX_PER_SESSION,
            'sellai_lead_ip_' . md5( SellAI_Ajax::get_client_ip() )  => self::MAX_PER_IP,
        ];
        foreach ( $keys as $key => $max ) {
            if ( (int) get_transient( $key ) >= $max ) {
                return true;
            }
        }
        foreach ( $keys as $key => $max ) {
            set_transient( $key, (int) get_transient( $key ) + 1, self::THROTTLE_WINDOW );
        }
        return false;
    }

    private static function notify_admin( string $email, string $name, string $context ) {
        $admin_email = get_option( 'admin_email' );
        $subject     = sprintf( '[%s] New AI Chatbot Lead: %s', get_bloginfo('name'), $email );
        $body        = "A new lead was captured via the AI chatbot.\n\n";
        $body       .= "Email: {$email}\n";
        if ( $name ) $body .= "Name: {$name}\n";
        $body       .= "Context: {$context}\n\n";
        $body       .= "View all leads: " . admin_url( 'admin.php?page=sellai-leads' );

        wp_mail( $admin_email, $subject, $body );
    }

    // ---- Status update (admin) -----------------------------------------------

    public static function handle_status_update() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error();

        $id     = intval( $_POST['lead_id'] ?? 0 );
        $status = sanitize_text_field( wp_unslash( $_POST['status'] ?? '' ) );

        if ( ! in_array( $status, [ 'new', 'contacted', 'converted', 'dismissed' ] ) ) {
            wp_send_json_error();
        }

        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'sellai_leads',
            [ 'status' => $status ],
            [ 'id'     => $id ],
            [ '%s' ],
            [ '%d' ]
        );

        wp_send_json_success();
    }

    // ---- CSV Export ----------------------------------------------------------

    public static function export_csv() {
        if ( ! sellai_can_manage() ) wp_die( 'Unauthorized' );
        check_admin_referer( 'sellai_export_leads' );

        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}sellai_leads ORDER BY created_at DESC",
            ARRAY_A
        );

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=sellai-leads-' . gmdate( 'Y-m-d' ) . '.csv' );

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        fputcsv( $out, [ 'ID', 'Email', 'Name', 'Status', 'Context', 'Consent', 'Date' ] );
        foreach ( $rows as $row ) {
            fputcsv( $out, array_map( 'sellai_csv_cell', [
                $row['id'], $row['email'], $row['name'],
                $row['status'], $row['context'], $row['consent_at'] ?? '', $row['created_at'],
            ] ) );
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    // ---- Count by status (for badge) ----------------------------------------

    public static function count_new(): int {
        global $wpdb;
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sellai_leads WHERE status = 'new'"
        );
    }
}
