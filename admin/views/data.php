<?php
/**
 * Analytics tab: free overview, or the tabs of add-ons (Sell.AI Pro
 * analytics dashboard, A/B tests). Conversations and enquiries have their
 * own tabs since 2.0.
 *
 * @var array  $tabs  Tabs.
 * @var string $tab   Current tab.
 * @var array  $stats [ 7 => overview_stats(7), 30 => overview_stats(30) ] (overview only).
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit;

SellAI_Admin::page_header( 'sellai-data', $tabs, (string) $tab );

if ( 'overview' === $tab ) :
    sellai_upgrade_banner(
        __( 'Pro Analytics', 'sell-ai-chatbot-for-woocommerce' ),
        __( 'See conversion rates, top products by click-through, revenue attributed to the chatbot, and API cost over time — as charts.', 'sell-ai-chatbot-for-woocommerce' ),
        '',
        __( 'Unlock analytics →', 'sell-ai-chatbot-for-woocommerce' )
    );
    ?>
    <div class="sellai-grid-2">
        <?php foreach ( [ 7 => __( 'Last 7 days', 'sell-ai-chatbot-for-woocommerce' ), 30 => __( 'Last 30 days', 'sell-ai-chatbot-for-woocommerce' ) ] as $days => $title ) : $s = $stats[ $days ]; ?>
            <div class="sa-card">
                <h2><?php echo esc_html( $title ); ?></h2>
                <ul class="sellai-stats">
                    <li><strong><?php echo esc_html( number_format_i18n( $s['conversations'] ) ); ?></strong> <?php esc_html_e( 'conversations', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                    <li><strong><?php echo esc_html( number_format_i18n( $s['messages'] ) ); ?></strong> <?php esc_html_e( 'customer messages', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                    <li><strong><?php echo esc_html( number_format_i18n( $s['leads'] ) ); ?></strong> <?php esc_html_e( 'enquiries', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                </ul>
                <ul class="sellai-stats">
                    <li><strong><?php echo esc_html( number_format_i18n( $s['orders'] ) ); ?></strong> <?php esc_html_e( 'orders after a chat', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                    <li><strong><?php echo wp_kses_post( function_exists( 'wc_price' ) ? wc_price( $s['revenue'] ) : number_format_i18n( $s['revenue'], 2 ) ); ?></strong> <?php esc_html_e( 'revenue after a chat', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                </ul>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="description sellai-intro">
        <?php esc_html_e( 'Orders after a chat: orders placed within the attribution window after a conversation (paid and on-hold orders, minus refunds).', 'sell-ai-chatbot-for-woocommerce' ); ?>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-conversations' ) ); ?>"><?php esc_html_e( 'View conversations →', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
    </p>
    <?php
else :
    /**
     * Render a tab registered through the 'sellai_data_tabs' filter.
     *
     * @param string $tab Active tab slug.
     */
    do_action( 'sellai_data_render_tab', $tab );
endif;

SellAI_Admin::page_footer();
