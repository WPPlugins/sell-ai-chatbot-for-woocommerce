<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// Persona / industry prompt texts (legacy values, see legacy_prompt_value()).
require_once __DIR__ . '/class-sellai-prompt-presets.php';

class SellAI_Options {

    const OPTION_KEY = 'sellai_settings';
    private static $cache = null;

    /** Set once the 1.4.6 settings upgrade ran: 'fresh' (new install) or 'existing'. */
    const UPGRADE_146_OPTION = 'sellai_146_settings';

    /** Pending "new settings in 1.4.6" admin notice (existing installs only). */
    const UPGRADE_146_NOTICE_OPTION = 'sellai_146_notice';

    /** Set once the 1.5.0 settings upgrade ran: 'fresh' (new install) or 'existing'. */
    const UPGRADE_150_OPTION = 'sellai_150_settings';

    /**
     * Persona / industry template values saved before 1.5.0 that the free
     * plugin keeps applying (see legacy_prompt_value()). Array with the keys
     * 'ai_persona' and/or 'industry_template'; empty for new installs.
     */
    const LEGACY_PROMPT_OPTION = 'sellai_legacy_prompt';

    /** Industry keys saved by the 1.4.5 setup wizard => current template keys. */
    const LEGACY_INDUSTRY_KEYS = [
        'home'   => 'home_garden',
        'beauty' => 'cosmetics',
        'pets'   => 'petshop',
        'health' => 'medical',
    ];

    public static function init() {
        // No register_setting needed — we use direct update_option via AJAX per tab.
        // This avoids the "missing checkbox = 0" bug when saving a single tab.
        self::maybe_upgrade_146();
        self::maybe_upgrade_150();
    }

    /**
     * Values that keep the 1.4.5 behaviour on sites installed before 1.4.6:
     * no rate limits, no daily cap, no automatic deletion of leads / history.
     * New installs use defaults() instead.
     */
    public static function legacy_defaults(): array {
        return [
            'msg_limit_session'      => 0,
            'msg_limit_hour'         => 0,
            'daily_request_limit'    => 0,
            'lead_retention_days'    => 0,
            'history_retention_days' => 0,
        ];
    }

    /**
     * A fresh install has neither saved settings nor a recorded plugin version.
     */
    public static function is_fresh_install(): bool {
        return empty( get_option( self::OPTION_KEY ) ) && false === get_option( 'sellai_version' );
    }

    /**
     * Mark this site as a new install (called on activation before anything is saved).
     */
    public static function mark_fresh_install(): void {
        update_option( self::UPGRADE_146_OPTION, 'fresh' );
        update_option( self::UPGRADE_150_OPTION, 'fresh' );
        update_option( self::LEGACY_PROMPT_OPTION, [], false );
    }

    /**
     * One-time 1.4.6 settings upgrade. Existing installs keep every saved value;
     * settings that did not exist before 1.4.6 (or were never saved) get the
     * values that keep the previous behaviour, and the admin is told about the
     * new protections instead. Fresh installs keep the safe defaults.
     */
    private static function maybe_upgrade_146(): void {
        if ( get_option( self::UPGRADE_146_OPTION ) ) return;

        if ( self::is_fresh_install() ) {
            self::mark_fresh_install();
            return;
        }

        $stored = get_option( self::OPTION_KEY, [] );
        $stored = is_array( $stored ) ? $stored : [];

        foreach ( self::legacy_defaults() as $key => $value ) {
            if ( ! array_key_exists( $key, $stored ) ) {
                $stored[ $key ] = $value;
            }
        }

        $industry = (string) ( $stored['industry_template'] ?? '' );
        if ( isset( self::LEGACY_INDUSTRY_KEYS[ $industry ] ) ) {
            $stored['industry_template'] = self::LEGACY_INDUSTRY_KEYS[ $industry ];
        }

        update_option( self::OPTION_KEY, $stored );
        self::$cache = null;

        if ( self::upgrade_notice_items( $stored ) ) {
            update_option( self::UPGRADE_146_NOTICE_OPTION, 1, false );
        }
        update_option( self::UPGRADE_146_OPTION, 'existing' );
    }

