<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php SellAI_Admin::page_header( 'sellai-search-ai', $tabs, (string) $tab ); ?>

<?php /* ╔═══ SEARCH INDEX ═══ */ if ( $tab === 'index' ) : ?>

<?php
$nonce_val = wp_create_nonce( 'sellai_admin_nonce' );
$ajaxurl   = admin_url( 'admin-ajax.php' );
$idx_stats = class_exists( 'SellAI_Search_Indexer' ) ? SellAI_Search_Indexer::get_health_stats() : [];
?>

<div class="sa-cols sa-cols-1">
<div class="sa-card sa-col">
    <div class="sa-card-title"><?php esc_html_e( 'Search index', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <p style="color:var(--sa-text-2);font-size:13px;margin:0 0 16px">
        <?php esc_html_e( 'Fast B-tree index. Rebuild after bulk enrichment or product import.', 'sell-ai-chatbot-for-woocommerce' ); ?>
    </p>

    <div style="background:var(--sa-bg);border-radius:8px;padding:14px 16px;margin-bottom:16px">
        <div style="display:grid;grid-template-columns:1fr auto;gap:6px 16px;align-items:center;font-size:13px">
            <span style="color:var(--sa-text-2)"><?php esc_html_e( 'Products in index', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <strong id="sellai-idx-products"><?php echo isset( $idx_stats['indexed_products'] ) ? esc_html( number_format_i18n( $idx_stats['indexed_products'] ) . ' / ' . number_format_i18n( $idx_stats['total_products'] ) ) : '—'; ?></strong>
            <span style="color:var(--sa-text-2)"><?php esc_html_e( 'Tokens', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <strong id="sellai-idx-tokens"><?php echo isset( $idx_stats['total_tokens'] ) ? esc_html( number_format_i18n( $idx_stats['total_tokens'] ) ) : '—'; ?></strong>
            <span style="color:var(--sa-text-2)"><?php esc_html_e( 'To synchronize', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
            <strong id="sellai-idx-stale" style="color:<?php echo empty( $idx_stats['stale_products'] ) ? '#16a34a' : '#dc2626'; ?>"><?php echo isset( $idx_stats['stale_products'] ) ? esc_html( number_format_i18n( $idx_stats['stale_products'] ) ) : '—'; ?></strong>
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
</div>
</div><!-- .sa-cols -->

<div class="sa-card" id="sellai-search-test">
    <h2><?php esc_html_e( 'Test the search', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <p class="description"><?php esc_html_e( 'Type a question as a customer would. You see the products the assistant gets and how each was found, so you can check synonyms, AI keywords and semantic search.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
    <form id="sellai-search-test-form" style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0;">
        <input type="search" id="sellai-search-test-q" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. a warm gift for dad', 'sell-ai-chatbot-for-woocommerce' ); ?>">
        <button type="submit" class="button button-primary"><?php esc_html_e( 'Search', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
    </form>
    <div id="sellai-search-test-out" aria-live="polite"></div>
</div>
<script>
jQuery(function($){
    var t = <?php echo wp_json_encode( [
        'searching' => __( 'Searching…', 'sell-ai-chatbot-for-woocommerce' ),
        'none'      => __( 'No products found.', 'sell-ai-chatbot-for-woocommerce' ),
        'synonyms'  => __( 'Synonyms used:', 'sell-ai-chatbot-for-woocommerce' ),
        'nosyn'     => __( 'No synonyms for these words.', 'sell-ai-chatbot-for-woocommerce' ),
        'product'   => __( 'Product', 'sell-ai-chatbot-for-woocommerce' ),
        'found'     => __( 'Found by', 'sell-ai-chatbot-for-woocommerce' ),
        'time'      => __( 'Search time:', 'sell-ai-chatbot-for-woocommerce' ),
        'error'     => __( 'Error:', 'sell-ai-chatbot-for-woocommerce' ),
    ] ); ?>;
    function esc(s){ return $('<div>').text(String(s)).html(); }
    $('#sellai-search-test-form').on('submit', function(e){
        e.preventDefault();
        var q = $('#sellai-search-test-q').val(), $o = $('#sellai-search-test-out').text(t.searching);
        $.post(SellAI_Admin.ajaxurl, { action: 'sellai_search_test', nonce: SellAI_Admin.nonce, q: q }, function(r){
            if (!r || !r.success) { $o.text(t.error + ' ' + (r && r.data && r.data.message ? r.data.message : '?')); return; }
            var d = r.data, h = '<p>' + (d.synonyms.length ? esc(t.synonyms) + ' <strong>' + esc(d.synonyms.join(', ')) + '</strong>' : esc(t.nosyn)) + ' · ' + esc(t.time) + ' ' + d.ms + ' ms</p>';
            if (!d.rows.length) { h += '<p><em>' + esc(t.none) + '</em></p>'; }
            else {
                h += '<table class="widefat striped"><thead><tr><th>' + esc(t.product) + '</th><th>' + esc(t.found) + '</th></tr></thead><tbody>';
                d.rows.forEach(function(row){ h += '<tr><td>' + (row.url ? '<a href="' + esc(row.url) + '">' + esc(row.name) + '</a>' : esc(row.name)) + '</td><td>' + esc(row.sources.join(', ') || '—') + '</td></tr>'; });
                h += '</tbody></table>';
            }
            $o.html(h);
        }).fail(function(){ $o.text(t.error + ' HTTP'); });
    });
});
</script>

<?php sellai_upgrade_banner(
    __( 'Semantic Search (RAG)', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'Keyword search only returns exact matches. Semantic Search understands intent: "something warm for winter" finds jackets, sweaters, fleeces — even if those words never appear in the query. Works on every conversation, no extra setup required.', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'Currently active: keyword search only.', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'Upgrade for semantic search →', 'sell-ai-chatbot-for-woocommerce' )
); ?>

<?php /* ╔═══ KNOWLEDGE BASE ═══ */ elseif ( $tab === 'knowledge' ) : ?>

    <?php SellAI_Admin_Knowledge::render(); ?>

<?php /* ╔═══ SYNONYMS ═══ */ elseif ( $tab === 'synonyms' ) : ?>

<?php
$nonce_val = wp_create_nonce( 'sellai_admin_nonce' );
$ajaxurl   = admin_url( 'admin-ajax.php' );
?>

<div class="sa-cols sa-cols-1">
<div class="sa-card sa-col">
    <div class="sa-card-title"><?php esc_html_e( 'Search synonyms', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <p style="color:var(--sa-text-2);font-size:13px;margin:0 0 12px">
        <?php esc_html_e( 'Synonym pairs expanding queries. E.g. "pendrive" → "flash drive, usb drive".', 'sell-ai-chatbot-for-woocommerce' ); ?>
    </p>

    <?php sellai_upgrade_banner(
        __( 'AI Synonym Auto-generate', 'sell-ai-chatbot-for-woocommerce' ),
        __( 'Pro scans your catalog and suggests hundreds of synonym pairs automatically — regional names, slang, abbreviations — so customers always find what they\'re looking for.', 'sell-ai-chatbot-for-woocommerce' )
    ); ?>
    <?php do_action( 'sellai_synonyms_ai_tools' ); ?>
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
</div><!-- .sa-cols -->

<?php sellai_upgrade_banner(
    __( 'AI Product Enrichment', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'Pro generates 8–15 search keywords for every product, in the product\'s own language, so the chatbot finds products by the words customers actually use — no manual work.', 'sell-ai-chatbot-for-woocommerce' ),
    '',
    __( 'Enrich my catalog →', 'sell-ai-chatbot-for-woocommerce' )
); ?>

<?php else :
    /**
     * Extension point: Pro renders content for any tab it added via the
     * sellai_search_ai_tabs filter (e.g. 'rag', 'enrichment'). No listeners
     * by default = unreachable, since $tab is only ever a key already
     * present in $tabs.
     */
    do_action( 'sellai_search_ai_render_tab', $tab );
endif; /* /tabs */ ?>

<?php SellAI_Admin::page_footer(); ?>
