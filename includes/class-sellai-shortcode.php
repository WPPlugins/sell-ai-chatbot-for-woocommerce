<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Shortcode {

    public static function init() {
        add_shortcode( 'sellai_chatbot', [ __CLASS__, 'render' ] );
        add_shortcode( 'sellai_fullpage',        [ __CLASS__, 'render_fullpage' ] );
        add_shortcode( 'sellai_recommendations', [ __CLASS__, 'render_recommendations' ] );
    }

    /**
     * [sellai_chatbot] — renders inline chat window.
     */
    public static function render( $atts ): string {
        if ( ! SellAI_Options::get( 'global_enabled', 1 ) ) return '';

        $atts = shortcode_atts( [ 'product_id' => 0 ], $atts, 'sellai_chatbot' );

        if ( ! wp_script_is( 'sellai-chat', 'enqueued' ) ) {
            SellAI_Frontend::enqueue();
        }

        ob_start();
        $inline     = true;
        $product_id = (int) $atts['product_id'];
        include SELLAI_PLUGIN_DIR . 'public/views/chatbot-widget.php';
        return ob_get_clean();
    }

    /**
     * [sellai_fullpage] — renders full-page chat (not a bubble).
     * The chat fills the entire content area of the page.
     */
    public static function render_fullpage( $atts ): string {
        if ( ! SellAI_Options::get( 'global_enabled', 1 ) ) return '';

        $atts = shortcode_atts( [ 'product_id' => 0, 'height' => '' ], $atts, 'sellai_fullpage' );

        if ( ! wp_script_is( 'sellai-chat', 'enqueued' ) ) {
            SellAI_Frontend::enqueue();
        }

        ob_start();
        $inline     = true;
        $product_id = (int) $atts['product_id'];
        $fullpage   = true;
        include SELLAI_PLUGIN_DIR . 'public/views/chatbot-widget.php';
        return ob_get_clean();
    }

    /**
     * [sellai_recommendations limit="6" title="Moze Cie zainteresowac" context="cart"]
     * Renders AI-powered product recommendations widget.
     * context: 'auto' (default) | 'cart' | 'history'
     */
    public static function render_recommendations( $atts ): string {
        if ( ! SellAI_Options::get( 'global_enabled', 1 ) ) return '';

        $atts = shortcode_atts( [
            'limit'   => 6,
            'title'   => 'Moze Ci sie spodobac',
            'context' => 'auto',
            'columns' => 3,
        ], $atts, 'sellai_recommendations' );

        $limit   = min( 12, max( 2, (int) $atts['limit'] ) );
        $columns = min( 6,  max( 1, (int) $atts['columns'] ) );

        $user_id    = get_current_user_id();
        $product_id = 0;
        if ( is_product() ) {
            global $post;
            $product_id = $post->ID ?? 0;
        }

        if ( ! wp_script_is( 'sellai-chat', 'enqueued' ) ) {
            SellAI_Frontend::enqueue();
        }

        $products = SellAI_Conversations::get_recommendations( $user_id, $product_id, $limit );
        if ( empty( $products ) ) return '';

        $title   = esc_html( $atts['title'] );
        $col_pct = round( 100 / $columns, 2 );

        ob_start();
        ?>
        <div class="sellai-recs-widget">
            <?php if ( $title ) : ?>
            <h3 class="sellai-recs-title"><?php echo esc_html( $title ); ?></h3>
            <?php endif; ?>
            <div class="sellai-recs-grid" style="--sellai-recs-cols:<?php echo (int) $columns; ?>">
                <?php foreach ( $products as $p ) : ?>
                <div class="sellai-rec-card">
                    <a href="<?php echo esc_url( $p['url'] ); ?>" class="sellai-rec-img-wrap">
                        <img src="<?php echo esc_url( $p['image'] ); ?>"
                             alt="<?php echo esc_attr( $p['name'] ); ?>" loading="lazy"/>
                    </a>
                    <div class="sellai-rec-body">
                        <a href="<?php echo esc_url( $p['url'] ); ?>" class="sellai-rec-name">
                            <?php echo esc_html( $p['name'] ); ?>
                        </a>
                        <div class="sellai-rec-price"><?php echo wp_kses_post( $p['price'] ); ?></div>
                        <?php if ( $p['in_stock'] ) : ?>
                        <button class="sellai-rec-btn-cart"
                                data-product-id="<?php echo (int) $p['id']; ?>"
                                data-nonce="<?php echo esc_attr( wp_create_nonce( 'sellai_nonce' ) ); ?>">
                            <?php echo esc_html( SellAI_I18n::get( 'btn_add_cart' ) ); ?>
                        </button>
                        <?php else : ?>
                        <a href="<?php echo esc_url( $p['url'] ); ?>" class="sellai-rec-btn-view">
                            <?php echo esc_html( SellAI_I18n::get( 'btn_view' ) ); ?>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}