    /**
     * Lines of the "new settings in 1.4.6" notice that still apply to the given settings.
     *
     * @return string[] Subset of 'rate_limits', 'daily_cap', 'retention'.
     */
    public static function upgrade_notice_items( ?array $opts = null ): array {
        $opts  = $opts ?? self::get();
        $items = [];
        if ( empty( $opts['msg_limit_session'] ) || empty( $opts['msg_limit_hour'] ) ) {
            $items[] = 'rate_limits';
        }
        if ( empty( $opts['daily_request_limit'] ) ) {
            $items[] = 'daily_cap';
        }
        if ( empty( $opts['lead_retention_days'] ) || empty( $opts['history_retention_days'] ) ) {
            $items[] = 'retention';
        }
        return $items;
    }

    /**
     * One-time 1.5.0 upgrade. The AI persona and the industry templates became
     * Sell.AI Pro features in 1.5.0, but nothing an existing site already had
     * may change by itself: a persona or industry template saved before 1.5.0
     * (the 1.4.x setup wizard saved an industry template) is recorded here and
     * keeps being applied by the free plugin. New installs record nothing.
     */
    private static function maybe_upgrade_150(): void {
        if ( get_option( self::UPGRADE_150_OPTION ) ) return;

        if ( self::is_fresh_install() ) {
            self::mark_fresh_install();
            return;
        }

        $stored = get_option( self::OPTION_KEY, [] );
        $stored = is_array( $stored ) ? $stored : [];
        $legacy = [];

        $industry = (string) ( $stored['industry_template'] ?? '' );
        if ( SellAI_Prompt_Presets::is_industry( $industry ) ) {
            $legacy['industry_template'] = $industry;
        }
        $persona = (string) ( $stored['ai_persona'] ?? '' );
        if ( $persona !== SellAI_Prompt_Presets::DEFAULT_PERSONA && SellAI_Prompt_Presets::is_persona( $persona ) ) {
            $legacy['ai_persona'] = $persona;
        }

        update_option( self::LEGACY_PROMPT_OPTION, $legacy, false );
        update_option( self::UPGRADE_150_OPTION, 'existing' );
    }

    /**
     * Persona or industry template the free plugin applies on its own:
     * the value saved before 1.5.0, as long as it is still the saved value.
     * Anything else (new installs, or a value later chosen in Sell.AI Pro)
     * returns the neutral default, so it only applies through Pro.
     *
     * @param string $key 'ai_persona' or 'industry_template'.
     */
    public static function legacy_prompt_value( string $key ): string {
        $default = $key === 'ai_persona' ? SellAI_Prompt_Presets::DEFAULT_PERSONA : '';
        $legacy  = get_option( self::LEGACY_PROMPT_OPTION, [] );
        if ( ! is_array( $legacy ) || ! isset( $legacy[ $key ] ) ) {
            return $default;
        }
        $saved = (string) self::get( $key, $default );
        return $saved === (string) $legacy[ $key ] ? $saved : $default;
    }

    /**
     * Legacy persona / industry template values the free plugin currently
     * applies (see legacy_prompt_value()); empty when it uses the neutral prompt.
     *
     * @return array<string, string> Subset of 'persona' / 'industry' => saved value.
     */
    public static function applied_legacy_prompt(): array {
        $applied = [];
        $persona = self::legacy_prompt_value( 'ai_persona' );
        if ( $persona !== SellAI_Prompt_Presets::DEFAULT_PERSONA ) {
            $applied['persona'] = $persona;
        }
        $industry = self::legacy_prompt_value( 'industry_template' );
        if ( $industry !== '' ) {
            $applied['industry'] = $industry;
        }
        return $applied;
    }

    /**
     * Stop applying the persona / industry template saved before 1.5.0: the
     * free plugin uses the neutral prompt from now on. The values stay in the
     * settings (Sell.AI Pro shows them as its current choice).
     */
    public static function clear_legacy_prompt(): void {
        update_option( self::LEGACY_PROMPT_OPTION, [], false );
    }

    /**
     * Industry prompt templates: key => label.
     *
     * @deprecated 1.5.0 Use SellAI_Prompt_Presets::industry_templates().
     */
    public static function industry_templates(): array {
        return SellAI_Prompt_Presets::industry_templates();
    }

