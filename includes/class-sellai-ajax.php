<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Ajax {

    /** Max characters per visitor message (matches the widget textarea maxlength). */
    const MAX_MESSAGE_LENGTH = 1000;

    /** Last day the site-wide daily request limit stopped the chat: [ date, count, time ]. */
    const DAILY_LIMIT_HIT_OPTION = 'sellai_daily_limit_hit';

    public static function init() {
        add_action( 'wp_ajax_sellai_chat',           [ __CLASS__, 'handle_chat' ] );
        add_action( 'wp_ajax_nopriv_sellai_chat',    [ __CLASS__, 'handle_chat' ] );
        add_action( 'wp_ajax_sellai_chat_stream',        [ __CLASS__, 'handle_chat_stream' ] );
        add_action( 'wp_ajax_nopriv_sellai_chat_stream', [ __CLASS__, 'handle_chat_stream' ] );

        add_action( 'wp_ajax_sellai_clear_chat',        [ __CLASS__, 'handle_clear' ] );
        add_action( 'wp_ajax_nopriv_sellai_clear_chat', [ __CLASS__, 'handle_clear' ] );

        add_action( 'wp_ajax_sellai_add_to_cart',        [ __CLASS__, 'handle_add_to_cart' ] );
        add_action( 'wp_ajax_nopriv_sellai_add_to_cart', [ __CLASS__, 'handle_add_to_cart' ] );

        add_action( 'wp_ajax_sellai_add_all_to_cart',        [ __CLASS__, 'handle_add_all_to_cart' ] );
        add_action( 'wp_ajax_nopriv_sellai_add_all_to_cart', [ __CLASS__, 'handle_add_all_to_cart' ] );

        add_action( 'wp_ajax_sellai_add_to_wishlist',        [ __CLASS__, 'handle_add_to_wishlist' ] );
        add_action( 'wp_ajax_nopriv_sellai_add_to_wishlist', [ __CLASS__, 'handle_add_to_wishlist' ] );

        add_action( 'wp_ajax_sellai_test_api',      [ __CLASS__, 'handle_test_api' ] );
        add_action( 'wp_ajax_sellai_preview_prompt',    [ __CLASS__, 'handle_preview_prompt' ] );
        add_action( 'wp_ajax_sellai_restore_session',        [ __CLASS__, 'handle_restore_session' ] );
        add_action( 'wp_ajax_nopriv_sellai_restore_session', [ __CLASS__, 'handle_restore_session' ] );
        add_action( 'wp_ajax_sellai_wishlist_toggle',        [ __CLASS__, 'handle_wishlist_toggle' ] );
        add_action( 'wp_ajax_nopriv_sellai_wishlist_toggle', [ __CLASS__, 'handle_wishlist_toggle' ] );
        add_action( 'wp_ajax_sellai_wishlist_get',           [ __CLASS__, 'handle_wishlist_get' ] );
        add_action( 'wp_ajax_nopriv_sellai_wishlist_get',    [ __CLASS__, 'handle_wishlist_get' ] );
        add_action( 'wp_ajax_sellai_save_tab',          [ __CLASS__, 'handle_save_tab' ] );
    }

    public static function handle_chat() {
        register_shutdown_function( [ __CLASS__, 'record_fatal' ] );

        check_ajax_referer( 'sellai_nonce', 'nonce' );

        $user_message       = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
        $current_product_id = intval( $_POST['product_id'] ?? 0 );

        $request_error = self::check_chat_request( $user_message );
        if ( $request_error ) {
            wp_send_json_error( $request_error );
        }

        // Add-on reply (e.g. Pro order status) — before the FAQ and OpenAI.
        $direct = self::pre_chat_reply( SellAI_Session::get_session_id(), $user_message, $current_product_id );
        if ( $direct !== null ) {
            $payload = [ 'reply' => $direct['message'], 'message' => $direct['message'], 'tokens' => 0 ];
            if ( $direct['quick_replies'] ) {
                $payload['quick_replies'] = $direct['quick_replies'];
            }
            if ( $direct['form'] ) {
                $payload['form'] = $direct['form'];
            }
            wp_send_json_success( $payload );
        }

        // 2.0: a phone number or e-mail address is not sent to OpenAI (as in Sell.AI Services).
        $contact = SellAI_Leads::contact_in_message( SellAI_Session::get_session_id(), $user_message, self::request_page_url() );
        if ( $contact !== null ) {
            wp_send_json_success( [ 'reply' => '', 'message' => '', 'tokens' => 0, 'contact' => $contact ] );
        }

        // FAQ auto-reply check
        $faq_answer = self::check_faq( $user_message );
        if ( $faq_answer !== null ) {
            $session_id = SellAI_Session::get_session_id();
            // Log FAQ response if logging enabled
            if ( SellAI_Options::get( 'enable_logging', 1 ) ) {
                global $wpdb;
                $table = $wpdb->prefix . 'sellai_chat_logs';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- direct insert for chat log, caching not applicable.
                $wpdb->insert( $table, [ 'session_id' => $session_id, 'user_id' => get_current_user_id(), 'role' => 'user', 'message' => $user_message, 'tokens_used' => 0, 'created_at' => current_time( 'mysql' ) ] );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                $wpdb->insert( $table, [ 'session_id' => $session_id, 'user_id' => 0, 'role' => 'assistant', 'message' => $faq_answer, 'tokens_used' => 0, 'created_at' => current_time( 'mysql' ) ] );
            }
            wp_send_json_success( [ 'reply' => $faq_answer, 'message' => $faq_answer, 'tokens' => 0, 'faq_match' => true ] );
        }

        if ( self::daily_limit_reached() ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'service_unavailable' ) ] );
        }

        $session_id = SellAI_Session::get_session_id();

        // Page chat can force a specific session (when switching history)
        // Security: only allow if it's the user's own current session OR admin
        $force_session = sanitize_text_field( wp_unslash( $_POST['force_session'] ?? '' ) );
        if ( $force_session && preg_match( '/^[0-9a-f-]{36}$/', $force_session ) ) {
            if ( sellai_can_manage() || SellAI_Session::get_session_id() === $force_session ) {
                $session_id = $force_session;
            }
        }

        $history    = SellAI_Session::get_history( $session_id );

        $history[] = [ 'role' => 'user', 'content' => $user_message ];
        $is_first_answer = count( $history ) === 1;

        $has_image = false;

        // ── Comparison detection ──
        $compare_ids = SellAI_Conversations::detect_comparison_intent( $user_message, $history );

        // ── Previously shown products (memory across turns) ──
        $shown_product_ids = SellAI_Session::get_shown_products( $session_id );

        // ── Session price filter (persists across turns, set by GPT from previous reply) ──
        $session_price  = SellAI_Session::get_price_filter( $session_id );
        // ── Session sort + intent (set by GPT, used to enrich RAG query universally) ──
        $session_sort   = SellAI_Session::get_sort( $session_id );
        $session_intent = SellAI_Session::get_intent( $session_id );

        // ── Early price constraint detection (language-agnostic, v3.0.0) ──────────────────
        // Detect BEFORE the system prompt build so the price filter is applied THIS turn,
        // not delayed until after the AI emits a PRICE_FILTER directive (which would apply
        // it only on the NEXT turn).  Uses structural number+currency patterns only —
        // no language-specific keywords — so it works for all locales.
        // Analyze current message ONCE here — reused by price constraint detection,
        // topic-change reset, and context enrichment below.  Avoids triple analysis.
        $is_price_constraint_turn = false;
        $_cur_analysis = class_exists( 'SellAI_Query_Analyzer' )
            ? SellAI_Query_Analyzer::analyze( $user_message )
            : null;

        // Price constraint: message is a budget refinement on a previous search.
        // Condition: has structural price (number+currency) + no new product tokens.
        // Context: either products were shown OR there's already a prior exchange.
        $has_prior_context = ! empty( $shown_product_ids ) || count( $history ) >= 3;
        if ( $_cur_analysis && $has_prior_context ) {
            if ( SellAI_Query_Analyzer::is_price_constraint_message( $user_message, $_cur_analysis, $shown_product_ids ?: [ 'ctx' ] ) ) {
                $session_price            = [ 'min' => $_cur_analysis['price_min'], 'max' => $_cur_analysis['price_max'] ];
                $is_price_constraint_turn = true;
                SellAI_Session::save_price_filter( $session_id, $_cur_analysis['price_min'], $_cur_analysis['price_max'] );
            }
        }

        // ── Topic-change context reset ──────────────────────────────────────────────
        // When the user switches to a completely different product category, stale
        // price/sort/intent filters from the previous topic must be cleared so they
        // don't contaminate the new search.
        //
        // Trigger: detected category is non-empty AND different from the session's
        // last-known category.  Never fires during price_constraint turns.
        if ( $_cur_analysis && ! $is_price_constraint_turn ) {
            $_new_cat  = $_cur_analysis['category_slug'] ?? '';
            $_last_cat = SellAI_Session::get_last_category( $session_id );
            $has_new_intent_flag = class_exists( 'SellAI_Query_Analyzer' )
                && SellAI_Query_Analyzer::has_intent_prefix( $user_message );
            $is_topic_change = (
                ( $_new_cat && $_last_cat && $_new_cat !== $_last_cat )
                || ( $has_new_intent_flag && $_new_cat && $_new_cat !== $_last_cat )
            );
            if ( $is_topic_change ) {
                SellAI_Session::clear_price_filter( $session_id );
                SellAI_Session::clear_sort( $session_id );
                SellAI_Session::clear_intent( $session_id );
                SellAI_Session::clear_shown_products( $session_id );
                $session_price     = [ 'min' => null, 'max' => null ];
                $session_sort      = '';
                $session_intent    = '';
                $shown_product_ids = [];
            }
            if ( $_new_cat ) {
                SellAI_Session::save_last_category( $session_id, $_new_cat );
            }
            unset( $_new_cat, $_last_cat, $has_new_intent_flag, $is_topic_change );
        }

        // ── Enrich follow-up queries with context from previous turns (language-neutral) ──
        // Uses INTENT tag set by GPT in previous turn — works for any language.
        // Messages with intent prefixes (e.g. "szukam", "looking for") are NEW searches — never followup.
        $rag_query      = $user_message;
        $has_new_intent = SellAI_Query_Analyzer::has_intent_prefix( $user_message );
        // Follow-up = AI explicitly tagged previous response as followup,
        // OR user message contains follow-up pronouns ("ten", "to", "these", etc.).
        // REMOVED: mb_strlen < 40 — single-word product names are new searches, not follow-ups.
        $is_followup    = ! $has_new_intent
                          && ( ( $session_intent === 'followup' )
                               || self::has_followup_pronoun( $user_message ) );
        // Additional follow-up case: short answer to a question the AI just asked.
        // When the previous assistant message contained '?' (AI asked a qualifying question)
        // and the current message is short (≤50 chars), treat it as an answer → enrich with context.
        if ( ! $is_followup && ! $has_new_intent && mb_strlen( trim( $user_message ) ) <= 50 ) {
            foreach ( array_reverse( $history ) as $_hmsg ) {
                if ( ( $_hmsg['role'] ?? '' ) === 'assistant' ) {
                    if ( str_contains( $_hmsg['content'] ?? '', '?' ) ) {
                        $is_followup = true;
                    }
                    break;
                }
            }
        }
        // Do NOT enrich if the current message looks like a catalog/SKU code lookup
        // (e.g. "194690 i 194819") — appending previous context would pollute the
        // SKU search with unrelated tokens (e.g. "100" → LIKE %100% on SKU field).
        $looks_like_sku_query = (bool) preg_match( '/\b[A-Z0-9]{4,}\b/i', $user_message )
                                && ! preg_match( '/[a-ząćęłńóśźż]{4,}/iu', $user_message );
        if ( $is_followup && ! $looks_like_sku_query && count( $history ) > 1 ) {
            // Find previous user query (skip current) — use ONLY the user's own search terms,
            // not assistant response, to avoid diluting the RAG query with irrelevant text.
            $prev_user   = '';
            $hist_rev    = array_reverse( $history );
            $skipped_cur = false;
            foreach ( $hist_rev as $msg ) {
                if ( ( $msg['role'] ?? '' ) === 'user' ) {
                    if ( ! $skipped_cur ) { $skipped_cur = true; continue; }
                    $prev_user = mb_substr( (string) $msg['content'], 0, 150 );
                    break;
                }
            }
            if ( $prev_user ) {
                // Strip intent prefixes from previous query so we get clean keywords
                $prev_keywords = SellAI_Query_Analyzer::normalize( $prev_user );
                $rag_query = trim( $prev_keywords . ' ' . $user_message );
                $rag_query = mb_substr( $rag_query, 0, 300 );
            }
        }

        // ── PHP intent pre-detection (buy / compare / explore) ──
        $php_intent = self::detect_php_intent( $user_message );

        // ── Build system prompt ──
        // v2.22.0 — start debug capture before pipeline runs
        $debug_session_id = SellAI_Session::get_session_id();
        if ( class_exists( 'SellAI_Search_Debugger' ) && SellAI_Search_Debugger::is_active() ) {
            SellAI_Search_Debugger::start( $debug_session_id, $rag_query ?: $user_message );
        }

        $system = $compare_ids ? SellAI_Conversations::build_compare_prompt( $compare_ids, $user_message ) : '';
        if ( $system === '' ) {
            // Not a comparison, or fewer than two comparable (public) products.
            $compare_ids = [];
            $system      = SellAI_Product_Context::build_system_prompt( $current_product_id, $rag_query, $shown_product_ids, $session_price, $session_sort, $has_image, $session_id );
        }
        // Inject cart context + history context
        $system = SellAI_Conversations::get_cart_context_text()
                . SellAI_Conversations::get_history_context_text( get_current_user_id() )
                . $system;

        // ── Response Strategy injection ──
        // Appended at the END so the AI sees it right before generating (more effective than prepend).
        if ( ! $compare_ids && class_exists( 'SellAI_Conversation_Intent' ) && class_exists( 'SellAI_Response_Strategy' ) ) {
            $catalog_ids   = SellAI_Product_Context::get_last_catalog_ids();
            $product_count = count( $catalog_ids );
            $is_approx     = SellAI_Product_Context::is_approximate();
            $oos_match_ids = SellAI_Product_Context::get_oos_exact_match_ids();
            $pre_analysis  = SellAI_Query_Analyzer::analyze( $user_message );
            $conv_intent   = SellAI_Conversation_Intent::classify(
                $user_message,
                $pre_analysis,
                $product_count,
                $is_approx,
                ! empty( $shown_product_ids ) // 5th arg: has previously shown products
            );
            $system       .= "\n\n" . SellAI_Response_Strategy::get_prompt_injection( $conv_intent, $product_count, $oos_match_ids );
        }

        // Inject PHP-detected intent signal into system prompt
        $system .= "\n\n## CUSTOMER INTENT SIGNAL (PHP-detected)\nDetected intent: {$php_intent}. Tailor your response accordingly — buy=guide directly to purchase decision, compare=analytical comparison, explore=discovery mode.";

        // Strip generic "Oto produkty..." openings from history — prevents the AI from
        // treating previous bad phrases as few-shot templates for the current response.
        $history = self::strip_generic_opener( $history );

        $result = SellAI_OpenAI::chat( $history, $system );

        if ( $result['error'] ) {
            SellAI_OpenAI::log_api_error( $result['error'] );
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'error_generic' ) ] );
        }

        $raw_reply = $result['content'];
        $tokens    = $result['tokens'];

        // Purchase stage + quick replies (only while an add-on enables them)
        $signals = self::reply_signals( $session_id, $raw_reply, ! empty( $compare_ids ) );

        // ── Enforcement layer: auto-append missing social proof / cart ref / CTA ──
        // (not to a clarifying question — see is_clarifying_question())
        $enforce_catalog_ids  = SellAI_Product_Context::get_last_catalog_ids();
        $enforce_cart_nonempty = ( ! is_null( WC()->cart ) && ! WC()->cart->is_empty() );
        $enforcement_text     = self::is_clarifying_question( $signals ) ? '' : self::enforce_response_quality( $raw_reply, $enforce_catalog_ids, $enforce_cart_nonempty, $php_intent );
        if ( $enforcement_text ) {
            $raw_reply .= $enforcement_text;
        }

        // Extract PRICE_FILTER from GPT response and persist to session
        $price_filter = SellAI_Product_Context::extract_price_filter( $raw_reply );
        if ( $price_filter['found'] ) {
            if ( $price_filter['clear'] ) {
                SellAI_Session::clear_price_filter( $session_id );
            } else {
                SellAI_Session::save_price_filter( $session_id, $price_filter['min'], $price_filter['max'] );
            }
        }

        // Extract SORT directive from GPT response and persist to session
        $sort_tag = SellAI_Product_Context::extract_sort( $raw_reply );
        if ( $sort_tag['found'] ) {
            if ( $sort_tag['value'] === 'clear' ) {
                SellAI_Session::clear_sort( $session_id );
            } else {
                SellAI_Session::save_sort( $session_id, $sort_tag['value'] );
            }
        }

        // Extract INTENT directive from GPT response and persist to session
        $intent_tag = SellAI_Product_Context::extract_intent( $raw_reply );
        if ( $intent_tag['found'] ) {
            SellAI_Session::save_intent( $session_id, $intent_tag['value'] );
        }

        // Extract cart actions before cleaning
        $cart_product_ids     = [];
        $wishlist_product_ids = [];
        $set_qty              = SellAI_Product_Context::extract_set_qty( $raw_reply );
        if ( SellAI_Options::get( 'enable_cart_add', 1 ) ) {
            $cart_product_ids = SellAI_Product_Context::extract_cart_actions( $raw_reply );
        }
        $wishlist_product_ids = SellAI_Product_Context::extract_wishlist_actions( $raw_reply );

        $clean_reply = SellAI_Product_Context::clean_message( $raw_reply );

        // Fallback if AI response was only directives (empty after cleaning)
        if ( empty( trim( $clean_reply ) ) ) {
            $clean_reply = SellAI_I18n::get( 'results_fallback' );
        }

        SellAI_Session::append( $session_id, 'user',      $user_message );
        SellAI_Session::append( $session_id, 'assistant', $raw_reply );  // store raw for compare detection

        // Log to DB
        SellAI_Session::log_to_db( $session_id, 'user',      $user_message, 0 );
        $log_id = SellAI_Session::log_to_db( $session_id, 'assistant', $clean_reply, $tokens );

        // Build product cards if needed
        $product_cards = [];
        $all_shown_ids = [];
        $recs          = SellAI_Product_Context::extract_product_recommendations( $raw_reply );

        // ── FALLBACK: If GPT didn't output PRODUCT:[ID:xxx] tags but catalog had products,
        // automatically generate cards from catalog products. This prevents "empty cards"
        // when GPT writes natural text instead of the required directive format.
        // SKIP fallback when: intent is faq, passive sales mode, or no catalog was loaded.
        // Also skipped for a clarifying question with quick replies (guided selling).
        $is_faq_intent    = ( $intent_tag['found'] && $intent_tag['value'] === 'faq' );
        $is_passive_mode  = ( SellAI_Options::get( 'sales_mode', 'active' ) === 'passive' );
        if ( empty( $recs ) && ! $is_faq_intent && ! $is_passive_mode && empty( $signals['quick_replies'] ) ) {
            $catalog_ids = SellAI_Product_Context::get_last_catalog_ids();
            // Exclude previously shown products — only show new results
            $new_catalog_ids = array_values( array_diff( $catalog_ids, array_map( 'intval', $shown_product_ids ) ) );
            // Limit to first 6 products from catalog
            $fallback_ids = array_slice( $new_catalog_ids, 0, 6 );
            foreach ( $fallback_ids as $pid ) {
                $recs[] = [ 'id' => (int) $pid, 'reason' => '', 'qty' => 1 ];
            }
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ! empty( $fallback_ids ) ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only, guarded by WP_DEBUG.
                error_log( '[SellAI] FALLBACK: GPT did not output PRODUCT tags — using catalog IDs: ' . implode( ', ', $fallback_ids ) );
            }
        }

        if ( SellAI_Options::get( 'show_product_cards', 1 ) ) {
            $seen_ids = [];
            foreach ( $recs as $rec ) {
                $pid = $rec['id'];
                if ( in_array( $pid, $seen_ids, true ) ) continue;
                $seen_ids[] = $pid;
                $card = SellAI_Product_Context::get_product_card_data( $pid );
                if ( $card ) {
                    $card['reason']   = $rec['reason'];
                    $card['qty']      = $rec['qty'] ?? 1;
                    $card['compare']  = in_array( $pid, $compare_ids, true );
                    $product_cards[]  = $card;
                    $all_shown_ids[]  = $pid;
                }
            }
            // Also add cards for cart actions
            foreach ( $cart_product_ids as $item ) {
                $pid = $item['id'];
                if ( in_array( $pid, $seen_ids, true ) ) continue;
                $seen_ids[] = $pid;
                $card = SellAI_Product_Context::get_product_card_data( $pid );
                if ( $card ) { $card['reason'] = ''; $product_cards[] = $card; $all_shown_ids[] = $pid; }
            }
            // Add cards for wishlist actions
            foreach ( $wishlist_product_ids as $pid ) {
                if ( in_array( $pid, $seen_ids, true ) ) continue;
                $seen_ids[] = $pid;
                $card = SellAI_Product_Context::get_product_card_data( $pid );
                if ( $card ) { $card['reason'] = ''; $product_cards[] = $card; $all_shown_ids[] = $pid; }
            }
            // Apply max_product_cards cap — lowered by a persona with a hard cap
            // (e.g. 'sales' → 1 card), except for comparison requests.
            $max_cards = empty( $compare_ids )
                ? SellAI_Product_Context::product_card_limit( 'response', [ 'session_id' => $session_id, 'product_id' => $current_product_id ] )
                : (int) SellAI_Options::get( 'max_product_cards', 6 );
            if ( $max_cards > 0 && count( $product_cards ) > $max_cards ) {
                $product_cards = array_slice( $product_cards, 0, $max_cards );
                $all_shown_ids = array_slice( $all_shown_ids, 0, $max_cards );
            }
        }

        // ── Track interest + save shown products to session ──
        if ( $all_shown_ids ) {
            SellAI_Conversations::track_products( $session_id, $all_shown_ids, 'viewed' );
            SellAI_Session::save_shown_products( $session_id, $all_shown_ids );
        }
        foreach ( $cart_product_ids as $item ) {
            SellAI_Conversations::track_products( $session_id, [ $item['id'] ], 'cart' );
        }
        foreach ( $wishlist_product_ids as $pid ) {
            SellAI_Conversations::track_products( $session_id, [ $pid ], 'wishlist' );
        }
        SellAI_Conversations::upsert_conversation( $session_id, $all_shown_ids, 1 );
        self::record_reply_signals( $session_id, $signals );
        SellAI_Conversations::set_page_url( $session_id, self::request_page_url() );

        $wants_lead_capture = self::wants_lead_capture( $raw_reply, $is_first_answer );
        if ( $wants_lead_capture ) {
            // The customer was offered the contact form ("missed contact" until an enquiry is sent).
            SellAI_Conversations::mark_lead( $session_id, 1 );
        }

        // v2.22.0 — include debug report in response for admin users
        $debug_report = null;
        if ( class_exists( 'SellAI_Search_Debugger' )
             && SellAI_Search_Debugger::is_active()
             && sellai_can_manage() ) {
            $debug_report = SellAI_Search_Debugger::get_session_report( $debug_session_id ?? '' );
            if ( $debug_report ) {
                $debug_report = SellAI_Search_Debugger::format_report_for_admin( $debug_report );
            }
        }

        $response = [
            'message'             => $clean_reply,
            'product_cards'       => $product_cards,
            'total_found'         => count( $recs ?? [] ),
            'cart_product_ids'    => $cart_product_ids,
            'wishlist_product_ids'=> $wishlist_product_ids,
            'set_qty'             => $set_qty,
            'tokens'              => $tokens,
            'lead_capture'        => $wants_lead_capture,
            'debug'               => $debug_report, // null for non-admins
        ];
        if ( $signals['quick_replies'] ) {
            $response['quick_replies'] = $signals['quick_replies']; // plain text, validated
        } elseif ( $signals['follow_ups'] ) {
            $response['follow_ups'] = $signals['follow_ups']; // plain text, validated (2.1)
        }
        if ( $log_id ) {
            $response['log_id'] = $log_id; // answer feedback (2.1)
        }
        wp_send_json_success( $response );
    }

    /**
     * Streaming endpoint — outputs SSE text chunks then a final metadata chunk.
     * Fully equivalent to handle_chat but uses SSE instead of JSON response.
     */
    public static function handle_chat_stream() {
        // 2.0: a PHP fatal error used to leave the chat waiting forever (the
        // page got an error text instead of a stream event). Send an error
        // event instead and keep the error for the admin panel.
        register_shutdown_function( [ __CLASS__, 'stream_fatal_guard' ] );

        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'sellai_nonce' ) ) {
            http_response_code( 403 );
            echo 'data: ' . wp_json_encode( [ 'error' => 'Nonce failed.' ] ) . "\n\n";
            exit;
        }

        // Resolve (and if needed set) the session cookie before any output is sent.
        $session_id = SellAI_Session::get_session_id();

        $user_message       = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
        $current_product_id = intval( $_POST['product_id'] ?? 0 );

        $request_error = self::check_chat_request( $user_message );
        if ( $request_error ) {
            self::sse_error_exit( $request_error['message'] );
        }

        // Add-on reply (e.g. Pro order status) — before the FAQ and OpenAI.
        $direct = self::pre_chat_reply( $session_id, $user_message, $current_product_id );
        if ( $direct !== null ) {
            if ( ! headers_sent() ) {
                header( 'Content-Type: text/event-stream; charset=utf-8' );
                header( 'Cache-Control: no-cache' );
            }
            $done = [ 'done' => true, 'product_cards' => [], 'cart_ids' => [], 'wishlist_ids' => [], 'lead_capture' => false, 'is_comparison' => false ];
            if ( $direct['quick_replies'] ) {
                $done['quick_replies'] = $direct['quick_replies'];
            }
            if ( $direct['form'] ) {
                $done['form'] = $direct['form'];
            }
            echo 'data: ' . wp_json_encode( [ 'text' => $direct['message'] ] ) . "\n\n";
            echo 'data: ' . wp_json_encode( $done ) . "\n\n";
            flush();
            exit;
        }

        // 2.0: a phone number or e-mail address is not sent to OpenAI (as in Sell.AI Services).
        $contact = SellAI_Leads::contact_in_message( $session_id, $user_message, self::request_page_url() );
        if ( $contact !== null ) {
            if ( ! headers_sent() ) {
                header( 'Content-Type: text/event-stream; charset=utf-8' );
                header( 'Cache-Control: no-cache' );
            }
            echo 'data: ' . wp_json_encode( [ 'done' => true, 'product_cards' => [], 'cart_ids' => [], 'wishlist_ids' => [], 'lead_capture' => false, 'is_comparison' => false, 'contact' => $contact ] ) . "\n\n";
            flush();
            exit;
        }

        // FAQ auto-reply check (before SSE headers so we can output a single event and exit)
        $faq_answer = self::check_faq( $user_message );
        if ( $faq_answer !== null ) {
            if ( ! headers_sent() ) {
                header( 'Content-Type: text/event-stream; charset=utf-8' );
                header( 'Cache-Control: no-cache' );
            }
            if ( SellAI_Options::get( 'enable_logging', 1 ) ) {
                global $wpdb;
                $table = $wpdb->prefix . 'sellai_chat_logs';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- inserting into plugin-owned sellai_chat_logs table; no caching needed for write ops.
                $wpdb->insert( $table, [ 'session_id' => $session_id, 'user_id' => get_current_user_id(), 'role' => 'user', 'message' => $user_message, 'tokens_used' => 0, 'created_at' => current_time( 'mysql' ) ] );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- same table, assistant log entry.
                $wpdb->insert( $table, [ 'session_id' => $session_id, 'user_id' => 0, 'role' => 'assistant', 'message' => $faq_answer, 'tokens_used' => 0, 'created_at' => current_time( 'mysql' ) ] );
            }
            echo 'data: ' . wp_json_encode( [ 'text' => $faq_answer ] ) . "\n\n";
            echo 'data: ' . wp_json_encode( [ 'done' => true, 'product_cards' => [], 'cart_ids' => [], 'wishlist_ids' => [], 'lead_capture' => false, 'is_comparison' => false, 'faq_match' => true ] ) . "\n\n";
            flush();
            exit;
        }

        if ( self::daily_limit_reached() ) {
            self::sse_error_exit( SellAI_I18n::get( 'service_unavailable' ) );
        }

        // SSE headers — must come before any output
        if ( ! headers_sent() ) {
            header( 'Content-Type: text/event-stream; charset=utf-8' );
            header( 'Cache-Control: no-cache' );
            header( 'X-Accel-Buffering: no' ); // nginx: disable proxy buffering
        }

        // Heartbeat: immediately flush an SSE comment so the browser's Fetch reader
        // unblocks right away instead of waiting for the first OpenAI token.
        // This also keeps load-balancers / proxies from timing out during cold starts.
        echo ": heartbeat\n\n";
        if ( ob_get_level() ) ob_flush();
        flush();

        // Respect force_session (page chat history switching)
        // Security: only allow if it's the user's own current session OR admin
        $force_session = sanitize_text_field( wp_unslash( $_POST['force_session'] ?? '' ) );
        if ( $force_session && preg_match( '/^[0-9a-f-]{36}$/', $force_session ) ) {
            if ( sellai_can_manage() || SellAI_Session::get_session_id() === $force_session ) {
                $session_id = $force_session;
            }
        }

        $history   = SellAI_Session::get_history( $session_id );
        $history[] = [ 'role' => 'user', 'content' => $user_message ];
        $is_first_answer = count( $history ) === 1;

        // Comparison detection
        $compare_ids = SellAI_Conversations::detect_comparison_intent( $user_message, $history );

        // Session state (price filter, sort, intent, shown products)
        $shown_product_ids = SellAI_Session::get_shown_products( $session_id );
        $session_price     = SellAI_Session::get_price_filter( $session_id );
        $session_sort      = SellAI_Session::get_sort( $session_id );
        $session_intent    = SellAI_Session::get_intent( $session_id );

        // Analyze current message once — reused by price constraint, topic reset, enrichment.
        $is_price_constraint_turn = false;
        $_cur_analysis = class_exists( 'SellAI_Query_Analyzer' )
            ? SellAI_Query_Analyzer::analyze( $user_message )
            : null;

        $has_prior_context = ! empty( $shown_product_ids ) || count( $history ) >= 3;
        if ( $_cur_analysis && $has_prior_context ) {
            if ( SellAI_Query_Analyzer::is_price_constraint_message( $user_message, $_cur_analysis, $shown_product_ids ?: [ 'ctx' ] ) ) {
                $session_price            = [ 'min' => $_cur_analysis['price_min'], 'max' => $_cur_analysis['price_max'] ];
                $is_price_constraint_turn = true;
                SellAI_Session::save_price_filter( $session_id, $_cur_analysis['price_min'], $_cur_analysis['price_max'] );
            }
        }

        // ── Topic-change context reset ──────────────────────────────────────────────
        if ( $_cur_analysis && ! $is_price_constraint_turn ) {
            $_new_cat  = $_cur_analysis['category_slug'] ?? '';
            $_last_cat = SellAI_Session::get_last_category( $session_id );
            $has_new_intent_flag = class_exists( 'SellAI_Query_Analyzer' )
                && SellAI_Query_Analyzer::has_intent_prefix( $user_message );
            $is_topic_change = (
                ( $_new_cat && $_last_cat && $_new_cat !== $_last_cat )
                || ( $has_new_intent_flag && $_new_cat && $_new_cat !== $_last_cat )
            );
            if ( $is_topic_change ) {
                SellAI_Session::clear_price_filter( $session_id );
                SellAI_Session::clear_sort( $session_id );
                SellAI_Session::clear_intent( $session_id );
                SellAI_Session::clear_shown_products( $session_id );
                $session_price     = [ 'min' => null, 'max' => null ];
                $session_sort      = '';
                $session_intent    = '';
                $shown_product_ids = [];
            }
            if ( $_new_cat ) {
                SellAI_Session::save_last_category( $session_id, $_new_cat );
            }
            unset( $_new_cat, $_last_cat, $has_new_intent_flag, $is_topic_change );
        }

        // Follow-up enrichment (language-neutral, same logic as handle_chat)
        // Messages with intent prefixes (e.g. "szukam", "looking for") are NEW searches — never followup.
        $rag_query      = $user_message;
        $has_new_intent = SellAI_Query_Analyzer::has_intent_prefix( $user_message );
        // Follow-up = AI explicitly tagged previous response as followup,
        // OR user message contains follow-up pronouns ("ten", "to", "these", etc.).
        // REMOVED: mb_strlen < 40 — single-word product names are new searches, not follow-ups.
        $is_followup    = ! $has_new_intent
                          && ( ( $session_intent === 'followup' )
                               || self::has_followup_pronoun( $user_message ) );
        // Additional follow-up case: short answer to a question the AI just asked.
        if ( ! $is_followup && ! $has_new_intent && mb_strlen( trim( $user_message ) ) <= 50 ) {
            foreach ( array_reverse( $history ) as $_hmsg ) {
                if ( ( $_hmsg['role'] ?? '' ) === 'assistant' ) {
                    if ( str_contains( $_hmsg['content'] ?? '', '?' ) ) {
                        $is_followup = true;
                    }
                    break;
                }
            }
        }
        $looks_like_sku_query = (bool) preg_match( '/\b[A-Z0-9]{4,}\b/i', $user_message )
                                && ! preg_match( '/[a-ząćęłńóśźż]{4,}/iu', $user_message );
        if ( $is_followup && ! $looks_like_sku_query && count( $history ) > 1 ) {
            $prev_user   = '';
            $hist_rev    = array_reverse( $history );
            $skipped_cur = false;
            foreach ( $hist_rev as $msg ) {
                if ( ( $msg['role'] ?? '' ) === 'user' ) {
                    if ( ! $skipped_cur ) { $skipped_cur = true; continue; }
                    $prev_user = mb_substr( (string) $msg['content'], 0, 150 );
                    break;
                }
            }
            if ( $prev_user ) {
                $prev_keywords = SellAI_Query_Analyzer::normalize( $prev_user );
                $rag_query = trim( $prev_keywords . ' ' . $user_message );
                $rag_query = mb_substr( $rag_query, 0, 300 );
            }
        }

        // ── PHP intent pre-detection (buy / compare / explore) ──
        $php_intent = self::detect_php_intent( $user_message );

        // v2.22.0 — start debug capture before pipeline runs
        if ( class_exists( 'SellAI_Search_Debugger' ) && SellAI_Search_Debugger::is_active() ) {
            SellAI_Search_Debugger::start( $session_id, $rag_query ?: $user_message );
        }

        // Build system prompt (streaming handler has no file attachments → $has_image = false)
        $system = $compare_ids ? SellAI_Conversations::build_compare_prompt( $compare_ids, $user_message ) : '';
        if ( $system === '' ) {
            // Not a comparison, or fewer than two comparable (public) products.
            $compare_ids = [];
            $system      = SellAI_Product_Context::build_system_prompt( $current_product_id, $rag_query, $shown_product_ids, $session_price, $session_sort, false, $session_id );
        }
        $system = SellAI_Conversations::get_cart_context_text()
                . SellAI_Conversations::get_history_context_text( get_current_user_id() )
                . $system;

        // ── Response Strategy injection ──
        // Appended at the END so the AI sees it right before generating (more effective than prepend).
        if ( ! $compare_ids && class_exists( 'SellAI_Conversation_Intent' ) && class_exists( 'SellAI_Response_Strategy' ) ) {
            $catalog_ids   = SellAI_Product_Context::get_last_catalog_ids();
            $product_count = count( $catalog_ids );
            $is_approx     = SellAI_Product_Context::is_approximate();
            $oos_match_ids = SellAI_Product_Context::get_oos_exact_match_ids();
            $pre_analysis  = SellAI_Query_Analyzer::analyze( $user_message );
            $conv_intent   = SellAI_Conversation_Intent::classify(
                $user_message,
                $pre_analysis,
                $product_count,
                $is_approx,
                ! empty( $shown_product_ids ) // 5th arg: has previously shown products
            );
            $system       .= "\n\n" . SellAI_Response_Strategy::get_prompt_injection( $conv_intent, $product_count, $oos_match_ids );
        }

        // Inject PHP-detected intent signal into system prompt
        $system .= "\n\n## CUSTOMER INTENT SIGNAL (PHP-detected)\nDetected intent: {$php_intent}. Tailor your response accordingly — buy=guide directly to purchase decision, compare=analytical comparison, explore=discovery mode.";

        // Strip generic "Oto produkty..." openings from history — prevents the AI from
        // treating previous bad phrases as few-shot templates for the current response.
        $history = self::strip_generic_opener( $history );

        // ── Stream to browser — chunks arrive in real time ──
        $result      = SellAI_OpenAI::chat_stream( $history, $system );
        if ( $result['error'] ) {
            exit; // chat_stream() has already sent a generic SSE error to the visitor.
        }
        $raw_reply   = $result['content'];
        $tokens      = $result['tokens'];
        $clean_reply = SellAI_Product_Context::clean_message( $raw_reply );

        // Fallback if AI response was only directives (empty after cleaning)
        if ( empty( trim( $clean_reply ) ) ) {
            $clean_reply = SellAI_I18n::get( 'results_fallback' );
            // Send fallback text as a final SSE chunk so the bubble isn't empty
            echo 'data: ' . wp_json_encode( [ 'text' => $clean_reply ] ) . "\n\n";
            if ( ob_get_level() ) ob_flush(); flush();
        }

        // Purchase stage + quick replies (only while an add-on enables them)
        $signals = self::reply_signals( $session_id, $raw_reply, ! empty( $compare_ids ) );

        // ── Enforcement layer: auto-append missing social proof / cart ref / CTA ──
        // (not to a clarifying question — see is_clarifying_question())
        $enforce_catalog_ids   = SellAI_Product_Context::get_last_catalog_ids();
        $enforce_cart_nonempty = ( ! is_null( WC()->cart ) && ! WC()->cart->is_empty() );
        $enforcement_text      = self::is_clarifying_question( $signals ) ? '' : self::enforce_response_quality( $raw_reply, $enforce_catalog_ids, $enforce_cart_nonempty, $php_intent );
        if ( $enforcement_text ) {
            $raw_reply   .= $enforcement_text;
            $clean_reply .= $enforcement_text;
            // Send as extra SSE chunk so streaming users see it immediately
            echo 'data: ' . wp_json_encode( [ 'text' => $enforcement_text ] ) . "\n\n";
            if ( ob_get_level() ) ob_flush(); flush();
        }

        // Extract signal tags and persist to session
        $price_filter = SellAI_Product_Context::extract_price_filter( $raw_reply );
        if ( $price_filter['found'] ) {
            $price_filter['clear']
                ? SellAI_Session::clear_price_filter( $session_id )
                : SellAI_Session::save_price_filter( $session_id, $price_filter['min'], $price_filter['max'] );
        }
        $sort_tag = SellAI_Product_Context::extract_sort( $raw_reply );
        if ( $sort_tag['found'] ) {
            $sort_tag['value'] === 'clear'
                ? SellAI_Session::clear_sort( $session_id )
                : SellAI_Session::save_sort( $session_id, $sort_tag['value'] );
        }
        $intent_tag = SellAI_Product_Context::extract_intent( $raw_reply );
        if ( $intent_tag['found'] ) {
            SellAI_Session::save_intent( $session_id, $intent_tag['value'] );
        }

        // Persist session
        SellAI_Session::append( $session_id, 'user',      $user_message );
        SellAI_Session::append( $session_id, 'assistant', $raw_reply );
        SellAI_Session::log_to_db( $session_id, 'user',      $user_message, 0 );
        $log_id = SellAI_Session::log_to_db( $session_id, 'assistant', $clean_reply, $tokens );

        // Build product cards
        $product_cards        = [];
        $all_shown_ids        = [];
        $cart_product_ids     = SellAI_Options::get( 'enable_cart_add', 1 )
                                ? SellAI_Product_Context::extract_cart_actions( $raw_reply )
                                : [];
        $wishlist_product_ids = SellAI_Product_Context::extract_wishlist_actions( $raw_reply );
        $recs                 = SellAI_Product_Context::extract_product_recommendations( $raw_reply );

        // ── FALLBACK: If GPT didn't output PRODUCT:[ID:xxx] tags but catalog had products,
        // automatically generate cards from catalog products.
        // SKIP fallback when: intent is faq, passive sales mode, or no catalog was loaded.
        // Also skipped for a clarifying question with quick replies (guided selling).
        $is_faq_intent   = ( $intent_tag['found'] && $intent_tag['value'] === 'faq' );
        $is_passive_mode = ( SellAI_Options::get( 'sales_mode', 'active' ) === 'passive' );
        if ( empty( $recs ) && ! $is_faq_intent && ! $is_passive_mode && empty( $signals['quick_replies'] ) ) {
            $catalog_ids = SellAI_Product_Context::get_last_catalog_ids();
            $new_catalog_ids = array_values( array_diff( $catalog_ids, array_map( 'intval', $shown_product_ids ) ) );
            $fallback_ids = array_slice( $new_catalog_ids, 0, 6 );
            foreach ( $fallback_ids as $pid ) {
                $recs[] = [ 'id' => (int) $pid, 'reason' => '', 'qty' => 1 ];
            }
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ! empty( $fallback_ids ) ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only, guarded by WP_DEBUG.
                error_log( '[SellAI] STREAM FALLBACK: GPT did not output PRODUCT tags — using catalog IDs: ' . implode( ', ', $fallback_ids ) );
            }
        }

        if ( SellAI_Options::get( 'show_product_cards', 1 ) ) {
            $seen_ids = [];
            foreach ( $recs as $rec ) {
                $pid = $rec['id'];
                if ( in_array( $pid, $seen_ids, true ) ) continue;
                $seen_ids[] = $pid;
                $card = SellAI_Product_Context::get_product_card_data( $pid );
                if ( $card ) {
                    $card['reason']  = $rec['reason'];
                    $card['qty']     = $rec['qty'] ?? 1;
                    $card['compare'] = in_array( $pid, $compare_ids, true );
                    $product_cards[] = $card;
                    $all_shown_ids[] = $pid;
                }
            }
            foreach ( $cart_product_ids as $item ) {
                $pid = $item['id'];
                if ( in_array( $pid, $seen_ids, true ) ) continue;
                $seen_ids[] = $pid;
                $card = SellAI_Product_Context::get_product_card_data( $pid );
                if ( $card ) { $card['reason'] = ''; $card['qty'] = $item['qty'] ?? 1; $product_cards[] = $card; $all_shown_ids[] = $pid; }
            }
            foreach ( $wishlist_product_ids as $pid ) {
                if ( in_array( $pid, $seen_ids, true ) ) continue;
                $seen_ids[] = $pid;
                $card = SellAI_Product_Context::get_product_card_data( $pid );
                if ( $card ) { $card['reason'] = ''; $card['qty'] = 1; $product_cards[] = $card; $all_shown_ids[] = $pid; }
            }
            // Apply max_product_cards cap — lowered by a persona with a hard cap
            // (e.g. 'sales' → 1 card), except for comparison requests.
            $max_cards = empty( $compare_ids )
                ? SellAI_Product_Context::product_card_limit( 'response', [ 'session_id' => $session_id, 'product_id' => $current_product_id ] )
                : (int) SellAI_Options::get( 'max_product_cards', 6 );
            if ( $max_cards > 0 && count( $product_cards ) > $max_cards ) {
                $product_cards = array_slice( $product_cards, 0, $max_cards );
                $all_shown_ids = array_slice( $all_shown_ids, 0, $max_cards );
            }
        }

        // Track interest + shown products
        if ( $all_shown_ids ) {
            SellAI_Conversations::track_products( $session_id, $all_shown_ids, 'viewed' );
            SellAI_Session::save_shown_products( $session_id, array_merge( $shown_product_ids, $all_shown_ids ) );
        }
        foreach ( $cart_product_ids as $item ) SellAI_Conversations::track_products( $session_id, [ $item['id'] ], 'cart' );
        foreach ( $wishlist_product_ids as $pid ) SellAI_Conversations::track_products( $session_id, [ $pid ], 'wishlist' );
        SellAI_Conversations::upsert_conversation( $session_id, $all_shown_ids, 1 );
        self::record_reply_signals( $session_id, $signals );
        SellAI_Conversations::set_page_url( $session_id, self::request_page_url() );

        $wants_lead_capture = self::wants_lead_capture( $raw_reply, $is_first_answer );
        if ( $wants_lead_capture ) {
            // The customer was offered the contact form ("missed contact" until an enquiry is sent).
            SellAI_Conversations::mark_lead( $session_id, 1 );
        }

        // v2.22.0 — include debug report for admin users
        $stream_debug = null;
        if ( class_exists( 'SellAI_Search_Debugger' )
             && SellAI_Search_Debugger::is_active()
             && sellai_can_manage() ) {
            $stream_debug_report = SellAI_Search_Debugger::get_session_report( $session_id );
            if ( $stream_debug_report ) {
                $stream_debug = SellAI_Search_Debugger::format_report_for_admin( $stream_debug_report );
            }
        }

        // Final metadata chunk — JS uses this to render cards, handle directives
        $final = [
            'done'          => true,
            'product_cards' => $product_cards,
            'total_found'   => count( $recs ?? [] ),
            'cart_ids'      => $cart_product_ids,
            'wishlist_ids'  => $wishlist_product_ids,
            'lead_capture'  => $wants_lead_capture,
            'is_comparison' => ! empty( $compare_ids ),
            'debug'         => $stream_debug, // null for non-admins
        ];
        if ( $signals['quick_replies'] ) {
            $final['quick_replies'] = $signals['quick_replies']; // plain text, validated
        } elseif ( $signals['follow_ups'] ) {
            $final['follow_ups'] = $signals['follow_ups']; // plain text, validated (2.1)
        }
        if ( $log_id ) {
            $final['log_id'] = $log_id; // answer feedback (2.1)
        }
        echo 'data: ' . wp_json_encode( $final ) . "\n\n";
        flush();
        exit;
    }

    public static function handle_clear() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );
        $session_id = SellAI_Session::get_session_id();
        SellAI_Session::clear( $session_id );
        SellAI_Session::clear_shown_products( $session_id );
        SellAI_Session::clear_price_filter( $session_id );
        SellAI_Session::clear_sort( $session_id );
        SellAI_Session::clear_intent( $session_id );
        SellAI_Session::clear_signals( $session_id );
        wp_send_json_success();
    }

    public static function handle_add_to_cart() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );

        $product_id        = intval( wp_unslash( $_POST['product_id'] ?? 0 ) );
        $qty               = max( 1, intval( wp_unslash( $_POST['qty'] ?? 1 ) ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- (int) cast is sufficient sanitization for a numeric variation ID.
        $posted_variation  = max( 0, (int) wp_unslash( $_POST['variation_id'] ?? 0 ) );

        if ( ! $product_id ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'error_product_nf' ) ] );
        }

        // Ensure WC cart is loaded (needed in some AJAX contexts)
        if ( is_null( WC()->cart ) ) {
            wc_load_cart();
        }

        $product = wc_get_product( $product_id );
        if ( ! SellAI_Product_Context::is_public_product( $product ) ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'error_product_nf' ) ] );
        }

        // For variable products — prefer explicitly posted variation_id, then posted attrs, then fall back to defaults
        $variation_id = 0;
        $variation    = [];
        if ( $product->is_type( 'variable' ) ) {
            if ( $posted_variation > 0 ) {
                $variation_product = wc_get_product( $posted_variation );
                if ( ! SellAI_Product_Context::is_public_product( $variation_product )
                     || $variation_product->get_parent_id() !== $product_id ) {
                    wp_send_json_error( [ 'message' => SellAI_I18n::get( 'error_product_nf' ) ] );
                }
                $variation_id = $posted_variation;
                $variation    = $variation_product->get_variation_attributes();
            }
            if ( ! $variation_id && ! empty( $_POST['variation_attrs'] ) ) {
                $raw_attrs = json_decode( sanitize_text_field( wp_unslash( $_POST['variation_attrs'] ) ), true );
                if ( is_array( $raw_attrs ) ) {
                    $clean_attrs  = array_map( 'sanitize_text_field', $raw_attrs );
                    $data_store   = WC_Data_Store::load( 'product' );
                    $found_id     = (int) $data_store->find_matching_product_variation( $product, $clean_attrs );
                    if ( $found_id ) {
                        $variation_id = $found_id;
                        $variation    = $clean_attrs;
                    }
                }
            }
            if ( ! $variation_id ) {
                $default_attrs = $product->get_default_attributes();
                if ( $default_attrs ) {
                    $data_store   = WC_Data_Store::load( 'product' );
                    $variation_id = $data_store->find_matching_product_variation( $product, $default_attrs );
                    $variation    = $default_attrs;
                }
            }
            if ( ! $variation_id ) {
                $variations = $product->get_available_variations();
                if ( ! empty( $variations ) ) {
                    $variation_id = $variations[0]['variation_id'];
                    $variation    = $variations[0]['attributes'];
                }
            }
            if ( ! $variation_id ) {
                wp_send_json_error( [ 'message' => SellAI_I18n::get( 'error_add_cart' ) ] );
            }
        }

        $result = WC()->cart->add_to_cart( $product_id, $qty, $variation_id, $variation );

        if ( $result ) {
            WC()->cart->calculate_totals();
            wp_send_json_success( [
                'cart_count' => WC()->cart->get_cart_contents_count(),
                'cart_url'   => wc_get_cart_url(),
            ] );
        } else {
            $notices = wc_get_notices( 'error' );
            $msg     = ! empty( $notices ) ? wp_strip_all_tags( $notices[0]['notice'] ) : SellAI_I18n::get( 'error_add_cart' );
            wc_clear_notices();
            wp_send_json_error( [ 'message' => $msg ] );
        }
    }

    /**
     * Batch add multiple products to cart in a single request.
     * Expects: product_ids=123,456,789  qtys=1,2,1
     */
    public static function handle_add_all_to_cart() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );

        $ids_str = sanitize_text_field( wp_unslash( $_POST['product_ids'] ?? '' ) );
        $qty_str = sanitize_text_field( wp_unslash( $_POST['qtys'] ?? '' ) );

        if ( empty( $ids_str ) ) {
            wp_send_json_error( [ 'message' => 'No product IDs received.' ] );
        }

        $ids  = array_values( array_filter( array_map( 'intval', explode( ',', $ids_str ) ) ) );
        $qtys = array_map( 'intval', explode( ',', $qty_str ) );

        if ( empty( $ids ) ) {
            wp_send_json_error( [ 'message' => 'No valid product IDs.' ] );
        }

        // Ensure WC cart is loaded
        if ( is_null( WC()->cart ) ) {
            wc_load_cart();
        }

        $added  = [];
        $failed = [];
        $errors = [];

        foreach ( $ids as $i => $product_id ) {
            $qty = max( 1, isset( $qtys[ $i ] ) ? $qtys[ $i ] : 1 );

            $product = wc_get_product( $product_id );
            if ( ! SellAI_Product_Context::is_public_product( $product ) ) {
                $failed[] = $product_id;
                $errors[] = "ID {$product_id}: product not found";
                continue;
            }

            $variation_id = 0;
            $variation    = [];
            if ( $product->is_type( 'variable' ) ) {
                $default_attrs = $product->get_default_attributes();
                if ( $default_attrs ) {
                    $data_store   = WC_Data_Store::load( 'product' );
                    $variation_id = $data_store->find_matching_product_variation( $product, $default_attrs );
                    $variation    = $default_attrs;
                }
                if ( ! $variation_id ) {
                    $variations = $product->get_available_variations();
                    if ( ! empty( $variations ) ) {
                        $variation_id = $variations[0]['variation_id'];
                        $variation    = $variations[0]['attributes'];
                    }
                }
                if ( ! $variation_id ) {
                    $failed[] = $product_id;
                    $errors[] = "ID {$product_id}: no variation found";
                    continue;
                }
            }

            wc_clear_notices();
            $result = WC()->cart->add_to_cart( $product_id, $qty, $variation_id, $variation );
            if ( $result ) {
                $added[] = $product_id;
            } else {
                $failed[] = $product_id;
                $notices  = wc_get_notices( 'error' );
                $err_msg  = ! empty( $notices ) ? wp_strip_all_tags( $notices[0]['notice'] ) : 'unknown error';
                $errors[] = "ID {$product_id}: {$err_msg}";
                wc_clear_notices();
            }
        }

        if ( ! empty( $added ) ) {
            WC()->cart->calculate_totals();
        }

        wp_send_json_success( [
            'added'      => $added,
            'failed'     => $failed,
            'errors'     => $errors,
            'debug_ids'  => $ids_str,
            'cart_count' => WC()->cart->get_cart_contents_count(),
            'cart_url'   => wc_get_cart_url(),
        ] );
    }

    public static function handle_add_to_wishlist() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );

        $product_id = intval( $_POST['product_id'] ?? 0 );
        if ( ! $product_id ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'error_product_nf' ) ] );
        }

        $product = wc_get_product( $product_id );
        if ( ! SellAI_Product_Context::is_public_product( $product ) ) {
            wp_send_json_error( [ 'message' => SellAI_I18n::get( 'error_product_nf' ) ] );
        }

        // Try YITH Wishlist
        if ( function_exists( 'YITH_WCWL' ) || class_exists( 'YITH_WCWL' ) ) {
            try {
                $wishlist_id = ( function_exists( 'yith_wcwl_get_default_wishlist_id' ) )
                    ? yith_wcwl_get_default_wishlist_id()
                    : 0;
                $result = YITH_WCWL()->add( $product_id, 1, $wishlist_id );
                wp_send_json_success( [ 'method' => 'yith', 'wishlist_url' => YITH_WCWL()->get_wishlist_url() ] );
                return;
            } catch ( \Exception $e ) {
                // Fall through to URL method
            }
        }

        // Try WooCommerce native wishlist (WC 9+)
        if ( function_exists( 'wc_get_wishlist_url' ) ) {
            wp_send_json_success( [ 'method' => 'wc_native', 'wishlist_url' => wc_get_wishlist_url() ] );
            return;
        }

        // Fallback — return redirect URL so JS can open product page
        wp_send_json_success( [
            'method'      => 'redirect',
            'product_url' => get_permalink( $product_id ),
        ] );
    }

    /* ── Restore session messages for page-navigation persistence ── */
    public static function handle_restore_session() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );
        $session_id = SellAI_Session::get_session_id();
        $history    = SellAI_Session::get_history( $session_id );
        if ( empty( $history ) ) {
            wp_send_json_success( [ 'messages' => [] ] );
            return;
        }

        $out = [];
        foreach ( $history as $msg ) {
            $role    = $msg['role'] ?? '';
            $content = $msg['content'] ?? '';
            if ( ! $role || ! $content ) continue;

            // Flatten vision content arrays to text
            if ( is_array( $content ) ) {
                $text = '';
                foreach ( $content as $part ) {
                    if ( isset( $part['text'] ) ) $text .= $part['text'];
                }
                $content = trim( $text ) ?: '[attachment]';
            }

            $entry = [ 'role' => $role, 'content' => (string) $content, 'cards' => [] ];

            // For assistant messages: extract PRODUCT:[ID:xxx] directives and rebuild cards
            if ( $role === 'assistant' && SellAI_Options::get( 'show_product_cards', 1 ) ) {
                $recs = SellAI_Product_Context::extract_product_recommendations( $content );
                $seen = [];
                foreach ( $recs as $rec ) {
                    $pid = $rec['id'];
                    if ( isset( $seen[$pid] ) ) continue;
                    $seen[$pid] = true;
                    $card = SellAI_Product_Context::get_product_card_data( $pid );
                    if ( $card ) {
                        $card['reason'] = $rec['reason'];
                        $entry['cards'][] = $card;
                    }
                }
            }
            // Clean directives from display text (also without product cards)
            if ( $role === 'assistant' ) {
                $entry['content'] = SellAI_Product_Context::clean_message( $content );
            }

            $out[] = $entry;
        }

        wp_send_json_success( [ 'messages' => $out ] );
    }

    /* ── Native wishlist (no plugin dependency) ── */
    // Stored in: WC session (guests) or user meta (logged-in)
    private static function get_wishlist(): array {
        if ( is_user_logged_in() ) {
            $data = get_user_meta( get_current_user_id(), 'sellai_wishlist', true );
            return is_array( $data ) ? $data : [];
        }
        if ( function_exists( 'WC' ) && WC()->session ) {
            $data = WC()->session->get( 'sellai_wishlist' );
            return is_array( $data ) ? $data : [];
        }
        return [];
    }

    private static function save_wishlist( array $ids ) {
        $ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
        if ( is_user_logged_in() ) {
            update_user_meta( get_current_user_id(), 'sellai_wishlist', $ids );
        } elseif ( function_exists( 'WC' ) && WC()->session ) {
            WC()->session->set( 'sellai_wishlist', $ids );
        }
    }

    public static function handle_wishlist_toggle() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );
        $product_id = intval( $_POST['product_id'] ?? 0 );
        if ( ! $product_id || ! SellAI_Product_Context::is_public_product( wc_get_product( $product_id ) ) ) {
            wp_send_json_error( [ 'message' => 'Product not found.' ] );
        }

        // Try 3rd-party plugins first
        if ( class_exists( 'YITH_WCWL' ) || function_exists( 'YITH_WCWL' ) ) {
            try {
                $wid = function_exists( 'yith_wcwl_get_default_wishlist_id' ) ? yith_wcwl_get_default_wishlist_id() : 0;
                YITH_WCWL()->add( $product_id, 1, $wid );
                wp_send_json_success( [ 'method' => 'yith', 'in_wishlist' => true, 'wishlist_url' => YITH_WCWL()->get_wishlist_url() ] );
                return;
            } catch ( \Exception $e ) { /* fall through */ }
        }
        if ( class_exists( 'TInvWL_Public_Wishlist' ) ) {
            try {
                $tinv = TInvWL_Public_Wishlist::instance();
                $tinv->add_product( $product_id );
                wp_send_json_success( [ 'method' => 'tinvwl', 'in_wishlist' => true ] );
                return;
            } catch ( \Exception $e ) { /* fall through */ }
        }

        // Native fallback: own WC-session/user-meta wishlist
        $list = self::get_wishlist();
        $in   = in_array( $product_id, $list, true );
        if ( $in ) {
            $list = array_values( array_filter( $list, function( $id ) use ( $product_id ) { return $id !== $product_id; } ) );
        } else {
            $list[] = $product_id;
        }
        self::save_wishlist( $list );

        wp_send_json_success( [
            'method'      => 'native',
            'in_wishlist' => ! $in,
            'count'       => count( $list ),
        ] );
    }

    public static function handle_wishlist_get() {
        check_ajax_referer( 'sellai_nonce', 'nonce' );
        $list = self::get_wishlist();
        wp_send_json_success( [ 'ids' => $list ] );
    }

    public static function handle_test_api() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );

        if ( ! sellai_can_manage() ) {
            wp_send_json_error( [ 'message' => 'Unauthorized.' ] );
        }

        // Test the key the admin typed; fall back to the saved key when the field is empty.
        $typed_key = trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ?? '' ) ) );
        $test      = SellAI_OpenAI::test_connection( $typed_key );

        if ( is_wp_error( $test ) ) {
            wp_send_json_error( [ 'message' => $test->get_error_message() ] );
        }

        if ( $typed_key === '' || $typed_key === SellAI_Options::get( 'openai_api_key' ) ) {
            delete_option( SellAI_OpenAI::LAST_ERROR_OPTION );
        }

        wp_send_json_success( [ 'message' => 'Connection successful! The API key works.' ] );
    }

    public static function handle_preview_prompt() {
        check_ajax_referer( 'sellai_admin_nonce', 'nonce' );
        if ( ! sellai_can_manage() ) wp_send_json_error( [ 'message' => 'Unauthorized.' ] );

        $prompt = SellAI_Product_Context::build_system_prompt( 0 );
        if ( strlen( $prompt ) > 6000 ) {
            $prompt = substr( $prompt, 0, 6000 ) . "\n\n... [catalog truncated for preview — full catalog sent in real requests]";
        }
        wp_send_json_success( [ 'prompt' => $prompt ] );
    }

    public static function handle_save_tab() {
        check_ajax_referer( 'sellai_save_tab', 'sellai_tab_nonce' );
        if ( ! sellai_can_manage() ) {
            wp_send_json_error( [ 'message' => 'Unauthorized.' ] );
        }

        $tab   = sanitize_key( wp_unslash( $_POST['tab'] ?? '' ) );
        $valid = array_merge( SellAI_Options::CORE_SETTINGS_TABS, array_keys( SellAI_Options::extra_settings_tabs() ) );
        if ( ! in_array( $tab, $valid, true ) ) {
            wp_send_json_error( [ 'message' => 'Invalid tab.' ] );
        }

        // Handle document deletions
        if ( ! empty( $_POST['sellai_delete_doc_privacy'] ) ) {
            delete_option( 'sellai_doc_privacy' );
        }
        if ( ! empty( $_POST['sellai_delete_doc_terms'] ) ) {
            delete_option( 'sellai_doc_terms' );
        }

        $raw = is_array( $_POST['sellai_settings'] ?? null )
             ? (array) wp_unslash( $_POST['sellai_settings'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- array sanitized per-field by SellAI_Options::sanitize_tab(); flat sanitize_text_field would corrupt HTML fields (welcome_message).
             : [];

        // save_tab() sanitizes the submitted fields for this tab.
        SellAI_Options::save_tab( $tab, $raw );

        // Lets the settings screen reset the key field / "remove" checkbox without a reload.
        $key = (string) SellAI_Options::get( 'openai_api_key', '' );
        wp_send_json_success( [
            'message'  => 'Settings saved.',
            'has_key'  => $key !== '',
            'key_hint' => $key !== '' ? '••••••••' . substr( $key, -4 ) : 'sk-…',
        ] );
    }

    /**
     * Validate a visitor chat request before any work is done.
     * Returns null when the request may proceed, otherwise the error payload.
     */
    private static function check_chat_request( string $user_message ): ?array {
        if ( ! SellAI_Options::get( 'global_enabled', 1 ) ) {
            return [ 'message' => SellAI_I18n::get( 'service_unavailable' ) ];
        }
        if ( $user_message === '' ) {
            return [ 'message' => 'Empty message.' ];
        }
        if ( mb_strlen( $user_message ) > self::MAX_MESSAGE_LENGTH ) {
            return [ 'message' => SellAI_I18n::get( 'error_message_too_long' ) ];
        }
        $rate_error = self::check_rate_limit();
        if ( $rate_error ) {
            return [ 'message' => $rate_error, 'rate_limited' => true ];
        }
        return null;
    }

    /**
     * Lets an add-on answer a chat message itself (filter 'sellai_pre_chat_reply'),
     * e.g. the Pro order status lookup. Runs after the request checks (rate limit)
     * and before the FAQ, the daily limit and OpenAI. The answer is plain text
     * (the widget renders Markdown links and bold), logged like an FAQ answer and
     * not added to the OpenAI history.
     *
     * @return array{message: string, quick_replies: string[], form: array|null}|null Null when no add-on answers.
     */
    private static function pre_chat_reply( string $session_id, string $user_message, int $product_id ): ?array {
        /**
         * Filters the answer to a chat message before the FAQ and OpenAI.
         * Return null (default) to let the chat continue as usual.
         *
         * @since 1.5.2
         *
         * @param array|null $reply {
         *     @type string   $message       Answer, plain text with Markdown links / bold. Required.
         *     @type string[] $quick_replies Optional tappable answers (validated like QUICK_REPLIES).
         *     @type string   $log_message   Optional text logged instead of the visitor's message,
         *                                   e.g. with an e-mail address masked.
         *     @type array    $form          Optional form shown under the answer (since 2.1.0):
         *                                   [ 'type' => 'order_lookup', 'fields' => [ 'number', 'email' ],
         *                                   'number' => order number already given ]. See sanitize_reply_form().
         * }
         * @param string $user_message Visitor's message (sanitized).
         * @param array  $context {
         *     @type string $session_id Chat session.
         *     @type int    $product_id Product page the chat runs on, 0 elsewhere.
         * }
         */
        $reply = apply_filters( 'sellai_pre_chat_reply', null, $user_message, [
            'session_id' => $session_id,
            'product_id' => $product_id,
        ] );
        if ( ! is_array( $reply ) || ! isset( $reply['message'] ) || ! is_string( $reply['message'] ) ) {
            return null;
        }
        $message = trim( wp_strip_all_tags( $reply['message'] ) );
        if ( $message === '' ) {
            return null;
        }
        $message = mb_substr( $message, 0, 4000 );
        $quick   = SellAI_Product_Context::sanitize_quick_replies( $reply['quick_replies'] ?? [] );
        $logged  = isset( $reply['log_message'] ) && is_string( $reply['log_message'] )
            ? sanitize_textarea_field( $reply['log_message'] )
            : $user_message;

        if ( SellAI_Options::get( 'enable_logging', 1 ) ) {
            global $wpdb;
            $table = $wpdb->prefix . 'sellai_chat_logs';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- inserting into plugin-owned sellai_chat_logs table; no caching needed for write ops.
            $wpdb->insert( $table, [ 'session_id' => $session_id, 'user_id' => get_current_user_id(), 'role' => 'user', 'message' => $logged, 'tokens_used' => 0, 'created_at' => current_time( 'mysql' ) ] );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- same table, assistant log entry.
            $wpdb->insert( $table, [ 'session_id' => $session_id, 'user_id' => 0, 'role' => 'assistant', 'message' => $message, 'tokens_used' => 0, 'created_at' => current_time( 'mysql' ) ] );
        }

        return [ 'message' => $message, 'quick_replies' => $quick, 'form' => self::sanitize_reply_form( $reply['form'] ?? null ) ];
    }

    /**
     * A form an add-on shows under its answer (2.1.0). Only the order lookup
     * form is known: fields 'number' and / or 'email', plus the order number
     * already given (shown, not editable). Anything else → null.
     *
     * @param mixed $form From the 'sellai_pre_chat_reply' answer.
     * @return array{type: string, fields: string[], number: string}|null
     */
    public static function sanitize_reply_form( $form ): ?array {
        if ( ! is_array( $form ) || ( $form['type'] ?? '' ) !== 'order_lookup' ) {
            return null;
        }
        $fields = array_values( array_intersect( [ 'number', 'email' ], array_map( 'strval', (array) ( $form['fields'] ?? [] ) ) ) );
        if ( ! $fields ) {
            return null;
        }
        $number = is_scalar( $form['number'] ?? null ) ? trim( sanitize_text_field( (string) $form['number'] ) ) : '';
        $number = preg_match( '/^[\p{L}\p{N}#\/._-]{1,40}$/u', $number ) ? $number : '';
        return [ 'type' => 'order_lookup', 'fields' => $fields, 'number' => in_array( 'number', $fields, true ) ? '' : $number ];
    }

    /**
     * Site-wide daily circuit breaker for requests that reach OpenAI.
     * Counts the current request; returns true once daily_request_limit is exceeded (0 = unlimited).
     */
    private static function daily_limit_reached(): bool {
        $limit = (int) SellAI_Options::get( 'daily_request_limit', 0 );
        if ( $limit <= 0 ) {
            return false;
        }
        $key   = 'sellai_daily_requests_' . gmdate( 'Ymd' );
        $count = (int) get_transient( $key );
        if ( $count >= $limit ) {
            self::record_daily_limit_hit( $count );
            return true;
        }
        set_transient( $key, $count + 1, DAY_IN_SECONDS );
        return false;
    }

    /**
     * Remember (once per UTC day) that the daily request limit stopped the chat,
     * so the admin sees a notice on the plugin screens.
     */
    private static function record_daily_limit_hit( int $count ): void {
        $today = gmdate( 'Y-m-d' );
        $hit   = get_option( self::DAILY_LIMIT_HIT_OPTION );
        if ( is_array( $hit ) && ( $hit['date'] ?? '' ) === $today ) {
            return;
        }
        update_option( self::DAILY_LIMIT_HIT_OPTION, [
            'date'  => $today,
            'count' => $count,
            'time'  => time(),
        ], false );
    }

    /**
     * Send a single SSE error event and end the request.
     */
    private static function sse_error_exit( string $message ): void {
        if ( ! headers_sent() ) {
            header( 'Content-Type: text/event-stream; charset=utf-8' );
            header( 'Cache-Control: no-cache' );
        }
        echo 'data: ' . wp_json_encode( [ 'error' => $message ] ) . "\n\n";
        flush();
        exit;
    }

    /**
     * Signals of an AI answer that add-ons can switch on (same API call, no
     * extra request): the purchase stage (STAGE tag, see
     * SellAI_Product_Context::stage_detection_enabled()) and the quick-reply
     * options (QUICK_REPLIES tag, validated plain text).
     *
     * @param string $session_id    Chat session.
     * @param string $raw_reply     Raw model output.
     * @param bool   $is_comparison Comparison answer (its prompt has no STAGE tag → 'comparing').
     * @return array{stage: string, quick_replies: string[], follow_ups: string[], has_products: bool}
     */
    private static function reply_signals( string $session_id, string $raw_reply, bool $is_comparison ): array {
        $out = [
            'stage'         => '',
            'quick_replies' => [],
            'follow_ups'    => [],
            'has_products'  => ! empty( SellAI_Product_Context::extract_product_recommendations( $raw_reply ) ),
        ];
        if ( SellAI_Product_Context::stage_detection_enabled() ) {
            $stage        = SellAI_Product_Context::extract_stage( $raw_reply );
            $out['stage'] = $stage !== '' ? $stage : ( $is_comparison ? 'comparing' : '' );
        }
        if ( SellAI_Product_Context::quick_replies_enabled() ) {
            $options = SellAI_Product_Context::extract_quick_replies( $raw_reply );
            if ( $options ) {
                /**
                 * Filters the quick-reply options of an answer (already validated;
                 * validated again afterwards). Return [] to show none.
                 *
                 * @since 1.5.0
                 *
                 * @param string[] $options Options, plain text.
                 * @param array    $context {
                 *     @type string $session_id       Chat session.
                 *     @type int    $guided_questions Clarifying questions asked before this answer.
                 *     @type bool   $has_products     Whether the answer recommends products.
                 * }
                 */
                $options = apply_filters( 'sellai_quick_replies', $options, [
                    'session_id'       => $session_id,
                    'guided_questions' => SellAI_Session::get_guided_questions( $session_id ),
                    'has_products'     => $out['has_products'],
                ] );
                $out['quick_replies'] = SellAI_Product_Context::sanitize_quick_replies( $options );
            }
        }
        // 2.1: what the customer may ask next — only when the answer offers no quick replies.
        if ( ! $out['quick_replies'] && SellAI_Product_Context::follow_ups_enabled() ) {
            $out['follow_ups'] = SellAI_Product_Context::extract_follow_ups( $raw_reply );
        }
        return $out;
    }

    /**
     * Whether an answer is a clarifying question (guided selling): it offers
     * quick replies and recommends no products. Such an answer gets no
     * catalog fallback cards and no appended social proof / CTA.
     *
     * @param array $signals From reply_signals().
     */
    private static function is_clarifying_question( array $signals ): bool {
        return ! empty( $signals['quick_replies'] ) && empty( $signals['has_products'] );
    }

    /**
     * Store the signals of an answer: the stage (session + conversation row)
     * and a clarifying question — quick replies without recommended products.
     * Call after SellAI_Conversations::upsert_conversation().
     *
     * @param string $session_id Chat session.
     * @param array  $signals    From reply_signals().
     */
    private static function record_reply_signals( string $session_id, array $signals ): void {
        $stage    = (string) ( $signals['stage'] ?? '' );
        $question = self::is_clarifying_question( $signals );
        if ( $question ) {
            SellAI_Session::increment_guided_questions( $session_id );
        }
        $previous = '';
        if ( $stage !== '' ) {
            $previous = SellAI_Session::get_stage( $session_id );
            SellAI_Session::save_stage( $session_id, $stage );
        }
        SellAI_Conversations::save_signals( $session_id, $stage, $question ? 1 : 0 );
        if ( $stage !== '' ) {
            /**
             * Fires when an answer was classified with a purchase stage.
             *
             * @since 1.5.0
             *
             * @param string $stage      browsing | comparing | deciding | ready.
             * @param string $session_id Chat session.
             * @param string $previous   Stage of the previous answer ('' = none).
             */
            do_action( 'sellai_stage_detected', $stage, $session_id, $previous );
        }
    }

    /**
     * Page the chat message was sent from (sent by the 2.0 widget).
     */
    /**
     * Shutdown handler of the streaming chat: report a fatal error.
     *
     * @internal
     */
    public static function stream_fatal_guard(): void {
        if ( ! self::record_fatal() ) {
            return;
        }
        echo 'data: ' . wp_json_encode( [ 'error' => class_exists( 'SellAI_I18n' ) ? SellAI_I18n::get( 'error_generic' ) : 'Error.' ] ) . "\n\n";
        flush();
    }

    const LAST_PHP_ERROR_OPTION = 'sellai_last_php_error';

    /**
     * Shutdown handler: keep the last fatal error of a chat request for the
     * admin panel. Returns whether there was one.
     *
     * @internal
     */
    public static function record_fatal(): bool {
        $e = error_get_last();
        if ( ! $e || ! in_array( (int) $e['type'], [ E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ], true ) ) {
            return false;
        }
        update_option( self::LAST_PHP_ERROR_OPTION, [
            'time'    => time(),
            'message' => mb_substr( (string) $e['message'], 0, 600 ),
            'where'   => str_replace( wp_normalize_path( WP_CONTENT_DIR ), '', wp_normalize_path( (string) $e['file'] ) ) . ':' . (int) $e['line'],
        ], false );
        return true;
    }

    private static function request_page_url(): string {
        $url = isset( $_POST['page_url'] ) && is_string( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ), [ 'http', 'https' ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by the chat handlers.
        return mb_substr( $url, 0, 500 );
    }

    /**
     * Whether the widget should show the contact button after this answer.
     * 'proactive' offers it once, after the first answer of a session;
     * otherwise the LEAD_CAPTURE directive in the AI reply, or (as in Sell.AI
     * Services) a reply that invites the customer to the contact form without
     * the directive.
     */
    private static function wants_lead_capture( string $raw_reply, bool $is_first_answer ): bool {
        if ( ! SellAI_Options::get( 'lead_capture_enabled', 0 ) ) {
            return false;
        }
        if ( stripos( $raw_reply, 'LEAD_CAPTURE' ) !== false ) {
            return true;
        }
        if ( SellAI_Options::get( 'lead_capture_trigger', 'out_of_stock' ) === 'proactive' && $is_first_answer ) {
            return true;
        }
        return self::mentions_form( $raw_reply );
    }

    /**
     * The reply invites the customer to leave contact details (the AI does not
     * always add LEAD_CAPTURE).
     */
    public static function mentions_form( string $text ): bool {
        $pattern = '/\b(formularz\w*|kontaktformular\w*|formulaire de contact|formulario de contacto|modulo di contatto|contact form|enquiry form|inquiry form|zostaw\w*\s+(?:\w+\s+){0,2}(?:dane|kontakt\w*|numer\w*|e-?mail\w*)|leave\s+(?:\w+\s+){0,2}(?:details|contact|number|e-?mail)|kontaktdaten\s+(?:\w+\s+){0,2}hinterlass\w*|hinterlass\w*\s+(?:\w+\s+){0,2}kontakt\w*|laissez\s+(?:\w+\s+){0,2}coordonn\w*|d[ée]j(?:a|e|anos)\s+(?:\w+\s+){0,2}datos|lascia\w*\s+(?:\w+\s+){0,2}(?:recapit\w*|contatt\w*))/iu';
        /**
         * Filters the pattern that detects an invitation to the contact form
         * in an AI reply ('' turns the detection off).
         *
         * @since 2.0.0
         *
         * @param string $pattern PCRE pattern.
         */
        $pattern = (string) apply_filters( 'sellai_form_mention_pattern', $pattern );
        return '' !== $pattern && (bool) preg_match( $pattern, $text );
    }

    /**
     * Check per-session and per-IP message rate limits.
     * Returns an error string if limit exceeded, null if OK.
     *
     * Two limits configured in admin:
     *  - msg_limit_session : max messages per chat session (0 = disabled)
     *  - msg_limit_hour    : max messages per IP per hour (0 = disabled)
     */
    public static function check_rate_limit(): ?string {
        $limit_session = (int) SellAI_Options::get( 'msg_limit_session', 0 );
        $limit_hour    = (int) SellAI_Options::get( 'msg_limit_hour', 0 );
        $limit_day     = (int) SellAI_Options::get( 'msg_limit_day', 0 );

        // ── Per-session limit ──
        if ( $limit_session > 0 ) {
            $session_id = SellAI_Session::get_session_id();
            // Hash the session id (a user-controlled cookie) so the key is a fixed-length
            // token — prevents crafting arbitrary plugin-prefixed transient names.
            $count_key  = 'sellai_msgcount_' . md5( $session_id );
            $count      = (int) get_transient( $count_key );
            if ( $count >= $limit_session ) {
                return SellAI_I18n::get( 'rate_limit_session' );
            }
            // Increment — TTL 24h (session naturally expires anyway)
            set_transient( $count_key, $count + 1, DAY_IN_SECONDS );
        }

        // ── Per-IP hourly limit ──
        if ( $limit_hour > 0 ) {
            $ip       = self::get_client_ip();
            $ip_key   = 'sellai_iplimit_' . md5( $ip );
            $ip_count = (int) get_transient( $ip_key );
            if ( $ip_count >= $limit_hour ) {
                return SellAI_I18n::get( 'rate_limit_hour' );
            }
            set_transient( $ip_key, $ip_count + 1, HOUR_IN_SECONDS );
        }

        // ── Per-IP daily limit ──
        if ( $limit_day > 0 ) {
            $ip      = self::get_client_ip();
            $day_key = 'sellai_daylimit_' . md5( $ip ) . '_' . gmdate( 'Ymd' );
            $day_count = (int) get_transient( $day_key );
            if ( $day_count >= $limit_day ) {
                return SellAI_I18n::get( 'rate_limit_hour' ); // reuse "too many messages" string
            }
            // TTL = seconds until end of UTC day
            $ttl = strtotime( 'tomorrow midnight' ) - time();
            set_transient( $day_key, $day_count + 1, max( 60, $ttl ) );
        }

        return null;
    }

    /**
     * Resolve the client IP used for rate-limiting.
     *
     * Only the connection-level REMOTE_ADDR is trusted. Forwarded headers such as
     * X-Forwarded-For, X-Real-IP or CF-Connecting-IP are NOT used by default because
     * they are sent by the client and can be freely spoofed — trusting them would let
     * an attacker bypass the rate limit and flood the options table with rate-limit
     * transients keyed on arbitrary fake IPs.
     *
     * Sites that sit behind a trusted reverse proxy / CDN can override the resolved IP
     * via the `sellai_client_ip` filter, where they are responsible for validating the
     * proxy chain themselves.
     */
    public static function get_client_ip(): string {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- IP addresses don't contain slashes.
        $remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( $_SERVER['REMOTE_ADDR'] ) : '';
        $ip     = filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '0.0.0.0';

        /**
         * Filter the client IP used for rate-limiting.
         *
         * Default is the un-spoofable REMOTE_ADDR. Only override this if you run behind
         * a trusted proxy and have validated the forwarded header yourself.
         *
         * @param string $ip The resolved client IP address.
         */
        $ip = (string) apply_filters( 'sellai_client_ip', $ip );

        return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
    }

    /**
     * Check if the user message matches any FAQ auto-reply entry.
     *
     * FAQ entries are stored in the `faq_auto_replies` option as lines of `question|answer`.
     * Matching is case-insensitive and uses exact/substring/similarity checks.
     *
     * @param string $message Raw user message.
     * @return string|null The FAQ answer if matched, null otherwise.
     */
    private static function check_faq( string $message ): ?string {
        $faq_raw = SellAI_Options::get( 'faq_auto_replies', '' );
        if ( empty( $faq_raw ) ) return null;

        $lines         = explode( "\n", $faq_raw );
        $message_lower = mb_strtolower( trim( $message ) );

        foreach ( $lines as $line ) {
            $line = trim( $line );
            if ( empty( $line ) || strpos( $line, '|' ) === false ) continue;

            list( $question, $answer ) = explode( '|', $line, 2 );
            $question = mb_strtolower( trim( $question ) );
            $answer   = trim( $answer );

            if ( empty( $question ) || empty( $answer ) ) continue;

            // Exact or close match
            if ( $message_lower === $question ) return $answer;
            if ( mb_strpos( $message_lower, $question ) !== false ) return $answer;
            if ( mb_strpos( $question, $message_lower ) !== false && mb_strlen( $message_lower ) > 5 ) return $answer;

            // Similarity check (>80%)
            similar_text( $message_lower, $question, $pct );
            if ( $pct > 80 ) return $answer;
        }

        return null;
    }

    /**
     * Check if the message starts with a follow-up/demonstrative pronoun
     * indicating it refers to the previous query context.
     * Multi-language: Polish, English, German, French, Spanish, Italian, Dutch, Czech.
     */
    /**
     * Remove the generic "Oto produkty, które znalazłem dla Ciebie:" opener (and common
     * variants) from all assistant messages in history.
     * This prevents the AI from using previous bad phrases as few-shot templates.
     */
    private static function strip_generic_opener( array $history ): array {
        $pattern = '/^(?:'
            . 'Oto\s+produkty,?\s+kt[oó]re\s+znalaz[łl]em(?:\s+dla\s+Ciebie)?:?\s*'
            . '|Oto\s+Twoje\s+produkty:?\s*'
            . '|Here\s+are\s+(?:your\s+products|the\s+products\s+I\s+found):?\s*'
            . '|Hier\s+sind\s+(?:Ihre\s+Produkte|die\s+Produkte):?\s*'
            . '|Voici\s+(?:vos\s+produits|les\s+produits):?\s*'
            . ')/iu';
        return array_map( function ( $msg ) use ( $pattern ) {
            if ( ( $msg['role'] ?? '' ) === 'assistant' && is_string( $msg['content'] ) ) {
                $msg['content'] = preg_replace( $pattern, '', $msg['content'] );
            }
            return $msg;
        }, $history );
    }

    private static function has_followup_pronoun( string $message ): bool {
        $lower = mb_strtolower( trim( $message ) );
        $pronouns = [
            // Polish demonstratives & follow-up markers
            'takich', 'takie', 'taki', 'taką', 'takiego', 'takim', 'takiej',
            'tych', 'te ', 'tego', 'tym', 'tej',
            'ale ', 'tylko ', 'jeszcze ', 'więcej', 'wiecej', 'inne ', 'innych',
            'podobne', 'podobnych', 'tańsze', 'tansze', 'droższe', 'drozsze',
            'lepsze', 'lepszych', 'mniejsze', 'większe', 'wieksze',
            // English
            'such ', 'those ', 'these ', 'like that', 'like those', 'similar',
            'cheaper', 'more expensive', 'better', 'other ', 'another ',
            // German
            'solche', 'solchen', 'solcher', 'diese', 'dieser', 'dieses',
            'ähnliche', 'günstiger', 'billiger', 'teurer', 'andere', 'anderer',
            // French
            'comme ça', 'comme ca', 'ceux-là', 'ceux-ci', 'similaire',
            'moins cher', 'plus cher', 'autre', 'autres',
            // Spanish
            'así', 'asi', 'tales', 'esos', 'estas', 'parecido', 'similar',
            'más barato', 'mas barato', 'más caro', 'otros', 'otras',
            // Czech
            'takové', 'takových', 'takove', 'takovych', 'podobné', 'podobne',
            'levnější', 'levnejsi', 'dražší', 'drazsi', 'jiné', 'jine',
        ];

        foreach ( $pronouns as $p ) {
            if ( mb_strpos( $lower, $p ) === 0 ) return true;
        }
        return false;
    }

    /**
     * Lightweight PHP-side intent detection before prompt build.
     * Returns: 'buy' | 'compare' | 'explore'
     */
    private static function detect_php_intent( string $message ): string {
        $lower    = mb_strtolower( $message );
        $buy_kws  = [
            'buy', 'order', 'purchase', 'add to cart',
            'kupić', 'zamówić', 'kupię', 'zamówię', 'chcę kupić', 'chcę zamówić',
            'dodaj do koszyka', 'kup teraz', 'zamów teraz',
        ];
        $cmp_kws  = [
            'compare', 'comparison', 'vs', 'versus', 'difference', 'which is better',
            'porównaj', 'porównanie', 'różnica', 'który lepszy', 'co lepsze',
        ];
        foreach ( $buy_kws as $kw ) {
            if ( mb_strpos( $lower, $kw ) !== false ) return 'buy';
        }
        foreach ( $cmp_kws as $kw ) {
            if ( mb_strpos( $lower, $kw ) !== false ) return 'compare';
        }
        return 'explore';
    }

    /**
     * Enforce response quality: auto-append missing social proof, cart reference, CTA.
     *
     * @param string $reply          Full raw AI reply.
     * @param array  $catalog_ids    Product IDs from last catalog (SellAI_Product_Context::get_last_catalog_ids()).
     * @param bool   $cart_not_empty Whether the customer's cart has items.
     * @param string $php_intent     PHP-detected intent: 'buy' | 'compare' | 'explore'.
     * @return string                Text to APPEND to raw_reply (empty string if nothing needed).
     */
    private static function enforce_response_quality(
        string $reply,
        array  $catalog_ids,
        bool   $cart_not_empty,
        string $php_intent
    ): string {
        $append = '';

        // 1. Social proof enforcement — if catalog has products but response has no rating/review reference
        if ( ! empty( $catalog_ids ) && ! preg_match( '/\d+[\/\s]*5|rating|review|opini|ocen|⭐/iu', $reply ) ) {
            $first_id = (int) $catalog_ids[0];
            $fp       = wc_get_product( $first_id );
            if ( $fp instanceof WC_Product ) {
                $rating = (float) $fp->get_average_rating();
                if ( $rating > 0 ) {
                    /* translators: %s: product rating e.g. "4.5" */
                    $append .= ' ⭐ ' . sprintf( __( 'Customers rate this product %s/5.', 'sell-ai-chatbot-for-woocommerce' ), number_format( $rating, 1 ) );
                }
            }
        }

        // 2. Cart reference enforcement — cart not empty but response ignores it
        if ( $cart_not_empty && ! preg_match( '/cart|koszyk|basket|zamówieniu|already have|w koszyku/iu', $reply ) ) {
            $append .= ' ' . SellAI_I18n::get( 'cart_upsell' );
        }

        // 3. CTA enforcement — buy intent but no add-to-cart/checkout phrase
        if ( $php_intent === 'buy' && ! preg_match( '/add to cart|dodaj do kosz|kup teraz|buy now|zamów|order now|checkout|przejdź do kasy/iu', $reply ) ) {
            // The CTA names the cart button exactly as the widget shows it.
            $append .= ' ' . sprintf( SellAI_I18n::get( 'cta_order' ), trim( SellAI_I18n::get( 'btn_add_cart' ) ) );
        }

        return $append;
    }

}
