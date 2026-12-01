<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Frontend {

    public static function init() {
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue'        ] );
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'inject_css_vars'], 200 );
        add_action( 'wp_footer',          [ __CLASS__, 'inject_widget'  ] );
        // 2.1: the welcome screen products follow product changes.
        add_action( 'woocommerce_update_product', [ __CLASS__, 'flush_showcase' ] );
        add_action( 'woocommerce_new_product',    [ __CLASS__, 'flush_showcase' ] );
        add_action( 'update_option_sellai_settings', [ __CLASS__, 'flush_showcase' ] );
    }

    /* ── Assets ─────────────────────────────────────────────────────── */
    public static function enqueue() {
        // Extension point (D): Pro can block all front-end rendering when unlicensed.
        // Default true = unchanged behaviour with no Pro plugin present.
        if ( ! apply_filters( 'sellai_frontend_enabled', true ) ) return;
        if ( is_admin() ) return;
        if ( ! SellAI_Options::get( 'global_enabled', 1 ) ) return;

        wp_enqueue_style(
            'sellai-chat',
            SELLAI_PLUGIN_URL . 'public/css/chatbot.css',
            [],
            sellai_asset_ver( 'public/css/chatbot.css' )
        );
        // Push link tag to the very end of <head> so theme CSS loads first
        add_filter( 'style_loader_tag', [ __CLASS__, 'push_style_last' ], 10, 2 );

        wp_enqueue_script(
            'sellai-chat',
            SELLAI_PLUGIN_URL . 'public/js/chatbot.js',
            [ 'jquery' ],
            sellai_asset_ver( 'public/js/chatbot.js' ),
            true
        );

        $product_id = 0;
        if ( is_product() ) {
            global $post;
            $product_id = $post->ID ?? 0;
        }

        // Quick replies (2.0, as in Sell.AI Services): the button text is the question sent.
        $quick_btns = [];
        foreach ( SellAI_Options::quick_replies() as $q ) {
            $quick_btns[] = [ 'label' => $q, 'message' => $q ];
        }

        $config = [
            'ajaxurl'          => admin_url( 'admin-ajax.php' ),
            'nonce'            => wp_create_nonce( 'sellai_nonce' ),
            'product_id'       => $product_id,
            'welcome'          => SellAI_Options::decode_emoji( (string) SellAI_Options::get( 'welcome_message' ) ),
            'auto_open'        => (bool) SellAI_Options::get( 'auto_open',       0 ),
            'auto_open_delay'  => (int)  SellAI_Options::get( 'auto_open_delay', 5 ),
            'cart_enabled'     => (bool) SellAI_Options::get( 'enable_cart_add', 1 ),
            'wishlist_enabled' => (bool) SellAI_Options::get( 'enable_wishlist',  0 ),
            'wishlist_url'     => function_exists( 'YITH_WCWL' ) ? YITH_WCWL()->get_wishlist_url() : '',
            'wishlist_plugin'  => self::detect_wishlist_plugin(),
            'quick_btns'       => $quick_btns,
            'history_enabled'  => is_user_logged_in(),
            'user_logged_in'   => is_user_logged_in(),
            'lead_capture_enabled' => (bool) SellAI_Options::get( 'lead_capture_enabled', 0 ),
            'lead_capture_trigger' => SellAI_Options::get( 'lead_capture_trigger', 'out_of_stock' ),
            'enquiry_open'         => SellAI_Options::get( 'lead_open', 'button' ),
            'lead_capture_delay'   => (int) SellAI_Options::get( 'lead_capture_delay', 3 ),
            'privacy_url'          => get_privacy_policy_url(),
            // 2.0: contact form as in Sell.AI Services (consent text with the policy link, escaped HTML).
            'enquiry_consent'      => SellAI_Leads::consent_html(),
            'currency_symbol'  => html_entity_decode( get_woocommerce_currency_symbol() ),
            // Shop price format for totals rendered in JS (e.g. "Est. total").
            'price_format'     => [
                'position'     => get_option( 'woocommerce_currency_pos', 'left' ),
                'decimals'     => wc_get_price_decimals(),
                'decimal_sep'  => wc_get_price_decimal_separator(),
                'thousand_sep' => wc_get_price_thousand_separator(),
            ],
            'i18n'             => SellAI_I18n::get_all(),
            // 2.1: welcome screen, product carousel and answer extras.
            'showcase'         => self::showcase_config(),
            'ai_notice'        => (bool) SellAI_Options::get( 'ai_notice', 1 ),
            'launcher_thumbs'  => (bool) SellAI_Options::get( 'launcher_thumbs', 0 ),
            'cards_layout'     => (string) SellAI_Options::get( 'cards_layout', 'carousel' ),
            'feedback_enabled' => (bool) SellAI_Options::get( 'feedback_enabled', 1 ),
        ];

        // Extension point (C): Pro can add keys (e.g. 'triggers') to the widget JS config.
        $config = apply_filters( 'sellai_frontend_config', $config );

        wp_localize_script( 'sellai-chat', 'SellAI', $config );

        // [sellai_recommendations] buttons are handled in chatbot.js (2.1).
    }

    /**
     * Delays plugin stylesheet link to priority 199, after all theme CSS.
     * The :root variables from the settings (inject_css_vars) are printed again right
     * after the moved link: WordPress prints the inline style where the link used to
     * be, and there the stylesheet's own :root defaults would override them.
     */
    public static function push_style_last( $tag, $handle ) {
        if ( 'sellai-chat' !== $handle ) return $tag;
        $vars = (string) wp_styles()->print_inline_style( 'sellai-chat', false );
        add_action( 'wp_head', function () use ( $tag, $vars ) {
            echo wp_kses( $tag, [ 'link' => [ 'rel' => [], 'id' => [], 'href' => [], 'media' => [], 'type' => [], 'crossorigin' => [] ] ] );
            if ( '' !== $vars ) {
                echo "<style id='sellai-chat-vars'>" . wp_strip_all_tags( $vars ) . "</style>\n";
            }
        }, 199 );
        return '';
    }

    /**
     * Injects :root CSS vars at priority 200 — after the stylesheet at 199.
     * Width/height stored as plain integers → appended 'px' here.
     */
    public static function inject_css_vars() {
        // Extension point (D): Pro can block all front-end rendering when unlicensed.
        if ( ! apply_filters( 'sellai_frontend_enabled', true ) ) return;
        if ( ! SellAI_Options::get( 'global_enabled', 1 ) ) return;

        $color    = SellAI_Options::get( 'primary_color', '#7c3aed' );
        $width    = (int) SellAI_Options::get( 'chat_width',  380 );
        $height   = (int) SellAI_Options::get( 'chat_height', 560 );
        $offset_x = (int) SellAI_Options::get( 'offset_x', 24 );
        $offset_y = (int) SellAI_Options::get( 'offset_y', 24 );
        $dark   = self::darken( $color, 15 );
        $a07    = self::rgba( $color, 0.07 );
        $a15    = self::rgba( $color, 0.15 );

        $css = ':root{'
            . '--sellai-primary:'      . esc_attr( $color )         . ';'
            . '--sellai-primary-dark:' . esc_attr( $dark )          . ';'
            . '--sellai-primary-a07:'  . esc_attr( $a07 )           . ';'
            . '--sellai-primary-a15:'  . esc_attr( $a15 )           . ';'
            . '--sellai-width:'        . (int) $width    . 'px;'
            . '--sellai-height:'       . (int) $height   . 'px;'
            . '--sellai-offset-x:'     . (int) $offset_x . 'px;'
            . '--sellai-offset-y:'     . (int) $offset_y . 'px;'
            . '--sellai-z:999999;'
            . '}';
        wp_add_inline_style( 'sellai-chat', $css );
    }

    /**
     * Detect installed wishlist plugin and return config for JS.
     * JS will call the plugin's own AJAX endpoint directly — most universal approach.
     */
    public static function detect_wishlist_plugin(): array {
        // YITH WooCommerce Wishlist
        if ( class_exists( 'YITH_WCWL' ) || function_exists( 'YITH_WCWL' ) ) {
            return [
                'type'        => 'yith',
                'ajax_action' => 'yith_wcwl_add_to_wishlist',
                'nonce'       => wp_create_nonce( 'add_to_wishlist' ),
                'wishlist_url'=> function_exists( 'YITH_WCWL' ) ? YITH_WCWL()->get_wishlist_url() : '',
            ];
        }
        // TI WooCommerce Wishlist
        if ( class_exists( 'TInvWL_Public_Wishlist' ) || defined( 'TINVWL_PREFIX' ) ) {
            return [
                'type'        => 'tinvwl',
                'ajax_action' => 'tinvwl_add_to_wishlist_by_ajax',
                'nonce'       => wp_create_nonce( 'tinvwl_add_to_wishlist_by_ajax' ),
                'wishlist_url'=> get_permalink( get_page_by_path( 'wishlist' ) ) ?: '',
            ];
        }
        // WCBoost Wishlist
        if ( class_exists( 'WCBoost\\Wishlist\\Wishlist' ) || defined( 'WCBOOST_WISHLIST_VERSION' ) ) {
            return [
                'type'        => 'wcboost',
                'ajax_action' => 'wcboost_wishlist_add_item',
                'nonce'       => wp_create_nonce( 'wcboost-wishlist' ),
                'wishlist_url'=> wc_get_page_permalink( 'wishlist' ) ?: '',
            ];
        }
        // WooCommerce Wishlists (WooThemes/WooCommerce.com)
        if ( class_exists( 'WC_Wishlists_Wishlist' ) ) {
            return [
                'type'        => 'wc_wishlists',
                'ajax_action' => 'woocommerce_wishlists_add_to_wishlist',
                'nonce'       => wp_create_nonce( 'add-to-wishlist' ),
                'wishlist_url'=> WC_Wishlists_Pages::get_wishlist_page_url() ?: '',
            ];
        }
        // Wishlist for WooCommerce by WPFactory (Alg)
        if ( class_exists( 'Alg_WC_Wishlist' ) || function_exists( 'alg_wc_wishlist' ) ) {
            return [
                'type'        => 'alg',
                'ajax_action' => 'alg_wc_wishlist_add',
                'nonce'       => wp_create_nonce( 'alg-wc-wishlist-nonce' ),
                'wishlist_url'=> '',
            ];
        }
        // Favourite Products for WooCommerce (WPClever)
        if ( class_exists( 'WPCleverWoosw' ) || defined( 'WOOSW_VERSION' ) ) {
            return [
                'type'        => 'woosw',
                'ajax_action' => 'woosw_add',
                'nonce'       => wp_create_nonce( 'woosw-nonce' ),
                'wishlist_url'=> WPCleverWoosw::get_url() ?: '',
            ];
        }
        // No plugin — use our own native fallback
        return [ 'type' => 'native' ];
    }

    const SHOWCASE_KEY = 'sellai_showcase';

    /** Forget the cached welcome screen products. */
    public static function flush_showcase(): void {
        delete_transient( self::SHOWCASE_KEY );
    }

    /**
     * Welcome screen products (2.1): source, title, the question sent when the
     * visitor taps them, and up to 4 products with an image. null = none.
     *
     * @return array{source: string, title: string, ask: string, items: array}|null
     */
    public static function showcase_config(): ?array {
        $source = (string) SellAI_Options::get( 'showcase', 'bestsellers' );
        if ( 'off' === $source || ! function_exists( 'wc_get_products' ) ) return null;
        $items = self::showcase_products( $source );
        if ( ! $items ) return null;
        $texts = [
            'bestsellers' => [ 'showcase_bestsellers', 'showcase_bestsellers_ask' ],
            'featured'    => [ 'showcase_featured', 'showcase_featured_ask' ],
            'sale'        => [ 'showcase_sale', 'showcase_sale_ask' ],
            'latest'      => [ 'showcase_latest', 'showcase_latest_ask' ],
            'manual'      => [ 'showcase_featured', 'showcase_featured_ask' ],
        ];
        $t = $texts[ $source ] ?? $texts['featured'];
        return [
            'source' => $source,
            'title'  => SellAI_I18n::get( $t[0] ),
            'ask'    => SellAI_I18n::get( $t[1] ),
            'items'  => $items,
        ];
    }

    /**
     * Up to 4 published, visible, in-stock products with an image (cached 6 h).
     *
     * @return array<int,array{id:int,name:string,image:string,price:string,url:string}>
     */
    public static function showcase_products( string $source ): array {
        $ids_opt = (string) SellAI_Options::get( 'showcase_ids', '' );
        $suffix  = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
        $sig     = md5( $source . '|' . $ids_opt . '|' . $suffix . '|' . determine_locale() );
        $cached  = get_transient( self::SHOWCASE_KEY );
        if ( is_array( $cached ) && isset( $cached[ $sig ] ) && is_array( $cached[ $sig ] ) ) {
            return $cached[ $sig ];
        }

        $args = [
            'status'       => 'publish',
            'limit'        => 8,
            'visibility'   => 'catalog',
            'stock_status' => 'instock',
            'return'       => 'objects',
        ];
        switch ( $source ) {
            case 'bestsellers':
                $args['orderby']  = 'meta_value_num';
                $args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small LIMIT, cached 6 h.
                $args['order']    = 'DESC';
                break;
            case 'featured':
                $args['featured'] = true;
                break;
            case 'sale':
                $sale = function_exists( 'wc_get_product_ids_on_sale' ) ? array_slice( array_map( 'intval', wc_get_product_ids_on_sale() ), 0, 200 ) : [];
                if ( ! $sale ) return self::cache_showcase( $sig, [] );
                $args['include'] = $sale;
                break;
            case 'manual':
                $ids = array_filter( array_map( 'absint', explode( ',', $ids_opt ) ) );
                if ( ! $ids ) return self::cache_showcase( $sig, [] );
                $args['include'] = $ids;
                $args['orderby'] = 'include';
                unset( $args['visibility'] );
                break;
            default: // latest
                $args['orderby'] = 'date';
                $args['order']   = 'DESC';
        }

        $items = [];
        foreach ( (array) wc_get_products( $args ) as $product ) {
            if ( ! $product instanceof WC_Product || ! $product->get_image_id() ) continue;
            $img = wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' );
            if ( ! $img ) continue;
            $items[] = [
                'id'    => $product->get_id(),
                'name'  => html_entity_decode( wp_strip_all_tags( $product->get_name() ), ENT_QUOTES, 'UTF-8' ),
                'image' => (string) $img,
                'price' => html_entity_decode( wp_strip_all_tags( (string) $product->get_price_html() ), ENT_QUOTES, 'UTF-8' ),
                'url'   => (string) $product->get_permalink(),
            ];
            if ( count( $items ) >= 4 ) break;
        }
        /**
         * Filters the welcome screen products of the chat (2.1).
         *
         * @since 2.1.0
         *
         * @param array  $items  Products: id, name, image, price, url.
         * @param string $source bestsellers, featured, sale, latest or manual.
         */
        $items = array_values( (array) apply_filters( 'sellai_showcase_products', $items, $source ) );
        return self::cache_showcase( $sig, $items );
    }

    private static function cache_showcase( string $sig, array $items ): array {
        $cached = get_transient( self::SHOWCASE_KEY );
        $cached = is_array( $cached ) ? array_slice( $cached, -5, null, true ) : [];
        $cached[ $sig ] = $items;
        set_transient( self::SHOWCASE_KEY, $cached, 6 * HOUR_IN_SECONDS );
        return $items;
    }

    /** Renders floating toggle + chat popup into wp_footer */
    public static function inject_widget() {
        // Extension point (D): Pro can block all front-end rendering when unlicensed.
        if ( ! apply_filters( 'sellai_frontend_enabled', true ) ) return;
        if ( is_admin() ) return;
        if ( ! SellAI_Options::get( 'global_enabled', 1 ) ) return;
        if ( self::is_hidden_page() ) return;
        $inline     = false;
        $fullpage   = false;
        $product_id = 0;
        include SELLAI_PLUGIN_DIR . 'public/views/chatbot-widget.php';
    }

    /**
     * Check if the current page is in the hide_on_pages list.
     * Entries (comma or newline separated) may be page/post IDs, slugs or URL paths.
     */
    private static function is_hidden_page(): bool {
        $raw = trim( SellAI_Options::get( 'hide_on_pages', '' ) );
        if ( $raw === '' ) return false;

        $entries = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', $raw ) ) );
        if ( empty( $entries ) ) return false;

        // Current request path
        $request_uri = trim( (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH ), '/' );

        // Current page/post ID — only for singular views, the shop page and the posts page,
        // so a term ID on archive pages is never mistaken for a page ID.
        $current_id = 0;
        if ( is_singular() ) {
            $current_id = (int) get_queried_object_id();
        } elseif ( function_exists( 'is_shop' ) && is_shop() ) {
            $current_id = (int) wc_get_page_id( 'shop' );
        } elseif ( is_home() && get_option( 'page_for_posts' ) ) {
            $current_id = (int) get_option( 'page_for_posts' );
        }
        $page_slug = $current_id ? (string) get_post_field( 'post_name', $current_id ) : '';

        foreach ( $entries as $entry ) {
            if ( ctype_digit( $entry ) ) {
                if ( $current_id && (int) $entry === $current_id ) return true;
                continue;
            }
            $slug = trim( $entry, '/' );
            if ( $slug === '' ) continue;
            // Match against post slug
            if ( $page_slug !== '' && $slug === $page_slug ) return true;
            // Match against request path (supports paths like my-account/orders and their sub-paths)
            if ( $request_uri === $slug || strpos( $request_uri, $slug . '/' ) === 0 ) return true;
        }

        return false;
    }

    /* ── Color helpers ───────────────────────────────────────────────── */
    private static function rgb( $hex ) {
        $hex = ltrim( $hex, '#' );
        if ( strlen( $hex ) === 3 ) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        if ( strlen( $hex ) !== 6  ) return [ 124, 58, 237 ];
        return [ hexdec( substr($hex,0,2) ), hexdec( substr($hex,2,2) ), hexdec( substr($hex,4,2) ) ];
    }
    private static function rgba( $hex, $alpha ) {
        [ $r, $g, $b ] = self::rgb( $hex );
        return "rgba($r,$g,$b,$alpha)";
    }
    private static function darken( $hex, $pct ) {
        [ $r, $g, $b ] = self::rgb( $hex );
        $f = 1 - $pct / 100;
        return sprintf( '#%02x%02x%02x', max(0,round($r*$f)), max(0,round($g*$f)), max(0,round($b*$f)) );
    }
}
