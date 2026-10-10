<?php
/**
 * Plugin Name:       Sell.AI Chatbot for WooCommerce
 * Plugin URI:        https://trysellai.com
 * Description:       AI-powered sales chatbot for WooCommerce. Helps customers find products, answers questions and boosts conversions. Powered by OpenAI GPT-5.
 * Version:           1.4.6
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            creatywniwsieci.pl
 * Author URI:        https://creatywniwsieci.pl
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sell-ai-chatbot-for-woocommerce
 * Domain Path:       /languages
 * Requires Plugins:     woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   9.9
 *
 * @package WooAIChatbot
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SELLAI_VERSION',     '1.4.6' );
define( 'SELLAI_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'SELLAI_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'SELLAI_PLUGIN_FILE', __FILE__ );

/**
 * Declare compatibility with WooCommerce features.
 * Must run before WooCommerce initializes — use 'before_woocommerce_init' hook.
 *
 * - custom_order_tables (HPOS): plugin reads orders via wc_get_order() which
 *   is HPOS-compatible. Meta box uses the HPOS-aware screen detection.
 * - cart_checkout_blocks: plugin doesn't modify cart/checkout, fully compatible.
 */
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables', __FILE__, true
        );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'cart_checkout_blocks', __FILE__, true
        );
    }
} );

/**
 * Capability required for every plugin admin screen and admin AJAX action.
 * Granted to WordPress Administrators and WooCommerce Shop Managers.
 */
function sellai_capability(): string {
    return 'manage_woocommerce';
}

/**
 * Capability check for all plugin admin actions.
 */
function sellai_can_manage(): bool {
    return current_user_can( sellai_capability() );
}

/**
 * Neutralise spreadsheet formula injection in a CSV cell.
 * Cells starting with = + - @ TAB or CR are prefixed with a single quote.
 *
 * @param mixed $value Raw cell value.
 * @return string
 */
function sellai_csv_cell( $value ): string {
    $value = (string) $value;
    if ( $value !== '' && strpbrk( $value[0], "=+-@\t\r" ) !== false ) {
        return "'" . $value;
    }
    return $value;
}

/**
 * Render an upgrade-to-Pro banner in admin views.
 *
 * @param string $feature     Feature name (already translated).
 * @param string $description Short description (already translated).
 * @param string $stat        Optional contextual stat line shown above the description (e.g. "You have 42 products.").
 * @param string $cta         Optional CTA link text (defaults to "Upgrade to Pro →").
 */
function sellai_upgrade_banner( string $feature, string $description, string $stat = '', string $cta = '' ): void {
    // Extension point (H): single seam that lets Pro hide ALL upgrade banners.
    // Default true = every banner renders exactly as before.
    if ( ! apply_filters( 'sellai_show_upgrade_banners', true ) ) return;
    $cta = $cta ?: __( 'Upgrade to Pro →', 'sell-ai-chatbot-for-woocommerce' );
    ?>
    <div class="sellai-upgrade-banner">
        <span class="sellai-upgrade-icon">⚡</span>
        <div class="sellai-upgrade-body">
            <?php if ( $stat ) : ?>
                <span class="sellai-upgrade-stat"><?php echo esc_html( $stat ); ?></span>
            <?php endif; ?>
            <strong><?php echo esc_html( $feature ); ?></strong> — <?php echo esc_html( $description ); ?>
            <a href="https://trysellai.com/#pricing" target="_blank" rel="noopener noreferrer">
                <?php echo esc_html( $cta ); ?>
            </a>
        </div>
    </div>
    <?php
}

