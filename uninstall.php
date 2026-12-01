<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
/**
 * Sellia AI — Uninstall script
 *
 * Called automatically by WordPress when the plugin is deleted via
 * Plugins → Delete. Data is only removed when the user has explicitly
 * enabled "Usuń wszystkie dane przy odinstalowaniu" in the plugin settings.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit; // Must be called from WordPress uninstall process.
}

$opts = get_option( 'sellai_settings', [] );

// Respect user choice — do nothing if the option is not set.
if ( empty( $opts['delete_data_on_uninstall'] ) ) {
    return;
}

global $wpdb;

/* ── 1. Drop all plugin tables ──────────────────────────────────────── */
$tables = [
    'sellai_chat_logs',
    'sellai_conversions',
    'sellai_leads',
    'sellai_embeddings',
    'sellai_ab_daily', // Sell.AI Pro A/B test impressions
    'sellai_conversations',
    'sellai_product_interest',
    'sellai_search_log',
    'sellai_search_index',
    'sellai_knowledge_base',
    'sellai_knowledge', // 2.0 knowledge base
    'sellai_feedback', // 2.1 answer ratings
    'sellai_pro_kb_vectors', // Sell.AI Pro knowledge base embeddings
];

foreach ( $tables as $table ) {
    $full_table = $wpdb->prefix . $table;
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall DROP TABLE; $full_table = $wpdb->prefix + hardcoded string; no user input; caching irrelevant for schema removal.
    $wpdb->query( "DROP TABLE IF EXISTS `{$full_table}`" );
}

/* ── 2. Delete all plugin options ───────────────────────────────────── */
$options = [
    'sellai_settings',
    'sellai_version',
    'sellai_do_activation_redirect',
    'sellai_setup_completed',
    'sellai_search_metrics',
    'sellai_embeddings_progress',
    'sellai_embeddings_complete',
    'sellai_embedding_failed',
    'sellai_synonyms',
    'sellai_knowledge_base',
    'sellai_index_lock',
    'sellai_last_api_error',
    'sellai_rate_limits_migrated',
    'sellai_146_settings',
    'sellai_146_notice',
    'sellai_150_settings',
    'sellai_legacy_prompt',
    'sellai_daily_limit_hit',
    'sellai_leads_schema',
    'sellai_feedback_schema',
    'sellai_conversations_schema',
    'sellai_analytics_indexes',
    'sellai_conversions_schema',
    'sellai_db_version',
    'sellai_db_upgrade_lock',
    'sellai_db_upgrade_retry',
    'sellai_knowledge_schema',
    'sellai_last_php_error',
    'sellai_doc_faq',
    'sellai_doc_terms',
    'sellai_doc_privacy',
    // Sell.AI Pro leftovers (settings backup of the import, email report state, A/B tests)
    'sellai_settings_backup',
    'sellai_pro_digest_last_sent',
    'sellai_pro_digest_lock',
    'sellai_pro_ab_experiment',
    'sellai_pro_ab_archive',
    'sellai_pro_ab_last_id',
    'sellai_pro_ab_notice',
    // Legacy monthly message counter (removed — free version is unlimited)
    'sellai_monthly_msg_count',
    'sellai_monthly_msg_period',
    // Legacy trial & license data (no longer used in the free version)
    'sellai_trial_started',
    'sellai_license_data',
    'sellai_trial_emails_sent',
];

foreach ( $options as $option ) {
    delete_option( $option );
    // Also remove site-wide options in multisite.
    delete_site_option( $option );
}

/* ── 3. Clear scheduled cron events ────────────────────────────────── */
$cron_hooks = [
    'sellai_cleanup_old_logs',
    'sellai_trial_reminders',
    'sellai_embeddings_nightly',
    'sellai_summarise_sessions',
    'sellai_knowledge_base_sync',
    'sellai_token_index_single',
    'sellai_token_index_batch',
    'sellai_index_single_product',
    'sellai_backfill_order_status',
    'sellai_db_upgrade',
    'sellai_search_reconcile',
    'sellai_pro_digest', // Sell.AI Pro email report
    'sellai_pro_ab_check', // Sell.AI Pro A/B test end-date check
    'sellai_pro_kb_index', 'sellai_pro_kb_reimport', 'sellai_pro_kb_weekly', // Sell.AI Pro knowledge base
];

// wp_unschedule_hook() removes every event of the hook whatever its arguments
// (the Pro email report and the single-product index events carry arguments;
// wp_clear_scheduled_hook() without arguments would leave them).
foreach ( $cron_hooks as $hook ) {
    wp_unschedule_hook( $hook );
}

/* ── 4. Delete transients ───────────────────────────────────────────── */
$transients = [
    'sellai_search_metrics_pending',
    'sellai_enrichment_progress',
    'sellai_enrichment_status',
];

foreach ( $transients as $transient ) {
    delete_transient( $transient );
    delete_site_transient( $transient );
}

// Also delete this plugin's dynamic transients (per session, per IP, caches).
// Only the Chatbot's own prefixes: Sell.AI Stock, Returns and Services also
// use "sellai_" names and must keep their data.
$transient_prefixes = [
    'sellai_daily_requests_', 'sellai_daylimit_', 'sellai_iplimit_', 'sellai_msgcount_',
    'sellai_guided_', 'sellai_hist_', 'sellai_intent_', 'sellai_lastcat_', 'sellai_price_',
    'sellai_shown_', 'sellai_sort_', 'sellai_stage_', 'sellai_qu_', 'sellai_lead_', 'sellai_trk_',
    'sellai_known_brands', 'sellai_store_term_map', 'sellai_token_index_running', 'sellai_cat_embeddings',
    'sellai_ai_synonym_map', 'sellai_enrichment_', 'sellai_store_facts', 'sellai_index_health', 'sellai_intent_cats',
    'sellai_pro_', // Sell.AI Chatbot Pro
];
foreach ( $transient_prefixes as $prefix ) {
    $like = $wpdb->esc_like( $prefix ) . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup, no caching appropriate.
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            '_transient_' . $like,
            '_transient_timeout_' . $like
        )
    );
}

/* ── 5. Remove per-user trial notice dismissal meta ─────────────── */
delete_metadata( 'user', 0, 'sellai_trial_notice_dismissed_days', '', true );

/* ── 6. Order attribution meta (posts storage and HPOS order tables) ── */
$order_meta_keys = [ '_sellai_session', '_sellai_tracked' ];
foreach ( $order_meta_keys as $meta_key ) {
    delete_metadata( 'post', 0, $meta_key, '', true );
}
$orders_meta_table = $wpdb->prefix . 'wc_orders_meta';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup, schema existence check.
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders_meta_table ) ) ) === $orders_meta_table ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup; table name is prefix + hardcoded string.
    $wpdb->query( $wpdb->prepare( "DELETE FROM `{$orders_meta_table}` WHERE meta_key IN ( %s, %s )", $order_meta_keys[0], $order_meta_keys[1] ) );
}
