<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap sellai-admin-wrap">

<?php
$is_enabled = (bool) SellAI_Options::get( 'global_enabled', 1 );
$toggle_url = wp_nonce_url(
    admin_url( 'admin.php?action=sellai_toggle_global&state=' . ( $is_enabled ? 0 : 1 ) ),
    'sellai_toggle_global'
);
if ( isset( $_GET['toggled'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
<div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'Chatbot status updated.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></div>
<?php endif; ?>

<!-- Top bar -->
<div class="sa-topbar">
    <div class="sa-topbar-left">
        <img src="<?php echo esc_url( plugins_url( 'admin/images/sellia-icon.svg', SELLAI_PLUGIN_FILE ) ); ?>" alt="Sell.AI" class="sa-topbar-logo-img">
        <div>
            <h1>Sell.AI <span class="sa-pill">v<?php echo esc_html( SELLAI_VERSION ); ?></span></h1>
            <div class="sa-topbar-sub">
                Sales Assistant
            </div>
        </div>
    </div>
    <div class="sa-topbar-right">
        <a href="<?php echo esc_url( $toggle_url ); ?>" class="sa-btn sa-btn-secondary">
            <?php echo $is_enabled ? esc_html__( 'Disable chatbot', 'sell-ai-chatbot-for-woocommerce' ) : esc_html__( 'Enable chatbot', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </a>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-settings' ) ); ?>" class="sa-btn sa-btn-primary">
            <?php esc_html_e( 'Settings', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </a>
    </div>
</div>

<?php if ( ! $health['api_key_set'] ) : ?>
<!-- Warning banner -->
<div class="sa-banner sa-banner-warn">
    <div class="sa-banner-icon">⚠️</div>
    <div class="sa-banner-body">
        <strong><?php esc_html_e( 'OpenAI API key missing', 'sell-ai-chatbot-for-woocommerce' ); ?></strong>
        <p><?php esc_html_e( 'The chatbot will not work.', 'sell-ai-chatbot-for-woocommerce' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-settings&tab=general' ) ); ?>"><?php esc_html_e( 'Add API key →', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
    </div>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-dashboard&run_wizard=1' ) ); ?>"
       class="sa-btn sa-btn-secondary" style="flex-shrink:0;">
        <?php esc_html_e( 'Run setup wizard', 'sell-ai-chatbot-for-woocommerce' ); ?>
    </a>
</div>
<?php endif; ?>

<!-- Stats -->
<div class="sa-stat-row">
    <div class="sa-stat">
        <div class="sa-stat-num"><?php echo number_format( $today_stats['conversations'] ?? 0 ); ?></div>
        <div class="sa-stat-lbl"><?php esc_html_e( 'Conversations today', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    </div>
    <div class="sa-stat">
        <div class="sa-stat-num"><?php echo number_format( $today_stats['messages'] ?? 0 ); ?></div>
        <div class="sa-stat-lbl"><?php esc_html_e( 'Messages', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    </div>
    <div class="sa-stat">
        <div class="sa-stat-num"><?php echo number_format( $today_stats['leads'] ?? 0 ); ?></div>
        <div class="sa-stat-lbl"><?php esc_html_e( 'New leads', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    </div>
    <div class="sa-stat">
        <div class="sa-stat-num accent"><?php echo esc_html( get_woocommerce_currency_symbol() . number_format( $today_stats['revenue'] ?? 0, 0 ) ); ?></div>
        <div class="sa-stat-lbl"><?php esc_html_e( 'Revenue', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    </div>
</div>

<?php
sellai_upgrade_banner(
    __( 'Pro Analytics', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'See conversion rates, top products, revenue attribution, and API cost over time — as charts, updated daily.', 'sell-ai-chatbot-for-woocommerce' ),
    '',
    __( 'Unlock analytics →', 'sell-ai-chatbot-for-woocommerce' )
);
?>

<!-- Main columns -->
<div class="sa-cols sa-cols-2">

    <!-- Health -->
    <div class="sa-card sa-col">
        <div class="sa-card-title"><?php esc_html_e( 'System', 'sell-ai-chatbot-for-woocommerce' ); ?></div>

        <div class="sa-health-item">
            <span class="sa-health-label"><?php esc_html_e( 'API Key', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <?php if ( $health['api_key_set'] ) : ?>
                <span class="sa-badge sa-badge-green"><?php esc_html_e( '● Configured', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <?php else : ?>
                <span class="sa-badge sa-badge-red"><?php esc_html_e( '● Missing', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <?php endif; ?>
        </div>

        <div class="sa-health-item">
            <span class="sa-health-label"><?php esc_html_e( 'Chatbot', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <?php if ( $health['chatbot_enabled'] ) : ?>
                <span class="sa-badge sa-badge-green"><?php esc_html_e( '● Active', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <?php else : ?>
                <span class="sa-badge sa-badge-red"><?php esc_html_e( '● Disabled', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <?php endif; ?>
        </div>

        <div class="sa-health-item">
            <span class="sa-health-label"><?php esc_html_e( 'Last activity', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <?php if ( ! empty( $health['last_log_date'] ) ) : ?>
                <span style="font-size:12px;color:var(--sa-text-2);"><?php echo esc_html( date_i18n( 'd.m.Y H:i', strtotime( $health['last_log_date'] ) ) ); ?></span>
            <?php else : ?>
                <span class="sa-badge sa-badge-gray"><?php esc_html_e( 'No data', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Quick nav -->
    <div class="sa-card sa-col">
        <div class="sa-card-title"><?php esc_html_e( 'Navigation', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
        <div class="sa-nav-grid">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-settings' ) ); ?>" class="sa-nav-item">
                <span class="sa-nav-icon"><span class="dashicons dashicons-admin-settings"></span></span><?php esc_html_e( 'Settings', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </a>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-data&tab=analytics' ) ); ?>" class="sa-nav-item">
                <span class="sa-nav-icon"><span class="dashicons dashicons-chart-bar"></span></span><?php esc_html_e( 'Analytics', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </a>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-data&tab=logs' ) ); ?>" class="sa-nav-item">
                <span class="sa-nav-icon"><span class="dashicons dashicons-editor-ul"></span></span><?php esc_html_e( 'Logs', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </a>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-data&tab=leads' ) ); ?>" class="sa-nav-item">
                <span class="sa-nav-icon"><span class="dashicons dashicons-email"></span></span><?php esc_html_e( 'Leads', 'sell-ai-chatbot-for-woocommerce' ); ?>
                <?php $nl = SellAI_Leads::count_new(); if ( $nl ) : ?>
                <span class="sa-nav-badge"><?php echo (int) $nl; ?></span>
                <?php endif; ?>
            </a>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-system&tab=tools' ) ); ?>" class="sa-nav-item">
                <span class="sa-nav-icon"><span class="dashicons dashicons-superhero"></span></span><?php esc_html_e( 'Enrichment', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </a>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-system&tab=diagnostics' ) ); ?>" class="sa-nav-item">
                <span class="sa-nav-icon"><span class="dashicons dashicons-admin-tools"></span></span><?php esc_html_e( 'Diagnostics', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </a>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-system&tab=tools' ) ); ?>" class="sa-nav-item">
                <span class="sa-nav-icon"><span class="dashicons dashicons-search"></span></span><?php esc_html_e( 'Maintenance', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </a>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-dashboard&run_wizard=1' ) ); ?>" class="sa-nav-item">
                <span class="sa-nav-icon"><span class="dashicons dashicons-welcome-learn-more"></span></span><?php esc_html_e( 'Setup Wizard', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </a>
        </div>
    </div>

</div>

<!-- Recent activity -->
<div class="sa-cols sa-cols-2">

    <!-- Last conversations -->
    <div class="sa-card sa-col">
        <div class="sa-card-header">
            <span class="sa-card-header-title"><?php esc_html_e( 'Recent conversations', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-data&tab=logs' ) ); ?>"><?php esc_html_e( 'View all →', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
        </div>
        <?php if ( ! empty( $recent_logs ) ) : ?>
            <?php foreach ( $recent_logs as $log ) : ?>
            <div class="sa-list-item">
                <div class="sa-list-item-header">
                    <span class="sa-list-item-id"><?php echo esc_html( substr( $log->session_id, 0, 8 ) ); ?>…</span>
                    <span class="sa-list-item-date"><?php echo esc_html( date_i18n( 'd.m H:i', strtotime( $log->started ) ) ); ?></span>
                </div>
                <div class="sa-list-item-text"><?php echo esc_html( mb_substr( $log->first_message ?? '—', 0, 90 ) ); ?><?php echo mb_strlen( $log->first_message ?? '' ) > 90 ? '…' : ''; ?></div>
            </div>
            <?php endforeach; ?>
        <?php else : ?>
        <div class="sa-list-empty">
            <div class="sa-list-empty-icon"><span class="dashicons dashicons-format-chat" style="font-size:32px;color:#ccc"></span></div>
            <?php esc_html_e( 'No conversations yet.', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Last leads -->
    <div class="sa-card sa-col">
        <div class="sa-card-header">
            <span class="sa-card-header-title"><?php esc_html_e( 'Recent leads', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-data&tab=leads' ) ); ?>"><?php esc_html_e( 'View all →', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
        </div>
        <?php if ( ! empty( $recent_leads ) ) : ?>
            <?php foreach ( $recent_leads as $lead ) : ?>
            <div class="sa-list-item">
                <div class="sa-list-item-header">
                    <a href="mailto:<?php echo esc_attr( $lead->email ); ?>" class="sa-list-item-email"><?php echo esc_html( $lead->email ); ?></a>
                    <span class="sa-list-item-date"><?php echo esc_html( date_i18n( 'd.m H:i', strtotime( $lead->created_at ) ) ); ?></span>
                </div>
                <div style="display:flex;align-items:center;gap:8px;margin-top:2px;">
                    <span class="sa-lead-badge sa-lead-<?php echo esc_attr( $lead->status ); ?>"><?php echo esc_html( ucfirst( $lead->status ) ); ?></span>
                    <span class="sa-list-item-text"><?php echo esc_html( mb_substr( $lead->context ?: '', 0, 60 ) ); ?><?php echo mb_strlen( $lead->context ?? '' ) > 60 ? '…' : ''; ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else : ?>
        <div class="sa-list-empty">
            <div class="sa-list-empty-icon"><span class="dashicons dashicons-email" style="font-size:32px;color:#ccc"></span></div>
            <?php esc_html_e( 'No leads yet.', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </div>
        <?php endif; ?>
    </div>

</div>

</div><!-- /.wrap -->
