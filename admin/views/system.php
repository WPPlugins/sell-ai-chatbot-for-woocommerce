<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap sellai-admin-wrap">

<div class="sa-topbar">
    <div class="sa-topbar-left">
        <img src="<?php echo esc_url( plugins_url( 'admin/images/sellia-icon.svg', SELLAI_PLUGIN_FILE ) ); ?>" alt="Sell.AI" class="sa-topbar-logo-img">
        <div><h1><?php esc_html_e( 'System', 'sell-ai-chatbot-for-woocommerce' ); ?></h1></div>
    </div>
    <div class="sa-topbar-right">
        <span style="font-size:12px;color:var(--sa-text-2)">v<?php echo esc_html( SELLAI_VERSION ); ?></span>
    </div>
</div>

<div class="sa-tab-nav">
    <?php foreach ( $tabs as $slug => $label ) : ?>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-system&tab=' . $slug ) ); ?>"
       class="<?php echo esc_attr( $tab === $slug ? 'active' : '' ); ?>">
        <?php echo esc_html( $label ); ?>
    </a>
    <?php endforeach; ?>
</div>

<?php /* ╔═══ DIAGNOSTICS ═══ */ if ( $tab === 'diagnostics' ) : ?>

<?php
$nonce_val = wp_create_nonce( 'sellai_admin_nonce' );
$php_ok    = version_compare( $diag['php_version'], '8.0', '>=' );
$sellai_badge_kses = [ 'span' => [ 'style' => [] ] ];
$badge = function( $ok, $yes, $no ) use ( &$sellai_badge_kses ) {
    $bg  = $ok ? '#dcfce7' : '#fef2f2';
    $clr = $ok ? '#166534' : '#991b1b';
    $dot = $ok ? '#16a34a' : '#dc2626';
    $html = '<span style="display:inline-flex;align-items:center;gap:5px;padding:2px 10px;border-radius:20px;font-size:11px;font-weight:600;background:' . esc_attr( $bg ) . ';color:' . esc_attr( $clr ) . '"><span style="width:7px;height:7px;border-radius:50%;background:' . esc_attr( $dot ) . ';flex-shrink:0"></span>' . ( $ok ? $yes : $no ) . '</span>';
    return wp_kses( $html, $sellai_badge_kses );
};
?>

