<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
/**
 * SellAI_Feedback: thumbs up / down on the assistant's answers (since 2.1).
 *
 * One row per rated answer in its own small table (the chat log table is not
 * altered): the chat log row ID of the answer, the chat session, the rating
 * (1 / -1) and an optional comment. A visitor can rate only the answers of
 * their own chat session (session cookie). Shown on the Start tab (last 30
 * days) and next to the answer in the conversation view.
 *
 * @package WooAIChatbot
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Feedback {

    const TABLE          = 'sellai_feedback';
    const SCHEMA_OPTION  = 'sellai_feedback_schema';
    const SCHEMA_VERSION = 1;
    const COMMENT_MAX    = 300;

    public static function init(): void {
        add_action( 'wp_ajax_sellai_feedback',        [ __CLASS__, 'handle_ajax' ] );
        add_action( 'wp_ajax_nopriv_sellai_feedback', [ __CLASS__, 'handle_ajax' ] );
    }

    public static function enabled(): bool {
        return (bool) SellAI_Options::get( 'feedback_enabled', 1 );
    }

    /** Whether the table exists (set by create_table()). */
    public static function ready(): bool {
        return (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA_VERSION;
    }

    /** Create the table (CREATE TABLE IF NOT EXISTS; called by SellAI_DB_Upgrade). */
    public static function create_table(): bool {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = $wpdb->prefix . self::TABLE;
        dbDelta( "CREATE TABLE IF NOT EXISTS {$table} (
            id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            log_id      BIGINT(20) UNSIGNED NOT NULL,
            session_id  VARCHAR(64)  NOT NULL,
            rating      TINYINT(1)   NOT NULL,
            comment     VARCHAR(300) NOT NULL DEFAULT '',
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY log_id (log_id),
            KEY session_id (session_id),
            KEY created_at (created_at)
        ) {$wpdb->get_charset_collate()};" );
        $exists = (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
        if ( $exists ) {
            update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );
        }
        return $exists;
    }

    /** AJAX: rate an answer of the visitor's own chat session. */
    public static function handle_ajax(): void {
        check_ajax_referer( 'sellai_nonce', 'nonce' );
        if ( ! self::enabled() || ! self::ready() ) {
            wp_send_json_error( [ 'message' => 'off' ] );
        }
        $log_id  = absint( wp_unslash( $_POST['log_id'] ?? 0 ) );
        $rating  = (int) wp_unslash( $_POST['rating'] ?? 0 ) === 1 ? 1 : -1;
        $comment = sanitize_textarea_field( wp_unslash( $_POST['comment'] ?? '' ) );
        $comment = trim( (string) preg_replace( '/\s+/u', ' ', $comment ) );
        if ( mb_strlen( $comment ) > self::COMMENT_MAX ) {
            $comment = mb_substr( $comment, 0, self::COMMENT_MAX );
        }
        $session = SellAI_Session::get_session_id();
        if ( ! $log_id || '' === $session || ! self::save( $log_id, $session, $rating, $comment ) ) {
            wp_send_json_error( [ 'message' => 'invalid' ] );
        }
        wp_send_json_success();
    }

    /**
     * Store a rating. The answer must be an assistant message of $session.
     * Rating again replaces the rating; an empty comment keeps the earlier one.
     */
    public static function save( int $log_id, string $session, int $rating, string $comment = '' ): bool {
        global $wpdb;
        $own = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sellai_chat_logs WHERE id = %d AND session_id = %s AND role = 'assistant'",
            $log_id, $session
        ) );
        if ( $own !== $log_id ) {
            return false;
        }
        $table  = $wpdb->prefix . self::TABLE;
        $rating = $rating > 0 ? 1 : -1;
        $row_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE log_id = %d", $log_id ) );
        if ( $row_id ) {
            $data = [ 'rating' => $rating ];
            if ( '' !== $comment ) $data['comment'] = $comment;
            return false !== $wpdb->update( $table, $data, [ 'id' => $row_id ] );
        }
        $suppress = $wpdb->suppress_errors( true ); // a parallel request may have inserted it (unique log_id)
        $done     = $wpdb->insert( $table, [
            'log_id'     => $log_id,
            'session_id' => $session,
            'rating'     => $rating,
            'comment'    => $comment,
            'created_at' => current_time( 'mysql' ),
        ], [ '%d', '%s', '%d', '%s', '%s' ] );
        $wpdb->suppress_errors( $suppress );
        return false !== $done;
    }

    /**
     * Ratings in the last $days days.
     *
     * @return array{up: int, down: int}
     */
    public static function stats( int $days = 30 ): array {
        $out = [ 'up' => 0, 'down' => 0 ];
        if ( ! self::ready() ) return $out;
        global $wpdb;
        $since = gmdate( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) - $days * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- created_at holds local time.
        $rows  = $wpdb->get_results( $wpdb->prepare(
            "SELECT rating, COUNT(*) AS n FROM {$wpdb->prefix}" . self::TABLE . ' WHERE created_at >= %s GROUP BY rating',
            $since
        ), ARRAY_A );
        foreach ( (array) $rows as $r ) {
            $out[ (int) $r['rating'] > 0 ? 'up' : 'down' ] += (int) $r['n'];
        }
        return $out;
    }

    /**
     * Ratings of the answers of a chat session, by chat log row ID.
     *
     * @return array<int,array{rating:int,comment:string}>
     */
    public static function for_session( string $session ): array {
        if ( ! self::ready() ) return [];
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT log_id, rating, comment FROM {$wpdb->prefix}" . self::TABLE . ' WHERE session_id = %s',
            $session
        ), ARRAY_A );
        $out = [];
        foreach ( (array) $rows as $r ) {
            $out[ (int) $r['log_id'] ] = [ 'rating' => (int) $r['rating'], 'comment' => (string) $r['comment'] ];
        }
        return $out;
    }

    /** Delete the ratings of chat sessions (conversations deleted in the admin panel). */
    public static function delete_sessions( array $sessions ): void {
        if ( ! $sessions || ! self::ready() ) return;
        global $wpdb;
        $in = implode( ',', array_fill( 0, count( $sessions ), '%s' ) );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}" . self::TABLE . " WHERE session_id IN ({$in})", ...array_values( $sessions ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    }
}
