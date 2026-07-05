<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Options {

    const OPTION_KEY = 'sellai_settings';
    private static $cache = null;

    public static function init() {
        // No register_setting needed — we use direct update_option via AJAX per tab.
        // This avoids the "missing checkbox = 0" bug when saving a single tab.
    }

    public static function get( $key = null, $default = '' ) {
        if ( self::$cache === null ) {
            self::$cache = array_merge( self::defaults(), (array) get_option( self::OPTION_KEY, [] ) );
        }
        if ( $key === null ) return self::$cache;
        return isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : $default;
    }

    public static function save_tab( string $tab, array $in ): bool {
        $current = array_merge( self::defaults(), (array) get_option( self::OPTION_KEY, [] ) );
        $updates = self::sanitize_tab( $tab, $in );
        $merged  = array_merge( $current, $updates );
        $result  = update_option( self::OPTION_KEY, $merged );
        self::$cache = null;
        return $result !== false;
    }

    /**
     * Encode 4-byte emoji as decimal HTML entities so they survive storage
     * in MySQL utf8 (3-byte) columns without being corrupted to "????".
     */
    public static function encode_emoji( string $text ): string {
        return preg_replace_callback(
            '/[\x{10000}-\x{10FFFF}]/u',
            static function ( array $m ): string {
                return '&#' . mb_ord( $m[0], 'UTF-8' ) . ';';
            },
            $text
        ) ?? $text;
    }

    /**
     * Decode HTML entities back to UTF-8 emoji for display/JS output.
     */
    public static function decode_emoji( string $text ): string {
        return html_entity_decode( $text, ENT_HTML5 | ENT_QUOTES, 'UTF-8' );
    }

    public static function defaults(): array {
        $defaults = [
            'openai_api_key'        => '',
            'openai_model'          => 'gpt-4o',
            'max_tokens'            => 600,
            'temperature'           => 0.7,
            'chat_title'            => 'AI Shopping Assistant',
            'chat_icon'             => 'chat',
            'chat_icon_url'         => '',
            'welcome_message'       => "Hi! I'm your personal shopping assistant. How can I help you today?",
            'placeholder_text'      => 'Ask me anything about our products...',
            'primary_color'         => '#7c3aed',
            'position'              => 'bottom-right',
            'offset_x'              => 24,
            'offset_y'              => 24,
            'chat_width'            => '380',
            'chat_height'           => '560',
            'quick_actions_enabled' => 1,
            'quick_action_1_label'  => 'Bestsellers',
            'quick_action_1_msg'    => 'Show me your bestselling products',
            'quick_action_2_label'  => 'Promotions',
            'quick_action_2_msg'    => 'What products are on sale right now?',
            'quick_action_3_label'  => 'Gift ideas',
            'quick_action_3_msg'    => 'I need a gift idea, can you help?',
            'global_enabled'        => 1,
            'show_on_mobile'        => 1,
            'show_on_desktop'       => 1,
            'auto_open'             => 0,
            'auto_open_delay'       => 5,
            'show_product_cards'    => 1,
            'enable_cart_add'       => 1,
            'enable_wishlist'       => 0,
            'enable_upsell'         => 1,
            'enable_crosssell'      => 1,
            'products_in_context'   => 12,
            'min_product_cards'     => 1,
            'max_product_cards'     => 6,
            'history_turns'         => 10,
            'system_prompt'         => '',
            'industry_template'     => '',
            'store_language'        => 'auto',
            'store_faq'             => '',
            'promotions'            => '',
            'msg_limit_session'     => 0,
            'msg_limit_hour'        => 0,
            'msg_limit_day'         => 0,
            'sales_mode'            => 'active',
            'ai_persona'            => 'helpful',
            'response_tone'         => 'friendly',
            'response_length'       => 'balanced',
            'use_emoji'             => 0,
            'forbidden_topics'      => '',
            'enable_logging'        => 1,
            'log_retention_days'    => 30,
            'admin_locale'          => '',
            'widget_locale'         => 'auto',
            'alert_email'           => '',
            'product_blacklist'     => '',
            'product_whitelist'     => '',
            'faq_auto_replies'      => '',
            'hide_on_pages'         => '',
            'privacy_url'           => '',
            'terms_url'             => '',
            'faq_url'               => '',
            'search_debug'             => 0,
            'delete_data_on_uninstall' => 0,
            'lead_capture_enabled'  => 0,
            'lead_capture_trigger'  => 'out_of_stock',
            'lead_capture_delay'    => 3,
            'lead_notify_admin'     => 1,
        ];

        // Extension point (E1): Pro can merge extra option defaults.
        // No listeners by default = defaults array returned unchanged.
        return apply_filters( 'sellai_default_options', $defaults );
    }

    /**
     * Sanitize only the fields belonging to the given tab.
     * Checkboxes default to 0 (unchecked) only within their own tab.
     */
    public static function sanitize_tab( string $tab, array $in ): array {
        $d   = self::defaults();
        $out = [];

        switch ( $tab ) {

            case 'general':
                $out['openai_api_key']  = sanitize_text_field( $in['openai_api_key'] ?? '' );
                $out['openai_model']    = in_array( $in['openai_model'] ?? '', [ 'gpt-5', 'gpt-4o', 'gpt-4o-mini', 'gpt-4-turbo', 'o3', 'o3-mini', 'o4-mini' ], true )
                                          ? $in['openai_model'] : 'gpt-4o';
                $out['max_tokens']      = (int) max( 100, min( 4000, $in['max_tokens']   ?? 600 ) );
                $out['temperature']     = (float) max( 0,  min( 1,   $in['temperature']  ?? 0.7 ) );
                break;

            case 'appearance':
                $out['chat_title']       = sanitize_text_field( $in['chat_title']     ?? $d['chat_title'] );
                $out['chat_icon']        = in_array( $in['chat_icon'] ?? 'chat', [ 'chat', 'robot', 'star', 'lightning', 'heart', 'sparkles', 'custom' ], true )
                                           ? $in['chat_icon'] : 'chat';
                $out['chat_icon_url']    = esc_url_raw( $in['chat_icon_url'] ?? '' );
                $out['welcome_message']  = self::encode_emoji( wp_kses( $in['welcome_message'] ?? $d['welcome_message'], [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ] ) );
                $out['placeholder_text'] = sanitize_text_field( $in['placeholder_text']     ?? $d['placeholder_text'] );
                $out['primary_color']    = sanitize_hex_color( $in['primary_color'] ?? '#7c3aed' ) ?: '#7c3aed';
                $out['position']         = in_array( $in['position'] ?? 'bottom-right', [ 'bottom-right', 'bottom-left' ], true )
                                           ? $in['position'] : 'bottom-right';
                $out['offset_x']         = max( 0, min( 500, (int) ( $in['offset_x'] ?? 24 ) ) );
                $out['offset_y']         = max( 0, min( 500, (int) ( $in['offset_y'] ?? 24 ) ) );
                $out['chat_width']       = (string) max( 280, min( 900, (int) ( $in['chat_width']  ?? 380 ) ) );
                $out['chat_height']      = (string) max( 300, min( 900, (int) ( $in['chat_height'] ?? 560 ) ) );
                $out['quick_actions_enabled'] = ! empty( $in['quick_actions_enabled'] ) ? 1 : 0;
                for ( $i = 1; $i <= 3; $i++ ) {
                    $out["quick_action_{$i}_label"] = sanitize_text_field( $in["quick_action_{$i}_label"] ?? $d["quick_action_{$i}_label"] );
                    $out["quick_action_{$i}_msg"]   = sanitize_text_field( $in["quick_action_{$i}_msg"]   ?? $d["quick_action_{$i}_msg"]   );
                }
                break;

            case 'behaviour':
                $out['global_enabled']      = ! empty( $in['global_enabled']      ) ? 1 : 0;
                $out['show_on_mobile']      = ! empty( $in['show_on_mobile']       ) ? 1 : 0;
                $out['auto_open']           = ! empty( $in['auto_open']            ) ? 1 : 0;
                $out['auto_open_delay']     = (int) max( 1, min( 60, $in['auto_open_delay']    ?? 5  ) );
                $out['show_product_cards']  = ! empty( $in['show_product_cards']   ) ? 1 : 0;
                $out['enable_cart_add']     = ! empty( $in['enable_cart_add']      ) ? 1 : 0;
                $out['enable_wishlist']     = ! empty( $in['enable_wishlist']      ) ? 1 : 0;
                $out['enable_upsell']       = ! empty( $in['enable_upsell']        ) ? 1 : 0;
                $out['enable_crosssell']    = ! empty( $in['enable_crosssell']     ) ? 1 : 0;
                $out['products_in_context'] = (int) max( 5, min( 100, $in['products_in_context'] ?? 12 ) );
                $out['min_product_cards']   = (int) max( 0, min( 20, $in['min_product_cards'] ?? 1 ) );
                $out['max_product_cards']   = (int) max( 1, min( 20, $in['max_product_cards'] ?? 6 ) );
                $out['hide_on_pages']       = sanitize_textarea_field( $in['hide_on_pages'] ?? '' );
                break;

            case 'prompt':
                $valid_templates = [ '', 'fashion', 'electronics', 'home_garden', 'sports', 'petshop', 'construction', 'cosmetics', 'food', 'toys', 'automotive', 'electrical', 'medical' ];
                $out['industry_template'] = in_array( $in['industry_template'] ?? '', $valid_templates, true )
                                            ? $in['industry_template'] : '';
                $out['store_language']    = sanitize_text_field( $in['store_language'] ?? 'auto' );
                $out['promotions']        = sanitize_textarea_field( $in['promotions'] ?? '' );
                $out['msg_limit_session'] = max( 0, (int) ( $in['msg_limit_session'] ?? 0 ) );
                $out['msg_limit_hour']    = max( 0, (int) ( $in['msg_limit_hour']    ?? 0 ) );
                $out['msg_limit_day']     = max( 0, (int) ( $in['msg_limit_day']     ?? 0 ) );
                $valid_modes = [ 'passive', 'active', 'aggressive' ];
                $out['sales_mode'] = in_array( $in['sales_mode'] ?? 'active', $valid_modes, true ) ? $in['sales_mode'] : 'active';
                $out['ai_persona'] = in_array( $in['ai_persona'] ?? 'helpful', [ 'expert', 'stylist', 'sales', 'helpful' ], true ) ? $in['ai_persona'] : 'helpful';
                $out['store_faq']         = sanitize_textarea_field( $in['store_faq']        ?? '' );
                $out['response_tone']     = in_array( $in['response_tone'] ?? '', [ 'formal', 'friendly', 'casual' ], true )
                                            ? $in['response_tone'] : 'friendly';
                $out['response_length']   = in_array( $in['response_length'] ?? '', [ 'concise', 'balanced', 'detailed' ], true )
                                            ? $in['response_length'] : 'balanced';
                $out['use_emoji']         = ! empty( $in['use_emoji']   ) ? 1 : 0;
                $out['forbidden_topics']  = sanitize_textarea_field( $in['forbidden_topics'] ?? '' );
                $out['system_prompt']     = sanitize_textarea_field( $in['system_prompt']    ?? '' );
                $out['history_turns']     = (int) max( 1, min( 30, $in['history_turns']      ?? 10 ) );
                break;

            case 'advanced':
                $out['enable_logging']     = ! empty( $in['enable_logging']    ) ? 1 : 0;
                $out['log_retention_days'] = (int) max( 1, min( 365, $in['log_retention_days'] ?? 30 ) );
                $out['widget_locale']      = sanitize_text_field( $in['widget_locale'] ?? 'auto' );
                $out['alert_email']        = sanitize_email( $in['alert_email'] ?? '' );
                $out['product_blacklist']  = sanitize_textarea_field( $in['product_blacklist'] ?? '' );
                $out['product_whitelist']  = sanitize_textarea_field( $in['product_whitelist'] ?? '' );
                $out['faq_auto_replies']   = sanitize_textarea_field( $in['faq_auto_replies']  ?? '' );
                $out['search_debug']             = ! empty( $in['search_debug'] ) ? 1 : 0;
                $out['delete_data_on_uninstall'] = ! empty( $in['delete_data_on_uninstall'] ) ? 1 : 0;
                break;

            /* ── New consolidated tabs ── */
            case 'api':
                $out['openai_api_key'] = sanitize_text_field( $in['openai_api_key'] ?? '' );
                $out['openai_model']   = in_array( $in['openai_model'] ?? '', [ 'gpt-5', 'gpt-4o', 'gpt-4o-mini', 'gpt-4-turbo', 'o3', 'o3-mini', 'o4-mini' ], true )
                                         ? $in['openai_model'] : 'gpt-4o';
                $out['max_tokens']     = (int) max( 100, min( 4000, $in['max_tokens']  ?? 600 ) );
                $out['temperature']    = (float) max( 0,  min( 1,   $in['temperature'] ?? 0.7 ) );
                $out['global_enabled'] = ! empty( $in['global_enabled'] ) ? 1 : 0;
                break;

            case 'design':
                $out['chat_title']       = sanitize_text_field( $in['chat_title']     ?? $d['chat_title'] );
                $out['chat_icon']        = in_array( $in['chat_icon'] ?? 'chat', [ 'chat', 'robot', 'star', 'lightning', 'heart', 'sparkles', 'custom' ], true )
                                           ? $in['chat_icon'] : 'chat';
                $out['chat_icon_url']    = esc_url_raw( $in['chat_icon_url'] ?? '' );
                $out['welcome_message']  = self::encode_emoji( wp_kses( $in['welcome_message'] ?? $d['welcome_message'], [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ] ) );
                $out['placeholder_text'] = sanitize_text_field( $in['placeholder_text']     ?? $d['placeholder_text'] );
                $out['primary_color']    = sanitize_hex_color( $in['primary_color'] ?? '#7c3aed' ) ?: '#7c3aed';
                $out['position']         = in_array( $in['position'] ?? 'bottom-right', [ 'bottom-right', 'bottom-left' ], true )
                                           ? $in['position'] : 'bottom-right';
                $out['offset_x']         = max( 0, min( 500, (int) ( $in['offset_x'] ?? 24 ) ) );
                $out['offset_y']         = max( 0, min( 500, (int) ( $in['offset_y'] ?? 24 ) ) );
                $out['chat_width']       = (string) max( 280, min( 900, (int) ( $in['chat_width']  ?? 380 ) ) );
                $out['chat_height']      = (string) max( 300, min( 900, (int) ( $in['chat_height'] ?? 560 ) ) );
                $out['show_on_mobile']   = ! empty( $in['show_on_mobile'] ) ? 1 : 0;
                $out['auto_open']        = ! empty( $in['auto_open'] ) ? 1 : 0;
                $out['auto_open_delay']  = (int) max( 1, min( 60, $in['auto_open_delay'] ?? 5 ) );
                $out['show_product_cards']  = ! empty( $in['show_product_cards'] ) ? 1 : 0;
                $out['enable_cart_add']     = ! empty( $in['enable_cart_add'] ) ? 1 : 0;
                $out['products_in_context'] = (int) max( 5, min( 100, $in['products_in_context'] ?? 12 ) );
                $out['min_product_cards']   = (int) max( 0, min( 20, $in['min_product_cards'] ?? 1 ) );
                $out['max_product_cards']   = (int) max( 1, min( 20, $in['max_product_cards'] ?? 6 ) );
                $out['enable_wishlist']     = ! empty( $in['enable_wishlist'] ) ? 1 : 0;
                $out['quick_actions_enabled'] = ! empty( $in['quick_actions_enabled'] ) ? 1 : 0;
                for ( $i = 1; $i <= 3; $i++ ) {
                    $out["quick_action_{$i}_label"] = sanitize_text_field( $in["quick_action_{$i}_label"] ?? $d["quick_action_{$i}_label"] );
                    $out["quick_action_{$i}_msg"]   = sanitize_text_field( $in["quick_action_{$i}_msg"]   ?? $d["quick_action_{$i}_msg"] );
                }
                break;

            case 'advanced_all':
                // Everything not in api/design: prompt + behaviour extras + logging + embeddings + export
                $valid_templates = [ '', 'fashion', 'electronics', 'home_garden', 'sports', 'petshop', 'construction', 'cosmetics', 'food', 'toys', 'automotive', 'electrical', 'medical' ];
                $out['industry_template'] = in_array( $in['industry_template'] ?? '', $valid_templates, true ) ? $in['industry_template'] : '';
                $out['store_language']    = sanitize_text_field( $in['store_language'] ?? 'auto' );
                $out['system_prompt']     = sanitize_textarea_field( $in['system_prompt']    ?? '' );
                $out['store_faq']         = sanitize_textarea_field( $in['store_faq']        ?? '' );
                $out['promotions']        = sanitize_textarea_field( $in['promotions']       ?? '' );
                $out['forbidden_topics']  = sanitize_textarea_field( $in['forbidden_topics'] ?? '' );
                $out['response_tone']     = in_array( $in['response_tone'] ?? '', [ 'formal', 'friendly', 'casual' ], true ) ? $in['response_tone'] : 'friendly';
                $out['response_length']   = in_array( $in['response_length'] ?? '', [ 'concise', 'balanced', 'detailed' ], true ) ? $in['response_length'] : 'balanced';
                $out['sales_mode']        = in_array( $in['sales_mode'] ?? 'active', [ 'passive', 'active', 'aggressive' ], true ) ? $in['sales_mode'] : 'active';
                $out['ai_persona']        = in_array( $in['ai_persona'] ?? 'helpful', [ 'expert', 'stylist', 'sales', 'helpful' ], true ) ? $in['ai_persona'] : 'helpful';
                $out['use_emoji']         = ! empty( $in['use_emoji'] ) ? 1 : 0;
                $out['history_turns']     = (int) max( 1, min( 30, $in['history_turns'] ?? 10 ) );
                $out['msg_limit_session'] = max( 0, (int) ( $in['msg_limit_session'] ?? 0 ) );
                $out['msg_limit_hour']    = max( 0, (int) ( $in['msg_limit_hour']    ?? 0 ) );
                $out['msg_limit_day']     = max( 0, (int) ( $in['msg_limit_day']     ?? 0 ) );
                $out['enable_upsell']     = ! empty( $in['enable_upsell'] ) ? 1 : 0;
                $out['enable_crosssell']  = ! empty( $in['enable_crosssell'] ) ? 1 : 0;
                $out['hide_on_pages']     = sanitize_textarea_field( $in['hide_on_pages'] ?? '' );
                $out['min_product_cards'] = (int) max( 0, min( 20, $in['min_product_cards'] ?? 1 ) );
                $out['max_product_cards'] = (int) max( 1, min( 20, $in['max_product_cards'] ?? 6 ) );
                $out['enable_logging']     = ! empty( $in['enable_logging'] ) ? 1 : 0;
                $out['log_retention_days'] = (int) max( 1, min( 365, $in['log_retention_days'] ?? 30 ) );
                $valid_admin_locales = [ '', 'en', 'pl_PL', 'de_DE', 'fr_FR', 'es_ES', 'it_IT' ];
                $out['admin_locale']       = in_array( $in['admin_locale'] ?? '', $valid_admin_locales, true )
                    ? $in['admin_locale'] : '';
                $out['widget_locale']      = sanitize_text_field( $in['widget_locale'] ?? 'auto' );
                $out['alert_email']        = sanitize_email( $in['alert_email'] ?? '' );
                $out['product_blacklist']  = sanitize_textarea_field( $in['product_blacklist'] ?? '' );
                $out['product_whitelist']  = sanitize_textarea_field( $in['product_whitelist'] ?? '' );
                $out['faq_auto_replies']   = sanitize_textarea_field( $in['faq_auto_replies']  ?? '' );
                $out['privacy_url']        = esc_url_raw( $in['privacy_url'] ?? '' );
                $out['terms_url']          = esc_url_raw( $in['terms_url']   ?? '' );
                $out['faq_url']            = esc_url_raw( $in['faq_url']     ?? '' );
                $out['search_debug']             = ! empty( $in['search_debug'] ) ? 1 : 0;
                $out['delete_data_on_uninstall'] = ! empty( $in['delete_data_on_uninstall'] ) ? 1 : 0;
                $out['lead_capture_enabled'] = ! empty( $in['lead_capture_enabled'] ) ? 1 : 0;
                $out['lead_capture_trigger'] = in_array( $in['lead_capture_trigger'] ?? 'out_of_stock',
                    [ 'out_of_stock', 'after_n_messages', 'proactive' ], true )
                    ? $in['lead_capture_trigger'] : 'out_of_stock';
                $out['lead_capture_delay']   = (int) max( 1, min( 20, $in['lead_capture_delay'] ?? 3 ) );
                $out['lead_notify_admin']    = ! empty( $in['lead_notify_admin'] ) ? 1 : 0;
                // Wishlist (also saved via design tab, kept here for advanced_all completeness)
                $out['enable_wishlist']        = ! empty( $in['enable_wishlist'] ) ? 1 : 0;
                break;
        }

        // Extension point (E2): Pro can whitelist/sanitize its own keys on the
        // already-sanitized output. No listeners by default = $out unchanged.
        return apply_filters( 'sellai_sanitize_settings', $out, $tab, $in );
    }

    /** Legacy full sanitize — kept for compatibility if needed */
    public static function sanitize( $in ): array {
        $out = [];
        foreach ( [ 'general', 'appearance', 'behaviour', 'prompt', 'advanced' ] as $tab ) {
            $out = array_merge( $out, self::sanitize_tab( $tab, $in ) );
        }
        self::$cache = null;
        return $out;
    }
}
