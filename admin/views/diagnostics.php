<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit; ?>


<div class="wrap sellai-admin-wrap">

<h1 class="sellai-page-title">
    <span class="dashicons dashicons-heart"></span>
    <?php esc_html_e( 'Diagnostics', 'sell-ai-chatbot-for-woocommerce' ); ?>
    <span class="sellai-version">v<?php echo esc_html( SELLAI_VERSION ); ?></span>
</h1>

<?php
// ── Helpers ──
$sellai_diag_kses = [ 'span' => [ 'class' => [] ] ];
$dot_badge = function( $ok, $label_ok, $label_fail ) use ( &$sellai_diag_kses ) {
    $cls = $ok ? 'sellai-badge-green' : 'sellai-badge-red';
    $txt = $ok ? $label_ok : $label_fail;
    return wp_kses( '<span class="sellai-badge ' . esc_attr( $cls ) . '"><span class="sellai-dot"></span>' . $txt . '</span>', $sellai_diag_kses );
};

$tri_badge = function( $value, $label, $type = 'green' ) use ( &$sellai_diag_kses ) {
    $map = [ 'green' => 'sellai-badge-green', 'yellow' => 'sellai-badge-yellow', 'red' => 'sellai-badge-red', 'gray' => 'sellai-badge-gray' ];
    $cls = $map[ $type ] ?? 'sellai-badge-gray';
    return wp_kses( '<span class="sellai-badge ' . esc_attr( $cls ) . '"><span class="sellai-dot"></span>' . $label . '</span>', $sellai_diag_kses );
};

$pct_class = function( $pct ) {
    if ( $pct >= 80 ) return 'pct-high';
    if ( $pct >= 40 ) return 'pct-mid';
    return 'pct-low';
};

// ── Extract data from $diag ──
$php_version     = $diag['php_version']     ?? PHP_VERSION;
$php_ok          = version_compare( $php_version, '8.0', '>=' );
$wp_version      = $diag['wp_version']      ?? '';
$wc_version      = $diag['wc_version']      ?? '';
$api_key_set     = ! empty( $diag['api_key_set'] );
$chatbot_enabled = ! empty( $diag['chatbot_enabled'] );
$logging_enabled = ! empty( $diag['logging_enabled'] );
$model_name      = $diag['model_name']      ?? 'gpt-4o';
$log_retention   = $diag['log_retention']    ?? '30';

$db_tables       = $diag['db_tables']       ?? [];
$cron_jobs       = $diag['cron_jobs']       ?? [];

$plugin_version  = $diag['plugin_version']  ?? ( defined( 'SELLAI_VERSION' ) ? SELLAI_VERSION : '-' );
$memory_limit    = $diag['memory_limit']    ?? '';
$max_exec_time   = $diag['max_execution_time'] ?? '';
$upload_max      = $diag['upload_max_size'] ?? '';
$nonce           = $diag['nonce']           ?? '';
?>

