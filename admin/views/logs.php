<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap sellai-admin-wrap">
    <h1><span class="dashicons dashicons-list-view"></span> <?php esc_html_e( 'Chat Logs', 'sell-ai-chatbot-for-woocommerce' ); ?></h1>

    <div class="sellai-card" style="margin-bottom:16px;">
        <form method="get" action="" style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-end;">
            <input type="hidden" name="page" value="sellai-logs">

            <div style="display:flex;flex-direction:column;gap:4px;">
                <label for="sellai-role-filter"><strong><?php esc_html_e( 'Role:', 'sell-ai-chatbot-for-woocommerce' ); ?></strong></label>
                <select id="sellai-role-filter" name="role_filter">
                    <option value="" <?php selected( $filters['role_filter'] ?? '', '' ); ?>><?php esc_html_e( '— all —', 'sell-ai-chatbot-for-woocommerce' ); ?></option>
                    <option value="user" <?php selected( $filters['role_filter'] ?? '', 'user' ); ?>>user</option>
                    <option value="assistant" <?php selected( $filters['role_filter'] ?? '', 'assistant' ); ?>>assistant</option>
                </select>
            </div>

            <div style="display:flex;flex-direction:column;gap:4px;">
                <label for="sellai-date-from"><strong><?php esc_html_e( 'From:', 'sell-ai-chatbot-for-woocommerce' ); ?></strong></label>
                <input id="sellai-date-from" type="date" name="date_from" value="<?php echo esc_attr( $filters['date_from'] ?? '' ); ?>">
            </div>

            <div style="display:flex;flex-direction:column;gap:4px;">
                <label for="sellai-date-to"><strong><?php esc_html_e( 'To:', 'sell-ai-chatbot-for-woocommerce' ); ?></strong></label>
                <input id="sellai-date-to" type="date" name="date_to" value="<?php echo esc_attr( $filters['date_to'] ?? '' ); ?>">
            </div>

            <div style="display:flex;flex-direction:column;gap:4px;">
                <label for="sellai-search"><strong><?php esc_html_e( 'Search:', 'sell-ai-chatbot-for-woocommerce' ); ?></strong></label>
                <input id="sellai-search" type="text" name="search" value="<?php echo esc_attr( $filters['search'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Search messages...', 'sell-ai-chatbot-for-woocommerce' ); ?>">
            </div>

            <div style="display:flex;gap:8px;align-items:center;">
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Filter', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-data&tab=logs' ) ); ?>" class="button"><?php esc_html_e( 'Clear', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
            </div>
        </form>
    </div>

    <?php if ( empty( $logs ) ) : ?>
        <div class="sellai-card"><p><?php esc_html_e( 'No chat logs yet. Logs will appear here when customers start using the chatbot.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></div>
    <?php else : ?>

    <div class="sellai-card">
        <p><strong><?php esc_html_e( 'Total conversations:', 'sell-ai-chatbot-for-woocommerce' ); ?></strong> <?php echo number_format( $total ); ?></p>
    </div>

    <div id="sellai-logs-container">
        <?php
        $sessions = [];
        foreach ( $logs as $row ) {
            $sessions[ $row->session_id ][] = $row;
        }
        foreach ( $sessions as $session_id => $rows ) :
            $first = $rows[0];
            // Find first user message for preview
            $preview = '';
            foreach ( $rows as $row ) {
                if ( $row->role === 'user' ) {
                    $preview = mb_substr( $row->message, 0, 120 );
                    break;
                }
            }
            if ( ! $preview && ! empty( $rows ) ) {
                $preview = mb_substr( $rows[0]->message, 0, 120 );
            }
        ?>
        <div class="sellai-log-session">
            <div class="sellai-log-header sellai-log-toggle" role="button" tabindex="0" style="cursor:pointer">
                <span class="sellai-log-expand-icon">&#9654;</span>
                <span class="sellai-session-id">Session: <?php echo esc_html( substr( $session_id, 0, 8 ) . '...' ); ?></span>
                <span class="sellai-log-date"><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' H:i', strtotime( $first->created_at ) ) ); ?></span>
                <span class="sellai-log-preview"><?php echo esc_html( $preview ); ?><?php echo mb_strlen( $preview ) >= 120 ? '...' : ''; ?></span>
                <span class="sellai-log-count"><?php echo count( $rows ); ?> msg</span>
            </div>
            <div class="sellai-log-messages sellai-conversation" style="display:none">
                <?php foreach ( $rows as $row ) :
                    $is_user = $row->role === 'user';
                    $align   = $is_user ? 'right' : 'left';
                    $label   = $is_user ? __( 'Customer', 'sell-ai-chatbot-for-woocommerce' ) : __( 'AI', 'sell-ai-chatbot-for-woocommerce' );
                    $time    = date_i18n( 'H:i', strtotime( $row->created_at ) );
                ?>
                <div class="sellai-conv-row sellai-conv-<?php echo esc_attr( $align ); ?>">
                    <div class="sellai-conv-bubble sellai-conv-bubble-<?php echo esc_attr( $row->role ); ?>">
                        <div class="sellai-conv-meta">
                            <span class="sellai-conv-role"><?php echo esc_html( $label ); ?></span>
                            <span class="sellai-conv-time"><?php echo esc_html( $time ); ?></span>
                        </div>
                        <div class="sellai-conv-text"><?php echo nl2br( esc_html( $row->message ) ); ?></div>
                        <?php if ( $row->tokens_used ) : ?>
                        <span class="sellai-conv-tokens"><?php echo intval( $row->tokens_used ); ?> <?php esc_html_e( 'tokens', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if ( $total > 50 ) :
        $total_pages = ceil( $total / 50 );
        ?><div class="tablenav bottom"><div class="tablenav-pages"><?php
        echo wp_kses_post( paginate_links( [
            'base'      => add_query_arg( 'paged', '%#%' ),
            'format'    => '',
            'current'   => $page,
            'total'     => $total_pages,
        ] ) );
        ?></div></div><?php
    endif; ?>

    <?php endif; ?>
</div>
