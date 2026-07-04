<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap sellai-admin-wrap">
    <h1><span class="dashicons dashicons-email-alt"></span> <?php esc_html_e( 'Leads', 'sell-ai-chatbot-for-woocommerce' ); ?></h1>

    <div class="sellai-card" style="display:flex;gap:16px;align-items:center;justify-content:space-between;">
        <p style="margin:0"><strong><?php echo number_format($total); ?></strong> <?php esc_html_e( 'total leads captured via chatbot', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
        <a href="<?php echo esc_url( wp_nonce_url( admin_url('admin-ajax.php?action=sellai_export_leads'), 'sellai_export_leads' ) ); ?>" class="button button-primary"><?php esc_html_e( 'Export CSV', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
    </div>

    <?php if ( empty( $leads ) ) : ?>
        <div class="sellai-card"><p><?php esc_html_e( 'No leads yet. Leads are captured when customers ask about out-of-stock products or when the chatbot collects their email.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></div>
    <?php else : ?>
    <table class="wp-list-table widefat fixed striped sellai-leads-table">
        <thead>
            <tr>
                <th style="width:200px"><?php esc_html_e( 'Email', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                <th style="width:140px"><?php esc_html_e( 'Name', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                <th><?php esc_html_e( 'Interested in', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                <th style="width:110px"><?php esc_html_e( 'Status', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                <th style="width:140px"><?php esc_html_e( 'Date', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                <th style="width:160px"><?php esc_html_e( 'Actions', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( $leads as $lead ) :
            $context_display = $lead->context ?: '—';
        ?>
        <tr id="sellai-lead-<?php echo intval( $lead->id ); ?>">
            <td><a href="mailto:<?php echo esc_attr($lead->email); ?>"><?php echo esc_html($lead->email); ?></a></td>
            <td><?php echo esc_html($lead->name ?: '—'); ?></td>
            <td>
                <span class="sellai-lead-context" title="<?php echo esc_attr( $context_display ); ?>">
                    <?php echo esc_html( mb_substr( $context_display, 0, 120 ) ); ?>
                    <?php echo mb_strlen( $context_display ) > 120 ? '...' : ''; ?>
                </span>
            </td>
            <td>
                <span class="sellai-lead-status sellai-status-<?php echo esc_attr($lead->status); ?>">
                    <?php echo esc_html( ucfirst($lead->status) ); ?>
                </span>
            </td>
            <td><?php echo esc_html( date_i18n( get_option('date_format') . ' H:i', strtotime($lead->created_at) ) ); ?></td>
            <td>
                <select class="sellai-lead-status-select" data-lead-id="<?php echo intval($lead->id); ?>">
                    <?php foreach ( ['new','contacted','converted','dismissed'] as $s ) : ?>
                    <option value="<?php echo esc_attr( $s ); ?>" <?php selected($lead->status, $s); ?>><?php echo esc_html( ucfirst( $s ) ); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
