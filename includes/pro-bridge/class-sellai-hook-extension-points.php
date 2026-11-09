<?php
/**
 * Registers / documents all public extension hooks exposed to the Pro add-on
 * and third parties.
 *
 * Convention: all hooks are prefixed with 'sellai_'.
 * Actions:  do_action( 'sellai_{event}', ...$args )
 * Filters:  apply_filters( 'sellai_{value}', $value, ...$args )
 *
 * @package WooAIChatbot
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SellAI_Hook_Extension_Points
 *
 * Single reference for every public seam this plugin exposes so Pro and
 * third-party plugins can safely add_action / add_filter. No placeholder
 * callbacks are registered: apply_filters() passes the default value through
 * unchanged and do_action() is a no-op when nothing is hooked, so Free behaves
 * exactly as before when no Pro plugin is present.
 */
class SellAI_Hook_Extension_Points {

	/**
	 * Wire up all extension points.
	 *
	 * Called from the main bootstrap on plugins_loaded (priority 10). Pure
	 * documentation today — kept as an explicit init() so future registration
	 * work has a home and the bootstrap contract stays stable.
	 */
	public static function init(): void {
		/*
		 * ── Filters (Pro / third parties hook in here) ──────────────────────
		 *
		 * sellai_frontend_config    ( array $config )                       Widget JS config passed to wp_localize_script (seam C).
		 * sellai_frontend_enabled   ( bool  $enabled = true )               Gate for all front-end output (seam D).
		 * sellai_default_options    ( array $defaults )                     Merge extra option defaults (seam E1).
		 * sellai_sanitize_settings  ( array $out, string $tab, array $in )  Whitelist extra keys on sanitized output (seam E2).
		 * sellai_show_upgrade_banners ( bool $show = true )                 Hide ALL upgrade banners at once (seam H).
		 * sellai_managed_tables     ( array $tables )                       Register extra plugin DB tables, e.g. sellai_embeddings (seam I).
		 * sellai_expand_synonyms    ( array $expanded, array $all_keywords ) Merge an AI-built synonym map (seam K).
		 * sellai_search_candidates  ( array $candidates, string $user_query, ?array $analysis ) Inject/annotate ranking candidates (seam A).
		 * sellai_relevance_score    ( float $score, int $pid, array $query_data, array $candidate ) Per-candidate score, now with candidate arg (seam B).
		 * sellai_feature_{slug}     ( bool  $available = false )            Per-feature gate (see SellAI_Feature_Gate).
		 * sellai_system_prompt      ( string $prompt, array $context )      Complete chat system prompt (1.5.0, SellAI_Product_Context::build_system_prompt()).
		 * sellai_system_prompt_sections ( array $sections, array $context ) Named prompt sections before they are joined, e.g. 'persona', 'industry' (1.5.0).
		 * sellai_product_card_limit ( int $limit, string $stage, array $context ) Max product cards per answer; $stage 'prompt' | 'response' (1.5.0).
		 * sellai_settings_tabs      ( array $tabs )                         Extra Settings tabs, slug => label; saved through sellai_sanitize_settings with $tab = slug (1.5.0).
		 * sellai_data_tabs          ( array $tabs )                         Tabs of the Analytics page (sellai-data), slug => label; the first tab is the default (1.5.0, SellAI_Admin::data_tabs()).
		 * sellai_attribution_window_days ( int $days = 7 )                  Orders placed within this many days after a chat get the '_sellai_session' order meta; 0 disables (1.5.0, SellAI_Conversion).
		 * sellai_stage_detection_enabled ( bool $enabled = false )         Ask the AI for a STAGE tag (browsing / comparing / deciding / ready) in the same chat call; stored on the conversation (1.5.0).
		 * sellai_quick_replies_enabled ( bool $enabled = false )           Explain the QUICK_REPLIES tag in the prompt and send the options to the widget as chips (1.5.0).
		 * sellai_quick_replies      ( array $options, array $context )      Validated quick-reply options of an answer; [] shows none (1.5.0, SellAI_Ajax).
		 * sellai_conversation_ab_variant ( string $variant = '', string $session_id ) A/B test variant "<id>:<letter>" stored on a new conversation row; malformed values are dropped (1.5.0, SellAI_Conversations).
		 * sellai_track_ab_impression ( bool $counted = false )             Widget event 'ab_impression' (an A/B variant was shown); the add-on counts it — no session, no sellai_conversions row (1.5.0, SellAI_Conversion).
		 * sellai_ab_testing_available ( bool $available = false )          Adds the sellai_ab cookie to the suggested privacy policy text (1.5.0, SellAI_Privacy).
		 * sellai_pre_chat_reply    ( ?array $reply = null, string $message, array $context ) Answer a chat message before the FAQ and OpenAI: [ 'message', 'quick_replies'?, 'log_message'? ]; null continues as usual (1.5.2, SellAI_Ajax).
		 * sellai_catalog_product_line ( string $line, WC_Product $product ) One product line of the catalog sent to the AI; append " | Field:value" (1.5.3, SellAI_Product_Context).
		 * sellai_product_card_extra ( array $extra = [ 'delivery' => '' ], WC_Product $product, array $card ) Plain-text delivery line under the stock label of a chat product card (1.5.3, SellAI_Product_Context).
		 *
		 * ── Actions ─────────────────────────────────────────────────────────
		 *
		 * sellai_admin_menu         ( string $parent_slug )                 Register extra admin submenu pages, e.g. License (seam F).
		 * sellai_settings_after_tab ( string $tab, array $opts )            Render extra settings cards for the active tab (seam G).
		 * sellai_settings_render_tab ( string $tab, array $opts )           Render an extra Settings tab registered with sellai_settings_tabs (1.5.0).
		 * sellai_data_render_tab    ( string $tab )                         Render an extra Analytics page tab registered with sellai_data_tabs (1.5.0).
		 * sellai_stage_detected     ( string $stage, string $session_id, string $previous ) An answer was classified with a purchase stage (1.5.0, SellAI_Ajax).
		 */
	}
}
