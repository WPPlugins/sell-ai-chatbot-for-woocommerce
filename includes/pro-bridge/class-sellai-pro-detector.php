<?php
/**
 * Detects whether the Sell.AI Chatbot Pro add-on is installed, active, and licensed.
 *
 * @package WooAIChatbot
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SellAI_Pro_Detector
 *
 * Single source of truth for "is Pro running with a valid license?".
 * Used by the feature gate and admin UI. Contains no Pro logic itself — it
 * only probes for classes the Pro add-on registers when present.
 */
class SellAI_Pro_Detector {

	/**
	 * Whether the Pro plugin is installed (even if unlicensed).
	 *
	 * @return bool
	 */
	public static function is_installed(): bool {
		return class_exists( 'SellAI_Pro_Plugin' );
	}

	/**
	 * Whether the Pro plugin is installed AND has a valid license.
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		if ( ! self::is_installed() ) {
			return false;
		}

		if ( ! class_exists( 'SellAI_Pro_License' ) ) {
			return false;
		}

		return SellAI_Pro_License::is_valid();
	}

	/**
	 * Current Pro license plan slug, or empty string if unlicensed.
	 *
	 * @return string 'pro' | 'locked' | ''
	 */
	public static function plan(): string {
		if ( ! self::is_installed() || ! class_exists( 'SellAI_Pro_License' ) ) {
			return '';
		}

		return SellAI_Pro_License::plan_slug();
	}
}
