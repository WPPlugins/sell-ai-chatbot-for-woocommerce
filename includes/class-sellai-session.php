<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Session {

    const SESSION_KEY = 'sellai_chat_history';

    /** Minimum lifetime of the 'sellai_session' cookie in days. */
    const COOKIE_DAYS = 7;

    /** @var string|null Session ID resolved for the current request. */
    private static $session_id = null;

    public static function start() {
        if ( ! session_id() && ! headers_sent() ) {
            // Use WC session instead of native PHP session
        }
    }

    /**
     * Get session ID (cookie-based). An absent or malformed cookie is replaced
     * with a fresh UUID; the result is reused for the rest of the request.
     */
    public static function get_session_id(): string {
        if ( self::$session_id !== null ) {
            return self::$session_id;
        }
        $id = self::get_cookie_session_id();
        if ( $id === '' ) {
            $id = wp_generate_uuid4();
            if ( ! headers_sent() ) {
                setcookie( 'sellai_session', $id, time() + DAY_IN_SECONDS * self::cookie_lifetime_days(), '/', '', is_ssl(), true );
            }
        }
        self::$session_id = $id;
        return $id;
    }

    /**
     * Lifetime of the session cookie in days: 7, or the order attribution
     * window when that is longer (filter 'sellai_attribution_window_days'),
     * so an order placed within the window can still be linked to the chat.
     */
    public static function cookie_lifetime_days(): int {
        $window = class_exists( 'SellAI_Conversion' ) ? SellAI_Conversion::attribution_window_days() : 0;
        return max( self::COOKIE_DAYS, $window );
    }

    /**
     * Session ID from the visitor's cookie, or '' when absent or not a UUID.
     */
    public static function get_cookie_session_id(): string {
        if ( ! isset( $_COOKIE['sellai_session'] ) ) {
            return '';
        }
        $raw = sanitize_text_field( wp_unslash( $_COOKIE['sellai_session'] ) );
        if ( strlen( $raw ) > 64 || ! wp_is_uuid( $raw ) ) {
            return '';
        }
        return $raw;
    }

    /**
     * Load conversation history from transient.
     */
    public static function get_history( string $session_id ): array {
        $data = get_transient( 'sellai_hist_' . $session_id );
        return is_array( $data ) ? $data : [];
    }

    /**
     * Append a message and persist.
     */
    public static function append( string $session_id, string $role, string $content ) {
        $history   = self::get_history( $session_id );
        $history[] = [ 'role' => $role, 'content' => $content ];

        $max = (int) SellAI_Options::get( 'history_turns', 10 ) * 2; // user+assistant pairs
        if ( count( $history ) > $max ) {
            $history = array_slice( $history, -$max );
        }

        set_transient( 'sellai_hist_' . $session_id, $history, HOUR_IN_SECONDS * 4 );
    }

    /**
     * Clear history for a session.
     */
    public static function clear( string $session_id ) {
        delete_transient( 'sellai_hist_' . $session_id );
    }

    /**
     * Returns the most recent user message from current session.
     * Used by RAG to pick relevant products for the current query.
     */
    public static function get_last_user_message(): string {
        $session_id = self::get_session_id();
        $history    = self::get_history( $session_id );
        foreach ( array_reverse( $history ) as $msg ) {
            if ( ( $msg['role'] ?? '' ) === 'user' && ! empty( $msg['content'] ) ) {
                return (string) $msg['content'];
            }
        }
        return '';
    }

    /**
     * Save product IDs shown to user in this session.
     */
    public static function save_shown_products( string $session_id, array $product_ids ) {
        if ( empty( $product_ids ) ) return;
        $existing = self::get_shown_products( $session_id );
        $merged   = array_values( array_unique( array_merge( $existing, array_map( 'intval', $product_ids ) ) ) );
        // Keep last 30 shown products max
        if ( count( $merged ) > 30 ) {
            $merged = array_slice( $merged, -30 );
        }
        set_transient( 'sellai_shown_' . $session_id, $merged, HOUR_IN_SECONDS * 4 );
    }

    /**
     * Get product IDs shown to user in this session.
     */
    public static function get_shown_products( string $session_id ): array {
        $data = get_transient( 'sellai_shown_' . $session_id );
        return is_array( $data ) ? $data : [];
    }

    /**
     * Clear shown products when session is cleared.
     */
    public static function clear_shown_products( string $session_id ) {
        delete_transient( 'sellai_shown_' . $session_id );
    }

    /**
     * Save price filter extracted from GPT response.
     * Persists across turns so user doesn't need to repeat the budget.
     */
    public static function save_price_filter( string $session_id, ?float $min, ?float $max ) {
        set_transient( 'sellai_price_' . $session_id, [ 'min' => $min, 'max' => $max ], HOUR_IN_SECONDS * 4 );
    }

    /**
     * Get saved price filter for this session.
     */
    public static function get_price_filter( string $session_id ): array {
        $data = get_transient( 'sellai_price_' . $session_id );
        if ( is_array( $data ) ) return $data;
        return [ 'min' => null, 'max' => null ];
    }

    /**
     * Clear price filter (e.g. when user clears chat or explicitly removes budget).
     */
    public static function clear_price_filter( string $session_id ) {
        delete_transient( 'sellai_price_' . $session_id );
    }

    /**
     * Save sort intent from GPT (price_asc, price_desc, popularity, newest).
     * Persists across turns.
     */
    public static function save_sort( string $session_id, string $sort ) {
        set_transient( 'sellai_sort_' . $session_id, $sort, HOUR_IN_SECONDS * 4 );
    }

    public static function get_sort( string $session_id ): string {
        return (string) ( get_transient( 'sellai_sort_' . $session_id ) ?: '' );
    }

    public static function clear_sort( string $session_id ) {
        delete_transient( 'sellai_sort_' . $session_id );
    }

    /**
     * Save query intent from GPT (specific, followup, general, comparison).
     * Used to decide how to enrich RAG query without language-specific regex.
     */
    public static function save_intent( string $session_id, string $intent ) {
        set_transient( 'sellai_intent_' . $session_id, $intent, HOUR_IN_SECONDS * 4 );
    }

    public static function get_intent( string $session_id ): string {
        return (string) ( get_transient( 'sellai_intent_' . $session_id ) ?: '' );
    }

    public static function clear_intent( string $session_id ) {
        delete_transient( 'sellai_intent_' . $session_id );
    }

    /**
     * Purchase stage from the last answer's STAGE tag (browsing, comparing,
     * deciding, ready). Only set while stage detection is enabled.
     */
    public static function save_stage( string $session_id, string $stage ): void {
        set_transient( 'sellai_stage_' . $session_id, $stage, HOUR_IN_SECONDS * 4 );
    }

    public static function get_stage( string $session_id ): string {
        return (string) ( get_transient( 'sellai_stage_' . $session_id ) ?: '' );
    }

    /**
     * Clarifying questions (answers with quick replies and no products) asked
     * in this conversation — the guided-selling question limit counts these.
     */
    public static function get_guided_questions( string $session_id ): int {
        return max( 0, (int) get_transient( 'sellai_guided_' . $session_id ) );
    }

    public static function increment_guided_questions( string $session_id ): int {
        $count = self::get_guided_questions( $session_id ) + 1;
        set_transient( 'sellai_guided_' . $session_id, $count, HOUR_IN_SECONDS * 4 );
        return $count;
    }

    /** Forget the stage and question count (chat cleared). */
    public static function clear_signals( string $session_id ): void {
        delete_transient( 'sellai_stage_' . $session_id );
        delete_transient( 'sellai_guided_' . $session_id );
    }

    /**
     * Save the WC category slug of the last meaningful product search.
     * Used to detect when the user switches topic so stale filters can be cleared.
     */
    public static function save_last_category( string $session_id, string $category_slug ): void {
        set_transient( 'sellai_lastcat_' . $session_id, $category_slug, HOUR_IN_SECONDS * 4 );
    }

    public static function get_last_category( string $session_id ): string {
        return (string) ( get_transient( 'sellai_lastcat_' . $session_id ) ?: '' );
    }

    public static function clear_last_category( string $session_id ): void {
        delete_transient( 'sellai_lastcat_' . $session_id );
    }

    /**
     * Persist chat message to DB log.
     *
     * @return int Row ID (0 = logging off or the insert failed); since 2.1 the
     *             widget rates an answer by this ID.
     */
    public static function log_to_db( string $session_id, string $role, string $message, int $tokens = 0 ): int {
        if ( ! SellAI_Options::get( 'enable_logging', 1 ) ) return 0;

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- direct insert for chat logging; wp_cache not applicable.
        $wpdb->insert(
            $wpdb->prefix . 'sellai_chat_logs',
            [
                'session_id' => $session_id,
                'user_id'    => get_current_user_id(),
                'role'       => $role,
                'message'    => $message,
                'tokens_used'=> $tokens,
                'created_at' => current_time( 'mysql' ),
            ],
            [ '%s', '%d', '%s', '%s', '%d', '%s' ]
        );
        return (int) $wpdb->insert_id;
    }
}