<!-- ═══════════ 1. System status ═══════════ -->
<div class="sellai-card">
    <h2><?php esc_html_e( 'System status', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <table class="sellai-diag-table">
        <tr>
            <th><?php esc_html_e( 'PHP version', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <?php echo esc_html( $php_version ); ?>
                &nbsp;<?php echo wp_kses( $dot_badge( $php_ok, esc_html__( 'OK', 'sell-ai-chatbot-for-woocommerce' ), esc_html__( 'Required >= 8.0', 'sell-ai-chatbot-for-woocommerce' ) ), $sellai_diag_kses ); ?>
            </td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'WordPress version', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td><?php echo esc_html( $wp_version ); ?></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'WooCommerce version', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <?php if ( $wc_version ) : ?>
                    <?php echo esc_html( $wc_version ); ?>
                <?php else : ?>
                    <?php echo wp_kses( $tri_badge( '', esc_html__( 'Not detected', 'sell-ai-chatbot-for-woocommerce' ), 'red' ), $sellai_diag_kses ); ?>
                <?php endif; ?>
            </td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'OpenAI API key', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td><?php echo wp_kses( $dot_badge( $api_key_set, esc_html__( 'Configured', 'sell-ai-chatbot-for-woocommerce' ), esc_html__( 'Not configured', 'sell-ai-chatbot-for-woocommerce' ) ), $sellai_diag_kses ); ?></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'API connection test', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <button type="button" class="button button-small" id="sellai-diag-test-api"
                        data-nonce="<?php echo esc_attr( $nonce ); ?>">
                    <?php esc_html_e( 'Test connection', 'sell-ai-chatbot-for-woocommerce' ); ?>
                </button>
                <span id="sellai-api-test-result"></span>
            </td>
        </tr>
    </table>
</div>

<!-- ═══════════ 2. Plugin status ═══════════ -->
<div class="sellai-card">
    <h2><?php esc_html_e( 'Plugin status', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <table class="sellai-diag-table">
        <tr>
            <th><?php esc_html_e( 'Chatbot', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td><?php echo wp_kses( $dot_badge( $chatbot_enabled, esc_html__( 'Enabled', 'sell-ai-chatbot-for-woocommerce' ), esc_html__( 'Disabled', 'sell-ai-chatbot-for-woocommerce' ) ), $sellai_diag_kses ); ?></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Logging', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td><?php echo wp_kses( $dot_badge( $logging_enabled, esc_html__( 'Enabled', 'sell-ai-chatbot-for-woocommerce' ), esc_html__( 'Disabled', 'sell-ai-chatbot-for-woocommerce' ) ), $sellai_diag_kses ); ?></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Active OpenAI model', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td><code><?php echo esc_html( $model_name ); ?></code></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Log retention', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td><?php echo esc_html( $log_retention ); ?> <?php esc_html_e( 'days', 'sell-ai-chatbot-for-woocommerce' ); ?></td>
        </tr>
    </table>
</div>

<!-- ═══════════ 3. Database tables ═══════════ -->
<div class="sellai-card">
    <h2><?php esc_html_e( 'Database tables', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <table class="sellai-diag-table">
        <tr>
            <th style="width:35%"><?php esc_html_e( 'Table', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <th style="width:25%"><?php esc_html_e( 'Rows', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <th><?php esc_html_e( 'Size (est.)', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
        </tr>
        <?php
        $table_defs = [
            'sellai_chat_logs'   => __( 'Chat logs', 'sell-ai-chatbot-for-woocommerce' ),
            'sellai_conversions' => __( 'Conversions', 'sell-ai-chatbot-for-woocommerce' ),
            'sellai_leads'       => __( 'Leads', 'sell-ai-chatbot-for-woocommerce' ),
        ];
        // Extension point (I): Pro can register extra managed tables (e.g. sellai_embeddings).
        // No listeners by default = the current table list is displayed unchanged.
        foreach ( apply_filters( 'sellai_managed_tables', array_keys( $table_defs ) ) as $__managed_table ) {
            if ( ! isset( $table_defs[ $__managed_table ] ) ) {
                $table_defs[ $__managed_table ] = $__managed_table;
            }
        }
        foreach ( $table_defs as $key => $label ) :
            $info  = $db_tables[ $key ] ?? [];
            $rows  = isset( $info['rows'] )  ? number_format( (int) $info['rows'] )  : '—';
            $size  = isset( $info['size'] )  ? esc_html( $info['size'] )              : '—';
            $exists = isset( $info['exists'] ) ? $info['exists'] : true;
        ?>
        <tr>
            <td>
                <code><?php echo esc_html( $key ); ?></code>
                <br><small style="color:#6b7280"><?php echo esc_html( $label ); ?></small>
                <?php if ( ! $exists ) : ?>
                    &nbsp;<?php echo wp_kses( $tri_badge( '', esc_html__( 'Table missing', 'sell-ai-chatbot-for-woocommerce' ), 'red' ), $sellai_diag_kses ); ?>
                <?php endif; ?>
            </td>
            <td><?php echo esc_html( $rows ); ?></td>
            <td><?php echo esc_html( $size ); ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>

<!-- ═══════════ 4. Cron jobs ═══════════ -->
<div class="sellai-card">
    <h2><?php esc_html_e( 'Cron jobs', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <table class="sellai-diag-table">
        <?php
        $cron_defs = [
            'sellai_cleanup_old_logs' => __( 'Old logs cleanup', 'sell-ai-chatbot-for-woocommerce' ),
        ];
        foreach ( $cron_defs as $hook => $label ) :
            $info     = $cron_jobs[ $hook ] ?? [];
            $next_run = $info['next_run'] ?? null;
            $active   = ! empty( $info['scheduled'] );
        ?>
        <tr>
            <th>
                <code><?php echo esc_html( $hook ); ?></code>
                <br><small style="color:#6b7280"><?php echo esc_html( $label ); ?></small>
            </th>
            <td>
                <?php if ( $active && $next_run ) : ?>
                    <?php echo wp_kses( $tri_badge( '', esc_html__( 'Scheduled', 'sell-ai-chatbot-for-woocommerce' ), 'green' ), $sellai_diag_kses ); ?>
                    <br><small style="color:#6b7280"><?php esc_html_e( 'Next run:', 'sell-ai-chatbot-for-woocommerce' ); ?> <?php echo esc_html( $next_run ); ?></small>
                <?php elseif ( $active ) : ?>
                    <?php echo wp_kses( $tri_badge( '', esc_html__( 'Scheduled', 'sell-ai-chatbot-for-woocommerce' ), 'green' ), $sellai_diag_kses ); ?>
                <?php else : ?>
                    <?php echo wp_kses( $tri_badge( '', esc_html__( 'Not scheduled', 'sell-ai-chatbot-for-woocommerce' ), 'gray' ), $sellai_diag_kses ); ?>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>

<!-- ═══════════ 5. Debug information ═══════════ -->
<div class="sellai-card">
    <h2 class="sellai-debug-toggle" id="sellai-debug-toggle">
        <span class="dashicons dashicons-arrow-right-alt2"></span>
        <?php esc_html_e( 'Debug information', 'sell-ai-chatbot-for-woocommerce' ); ?>
    </h2>
    <div class="sellai-debug-body" id="sellai-debug-body">
        <table class="sellai-diag-table">
            <tr>
                <th><?php esc_html_e( 'Plugin version', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                <td><code><?php echo esc_html( $plugin_version ); ?></code></td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'WordPress memory limit', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                <td><code><?php echo esc_html( $memory_limit ); ?></code></td>
            </tr>
            <tr>
                <th>PHP max_execution_time</th>
                <td><code><?php echo esc_html( $max_exec_time ); ?>s</code></td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'WordPress max upload size', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                <td><code><?php echo esc_html( $upload_max ); ?></code></td>
            </tr>
        </table>
    </div>
</div>

<!-- ═══════════ 6. Search Debug Reports ═══════════ -->
<div class="sellai-card">
    <h2><?php esc_html_e( 'Search debug reports', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <?php
    $search_debug_on = class_exists( 'SellAI_Options' ) && (bool) SellAI_Options::get( 'search_debug', false );
    $debugger_exists = class_exists( 'SellAI_Search_Debugger' );
    ?>
    <?php if ( ! $search_debug_on ) : ?>
        <p style="color:#6b7280">
            <?php /* translators: %s: URL to settings page */ printf(
                wp_kses( __( 'Debug mode is <strong>disabled</strong>. Enable it in <a href="%s">Settings → Advanced</a> to log detailed reports for every search.', 'sell-ai-chatbot-for-woocommerce' ), [ 'strong' => [], 'a' => [ 'href' => [] ] ] ),
                esc_url( admin_url( 'admin.php?page=sellai-settings&tab=advanced' ) )
            ); ?>
        </p>
    <?php else : ?>
        <p>
            <?php echo wp_kses( __( 'Debug mode is <strong style="color:#16a34a">active</strong>. Every search saves a full report: tokens, candidate sources, detailed product scoring.', 'sell-ai-chatbot-for-woocommerce' ), [ 'strong' => [ 'style' => [] ] ] ); ?>
            <button type="button" class="button button-small" id="sellai-debug-refresh-btn"
                    data-nonce="<?php echo esc_attr( wp_create_nonce( 'sellai_admin_nonce' ) ); ?>"
                    style="margin-left:8px"><?php esc_html_e( 'Refresh', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
        </p>
        <div id="sellai-debug-reports-wrap">
            <p style="color:#6b7280;font-style:italic"><?php esc_html_e( 'Click "Refresh" to load the latest reports.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
        </div>
    <?php endif; ?>
</div>

</div><!-- .wrap -->