/* ── Dependency check ────────────────────────────────────────────────── */
add_action( 'plugins_loaded', function () {

    // Override text domain locale BEFORE loading .mo — affects menu registration (admin_menu)
    // and all __() calls, not just admin_init-time strings.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
    add_filter( 'plugin_locale', function ( $locale, $domain ) {
        if ( $domain !== 'sell-ai-chatbot-for-woocommerce' || ! is_admin() ) return $locale;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
        $page = sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) );
        if ( ! $page || strpos( $page, 'sellai' ) === false ) return $locale;
        $opts         = (array) get_option( 'sellai_settings', [] );
        $admin_locale = $opts['admin_locale'] ?? '';
        if ( $admin_locale === 'en' ) return 'en_US';
        if ( $admin_locale ) return $admin_locale;
        return $locale;
    }, 10, 2 );

    // Load plugin translations (.mo files from /languages/).
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- required for runtime locale switching
    load_plugin_textdomain(
        'sell-ai-chatbot-for-woocommerce',
        false,
        dirname( plugin_basename( __FILE__ ) ) . '/languages'
    );

    // Override admin locale for our plugin pages.
    // WordPress JIT translation loading (WP 4.6+) re-loads .mo using site locale
    // when __() is called, bypassing plugin_locale filter. We must intercept at
    // admin_init (before page render) to switch locale or unload the textdomain.
    add_action( 'admin_init', function () {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput -- read-only page routing, no data mutation.
        $current_page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! $current_page || strpos( $current_page, 'sellai' ) === false ) {
            return;
        }
        $opts = (array) get_option( 'sellai_settings', [] );
        $admin_locale = $opts['admin_locale'] ?? '';
        if ( $admin_locale === '' ) {
            return; // Use WordPress locale (default after install)
        }
        if ( $admin_locale === 'en' ) {
            unload_textdomain( 'sell-ai-chatbot-for-woocommerce' );
        } elseif ( $admin_locale !== get_locale() && function_exists( 'switch_to_locale' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            switch_to_locale( $admin_locale );
        }
    }, 1 );

    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function () {
            echo wp_kses_post( '<div class="notice notice-error"><p><strong>' . esc_html__( 'WooCommerce AI Sales Assistant', 'sell-ai-chatbot-for-woocommerce' ) . '</strong> ' . esc_html__( 'requires WooCommerce to be active.', 'sell-ai-chatbot-for-woocommerce' ) . '</p></div>' );
        } );
        return;
    }

    require_once SELLAI_PLUGIN_DIR . 'includes/class-sellai-options.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/class-sellai-knowledge-base.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/class-sellai-i18n.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/class-sellai-openai.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/class-sellai-session.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/class-sellai-conversations.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/class-sellai-ajax.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/class-sellai-shortcode.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/class-sellai-conversion.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/class-sellai-leads.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/class-sellai-privacy.php';
    require_once SELLAI_PLUGIN_DIR . 'admin/class-sellai-admin.php';
    require_once SELLAI_PLUGIN_DIR . 'admin/class-sellai-product-keywords.php';
    require_once SELLAI_PLUGIN_DIR . 'public/class-sellai-frontend.php';

    // Pro-bridge: extension seams for a future Pro add-on. Loaded at plugins_loaded
    // priority 10 so Free's core classes are available before Pro loads (priority 20).
    require_once SELLAI_PLUGIN_DIR . 'includes/pro-bridge/class-sellai-pro-detector.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/pro-bridge/class-sellai-feature-gate.php';
    require_once SELLAI_PLUGIN_DIR . 'includes/pro-bridge/class-sellai-hook-extension-points.php';

    // Search engine classes — lazy loaded on AJAX only (saves ~200KB RAM on regular page loads)
    $search_classes = [
        'includes/class-sellai-query-normalizer.php',   // Query normalization
        'includes/class-sellai-synonym-engine.php',     // Synonym expansion
        'includes/class-sellai-query-analyzer.php',     // Query analysis
        'includes/class-sellai-result-ranker.php',      // Relevance scoring
        'includes/class-sellai-intent-detector.php',    // Intent detection
        'includes/class-sellai-product-selector.php',   // Final product selection layer
        'includes/class-sellai-search-log.php',         // Behavioral ranking & search event tracking
        'includes/class-sellai-product-context.php',    // Product context builder
        'includes/class-sellai-search-metrics.php',     // Search quality metrics
        // v2.22.0 — Search Engine Architecture upgrade
        'includes/class-sellai-search-indexer.php',     // Token inverted index (replaces O(n) LIKE)
        'includes/class-sellai-query-understanding.php',// Structured query parsing
        // v2.22.x — Conversation Strategy Layer
        'includes/class-sellai-conversation-intent.php',  // Conversation intent classifier
        'includes/class-sellai-response-strategy.php',    // Dynamic response messages
    ];
    if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_admin() ) {
        foreach ( $search_classes as $file ) {
            require_once SELLAI_PLUGIN_DIR . $file;
        }
    } else {
        // Register autoloader for search classes on frontend (loaded only when needed)
        spl_autoload_register( function( $class ) use ( $search_classes ) {
            $class_map = [
                'SellAI_Query_Normalizer'  => 'includes/class-sellai-query-normalizer.php',
                'SellAI_Synonym_Engine'    => 'includes/class-sellai-synonym-engine.php',
                'SellAI_Query_Analyzer'    => 'includes/class-sellai-query-analyzer.php',
                'SellAI_Result_Ranker'     => 'includes/class-sellai-result-ranker.php',
                'SellAI_Intent_Detector'   => 'includes/class-sellai-intent-detector.php',
                'SellAI_Product_Selector'  => 'includes/class-sellai-product-selector.php',
                'SellAI_Search_Log'        => 'includes/class-sellai-search-log.php',
                'SellAI_Product_Context'   => 'includes/class-sellai-product-context.php',
                'SellAI_Search_Metrics'      => 'includes/class-sellai-search-metrics.php',
                // v2.22.0
                'SellAI_Search_Indexer'      => 'includes/class-sellai-search-indexer.php',
                'SellAI_Query_Understanding' => 'includes/class-sellai-query-understanding.php',
                // v2.22.x — Conversation Strategy Layer
                'SellAI_Conversation_Intent' => 'includes/class-sellai-conversation-intent.php',
                'SellAI_Response_Strategy'   => 'includes/class-sellai-response-strategy.php',
            ];
            if ( isset( $class_map[ $class ] ) ) {
                require_once SELLAI_PLUGIN_DIR . $class_map[ $class ];
            }
        } );
    }

    // Clear synonym/term-map cache when product taxonomy is updated
    // This ensures new categories, tags, and attributes are picked up immediately
    add_action( 'saved_product_cat',  [ 'SellAI_Synonym_Engine', 'clear_cache' ] );
    add_action( 'saved_product_tag',  [ 'SellAI_Synonym_Engine', 'clear_cache' ] );
    add_action( 'woocommerce_attribute_updated', [ 'SellAI_Synonym_Engine', 'clear_cache' ] );
    add_action( 'woocommerce_attribute_added',   [ 'SellAI_Synonym_Engine', 'clear_cache' ] );
    add_action( 'woocommerce_attribute_deleted', [ 'SellAI_Synonym_Engine', 'clear_cache' ] );

    // Clear intent detector category embeddings cache when categories change
    add_action( 'saved_product_cat', [ 'SellAI_Intent_Detector', 'clear_cache' ] );

    SellAI_Options::init();
    SellAI_Ajax::init();
    SellAI_Shortcode::init();
    SellAI_Admin::init();
    SellAI_Product_Keywords::init();
    SellAI_Frontend::init();
    SellAI_Conversion::init();
    SellAI_Leads::init();
    SellAI_Privacy::init();
    SellAI_Conversations::init();

    // Register the plugin's public extension points (documentation / future registration).
    SellAI_Hook_Extension_Points::init();

    // v2.22.0 — new search engine modules
    if ( class_exists( 'SellAI_Search_Indexer' ) ) {
        SellAI_Search_Indexer::init();
    }

    // Cron: delete data older than the retention periods (see sellai_cleanup_expired_data()).
    add_action( 'sellai_cleanup_old_logs', 'sellai_cleanup_expired_data' );
} );