    /**
     * Checkbox settings (every tab). An unchecked box is not submitted, so a
     * missing checkbox means 0 — but only on a tab that renders it (see
     * TAB_CHECKBOXES). Every other setting missing from a submitted tab keeps
     * its stored value (see sanitize_tab()).
     */
    const CHECKBOX_KEYS = [
        'quick_actions_enabled', 'global_enabled', 'show_on_mobile', 'auto_open', 'show_product_cards',
        'enable_cart_add', 'enable_wishlist', 'enable_upsell', 'enable_crosssell', 'use_emoji',
        'enable_logging', 'search_debug', 'delete_data_on_uninstall', 'lead_capture_enabled', 'lead_notify_admin',
        'lead_customer_email', 'ai_notice', 'follow_ups', 'feedback_enabled', 'launcher_thumbs',
    ];

    /**
     * Checkboxes each Settings tab renders (admin/views/settings.php; the
     * Advanced tab is saved as 'advanced_all'). Only these are reset to 0 when
     * missing from a save of that tab; a checkbox sanitized by a tab that does
     * not render it changes only when it is submitted (e.g. settings import).
     * The pre-1.5 tabs (general, appearance, behaviour, prompt, advanced) are
     * no longer rendered, so they reset nothing.
     */
    const TAB_CHECKBOXES = [
        'api'          => [],
        'design'       => [ 'show_on_mobile', 'auto_open', 'show_product_cards', 'enable_cart_add', 'enable_wishlist', 'quick_actions_enabled', 'ai_notice', 'follow_ups', 'feedback_enabled', 'launcher_thumbs' ],
        'advanced_all' => [ 'enable_logging', 'delete_data_on_uninstall' ],
        // 2.0 tabs saved through the advanced_all fields.
        'assistant'    => [ 'use_emoji' ],
        'contact'      => [ 'lead_capture_enabled', 'lead_notify_admin', 'lead_customer_email' ],
    ];

    /**
     * A submitted select value if it is one of $allowed, else $default
     * (also when the field was not submitted at all).
     */
    private static function choice( array $in, string $key, array $allowed, string $default ): string {
        $value = $in[ $key ] ?? null;
        return in_array( $value, $allowed, true ) ? (string) $value : $default;
    }

    /** Tab names handled by sanitize_tab() itself; add-on tabs cannot reuse them. */
    const CORE_SETTINGS_TABS = [ 'general', 'appearance', 'behaviour', 'prompt', 'advanced', 'advanced_all', 'api', 'design', 'assistant', 'contact' ];

    /**
     * Extra tabs of the Settings page registered by add-ons: slug => label.
     */
    public static function extra_settings_tabs(): array {
        /**
         * Filters the extra tabs of the Settings page.
         *
         * A tab is rendered by the sellai_settings_render_tab action inside the
         * settings form (nonce, Save button and AJAX save are provided). On save,
         * the submitted sellai_settings[...] fields reach the sellai_sanitize_settings
         * filter with $tab = the tab slug; only keys returned there are stored.
         *
         * @since 1.5.0
         *
         * @param array<string,string> $tabs Tab slug => label. Empty by default.
         */
        $tabs = apply_filters( 'sellai_settings_tabs', [] );
        $out  = [];
        foreach ( is_array( $tabs ) ? $tabs : [] as $slug => $label ) {
            $slug = sanitize_key( (string) $slug );
            if ( $slug !== '' && ! in_array( $slug, self::CORE_SETTINGS_TABS, true ) ) {
                $out[ $slug ] = (string) $label;
            }
        }
        return $out;
    }

    /**
     * Whether the current user may set, replace or remove the OpenAI API key:
     * administrators only (manage_options). Shop Managers can use the rest of
     * the settings; their key changes are ignored.
     */
    public static function can_change_api_key(): bool {
        return current_user_can( 'manage_options' );
    }

    /**
     * Resolve the API key submitted from an admin form.
     * A newly typed key always wins; otherwise the "remove" checkbox clears the
     * stored key, and an empty field keeps it. Without manage_options the
     * stored key is kept whatever was submitted.
     */
    private static function sanitize_api_key( array $in ): string {
        if ( ! self::can_change_api_key() ) {
            $stored = (array) get_option( self::OPTION_KEY, [] );
            return (string) ( $stored['openai_api_key'] ?? '' );
        }
        $submitted = is_string( $in['openai_api_key'] ?? null ) ? trim( sanitize_text_field( $in['openai_api_key'] ) ) : '';
        if ( $submitted !== '' ) {
            return $submitted;
        }
        if ( ! empty( $in['openai_api_key_remove'] ) ) {
            return '';
        }
        $stored = (array) get_option( self::OPTION_KEY, [] );
        return (string) ( $stored['openai_api_key'] ?? '' );
    }

