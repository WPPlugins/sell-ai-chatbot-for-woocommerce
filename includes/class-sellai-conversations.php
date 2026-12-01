<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
/**
 * SellAI_Conversations
 *
 * Handles:
 *  - Persistent conversation history for logged-in users
 *  - Smart session summaries (auto-generated after conversation ends)
 *  - Product interest tracking per session
 *  - Cart-aware context injection
 *  - Comparison intent detection
 *  - Recommendations based on history + cart
 *
 * DB Tables:
 *  sellai_conversations  — one row per session (summary, products, user)
 *  sellai_product_interest — product IDs viewed/asked per session
 *
 * @package WooAIChatbot
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Conversations {

    const TABLE_CONV     = 'sellai_conversations';
    const TABLE_INTEREST = 'sellai_product_interest';
    const SUMMARY_TTL    = 30 * MINUTE_IN_SECONDS; // how long after last message to auto-summarise
    const SUMMARY_MAX_ATTEMPTS = 3;                 // give up on a session after this many failed summaries
    const SUMMARY_RETRY_DELAY  = 6 * HOUR_IN_SECONDS;
    const SCHEMA_VERSION       = 5;                 // 2: summary retry columns (1.4.6); 3: stage + guided_questions (1.5.0); 4: ab_variant (1.5.0); 5: lead_level / lead_contact / page_url (2.0.0)
    const INDEX_VERSION        = 1;                 // created_at indexes for analytics date ranges (SellAI_DB_Upgrade)
    const INDEX_OPTION         = 'sellai_analytics_indexes';

    /* ─────────────────────────────────────── INIT ── */
    public static function init() {
        // Columns / indexes of existing installs are added by SellAI_DB_Upgrade
        // (wp-admin, cron or WP-CLI only, never on a visitor request).

        // AJAX — public endpoints
        add_action( 'wp_ajax_sellai_get_history',         [ __CLASS__, 'handle_get_history' ] );
        add_action( 'wp_ajax_sellai_load_conversation',   [ __CLASS__, 'handle_load_conversation' ] );
        add_action( 'wp_ajax_sellai_get_recommendations', [ __CLASS__, 'handle_get_recommendations' ] );

        // Hook: save conversation summary when session ends / WP shutdown
        add_action( 'sellai_session_ended', [ __CLASS__, 'save_session_summary' ], 10, 2 );

        // Scheduled summarisation of stale sessions
        add_action( 'sellai_summarise_sessions', [ __CLASS__, 'run_scheduled_summarisation' ] );
        if ( ! wp_next_scheduled( 'sellai_summarise_sessions' ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'sellai_summarise_sessions' );
        }
    }

    /* ─────────────────────────── DB CREATION ── */
    public static function create_tables() {
        global $wpdb;
        $c = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}" . self::TABLE_CONV . " (
            id           BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id   VARCHAR(64)  NOT NULL,
            user_id      BIGINT(20)   UNSIGNED DEFAULT 0,
            summary      TEXT,
            intent       VARCHAR(64)  DEFAULT 'browsing',
            stage        VARCHAR(16)  NULL DEFAULT NULL,
            guided_questions TINYINT  UNSIGNED NOT NULL DEFAULT 0,
            ab_variant   VARCHAR(24)  NULL DEFAULT NULL,
            lead_level   TINYINT      UNSIGNED NOT NULL DEFAULT 0,
            lead_contact VARCHAR(190) NOT NULL DEFAULT '',
            page_url     VARCHAR(500) NOT NULL DEFAULT '',
            product_ids  TEXT         DEFAULT '',
            message_count SMALLINT    DEFAULT 0,
            summary_attempts TINYINT  UNSIGNED NOT NULL DEFAULT 0,
            summary_attempted_at DATETIME NULL DEFAULT NULL,
            last_message_at DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
            created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY   session_id (session_id),
            KEY          user_id (user_id),
            KEY          last_message_at (last_message_at),
            KEY          created_at (created_at)
        ) {$c};" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}" . self::TABLE_INTEREST . " (
            id           BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id   VARCHAR(64) NOT NULL,
            user_id      BIGINT(20)  UNSIGNED DEFAULT 0,
            product_id   BIGINT(20)  UNSIGNED NOT NULL,
            interaction  VARCHAR(32) DEFAULT 'viewed',
            created_at   DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY          session_id (session_id),
            KEY          user_id (user_id),
            KEY          product_id (product_id),
            KEY          created_at (created_at)
        ) {$c};" );

        // Columns and indexes of existing installs: SellAI_DB_Upgrade.
    }

    /* ──────────────────── TRACK PRODUCT INTEREST ── */
    /**
     * Called from AJAX handlers after each response with product_cards.
     * interaction: 'viewed' | 'cart' | 'wishlist' | 'compare'
     */
    public static function track_products( string $session_id, array $product_ids, string $interaction = 'viewed' ) {
        if ( empty( $product_ids ) ) return;
        global $wpdb;
        $user_id = get_current_user_id();
        $table   = $wpdb->prefix . self::TABLE_INTEREST;

        foreach ( array_unique( $product_ids ) as $pid ) {
            $pid = (int) $pid;
            if ( ! $pid ) continue;
            // Upsert — if same session+product+interaction exists, skip
            $exists = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$table} WHERE session_id=%s AND product_id=%d AND interaction=%s LIMIT 1",
                $session_id, $pid, $interaction
            ) );
            if ( ! $exists ) {
                $wpdb->insert( $table, [
                    'session_id'  => $session_id,
                    'user_id'     => $user_id,
                    'product_id'  => $pid,
                    'interaction' => $interaction,
                    'created_at'  => current_time( 'mysql' ),
                ], [ '%s', '%d', '%d', '%s', '%s' ] );
            }
        }

        // Update conversation row
        self::upsert_conversation( $session_id, $product_ids );
    }

    /* ────────────────────── UPSERT CONVERSATION ── */
    public static function upsert_conversation( string $session_id, array $new_product_ids = [], int $message_count_delta = 0 ) {
        global $wpdb;
        $table   = $wpdb->prefix . self::TABLE_CONV;
        $user_id = get_current_user_id();

        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE session_id=%s", $session_id
        ) );

        if ( $existing ) {
            $old_ids  = $existing->product_ids ? array_map( 'intval', explode( ',', $existing->product_ids ) ) : [];
            $all_ids  = array_unique( array_merge( $old_ids, array_map( 'intval', $new_product_ids ) ) );
            $wpdb->update( $table, [
                'product_ids'     => implode( ',', array_filter( $all_ids ) ),
                'message_count'   => $existing->message_count + $message_count_delta,
                'last_message_at' => current_time( 'mysql' ),
                'user_id'         => $user_id ?: $existing->user_id,
            ], [ 'session_id' => $session_id ], [ '%s', '%d', '%s', '%d' ], [ '%s' ] );
        } else {
            $row     = [
                'session_id'      => $session_id,
                'user_id'         => $user_id,
                'product_ids'     => implode( ',', array_filter( array_map( 'intval', $new_product_ids ) ) ),
                'message_count'   => max( 0, $message_count_delta ), // a row created by track_products() gets its first message from the following call
                'last_message_at' => current_time( 'mysql' ),
                'created_at'      => current_time( 'mysql' ),
            ];
            $formats = [ '%s', '%d', '%s', '%d', '%s', '%s' ];
            $variant = self::new_conversation_ab_variant( $session_id );
            if ( $variant !== '' ) {
                $row['ab_variant'] = $variant;
                $formats[]         = '%s';
            }
            $wpdb->insert( $table, $row, $formats );
        }
    }

    /**
     * Whether the conversations table has the ab_variant column (schema 4).
     */
    public static function has_ab_column(): bool {
        return (int) get_option( 'sellai_conversations_schema', 0 ) >= 4;
    }

    /**
     * A/B test variant stored on a new conversation row: '' (none) unless an
     * add-on runs an experiment. The value is "<experiment id>:<letter>"; it
     * is set once, when the row is created, so add-to-cart events, leads and
     * orders of the session can be joined to the variant.
     */
    public static function new_conversation_ab_variant( string $session_id ): string {
        if ( ! self::has_ab_column() ) {
            return '';
        }
        /**
         * Filters the A/B test variant of a conversation that starts now.
         *
         * Sell.AI Pro returns the visitor's variant of the running experiment
         * (validated against it — never taken from the request as is).
         *
         * @since 1.5.0
         *
         * @param string $variant    '' = not in an experiment, else "<experiment id>:<A|B|C>".
         * @param string $session_id Chat session ID.
         */
        $variant = apply_filters( 'sellai_conversation_ab_variant', '', $session_id );
        return is_string( $variant ) && preg_match( '/^[1-9][0-9]{0,9}:[A-Z]$/', $variant ) ? $variant : '';
    }

    /**
     * Whether the conversations table has the stage / guided_questions columns.
     */
    /**
     * Whether the conversations table has the contact columns (lead_level,
     * lead_contact, page_url; schema 5, 2.0.0).
     */
    public static function has_lead_columns(): bool {
        return (int) get_option( 'sellai_conversations_schema', 0 ) >= 5;
    }

    /**
     * Mark a conversation as a lead (as in Sell.AI Services): 1 = the
     * customer wanted to be contacted (the form was offered), 2 = the
     * customer typed a phone number or e-mail address in the chat. The
     * level never goes down; the row is created when missing.
     *
     * @param string $session_id Chat session.
     * @param int    $level      1 or 2.
     * @param string $contact    Phone or e-mail typed in the chat (level 2).
     */
    public static function mark_lead( string $session_id, int $level, string $contact = '' ): void {
        if ( $session_id === '' || ! self::has_lead_columns() ) {
            return;
        }
        self::upsert_conversation( $session_id );
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_CONV;
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$table} SET lead_level = GREATEST(lead_level, %d), lead_contact = IF(%s <> '', %s, lead_contact) WHERE session_id = %s",
            max( 0, min( 2, $level ) ), $contact, mb_substr( $contact, 0, 190 ), $session_id
        ) );
    }

    /**
     * Remember the page the chat was opened on (first one only).
     *
     * @param string $session_id Chat session.
     * @param string $page_url   Page URL.
     */
    public static function set_page_url( string $session_id, string $page_url ): void {
        if ( $session_id === '' || $page_url === '' || ! self::has_lead_columns() ) {
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_CONV;
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$table} SET page_url = %s WHERE session_id = %s AND page_url = ''",
            mb_substr( $page_url, 0, 500 ), $session_id
        ) );
    }

    /**
     * Conversations in which the customer wanted to be contacted but sent
     * no enquiry ("missed contacts"), optionally since a local datetime.
     *
     * @param string $since Local MySQL datetime, '' for all.
     */
    public static function count_missed( string $since = '' ): int {
        if ( ! self::has_lead_columns() ) {
            return 0;
        }
        global $wpdb;
        $conv  = $wpdb->prefix . self::TABLE_CONV;
        $leads = $wpdb->prefix . 'sellai_leads';
        $where = $since !== '' ? $wpdb->prepare( ' AND c.last_message_at >= %s', $since ) : '';
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$conv} c WHERE c.lead_level > 0{$where}
               AND NOT EXISTS ( SELECT 1 FROM {$leads} l WHERE l.session_id = c.session_id )"
        );
    }

    public static function has_signal_columns(): bool {
        return (int) get_option( 'sellai_conversations_schema', 0 ) >= 3;
    }

    /**
     * Whether the conversations table has the summary retry columns
     * (summary_attempts / summary_attempted_at, schema 2).
     */
    public static function has_summary_columns(): bool {
        return (int) get_option( 'sellai_conversations_schema', 0 ) >= 2;
    }

    /**
     * Store the purchase stage of the latest answer ('' = keep the stored one)
     * and count a clarifying question on the conversation row. Call after
     * upsert_conversation() so the row exists.
     */
    public static function save_signals( string $session_id, string $stage, int $questions = 0 ): void {
        if ( ( $stage === '' && $questions <= 0 ) || ! self::has_signal_columns() ) {
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_CONV;
        if ( $stage !== '' ) {
            $wpdb->query( $wpdb->prepare(
                "UPDATE {$table} SET stage = %s, guided_questions = LEAST(255, guided_questions + %d) WHERE session_id = %s",
                $stage, max( 0, $questions ), $session_id
            ) );
        } else {
            $wpdb->query( $wpdb->prepare(
                "UPDATE {$table} SET guided_questions = LEAST(255, guided_questions + %d) WHERE session_id = %s",
                max( 0, $questions ), $session_id
            ) );
        }
    }

    /* ──────────────────── AUTO SUMMARISATION ── */
    /**
     * Generate a short summary of a conversation using GPT.
     * Called by scheduler for sessions inactive > SUMMARY_TTL.
     *
     * @return bool True when a summary was stored.
     */
    public static function save_session_summary( string $session_id, array $history = [] ): bool {
        if ( empty( $history ) ) {
            $history = SellAI_Session::get_history( $session_id );
        }
        if ( count( $history ) < 2 ) return false;

        $api_key = SellAI_Options::get( 'openai_api_key', '' );
        if ( ! $api_key ) return false;

        // Build condensed transcript (max 3000 chars)
        $transcript = '';
        foreach ( $history as $msg ) {
            $role  = $msg['role'] === 'user' ? 'Customer' : 'Assistant';
            $transcript .= "{$role}: " . mb_substr( $msg['content'], 0, 300 ) . "\n";
        }
        $transcript = mb_substr( $transcript, 0, 3000 );

        // The summary is shown to the customer ("Your previous conversations"),
        // so it is written in the chat language; the intent comes as a tag.
        $language = self::summary_language();
        $prompt   = "Summarize this chat in 1-2 short sentences for the customer, in {$language}. Focus on: what product the customer was looking for, any specific requirements (price, specs), and outcome (found/not found/added to cart). Be concise. Do not mention the assistant's internal tags.\n"
            . "On a last separate line write exactly one tag: INTENT:ordered, INTENT:wishlist, INTENT:comparing, INTENT:interested or INTENT:browsing.\n\nConversation:\n{$transcript}";

        $raw = trim( SellAI_OpenAI::chat_simple( $prompt, 'gpt-5-mini', 160 ) );
        if ( ! $raw ) return false;

        $tag = '';
        if ( preg_match( '/\bINTENT:\s*(ordered|wishlist|comparing|interested|browsing)\b/i', $raw, $m ) ) {
            $tag = strtolower( $m[1] );
        }
        $summary = trim( (string) preg_replace( '/\s*\bINTENT:\s*\w*\s*/i', ' ', $raw ) );
        if ( $summary === '' ) return false;

        // The tag; without it, the keyword detection (English summaries).
        $intent = $tag !== '' ? self::intent_from_actions( $history, $tag ) : self::detect_intent_from_summary( $summary, $history );

        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . self::TABLE_CONV,
            [ 'summary' => $summary, 'intent' => $intent ],
            [ 'session_id' => $session_id ],
            [ '%s', '%s' ],
            [ '%s' ]
        );
        return true;
    }

    /**
     * Language name of the chat widget, for the summary prompt.
     */
    private static function summary_language(): string {
        $names = [
            'pl' => 'Polish', 'de' => 'German', 'fr' => 'French', 'es' => 'Spanish', 'it' => 'Italian',
            'nl' => 'Dutch', 'cs' => 'Czech', 'pt' => 'Portuguese', 'sv' => 'Swedish', 'en' => 'English',
        ];
        $lang = strtolower( substr( SellAI_I18n::get_locale(), 0, 2 ) );
        return $names[ $lang ] ?? 'the language of the conversation';
    }

    /**
     * Intent from the model's tag; cart / wishlist directives in the
     * conversation win, as in detect_intent_from_summary().
     */
    private static function intent_from_actions( array $history, string $tag ): string {
        foreach ( array_slice( $history, -6 ) as $msg ) {
            $content = is_string( $msg['content'] ?? null ) ? $msg['content'] : '';
            if ( strpos( $content, 'ADD_TO_CART' ) !== false ) return 'ordered';
            if ( strpos( $content, 'ADD_TO_WISHLIST' ) !== false ) return 'wishlist';
        }
        return $tag;
    }

    private static function detect_intent_from_summary( string $summary, array $history ): string {
        $lower = strtolower( $summary );
        // Check last few messages for cart/wishlist actions
        foreach ( array_slice( $history, -6 ) as $msg ) {
            if ( strpos( $msg['content'] ?? '', 'ADD_TO_CART' ) !== false ) return 'ordered';
            if ( strpos( $msg['content'] ?? '', 'ADD_TO_WISHLIST' ) !== false ) return 'wishlist';
        }
        if ( preg_match( '/added.*cart|purchased|bought|ordered/i', $lower ) ) return 'ordered';
        if ( preg_match( '/wishlist|saved|bookmark/i', $lower ) ) return 'wishlist';
        if ( preg_match( '/not found|out of stock|unavailable|looking for/i', $lower ) ) return 'interested';
        if ( preg_match( '/compar/i', $lower ) ) return 'comparing';
        return 'browsing';
    }

    /* ─────────────── SCHEDULED SUMMARISATION ── */
    public static function run_scheduled_summarisation() {
        if ( ! SellAI_Options::get( 'openai_api_key', '' ) ) return;
        // The retry columns are added by the database upgrade; wait for it.
        if ( ! self::has_summary_columns() ) return;

        global $wpdb;
        $table       = $wpdb->prefix . self::TABLE_CONV;
        $cutoff      = gmdate( 'Y-m-d H:i:s', time() - self::SUMMARY_TTL );
        $retry_after = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - self::SUMMARY_RETRY_DELAY );

        // Sessions with no summary that haven't been active for SUMMARY_TTL.
        // Failed sessions are retried after SUMMARY_RETRY_DELAY, at most SUMMARY_MAX_ATTEMPTS times.
        $sessions = $wpdb->get_col( $wpdb->prepare(
            "SELECT session_id FROM {$table}
             WHERE summary IS NULL AND last_message_at < %s
               AND summary_attempts < %d
               AND ( summary_attempted_at IS NULL OR summary_attempted_at < %s )
             ORDER BY last_message_at DESC LIMIT 20",
            $cutoff,
            self::SUMMARY_MAX_ATTEMPTS,
            $retry_after
        ) );

        foreach ( $sessions as $sid ) {
            if ( ! self::save_session_summary( $sid ) ) {
                $wpdb->query( $wpdb->prepare(
                    "UPDATE {$table}
                     SET summary_attempts = summary_attempts + 1, summary_attempted_at = %s
                     WHERE session_id = %s",
                    current_time( 'mysql' ),
                    $sid
                ) );
            }
        }
    }

    /* ─────────────────── CONVERSATION HISTORY ── */
    /**
     * Returns the last N conversation summaries for the current user.
     * Only works for logged-in users.
     */
    public static function get_user_history( int $user_id, int $limit = 10 ): array {
        if ( ! $user_id ) return [];
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_CONV;

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT session_id, summary, intent, product_ids, message_count, last_message_at
             FROM {$table}
             WHERE user_id=%d AND summary IS NOT NULL
             ORDER BY last_message_at DESC LIMIT %d",
            $user_id, $limit
        ), ARRAY_A );

        foreach ( $rows as &$row ) {
            $row['products'] = self::get_product_summaries( $row['product_ids'] );
            $row['ago']      = self::human_time_diff( $row['last_message_at'], true );
            $row['ago_en']   = self::human_time_diff( $row['last_message_at'] );
        }
        return $rows;
    }

    private static function get_product_summaries( string $ids_str ): array {
        if ( ! $ids_str ) return [];
        $ids  = array_slice( array_filter( array_map( 'intval', explode( ',', $ids_str ) ) ), 0, 4 );
        $out  = [];
        foreach ( $ids as $id ) {
            $p = wc_get_product( $id );
            if ( ! SellAI_Product_Context::is_public_product( $p ) ) continue;
            $out[] = [
                'id'    => $id,
                'name'  => html_entity_decode( $p->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
                'price' => wp_strip_all_tags( wc_price( $p->get_price() ) ),
                'image' => get_the_post_thumbnail_url( $id, 'thumbnail' ) ?: wc_placeholder_img_src(),
                'url'   => get_permalink( $id ),
            ];
        }
        return $out;
    }

    /**
     * "5m ago" (English, for the AI prompt) or, with $localized, the chat
     * language text shown in the history panel ("5 min temu").
     */
    private static function human_time_diff( string $mysql_date, bool $localized = false ): string {
        $diff = time() - strtotime( $mysql_date );
        if ( $diff >= 86400 * 30 ) return gmdate( 'd.m.Y', strtotime( $mysql_date ) );
        if ( ! $localized ) {
            if ( $diff < 60 )      return 'just now';
            if ( $diff < 3600 )    return round( $diff / 60 ) . 'm ago';
            if ( $diff < 86400 )   return round( $diff / 3600 ) . 'h ago';
            return round( $diff / 86400 ) . 'd ago';
        }
        if ( $diff < 60 )          return SellAI_I18n::get( 'history_just_now' );
        if ( $diff < 3600 )        return sprintf( SellAI_I18n::get( 'history_min_ago' ), (int) round( $diff / 60 ) );
        if ( $diff < 86400 )       return sprintf( SellAI_I18n::get( 'history_hours_ago' ), (int) round( $diff / 3600 ) );
        return sprintf( SellAI_I18n::get( 'history_days_ago' ), (int) round( $diff / 86400 ) );
    }

    /* ─────────────────────── AJAX: GET HISTORY ── */
    public static function handle_get_history() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );
        $user_id = get_current_user_id();
        if ( ! $user_id ) {
            wp_send_json_success( [ 'history' => [], 'logged_in' => false ] );
            return;
        }
        wp_send_json_success( [
            'history'   => self::get_user_history( $user_id, 8 ),
            'logged_in' => true,
        ] );
    }

    /* ──────────────────── AJAX: LOAD CONVERSATION ── */
    /**
     * Restores a previous session's full chat log into the current session.
     * Only allowed for the session owner.
     */
    public static function handle_load_conversation() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );
        $user_id    = get_current_user_id();
        $session_id = sanitize_text_field( wp_unslash( $_POST['session_id'] ?? '' ) );
        if ( ! $user_id || ! $session_id ) {
            wp_send_json_error( [ 'message' => 'Not available.' ] );
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_CONV;
        $conv  = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE session_id=%s AND user_id=%d", $session_id, $user_id
        ) );

        if ( ! $conv ) {
            wp_send_json_error( [ 'message' => 'Conversation not found.' ] );
            return;
        }

        // Load logs for this session
        $logs = $wpdb->get_results( $wpdb->prepare(
            "SELECT role, message, created_at FROM {$wpdb->prefix}sellai_chat_logs
             WHERE session_id=%s ORDER BY id ASC LIMIT 100",
            $session_id
        ), ARRAY_A );

        wp_send_json_success( [
            'messages' => $logs,
            'summary'  => $conv->summary,
        ] );
    }

    /* ─────────────────────── RECOMMENDATIONS ── */
    /**
     * Generate smart product recommendations based on:
     *  - cart contents
     *  - user purchase history (WC orders)
     *  - conversation history (viewed products)
     *  - browsing context (current page)
     */
    public static function get_recommendations( int $user_id = 0, int $current_product_id = 0, int $limit = 6, string $context = 'auto' ): array {
        $context_ids = [];
        // 2.1: 'popular' = best sellers only; 'cart' = from the cart only;
        // 'history' = from what the customer viewed only; 'auto' = all of them.
        if ( 'popular' === $context ) {
            return self::get_popular_products( $limit );
        }
        $use_cart    = in_array( $context, [ 'auto', 'cart' ], true );
        $use_history = in_array( $context, [ 'auto', 'history' ], true );

        // 1. Cart products
        if ( $use_cart && function_exists( 'WC' ) && ! is_null( WC()->cart ) ) {
            foreach ( WC()->cart->get_cart() as $item ) {
                $context_ids[] = (int) $item['product_id'];
            }
        }

        // 2. Current product
        if ( $current_product_id && 'cart' !== $context ) $context_ids[] = $current_product_id;

        // 3. Recently viewed in chat (last 3 sessions for logged-in users)
        if ( $user_id && $use_history ) {
            global $wpdb;
            $table   = $wpdb->prefix . self::TABLE_INTEREST;
            $recent  = $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT product_id FROM {$table}
                 WHERE user_id=%d ORDER BY created_at DESC LIMIT 10",
                $user_id
            ) );
            $context_ids = array_merge( $context_ids, array_map( 'intval', $recent ) );
        }

        // 4. Also check session interest
        if ( $use_history ) {
            $session_id = SellAI_Session::get_session_id();
            global $wpdb;
            $table = $wpdb->prefix . self::TABLE_INTEREST;
            $sess_ids = (array) $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT product_id FROM {$table} WHERE session_id=%s", $session_id
            ) );
            $context_ids = array_merge( $context_ids, array_map( 'intval', $sess_ids ) );
        }
        $context_ids = array_unique( array_filter( $context_ids ) );

        if ( empty( $context_ids ) ) {
            // Fallback: popular products
            return self::get_popular_products( $limit );
        }

        // Use embeddings to find similar products if RAG is ready
        if ( class_exists( 'SellAI_Embeddings' ) && SellAI_Embeddings::is_ready() ) {
            // Build a query string from context product names
            $names = [];
            foreach ( array_slice( $context_ids, 0, 3 ) as $id ) {
                $p = wc_get_product( $id );
                if ( $p ) $names[] = $p->get_name();
            }
            if ( $names ) {
                $query       = implode( ', ', $names );
                $similar_result = SellAI_Embeddings::search( $query, $limit + count( $context_ids ) );
                // Extract IDs from [ product_id => similarity ] result
                $similar_ids = array_keys( $similar_result );
                // Exclude products already in context
                $similar_ids = array_values( array_diff( $similar_ids, $context_ids ) );
                $result_ids  = array_slice( $similar_ids, 0, $limit );
                if ( $result_ids ) return self::ids_to_card_data( $result_ids );
            }
        }

        // Fallback: related products via WC
        $related = [];
        foreach ( array_slice( $context_ids, 0, 2 ) as $pid ) {
            $p = wc_get_product( $pid );
            if ( ! $p ) continue;
            $related = array_merge( $related, wc_get_related_products( $pid, $limit ) );
        }
        $related = array_values( array_unique( array_diff( $related, $context_ids ) ) );
        if ( $related ) return self::ids_to_card_data( array_slice( $related, 0, $limit ) );

        return self::get_popular_products( $limit );
    }

    private static function get_popular_products( int $limit ): array {
        $ids = wc_get_products( [
            'status'  => 'publish',
            'limit'   => $limit,
            'orderby' => 'popularity',
            'order'   => 'DESC',
            'return'  => 'ids',
        ] );
        return self::ids_to_card_data( is_array( $ids ) ? $ids : [] );
    }

    private static function ids_to_card_data( array $ids ): array {
        $cards = [];
        foreach ( $ids as $id ) {
            $card = SellAI_Product_Context::get_product_card_data( (int) $id );
            if ( $card ) $cards[] = $card;
        }
        return $cards;
    }

    /* ──────────────────── AJAX: RECOMMENDATIONS ── */
    public static function handle_get_recommendations() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );
        $user_id    = get_current_user_id();
        $product_id = intval( $_POST['product_id'] ?? 0 );
        $limit      = min( 8, max( 3, intval( $_POST['limit'] ?? 6 ) ) );

        $cards = self::get_recommendations( $user_id, $product_id, $limit );
        wp_send_json_success( [ 'products' => $cards ] );
    }

    /* ─────────────────── COMPARISON DETECTION ── */
    /**
     * Returns [ id1, id2, ... ] if message is a compare request, else [].
     * Patterns: "porownaj X z Y", "compare X and Y", "X vs Y", "roznica miedzy X a Y"
     */
    public static function detect_comparison_intent( string $message, array $conversation_history = [] ): array {
        $lower = mb_strtolower( $message );

        $is_compare = (bool) preg_match(
            '/\b(?:porownaj|porownanie|compare|comparison|vs\.?|versus|roznica|difference|unterschied|vergleich|vergelijking|comparar)\b/ui',
            $lower
        );
        if ( ! $is_compare ) return [];

        // Extract product IDs mentioned in this message or recent history
        $ids = [];

        // From current message: "[ID:123]" style
        if ( preg_match_all( '/\[ID:(\d+)\]/i', $message, $m ) ) {
            $ids = array_map( 'intval', $m[1] );
        }

        // From recent AI messages (last 4 turns) — product cards shown
        if ( count( $ids ) < 2 ) {
            foreach ( array_reverse( array_slice( $conversation_history, -8 ) ) as $turn ) {
                if ( ( $turn['role'] ?? '' ) !== 'assistant' ) continue;
                if ( preg_match_all( '/PRODUCT:\[ID:(\d+)\]/i', $turn['content'], $m ) ) {
                    $ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
                }
                if ( count( $ids ) >= 4 ) break;
            }
        }

        $ids = array_unique( array_filter( $ids ) );
        return count( $ids ) >= 2 ? array_slice( $ids, 0, 4 ) : [];
    }

    /* ──────────────────── CART CONTEXT FOR PROMPT ── */
    /**
     * Returns a text block describing current cart for system prompt injection.
     */
    public static function get_cart_context_text(): string {
        if ( is_null( WC()->cart ) || WC()->cart->is_empty() ) return '';

        $lines = [];
        foreach ( WC()->cart->get_cart() as $item ) {
            $pid   = (int) $item['product_id'];
            $p     = wc_get_product( $pid );
            if ( ! $p ) continue;
            $price = wp_strip_all_tags( wc_price( $p->get_price() ) );
            $qty   = (int) $item['quantity'];
            $lines[] = "- [ID:{$pid}] {$p->get_name()} x{$qty} @ {$price}";
        }
        if ( empty( $lines ) ) return '';

        $total = wp_strip_all_tags( wc_price( WC()->cart->get_cart_contents_total() ) );
        return "## CUSTOMER'S CURRENT CART\n" . implode( "\n", $lines ) . "\nCart total: {$total}\n\n";
    }

    /* ────────────────── HISTORY CONTEXT FOR PROMPT ── */
    /**
     * Returns a short text block for prompt injection about user's past interests.
     * Only for logged-in users with prior conversations.
     */
    public static function get_history_context_text( int $user_id ): string {
        if ( ! $user_id ) return '';

        $history = self::get_user_history( $user_id, 3 );
        if ( empty( $history ) ) return '';

        $lines = [];
        foreach ( $history as $conv ) {
            if ( ! $conv['summary'] ) continue;
            $lines[] = "- [{$conv['ago_en']}] {$conv['summary']}";
        }
        if ( empty( $lines ) ) return '';

        return "## CUSTOMER HISTORY\nThis customer has visited the chat before. Recent sessions:\n"
             . implode( "\n", $lines )
             . "\nUse this to personalise your recommendations if relevant.\n\n";
    }

    /* ──────────────────── COMPARISON PROMPT BUILD ── */
    /**
     * Build a focused system prompt for a comparison request.
     * Returns full prompt string.
     */
    public static function build_compare_prompt( array $product_ids, string $user_query ): string {
        $store_name = get_bloginfo( 'name' );
        $currency   = get_woocommerce_currency_symbol();

        $products = [];
        foreach ( $product_ids as $id ) {
            $p = wc_get_product( $id );
            if ( ! SellAI_Product_Context::is_public_product( $p ) ) continue;

            $attrs = [];
            foreach ( $p->get_attributes() as $attr ) {
                $name = wc_attribute_label( $attr->get_name() );
                $vals = $attr->get_terms()
                    ? implode( '/', wp_list_pluck( $attr->get_terms(), 'name' ) )
                    : implode( '/', (array) $attr->get_options() );
                if ( $name && $vals ) $attrs[] = "{$name}: {$vals}";
            }

            $cats  = implode( ', ', wp_list_pluck( get_the_terms( $id, 'product_cat' ) ?: [], 'name' ) );
            $short = wp_strip_all_tags( $p->get_short_description() );
            $long  = mb_substr( wp_strip_all_tags( $p->get_description() ), 0, 400 );

            $products[] = [
                'id'    => $id,
                'name'  => html_entity_decode( $p->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
                'price' => wp_strip_all_tags( wc_price( $p->get_price() ) ),
                'raw_price' => (float) $p->get_price(),
                'cats'  => $cats,
                'stock' => $p->is_in_stock() ? 'In stock' : 'Out of stock',
                'attrs' => $attrs,
                'short' => $short,
                'long'  => $long,
            ];
        }

        if ( count( $products ) < 2 ) return '';

        $catalog_block = '';
        foreach ( $products as $prod ) {
            $catalog_block .= "[ID:{$prod['id']}] {$prod['name']}\n";
            $catalog_block .= "  Price: {$prod['price']}\n";
            $catalog_block .= "  Stock: {$prod['stock']}\n";
            $catalog_block .= "  Category: {$prod['cats']}\n";
            if ( $prod['short'] ) $catalog_block .= "  Description: {$prod['short']}\n";
            if ( $prod['attrs'] ) $catalog_block .= "  Attributes: " . implode( ' | ', $prod['attrs'] ) . "\n";
            if ( $prod['long'] )  $catalog_block .= "  Details: {$prod['long']}\n";
            $catalog_block .= "\n";
        }

        $p  = "You are an AI Sales Assistant for \"{$store_name}\". Currency: {$currency}.\n\n";
        $p .= "## TASK: PRODUCT COMPARISON\n";
        $p .= "The customer wants to compare specific products. Your job:\n";
        $p .= "1. Write a SHORT intro (1 sentence).\n";
        $p .= "2. Output a comparison using EXACTLY this directive (one per product):\n";
        $p .= "   PRODUCT:[ID:xxx] | REASON: key differentiator or best-for note\n";
        $p .= "3. After the directives, write a comparison TABLE in markdown:\n";
        $p .= "   - Rows: meaningful attributes (price, power, dimensions, material, etc.)\n";
        $p .= "   - Columns: one per product (use short names)\n";
        $p .= "   - Highlight the winner in each row with **bold**\n";
        $p .= "4. End with a 1-2 sentence recommendation: which product is best for whom.\n";
        $p .= "5. Do NOT list product names or prices in prose — only in the table and cards.\n\n";
        $p .= "## LANGUAGE\nRespond in the same language as the customer's message.\n\n";
        $p .= "## PRODUCTS TO COMPARE\n";
        $p .= $catalog_block;

        return $p;
    }
}
