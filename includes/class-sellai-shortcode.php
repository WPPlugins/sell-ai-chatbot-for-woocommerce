<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Shortcode {

    public static function init() {
        add_shortcode( 'sellai_chatbot', [ __CLASS__, 'render' ] );
        add_shortcode( 'sellai_fullpage',        [ __CLASS__, 'render_fullpage' ] );
        add_shortcode( 'sellai_recommendations', [ __CLASS__, 'render_recommendations' ] );
    }

    /**
     * [sellai_chatbot] — the chat in the page content.
     * Default (2.1, layout="search"): a search bar with suggested questions;
     * the first question opens the conversation (answers and product cards)
     * right below it. Attributes: title, welcome, placeholder, products="1"
     * (product tiles under the bar), height (of the conversation, e.g.
     * "600px", "70vh"), product_id.
     * layout="window": the chat window in the chat style from the settings
     * (attributes title, height).
     */
    public static function render( $atts ): string {
        if ( ! SellAI_Options::get( 'global_enabled', 1 ) ) return '';

        $atts = shortcode_atts( [
            'product_id'  => 0,
            'title'       => '',
            'welcome'     => '',
            'placeholder' => '',
            'height'      => '',
            'products'    => '0',
            'layout'      => 'search',
        ], $atts, 'sellai_chatbot' );

        if ( ! wp_script_is( 'sellai-chat', 'enqueued' ) ) {
            SellAI_Frontend::enqueue();
        }

        ob_start();
        $inline        = true;
        $product_id    = (int) $atts['product_id'];
        $height        = preg_match( '/^\d{2,4}(?:px|vh|dvh|svh|rem|em)$/', trim( (string) $atts['height'] ) ) ? trim( (string) $atts['height'] ) : '';
        if ( 'window' === $atts['layout'] ) {
            // The chat window of 2.0 in the page content, in the chat style from the settings.
            $inline_title  = sanitize_text_field( (string) $atts['title'] );
            $inline_height = $height;
        } else {
            // 2.1 default: a search bar with suggested questions; the first
            // question opens the conversation with the answers right below.
            $fullpage       = true;
            $fp_compact     = true;
            $fp_title       = sanitize_text_field( (string) $atts['title'] );
            $fp_welcome     = sanitize_text_field( (string) $atts['welcome'] );
            $fp_placeholder = sanitize_text_field( (string) $atts['placeholder'] );
            $fp_products    = in_array( strtolower( (string) $atts['products'] ), [ '1', 'yes', 'true', 'on' ], true );
            $fp_height      = $height;
        }
        include SELLAI_PLUGIN_DIR . 'public/views/chatbot-widget.php';
        return ob_get_clean();
    }

    /**
     * [sellai_fullpage] — renders full-page chat (not a bubble).
     * The chat fills the content area of the page: a start screen (heading,
     * welcome text, large question field, suggested questions and products),
     * then the conversation in a centred column.
     * Attributes: title, welcome, height (e.g. "720px", "80vh"), product_id.
     */
    public static function render_fullpage( $atts ): string {
        if ( ! SellAI_Options::get( 'global_enabled', 1 ) ) return '';

        $atts = shortcode_atts( [ 'product_id' => 0, 'height' => '', 'title' => '', 'welcome' => '' ], $atts, 'sellai_fullpage' );

        if ( ! wp_script_is( 'sellai-chat', 'enqueued' ) ) {
            SellAI_Frontend::enqueue();
        }

        ob_start();
        $inline     = true;
        $product_id = (int) $atts['product_id'];
        $fullpage   = true;
        // 2.1: heading and text of the start screen (empty = chat title / welcome
        // message) and the chat height, e.g. height="720px" or height="80vh".
        $fp_title   = sanitize_text_field( (string) $atts['title'] );
        $fp_welcome = sanitize_text_field( (string) $atts['welcome'] );
        $fp_height  = preg_match( '/^\d{2,4}(?:px|vh|dvh|svh|rem|em)$/', trim( (string) $atts['height'] ) ) ? trim( (string) $atts['height'] ) : '';
        include SELLAI_PLUGIN_DIR . 'public/views/chatbot-widget.php';
        return ob_get_clean();
    }

    /**
     * [sellai_recommendations limit="4" columns="4" title="…" context="auto" ask="1"]
     * Product tiles picked for the visitor (2.1 redesign): photo, sale badge,
     * name, price, "Add to cart" (or "Choose options") and "Ask AI", which
     * opens the chat with a question about the product. Rows scroll sideways
     * on phones.
     *
     * context: auto (cart, viewed products, current product) | cart | history | popular
     * title:   heading ('' = "Picked for you" in the chat language; "none" = no heading)
     * ask:     1 / 0 — the "Ask AI" button (shown only where the chat is on the page)
     */
    public static function render_recommendations( $atts ): string {
        if ( ! SellAI_Options::get( 'global_enabled', 1 ) ) return '';
        if ( ! function_exists( 'wc_get_product' ) ) return '';

        $atts = shortcode_atts( [
            'limit'   => 4,
            'title'   => '',
            'context' => 'auto',
            'columns' => 4,
            'ask'     => '1',
        ], $atts, 'sellai_recommendations' );

        $limit   = min( 12, max( 2, (int) $atts['limit'] ) );
        $columns = min( 6,  max( 2, (int) $atts['columns'] ) );
        $context = in_array( $atts['context'], [ 'auto', 'cart', 'history', 'popular' ], true ) ? $atts['context'] : 'auto';
        $ask     = ! in_array( strtolower( (string) $atts['ask'] ), [ '0', 'no', 'false', 'off' ], true );
        $title   = trim( (string) $atts['title'] );
        if ( '' === $title ) {
            $title = SellAI_I18n::get( 'recs_title' );
        } elseif ( 'none' === strtolower( $title ) ) {
            $title = '';
        }

        $product_id = 0;
        if ( function_exists( 'is_product' ) && is_product() ) {
            $product_id = (int) get_queried_object_id();
        }

        if ( ! wp_script_is( 'sellai-chat', 'enqueued' ) ) {
            SellAI_Frontend::enqueue();
        }

        $products = SellAI_Conversations::get_recommendations( get_current_user_id(), $product_id, $limit, $context );
        if ( empty( $products ) ) return '';

        $cart_on  = (bool) SellAI_Options::get( 'enable_cart_add', 1 );
        $ask_text = SellAI_I18n::get( 'showcase_item_ask' );

        ob_start();
        ?>
        <section class="sellai-recs-widget" style="--sellai-recs-cols:<?php echo (int) $columns; ?>"<?php echo $title ? ' aria-label="' . esc_attr( $title ) . '"' : ''; ?>>
            <?php if ( $title ) : ?>
            <div class="sellai-recs-head">
                <span class="sellai-recs-spark" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path fill="currentColor" d="M9 4.5a.75.75 0 0 1 .72.54l.81 2.85a3.75 3.75 0 0 0 2.58 2.58l2.85.81a.75.75 0 0 1 0 1.44l-2.85.81a3.75 3.75 0 0 0-2.58 2.58l-.81 2.85a.75.75 0 0 1-1.44 0l-.81-2.85a3.75 3.75 0 0 0-2.58-2.58l-2.85-.81a.75.75 0 0 1 0-1.44l2.85-.81A3.75 3.75 0 0 0 7.47 7.9l.81-2.85A.75.75 0 0 1 9 4.5ZM18 1.5a.75.75 0 0 1 .73.57l.26 1.03a2.63 2.63 0 0 0 1.91 1.91l1.03.26a.75.75 0 0 1 0 1.46l-1.03.26a2.63 2.63 0 0 0-1.91 1.91l-.26 1.03a.75.75 0 0 1-1.46 0l-.26-1.03a2.63 2.63 0 0 0-1.91-1.91l-1.03-.26a.75.75 0 0 1 0-1.46l1.03-.26a2.63 2.63 0 0 0 1.91-1.91l.26-1.03A.75.75 0 0 1 18 1.5Z"/></svg>
                </span>
                <h3 class="sellai-recs-title"><?php echo esc_html( $title ); ?></h3>
            </div>
            <?php endif; ?>
            <div class="sellai-recs-grid" role="list">
                <?php foreach ( $products as $p ) :
                    $product  = wc_get_product( (int) $p['id'] );
                    if ( ! $product ) continue;
                    $name     = (string) $p['name'];
                    $variable = $product->is_type( 'variable' ) || ! $product->is_purchasable();
                    ?>
                <article class="sellai-rec-card" role="listitem" data-product-id="<?php echo (int) $p['id']; ?>">
                    <a href="<?php echo esc_url( $p['url'] ); ?>" class="sellai-rec-img-wrap" tabindex="-1" aria-hidden="true">
                        <img src="<?php echo esc_url( $p['image'] ); ?>" alt="" loading="lazy" decoding="async"/>
                        <?php if ( $product->is_on_sale() ) : ?>
                            <span class="sellai-rec-badge"><?php echo esc_html( SellAI_I18n::get( 'recs_sale' ) ); ?></span>
                        <?php endif; ?>
                    </a>
                    <div class="sellai-rec-body">
                        <a href="<?php echo esc_url( $p['url'] ); ?>" class="sellai-rec-name"><?php echo esc_html( $name ); ?></a>
                        <div class="sellai-rec-price"><?php echo wp_kses_post( $product->get_price_html() ); ?></div>
                        <div class="sellai-rec-actions">
                            <?php if ( $p['in_stock'] && $cart_on && ! $variable ) : ?>
                                <button type="button" class="sellai-rec-btn-cart" data-product-id="<?php echo (int) $p['id']; ?>">
                                    <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M6 5v1H4.67a1.75 1.75 0 0 0-1.75 1.6l-.82 9.5A1.75 1.75 0 0 0 3.84 19h12.32a1.75 1.75 0 0 0 1.74-1.9l-.82-9.5A1.75 1.75 0 0 0 15.33 6H14V5a4 4 0 0 0-8 0Zm4-2.5A2.5 2.5 0 0 0 7.5 5v1h5V5A2.5 2.5 0 0 0 10 2.5Z"/></svg>
                                    <span><?php echo esc_html( ltrim( SellAI_I18n::get( 'btn_add_cart' ), "+ \t" ) ); ?></span>
                                </button>
                            <?php else : ?>
                                <a href="<?php echo esc_url( $p['url'] ); ?>" class="sellai-rec-btn-view"><?php echo esc_html( $p['in_stock'] && $variable ? SellAI_I18n::get( 'btn_choose_variant' ) : SellAI_I18n::get( 'btn_view' ) ); ?></a>
                            <?php endif; ?>
                            <?php if ( $ask ) : ?>
                                <button type="button" class="sellai-rec-ask" data-message="<?php echo esc_attr( str_replace( '%s', $name, $ask_text ) ); ?>"
                                        title="<?php echo esc_attr( SellAI_I18n::get( 'recs_ask_title' ) ); ?>" aria-label="<?php echo esc_attr( SellAI_I18n::get( 'recs_ask_title' ) . ': ' . $name ); ?>">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M9 4.5a.75.75 0 0 1 .72.54l.81 2.85a3.75 3.75 0 0 0 2.58 2.58l2.85.81a.75.75 0 0 1 0 1.44l-2.85.81a3.75 3.75 0 0 0-2.58 2.58l-.81 2.85a.75.75 0 0 1-1.44 0l-.81-2.85a3.75 3.75 0 0 0-2.58-2.58l-2.85-.81a.75.75 0 0 1 0-1.44l2.85-.81A3.75 3.75 0 0 0 7.47 7.9l.81-2.85A.75.75 0 0 1 9 4.5Z"/></svg>
                                    <span><?php echo esc_html( SellAI_I18n::get( 'recs_ask' ) ); ?></span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}