/**
 * Cron: delete data older than the configured retention periods.
 * Chat logs: log_retention_days. Leads / conversation history:
 * lead_retention_days / history_retention_days, where 0 = keep forever.
 */
function sellai_cleanup_expired_data() {
    global $wpdb;
    $days = max( 1, (int) SellAI_Options::get( 'log_retention_days', 30 ) );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- scheduled cron cleanup, no caching needed for DELETE.
    $wpdb->query( $wpdb->prepare(
        "DELETE FROM {$wpdb->prefix}sellai_chat_logs
         WHERE created_at < DATE_SUB( NOW(), INTERVAL %d DAY )",
        $days
    ) );
    // Also prune conversion events older than 1 year (keep analytics data longer)
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- cron cleanup DELETE.
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}sellai_conversions
             WHERE created_at < DATE_SUB( NOW(), INTERVAL %d DAY )",
            365
        )
    );
    // Prune search log entries older than 1 year
    if ( class_exists( 'SellAI_Search_Log' ) ) {
        SellAI_Search_Log::prune( 365 );
    }
    // Leads (email addresses) — lead_retention_days (0 = keep forever)
    $lead_days = (int) SellAI_Options::get( 'lead_retention_days', 0 );
    if ( $lead_days > 0 ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- cron cleanup DELETE.
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}sellai_leads
             WHERE created_at < DATE_SUB( NOW(), INTERVAL %d DAY )",
            $lead_days
        ) );
    }
    // Conversation summaries + product interest — history_retention_days (0 = keep forever)
    $history_days = (int) SellAI_Options::get( 'history_retention_days', 0 );
    if ( $history_days > 0 ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- cron cleanup DELETE.
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}sellai_conversations
             WHERE last_message_at < DATE_SUB( NOW(), INTERVAL %d DAY )",
            $history_days
        ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- cron cleanup DELETE.
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}sellai_product_interest
             WHERE created_at < DATE_SUB( NOW(), INTERVAL %d DAY )",
            $history_days
        ) );
    }
}

/* ── Activation / Deactivation ───────────────────────────────────────── */
register_activation_hook( __FILE__, 'sellai_activate' );
register_deactivation_hook( __FILE__, 'sellai_deactivate' );

