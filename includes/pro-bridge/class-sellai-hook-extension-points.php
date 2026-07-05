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
		 *
		 * ── Actions ─────────────────────────────────────────────────────────
		 *
		 * sellai_admin_menu         ( string $parent_slug )                 Register extra admin submenu pages, e.g. License (seam F).
		 * sellai_settings_after_tab ( string $tab, array $opts )            Render extra settings cards for the active tab (seam G).
		 */
	}
}
