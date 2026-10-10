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
    'sellai_conversations',
    'sellai_product_interest',
    'sellai_search_log',
    'sellai_search_index',
    'sellai_knowledge_base',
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
    'sellai_index_lock',
    'sellai_last_api_error',
    'sellai_rate_limits_migrated',
    'sellai_146_settings',
    'sellai_146_notice',
    'sellai_daily_limit_hit',
    'sellai_leads_schema',
    'sellai_conversations_schema',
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
];

foreach ( $cron_hooks as $hook ) {
    wp_clear_scheduled_hook( $hook );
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

// Also delete any sellai_* transients stored in the options table.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup, no caching appropriate.
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        '_transient_sellai_%',
        '_transient_timeout_sellai_%'
    )
);

/* ── 5. Remove per-user trial notice dismissal meta ─────────────── */
delete_metadata( 'user', 0, 'sellai_trial_notice_dismissed_days', '', true );
