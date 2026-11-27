<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
/**
 * Lead Capture
 * – AI detects when a customer wants an out-of-stock / unavailable product
 * – Chatbot asks for email and stores lead
 * – Admin can export leads as CSV
 * – Optional: send notification email to store owner
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Leads {

    const SCHEMA_VERSION = 3; // 2: consent_at; 3: enquiry columns, several enquiries per e-mail (2.0.0)

    /** Max lead submissions per visitor session / per IP within THROTTLE_WINDOW. */
    const MAX_PER_SESSION = 3;
    const MAX_PER_IP      = 10;
    const THROTTLE_WINDOW = HOUR_IN_SECONDS;

    public static function init() {
        add_action( 'wp_ajax_sellai_save_lead',        [ __CLASS__, 'handle_save' ] );
        add_action( 'wp_ajax_nopriv_sellai_save_lead', [ __CLASS__, 'handle_save' ] );

        // 2.0: form pre-filled from the conversation.
        add_action( 'wp_ajax_sellai_lead_prefill',        [ __CLASS__, 'handle_prefill' ] );
        add_action( 'wp_ajax_nopriv_sellai_lead_prefill', [ __CLASS__, 'handle_prefill' ] );

        add_action( 'wp_ajax_sellai_export_leads', [ __CLASS__, 'export_csv' ] );
        add_action( 'wp_ajax_sellai_update_lead_status', [ __CLASS__, 'handle_status_update' ] );
    }

    // ---- Schema --------------------------------------------------------------

    public static function create_table() {
        global $wpdb;
        $table = $wpdb->prefix . 'sellai_leads';
        $c     = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta( "CREATE TABLE IF NOT EXISTS {$table} (
            id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            email       VARCHAR(200) NOT NULL DEFAULT '',
            name        VARCHAR(200) DEFAULT '',
            session_id  VARCHAR(64)  NOT NULL,
            context     TEXT,
            status      VARCHAR(20)  DEFAULT 'new',
            consent_at  DATETIME     NULL DEFAULT NULL,
            phone       VARCHAR(50)  NOT NULL DEFAULT '',
            subject     VARCHAR(190) NOT NULL DEFAULT '',
            details     TEXT,
            contact_pref VARCHAR(10) NOT NULL DEFAULT 'any',
            notes       TEXT,
            summary     TEXT,
            page_url    VARCHAR(500) NOT NULL DEFAULT '',
            source      VARCHAR(20)  NOT NULL DEFAULT 'form',
            updated_at  DATETIME     NULL DEFAULT NULL,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY email (email), KEY session_id (session_id), KEY status (status), KEY created_at (created_at)
        ) $c;" );

        // Columns / indexes of existing installs are added by SellAI_DB_Upgrade
        // (wp-admin, cron or WP-CLI only, never on a visitor request).
    }

    /**
     * Whether the leads table has the consent_at column (schema 2). Set by
     * SellAI_DB_Upgrade once the column exists.
     */
    public static function has_consent_column(): bool {
        return (int) get_option( 'sellai_leads_schema', 0 ) >= 2;
    }

    /**
     * Whether the leads table has the enquiry columns (phone, subject,
     * details, notes, summary …) and allows several enquiries per e-mail
     * address (schema 3, 2.0.0).
     */
    public static function has_enquiry_columns(): bool {
        return (int) get_option( 'sellai_leads_schema', 0 ) >= 3;
    }

    // ---- Save lead -----------------------------------------------------------

    /**
     * Anonymous endpoint: stores an enquiry with the customer's consent.
     *
     * 2.0 form: subject, details, name, phone and/or e-mail, preferred
     * contact, honeypot "website", page URL. The 1.x form (e-mail, name,
     * context) still works. Before the database upgrade (schema < 3) only
     * one lead per e-mail address is stored, as in 1.x.
     */
    public static function handle_save() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );

        if ( ! SellAI_Options::get( 'lead_capture_enabled', 0 ) ) {
            wp_send_json_error( [ 'message' => __( 'Lead capture is disabled.', 'sell-ai-chatbot-for-woocommerce' ) ] );
        }

        // Every field must be a plain string (email[]=… would otherwise reach trim() and fatal).
        foreach ( [ 'email', 'name', 'context', 'consent', 'phone', 'subject', 'details', 'contact_pref', 'website', 'page_url' ] as $field ) {
            if ( isset( $_POST[ $field ] ) && ! is_string( $_POST[ $field ] ) ) {
                wp_send_json_error( [ 'message' => SellAI_I18n::get( 'lead_invalid_email' ) ] );
            }
        }

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value sanitized right here.
        $raw_email  = trim( (string) wp_unslash( $_POST['email'] ?? '' ) );
        $email      = sanitize_email( $raw_email );
        $name       = mb_substr( sanitize_text_field( (string) wp_unslash( $_POST['name'] ?? '' ) ), 0, 200 );
        $context    = mb_substr( sanitize_textarea_field( (string) wp_unslash( $_POST['context'] ?? '' ) ), 0, 1000 );
        $phone      = trim( sanitize_text_field( (string) wp_unslash( $_POST['phone'] ?? '' ) ) );
        $subject    = mb_substr( sanitize_text_field( (string) wp_unslash( $_POST['subject'] ?? '' ) ), 0, 190 );
        $details    = mb_substr( sanitize_textarea_field( (string) wp_unslash( $_POST['details'] ?? '' ) ), 0, 2000 );
        $pref       = sanitize_key( (string) wp_unslash( $_POST['contact_pref'] ?? 'any' ) );
        $honeypot   = sanitize_text_field( (string) wp_unslash( $_POST['website'] ?? '' ) );
        $page_url   = esc_url_raw( (string) wp_unslash( $_POST['page_url'] ?? '' ), [ 'http', 'https' ] );
        $is_v2      = isset( $_POST['phone'] ) || isset( $_POST['subject'] ) || isset( $_POST['details'] );
        // phpcs:enable
        $consent    = ! empty( $_POST['consent'] );
        $session_id = SellAI_Session::get_session_id();

        // Honeypot: bots fill every field. Pretend success, store nothing.
        if ( $honeypot !== '' ) {
            wp_send_json_success( [ 'message' => self::confirm_message() ] );
        }

        $errors = [];
        if ( $is_v2 ) {
            if ( $name === '' ) {
                $errors['name'] = SellAI_I18n::get( 'lead_err_name' );
            }
            if ( $raw_email !== '' && ( $email !== $raw_email || strlen( $email ) > 200 || ! is_email( $email ) ) ) {
                $errors['email'] = SellAI_I18n::get( 'lead_invalid_email' );
            }
            if ( $phone !== '' && ! self::valid_phone( $phone ) ) {
                $errors['phone'] = SellAI_I18n::get( 'lead_err_phone' );
            }
            if ( $phone === '' && $raw_email === '' ) {
                $errors['phone'] = SellAI_I18n::get( 'lead_err_contact' );
            }
        } elseif ( $email === '' || $email !== $raw_email || strlen( $email ) > 200 || ! is_email( $email ) ) {
            $errors['email'] = SellAI_I18n::get( 'lead_invalid_email' );
        }
        if ( ! $consent ) {
            $errors['consent'] = SellAI_I18n::get( 'lead_consent_required' );
        }
        if ( $errors ) {
            wp_send_json_error( [ 'errors' => $errors, 'message' => reset( $errors ) ] );
        }
        if ( self::is_throttled( $session_id ) ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'rate_limit_hour' ) ] );
        }

        global $wpdb;
        $table = $wpdb->prefix . 'sellai_leads';

        // Before the 2.0 database upgrade the e-mail address is unique (1.x behaviour).
        if ( ! self::has_enquiry_columns() && $email !== '' ) {
            $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE email = %s", $email ) );
            if ( $existing ) {
                // Same response for new and known addresses — the endpoint does not reveal stored emails.
                wp_send_json_success( [ 'message' => self::confirm_message() ] );
            }
        }

        $now  = current_time( 'mysql' );
        $lead = [
            'email'      => $email,
            'name'       => $name,
            'session_id' => $session_id,
            'context'    => $context !== '' ? $context : $subject,
            'status'     => 'new',
            'created_at' => $now,
        ];
        if ( self::has_consent_column() ) {
            $lead['consent_at'] = $now;
        }
        if ( self::has_enquiry_columns() ) {
            $lead += [
                'phone'        => mb_substr( $phone, 0, 50 ),
                'subject'      => $subject,
                'details'      => $details !== '' ? $details : $context,
                'contact_pref' => in_array( $pref, [ 'phone', 'email', 'any' ], true ) ? $pref : 'any',
                'page_url'     => mb_substr( $page_url, 0, 500 ),
                'source'       => $is_v2 ? 'form' : 'legacy',
            ];
        }
        if ( ! $wpdb->insert( $table, $lead ) ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'error_generic' ) ] );
        }
        $id = (int) $wpdb->insert_id;

        $summary = self::summarize( $session_id );
        if ( $summary !== '' ) {
            self::update( $id, [ 'summary' => $summary ] );
        }
        SellAI_Conversations::mark_lead( $session_id, 1 );

        $enquiry = self::get( $id );
        if ( $enquiry ) {
            if ( SellAI_Options::get( 'lead_notify_admin', 1 ) ) {
                self::notify_admin( $enquiry );
            }
            if ( SellAI_Options::get( 'lead_customer_email', 0 ) && is_email( $enquiry['email'] ) ) {
                self::notify_customer( $enquiry );
            }
        }

        // Kept for 1.x listeners (newsletter / CRM add-ons).
        do_action( 'sellai_lead_captured', $email, $name, $context !== '' ? $context : $subject, $session_id );
        /**
         * Fires after an enquiry was saved and the e-mails were sent.
         *
         * @since 2.0.0
         *
         * @param array $enquiry Enquiry row (SellAI_Leads::get()).
         */
        do_action( 'sellai_enquiry_created', (array) $enquiry );

        wp_send_json_success( [ 'message' => self::confirm_message(), 'id' => $id ] );
    }

    /**
     * The form in the chat is opened: the AI fills in "about" and "details"
     * from the conversation (product names as hints). No names, phone numbers
     * or e-mail addresses are sent. At most 5 times per session and hour.
     */
    public static function handle_prefill() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );
        $empty = [ 'subject' => '', 'details' => '' ];
        if ( ! SellAI_Options::get( 'lead_capture_enabled', 0 ) || '' === (string) SellAI_Options::get( 'openai_api_key', '' ) ) {
            wp_send_json_success( $empty );
        }
        $session_id = SellAI_Session::get_session_id();
        $key        = 'sellai_lead_prefill_' . md5( $session_id );
        $count      = (int) get_transient( $key );
        if ( $count >= 5 ) {
            wp_send_json_success( $empty );
        }
        set_transient( $key, $count + 1, HOUR_IN_SECONDS );

        $transcript = self::transcript( $session_id, 12 );
        if ( $transcript === '' ) {
            wp_send_json_success( $empty );
        }
        $prompt = "Read the chat between a shop customer and the shop's assistant. Fill in a contact form for the customer.\n"
            . "Return JSON only: {\"subject\": string, \"details\": string}.\n"
            . "- subject: what the enquiry is about in a few words (a product name, an order, a custom or bulk order…). Empty string if unclear.\n"
            . "- details: 1-3 short sentences with what the customer wants (product, size or variant, quantity, deadline), written from the customer's perspective, in the language of the customer's messages. Do not include names, phone numbers or e-mail addresses. Empty string if nothing is known.\n\n"
            . "CHAT:\n" . $transcript;
        $raw  = SellAI_OpenAI::chat_simple( $prompt, 'gpt-5-mini', 400 );
        $raw  = trim( (string) preg_replace( '/^```(?:json)?|```$/m', '', (string) $raw ) );
        $data = json_decode( $raw, true );
        if ( ! is_array( $data ) ) {
            wp_send_json_success( $empty );
        }
        wp_send_json_success( [
            'subject' => mb_substr( sanitize_text_field( (string) ( $data['subject'] ?? '' ) ), 0, 190 ),
            'details' => mb_substr( sanitize_textarea_field( (string) ( $data['details'] ?? '' ) ), 0, 2000 ),
        ] );
    }

    // ---- Helpers (2.0) --------------------------------------------------------

    /**
     * A phone number or e-mail address in a chat message, or null.
     * Long digit runs without separators (EAN, SKU, order numbers) and dates
     * are not phone numbers.
     *
     * @return array{type: string, value: string}|null
     */
    public static function find_contact( string $text ): ?array {
        if ( preg_match( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $m ) && is_email( $m[0] ) ) {
            return [ 'type' => 'email', 'value' => $m[0] ];
        }
        if ( preg_match_all( '/(?:\+|\b)\d[\d ().\-\/]{5,22}\d\b/', $text, $all ) ) {
            foreach ( $all[0] as $candidate ) {
                $c      = trim( $candidate );
                $digits = strlen( (string) preg_replace( '/\D/', '', $c ) );
                if ( $digits < 9 || $digits > 15 ) {
                    continue;
                }
                if ( preg_match( '/^\d{1,2}[.\-\/]\d{1,2}[.\-\/]\d{2,4}/', $c ) ) {
                    continue; // A date.
                }
                if ( $c[0] !== '+' && preg_match( '/^\d{12,}$/', $c ) ) {
                    continue; // EAN / SKU / long number without separators.
                }
                if ( self::valid_phone( $c ) ) {
                    return [ 'type' => 'phone', 'value' => $c ];
                }
            }
        }
        return null;
    }

    /**
     * The customer typed a phone number or e-mail address in the chat (and
     * no add-on answered the message, e.g. the Pro order status lookup). The
     * message is not sent to OpenAI: it is logged for the shop, the
     * conversation is marked as a lead, and the widget shows a one-tap
     * enquiry. Null when the message has no contact details or the contact
     * form is off / an enquiry was already sent in this conversation.
     *
     * @return array{type: string, value: string}|null
     */
    public static function contact_in_message( string $session_id, string $message, string $page_url = '' ): ?array {
        if ( ! SellAI_Options::get( 'lead_capture_enabled', 0 ) ) {
            return null;
        }
        $contact = self::find_contact( $message );
        /**
         * Filters the contact details found in a chat message (null = send the
         * message to the AI as usual).
         *
         * @since 2.0.0
         *
         * @param array|null $contact [ 'type' => 'phone'|'email', 'value' => string ] or null.
         * @param string     $message Message.
         */
        $contact = apply_filters( 'sellai_chat_contact', $contact, $message );
        if ( ! is_array( $contact ) || empty( $contact['value'] ) ) {
            return null;
        }
        if ( SellAI_Options::get( 'enable_logging', 1 ) ) {
            global $wpdb;
            $wpdb->insert( $wpdb->prefix . 'sellai_chat_logs', [
                'session_id'  => $session_id,
                'user_id'     => get_current_user_id(),
                'role'        => 'user',
                'message'     => mb_substr( $message, 0, 1000 ),
                'tokens_used' => 0,
                'created_at'  => current_time( 'mysql' ),
            ] );
        }
        SellAI_Conversations::mark_lead( $session_id, 2, (string) $contact['value'] );
        SellAI_Conversations::set_page_url( $session_id, $page_url );
        return [ 'type' => (string) $contact['type'], 'value' => (string) $contact['value'] ];
    }

    /**
     * Phone format: digits, spaces, + ( ) - . / and 6-15 digits.
     */
    public static function valid_phone( string $phone ): bool {
        if ( ! preg_match( '/^\+?[0-9 ()\-.\/]{6,25}$/', $phone ) ) {
            return false;
        }
        $digits = strlen( (string) preg_replace( '/\D/', '', $phone ) );
        return $digits >= 6 && $digits <= 15;
    }

    /**
     * Consent text of the contact form, as escaped HTML with the privacy
     * policy link (widget).
     */
    public static function consent_html(): string {
        $text = esc_html( SellAI_I18n::get( 'lead_consent' ) );
        $url  = (string) SellAI_Options::get( 'privacy_url', '' );
        $url  = $url !== '' ? $url : (string) get_privacy_policy_url();
        if ( $url === '' ) {
            return $text;
        }
        return $text . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( SellAI_I18n::get( 'lead_privacy_link' ) ) . '</a>';
    }

    /**
     * Default text after an enquiry was sent (chat language).
     */
    public static function default_confirm_message(): string {
        return SellAI_I18n::get( 'enq_sent' );
    }

    /**
     * Text after an enquiry was sent: the shop's own or the default.
     */
    public static function confirm_message(): string {
        $own = trim( (string) SellAI_Options::get( 'lead_confirm_message', '' ) );
        return $own !== '' ? $own : self::default_confirm_message();
    }

    /**
     * The conversation as plain text for the AI (last $limit messages, no
     * assistant directives).
     */
    private static function transcript( string $session_id, int $limit ): string {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT role, message FROM {$wpdb->prefix}sellai_chat_logs WHERE session_id = %s ORDER BY id DESC LIMIT %d",
            $session_id,
            $limit
        ), ARRAY_A );
        $lines = [];
        foreach ( array_reverse( (array) $rows ) as $row ) {
            $text = (string) $row['message'];
            if ( 'assistant' === $row['role'] && class_exists( 'SellAI_Product_Context' ) ) {
                $text = SellAI_Product_Context::clean_message( $text );
            }
            // Contact details are never sent to OpenAI.
            $text    = (string) preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[e-mail]', $text );
            $text    = (string) preg_replace( '/\+?\d[\d ().\-\/]{7,22}\d/', '[phone]', $text );
            $lines[] = ( 'user' === $row['role'] ? 'Customer: ' : 'Assistant: ' ) . mb_substr( trim( $text ), 0, 600 );
        }
        return implode( "\n", $lines );
    }

    /**
     * Short AI summary of the conversation for the shop (chat language).
     */
    private static function summarize( string $session_id ): string {
        if ( '' === (string) SellAI_Options::get( 'openai_api_key', '' ) ) {
            return '';
        }
        $transcript = self::transcript( $session_id, 20 );
        if ( $transcript === '' ) {
            return '';
        }
        $prompt = "Summarize this chat for the shop owner in 2-3 short sentences: what the customer wants, which products, quantities or deadlines, and what is still open. Write in the language of the customer's messages. Plain text only.\n\nCHAT:\n" . $transcript;
        return mb_substr( trim( wp_strip_all_tags( (string) SellAI_OpenAI::chat_simple( $prompt, 'gpt-5-mini', 300 ) ) ), 0, 2000 );
    }

    /**
     * Name for an e-mail header (no line breaks or quotes).
     */
    private static function header_name( string $name ): string {
        return trim( str_replace( [ "\r", "\n", '"', '<', '>' ], ' ', $name ) );
    }

    /**
     * Count this submission against the per-session and per-IP limits.
     */
    private static function is_throttled( string $session_id ): bool {
        $keys = [
            'sellai_lead_s_' . md5( $session_id )                    => self::MAX_PER_SESSION,
            'sellai_lead_ip_' . md5( SellAI_Ajax::get_client_ip() )  => self::MAX_PER_IP,
        ];
        foreach ( $keys as $key => $max ) {
            if ( (int) get_transient( $key ) >= $max ) {
                return true;
            }
        }
        foreach ( $keys as $key => $max ) {
            set_transient( $key, (int) get_transient( $key ) + 1, self::THROTTLE_WINDOW );
        }
        return false;
    }

    /**
     * E-mail to the shop: the enquiry, the AI summary and links; Reply-To is
     * the customer, so "Reply" answers them directly.
     *
     * @param array $e Enquiry (self::get()).
     */
    public static function notify_admin( array $e ): bool {
        $to = (string) SellAI_Options::get( 'lead_notify_email', '' );
        $to = is_email( $to ) ? $to : (string) get_option( 'admin_email' );
        $shop    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $who     = $e['name'] !== '' ? $e['name'] : ( $e['email'] !== '' ? $e['email'] : $e['phone'] );
        /* translators: 1: shop name, 2: enquiry number, 3: customer name */
        $subject = sprintf( __( '[%1$s] Enquiry #%2$d from the chat: %3$s', 'sell-ai-chatbot-for-woocommerce' ), $shop, (int) $e['id'], $who );
        $labels  = self::contact_labels();
        $lines   = [
            __( 'A customer left their contact details in the chat.', 'sell-ai-chatbot-for-woocommerce' ),
            '',
            __( 'Name', 'sell-ai-chatbot-for-woocommerce' ) . ': ' . ( $e['name'] !== '' ? $e['name'] : '—' ),
        ];
        if ( $e['phone'] !== '' ) {
            $lines[] = __( 'Phone', 'sell-ai-chatbot-for-woocommerce' ) . ': ' . $e['phone'];
        }
        if ( $e['email'] !== '' ) {
            $lines[] = __( 'E-mail', 'sell-ai-chatbot-for-woocommerce' ) . ': ' . $e['email'];
        }
        $lines[] = __( 'Preferred contact', 'sell-ai-chatbot-for-woocommerce' ) . ': ' . ( $labels[ $e['contact_pref'] ] ?? $e['contact_pref'] );
        if ( $e['subject'] !== '' ) {
            $lines[] = __( 'About', 'sell-ai-chatbot-for-woocommerce' ) . ': ' . $e['subject'];
        }
        if ( $e['details'] !== '' ) {
            $lines[] = '';
            $lines[] = __( 'Details', 'sell-ai-chatbot-for-woocommerce' ) . ':';
            $lines[] = $e['details'];
        }
        if ( $e['summary'] !== '' ) {
            $lines[] = '';
            $lines[] = __( 'Conversation summary (AI)', 'sell-ai-chatbot-for-woocommerce' ) . ':';
            $lines[] = $e['summary'];
        }
        $lines[] = '';
        $lines[] = __( 'Enquiry', 'sell-ai-chatbot-for-woocommerce' ) . ': ' . admin_url( 'admin.php?page=sellai-leads&lead=' . (int) $e['id'] );
        if ( $e['session_id'] !== '' ) {
            $lines[] = __( 'Conversation', 'sell-ai-chatbot-for-woocommerce' ) . ': ' . admin_url( 'admin.php?page=sellai-conversations&session=' . rawurlencode( (string) $e['session_id'] ) );
        }
        $headers = [];
        if ( is_email( $e['email'] ) ) {
            $headers[] = 'Reply-To: ' . ( $e['name'] !== '' ? '"' . self::header_name( $e['name'] ) . '" ' : '' ) . '<' . $e['email'] . '>';
        }
        return (bool) wp_mail( $to, $subject, implode( "\n", $lines ), $headers );
    }

    /**
     * Confirmation e-mail to the customer (setting "lead_customer_email").
     *
     * @param array $e Enquiry (self::get()).
     */
    public static function notify_customer( array $e ): bool {
        $shop    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $subject = trim( (string) SellAI_Options::get( 'lead_customer_subject', '' ) );
        $subject = '' !== $subject ? $subject : __( 'We have received your enquiry', 'sell-ai-chatbot-for-woocommerce' );
        $body    = trim( (string) SellAI_Options::get( 'lead_customer_body', '' ) );
        if ( '' === $body ) {
            /* translators: {name} and {business} are placeholders, keep them. */
            $body = __( "Hello {name},\n\nthank you for your enquiry. We will get back to you as soon as possible.\n\n{business}", 'sell-ai-chatbot-for-woocommerce' );
        }
        $body  = str_replace( [ '{name}', '{business}' ], [ (string) $e['name'], $shop ], $body );
        $sent  = trim( ( $e['subject'] !== '' ? $e['subject'] . "\n" : '' ) . $e['details'] );
        $text  = $body . ( '' !== $sent ? "\n\n---\n" . $sent : '' ) . "\n\n" . $shop . ' — ' . home_url( '/' );
        $reply = (string) SellAI_Options::get( 'lead_notify_email', '' );
        $reply = is_email( $reply ) ? $reply : (string) get_option( 'admin_email' );
        return (bool) wp_mail( $e['email'], $subject, $text, [ 'Reply-To: <' . $reply . '>' ] );
    }

    // ---- Status update (admin) -----------------------------------------------

    public static function handle_status_update() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error();

        $id     = intval( $_POST['lead_id'] ?? 0 );
        $status = sanitize_text_field( wp_unslash( $_POST['status'] ?? '' ) );

        if ( ! in_array( $status, [ 'new', 'contacted', 'converted', 'dismissed' ] ) ) {
            wp_send_json_error();
        }

        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'sellai_leads',
            [ 'status' => $status ],
            [ 'id'     => $id ],
            [ '%s' ],
            [ '%d' ]
        );

        wp_send_json_success();
    }

    // ---- CSV Export ----------------------------------------------------------

    public static function export_csv() {
        if ( ! sellai_can_manage() ) wp_die( 'Unauthorized' );
        check_admin_referer( 'sellai_export_leads' );

        global $wpdb;
        $rows   = self::query( [ 'per_page' => 0 ] );
        $labels = self::status_labels();

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=sellai-enquiries-' . gmdate( 'Y-m-d' ) . '.csv' );

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for Excel.
        fputcsv( $out, [ 'ID', __( 'Date', 'sell-ai-chatbot-for-woocommerce' ), __( 'Status', 'sell-ai-chatbot-for-woocommerce' ), __( 'Name', 'sell-ai-chatbot-for-woocommerce' ), __( 'Phone', 'sell-ai-chatbot-for-woocommerce' ), __( 'E-mail', 'sell-ai-chatbot-for-woocommerce' ), __( 'Preferred contact', 'sell-ai-chatbot-for-woocommerce' ), __( 'About', 'sell-ai-chatbot-for-woocommerce' ), __( 'Details', 'sell-ai-chatbot-for-woocommerce' ), __( 'Internal notes', 'sell-ai-chatbot-for-woocommerce' ), __( 'Consent', 'sell-ai-chatbot-for-woocommerce' ) ], ',', '"', '\\' );
        foreach ( $rows as $row ) {
            fputcsv( $out, array_map( 'sellai_csv_cell', [
                $row['id'], $row['created_at'], $labels[ $row['status'] ] ?? $row['status'], $row['name'], $row['phone'], $row['email'],
                $row['contact_pref'], $row['subject'], $row['details'], $row['notes'], $row['consent_at'] ?? '',
            ] ), ',', '"', '\\' );
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    // ---- Enquiries: data access (2.0.0) ---------------------------------------

    /** Statuses of an enquiry (codes kept from 1.x). */
    const STATUSES = [ 'new', 'contacted', 'converted', 'dismissed' ];

    /**
     * Status labels.
     *
     * @return array<string,string>
     */
    public static function status_labels(): array {
        return [
            'new'       => __( 'New', 'sell-ai-chatbot-for-woocommerce' ),
            'contacted' => __( 'Contacted', 'sell-ai-chatbot-for-woocommerce' ),
            'converted' => __( 'Done', 'sell-ai-chatbot-for-woocommerce' ),
            'dismissed' => __( 'Closed', 'sell-ai-chatbot-for-woocommerce' ),
        ];
    }

    /**
     * Preferred contact labels.
     *
     * @return array<string,string>
     */
    public static function contact_labels(): array {
        return [
            'any'   => __( 'Phone or e-mail', 'sell-ai-chatbot-for-woocommerce' ),
            'phone' => __( 'Phone', 'sell-ai-chatbot-for-woocommerce' ),
            'email' => __( 'E-mail', 'sell-ai-chatbot-for-woocommerce' ),
        ];
    }

    /**
     * WHERE clause of a list query (status, search).
     */
    private static function where( array $args ): string {
        global $wpdb;
        $where = [];
        if ( ! empty( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ) {
            $where[] = $wpdb->prepare( 'status = %s', $args['status'] );
        }
        if ( '' !== (string) ( $args['search'] ?? '' ) ) {
            $like  = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
            $cols  = self::has_enquiry_columns() ? [ 'name', 'email', 'phone', 'subject', 'details', 'context', 'notes' ] : [ 'name', 'email', 'context' ];
            $parts = [];
            foreach ( $cols as $col ) {
                $parts[] = $wpdb->prepare( "{$col} LIKE %s", $like ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed column names.
            }
            $where[] = '(' . implode( ' OR ', $parts ) . ')';
        }
        return $where ? 'WHERE ' . implode( ' AND ', $where ) : '';
    }

    /**
     * Number of enquiries.
     *
     * @param array $args status, search.
     */
    public static function count( array $args = [] ): int {
        global $wpdb;
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sellai_leads " . self::where( $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    /**
     * Enquiries, newest first.
     *
     * @param array $args status, search, orderby, order, per_page (0 = all), page.
     * @return array<int,array>
     */
    public static function query( array $args = [] ): array {
        global $wpdb;
        $orderby  = in_array( $args['orderby'] ?? '', [ 'name', 'status', 'created_at' ], true ) ? $args['orderby'] : 'created_at';
        $order    = 'asc' === strtolower( (string) ( $args['order'] ?? 'desc' ) ) ? 'ASC' : 'DESC';
        $per_page = (int) ( $args['per_page'] ?? 20 );
        $limit    = $per_page > 0 ? $wpdb->prepare( ' LIMIT %d OFFSET %d', $per_page, ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * $per_page ) : '';
        $rows     = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}sellai_leads " . self::where( $args ) . " ORDER BY {$orderby} {$order}, id DESC{$limit}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return array_map( [ __CLASS__, 'normalize' ], (array) $rows );
    }

    /**
     * One enquiry.
     */
    public static function get( int $id ): ?array {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}sellai_leads WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $row ? self::normalize( $row ) : null;
    }

    /**
     * Row with every 2.0 field present (older rows lack the new columns).
     */
    public static function normalize( array $row ): array {
        $defaults = [
            'id' => 0, 'email' => '', 'name' => '', 'session_id' => '', 'context' => '', 'status' => 'new',
            'consent_at' => null, 'phone' => '', 'subject' => '', 'details' => '', 'contact_pref' => 'any',
            'notes' => '', 'summary' => '', 'page_url' => '', 'source' => 'form', 'updated_at' => null, 'created_at' => '',
        ];
        $row = array_merge( $defaults, array_map( static function ( $v ) { return null === $v ? '' : $v; }, $row ) );
        // 1.x leads: the context was the only description.
        if ( '' === (string) $row['details'] && '' !== (string) $row['context'] ) {
            $row['details'] = (string) $row['context'];
        }
        return $row;
    }

    /**
     * Change status and/or notes.
     *
     * @param int   $id   Enquiry.
     * @param array $data status, notes.
     */
    public static function update( int $id, array $data ): void {
        global $wpdb;
        $set = [];
        if ( isset( $data['status'] ) && in_array( $data['status'], self::STATUSES, true ) ) {
            $set['status'] = $data['status'];
        }
        if ( isset( $data['notes'] ) && self::has_enquiry_columns() ) {
            $set['notes'] = mb_substr( (string) $data['notes'], 0, 5000 );
        }
        if ( isset( $data['summary'] ) && self::has_enquiry_columns() ) {
            $set['summary'] = mb_substr( (string) $data['summary'], 0, 2000 );
        }
        if ( ! $set ) {
            return;
        }
        if ( self::has_enquiry_columns() ) {
            $set['updated_at'] = current_time( 'mysql' );
        }
        $wpdb->update( $wpdb->prefix . 'sellai_leads', $set, [ 'id' => $id ] );
    }

    /**
     * Delete enquiries.
     *
     * @param int[] $ids IDs.
     */
    public static function delete( array $ids ): int {
        global $wpdb;
        $ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
        if ( ! $ids ) {
            return 0;
        }
        $in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sellai_leads WHERE id IN ({$in})", ...$ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    }

    // ---- Count by status (for badge) ----------------------------------------

    public static function count_new(): int {
        global $wpdb;
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sellai_leads WHERE status = 'new'"
        );
    }
}