function sellai_activate() {
    if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
        deactivate_plugins( plugin_basename( __FILE__ ) );
        wp_die(
            esc_html__( 'Sell.AI requires PHP 8.0 or higher. Your server is running PHP ', 'sell-ai-chatbot-for-woocommerce' ) . PHP_VERSION,
            'Plugin Activation Error',
            [ 'back_link' => true ]
        );
    }
    $dir = plugin_dir_path( __FILE__ );
    if ( ! class_exists( 'SellAI_Options' ) )        require_once $dir . 'includes/class-sellai-options.php';
    if ( ! class_exists( 'SellAI_Conversations' ) )  require_once $dir . 'includes/class-sellai-conversations.php';
    if ( ! class_exists( 'SellAI_Leads' ) )          require_once $dir . 'includes/class-sellai-leads.php';

    // Detect a new install before anything is stored: only new installs get the
    // safe defaults (rate limits, daily cap, retention); existing installs keep
    // their behaviour (see SellAI_Options::maybe_upgrade_146()).
    if ( SellAI_Options::is_fresh_install() ) {
        SellAI_Options::mark_fresh_install();
    }

    global $wpdb;
    $c = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sellai_chat_logs (
        id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        session_id  VARCHAR(64)  NOT NULL,
        user_id     BIGINT(20)   UNSIGNED DEFAULT 0,
        role        ENUM('user','assistant') NOT NULL,
        message     LONGTEXT     NOT NULL,
        tokens_used INT(11)      DEFAULT 0,
        created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY session_id (session_id), KEY created_at (created_at)
    ) $c;" );

    dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sellai_conversions (
        id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        session_id  VARCHAR(64)  NOT NULL,
        event_type  VARCHAR(32)  NOT NULL,
        product_id  BIGINT(20)   UNSIGNED DEFAULT 0,
        order_id    BIGINT(20)   UNSIGNED DEFAULT 0,
        order_value DECIMAL(10,2) DEFAULT 0,
        created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY session_id (session_id),
        KEY event_type (event_type),
        KEY order_id (order_id),
        KEY created_at (created_at)
    ) $c;" );

    SellAI_Leads::create_table();

    add_option( 'sellai_version', SELLAI_VERSION );
    add_option( 'sellai_do_activation_redirect', true );
    SellAI_Conversations::create_tables();

    // Search log table for behavior learning
    if ( ! class_exists( 'SellAI_Search_Log' ) ) require_once $dir . 'includes/class-sellai-search-log.php';
    SellAI_Search_Log::create_table();

    // v2.22.0 — token search index
    if ( ! class_exists( 'SellAI_Search_Indexer' ) ) require_once $dir . 'includes/class-sellai-search-indexer.php';
    SellAI_Search_Indexer::create_table();

    // Reset stale progress data from previous installs
    delete_option( 'sellai_embeddings_progress' );
    delete_option( 'sellai_embeddings_complete' );
    delete_option( 'sellai_embedding_failed' );

    // Schedule daily cleanup of old chat logs (respects log_retention_days setting)
    if ( ! wp_next_scheduled( 'sellai_cleanup_old_logs' ) ) {
        wp_schedule_event( time(), 'daily', 'sellai_cleanup_old_logs' );
    }

    if ( empty( get_option( SellAI_Options::OPTION_KEY ) ) ) {
        update_option( SellAI_Options::OPTION_KEY, SellAI_Options::defaults() );
    }
}

function sellai_deactivate() {
    wp_clear_scheduled_hook( 'sellai_cleanup_old_logs' );
}

add_action( 'plugins_loaded', function () {
    if ( get_option( 'sellai_version' ) !== SELLAI_VERSION ) {
        update_option( 'sellai_version', SELLAI_VERSION );

        // Invalidate PHP OPcache so new plugin files are compiled immediately.
        if ( function_exists( 'opcache_reset' ) ) {
            opcache_reset();
        }
        // Delete only plugin-specific transients (targeted — does not flush global cache).
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- targeted transient cleanup on plugin upgrade, no caching needed.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                '_transient_sellai_%',
                '_transient_timeout_sellai_%'
            )
        );

        // Run DB migrations on upgrade
        if ( class_exists( 'SellAI_Conversations' ) ) {
            SellAI_Conversations::create_tables();
        }
        if ( class_exists( 'SellAI_Search_Log' ) ) {
            SellAI_Search_Log::create_table();
        }
        // v2.22.0 migrations
        if ( class_exists( 'SellAI_Search_Indexer' ) ) {
            SellAI_Search_Indexer::create_table();
        }
    }
}, 20 );
