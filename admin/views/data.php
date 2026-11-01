<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap sellai-admin-wrap">

<div class="sa-topbar">
    <div class="sa-topbar-left">
        <img src="<?php echo esc_url( plugins_url( 'admin/images/sellia-icon.svg', SELLAI_PLUGIN_FILE ) ); ?>" alt="Sell.AI" class="sa-topbar-logo-img">
        <div><h1><?php esc_html_e( 'Analytics', 'sell-ai-chatbot-for-woocommerce' ); ?></h1></div>
    </div>
    <div class="sa-topbar-right"></div>
</div>

<!-- Tab nav -->
<div class="sa-tab-nav">
    <?php foreach ( $tabs as $slug => $label ) : ?>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-data&tab=' . $slug ) ); ?>"
       class="<?php echo esc_attr( $tab === $slug ? 'active' : '' ); ?>">
        <?php echo esc_html( $label ); ?>
        <?php if ( $slug === 'leads' ) : $nl = SellAI_Leads::count_new(); if ($nl) : ?><span style="background:var(--sa-red);color:#fff;font-size:10px;padding:1px 5px;border-radius:8px;margin-left:4px;"><?php echo (int) $nl; ?></span><?php endif; endif; ?>
    </a>
    <?php endforeach; ?>
</div>

<?php
sellai_upgrade_banner(
    __( 'Pro Analytics', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'See conversion rates, top products by click-through, revenue attributed to the chatbot, and API cost over time — as charts.', 'sell-ai-chatbot-for-woocommerce' ),
    '',
    __( 'Unlock analytics →', 'sell-ai-chatbot-for-woocommerce' )
);
?>

<?php /* ═══════════ LOGS ═══════════ */ if ( $tab === 'logs' ) : ?>

