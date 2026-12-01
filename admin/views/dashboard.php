<?php
/**
 * Start tab: setup checklist, enquiries, conversations and sales (as the
 * Start tab of Sell.AI Services).
 *
 * @var array $steps      [ done, label, url ].
 * @var array $conv_stats today, week, total.
 * @var array $week       SellAI_Admin::overview_stats( 7 ).
 * @var int   $missed     Missed contacts in the last 7 days.
 * @var array $index      Search index health.
 * @var array $opts       Settings.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit;

$done      = count( array_filter( wp_list_pluck( $steps, 'done' ) ) );
$daily_lim = (int) ( $opts['daily_request_limit'] ?? 0 );
$today_req = (int) get_transient( 'sellai_daily_requests_' . gmdate( 'Ymd' ) );

SellAI_Admin::page_header( 'sellai-dashboard' );

if ( isset( $_GET['toggled'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
    <div class="notice notice-success is-dismissible"><p><?php echo (bool) $opts['global_enabled'] ? esc_html__( 'The chat is on.', 'sell-ai-chatbot-for-woocommerce' ) : esc_html__( 'The chat is off: visitors do not see it.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></div>
<?php endif; ?>

<div class="sellai-grid">
    <div>
        <div class="sa-card">
            <h2>
                <?php esc_html_e( 'Getting started', 'sell-ai-chatbot-for-woocommerce' ); ?>
                <span class="sellai-badge"><?php echo esc_html( $done . '/' . count( $steps ) ); ?></span>
            </h2>
            <ol class="sellai-steps">
                <?php foreach ( $steps as $step ) : ?>
                    <li class="<?php echo ! empty( $step['done'] ) ? 'is-done' : ''; ?>">
                        <span class="sellai-step-icon" aria-hidden="true"><?php echo ! empty( $step['done'] ) ? '✓' : ''; ?></span>
                        <a href="<?php echo esc_url( (string) $step['url'] ); ?>"><?php echo esc_html( (string) $step['label'] ); ?></a>
                        <?php if ( ! empty( $step['done'] ) ) : ?>
                            <span class="screen-reader-text"><?php esc_html_e( '(done)', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
            <p>
                <?php if ( (bool) $opts['global_enabled'] ) : ?>
                    <a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the store and try the chat', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
                <?php endif; ?>
                <a class="sellai-muted-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-dashboard&run_wizard=1' ) ); ?>"><?php esc_html_e( 'Run the setup wizard again', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
            </p>
        </div>

        <div class="sa-card">
            <h2><?php esc_html_e( 'Sales after a chat (7 days)', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
            <ul class="sellai-stats">
                <li><strong><?php echo esc_html( number_format_i18n( $week['orders'] ) ); ?></strong> <?php esc_html_e( 'orders', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                <li><strong><?php echo wp_kses_post( function_exists( 'wc_price' ) ? wc_price( $week['revenue'] ) : number_format_i18n( $week['revenue'], 2 ) ); ?></strong> <?php esc_html_e( 'revenue', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
            </ul>
            <p><a href="<?php echo esc_url( SellAI_Admin::analytics_url() ); ?>"><?php esc_html_e( 'View analytics →', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
        </div>
    </div>
    <div>
        <div class="sa-card">
            <h2><?php esc_html_e( 'Enquiries', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
            <ul class="sellai-stats">
                <li><strong><?php echo esc_html( number_format_i18n( SellAI_Leads::count( [ 'status' => 'new' ] ) ) ); ?></strong> <?php esc_html_e( 'new', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                <li><strong><?php echo esc_html( number_format_i18n( SellAI_Leads::count() ) ); ?></strong> <?php esc_html_e( 'total', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
            </ul>
            <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-leads' ) ); ?>"><?php esc_html_e( 'View enquiries →', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
            <?php if ( $missed > 0 ) : ?>
                <p class="sellai-missed">
                    <?php
                    /* translators: %s: number of conversations */
                    echo esc_html( sprintf( _n( '%s customer in the last 7 days wanted to be contacted but did not send an enquiry.', '%s customers in the last 7 days wanted to be contacted but did not send an enquiry.', $missed, 'sell-ai-chatbot-for-woocommerce' ), number_format_i18n( $missed ) ) );
                    ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-conversations&view=missed' ) ); ?>"><?php esc_html_e( 'See missed contacts →', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
                </p>
            <?php endif; ?>
        </div>
        <div class="sa-card">
            <h2><?php esc_html_e( 'Conversations', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
            <ul class="sellai-stats">
                <li><strong><?php echo esc_html( number_format_i18n( $conv_stats['today'] ) ); ?></strong> <?php esc_html_e( 'today', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                <li><strong><?php echo esc_html( number_format_i18n( $conv_stats['week'] ) ); ?></strong> <?php esc_html_e( 'last 7 days', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                <li><strong><?php echo esc_html( number_format_i18n( $conv_stats['total'] ) ); ?></strong> <?php esc_html_e( 'total', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
            </ul>
            <p class="description">
                <?php
                if ( $daily_lim > 0 ) {
                    /* translators: 1: AI replies today, 2: daily limit */
                    printf( esc_html__( 'AI replies today: %1$s of %2$s (daily limit).', 'sell-ai-chatbot-for-woocommerce' ), esc_html( number_format_i18n( $today_req ) ), esc_html( number_format_i18n( $daily_lim ) ) );
                } else {
                    /* translators: %s: products in the search index */
                    printf( esc_html__( 'Products in the search index: %s.', 'sell-ai-chatbot-for-woocommerce' ), esc_html( number_format_i18n( (int) $index['indexed_products'] ) ) );
                }
                ?>
            </p>
            <?php
            // 2.1: answer ratings (thumbs up / down) in the last 30 days.
            $fb = class_exists( 'SellAI_Feedback' ) && SellAI_Feedback::enabled() ? SellAI_Feedback::stats( 30 ) : null;
            if ( $fb && ( $fb['up'] + $fb['down'] ) > 0 ) :
                ?>
                <p class="sellai-feedback-stats">
                    <?php
                    printf(
                        /* translators: 1: helpful answers, 2: not helpful answers, 3: percentage of helpful answers */
                        esc_html__( 'Answer ratings (30 days): 👍 %1$s · 👎 %2$s (%3$s%% helpful).', 'sell-ai-chatbot-for-woocommerce' ),
                        esc_html( number_format_i18n( $fb['up'] ) ),
                        esc_html( number_format_i18n( $fb['down'] ) ),
                        esc_html( number_format_i18n( round( 100 * $fb['up'] / ( $fb['up'] + $fb['down'] ) ) ) )
                    );
                    ?>
                </p>
            <?php endif; ?>
            <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-conversations' ) ); ?>"><?php esc_html_e( 'View conversations →', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
        </div>
        <?php if ( ! ( class_exists( 'SellAI_Pro_Detector' ) && SellAI_Pro_Detector::is_installed() ) && apply_filters( 'sellai_show_upgrade_banners', true ) ) : ?>
            <div class="sa-card sellai-pro-card">
                <h2><?php esc_html_e( 'Pro add-on', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
                <ul class="sellai-pro-list">
                    <li><?php esc_html_e( 'Semantic product search and AI product keywords', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                    <li><?php esc_html_e( 'Order status, returns and delivery times in the chat', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                    <li><?php esc_html_e( 'Analytics dashboard, A/B tests and e-mail reports', 'sell-ai-chatbot-for-woocommerce' ); ?></li>
                </ul>
                <p><a href="<?php echo esc_url( 'https://trysellai.com/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See Pro →', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php SellAI_Admin::page_footer(); ?>
