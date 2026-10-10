<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter
// Rationale: all DB queries in this admin class target plugin-specific tables only
// (sellai_chat_logs, sellai_leads, sellai_conversions, sellai_search_index).
// Table names are derived exclusively from $wpdb->prefix + hardcoded strings — no user input.
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Admin {

    public static function init() {
        add_action( 'admin_menu',            [ __CLASS__, 'add_menu' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
        add_action( 'admin_notices',         [ __CLASS__, 'maybe_redirect_on_activation' ] );
        add_action( 'admin_notices',         [ __CLASS__, 'render_api_error_notice' ] );
        add_action( 'admin_notices',         [ __CLASS__, 'render_upgrade_notice' ] );
        add_action( 'admin_notices',         [ __CLASS__, 'render_daily_limit_notice' ] );
        add_filter( 'plugin_action_links_' . plugin_basename( SELLAI_PLUGIN_FILE ), [ __CLASS__, 'action_links' ] );
        add_action( 'sellai_cleanup_old_logs', [ __CLASS__, 'cleanup_old_logs' ] );
        add_action( 'admin_init',            [ __CLASS__, 'handle_global_toggle' ] );
        add_action( 'admin_init',            [ __CLASS__, 'handle_notice_dismiss' ] );

        // Setup Wizard AJAX
        add_action( 'wp_ajax_sellai_wizard_save', [ __CLASS__, 'handle_wizard_save' ] );

        // v2.22.0 — Search engine admin AJAX
        add_action( 'wp_ajax_sellai_index_rebuild',       [ __CLASS__, 'handle_index_rebuild' ] );
        add_action( 'wp_ajax_sellai_index_status',        [ __CLASS__, 'handle_index_status' ] );
        add_action( 'wp_ajax_sellai_index_reconcile',     [ __CLASS__, 'handle_index_reconcile' ] );
        add_action( 'wp_ajax_sellai_index_clear_lock',    [ __CLASS__, 'handle_index_clear_lock' ] );
        add_action( 'wp_ajax_sellai_synonym_list',         [ __CLASS__, 'handle_synonym_list' ] );
        add_action( 'wp_ajax_sellai_synonym_save',         [ __CLASS__, 'handle_synonym_save' ] );
        add_action( 'wp_ajax_sellai_synonym_delete',       [ __CLASS__, 'handle_synonym_delete' ] );
        add_action( 'wp_ajax_sellai_debug_reports',  [ __CLASS__, 'handle_debug_reports' ] );

        // v3.0.0 — Search Maintenance panel AJAX
        add_action( 'wp_ajax_sellai_maintenance_clear_cache',       [ __CLASS__, 'handle_maintenance_clear_cache' ] );
        add_action( 'wp_ajax_sellai_maintenance_flush_runtime',      [ __CLASS__, 'handle_maintenance_flush_runtime' ] );
        add_action( 'wp_ajax_sellai_maintenance_toggle_debug',       [ __CLASS__, 'handle_maintenance_toggle_debug' ] );

        if ( ! wp_next_scheduled( 'sellai_cleanup_old_logs' ) ) {
            wp_schedule_event( time(), 'daily', 'sellai_cleanup_old_logs' );
        }
    }

    /* ── Setup Wizard ─────────────────────────────────────────── */

    public static function should_show_wizard() {
        // User explicitly skipped — mark as done and don't show
        if ( isset( $_GET['skip_wizard'] ) && $_GET['skip_wizard'] === '1'
            && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'sellai_skip_wizard' ) ) {
            update_option( 'sellai_setup_completed', 1 );
            return false;
        }
        // Show wizard when explicitly requested via URL
        if ( isset( $_GET['run_wizard'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['run_wizard'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return true;
        }
        // Show wizard on first run (setup not completed AND no API key)
        if ( ! get_option( 'sellai_setup_completed' ) && empty( SellAI_Options::get( 'openai_api_key' ) ) ) {
            return true;
        }
        return false;
    }

    public static function handle_wizard_save() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error( 'Unauthorized' );

        $step = (int) ( isset( $_POST['wizard_step'] ) ? sanitize_text_field( wp_unslash( $_POST['wizard_step'] ) ) : 0 );
        $data = isset( $_POST['wizard_data'] ) && is_array( $_POST['wizard_data'] )
            ? (array) wp_unslash( $_POST['wizard_data'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- array sanitized per-field in foreach below (sanitize_text_field, sanitize_hex_color, (int)…); flat pass would break nested suggested_questions array.
            : [];

        if ( ! is_array( $data ) ) {
            wp_send_json_error( 'Invalid data' );
        }

        $opts = (array) SellAI_Options::get();
        $allowed_keys = [
            'openai_api_key', 'openai_model',
            'chat_title', 'welcome_message', 'primary_color', 'button_position',
            'suggested_questions', 'auto_open', 'product_carousel', 'lead_capture_enabled',
            'industry_template', 'store_faq',
        ];

        $industry_allowlist = array_keys( SellAI_Options::industry_templates() );

        foreach ( $allowed_keys as $key ) {
            if ( ! array_key_exists( $key, $data ) ) continue;
            $val = $data[ $key ];
            if ( $key === 'openai_api_key' ) {
                // The field is never pre-filled with the stored key — empty means "keep".
                $new_key = trim( sanitize_text_field( $val ) );
                if ( $new_key !== '' ) {
                    $opts[ $key ] = $new_key;
                }
            } elseif ( $key === 'primary_color' ) {
                $opts[ $key ] = sanitize_hex_color( $val ) ?: '#7c3aed';
            } elseif ( $key === 'suggested_questions' ) {
                $opts[ $key ] = is_array( $val ) ? array_map( 'sanitize_text_field', $val ) : [];
            } elseif ( in_array( $key, [ 'auto_open', 'product_carousel', 'lead_capture_enabled' ], true ) ) {
                $opts[ $key ] = (int) $val;
            } elseif ( $key === 'industry_template' ) {
                $opts[ $key ] = in_array( $val, $industry_allowlist, true ) ? $val : '';
            } else {
                $opts[ $key ] = sanitize_text_field( $val );
            }
        }

        update_option( SellAI_Options::OPTION_KEY, $opts );

        // Mark setup as complete when finishing step 4
        if ( ! empty( $_POST['wizard_complete'] ) ) {
            update_option( 'sellai_setup_completed', 1 );
            // Also ensure chatbot is enabled
            $opts['global_enabled'] = 1;
            update_option( SellAI_Options::OPTION_KEY, $opts );
        }

        wp_send_json_success( [ 'step' => $step ] );
    }

    /* ── Quick enable/disable toggle ───────────────────────────── */
    public static function handle_global_toggle() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! isset( $_GET['action'] ) || sanitize_text_field( wp_unslash( $_GET['action'] ) ) !== 'sellai_toggle_global' ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! sellai_can_manage() ) return;
        if ( ! check_admin_referer( 'sellai_toggle_global' ) ) return;

        $state = (int) ( isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : 1 );
        $opts  = SellAI_Options::get();
        $opts['global_enabled'] = $state ? 1 : 0;
        update_option( SellAI_Options::OPTION_KEY, $opts );

        wp_safe_redirect( admin_url( 'admin.php?page=sellai-settings&toggled=1' ) );
        exit;
    }

    /* ── Admin menu ─────────────────────────────────────────────── */
    public static function add_menu() {
        // Switch locale for menu labels (admin_menu fires before page render)
        $admin_locale = SellAI_Options::get( 'admin_locale', '' );
        if ( $admin_locale === 'en' ) {
            unload_textdomain( 'sell-ai-chatbot-for-woocommerce' );
        } elseif ( $admin_locale !== '' && $admin_locale !== get_locale() && function_exists( 'switch_to_locale' ) ) {
            switch_to_locale( $admin_locale );
        }

        add_menu_page(
            'Sell.AI',
            'Sell.AI',
            sellai_capability(),
            'sellai-dashboard',
            [ __CLASS__, 'render_dashboard_page' ],
            'dashicons-format-chat',
            58
        );
        add_submenu_page( 'sellai-dashboard', __('Dashboard','sell-ai-chatbot-for-woocommerce'), __('Dashboard','sell-ai-chatbot-for-woocommerce'),      sellai_capability(), 'sellai-dashboard', [ __CLASS__, 'render_dashboard_page' ] );
        add_submenu_page( 'sellai-dashboard', __('Settings','sell-ai-chatbot-for-woocommerce'), __('Settings','sell-ai-chatbot-for-woocommerce'), sellai_capability(), 'sellai-settings',  [ __CLASS__, 'render_settings_page' ] );

        $new_leads   = SellAI_Leads::count_new();
        $data_label  = __('Analytics','sell-ai-chatbot-for-woocommerce') . ( $new_leads ? ' <span class="awaiting-mod">' . (int) $new_leads . '</span>' : '' );
        add_submenu_page( 'sellai-dashboard', __('Analytics','sell-ai-chatbot-for-woocommerce'), $data_label, sellai_capability(), 'sellai-data',   [ __CLASS__, 'render_data_page' ] );
        add_submenu_page( 'sellai-dashboard', __('Search & AI','sell-ai-chatbot-for-woocommerce'), __('Search & AI','sell-ai-chatbot-for-woocommerce'), sellai_capability(), 'sellai-search-ai', [ __CLASS__, 'render_search_ai_page' ] );
        add_submenu_page( 'sellai-dashboard', __('System','sell-ai-chatbot-for-woocommerce'), __('System','sell-ai-chatbot-for-woocommerce'),   sellai_capability(), 'sellai-system', [ __CLASS__, 'render_system_page' ] );

        // Legacy redirects — keep old URLs working (bookmarks, direct links)
        add_submenu_page( 'sellai-dashboard', '', '', sellai_capability(), 'sellai-logs',               [ __CLASS__, 'render_legacy_redirect' ] );
        add_submenu_page( 'sellai-dashboard', '', '', sellai_capability(), 'sellai-leads',              [ __CLASS__, 'render_legacy_redirect' ] );
        add_submenu_page( 'sellai-dashboard', '', '', sellai_capability(), 'sellai-analytics',          [ __CLASS__, 'render_legacy_redirect' ] );
        add_submenu_page( 'sellai-dashboard', '', '', sellai_capability(), 'sellai-enrichment',         [ __CLASS__, 'render_legacy_redirect' ] );
        add_submenu_page( 'sellai-dashboard', '', '', sellai_capability(), 'sellai-diagnostics',        [ __CLASS__, 'render_legacy_redirect' ] );
        add_submenu_page( 'sellai-dashboard', '', '', sellai_capability(), 'sellai-search-maintenance', [ __CLASS__, 'render_legacy_redirect' ] );

        // Remove legacy pages from the visible sidebar (keep handlers active for URL redirects)
        foreach ( [ 'sellai-logs', 'sellai-leads', 'sellai-analytics', 'sellai-enrichment', 'sellai-diagnostics', 'sellai-search-maintenance' ] as $_slug ) {
            remove_submenu_page( 'sellai-dashboard', $_slug );
        }

        // Extension point (F): Pro can register extra submenu pages (e.g. License).
        // Passes the plugin's top-level menu slug. No listeners by default.
        do_action( 'sellai_admin_menu', 'sellai-dashboard' );
    }

    public static function render_legacy_redirect() {
        $map = [
            'sellai-logs'               => admin_url( 'admin.php?page=sellai-data&tab=logs' ),
            'sellai-leads'              => admin_url( 'admin.php?page=sellai-data&tab=leads' ),
            'sellai-analytics'          => admin_url( 'admin.php?page=sellai-data&tab=analytics' ),
            'sellai-enrichment'         => admin_url( 'admin.php?page=sellai-search-ai&tab=index' ),
            'sellai-diagnostics'        => admin_url( 'admin.php?page=sellai-system&tab=diagnostics' ),
            'sellai-search-maintenance' => admin_url( 'admin.php?page=sellai-search-ai&tab=index' ),
        ];
        $page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $map[ $page ] ) ) {
            wp_safe_redirect( $map[ $page ] );
            exit;
        }
    }

    /* ── Asset enqueue ──────────────────────────────────────────── */
    public static function enqueue_assets( $hook ) {
        if ( strpos( $hook, 'sellai' ) === false ) return;

        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_script( 'wp-color-picker' );
        wp_enqueue_media();
        wp_enqueue_style(  'sellai-admin', SELLAI_PLUGIN_URL . 'admin/css/admin.css', [], SELLAI_VERSION );
        wp_enqueue_script( 'sellai-chartjs', SELLAI_PLUGIN_URL . 'admin/js/chart.min.js', [], '4.4.9', true );
        wp_enqueue_script( 'sellai-admin', SELLAI_PLUGIN_URL . 'admin/js/admin.js', [ 'jquery', 'wp-color-picker' ], SELLAI_VERSION, true );
        wp_enqueue_script( 'sellai-setup-wizard', SELLAI_PLUGIN_URL . 'admin/js/setup-wizard.js', [ 'jquery' ], SELLAI_VERSION, true );
        $localize_data = [
            'nonce'   => wp_create_nonce( 'sellai_admin_nonce' ),
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'i18n'    => SellAI_I18n::get_admin_all(),
        ];
        wp_localize_script( 'sellai-admin', 'SellAI_Admin', $localize_data );
        wp_localize_script( 'sellai-setup-wizard', 'SellAI_Admin', $localize_data );

        // Page-specific scripts
        if ( strpos( $hook, 'sellai-settings' ) !== false ) {
            wp_enqueue_script( 'sellai-settings', SELLAI_PLUGIN_URL . 'admin/js/sellai-settings.js', [ 'sellai-admin' ], SELLAI_VERSION, true );
        }
        if ( strpos( $hook, 'sellai-system' ) !== false || strpos( $hook, 'sellai-search-ai' ) !== false ) {
            wp_enqueue_script( 'sellai-system', SELLAI_PLUGIN_URL . 'admin/js/sellai-system.js', [ 'sellai-admin' ], SELLAI_VERSION, true );
        }
        if ( strpos( $hook, 'sellai-data' ) !== false ) {
            wp_enqueue_script( 'sellai-data', SELLAI_PLUGIN_URL . 'admin/js/sellai-data.js', [ 'sellai-admin' ], SELLAI_VERSION, true );
        }
    }


    /* ══════════════════════════════════════════ PAGE RENDERERS ══ */

    public static function render_dashboard_page() {
        // Show setup wizard when appropriate
        if ( self::should_show_wizard() ) {
            $opts = array_merge( SellAI_Options::defaults(), (array) SellAI_Options::get() );
            include SELLAI_PLUGIN_DIR . 'admin/views/setup-wizard.php';
            return;
        }

        global $wpdb;
        $logs_t  = $wpdb->prefix . 'sellai_chat_logs';
        $leads_t = $wpdb->prefix . 'sellai_leads';
        $conv_t  = $wpdb->prefix . 'sellai_conversions';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are $wpdb->prefix constants, no user input.
        $today_stats = [
            'conversations' => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM `{$logs_t}` WHERE DATE(created_at)=CURDATE()" ),
            'messages'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$logs_t}` WHERE DATE(created_at)=CURDATE() AND role='user'" ),
            'leads'         => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$leads_t}` WHERE DATE(created_at)=CURDATE()" ),
            'revenue'       => (float) $wpdb->get_var( "SELECT COALESCE(SUM(order_value),0) FROM `{$conv_t}` WHERE event_type='order_placed' AND DATE(created_at)=CURDATE()" ),
        ];

        $last_log    = $wpdb->get_var( "SELECT MAX(created_at) FROM `{$logs_t}`" );
        $recent_logs = $wpdb->get_results(
            "SELECT session_id, MIN(created_at) as started,
                    (SELECT message FROM `{$logs_t}` l2 WHERE l2.session_id = l1.session_id AND l2.role='user' ORDER BY l2.id ASC LIMIT 1) as first_message,
                    COUNT(*) as msg_count
             FROM `{$logs_t}` l1 GROUP BY session_id ORDER BY started DESC LIMIT 5"
        );
        $recent_leads = $wpdb->get_results( "SELECT * FROM `{$leads_t}` ORDER BY created_at DESC LIMIT 5" );
        $health = [
            'api_key_set'     => ! empty( SellAI_Options::get( 'openai_api_key' ) ),
            'chatbot_enabled' => (bool) SellAI_Options::get( 'global_enabled', 1 ),
            'last_log_date'   => $last_log,
        ];

        include SELLAI_PLUGIN_DIR . 'admin/views/dashboard.php';
    }

    public static function render_settings_page() {
        $opts       = array_merge( SellAI_Options::defaults(), (array) SellAI_Options::get() );
        $valid_tabs = [ 'api', 'design', 'advanced' ];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switcher, no data mutation.
        $raw_tab    = sanitize_text_field( wp_unslash( $_GET['tab'] ?? '' ) );
        $tab        = in_array( $raw_tab, $valid_tabs, true ) ? $raw_tab : 'api';
        include SELLAI_PLUGIN_DIR . 'admin/views/settings.php';
    }

    public static function render_enrichment_page() {
        wp_safe_redirect( admin_url( 'admin.php?page=sellai-system' ) );
        exit;
    }

    public static function render_logs_page() {
        global $wpdb;
        $per_page = 50;
        $page     = max( 1, (int) ( isset( $_GET['paged'] ) ? sanitize_text_field( wp_unslash( $_GET['paged'] ) ) : 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $table    = esc_sql( $wpdb->prefix . 'sellai_chat_logs' );

        // Filters
        $role_filter = sanitize_text_field( wp_unslash( $_GET['role'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $date_from   = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $date_to     = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $search      = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        // Build WHERE from individually-prepared fragments so no dynamic SQL reaches prepare().
        $conditions = [];
        if ( $role_filter && in_array( $role_filter, [ 'user', 'assistant' ], true ) ) {
            $conditions[] = $wpdb->prepare( 'role = %s', $role_filter );
        }
        if ( $date_from ) {
            $conditions[] = $wpdb->prepare( 'DATE(created_at) >= %s', $date_from );
        }
        if ( $date_to ) {
            $conditions[] = $wpdb->prepare( 'DATE(created_at) <= %s', $date_to );
        }
        if ( $search ) {
            $conditions[] = $wpdb->prepare( 'message LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' );
        }

        $where_sql = $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` {$where_sql}" );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $logs  = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT * FROM `{$table}` {$where_sql} ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $per_page,
            ( $page - 1 ) * $per_page
        ) );

        $filters = compact( 'role_filter', 'date_from', 'date_to', 'search' );
        include SELLAI_PLUGIN_DIR . 'admin/views/logs.php';
    }

    public static function render_analytics_page() {
        wp_safe_redirect( admin_url( 'admin.php?page=sellai-data&tab=analytics' ) );
        exit;
    }

    /* ── Dane: Analytics + Logs + Leads ─────────────────────────── */
    public static function render_data_page() {
        $valid = [ 'logs', 'leads' ];
        $tab   = in_array( sanitize_text_field( wp_unslash( $_GET['tab'] ?? '' ) ), $valid, true ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'logs'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        global $wpdb;

        if ( $tab === 'logs' ) {
            $per_page    = 50;
            $page        = max( 1, (int) ( isset( $_GET['paged'] ) ? sanitize_text_field( wp_unslash( $_GET['paged'] ) ) : 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $table       = esc_sql( $wpdb->prefix . 'sellai_chat_logs' );
            $conv_table  = esc_sql( $wpdb->prefix . 'sellai_conversions' );
            $role_filter = sanitize_text_field( wp_unslash( $_GET['role'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $date_from   = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $date_to     = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $search      = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $conditions2 = [];
            if ( $role_filter && in_array( $role_filter, [ 'user', 'assistant' ], true ) ) {
                $conditions2[] = $wpdb->prepare( 'role = %s', $role_filter );
            }
            if ( $date_from ) {
                $conditions2[] = $wpdb->prepare( 'DATE(created_at) >= %s', $date_from );
            }
            if ( $date_to ) {
                $conditions2[] = $wpdb->prepare( 'DATE(created_at) <= %s', $date_to );
            }
            if ( $search ) {
                $conditions2[] = $wpdb->prepare( 'message LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' );
            }
            $where_sql2 = $conditions2 ? 'WHERE ' . implode( ' AND ', $conditions2 ) : '';

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` {$where_sql2}" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $logs  = $wpdb->get_results( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM `{$table}` {$where_sql2} ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $per_page,
                ( $page - 1 ) * $per_page
            ) );
            $filters = compact( 'role_filter', 'date_from', 'date_to', 'search' );
            // Build session → product_ids map from conversions table
            $session_product_ids = [];
            if ( ! empty( $logs ) ) {
                $session_ids = array_unique( array_column( $logs, 'session_id' ) );
                $placeholders = implode( ',', array_fill( 0, count( $session_ids ), '%s' ) );
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
                $conv_rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT DISTINCT session_id, product_id FROM {$conv_table} WHERE session_id IN ({$placeholders}) AND product_id > 0",
                        ...$session_ids
                    )
                );
                foreach ( $conv_rows as $cr ) {
                    $session_product_ids[ $cr->session_id ][] = (int) $cr->product_id;
                }
            }
        }

        if ( $tab === 'leads' ) {
            $per_page = 50;
            $page     = max( 1, (int) ( isset( $_GET['paged'] ) ? sanitize_text_field( wp_unslash( $_GET['paged'] ) ) : 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $table    = esc_sql( $wpdb->prefix . 'sellai_leads' );
            $total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $leads    = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d", $per_page, ($page-1)*$per_page ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        // Total sessions — used by the analytics upgrade banner regardless of active tab.
        $logs_t_all = $wpdb->prefix . 'sellai_chat_logs'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $total_sessions = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM `{$logs_t_all}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        include SELLAI_PLUGIN_DIR . 'admin/views/data.php';
    }

    /* ── System: Tools + Diagnostics ────────────────────────────── */
    public static function render_system_page() {
        // Extension point: Pro can register extra System tabs (e.g. 'license').
        // No listeners by default = only the built-in 'diagnostics' tab exists.
        $tabs  = apply_filters( 'sellai_system_tabs', [ 'diagnostics' => __( 'Diagnostics', 'sell-ai-chatbot-for-woocommerce' ) ] );
        $valid = array_keys( $tabs );
        $tab   = in_array( sanitize_text_field( wp_unslash( $_GET['tab'] ?? '' ) ), $valid, true ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'diagnostics'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        global $wpdb;

        $table_stats = [];
        // Extension point (I): Pro can register extra managed tables (e.g. sellai_embeddings).
        // No listeners by default = the current table list is used unchanged.
        $managed_tables = apply_filters( 'sellai_managed_tables', [ 'sellai_chat_logs','sellai_conversions','sellai_leads','sellai_search_index','sellai_knowledge_base' ] );
        foreach ( $managed_tables as $tbl ) {
            $full   = $wpdb->prefix . $tbl;
            $exists = (bool) $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $full ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $table_stats[ $tbl ] = $exists ? [
                'exists'   => true,
                'rows'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$full}`" ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                'size_mb'  => $wpdb->get_var( $wpdb->prepare( "SELECT ROUND((data_length+index_length)/1024/1024,2) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=%s", $full ) ) ?: '< 0.01', // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            ] : [ 'exists' => false, 'rows' => 0, 'size_mb' => 0 ];
        }

        $diag = [
            'php_version'     => PHP_VERSION,
            'wp_version'      => get_bloginfo( 'version' ),
            'wc_version'      => defined( 'WC_VERSION' ) ? WC_VERSION : '—',
            'plugin_version'  => SELLAI_VERSION,
            'api_key_set'     => ! empty( SellAI_Options::get( 'openai_api_key' ) ),
            'chatbot_enabled' => (bool) SellAI_Options::get( 'global_enabled', 1 ),
            'model'           => SellAI_Options::get( 'openai_model', 'gpt-5' ),
            'tables'          => $table_stats,
            'cron_cleanup'    => wp_next_scheduled( 'sellai_cleanup_old_logs' ),
            'memory_limit'    => WP_MEMORY_LIMIT,
            'max_exec_time'   => ini_get( 'max_execution_time' ),
            'upload_max'      => size_format( wp_max_upload_size() ),
        ];

        include SELLAI_PLUGIN_DIR . 'admin/views/system.php';
    }

    /**
     * "Search & AI" page — consolidates the search index, synonym manager
     * (built-in), and Pro's semantic search (RAG) + AI enrichment tools
     * (via the sellai_search_ai_tabs / sellai_search_ai_render_tab
     * extension points) in one place.
     */
    public static function render_search_ai_page() {
        // Extension point: Pro can register extra tabs (e.g. 'rag', 'enrichment').
        // No listeners by default = only the built-in tabs exist.
        $tabs  = apply_filters( 'sellai_search_ai_tabs', [
            'index'    => __( 'Search Index', 'sell-ai-chatbot-for-woocommerce' ),
            'synonyms' => __( 'Synonyms', 'sell-ai-chatbot-for-woocommerce' ),
        ] );
        $valid = array_keys( $tabs );
        $tab   = in_array( sanitize_text_field( wp_unslash( $_GET['tab'] ?? '' ) ), $valid, true ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'index'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        include SELLAI_PLUGIN_DIR . 'admin/views/search-ai.php';
    }

    public static function render_leads_page() {
        global $wpdb;
        $per_page = 50;
        $page     = max( 1, (int) ( isset( $_GET['paged'] ) ? sanitize_text_field( wp_unslash( $_GET['paged'] ) ) : 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $table    = esc_sql( $wpdb->prefix . 'sellai_leads' );
        $total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $leads    = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $per_page, ( $page - 1 ) * $per_page
        ) );
        include SELLAI_PLUGIN_DIR . 'admin/views/leads.php';
    }

    public static function render_diagnostics_page() {
        global $wpdb;

        $table_stats = [];
        // Extension point (I): Pro can register extra managed tables (e.g. sellai_embeddings).
        // No listeners by default = the current table list is used unchanged.
        $managed_tables = apply_filters( 'sellai_managed_tables', [ 'sellai_chat_logs', 'sellai_conversions', 'sellai_leads' ] );
        foreach ( $managed_tables as $tbl ) {
            $full = $wpdb->prefix . $tbl;
            $exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $full ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $exists ) {
                $count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$full}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $size  = $wpdb->get_var( $wpdb->prepare( "SELECT ROUND((data_length + index_length) / 1024 / 1024, 2) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s", $full ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $table_stats[ $tbl ] = [ 'exists' => true, 'rows' => $count, 'size_mb' => $size ?: '< 0.01' ];
            } else {
                $table_stats[ $tbl ] = [ 'exists' => false, 'rows' => 0, 'size_mb' => 0 ];
            }
        }

        $cleanup_next = wp_next_scheduled( 'sellai_cleanup_old_logs' );

        $diag = [
            'php_version'    => PHP_VERSION,
            'wp_version'     => get_bloginfo( 'version' ),
            'wc_version'     => defined( 'WC_VERSION' ) ? WC_VERSION : null,
            'plugin_version' => SELLAI_VERSION,
            'api_key_set'    => ! empty( SellAI_Options::get( 'openai_api_key' ) ),
            'chatbot_enabled'=> (bool) SellAI_Options::get( 'global_enabled', 1 ),
            'logging_enabled'=> (bool) SellAI_Options::get( 'enable_logging', 1 ),
            'model'          => SellAI_Options::get( 'openai_model', 'gpt-5' ),
            'log_retention'  => (int) SellAI_Options::get( 'log_retention_days', 30 ),
            'tables'         => $table_stats,
            'cron_cleanup'   => $cleanup_next ? date_i18n( 'Y-m-d H:i', $cleanup_next ) : null,
            'memory_limit'      => WP_MEMORY_LIMIT,
            'max_exec_time'     => ini_get( 'max_execution_time' ),
            'upload_max'        => size_format( wp_max_upload_size() ),
            // Keys expected by diagnostics.php view
            'nonce'             => wp_create_nonce( 'sellai_admin_nonce' ),
            'model_name'        => SellAI_Options::get( 'openai_model', 'gpt-5' ),
            'db_tables'         => array_map( function( $t ) {
                return [ 'exists' => $t['exists'], 'rows' => $t['rows'], 'size' => $t['size_mb'] . ' MB' ];
            }, $table_stats ),
            'cron_jobs'         => [
                'sellai_cleanup_old_logs' => [ 'scheduled' => (bool) $cleanup_next, 'next_run' => $cleanup_next ? date_i18n( 'Y-m-d H:i', $cleanup_next ) : null ],
            ],
            'php_execution_time'=> ini_get( 'max_execution_time' ),
            'upload_max_size'   => size_format( wp_max_upload_size() ),
            'memory_limit_val'  => WP_MEMORY_LIMIT,
        ];
        include SELLAI_PLUGIN_DIR . 'admin/views/diagnostics.php';
    }

    /* ── Plugin row action links ────────────────────────────────── */
    public static function action_links( $links ) {
        array_unshift( $links, '<a href="' . admin_url( 'admin.php?page=sellai-settings' ) . '">' . __( 'Settings', 'sell-ai-chatbot-for-woocommerce' ) . '</a>' );
        $links[] = '<a href="https://trysellai.com/?utm_source=plugin-list&utm_medium=upgrade-link&utm_campaign=free" target="_blank" rel="noopener" style="color:#d4855e;font-weight:600;">' . __( 'Upgrade to Pro →', 'sell-ai-chatbot-for-woocommerce' ) . '</a>';
        return $links;
    }

    /**
     * Show the most recent OpenAI error (last 24 h) on the plugin's own screens.
     * Visitors only ever see a generic message; the details are kept for the admin.
     */
    public static function render_api_error_notice() {
        if ( ! self::is_plugin_screen() ) return;

        $error = get_option( SellAI_OpenAI::LAST_ERROR_OPTION );
        if ( ! is_array( $error ) || empty( $error['time'] ) || time() - (int) $error['time'] > DAY_IN_SECONDS ) return;

        printf(
            '<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><p><code>%3$s</code></p></div>',
            esc_html__( 'Sell.AI: the last request to OpenAI failed.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: 1: date and time of the error, 2: HTTP status code (0 = connection error) */
            esc_html( sprintf( __( 'Time: %1$s, HTTP status: %2$d. Visitors saw a generic error message. Use "Test" on the API settings tab to verify the key.', 'sell-ai-chatbot-for-woocommerce' ), wp_date( 'Y-m-d H:i', (int) $error['time'] ), (int) ( $error['status'] ?? 0 ) ) ),
            esc_html( (string) ( $error['message'] ?? '' ) )
        );
    }

    /** Whether the current admin screen is one of the plugin's own pages (and the user may manage it). */
    private static function is_plugin_screen(): bool {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        return $screen && strpos( (string) $screen->id, 'sellai' ) !== false && sellai_can_manage();
    }

    /** Nonce-protected "Dismiss" link for one of the plugin's notices. */
    private static function notice_dismiss_url( string $notice ): string {
        return wp_nonce_url( add_query_arg( 'sellai_dismiss_notice', $notice ), 'sellai_dismiss_notice_' . $notice );
    }

    /**
     * One-time notice for sites upgraded to 1.4.6: their previous behaviour was
     * kept (no rate limits / daily cap / automatic deletion), the admin is told
     * about the new settings. Each line only while it still applies.
     */
    public static function render_upgrade_notice() {
        if ( ! self::is_plugin_screen() || ! get_option( SellAI_Options::UPGRADE_146_NOTICE_OPTION ) ) return;

        $items = SellAI_Options::upgrade_notice_items();
        if ( ! $items ) {
            delete_option( SellAI_Options::UPGRADE_146_NOTICE_OPTION );
            return;
        }

        $keys = [
            'rate_limits' => 'notice_146_rate_limits',
            'daily_cap'   => 'notice_146_daily_cap',
            'retention'   => 'notice_146_retention',
        ];
        echo '<div class="notice notice-info"><p><strong>' . esc_html( SellAI_I18n::get_admin( 'notice_146_title' ) ) . '</strong> '
            . esc_html( SellAI_I18n::get_admin( 'notice_146_intro' ) ) . '</p><ul style="list-style:disc;margin-left:20px;">';
        foreach ( $items as $item ) {
            echo '<li>' . esc_html( SellAI_I18n::get_admin( $keys[ $item ] ) ) . '</li>';
        }
        echo '</ul><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=sellai-settings&tab=advanced' ) ) . '">'
            . esc_html( SellAI_I18n::get_admin( 'notice_review_settings' ) ) . '</a> <a class="button" href="' . esc_url( self::notice_dismiss_url( 'upgrade_146' ) ) . '">'
            . esc_html( SellAI_I18n::get_admin( 'notice_dismiss' ) ) . '</a></p></div>';
    }

    /**
     * Notice shown after the site-wide daily request limit paused the chat.
     */
    public static function render_daily_limit_notice() {
        if ( ! self::is_plugin_screen() ) return;

        $hit = get_option( SellAI_Ajax::DAILY_LIMIT_HIT_OPTION );
        if ( ! is_array( $hit ) || empty( $hit['date'] ) || ! empty( $hit['dismissed'] ) ) return;

        printf(
            '<div class="notice notice-warning"><p>%1$s</p><p><a class="button button-primary" href="%2$s">%3$s</a> <a class="button" href="%4$s">%5$s</a></p></div>',
            esc_html( sprintf( SellAI_I18n::get_admin( 'notice_daily_cap_hit' ), (string) $hit['date'], (int) ( $hit['count'] ?? 0 ) ) ),
            esc_url( admin_url( 'admin.php?page=sellai-settings&tab=advanced' ) ),
            esc_html( SellAI_I18n::get_admin( 'notice_review_settings' ) ),
            esc_url( self::notice_dismiss_url( 'daily_limit' ) ),
            esc_html( SellAI_I18n::get_admin( 'notice_dismiss' ) )
        );
    }

    /**
     * Handle the "Dismiss" links of the plugin's notices.
     */
    public static function handle_notice_dismiss() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below.
        $notice = isset( $_GET['sellai_dismiss_notice'] ) ? sanitize_key( wp_unslash( $_GET['sellai_dismiss_notice'] ) ) : '';
        if ( ! in_array( $notice, [ 'upgrade_146', 'daily_limit' ], true ) || ! sellai_can_manage() ) return;
        check_admin_referer( 'sellai_dismiss_notice_' . $notice );

        if ( $notice === 'upgrade_146' ) {
            delete_option( SellAI_Options::UPGRADE_146_NOTICE_OPTION );
        } else {
            // Keep the record so the same day is not reported again; a new day shows a new notice.
            $hit = get_option( SellAI_Ajax::DAILY_LIMIT_HIT_OPTION );
            if ( is_array( $hit ) ) {
                $hit['dismissed'] = 1;
                update_option( SellAI_Ajax::DAILY_LIMIT_HIT_OPTION, $hit, false );
            }
        }
        wp_safe_redirect( remove_query_arg( [ 'sellai_dismiss_notice', '_wpnonce' ] ) );
        exit;
    }

    /* ── Activation redirect ────────────────────────────────────── */
    public static function maybe_redirect_on_activation() {
        if ( get_option( 'sellai_do_activation_redirect' ) ) {
            delete_option( 'sellai_do_activation_redirect' );
            if ( ! is_multisite() ) {
                wp_safe_redirect( admin_url( 'admin.php?page=sellai-dashboard&welcome=1' ) );
                exit;
            }
        }
    }

    /* ══════════════════════════════ v2.22.0 SEARCH ENGINE AJAX ══ */

    public static function handle_index_rebuild() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error( [ 'message' => 'Unauthorized.' ] );

        if ( ! class_exists( 'SellAI_Search_Indexer' ) ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get_admin( 'search_indexer_na' ) ] );
        }

        try {
            $started = SellAI_Search_Indexer::build_full_index();
            $stats   = SellAI_Search_Indexer::get_health_stats();
        } catch ( \Throwable $e ) {
            wp_send_json_error( [ 'message' => 'Error: ' . $e->getMessage() ] );
        }
        if ( ! $started ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get_admin( 'reindex_running' ), 'stats' => $stats ] );
        }
        wp_send_json_success( [ 'message' => SellAI_I18n::get_admin( 'reindex_bg_started' ), 'stats' => $stats ?? [] ] );
    }

    public static function handle_index_status() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error( [ 'message' => 'Unauthorized.' ] );

        if ( ! class_exists( 'SellAI_Search_Indexer' ) ) {
            wp_send_json_error( [ 'message' => 'Indekser wyszukiwania niedostępny.' ] );
        }

        wp_send_json_success( SellAI_Search_Indexer::get_health_stats() );
    }

    public static function handle_index_reconcile() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error( [ 'message' => 'Unauthorized.' ] );

        if ( ! class_exists( 'SellAI_Search_Indexer' ) ) {
            wp_send_json_error( [ 'message' => 'Indekser wyszukiwania niedostępny.' ] );
        }

        SellAI_Search_Indexer::reconcile();
        $stats = SellAI_Search_Indexer::get_health_stats();
        wp_send_json_success( [ 'message' => SellAI_I18n::get_admin( 'index_sync_done' ), 'stats' => $stats ] );
    }

    public static function handle_index_clear_lock() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error( [ 'message' => 'Unauthorized.' ] );

        delete_transient( 'sellai_token_index_running' );
        wp_send_json_success( [ 'message' => SellAI_I18n::get_admin( 'lock_cleared' ) ] );
    }

    public static function handle_synonym_list() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error( [ 'message' => 'Unauthorized.' ] );

        if ( ! class_exists( 'SellAI_Knowledge_Base' ) ) {
            wp_send_json_success( [ 'items' => [] ] );
        }

        wp_send_json_success( [ 'items' => SellAI_Knowledge_Base::get_all_synonym_pairs() ] );
    }

    public static function handle_synonym_save() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error( [ 'message' => 'Unauthorized.' ] );

        if ( ! class_exists( 'SellAI_Knowledge_Base' ) ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get_admin( 'no_kb' ) ] );
        }

        $term    = sanitize_text_field( wp_unslash( $_POST['term']    ?? '' ) );
        $related = sanitize_text_field( wp_unslash( $_POST['related'] ?? '' ) );
        $lang    = sanitize_text_field( wp_unslash( $_POST['lang']    ?? '' ) );
        $id      = intval( $_POST['id'] ?? 0 );

        if ( empty( $term ) || empty( $related ) ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get_admin( 'term_required' ) ] );
        }

        SellAI_Knowledge_Base::upsert( 'synonym_pair', $term, $related, $lang, 'admin', 1.0, $id ?: null );
        SellAI_Synonym_Engine::clear_cache();
        wp_send_json_success( [ 'message' => SellAI_I18n::get_admin( 'synonym_saved' ) ] );
    }

    public static function handle_synonym_delete() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error( [ 'message' => 'Unauthorized.' ] );

        if ( ! class_exists( 'SellAI_Knowledge_Base' ) ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get_admin( 'no_kb' ) ] );
        }

        $id = intval( $_POST['id'] ?? 0 );
        if ( ! $id ) wp_send_json_error( [ 'message' => SellAI_I18n::get_admin( 'no_id' ) ] );

        SellAI_Knowledge_Base::delete( $id );
        SellAI_Synonym_Engine::clear_cache();
        wp_send_json_success( [ 'message' => SellAI_I18n::get_admin( 'synonym_deleted' ) ] );
    }

    public static function handle_debug_reports() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error( [ 'message' => 'Unauthorized.' ] );

        if ( ! class_exists( 'SellAI_Search_Debugger' ) || ! SellAI_Search_Debugger::is_active() ) {
            wp_send_json_success( [ 'reports' => [], 'debug_enabled' => false ] );
        }

        $history   = SellAI_Search_Debugger::get_history();
        $reports   = [];
        foreach ( array_slice( $history, 0, 10 ) as $entry ) {
            $report = SellAI_Search_Debugger::get_report( $entry['id'] );
            if ( $report ) {
                $reports[] = $report;
            }
        }
        wp_send_json_success( [ 'reports' => $reports, 'debug_enabled' => true ] );
    }

    /* ══════════════════════════════ v3.0.0 SEARCH MAINTENANCE ══ */

    public static function render_search_maintenance_page() {
        global $wpdb;

        $debug_enabled = ! empty( get_option( 'sellai_settings', [] )['search_debug'] );

        // Search index health
        $index_stats = class_exists( 'SellAI_Search_Indexer' )
            ? SellAI_Search_Indexer::get_health_stats()
            : [];

        // Embeddings stats
        $emb_stats = class_exists( 'SellAI_Embeddings' )
            ? SellAI_Embeddings::get_stats()
            : [ 'indexed' => 0, 'total' => 0 ];

        // Transient count (search-related)
        $transient_count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            "SELECT COUNT(*) FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_sellai_%'
               OR  option_name LIKE '_transient_timeout_sellai_%'"
        );

        // Recent debug history
        $debug_history = class_exists( 'SellAI_Search_Debugger' )
            ? SellAI_Search_Debugger::get_history()
            : [];

        include SELLAI_PLUGIN_DIR . 'admin/views/search-maintenance.php';
    }

    /**
     * Clear all search-related transients and runtime caches.
     */
    public static function handle_maintenance_clear_cache() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get_admin( 'no_permission' ) ] );
        }

        global $wpdb;
        // Delete all wooaic transients
        $deleted = $wpdb->query( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            "DELETE FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_sellai_%'
                OR option_name LIKE '_transient_timeout_sellai_%'"
        );

        // Reset in-memory caches
        if ( class_exists( 'SellAI_Result_Ranker' ) )   SellAI_Result_Ranker::reset_cache();
        if ( class_exists( 'SellAI_Synonym_Engine' ) )   SellAI_Synonym_Engine::clear_cache();
        if ( class_exists( 'SellAI_Query_Analyzer' ) )   SellAI_Query_Analyzer::clear_cache();

        wp_send_json_success( [
            'message' => sprintf( SellAI_I18n::get_admin( 'cache_cleared' ), (int) $deleted ),
        ] );
    }

    /**
     * Flush all static runtime caches across plugin classes.
     */
    public static function handle_maintenance_flush_runtime() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get_admin( 'no_permission' ) ] );
        }

        $flushed = [];

        if ( class_exists( 'SellAI_Result_Ranker' ) ) {
            SellAI_Result_Ranker::reset_cache();
            $flushed[] = 'Result Ranker';
        }
        if ( class_exists( 'SellAI_Synonym_Engine' ) ) {
            SellAI_Synonym_Engine::clear_cache();
            $flushed[] = 'Synonym Engine';
        }
        if ( class_exists( 'SellAI_Query_Analyzer' ) ) {
            SellAI_Query_Analyzer::clear_cache();
            $flushed[] = 'Query Analyzer';
        }

        wp_send_json_success( [
            'message' => sprintf( SellAI_I18n::get_admin( 'runtime_flushed' ), $flushed ? implode( ', ', $flushed ) : '—' ),
        ] );
    }

    /**
     * Toggle search debug mode on/off.
     */
    public static function handle_maintenance_toggle_debug() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get_admin( 'no_permission' ) ] );
        }

        $settings = get_option( 'sellai_settings', [] );
        $new_state = ! empty( $settings['search_debug'] ) ? 0 : 1;
        $settings['search_debug'] = $new_state;
        update_option( 'sellai_settings', $settings );

        wp_send_json_success( [
            'message'   => SellAI_I18n::get_admin( $new_state ? 'debug_mode_on' : 'debug_mode_off' ),
            'new_state' => $new_state,
        ] );
    }

    /* ── Cleanup cron ───────────────────────────────────────────── */
    public static function cleanup_old_logs() {
        $days = (int) SellAI_Options::get( 'log_retention_days', 30 );
        if ( $days < 1 ) return;
        global $wpdb;
        $wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            "DELETE FROM {$wpdb->prefix}sellai_chat_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
            $days
        ) );
    }
}