<div class="sa-card sellai-logs-filter-card">
    <form method="get" action="" class="sellai-logs-filter-form">
        <input type="hidden" name="page" value="sellai-data">
        <input type="hidden" name="tab"  value="logs">
        <div class="sellai-filter-group">
            <label class="sellai-filter-label"><?php esc_html_e( 'Role', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
            <select name="role_filter" class="sellai-filter-input">
                <option value=""        <?php selected($filters['role_filter']??'',''); ?>>— <?php esc_html_e( 'all', 'sell-ai-chatbot-for-woocommerce' ); ?> —</option>
                <option value="user"    <?php selected($filters['role_filter']??'','user'); ?>><?php esc_html_e( 'Customer', 'sell-ai-chatbot-for-woocommerce' ); ?></option>
                <option value="assistant" <?php selected($filters['role_filter']??'','assistant'); ?>>AI</option>
            </select>
        </div>
        <div class="sellai-filter-group">
            <label class="sellai-filter-label"><?php esc_html_e( 'From', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
            <input type="date" name="date_from" value="<?php echo esc_attr($filters['date_from']??''); ?>" class="sellai-filter-input">
        </div>
        <div class="sellai-filter-group">
            <label class="sellai-filter-label"><?php esc_html_e( 'To', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
            <input type="date" name="date_to" value="<?php echo esc_attr($filters['date_to']??''); ?>" class="sellai-filter-input">
        </div>
        <div class="sellai-filter-group sellai-filter-search">
            <label class="sellai-filter-label"><?php esc_html_e( 'Search', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
            <input type="text" name="s" value="<?php echo esc_attr($filters['search']??''); ?>"
                   placeholder="<?php esc_attr_e( 'Search in messages…', 'sell-ai-chatbot-for-woocommerce' ); ?>"
                   class="sellai-filter-input sellai-filter-text">
        </div>
        <div class="sellai-filter-actions">
            <button type="submit" class="sa-btn sa-btn-primary"><?php esc_html_e( 'Filter', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
            <a href="<?php echo esc_url(admin_url('admin.php?page=sellai-data&tab=logs')); ?>" class="sa-btn sa-btn-secondary"><?php esc_html_e( 'Clear', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
        </div>
    </form>
</div>

<?php if ( empty( $logs ) ) : ?>
<div class="sa-card"><div class="sa-list-empty"><div class="sa-list-empty-icon"><span class="dashicons dashicons-format-chat" style="font-size:32px;color:#ccc"></span></div><?php esc_html_e( 'No conversations yet.', 'sell-ai-chatbot-for-woocommerce' ); ?></div></div>
<?php else : ?>

<div class="sellai-logs-meta">
    <span><?php esc_html_e( 'Total:', 'sell-ai-chatbot-for-woocommerce' ); ?> <strong><?php echo esc_html( number_format( $total ) ); ?></strong> <?php esc_html_e( 'entries', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
    <span><?php /* translators: 1: current page number, 2: total pages */ printf( esc_html__( 'Page %1$d of %2$d', 'sell-ai-chatbot-for-woocommerce' ), (int) $page, (int) max( 1, ceil( $total / $per_page ) ) ); ?></span>
</div>

<?php
$sessions = [];
foreach ( $logs as $row ) { $sessions[$row->session_id][] = $row; }
// The page query is newest-first (sessions keep that order); inside a session read top to
// bottom like a chat, so the customer's question comes before the reply.
foreach ( $sessions as &$__rows ) {
    usort( $__rows, static function ( $a, $b ) { return ( (int) $a->id ) <=> ( (int) $b->id ); } );
}
unset( $__rows );
foreach ( $sessions as $session_id => $rows ) :
    $first   = $rows[0];
    $preview = '';
    foreach ( $rows as $r ) { if ( $r->role === 'user' ) { $preview = mb_substr($r->message,0,100); break; } }
    if ( !$preview ) $preview = mb_substr($rows[0]->message,0,100);
    $msg_count   = count($rows);
    $user_count  = count(array_filter($rows, fn($r) => $r->role === 'user'));
    $prod_ids    = $session_product_ids[$session_id] ?? [];
    $last_row    = end($rows);
    $duration_s  = strtotime($last_row->created_at) - strtotime($first->created_at);
    $duration    = $duration_s >= 60 ? round($duration_s/60) . 'm' : $duration_s . 's';
?>
<div class="sellai-log-session-card">
    <div class="sellai-log-session-header sellai-log-toggle" role="button" tabindex="0">
        <div class="sellai-log-toggle-icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" width="14" height="14"><path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd"/></svg>
        </div>
        <div class="sellai-log-session-info">
            <div class="sellai-log-session-top">
                <span class="sellai-log-session-id"><?php echo esc_html(substr($session_id,0,8)); ?>…</span>
                <span class="sellai-log-session-date"><?php echo esc_html(date_i18n('d M Y, H:i',strtotime($first->created_at))); ?></span>
                <div class="sellai-log-session-chips">
                    <span class="sellai-log-chip sellai-chip-msg"><?php echo (int) $msg_count; ?> <?php esc_html_e('msg','sell-ai-chatbot-for-woocommerce'); ?></span>
                    <?php if ($duration_s > 0): ?><span class="sellai-log-chip sellai-chip-time"><?php echo esc_html($duration); ?></span><?php endif; ?>
                    <?php if (!empty($prod_ids)):
                        foreach($prod_ids as $pid):
                            $pobj = wc_get_product($pid);
                            if (!$pobj) continue;
                    ?>
                    <a href="<?php echo esc_url(get_edit_post_link($pid)); ?>" class="sellai-log-chip sellai-chip-product" onclick="event.stopPropagation()" title="<?php echo esc_attr($pobj->get_name()); ?>">
                        <?php $thumb = get_the_post_thumbnail_url($pid,'thumbnail'); if($thumb): ?><img src="<?php echo esc_url($thumb); ?>" alt=""><?php endif; ?>
                        <span>#<?php echo intval($pid); ?></span>
                    </a>
                    <?php endforeach;
                    endif; ?>
                </div>
            </div>
            <div class="sellai-log-session-preview"><?php echo esc_html($preview); ?><?php echo mb_strlen($preview)>=100?'…':''; ?></div>
        </div>
    </div>
    <div class="sellai-log-messages sellai-conversation" style="display:none;">
        <?php foreach ( $rows as $row ) :
            $is_user = $row->role === 'user'; ?>
        <div class="sellai-conv-row sellai-conv-<?php echo esc_attr( $is_user ? 'right' : 'left' ); ?>">
            <div class="sellai-conv-bubble sellai-conv-bubble-<?php echo esc_attr($row->role); ?>">
                <div class="sellai-conv-meta">
                    <span class="sellai-conv-role"><?php echo $is_user ? esc_html__( 'Customer', 'sell-ai-chatbot-for-woocommerce' ) : 'AI'; ?></span>
                    <span class="sellai-conv-time"><?php echo esc_html(date_i18n('H:i',strtotime($row->created_at))); ?></span>
                </div>
                <div class="sellai-conv-text"><?php echo nl2br(esc_html($row->message)); ?></div>
                <?php if ($row->tokens_used) : ?><span class="sellai-conv-tokens"><?php echo intval($row->tokens_used); ?> tokens</span><?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>

<?php if ($total > $per_page) : $tp = ceil($total/$per_page); ?>
<div class="sellai-logs-pagination">
    <?php echo wp_kses_post( paginate_links(['base'=>add_query_arg('paged','%#%'),'format'=>'','current'=>$page,'total'=>$tp,'prev_text'=>'‹','next_text'=>'›']) ); ?>
</div>
<?php endif; ?>
<?php endif; ?>

<?php /* ═══════════ LEADS ═══════════ */ elseif ( $tab === 'leads' ) : ?>

<div class="sa-card" style="display:flex;align-items:center;justify-content:space-between;">
    <div style="font-size:13px;"><strong><?php echo esc_html( number_format( $total ) ); ?></strong> <?php esc_html_e( 'leads total', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <?php if ( $total > 0 ) : ?>
    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=sellai_export_leads' ), 'sellai_export_leads' ) ); ?>" class="sa-btn sa-btn-secondary">
        <?php esc_html_e( 'Export CSV', 'sell-ai-chatbot-for-woocommerce' ); ?>
    </a>
    <?php endif; ?>
</div>

<?php if ( empty( $leads ) ) : ?>
<div class="sa-card"><div class="sa-list-empty"><div class="sa-list-empty-icon"><span class="dashicons dashicons-email" style="font-size:32px;color:#ccc"></span></div><?php esc_html_e( 'No leads yet.', 'sell-ai-chatbot-for-woocommerce' ); ?></div></div>
<?php else : ?>
<div class="sa-card" style="padding:0;overflow:hidden;">
<table style="width:100%;border-collapse:collapse;font-size:13px;">
    <thead>
        <tr style="background:var(--sa-bg);border-bottom:1px solid var(--sa-border-soft);">
            <th style="padding:10px 16px;text-align:left;font-weight:600;font-size:11px;color:var(--sa-text-2);text-transform:uppercase;letter-spacing:.04em;"><?php esc_html_e( 'Email', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <th style="padding:10px 16px;text-align:left;font-weight:600;font-size:11px;color:var(--sa-text-2);text-transform:uppercase;letter-spacing:.04em;width:100px;"><?php esc_html_e( 'Name', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <th style="padding:10px 16px;text-align:left;font-weight:600;font-size:11px;color:var(--sa-text-2);text-transform:uppercase;letter-spacing:.04em;"><?php esc_html_e( 'Context', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <th style="padding:10px 16px;text-align:left;font-weight:600;font-size:11px;color:var(--sa-text-2);text-transform:uppercase;letter-spacing:.04em;width:90px;"><?php esc_html_e( 'Status', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <th style="padding:10px 16px;text-align:left;font-weight:600;font-size:11px;color:var(--sa-text-2);text-transform:uppercase;letter-spacing:.04em;width:110px;"><?php esc_html_e( 'Date', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <th style="padding:10px 16px;width:130px;"></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ( $leads as $lead ) : ?>
    <tr id="sellai-lead-<?php echo intval($lead->id); ?>" style="border-bottom:1px solid var(--sa-border-soft);">
        <td style="padding:10px 16px;">
            <a href="mailto:<?php echo esc_attr($lead->email); ?>" class="sa-list-item-email"><?php echo esc_html($lead->email); ?></a>
        </td>
        <td style="padding:10px 16px;color:var(--sa-text-2);"><?php echo esc_html($lead->name?:'—'); ?></td>
        <td style="padding:10px 16px;color:var(--sa-text-2);"><?php echo esc_html(mb_substr($lead->context?:'',0,80)); ?><?php echo mb_strlen($lead->context??'')>80?'…':''; ?></td>
        <td style="padding:10px 16px;">
            <span class="sa-lead-badge sa-lead-<?php echo esc_attr($lead->status); ?>"><?php echo esc_html(ucfirst($lead->status)); ?></span>
        </td>
        <td style="padding:10px 16px;color:var(--sa-text-3);font-size:12px;"><?php echo esc_html(date_i18n('d.m.Y H:i',strtotime($lead->created_at))); ?></td>
        <td style="padding:10px 16px;">
            <select class="sellai-lead-status-select" data-lead-id="<?php echo intval($lead->id); ?>"
                    style="padding:4px 8px;border:1px solid var(--sa-border);border-radius:6px;font-size:12px;">
                <?php foreach(['new','contacted','converted','dismissed'] as $s): ?>
                <option value="<?php echo esc_attr( $s ); ?>" <?php selected($lead->status,$s); ?>><?php echo esc_html( ucfirst( $s ) ); ?></option>
                <?php endforeach; ?>
            </select>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php if ($total > 50) : $tp = ceil($total/50); ?>
<div style="margin-top:12px;">
    <?php echo wp_kses_post( paginate_links(['base'=>add_query_arg('paged','%#%'),'format'=>'','current'=>$page,'total'=>$tp]) ); ?>
</div>
<?php endif; ?>
<?php endif; ?>

<?php /* ═══════════ EXTRA TABS (e.g. Sell.AI Pro analytics) ═══════════ */ else : ?>

<?php
/**
 * Render a tab registered through the 'sellai_data_tabs' filter.
 *
 * @param string $tab Active tab slug.
 */
do_action( 'sellai_data_render_tab', $tab );
?>

<?php endif; ?>

</div><!-- .wrap -->

