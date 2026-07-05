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
    <?php foreach ( [ 'tools' => __( 'Tools', 'sell-ai-chatbot-for-woocommerce' ), 'diagnostics' => __( 'Diagnostics', 'sell-ai-chatbot-for-woocommerce' ) ] as $slug => $label ) : ?>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-system&tab=' . $slug ) ); ?>"
       class="<?php echo esc_attr( $tab === $slug ? 'active' : '' ); ?>">
        <?php echo esc_html( $label ); ?>
    </a>
    <?php endforeach; ?>
</div>

<?php /* ╔═══ TOOLS ═══ */ if ( $tab === 'tools' ) : ?>

<?php
$nonce_val = wp_create_nonce( 'sellai_admin_nonce' );
$ajaxurl   = admin_url( 'admin-ajax.php' );
?>

<?php
sellai_upgrade_banner(
    __( 'AI Product Enrichment', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'Pro auto-generates SEO keywords, long-tail search terms, and rich descriptions for your entire catalog — in minutes, no manual work.', 'sell-ai-chatbot-for-woocommerce' ),
    '',
    __( 'Enrich my catalog →', 'sell-ai-chatbot-for-woocommerce' )
);
?>

<div class="sa-cols sa-cols-1">

<!-- ── Search Maintenance ── -->
<div class="sa-card sa-col">
    <div class="sa-card-title"><?php esc_html_e( 'Search index', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <p style="color:var(--sa-text-2);font-size:13px;margin:0 0 16px">
        <?php esc_html_e( 'Fast B-tree index. Rebuild after bulk enrichment or product import.', 'sell-ai-chatbot-for-woocommerce' ); ?>
    </p>

    <div style="background:var(--sa-bg);border-radius:8px;padding:14px 16px;margin-bottom:16px">
        <div style="display:grid;grid-template-columns:1fr auto;gap:6px 16px;align-items:center;font-size:13px">
            <span style="color:var(--sa-text-2)"><?php esc_html_e( 'Products in index', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <strong id="sellai-idx-products">—</strong>
            <span style="color:var(--sa-text-2)"><?php esc_html_e( 'Tokens', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <strong id="sellai-idx-tokens">—</strong>
            <span style="color:var(--sa-text-2)"><?php esc_html_e( 'To synchronize', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <strong id="sellai-idx-stale" style="color:#dc2626">—</strong>
        </div>
        <button type="button" id="sellai-idx-status-btn" class="sa-btn" style="margin-top:12px;font-size:12px;padding:5px 12px">
            <?php esc_html_e( 'Check status', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </button>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
        <button type="button" id="sellai-idx-rebuild-btn" class="sa-btn sa-btn-primary">
            <?php esc_html_e( 'Rebuild index', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </button>
        <button type="button" id="sellai-idx-reconcile-btn" class="sa-btn">
            <?php esc_html_e( 'Synchronize', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </button>
        <button type="button" id="sellai-idx-clear-lock-btn" class="sa-btn" style="display:none">
            <?php esc_html_e( 'Clear lock', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </button>
    </div>

    <div id="sellai-idx-msg" style="display:none;padding:10px 14px;border-radius:8px;font-size:13px"></div>

    <!-- Synonym Manager -->
    <div style="margin-top:24px;padding-top:20px;border-top:1px solid var(--sa-border)">
        <div class="sa-card-title" style="margin-bottom:12px"><?php esc_html_e( 'Search synonyms', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
        <p style="color:var(--sa-text-2);font-size:13px;margin:0 0 12px">
            <?php esc_html_e( 'Synonym pairs expanding queries. E.g. "pendrive" → "flash drive, usb drive".', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </p>

        <?php sellai_upgrade_banner(
            __( 'AI Synonym Auto-generate', 'sell-ai-chatbot-for-woocommerce' ),
            __( 'Pro scans your catalog and suggests hundreds of synonym pairs automatically — regional names, slang, abbreviations — so customers always find what they\'re looking for.', 'sell-ai-chatbot-for-woocommerce' )
        ); ?>
        <div id="sellai-syn-autogen-msg" style="display:none;margin-bottom:12px;padding:10px 14px;border-radius:8px;font-size:13px"></div>

        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:12px">
            <input type="text" id="sellai-syn-term" placeholder="<?php esc_attr_e( 'Main term (e.g. pendrive)', 'sell-ai-chatbot-for-woocommerce' ); ?>"
                   style="flex:1;min-width:120px;padding:7px 10px;border:1px solid var(--sa-border);border-radius:6px;font-size:13px">
            <input type="text" id="sellai-syn-related" placeholder="<?php esc_attr_e( 'Synonyms (comma-separated)', 'sell-ai-chatbot-for-woocommerce' ); ?>"
                   style="flex:2;min-width:160px;padding:7px 10px;border:1px solid var(--sa-border);border-radius:6px;font-size:13px">
            <select id="sellai-syn-lang" style="padding:7px 10px;border:1px solid var(--sa-border);border-radius:6px;font-size:13px">
                <option value=""><?php esc_html_e( 'All', 'sell-ai-chatbot-for-woocommerce' ); ?></option>
                <option value="pl">PL</option>
                <option value="en">EN</option>
                <option value="de">DE</option>
            </select>
            <input type="hidden" id="sellai-syn-edit-id" value="0">
            <button type="button" id="sellai-syn-save-btn" class="sa-btn sa-btn-primary" style="white-space:nowrap"><?php esc_html_e( '+ Add', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
            <button type="button" id="sellai-syn-cancel-btn" class="sa-btn" style="display:none"><?php esc_html_e( 'Cancel', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
        </div>
        <span id="sellai-syn-msg" style="font-size:13px;display:block;margin-bottom:8px;min-height:18px"></span>

        <button type="button" id="sellai-syn-load-btn" class="sa-btn" style="font-size:12px;padding:5px 12px;margin-bottom:12px">
            <?php esc_html_e( 'Load synonym list', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </button>

        <table id="sellai-syn-table" style="display:none;width:100%;border-collapse:collapse;font-size:12px">
            <thead>
                <tr style="border-bottom:1px solid var(--sa-border)">
                    <th style="text-align:left;padding:6px 8px;color:var(--sa-text-2);font-weight:500"><?php esc_html_e( 'Term', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                    <th style="text-align:left;padding:6px 8px;color:var(--sa-text-2);font-weight:500"><?php esc_html_e( 'Synonyms', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                    <th style="text-align:left;padding:6px 8px;color:var(--sa-text-2);font-weight:500;width:50px"><?php esc_html_e( 'Language', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                    <th style="text-align:left;padding:6px 8px;color:var(--sa-text-2);font-weight:500;width:80px"><?php esc_html_e( 'Actions', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                </tr>
            </thead>
            <tbody id="sellai-syn-tbody"></tbody>
        </table>
        <p id="sellai-syn-empty" style="display:none;color:var(--sa-text-2);font-style:italic;font-size:13px"><?php esc_html_e( 'No synonyms.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
    </div>

</div>

</div><!-- .sa-cols -->

<?php sellai_upgrade_banner(
    __( 'Semantic Search (RAG)', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'Keyword search only returns exact matches. Semantic Search understands intent: "something warm for winter" finds jackets, sweaters, fleeces — even if those words never appear in the query. Works on every conversation, no extra setup required.', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'Currently active: keyword search only.', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'Upgrade for semantic search →', 'sell-ai-chatbot-for-woocommerce' )
); ?>

<?php /* ╔═══ DIAGNOSTICS ═══ */ elseif ( $tab === 'diagnostics' ) : ?>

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
            'sellai_knowledge_base'=> __( 'Knowledge base', 'sell-ai-chatbot-for-woocommerce' ),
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

<?php endif; /* /tabs */ ?>

</div><!-- .wrap -->