    /**
     * Saved settings without null values. Up to 1.4.6 saving the Advanced tab
     * could store null for fields the form did not submit (e.g. 'sales_mode',
     * 'ai_persona'); such keys fall back to their default.
     */
    private static function stored(): array {
        return array_filter( (array) get_option( self::OPTION_KEY, [] ), static fn( $v ) => $v !== null );
    }

    public static function get( $key = null, $default = '' ) {
        if ( self::$cache === null ) {
            self::$cache = array_merge( self::defaults(), self::stored() );
        }
        if ( $key === null ) return self::$cache;
        return isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : $default;
    }

    /** Quick replies field: one question per line, at most 4 lines of 80 characters. */
    public static function sanitize_quick_replies( string $raw ): string {
        $lines = array_filter( array_map( static function ( $l ) {
            return mb_substr( trim( sanitize_text_field( $l ) ), 0, 80 );
        }, preg_split( '/\R/', $raw ) ?: [] ) );
        return implode( "\n", array_slice( array_values( $lines ), 0, 4 ) );
    }

    /**
     * Quick replies shown under the welcome message (as in Sell.AI Services):
     * the questions set in the Chat window settings; none set = the 1.x quick
     * actions if they were changed, otherwise three default questions in the
     * chat language. Empty when switched off.
     *
     * @return string[]
     */
    public static function quick_replies(): array {
        if ( ! self::get( 'quick_actions_enabled', 1 ) ) return [];
        $raw = trim( (string) self::get( 'quick_replies', '' ) );
        if ( '' !== $raw ) {
            return array_slice( array_values( array_filter( array_map( 'trim', explode( "\n", $raw ) ) ) ), 0, 4 );
        }
        $d      = self::defaults();
        $legacy = [];
        $custom = false;
        for ( $i = 1; $i <= 3; $i++ ) {
            $msg = trim( (string) self::get( "quick_action_{$i}_msg", '' ) );
            if ( $msg !== (string) $d["quick_action_{$i}_msg"] || trim( (string) self::get( "quick_action_{$i}_label", '' ) ) !== (string) $d["quick_action_{$i}_label"] ) {
                $custom = true;
            }
            if ( '' !== $msg ) $legacy[] = $msg;
        }
        if ( $custom ) return $legacy;
        return self::default_quick_replies();
    }

    /** Value of the quick questions field: the saved questions, or the changed 1.x quick actions. */
    public static function quick_replies_field(): string {
        $raw = trim( (string) self::get( 'quick_replies', '' ) );
        if ( '' !== $raw ) return $raw;
        $list = self::get( 'quick_actions_enabled', 1 ) ? self::quick_replies() : [];
        return $list === self::default_quick_replies() ? '' : implode( "\n", $list );
    }

    /** @return string[] Default questions in the chat language. */
    public static function default_quick_replies(): array {
        if ( ! class_exists( 'SellAI_I18n' ) ) return [];
        return [ SellAI_I18n::get( 'quick_bestsellers_msg' ), SellAI_I18n::get( 'quick_sale_msg' ), SellAI_I18n::get( 'quick_gift_msg' ) ];
    }

