<?php
/**
 * SellAI_Store_Facts: store information read from WooCommerce settings
 * (since 2.0): shipping zones and methods with their costs, the free
 * shipping threshold, payment methods and the store address. Always
 * current, so the shop does not have to copy it into the FAQ.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Store_Facts {

    const CACHE_KEY = 'sellai_store_facts';
    const CACHE_TTL = 12 * HOUR_IN_SECONDS;

    public static function init(): void {
        foreach ( [
            'woocommerce_update_options',
            'woocommerce_shipping_zone_method_added',
            'woocommerce_shipping_zone_method_deleted',
            'woocommerce_shipping_zone_method_status_toggled',
            'woocommerce_after_shipping_zone_object_save',
            'woocommerce_delete_shipping_zone',
            'woocommerce_update_options_shipping',
            'woocommerce_update_options_checkout',
            'woocommerce_update_options_general',
        ] as $hook ) {
            add_action( $hook, [ __CLASS__, 'flush' ] );
        }
        // Shipping method settings are saved as options woocommerce_{method}_{instance}_settings.
        add_action( 'updated_option', [ __CLASS__, 'maybe_flush' ], 10, 1 );
    }

    public static function enabled(): bool {
        return (bool) SellAI_Options::get( 'store_facts_enabled', 1 );
    }

    public static function flush(): void {
        delete_transient( self::CACHE_KEY . '_' . self::cache_suffix() );
        delete_transient( self::CACHE_KEY );
    }

    /** @param string $option Updated option name. */
    public static function maybe_flush( $option ): void {
        $option = (string) $option;
        if ( 0 === strpos( $option, 'woocommerce_' ) && ( false !== strpos( $option, '_settings' ) || 0 === strpos( $option, 'woocommerce_store_' ) || 0 === strpos( $option, 'woocommerce_default_country' ) ) ) {
            self::flush();
        }
    }

    private static function cache_suffix(): string {
        return function_exists( 'get_woocommerce_currency' ) ? strtolower( get_woocommerce_currency() ) : 'x';
    }

    /** Prompt text ('' when switched off or WooCommerce is missing). */
    public static function prompt_text(): string {
        if ( ! self::enabled() || ! function_exists( 'WC' ) ) return '';
        $key    = self::CACHE_KEY . '_' . self::cache_suffix();
        $cached = get_transient( $key );
        if ( is_string( $cached ) ) return $cached;
        $text = self::build();
        set_transient( $key, $text, self::CACHE_TTL );
        return $text;
    }

    /** All facts as text. */
    public static function build(): string {
        $parts = array_filter( [
            self::address_text(),
            self::shipping_text(),
            self::payment_text(),
        ] );
        $text = implode( "\n\n", $parts );
        /**
         * Filters the store facts read from WooCommerce for the AI.
         *
         * @since 2.0.0
         *
         * @param string $text Facts as text ('' = none).
         */
        return trim( (string) apply_filters( 'sellai_store_facts', $text ) );
    }

    /** Store address and currency. */
    public static function address_text(): string {
        $lines = [];
        $addr  = array_filter( [
            trim( (string) get_option( 'woocommerce_store_address', '' ) ),
            trim( (string) get_option( 'woocommerce_store_address_2', '' ) ),
            trim( trim( (string) get_option( 'woocommerce_store_postcode', '' ) ) . ' ' . trim( (string) get_option( 'woocommerce_store_city', '' ) ) ),
        ] );
        $country = (string) get_option( 'woocommerce_default_country', '' );
        $cc      = explode( ':', $country )[0];
        if ( $cc && function_exists( 'WC' ) && WC()->countries ) {
            $names = WC()->countries->get_countries();
            if ( isset( $names[ $cc ] ) ) $addr[] = html_entity_decode( (string) $names[ $cc ], ENT_QUOTES, 'UTF-8' );
        }
        if ( $addr ) $lines[] = 'Store address: ' . implode( ', ', $addr );
        if ( function_exists( 'get_woocommerce_currency' ) ) {
            $lines[] = 'Currency: ' . get_woocommerce_currency();
        }
        if ( function_exists( 'wc_tax_enabled' ) && wc_tax_enabled() ) {
            $lines[] = 'Prices in the shop are shown ' . ( 'incl' === get_option( 'woocommerce_tax_display_shop', 'excl' ) ? 'including' : 'excluding' ) . ' tax.';
        }
        return $lines ? "### Store\n" . implode( "\n", $lines ) : '';
    }

    /** Shipping zones and their enabled methods with costs. */
    public static function shipping_text(): string {
        if ( ! class_exists( 'WC_Shipping_Zones' ) ) return '';
        if ( 'disabled' === get_option( 'woocommerce_ship_to_countries', '' ) ) return '';
        $zones = [];
        foreach ( (array) WC_Shipping_Zones::get_zones() as $z ) {
            $zone = WC_Shipping_Zones::get_zone( (int) $z['id'] );
            if ( $zone ) $zones[] = $zone;
        }
        $rest = WC_Shipping_Zones::get_zone( 0 );
        if ( $rest ) $zones[] = $rest;

        $lines = [];
        foreach ( $zones as $zone ) {
            $methods = [];
            foreach ( (array) $zone->get_shipping_methods( true ) as $method ) {
                $m = self::method_text( $method );
                if ( '' !== $m ) $methods[] = '- ' . $m;
            }
            if ( ! $methods ) continue;
            $name  = 0 === (int) $zone->get_id() ? 'Other locations' : html_entity_decode( (string) $zone->get_zone_name(), ENT_QUOTES, 'UTF-8' );
            $where = 0 === (int) $zone->get_id() ? '' : wp_strip_all_tags( html_entity_decode( (string) $zone->get_formatted_location( 20 ), ENT_QUOTES, 'UTF-8' ) );
            $lines[] = 'Zone "' . $name . '"' . ( '' !== $where && $where !== $name ? ' (' . $where . ')' : '' ) . ":\n" . implode( "\n", $methods );
        }
        if ( ! $lines ) return '';
        return "### Shipping methods and costs (from the WooCommerce settings)\n" . implode( "\n", $lines )
            . "\nThe exact cost is calculated in the cart and at checkout.";
    }

    /** One shipping method as text. */
    private static function method_text( $method ): string {
        if ( ! is_object( $method ) ) return '';
        $title = html_entity_decode( wp_strip_all_tags( (string) $method->get_title() ), ENT_QUOTES, 'UTF-8' );
        $id    = (string) $method->id;
        $opt   = static function ( string $key ) use ( $method ): string {
            return method_exists( $method, 'get_option' ) ? trim( (string) $method->get_option( $key, '' ) ) : '';
        };
        $text = $title;
        if ( 'free_shipping' === $id ) {
            $requires = $opt( 'requires' );
            $min      = $opt( 'min_amount' );
            if ( in_array( $requires, [ 'min_amount', 'either', 'both' ], true ) && is_numeric( $min ) && (float) $min > 0 ) {
                $text .= ': free for orders from ' . self::price( (float) $min );
                if ( 'either' === $requires ) $text .= ' or with a free shipping coupon';
                if ( 'both' === $requires ) $text .= ' with a free shipping coupon';
            } elseif ( 'coupon' === $requires ) {
                $text .= ': free with a free shipping coupon';
            } else {
                $text .= ': free';
            }
        } elseif ( in_array( $id, [ 'flat_rate', 'local_pickup', 'pickup_location' ], true ) ) {
            $cost = $opt( 'cost' );
            if ( '' === $cost || ( is_numeric( $cost ) && 0.0 === (float) $cost ) ) {
                $text .= 'local_pickup' === $id || 'pickup_location' === $id ? ': free' : '';
            } elseif ( is_numeric( str_replace( ',', '.', $cost ) ) ) {
                $text .= ': ' . self::price( (float) str_replace( ',', '.', $cost ) );
            } else {
                $text .= ': cost depends on the cart';
            }
            if ( 'flat_rate' === $id && method_exists( $method, 'get_option' ) ) {
                $has_class_costs = false;
                foreach ( (array) ( method_exists( $method, 'get_instance_option_key' ) ? get_option( $method->get_instance_option_key(), [] ) : [] ) as $k => $v ) {
                    if ( 0 === strpos( (string) $k, 'class_cost_' ) && '' !== trim( (string) $v ) ) $has_class_costs = true;
                }
                if ( $has_class_costs ) $text .= ' (some products cost more to ship)';
            }
        }
        return $text;
    }

    /** Enabled payment methods. */
    public static function payment_text(): string {
        if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) return '';
        $titles = [];
        foreach ( (array) WC()->payment_gateways()->payment_gateways() as $gateway ) {
            if ( ! is_object( $gateway ) || 'yes' !== $gateway->enabled ) continue;
            $t = trim( html_entity_decode( wp_strip_all_tags( (string) $gateway->get_title() ), ENT_QUOTES, 'UTF-8' ) );
            if ( '' !== $t ) $titles[] = '- ' . $t;
        }
        return $titles ? "### Payment methods\n" . implode( "\n", array_unique( $titles ) ) : '';
    }

    private static function price( float $amount ): string {
        $decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
        $currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
        $num      = floor( $amount ) == $amount ? number_format( $amount, 0, '.', '' ) : number_format( $amount, $decimals, '.', '' );
        return trim( $num . ' ' . $currency );
    }
}
