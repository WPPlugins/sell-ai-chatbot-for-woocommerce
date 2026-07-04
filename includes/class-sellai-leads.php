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

    public static function init() {
        add_action( 'wp_ajax_sellai_save_lead',        [ __CLASS__, 'handle_save' ] );
        add_action( 'wp_ajax_nopriv_sellai_save_lead', [ __CLASS__, 'handle_save' ] );

        add_action( 'wp_ajax_sellai_export_leads', [ __CLASS__, 'export_csv' ] );
        add_action( 'wp_ajax_sellai_update_lead_status', [ __CLASS__, 'handle_status_update' ] );
    }

    // ---- Save lead -----------------------------------------------------------

    public static function handle_save() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );

        if ( ! SellAI_Options::get( 'lead_capture_enabled', 0 ) ) {
            wp_send_json_error( [ 'message' => __( 'Lead capture is disabled.', 'sell-ai-chatbot-for-woocommerce' ) ] );
        }

        $email      = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        $name       = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
        $context    = sanitize_textarea_field( wp_unslash( $_POST['context'] ?? '' ) );
        $session_id = SellAI_Session::get_session_id();

        if ( ! is_email( $email ) ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'lead_invalid_email' ) ] );
        }

        global $wpdb;

        // Upsert – if email exists, update context
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$wpdb->prefix}sellai_leads` WHERE email = %s", $email ) );

        if ( $existing ) {
            $wpdb->update(
                $wpdb->prefix . 'sellai_leads',
                [ 'context' => $context, 'session_id' => $session_id ],
                [ 'id' => $existing ],
                [ '%s', '%s' ],
                [ '%d' ]
            );
        } else {
            $wpdb->insert( $wpdb->prefix . 'sellai_leads', [
                'email'      => $email,
                'name'       => $name,
                'session_id' => $session_id,
                'context'    => $context,
                'status'     => 'new',
                'created_at' => current_time( 'mysql' ),
            ], [ '%s', '%s', '%s', '%s', '%s', '%s' ] );

            // Notify store owner
            if ( SellAI_Options::get( 'lead_notify_admin', 1 ) ) {
                self::notify_admin( $email, $name, $context );
            }
        }

        // Add lead to newsletter/CRM if Mailchimp tag is set (hook for extensions)
        do_action( 'sellai_lead_captured', $email, $name, $context, $session_id );

        wp_send_json_success( [ 'message' => SellAI_I18n::get( 'lead_success' ) ] );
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
        fputcsv( $out, [ 'ID', 'Email', 'Name', 'Status', 'Context', 'Date' ] );
        foreach ( $rows as $row ) {
            fputcsv( $out, [
                $row['id'], $row['email'], $row['name'],
                $row['status'], $row['context'], $row['created_at'],
            ] );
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
