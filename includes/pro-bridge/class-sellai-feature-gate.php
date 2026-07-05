<?php
/**
 * Feature gate — decides whether a Pro feature is available.
 *
 * @package WooAIChatbot
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SellAI_Feature_Gate
 *
 * Thin wrapper around SellAI_Pro_Detector that also allows filters to override
 * feature availability (useful for testing or custom integrations).
 *
 * All features default to false — the Pro plugin flips them to true via the
 * per-feature filters when a valid license is detected. With no Pro plugin
 * present every feature stays disabled and Free behaves exactly as before.
 *
 * Usage:
 *   if ( SellAI_Feature_Gate::can( 'rag_search' ) ) { ... }
 */
class SellAI_Feature_Gate {

	/**
	 * Known Pro features and their default availability.
	 *
	 * All default to false. Pro sets them to true via
	 * add_filter( "sellai_feature_{$slug}", '__return_true' ).
	 *
	 * @var array<string, bool>
	 */
	private const FEATURES = [
		'rag_search'         => false,
		'ai_embeddings'      => false,
		'advanced_analytics' => false,
		'ab_testing'         => false,
		'settings_export'    => false,
	];

	/**
	 * Whether the given feature is available for the current site.
	 *
	 * @param  string $feature Feature slug (see FEATURES constant).
	 * @return bool
	 */
	public static function can( string $feature ): bool {
		$default = self::FEATURES[ $feature ] ?? false;

		/**
		 * Filter feature gate for a specific Pro feature.
		 *
		 * Hook: sellai_feature_{$feature}
		 * Example: add_filter( 'sellai_feature_rag_search', '__return_true' );
		 *
		 * @param bool $available Whether the feature is currently available.
		 */
		return (bool) apply_filters( 'sellai_feature_' . $feature, $default );
	}

	/**
	 * Convenience: is the current user on a Pro-enabled (installed + licensed) site?
	 *
	 * @return bool
	 */
	public static function is_pro(): bool {
		return SellAI_Pro_Detector::is_active();
	}
}