<div class="sa-cols sa-cols-1">
<div class="sa-card sa-col">
    <div class="sa-card-title"><?php esc_html_e( 'Environment', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0;color:var(--sa-text-2);width:45%">PHP</td>
            <td style="padding:9px 0"><?php echo esc_html( $diag['php_version'] ); ?> <?php echo wp_kses( $badge( $php_ok, esc_html__( 'OK', 'sell-ai-chatbot-for-woocommerce' ), esc_html__( 'Required ≥ 8.0', 'sell-ai-chatbot-for-woocommerce' ) ), $sellai_badge_kses ); ?></td>
        </tr>
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0;color:var(--sa-text-2)">WordPress</td>
            <td style="padding:9px 0"><?php echo esc_html( $diag['wp_version'] ); ?></td>
        </tr>
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0;color:var(--sa-text-2)">WooCommerce</td>
            <td style="padding:9px 0"><?php echo esc_html( $diag['wc_version'] ?: __( '— (not detected)', 'sell-ai-chatbot-for-woocommerce' ) ); ?></td>
        </tr>
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0;color:var(--sa-text-2)"><?php esc_html_e( 'Plugin', 'sell-ai-chatbot-for-woocommerce' ); ?></td>
            <td style="padding:9px 0"><code><?php echo esc_html( $diag['plugin_version'] ); ?></code></td>
        </tr>
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0;color:var(--sa-text-2)"><?php esc_html_e( 'Memory limit', 'sell-ai-chatbot-for-woocommerce' ); ?></td>
            <td style="padding:9px 0"><code><?php echo esc_html( $diag['memory_limit'] ); ?></code></td>
        </tr>
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0;color:var(--sa-text-2)"><?php esc_html_e( 'Max. execution time', 'sell-ai-chatbot-for-woocommerce' ); ?></td>
            <td style="padding:9px 0"><code><?php echo esc_html( $diag['max_exec_time'] ); ?>s</code></td>
        </tr>
        <tr>
            <td style="padding:9px 0;color:var(--sa-text-2)"><?php esc_html_e( 'Max. upload', 'sell-ai-chatbot-for-woocommerce' ); ?></td>
            <td style="padding:9px 0"><code><?php echo esc_html( $diag['upload_max'] ); ?></code></td>
        </tr>
    </table>
</div>

<div class="sa-card sa-col">
    <div class="sa-card-title"><?php esc_html_e( 'Plugin status', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0;color:var(--sa-text-2);width:45%"><?php esc_html_e( 'OpenAI API key', 'sell-ai-chatbot-for-woocommerce' ); ?></td>
            <td style="padding:9px 0"><?php echo wp_kses( $badge( $diag['api_key_set'], esc_html__( 'Configured', 'sell-ai-chatbot-for-woocommerce' ), esc_html__( 'Missing', 'sell-ai-chatbot-for-woocommerce' ) ), $sellai_badge_kses ); ?></td>
        </tr>
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0;color:var(--sa-text-2)"><?php esc_html_e( 'Connection test', 'sell-ai-chatbot-for-woocommerce' ); ?></td>
            <td style="padding:9px 0">
                <button type="button" id="sa-diag-test-api" class="sa-btn" style="font-size:11px;padding:4px 10px"
                        data-nonce="<?php echo esc_attr( $nonce_val ); ?>"><?php esc_html_e( 'Test', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                <span id="sa-api-test-result" style="margin-left:8px;font-size:12px;font-weight:600"></span>
            </td>
        </tr>
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0;color:var(--sa-text-2)">Chatbot</td>
            <td style="padding:9px 0"><?php echo wp_kses( $badge( $diag['chatbot_enabled'], esc_html__( 'Enabled', 'sell-ai-chatbot-for-woocommerce' ), esc_html__( 'Disabled', 'sell-ai-chatbot-for-woocommerce' ) ), $sellai_badge_kses ); ?></td>
        </tr>
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0;color:var(--sa-text-2)"><?php esc_html_e( 'AI model', 'sell-ai-chatbot-for-woocommerce' ); ?></td>
            <td style="padding:9px 0"><code><?php echo esc_html( $diag['model'] ); ?></code></td>
        </tr>
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0;color:var(--sa-text-2)"><?php esc_html_e( 'Cron: logs', 'sell-ai-chatbot-for-woocommerce' ); ?></td>
            <td style="padding:9px 0">
                <?php if ( $diag['cron_cleanup'] ): ?>
                    <?php echo wp_kses( $badge( true, esc_html__( 'Scheduled', 'sell-ai-chatbot-for-woocommerce' ), '' ), $sellai_badge_kses ); ?>
                    <span style="font-size:11px;color:var(--sa-text-2);margin-left:6px"><?php echo esc_html( date_i18n( 'Y-m-d H:i', $diag['cron_cleanup'] ) ); ?></span>
                <?php else: ?>
                    <?php echo wp_kses( $badge( false, '', esc_html__( 'Not scheduled', 'sell-ai-chatbot-for-woocommerce' ) ), $sellai_badge_kses ); ?>
                <?php endif; ?>
            </td>
        </tr>
    </table>
</div>
</div><!-- .sa-cols -->

<div class="sa-card">
    <div class="sa-card-title"><?php esc_html_e( 'Database tables', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <table style="width:100%;border-collapse:collapse;font-size:13px">
        <thead>
            <tr style="border-bottom:1px solid var(--sa-border)">
                <th style="text-align:left;padding:8px 0;color:var(--sa-text-2);font-weight:500"><?php esc_html_e( 'Table', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                <th style="text-align:left;padding:8px 0;color:var(--sa-text-2);font-weight:500"><?php esc_html_e( 'Rows', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                <th style="text-align:left;padding:8px 0;color:var(--sa-text-2);font-weight:500"><?php esc_html_e( 'Size', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                <th style="text-align:left;padding:8px 0;color:var(--sa-text-2);font-weight:500"><?php esc_html_e( 'Status', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php
        $tbl_labels = [
            'sellai_chat_logs'    => __( 'Chat logs', 'sell-ai-chatbot-for-woocommerce' ),
            'sellai_conversions'  => __( 'Conversions', 'sell-ai-chatbot-for-woocommerce' ),
            'sellai_leads'        => __( 'Leads', 'sell-ai-chatbot-for-woocommerce' ),
            'sellai_search_index' => __( 'Search index', 'sell-ai-chatbot-for-woocommerce' ),
            // The knowledge base is an option (SellAI_Knowledge_Base::OPTION_KEY), not a table.
        ];
        // Extension point (I): Pro can register extra managed tables (e.g. sellai_embeddings).
        // No listeners by default = the current table list is displayed unchanged.
        foreach ( apply_filters( 'sellai_managed_tables', array_keys( $tbl_labels ) ) as $__managed_table ) {
            if ( ! isset( $tbl_labels[ $__managed_table ] ) ) {
                $tbl_labels[ $__managed_table ] = $__managed_table;
            }
        }
        foreach ( $tbl_labels as $key => $label ) :
            $info   = $diag['tables'][ $key ] ?? [];
            $exists = $info['exists'] ?? false;
            $rows   = $exists ? number_format( (int)( $info['rows'] ?? 0 ) ) : '—';
            $size   = $exists ? ( $info['size_mb'] . ' MB' ) : '—';
        ?>
        <tr style="border-bottom:1px solid var(--sa-border)">
            <td style="padding:9px 0">
                <code><?php echo esc_html( $key ); ?></code>
                <span style="color:var(--sa-text-2);font-size:11px;margin-left:6px"><?php echo esc_html( $label ); ?></span>
            </td>
            <td style="padding:9px 0"><?php echo esc_html( $rows ); ?></td>
            <td style="padding:9px 0"><?php echo esc_html( $size ); ?></td>
            <td style="padding:9px 0"><?php echo wp_kses( $badge( $exists, esc_html__( 'OK', 'sell-ai-chatbot-for-woocommerce' ), esc_html__( 'Table missing', 'sell-ai-chatbot-for-woocommerce' ) ), $sellai_badge_kses ); ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php
$search_debug_on = class_exists( 'SellAI_Options' ) && (bool) SellAI_Options::get( 'search_debug', false );
?>
<div class="sa-card">
    <div class="sa-card-title"><?php esc_html_e( 'Search debug reports', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <?php if ( ! $search_debug_on ) : ?>
        <p style="color:var(--sa-text-2);font-size:13px;margin:0">
            <?php /* translators: %s: URL to settings page */ printf( wp_kses( __( 'Enable it in <a href="%s">Settings → Advanced</a> to record search reports.', 'sell-ai-chatbot-for-woocommerce' ), [ 'a' => [ 'href' => [] ] ] ), esc_url( admin_url( 'admin.php?page=sellai-settings&tab=advanced' ) ) ); ?>
        </p>
    <?php else : ?>
        <p style="font-size:13px;margin:0 0 12px">
            <?php esc_html_e( 'Debug mode', 'sell-ai-chatbot-for-woocommerce' ); ?> <strong style="color:#16a34a"><?php esc_html_e( 'active', 'sell-ai-chatbot-for-woocommerce' ); ?></strong> — <?php esc_html_e( 'each search saves a full report.', 'sell-ai-chatbot-for-woocommerce' ); ?>
            <button type="button" id="sa-debug-refresh" class="sa-btn" style="font-size:12px;padding:5px 12px;margin-left:8px"
                    data-nonce="<?php echo esc_attr( wp_create_nonce( 'sellai_admin_nonce' ) ); ?>"><?php esc_html_e( 'Refresh', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
        </p>
        <div id="sa-debug-reports-wrap">
            <p style="color:var(--sa-text-2);font-style:italic;font-size:13px"><?php esc_html_e( 'Click "Refresh" to load recent reports.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
        </div>
    <?php endif; ?>
</div>

<?php else :
    /**
     * Extension point: Pro renders content for any tab it added via the
     * sellai_system_tabs filter (e.g. 'license'). No listeners by default =
     * unreachable, since $tab is only ever a key already present in $tabs.
     */
    do_action( 'sellai_system_render_tab', $tab, $diag );
endif; /* /tabs */ ?>

</div><!-- .wrap -->