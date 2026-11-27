<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter
// Rationale: all DB queries in this admin class target plugin-specific tables only
// (sellai_chat_logs, sellai_leads, sellai_conversions, sellai_search_index).
// Table names are derived exclusively from $wpdb->prefix + hardcoded strings — no user input.
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Admin {

    public static function init() {
        add_action( 'admin_menu',            [ __CLASS__, 'add_menu' ] );
        add_action( 'admin_head',            [ __CLASS__, 'hide_submenus' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
        add_action( 'admin_notices',         [ __CLASS__, 'maybe_redirect_on_activation' ] );
        add_action( 'admin_notices',         [ __CLASS__, 'render_api_error_notice' ] );
        add_action( 'admin_notices',         [ __CLASS__, 'render_upgrade_notice' ] );
        add_action( 'admin_notices',         [ __CLASS__, 'render_daily_limit_notice' ] );
        add_filter( 'plugin_action_links_' . plugin_basename( SELLAI_PLUGIN_FILE ), [ __CLASS__, 'action_links' ] );
        add_action( 'sellai_cleanup_old_logs', [ __CLASS__, 'cleanup_old_logs' ] );
        add_action( 'admin_init',            [ __CLASS__, 'handle_global_toggle' ] );
        add_action( 'admin_init',            [ __CLASS__, 'maybe_legacy_redirect' ] );
        add_filter( 'parent_file',           [ __CLASS__, 'parent_file' ] );
        add_filter( 'submenu_file',          [ __CLASS__, 'submenu_file' ], 10, 2 );
        add_action( 'admin_init',            [ __CLASS__, 'handle_notice_dismiss' ] );
        add_action( 'admin_post_sellai_use_neutral_prompt', [ __CLASS__, 'handle_use_neutral_prompt' ] );

        // Setup Wizard AJAX
        add_action( 'wp_ajax_sellai_wizard_save', [ __CLASS__, 'handle_wizard_save' ] );

        // v2.22.0 — Search engine admin AJAX
        add_action( 'wp_ajax_sellai_index_rebuild',       [ __CLASS__, 'handle_index_rebuild' ] );
        add_action( 'wp_ajax_sellai_index_status',        [ __CLASS__, 'handle_index_status' ] );
        add_action( 'wp_ajax_sellai_search_test', [ __CLASS__, 'handle_search_test' ] );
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
            'store_faq',
        ];

        foreach ( $allowed_keys as $key ) {
            if ( ! array_key_exists( $key, $data ) ) continue;
            $val = $data[ $key ];
            if ( $key === 'openai_api_key' ) {
                // The field is never pre-filled with the stored key — empty means "keep".
                // Only administrators may set or replace the key.
                $new_key = is_string( $val ) ? trim( sanitize_text_field( $val ) ) : '';
                if ( $new_key !== '' && SellAI_Options::can_change_api_key() ) {
                    $opts[ $key ] = $new_key;
                }
            } elseif ( $key === 'primary_color' ) {
                $opts[ $key ] = sanitize_hex_color( $val ) ?: '#7c3aed';
            } elseif ( $key === 'suggested_questions' ) {
                $opts[ $key ] = is_array( $val ) ? array_map( 'sanitize_text_field', $val ) : [];
            } elseif ( in_array( $key, [ 'auto_open', 'product_carousel', 'lead_capture_enabled' ], true ) ) {
                $opts[ $key ] = (int) $val;
            } elseif ( $key === 'store_faq' ) {
                $opts[ $key ] = sanitize_textarea_field( $val );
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

        // Back to the tab the switch was used on.
        $back = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'sellai-settings';
        $back = isset( self::main_tabs()[ $back ] ) ? $back : 'sellai-settings';
        wp_safe_redirect( admin_url( 'admin.php?page=' . $back . '&toggled=1' ) );
        exit;
    }

    /** @var string[] Submenu slugs hidden on admin_head. */
    private static array $hidden_submenus = [];

    /** Hide the submenu entries (the tabs replace them). */
    public static function hide_submenus(): void {
        foreach ( self::$hidden_submenus as $slug ) {
            remove_submenu_page( 'sellai-dashboard', $slug );
        }
    }

    /* ── Admin menu ─────────────────────────────────────────────── */
    public static function add_menu() {
        add_menu_page(
            __( 'Sell.AI Chatbot', 'sell-ai-chatbot-for-woocommerce' ),
            'Sell.AI',
            sellai_capability(),
            'sellai-dashboard',
            [ __CLASS__, 'render_dashboard_page' ],
            'dashicons-format-chat',
            58
        );

        // New enquiries count on the menu item. Added after add_menu_page, so the
        // page hook names (…_page_sellai-data) do not change with the count.
        $new_leads = SellAI_Leads::count_new();
        $label     = '';
        if ( $new_leads > 0 ) {
            $label .= ' <span class="awaiting-mod count-' . (int) $new_leads . '"><span class="pending-count" aria-hidden="true">' . (int) $new_leads . '</span><span class="screen-reader-text">'
                /* translators: %s: number of new enquiries */
                . esc_html( sprintf( _n( '%s new enquiry', '%s new enquiries', $new_leads, 'sell-ai-chatbot-for-woocommerce' ), number_format_i18n( $new_leads ) ) ) . '</span></span>';
        }
        if ( '' !== $label ) {
            global $menu;
            foreach ( (array) $menu as $i => $item ) {
                if ( isset( $item[2] ) && 'sellai-dashboard' === $item[2] ) {
                    $menu[ $i ][0] .= $label; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
                    break;
                }
            }
        }

        // One menu item, as in Sell.AI Returns, Stock and Services: the pages are
        // tabs of one screen (self::main_tabs()). They keep their own slugs, so
        // links, bookmarks and add-ons (Sell.AI Pro hooks on "sellai-settings",
        // "sellai-data" …) keep working; their submenu entries are hidden below.
        $pages = [
            'sellai-dashboard'     => [ __( 'Start', 'sell-ai-chatbot-for-woocommerce' ), 'render_dashboard_page' ],
            'sellai-leads'         => [ __( 'Enquiries', 'sell-ai-chatbot-for-woocommerce' ), 'render_leads_page' ],
            'sellai-conversations' => [ __( 'Conversations', 'sell-ai-chatbot-for-woocommerce' ), 'render_conversations_page' ],
            'sellai-data'          => [ __( 'Analytics', 'sell-ai-chatbot-for-woocommerce' ), 'render_data_page' ],
            'sellai-search-ai'     => [ __( 'Search & AI', 'sell-ai-chatbot-for-woocommerce' ), 'render_search_ai_page' ],
            'sellai-settings'      => [ __( 'Settings', 'sell-ai-chatbot-for-woocommerce' ), 'render_settings_page' ],
            'sellai-system'        => [ __( 'System', 'sell-ai-chatbot-for-woocommerce' ), 'render_system_page' ],
        ];
        foreach ( $pages as $slug => $page ) {
            add_submenu_page( 'sellai-dashboard', $page[0], $page[0], sellai_capability(), $slug, [ __CLASS__, $page[1] ] );
        }

        // Legacy redirects — keep old URLs working (bookmarks, direct links)
        $legacy = [ 'sellai-logs', 'sellai-analytics', 'sellai-enrichment', 'sellai-diagnostics', 'sellai-search-maintenance' ];
        foreach ( $legacy as $_slug ) {
            add_submenu_page( 'sellai-dashboard', '', '', sellai_capability(), $_slug, [ __CLASS__, 'render_legacy_redirect' ] );
        }

        // Only the top-level item is visible (pages are reached through the tabs).
        // The submenu entries are removed on admin_head, after WordPress checked
        // access to the page: removed during admin_menu, the pages would have no
        // parent and WordPress would refuse them ("not allowed to access").
        self::$hidden_submenus = array_merge( array_keys( $pages ), $legacy );

        // Extension point (F): Pro can register extra submenu pages (e.g. License).
        // Passes the plugin's top-level menu slug. No listeners by default.
        do_action( 'sellai_admin_menu', 'sellai-dashboard' );
    }

    /* ── One screen with tabs (as in Sell.AI Returns, Stock and Services) ── */

    /**
     * Main tabs of the plugin screen: page slug => label. Every tab is its own
     * admin page (own slug), so add-ons keep hooking on "sellai-settings" etc.
     *
     * @return array<string,string>
     */
    public static function main_tabs(): array {
        $tabs = [
            'sellai-dashboard'     => __( 'Start', 'sell-ai-chatbot-for-woocommerce' ),
            'sellai-leads'         => __( 'Enquiries', 'sell-ai-chatbot-for-woocommerce' ),
            'sellai-conversations' => __( 'Conversations', 'sell-ai-chatbot-for-woocommerce' ),
            'sellai-data'          => __( 'Analytics', 'sell-ai-chatbot-for-woocommerce' ),
            'sellai-search-ai'     => __( 'Search & AI', 'sell-ai-chatbot-for-woocommerce' ),
            'sellai-settings'      => __( 'Settings', 'sell-ai-chatbot-for-woocommerce' ),
            'sellai-system'        => __( 'System', 'sell-ai-chatbot-for-woocommerce' ),
        ];
        /**
         * Filters the main tabs of the Sell.AI screen (page slug => label).
         * A tab added here must be an admin page registered by the add-on.
         *
         * @since 2.0.0
         *
         * @param array<string,string> $tabs Tabs.
         */
        $filtered = apply_filters( 'sellai_admin_main_tabs', $tabs );
        return is_array( $filtered ) && $filtered ? $filtered : $tabs;
    }

    /**
     * Current admin page slug of the plugin, or ''.
     */
    public static function current_page(): string {
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return isset( self::main_tabs()[ $page ] ) ? $page : '';
    }

    /**
     * Keep the "Sell.AI" menu item open and highlighted on every tab.
     *
     * @param mixed $parent_file Parent file.
     * @return mixed
     */
    public static function parent_file( $parent_file ) {
        return '' !== self::current_page() ? 'sellai-dashboard' : $parent_file;
    }

    /**
     * @param mixed $submenu_file Submenu file.
     * @param mixed $parent_file  Parent file.
     * @return mixed
     */
    public static function submenu_file( $submenu_file, $parent_file = '' ) {
        return '' !== self::current_page() ? 'sellai-dashboard' : $submenu_file;
    }

    /**
     * Opens the plugin screen: <div class="wrap">, title bar, main tabs,
     * notices and the second-level tabs (WordPress "subsubsub" links).
     * Close it with self::page_footer().
     *
     * @param string               $page     Current page slug.
     * @param array<string,string> $sub_tabs Second-level tabs: slug => label.
     * @param string               $sub      Current second-level tab.
     * @param array                $args     'sub_arg' (query arg, default 'tab'), 'sub_counts' (slug => int).
     */
    public static function page_header( string $page, array $sub_tabs = [], string $sub = '', array $args = [] ): void {
        $sub_arg    = (string) ( $args['sub_arg'] ?? 'tab' );
        $sub_counts = (array) ( $args['sub_counts'] ?? [] );
        $new_leads  = SellAI_Leads::count_new();
        $enabled    = (bool) SellAI_Options::get( 'global_enabled', 1 );
        $toggle_url = wp_nonce_url( add_query_arg( [ 'action' => 'sellai_toggle_global', 'state' => $enabled ? '0' : '1', 'page' => $page ], admin_url( 'admin.php' ) ), 'sellai_toggle_global' );
        ?>
        <div class="wrap sellai-admin sellai-admin-wrap">
            <div class="sellai-topbar">
                <span class="sellai-logo" aria-hidden="true">S</span>
                <h1><?php esc_html_e( 'Sell.AI Chatbot', 'sell-ai-chatbot-for-woocommerce' ); ?></h1>
                <span class="sellai-version">v<?php echo esc_html( SELLAI_VERSION ); ?></span>
                <span class="sellai-topbar-status">
                    <span class="sellai-status-dot <?php echo $enabled ? 'is-on' : 'is-off'; ?>" aria-hidden="true"></span>
                    <?php echo $enabled ? esc_html__( 'Chat is on', 'sell-ai-chatbot-for-woocommerce' ) : esc_html__( 'Chat is off', 'sell-ai-chatbot-for-woocommerce' ); ?>
                    <a href="<?php echo esc_url( $toggle_url ); ?>"><?php echo $enabled ? esc_html__( 'Turn off', 'sell-ai-chatbot-for-woocommerce' ) : esc_html__( 'Turn on', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
                </span>
            </div>
            <hr class="wp-header-end">
            <nav class="nav-tab-wrapper sellai-nav-tabs">
                <?php foreach ( self::main_tabs() as $slug => $label ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="nav-tab<?php echo $slug === $page ? ' nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?><?php if ( 'sellai-leads' === $slug && $new_leads > 0 ) : ?> <span class="sellai-count"><?php echo esc_html( number_format_i18n( $new_leads ) ); ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if ( count( $sub_tabs ) > 1 ) : ?>
                <ul class="subsubsub sellai-subtabs">
                    <?php $i = 0; foreach ( $sub_tabs as $slug => $label ) : $i++; ?>
                        <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page . '&' . rawurlencode( $sub_arg ) . '=' . rawurlencode( (string) $slug ) ) ); ?>" class="<?php echo (string) $slug === $sub ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?><?php if ( ! empty( $sub_counts[ $slug ] ) ) : ?> <span class="count">(<?php echo esc_html( number_format_i18n( (int) $sub_counts[ $slug ] ) ); ?>)</span><?php endif; ?></a><?php echo $i < count( $sub_tabs ) ? ' |' : ''; ?></li>
                    <?php endforeach; ?>
                </ul>
                <br class="clear">
            <?php endif; ?>
            <div class="sellai-tab">
        <?php
    }

    /**
     * Closes self::page_header().
     */
    public static function page_footer(): void {
        echo '</div></div>';
    }

    /**
     * Old addresses: pages merged into the tabs, and the former Analytics
     * tabs "logs" / "leads" (now own tabs). Runs before any output.
     */
    public static function maybe_legacy_redirect(): void {
        if ( ! is_admin() || wp_doing_ajax() || ! sellai_can_manage() ) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only redirects.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        $tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
        // phpcs:enable
        $target = '';
        if ( 'sellai-data' === $page && 'logs' === $tab ) {
            $target = admin_url( 'admin.php?page=sellai-conversations' );
        } elseif ( 'sellai-data' === $page && 'leads' === $tab ) {
            $target = admin_url( 'admin.php?page=sellai-leads' );
        } elseif ( in_array( $page, [ 'sellai-logs', 'sellai-analytics', 'sellai-enrichment', 'sellai-diagnostics', 'sellai-search-maintenance' ], true ) ) {
            $map    = [
                'sellai-logs'               => admin_url( 'admin.php?page=sellai-conversations' ),
                'sellai-analytics'          => self::analytics_url(),
                'sellai-enrichment'         => admin_url( 'admin.php?page=sellai-search-ai&tab=index' ),
                'sellai-diagnostics'        => admin_url( 'admin.php?page=sellai-system&tab=diagnostics' ),
                'sellai-search-maintenance' => admin_url( 'admin.php?page=sellai-search-ai&tab=index' ),
            ];
            $target = $map[ $page ];
        }
        if ( '' !== $target ) {
            wp_safe_redirect( $target );
            exit;
        }
    }

    public static function render_legacy_redirect() {
        $map = [
            'sellai-logs'               => admin_url( 'admin.php?page=sellai-conversations' ),
            'sellai-analytics'          => self::analytics_url(),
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
        wp_enqueue_style(  'sellai-admin', SELLAI_PLUGIN_URL . 'admin/css/admin.css', [], sellai_asset_ver( 'admin/css/admin.css' ) );
        wp_enqueue_script( 'sellai-admin', SELLAI_PLUGIN_URL . 'admin/js/admin.js', [ 'jquery', 'wp-color-picker' ], sellai_asset_ver( 'admin/js/admin.js' ), true );
        wp_enqueue_script( 'sellai-setup-wizard', SELLAI_PLUGIN_URL . 'admin/js/setup-wizard.js', [ 'jquery' ], sellai_asset_ver( 'admin/js/setup-wizard.js' ), true );
        $localize_data = [
            'nonce'   => wp_create_nonce( 'sellai_admin_nonce' ),
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'i18n'    => SellAI_I18n::get_admin_all(),
        ];
        wp_localize_script( 'sellai-admin', 'SellAI_Admin', $localize_data );
        wp_localize_script( 'sellai-setup-wizard', 'SellAI_Admin', $localize_data );

        // Page-specific scripts
        if ( strpos( $hook, 'sellai-settings' ) !== false ) {
            wp_enqueue_script( 'sellai-settings', SELLAI_PLUGIN_URL . 'admin/js/sellai-settings.js', [ 'sellai-admin' ], sellai_asset_ver( 'admin/js/sellai-settings.js' ), true );
        }
        if ( strpos( $hook, 'sellai-system' ) !== false || strpos( $hook, 'sellai-search-ai' ) !== false ) {
            wp_enqueue_script( 'sellai-system', SELLAI_PLUGIN_URL . 'admin/js/sellai-system.js', [ 'sellai-admin' ], sellai_asset_ver( 'admin/js/sellai-system.js' ), true );
        }
        if ( strpos( $hook, 'sellai-data' ) !== false ) {
            wp_enqueue_script( 'sellai-data', SELLAI_PLUGIN_URL . 'admin/js/sellai-data.js', [ 'sellai-admin' ], sellai_asset_ver( 'admin/js/sellai-data.js' ), true );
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

        $opts  = array_merge( SellAI_Options::defaults(), (array) SellAI_Options::get() );
        $index = class_exists( 'SellAI_Search_Indexer' ) ? SellAI_Search_Indexer::get_health_stats() : [ 'indexed_products' => 0, 'total_products' => 0 ];
        $defaults = SellAI_Options::defaults();
        $steps = [
            [
                'done'  => '' !== (string) $opts['openai_api_key'],
                'label' => __( 'Connect your OpenAI API key', 'sell-ai-chatbot-for-woocommerce' ),
                'url'   => admin_url( 'admin.php?page=sellai-settings&tab=api' ),
            ],
            [
                'done'  => (int) $index['indexed_products'] > 0,
                'label' => __( 'Build the product search index', 'sell-ai-chatbot-for-woocommerce' ),
                'url'   => admin_url( 'admin.php?page=sellai-search-ai&tab=index' ),
            ],
            [
                'done'  => '' !== trim( (string) $opts['store_faq'] ) || ( class_exists( 'SellAI_Knowledge' ) && SellAI_Knowledge::count( [ 'active' => 1 ] ) > 0 ),
                'label' => __( 'Describe your store: shipping, returns, payment, contact', 'sell-ai-chatbot-for-woocommerce' ),
                'url'   => admin_url( 'admin.php?page=sellai-search-ai&tab=knowledge' ),
            ],
            [
                'done'  => (string) $opts['welcome_message'] !== (string) ( $defaults['welcome_message'] ?? '' ) || (string) $opts['primary_color'] !== (string) ( $defaults['primary_color'] ?? '' ),
                'label' => __( 'Set the welcome message, colour and style of the chat', 'sell-ai-chatbot-for-woocommerce' ),
                'url'   => admin_url( 'admin.php?page=sellai-settings&tab=design' ),
            ],
            [
                'done'  => (bool) $opts['lead_capture_enabled'],
                'label' => __( 'Turn on the contact form, so customers can leave their details', 'sell-ai-chatbot-for-woocommerce' ),
                'url'   => admin_url( 'admin.php?page=sellai-settings&tab=contact' ),
            ],
        ];
        /**
         * Filters the setup checklist on the Start tab.
         *
         * @since 2.0.0
         *
         * @param array $steps [ done, label, url ].
         */
        $steps = (array) apply_filters( 'sellai_setup_steps', $steps );

        global $wpdb;
        $logs_t = $wpdb->prefix . 'sellai_chat_logs';
        $today  = gmdate( 'Y-m-d 00:00:00', strtotime( current_time( 'mysql' ) ) );
        $conv_stats = [
            'today' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT session_id) FROM `{$logs_t}` WHERE created_at >= %s", $today ) ),
            'week'  => self::overview_stats( 7 )['conversations'],
            'total' => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM `{$logs_t}`" ),
        ];
        $missed = SellAI_Conversations::count_missed( gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - 7 * DAY_IN_SECONDS ) );
        $week   = self::overview_stats( 7 );

        include SELLAI_PLUGIN_DIR . 'admin/views/dashboard.php';
    }

    public static function render_settings_page() {
        $opts       = array_merge( SellAI_Options::defaults(), (array) SellAI_Options::get() );
        // Extension point: add-ons (Sell.AI Pro) can register extra tabs.
        $extra_tabs = SellAI_Options::extra_settings_tabs();
        $tabs       = [
            'api'       => __( 'AI connection', 'sell-ai-chatbot-for-woocommerce' ),
            'assistant' => __( 'Assistant', 'sell-ai-chatbot-for-woocommerce' ),
            'design'    => __( 'Chat window', 'sell-ai-chatbot-for-woocommerce' ),
            'contact'   => __( 'Enquiries', 'sell-ai-chatbot-for-woocommerce' ),
            'advanced'  => __( 'Limits and data', 'sell-ai-chatbot-for-woocommerce' ),
        ] + $extra_tabs;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switcher, no data mutation.
        $raw_tab    = sanitize_text_field( wp_unslash( $_GET['tab'] ?? '' ) );
        $tab        = isset( $tabs[ $raw_tab ] ) ? $raw_tab : 'api';
        include SELLAI_PLUGIN_DIR . 'admin/views/settings.php';
    }

    /**
     * Tabs of the "Analytics" page (slug => label).
     *
     * Extension point: Sell.AI Pro adds its 'analytics' dashboard through the
     * 'sellai_data_tabs' filter and renders it on 'sellai_data_render_tab'.
     * Without listeners the page has the built-in Conversations and Leads tabs.
     * The first tab is the page's default tab.
     *
     * @return array<string, string>
     */
    public static function data_tabs(): array {
        // Conversations and enquiries are own tabs since 2.0 (old links redirect).
        $builtin = [
            'overview' => __( 'Overview', 'sell-ai-chatbot-for-woocommerce' ),
        ];
        $tabs = apply_filters( 'sellai_data_tabs', $builtin );
        if ( ! is_array( $tabs ) ) {
            return $builtin;
        }
        $clean = [];
        foreach ( $tabs as $slug => $label ) {
            $slug = sanitize_key( (string) $slug );
            if ( $slug !== '' && is_string( $label ) && ! in_array( $slug, [ 'logs', 'leads' ], true ) ) {
                $clean[ $slug ] = $label;
            }
        }
        // The Pro dashboard replaces the basic overview.
        if ( isset( $clean['analytics'] ) ) {
            unset( $clean['overview'] );
            return $clean;
        }
        return $builtin + $clean;
    }

    /**
     * URL of the analytics dashboard: the 'analytics' tab when one is
     * registered (Sell.AI Pro), otherwise the Analytics page itself.
     */
    public static function analytics_url(): string {
        return isset( self::data_tabs()['analytics'] )
            ? admin_url( 'admin.php?page=sellai-data&tab=analytics' )
            : admin_url( 'admin.php?page=sellai-data' );
    }

    /**
     * Basic figures of the last $days days (free Analytics overview, Start tab).
     *
     * @return array{conversations:int, messages:int, leads:int, orders:int, revenue:float}
     */
    public static function overview_stats( int $days ): array {
        global $wpdb;
        $since  = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - max( 1, $days ) * DAY_IN_SECONDS );
        $logs   = $wpdb->prefix . 'sellai_chat_logs';
        $leads  = $wpdb->prefix . 'sellai_leads';
        $conv_t = $wpdb->prefix . 'sellai_conversions';
        return [
            'conversations' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT session_id) FROM `{$logs}` WHERE created_at >= %s", $since ) ),
            'messages'      => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$logs}` WHERE role='user' AND created_at >= %s", $since ) ),
            'leads'         => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$leads}` WHERE created_at >= %s", $since ) ),
            'orders'        => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$conv_t}` WHERE " . SellAI_Conversion::revenue_where() . ' AND created_at >= %s', $since ) ),
            'revenue'       => (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(' . SellAI_Conversion::revenue_value_sql() . "),0) FROM `{$conv_t}` WHERE " . SellAI_Conversion::revenue_where() . ' AND created_at >= %s', $since ) ),
        ];
    }

    /* ── Enquiries and Conversations (own tabs since 2.0) ──────── */
    public static function render_leads_page() {
        SellAI_Admin_Leads::render();
    }

    public static function render_conversations_page() {
        SellAI_Admin_Conversations::render();
    }

    /* ── Analytics ─────────────────────────────────────────────── */
    public static function render_data_page() {
        $tabs = self::data_tabs();
        $raw  = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switcher.
        $tab  = isset( $tabs[ $raw ] ) ? $raw : (string) array_key_first( $tabs );
        $stats = 'overview' === $tab ? [ 7 => self::overview_stats( 7 ), 30 => self::overview_stats( 30 ) ] : [];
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
        $managed_tables = apply_filters( 'sellai_managed_tables', [ 'sellai_chat_logs','sellai_conversions','sellai_leads','sellai_search_index','sellai_knowledge' ] );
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
            'index'     => __( 'Search Index', 'sell-ai-chatbot-for-woocommerce' ),
            'knowledge' => __( 'Knowledge base', 'sell-ai-chatbot-for-woocommerce' ),
            'synonyms'  => __( 'Synonyms', 'sell-ai-chatbot-for-woocommerce' ),
        ] );
        $valid = array_keys( $tabs );
        $tab   = in_array( sanitize_text_field( wp_unslash( $_GET['tab'] ?? '' ) ), $valid, true ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'index'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        include SELLAI_PLUGIN_DIR . 'admin/views/search-ai.php';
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

        // 2.0: PHP fatal error during a chat answer (the visitor saw a generic error).
        $php = get_option( SellAI_Ajax::LAST_PHP_ERROR_OPTION );
        if ( is_array( $php ) && ! empty( $php['time'] ) && time() - (int) $php['time'] < DAY_IN_SECONDS ) {
            printf(
                '<div class="notice notice-error"><p><strong>%1$s</strong></p><p><code>%2$s</code> (%3$s, %4$s)</p></div>',
                esc_html__( 'Sell.AI: a chat answer stopped with a PHP error. Send this message to support.', 'sell-ai-chatbot-for-woocommerce' ),
                esc_html( (string) ( $php['message'] ?? '' ) ),
                esc_html( (string) ( $php['where'] ?? '' ) ),
                esc_html( wp_date( 'Y-m-d H:i', (int) $php['time'] ) )
            );
        }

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

    /* ── Persona / industry saved before 1.5.0 ──────────────────── */

    /**
     * Settings → Advanced: a persona / industry template saved before 1.5.0
     * that the free plugin still applies, with a button that switches to the
     * neutral prompt. Not shown with a licensed Sell.AI Pro (which has its
     * own persona settings) or when nothing is applied.
     */
    public static function render_legacy_prompt_notice(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag after the redirect.
        if ( ! empty( $_GET['sellai_neutral_prompt'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( SellAI_I18n::ui( 'legacy_prompt_done', 'The assistant now uses the neutral default prompt.' ) ) . '</p></div>';
        }
        if ( ! sellai_can_manage() || ( class_exists( 'SellAI_Pro_Detector' ) && SellAI_Pro_Detector::is_active() ) ) {
            return;
        }
        $applied = SellAI_Options::applied_legacy_prompt();
        if ( ! $applied ) {
            return;
        }
        $parts = [];
        if ( isset( $applied['persona'] ) ) {
            $parts[] = sprintf( SellAI_I18n::ui( 'legacy_prompt_persona', 'persona %s' ), SellAI_I18n::ui( 'opt_persona_' . $applied['persona'], $applied['persona'] ) );
        }
        if ( isset( $applied['industry'] ) ) {
            $labels  = SellAI_Prompt_Presets::industry_templates();
            $parts[] = sprintf( SellAI_I18n::ui( 'legacy_prompt_industry', 'industry %s' ), $labels[ $applied['industry'] ] ?? $applied['industry'] );
        }
        ?>
        <div class="sa-card sellai-legacy-prompt">
            <p><strong><?php echo esc_html( sprintf( SellAI_I18n::ui( 'legacy_prompt_saved', 'Saved from an earlier version: %s — still applied.' ), implode( ' / ', $parts ) ) ); ?></strong></p>
            <p class="description"><?php echo esc_html( SellAI_I18n::ui( 'legacy_prompt_note', 'The free plugin keeps applying the persona and industry template saved before version 1.5.0. The neutral default removes them; the free plugin cannot select them again.' ) ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="sellai_use_neutral_prompt" />
                <?php wp_nonce_field( 'sellai_use_neutral_prompt' ); ?>
                <button type="submit" class="sa-btn sa-btn-secondary"><?php echo esc_html( SellAI_I18n::ui( 'legacy_prompt_button', 'Use the neutral default' ) ); ?></button>
            </form>
        </div>
        <?php
    }

    /**
     * admin-post: stop applying the persona / industry template saved before
     * 1.5.0 (nonce + capability checked).
     */
    public static function handle_use_neutral_prompt(): void {
        if ( ! sellai_can_manage() ) {
            wp_die( 'Unauthorized', '', [ 'response' => 403 ] );
        }
        check_admin_referer( 'sellai_use_neutral_prompt' );
        SellAI_Options::clear_legacy_prompt();
        wp_safe_redirect( admin_url( 'admin.php?page=sellai-settings&tab=assistant&sellai_neutral_prompt=1' ) );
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

        wp_send_json_success( SellAI_Search_Indexer::get_health_stats( true ) );
    }

    /**
     * AJAX: run the chat product search for a test question and show what it
     * found and how (index, synonym, AI keywords, categories, Pro semantic
     * search), so the shop can see the effect of synonyms, enrichment and RAG.
     */
    public static function handle_search_test() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error( [ 'message' => 'Unauthorized.' ] );
        $q = isset( $_POST['q'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['q'] ) ), 0, 200 ) : '';
        if ( '' === trim( $q ) ) wp_send_json_error( [ 'message' => __( 'Type a question.', 'sell-ai-chatbot-for-woocommerce' ) ] );

        $rec = [ 'sources' => [], 'keywords' => [], 'expanded' => [] ];
        $cb  = static function ( $candidates, $query = '', $analysis = null ) use ( &$rec ) {
            foreach ( (array) $candidates as $c ) {
                if ( isset( $c['product_id'] ) ) $rec['sources'][ (int) $c['product_id'] ][] = (string) ( $c['source'] ?? '' );
            }
            if ( is_array( $analysis ) ) {
                $rec['keywords'] = array_values( array_unique( array_merge( (array) ( $analysis['keywords'] ?? [] ), (array) ( $analysis['raw_tokens'] ?? [] ), (array) ( $analysis['stemmed_keywords'] ?? [] ) ) ) );
                $rec['expanded'] = (array) ( $analysis['expanded_keywords'] ?? [] );
            }
            return $candidates;
        };
        add_filter( 'sellai_search_candidates', $cb, 999, 3 );
        $started = microtime( true );
        try {
            SellAI_Product_Context::build_system_prompt( 0, $q );
        } catch ( \Throwable $e ) {
            remove_filter( 'sellai_search_candidates', $cb, 999 );
            wp_send_json_error( [ 'message' => $e->getMessage() ] );
        }
        $ms = (int) round( ( microtime( true ) - $started ) * 1000 );
        remove_filter( 'sellai_search_candidates', $cb, 999 );

        $labels = [
            'token_index' => __( 'Search index', 'sell-ai-chatbot-for-woocommerce' ),
            'synonym'     => __( 'Synonym', 'sell-ai-chatbot-for-woocommerce' ),
            'ai_keyword'  => __( 'AI keywords', 'sell-ai-chatbot-for-woocommerce' ),
            'keyword'     => __( 'Title / description', 'sell-ai-chatbot-for-woocommerce' ),
            'taxonomy'    => __( 'Category / tag', 'sell-ai-chatbot-for-woocommerce' ),
            'intent'      => __( 'Category of the need', 'sell-ai-chatbot-for-woocommerce' ),
            'semantic'    => __( 'Meaning (Pro)', 'sell-ai-chatbot-for-woocommerce' ),
        ];
        $rows = [];
        foreach ( SellAI_Product_Context::get_last_catalog_ids() as $pid ) {
            $pid  = (int) $pid;
            $srcs = [];
            foreach ( array_unique( $rec['sources'][ $pid ] ?? [] ) as $src ) {
                $srcs[] = $labels[ $src ] ?? $src;
            }
            $rows[] = [
                'name'    => wp_strip_all_tags( get_the_title( $pid ) ),
                'url'     => (string) get_edit_post_link( $pid, 'raw' ),
                'sources' => $srcs,
            ];
        }
        $kw  = array_map( 'mb_strtolower', $rec['keywords'] );
        $syn = array_values( array_diff( array_map( 'mb_strtolower', $rec['expanded'] ), $kw ) );
        wp_send_json_success( [
            'rows'     => array_slice( $rows, 0, 20 ),
            'synonyms' => array_slice( $syn, 0, 20 ),
            'ms'       => $ms,
        ] );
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