    public static function save_tab( string $tab, array $in ): bool {
        $current = array_merge( self::defaults(), self::stored() );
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
            'openai_model'          => 'gpt-5',
            'max_tokens'            => 600,
            'temperature'           => 0.7,
            'chat_title'            => 'AI Shopping Assistant',
            'chat_icon'             => 'chat',
            'chat_icon_url'         => '',
            'welcome_message'       => "Hi! I'm your personal shopping assistant. How can I help you today?",
            'placeholder_text'      => 'Ask me anything about our products...',
            'widget_style'          => 'classic',
            // 2.1: chat button with a label, welcome screen, product carousel, answer extras.
            'launcher_style'        => 'pill',
            'launcher_label'        => '', // '' = "Ask AI" in the chat language.
            'launcher_thumbs'       => 0,  // product photos instead of the icon in the round button on phones
            'showcase'              => 'bestsellers',
            'showcase_ids'          => '',
            'ai_notice'             => 1,
            'cards_layout'          => 'carousel',
            'follow_ups'            => 1,
            'feedback_enabled'      => 1,
            'primary_color'         => '#7c3aed',
            'position'              => 'bottom-right',
            'offset_x'              => 24,
            'offset_y'              => 24,
            'chat_width'            => '380',
            'chat_height'           => '560',
            'quick_actions_enabled' => 1,
            'quick_replies'         => '', // 2.0: one question per line, up to 4 ('' = defaults in the chat language).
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
            'store_facts_enabled'   => 1,
            'promotions'            => '',
            // New installs only — existing installs keep legacy_defaults() (see maybe_upgrade_146()).
            'msg_limit_session'     => 50,
            'msg_limit_hour'        => 120,
            'msg_limit_day'         => 0,
            'daily_request_limit'   => 1000,
            'sales_mode'            => 'active',
            'ai_persona'            => 'helpful',
            'response_tone'         => 'friendly',
            'response_length'       => 'balanced',
            'use_emoji'             => 0,
            'forbidden_topics'      => '',
            'enable_logging'        => 1,
            'log_retention_days'    => 30,
            'lead_retention_days'   => 365,
            'history_retention_days'=> 180,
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
            'lead_notify_email'     => '',
            'lead_customer_email'   => 0,
            'lead_confirm_message'  => '',
            'lead_open'             => 'button', // 2.0: button | auto (as in Sell.AI Services).
            'lead_customer_subject' => '',
            'lead_customer_body'    => '',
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
                $out['openai_api_key']  = self::sanitize_api_key( $in );
                $out['openai_model']    = self::choice( $in, 'openai_model', [ 'gpt-5', 'gpt-5-mini', 'gpt-4o', 'gpt-4o-mini' ], 'gpt-5' );
                $out['max_tokens']      = (int) max( 100, min( 4000, $in['max_tokens']   ?? 600 ) );
                $out['temperature']     = (float) max( 0,  min( 1,   $in['temperature']  ?? 0.7 ) );
                break;

            case 'appearance':
                $out['chat_title']       = sanitize_text_field( $in['chat_title']     ?? $d['chat_title'] );
                $out['chat_icon']        = self::choice( $in, 'chat_icon', [ 'chat', 'robot', 'star', 'lightning', 'heart', 'sparkles', 'custom' ], 'chat' );
                $out['chat_icon_url']    = esc_url_raw( $in['chat_icon_url'] ?? '' );
                $out['welcome_message']  = self::encode_emoji( wp_kses( $in['welcome_message'] ?? $d['welcome_message'], [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ] ) );
                $out['placeholder_text'] = sanitize_text_field( $in['placeholder_text']     ?? $d['placeholder_text'] );
                $out['primary_color']    = sanitize_hex_color( $in['primary_color'] ?? '#7c3aed' ) ?: '#7c3aed';
                $out['widget_style']     = self::choice( $in, 'widget_style', [ 'classic', 'soft', 'minimal', 'bold', 'glass' ], 'classic' );
                $out['position']         = self::choice( $in, 'position', [ 'bottom-right', 'bottom-left' ], 'bottom-right' );
                $out['offset_x']         = max( 0, min( 500, (int) ( $in['offset_x'] ?? 24 ) ) );
                $out['offset_y']         = max( 0, min( 500, (int) ( $in['offset_y'] ?? 24 ) ) );
                $out['chat_width']       = (string) max( 320, min( 900, (int) ( $in['chat_width']  ?? 380 ) ) ); // 2.1: 320+ so product cards fit
                $out['chat_height']      = (string) max( 400, min( 900, (int) ( $in['chat_height'] ?? 560 ) ) );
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
                // ai_persona / industry_template are not saved by the free plugin
                // since 1.5.0 (Sell.AI Pro feature, see SellAI_Prompt_Presets).
                $out['store_language']    = sanitize_text_field( $in['store_language'] ?? 'auto' );
                $out['promotions']        = sanitize_textarea_field( $in['promotions'] ?? '' );
                $out['msg_limit_session'] = max( 0, (int) ( $in['msg_limit_session'] ?? 0 ) );
                $out['msg_limit_hour']    = max( 0, (int) ( $in['msg_limit_hour']    ?? 0 ) );
                $out['msg_limit_day']     = max( 0, (int) ( $in['msg_limit_day']     ?? 0 ) );
                $valid_modes = [ 'passive', 'active', 'aggressive' ];
                $out['sales_mode'] = self::choice( $in, 'sales_mode', $valid_modes, 'active' );
                $out['store_faq']         = sanitize_textarea_field( $in['store_faq']        ?? '' );
                $out['response_tone']     = self::choice( $in, 'response_tone', [ 'formal', 'friendly', 'casual' ], 'friendly' );
                $out['response_length']   = self::choice( $in, 'response_length', [ 'concise', 'balanced', 'detailed' ], 'balanced' );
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
                $out['openai_api_key'] = self::sanitize_api_key( $in );
                // 2.0: any OpenAI chat model (field with suggestions, as in Sell.AI Services).
                $model                 = strtolower( trim( sanitize_text_field( (string) ( $in['openai_model'] ?? '' ) ) ) );
                $out['openai_model']   = preg_match( '/^[a-z0-9][a-z0-9.\-:]{1,60}$/', $model ) ? $model : 'gpt-5';
                $out['max_tokens']     = (int) max( 100, min( 4000, $in['max_tokens']  ?? 600 ) );
                $out['temperature']    = (float) max( 0,  min( 1,   $in['temperature'] ?? 0.7 ) );
                // The API tab has no on/off field (the status card uses its own
                // toggle link): only an explicitly submitted value (settings
                // import) changes it, so saving the tab never switches the chat off.
                if ( array_key_exists( 'global_enabled', $in ) ) {
                    $out['global_enabled'] = ! empty( $in['global_enabled'] ) ? 1 : 0;
                }
                break;

            case 'design':
                $out['chat_title']       = sanitize_text_field( $in['chat_title']     ?? $d['chat_title'] );
                $out['chat_icon']        = self::choice( $in, 'chat_icon', [ 'chat', 'robot', 'star', 'lightning', 'heart', 'sparkles', 'custom' ], 'chat' );
                $out['chat_icon_url']    = esc_url_raw( $in['chat_icon_url'] ?? '' );
                $out['welcome_message']  = self::encode_emoji( wp_kses( $in['welcome_message'] ?? $d['welcome_message'], [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ] ) );
                $out['placeholder_text'] = sanitize_text_field( $in['placeholder_text']     ?? $d['placeholder_text'] );
                $out['primary_color']    = sanitize_hex_color( $in['primary_color'] ?? '#7c3aed' ) ?: '#7c3aed';
                $out['widget_style']     = self::choice( $in, 'widget_style', [ 'classic', 'soft', 'minimal', 'bold', 'glass' ], 'classic' );
                $out['position']         = self::choice( $in, 'position', [ 'bottom-right', 'bottom-left' ], 'bottom-right' );
                $out['offset_x']         = max( 0, min( 500, (int) ( $in['offset_x'] ?? 24 ) ) );
                $out['offset_y']         = max( 0, min( 500, (int) ( $in['offset_y'] ?? 24 ) ) );
                $out['chat_width']       = (string) max( 320, min( 900, (int) ( $in['chat_width']  ?? 380 ) ) ); // 2.1: 320+ so product cards fit
                $out['chat_height']      = (string) max( 400, min( 900, (int) ( $in['chat_height'] ?? 560 ) ) );
                $out['show_on_mobile']   = ! empty( $in['show_on_mobile'] ) ? 1 : 0;
                $out['launcher_style']   = self::choice( $in, 'launcher_style', [ 'pill', 'round' ], 'pill' );
                $out['launcher_label']   = mb_substr( sanitize_text_field( (string) ( $in['launcher_label'] ?? '' ) ), 0, 30 );
                $out['showcase']         = self::choice( $in, 'showcase', [ 'bestsellers', 'featured', 'sale', 'latest', 'manual', 'off' ], 'bestsellers' );
                $out['showcase_ids']     = implode( ',', array_slice( array_filter( array_map( 'absint', preg_split( '/[\s,;]+/', (string) ( $in['showcase_ids'] ?? '' ) ) ) ), 0, 12 ) );
                $out['ai_notice']        = ! empty( $in['ai_notice'] ) ? 1 : 0;
                $out['launcher_thumbs']  = ! empty( $in['launcher_thumbs'] ) ? 1 : 0;
                $out['cards_layout']     = self::choice( $in, 'cards_layout', [ 'carousel', 'list' ], 'carousel' );
                $out['follow_ups']       = ! empty( $in['follow_ups'] ) ? 1 : 0;
                $out['feedback_enabled'] = ! empty( $in['feedback_enabled'] ) ? 1 : 0;
                $out['auto_open']        = ! empty( $in['auto_open'] ) ? 1 : 0;
                $out['auto_open_delay']  = (int) max( 1, min( 60, $in['auto_open_delay'] ?? 5 ) );
                $out['show_product_cards']  = ! empty( $in['show_product_cards'] ) ? 1 : 0;
                $out['enable_cart_add']     = ! empty( $in['enable_cart_add'] ) ? 1 : 0;
                $out['products_in_context'] = (int) max( 5, min( 100, $in['products_in_context'] ?? 12 ) );
                $out['min_product_cards']   = (int) max( 0, min( 20, $in['min_product_cards'] ?? 1 ) );
                $out['max_product_cards']   = (int) max( 1, min( 20, $in['max_product_cards'] ?? 6 ) );
                $out['enable_wishlist']     = ! empty( $in['enable_wishlist'] ) ? 1 : 0;
                $out['quick_actions_enabled'] = ! empty( $in['quick_actions_enabled'] ) ? 1 : 0;
                $out['quick_replies']         = self::sanitize_quick_replies( (string) ( $in['quick_replies'] ?? '' ) );
                $out['hide_on_pages']         = sanitize_textarea_field( $in['hide_on_pages'] ?? '' );
                for ( $i = 1; $i <= 3; $i++ ) {
                    $out["quick_action_{$i}_label"] = sanitize_text_field( $in["quick_action_{$i}_label"] ?? $d["quick_action_{$i}_label"] );
                    $out["quick_action_{$i}_msg"]   = sanitize_text_field( $in["quick_action_{$i}_msg"]   ?? $d["quick_action_{$i}_msg"] );
                }
                break;

            case 'assistant':
            case 'contact':
            case 'advanced_all':
                // Everything not in api/design: prompt + behaviour extras + logging + embeddings + export.
                // ai_persona / industry_template are left untouched (Sell.AI Pro feature since 1.5.0).
                $out['store_language']    = sanitize_text_field( $in['store_language'] ?? 'auto' );
                $out['system_prompt']     = sanitize_textarea_field( $in['system_prompt']    ?? '' );
                $out['store_faq']         = sanitize_textarea_field( $in['store_faq']        ?? '' );
                $out['promotions']        = sanitize_textarea_field( $in['promotions']       ?? '' );
                $out['forbidden_topics']  = sanitize_textarea_field( $in['forbidden_topics'] ?? '' );
                $out['response_tone']     = self::choice( $in, 'response_tone', [ 'formal', 'friendly', 'casual' ], 'friendly' );
                $out['response_length']   = self::choice( $in, 'response_length', [ 'concise', 'balanced', 'detailed' ], 'balanced' );
                $out['sales_mode']        = self::choice( $in, 'sales_mode', [ 'passive', 'active', 'aggressive' ], 'active' );
                $out['use_emoji']         = ! empty( $in['use_emoji'] ) ? 1 : 0;
                $out['history_turns']     = (int) max( 1, min( 30, $in['history_turns'] ?? 10 ) );
                $out['msg_limit_session'] = max( 0, (int) ( $in['msg_limit_session'] ?? 0 ) );
                $out['msg_limit_hour']    = max( 0, (int) ( $in['msg_limit_hour']    ?? 0 ) );
                $out['msg_limit_day']     = max( 0, (int) ( $in['msg_limit_day']     ?? 0 ) );
                $out['daily_request_limit'] = max( 0, min( 1000000, (int) ( $in['daily_request_limit'] ?? $d['daily_request_limit'] ) ) );
                // Not rendered on the tab: changed only when submitted (settings import).
                $out['enable_upsell']     = ! empty( $in['enable_upsell'] ) ? 1 : 0;
                $out['enable_crosssell']  = ! empty( $in['enable_crosssell'] ) ? 1 : 0;
                $out['hide_on_pages']     = sanitize_textarea_field( $in['hide_on_pages'] ?? '' );
                $out['min_product_cards'] = (int) max( 0, min( 20, $in['min_product_cards'] ?? 1 ) );
                $out['max_product_cards'] = (int) max( 1, min( 20, $in['max_product_cards'] ?? 6 ) );
                $out['enable_logging']     = ! empty( $in['enable_logging'] ) ? 1 : 0;
                $out['log_retention_days'] = (int) max( 1, min( 365, $in['log_retention_days'] ?? 30 ) );
                // 0 = keep forever (no automatic deletion).
                $out['lead_retention_days']    = max( 0, min( 3650, (int) ( $in['lead_retention_days'] ?? $d['lead_retention_days'] ) ) );
                $out['history_retention_days'] = max( 0, min( 3650, (int) ( $in['history_retention_days'] ?? $d['history_retention_days'] ) ) );
                $valid_admin_locales = [ '', 'en', 'pl_PL', 'de_DE', 'fr_FR', 'es_ES', 'it_IT' ];
                $out['admin_locale']       = self::choice( $in, 'admin_locale', $valid_admin_locales, '' );
                $out['widget_locale']      = sanitize_text_field( $in['widget_locale'] ?? 'auto' );
                $out['alert_email']        = sanitize_email( $in['alert_email'] ?? '' );
                $out['product_blacklist']  = sanitize_textarea_field( $in['product_blacklist'] ?? '' );
                $out['product_whitelist']  = sanitize_textarea_field( $in['product_whitelist'] ?? '' );
                $out['faq_auto_replies']   = sanitize_textarea_field( $in['faq_auto_replies']  ?? '' );
                $out['privacy_url']        = esc_url_raw( $in['privacy_url'] ?? '' );
                $out['terms_url']          = esc_url_raw( $in['terms_url']   ?? '' );
                $out['faq_url']            = esc_url_raw( $in['faq_url']     ?? '' );
                // search_debug is switched on the System page; changed here only when submitted.
                $out['search_debug']             = ! empty( $in['search_debug'] ) ? 1 : 0;
                $out['delete_data_on_uninstall'] = ! empty( $in['delete_data_on_uninstall'] ) ? 1 : 0;
                $out['lead_capture_enabled'] = ! empty( $in['lead_capture_enabled'] ) ? 1 : 0;
                $out['lead_capture_trigger'] = self::choice( $in, 'lead_capture_trigger', [ 'out_of_stock', 'after_n_messages', 'proactive' ], 'out_of_stock' );
                $out['lead_capture_delay']   = (int) max( 1, min( 20, $in['lead_capture_delay'] ?? 3 ) );
                $out['lead_notify_admin']    = ! empty( $in['lead_notify_admin'] ) ? 1 : 0;
                $out['lead_notify_email']    = sanitize_email( (string) ( $in['lead_notify_email'] ?? '' ) );
                $out['lead_customer_email']  = ! empty( $in['lead_customer_email'] ) ? 1 : 0;
                $out['lead_confirm_message'] = mb_substr( sanitize_textarea_field( (string) ( $in['lead_confirm_message'] ?? '' ) ), 0, 500 );
                $out['lead_open']             = self::choice( $in, 'lead_open', [ 'button', 'auto' ], 'button' );
                $out['lead_customer_subject'] = mb_substr( sanitize_text_field( (string) ( $in['lead_customer_subject'] ?? '' ) ), 0, 190 );
                $out['lead_customer_body']    = mb_substr( sanitize_textarea_field( (string) ( $in['lead_customer_body'] ?? '' ) ), 0, 2000 );
                // Wishlist is rendered on the Design tab; changed here only when submitted (settings import).
                $out['enable_wishlist']        = ! empty( $in['enable_wishlist'] ) ? 1 : 0;
                break;
        }

        // A field missing from the submitted form (not rendered, or disabled in
        // the browser) keeps its stored value instead of being reset to a
        // default. Checkboxes the tab renders are the exception: unchecked
        // boxes are not submitted, so missing means 0.
        $rendered = self::TAB_CHECKBOXES[ $tab ] ?? [];
        foreach ( array_keys( $out ) as $key ) {
            if ( ! array_key_exists( $key, $in ) && ! in_array( $key, $rendered, true ) ) {
                unset( $out[ $key ] );
            }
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
