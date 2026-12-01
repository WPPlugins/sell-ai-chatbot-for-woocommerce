<?php
/**
 * SellAI_I18n: chat widget and admin panel strings.
 *
 * Since 2.0 every string is a gettext string in the text domain
 * sell-ai-chatbot-for-woocommerce (translations in languages/*.po and on
 * translate.wordpress.org). The key based API (get, get_all, ui, get_admin,
 * get_admin_all) stays the same for Sell.AI Pro.
 *
 * Chat widget strings use the context "chat". The widget follows the site
 * language, the admin panel the user's profile language; a widget language
 * forced with the 'sellai_widget_locale' filter loads its own .mo file.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_I18n {

    const DOMAIN = 'sell-ai-chatbot-for-woocommerce';

    /** @var array<string,array> Cache of translated maps, by type and locale. */
    private static array $cache = [];

    /** @var array<string,MO|false> Loaded .mo files, by locale. */
    private static array $mo = [];

    /** @var MO|null|false Translator used while a map is built: false = English. */
    private static $active = null;

    /** @var string Locale forced on the text domain in the admin panel. */
    private static string $forced = '';

    /**
     * Chat widget strings in English, as gettext calls.
     *
     * @return array<string,string>
     */
    private static function widget_source(): array {
        return [
            'status_online' => _x( 'Online', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'clear_title' => _x( 'Clear conversation', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'close_title' => _x( 'Close', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'powered_by' => _x( 'Powered by AI', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'quick_bestsellers' => _x( 'Best sellers', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'quick_bestsellers_msg' => _x( 'What are your best sellers?', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'quick_gift' => _x( 'Gift ideas', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'quick_gift_msg' => _x( 'I\'m looking for a gift idea', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'quick_sale' => _x( 'On sale', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'quick_sale_msg' => _x( 'What\'s on sale right now?', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'btn_add_cart' => _x( '+ Cart', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'btn_added' => _x( 'Added!', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'btn_added_qty' => _x( 'Added %d pcs.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'btn_adding' => _x( 'Adding...', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'btn_view' => _x( 'Details', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'btn_add_all' => _x( 'Add all to cart', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'btn_all_added' => _x( 'All added!', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'btn_choose_variant' => _x( 'Choose options', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'btn_wishlist' => _x( 'Wishlist', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'btn_wishlisted' => _x( 'Wishlisted', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'out_of_stock' => _x( 'Out of stock', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'in_stock' => _x( 'Available', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'in_stock_qty' => _x( 'Available (%d pcs.)', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'on_backorder' => _x( 'On order', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'unavailable' => _x( 'Unavailable', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'qty_label' => _x( 'Qty:', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'results_label' => _x( 'Results', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'products_label' => _x( 'products', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'est_total' => _x( 'Est. total', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_name_ph' => _x( 'Your name (optional)', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_email_ph' => _x( 'Your email address *', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_submit' => _x( 'Notify Me', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_saving' => _x( 'Saving...', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_invalid_email' => _x( 'Please enter a valid email address.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_success' => _x( 'We\'ll notify you as soon as it\'s available.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'open_label' => _x( 'Open AI chat assistant', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'close_label' => _x( 'Close chat', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'input_label' => _x( 'Type your message', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'send_label' => _x( 'Send message', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'attach_label' => _x( 'Attach image or PDF', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'placeholder' => _x( 'Ask me anything...', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'msg_time_format' => _x( 'H:i', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'results_fallback' => _x( 'I found matching products:', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'error_generic' => _x( 'Something went wrong. Please try again.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'error_connection' => _x( 'Connection error. Please try again.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'error_add_cart' => _x( 'Could not add to cart. Please try again.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'error_product_nf' => _x( 'Product not found.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'rate_limit_session' => _x( 'You have reached the message limit for this conversation. Please start a new chat.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'rate_limit_hour' => _x( 'Too many messages. Please wait a moment before sending again.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'history_title' => _x( '📋 Your previous conversations', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'history_no_summary' => _x( 'Conversation without summary', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'history_just_now' => _x( 'just now', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'history_min_ago' => _x( '%d min ago', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'history_hours_ago' => _x( '%d h ago', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'history_days_ago' => _x( '%d days ago', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'history_msgs' => _x( '%d msg', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'history_load_btn' => _x( 'Load conversation →', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'history_loading' => _x( 'Loading...', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'cart_upsell' => _x( 'I see you already have items in your cart — want to complete your order or add something extra?', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'cta_order' => _x( 'Ready to order? Click "%s" to proceed!', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'service_unavailable' => _x( 'The assistant is temporarily unavailable. Please try again later.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'error_message_too_long' => _x( 'Your message is too long. Please shorten it to 1000 characters.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_consent' => _x( 'I agree to the processing of my contact details to answer this request.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_privacy_link' => _x( 'Privacy policy', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_consent_required' => _x( 'Please confirm your consent to continue.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_err_name' => _x( 'Please enter your name.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_err_phone' => _x( 'Please enter a valid phone number.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'lead_err_contact' => _x( 'Please enter a phone number or an e-mail address.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_sent' => _x( 'Thank you! We have your details and will get back to you soon.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_cta' => _x( 'Leave your contact details', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_bar' => _x( 'Leave your contact details', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_link' => _x( 'Contact the shop', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_title' => _x( 'Leave your contact details', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_intro' => _x( 'The shop will get back to you. We filled in what we know from the chat — check it and add your details.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_subject' => _x( 'About', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_details' => _x( 'Details', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_name' => _x( 'Name', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_phone' => _x( 'Phone', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_email' => _x( 'E-mail', 'chat: enq_email', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_phone_or_mail' => _x( 'A phone number or an e-mail address is enough.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_pref' => _x( 'How should we contact you?', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_pref_phone' => _x( 'Phone', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_pref_email' => _x( 'E-mail', 'chat: enq_pref_email', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_pref_any' => _x( 'Either', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_submit' => _x( 'Send', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_sending' => _x( 'Sending…', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_cancel' => _x( 'Cancel', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_error' => _x( 'Could not send. Please try again.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_quick_title' => _x( 'Shall the shop contact you?', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'enq_quick_intro' => _x( 'We will pass on %s together with this conversation. We did not send it to the AI.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_quick_note' => _x( 'One tap — you can add more details in the full form.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'enq_quick_more' => _x( 'Full form', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_trigger_scroll_msg' => _x( 'Looking for something specific? I can help you find the right product!', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_trigger_exit_msg' => _x( 'Before you go — can I help you find what you were looking for?', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_trigger_return_msg' => _x( 'Welcome back! Can I help you pick up where you left off?', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_trigger_time_msg' => _x( 'Need help choosing? I\'m here to assist!', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'quick_replies_label' => _x( 'Suggested replies', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            // 2.1
            'launcher_label' => _x( 'Ask AI', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'new_chat_title' => _x( 'New conversation', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'expand_title' => _x( 'Larger window', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'collapse_title' => _x( 'Smaller window', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'showcase_bestsellers' => _x( 'Our best sellers', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'showcase_bestsellers_ask' => _x( 'Show me your best sellers', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'showcase_featured' => _x( 'Recommended for you', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'showcase_featured_ask' => _x( 'Show me the products you recommend', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'showcase_sale' => _x( 'On sale now', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'showcase_sale_ask' => _x( 'What\'s on sale right now?', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'showcase_latest' => _x( 'New in', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'showcase_latest_ask' => _x( 'Show me your new products', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'ai_notice' => _x( 'An AI assistant answers and can make mistakes.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'privacy_link' => _x( 'Privacy', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'follow_ups_label' => _x( 'You may also ask', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'thinking' => _x( 'Thinking…', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'thinking_search' => _x( 'Searching the shop…', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'thinking_order' => _x( 'Checking your order…', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'thinking_writing' => _x( 'Writing the answer…', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'answer_stopped' => _x( 'Stopped.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'stop_label' => _x( 'Stop the answer', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'feedback_label' => _x( 'Rate this answer', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'feedback_up' => _x( 'Helpful', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'feedback_down' => _x( 'Not helpful', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'feedback_ask' => _x( 'What was wrong? (optional)', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'feedback_send' => _x( 'Send', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'feedback_thanks' => _x( 'Thank you for your feedback!', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'carousel_prev' => _x( 'Previous products', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'carousel_next' => _x( 'More products', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: product name */
            'showcase_item_ask' => _x( 'Tell me more about %s', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'recs_title' => _x( 'Picked for you', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'recs_sale' => _x( 'Sale', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'recs_ask' => _x( 'Ask AI', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'recs_ask_title' => _x( 'Ask the assistant about this product', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'order_form_number' => _x( 'Order number', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'order_form_email' => _x( 'E-mail address used for the order', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'order_form_submit' => _x( 'Check order', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'order_form_no_number' => _x( 'Enter the order number.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            'order_form_bad_email' => _x( 'Enter a valid e-mail address.', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: order number */
            'order_form_for' => _x( 'Order %s', 'chat', 'sell-ai-chatbot-for-woocommerce' ),
        ];
    }

    /**
     * Admin panel strings in English, as gettext calls.
     *
     * @return array<string,string>
     */
    private static function admin_source(): array {
        return [
            'no_kb' => __( 'Knowledge base unavailable.', 'sell-ai-chatbot-for-woocommerce' ),
            'synonym_saved' => __( 'Synonym saved.', 'sell-ai-chatbot-for-woocommerce' ),
            'synonym_deleted' => __( 'Synonym deleted.', 'sell-ai-chatbot-for-woocommerce' ),
            'no_id' => __( 'Missing ID.', 'sell-ai-chatbot-for-woocommerce' ),
            'term_required' => __( 'Term and synonyms are required.', 'sell-ai-chatbot-for-woocommerce' ),
            'no_permission' => __( 'Unauthorized.', 'sell-ai-chatbot-for-woocommerce' ),
            'no_enrichment_cls' => __( 'Product enrichment module unavailable.', 'sell-ai-chatbot-for-woocommerce' ),
            'no_enriched' => __( 'No enriched products. Run AI product enrichment first.', 'sell-ai-chatbot-for-woocommerce' ),
            'missing_api_key' => __( 'OpenAI API key is missing. Configure it in Settings.', 'sell-ai-chatbot-for-woocommerce' ),
            'no_chat_found' => __( 'No chatbot conversation associated with this order.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'cache_cleared' => __( 'Cache cleared. Removed %d transient records.', 'sell-ai-chatbot-for-woocommerce' ),
            'reindex_started' => __( 'AI keyword rebuild started in background. This may take a few minutes.', 'sell-ai-chatbot-for-woocommerce' ),
            'reindex_failed' => __( 'Could not start the task. Check if Action Scheduler is active.', 'sell-ai-chatbot-for-woocommerce' ),
            'emb_cache_cleared' => __( 'Embeddings cache cleared. New searches will rebuild it automatically.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'runtime_flushed' => __( 'Runtime cache flushed: %s.', 'sell-ai-chatbot-for-woocommerce' ),
            'no_module' => __( 'Module unavailable.', 'sell-ai-chatbot-for-woocommerce' ),
            'search_indexer_na' => __( 'Search indexer unavailable.', 'sell-ai-chatbot-for-woocommerce' ),
            'reindex_running' => __( 'Rebuild already in progress. Wait for it to complete or clear the lock.', 'sell-ai-chatbot-for-woocommerce' ),
            'reindex_bg_started' => __( 'Index rebuild started in background.', 'sell-ai-chatbot-for-woocommerce' ),
            'generating' => __( 'Generating...', 'sell-ai-chatbot-for-woocommerce' ),
            'generate' => __( 'Generate AI', 'sell-ai-chatbot-for-woocommerce' ),
            'enrich_error' => __( 'Generation error. Please try again.', 'sell-ai-chatbot-for-woocommerce' ),
            'bulk_done' => __( 'AI enrichment complete.', 'sell-ai-chatbot-for-woocommerce' ),
            'bulk_running' => __( 'Generating ({done}/{total})...', 'sell-ai-chatbot-for-woocommerce' ),
            'reindex_note' => __( 'Tip: after enriching products, re-index in the Embeddings tab.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'overwrite_mode' => __( 'Overwrite mode: will regenerate for all %d products.', 'sell-ai-chatbot-for-woocommerce' ),
            'all_enriched' => __( '✓ All products are already enriched. Check "Overwrite" to regenerate.', 'sell-ai-chatbot-for-woocommerce' ),
            'stopping' => __( 'Stopping after current product...', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$d, %2$d: value filled in by the plugin */
            'resuming' => __( 'Resuming from product %1$d/%2$d...', 'sell-ai-chatbot-for-woocommerce' ),
            'loading' => __( 'Loading...', 'sell-ai-chatbot-for-woocommerce' ),
            'check_status' => _x( 'Check status', 'check_status', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'ready_missing' => __( 'Ready. Click "Start" to generate %d missing products.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$d, %2$d: value filled in by the plugin */
            'stopped_at' => __( 'Stopped at %1$d/%2$d. Click "Resume" to continue later.', 'sell-ai-chatbot-for-woocommerce' ),
            'progress_saved' => __( 'Progress saved. You can refresh the page.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'circuit_breaker' => __( '⚠ Stopped after %d consecutive errors. Check API key. Click "Resume" after fixing.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$d, %2$d, %3$d: value filled in by the plugin */
            'resume_info' => __( 'Found interrupted generation: %1$d/%2$d (%3$d remaining). Click "Resume" to continue.', 'sell-ai-chatbot-for-woocommerce' ),
            'errors_label' => __( '⚠ errors:', 'sell-ai-chatbot-for-woocommerce' ),
            'server_error' => __( 'server error', 'sell-ai-chatbot-for-woocommerce' ),
            'network_error' => __( 'network error', 'sell-ai-chatbot-for-woocommerce' ),
            'skipped_label' => __( 'skipped', 'sell-ai-chatbot-for-woocommerce' ),
            'next_btn' => __( 'Next →', 'sell-ai-chatbot-for-woocommerce' ),
            'finish_btn' => __( 'Finish ✓', 'sell-ai-chatbot-for-woocommerce' ),
            'enter_api_key' => __( 'Please enter an OpenAI API key.', 'sell-ai-chatbot-for-woocommerce' ),
            'key_must_start' => __( 'The key should start with "sk-".', 'sell-ai-chatbot-for-woocommerce' ),
            'enter_key' => __( 'Please enter a key.', 'sell-ai-chatbot-for-woocommerce' ),
            'connecting' => __( 'Connecting…', 'sell-ai-chatbot-for-woocommerce' ),
            'connected_ok' => __( '✓ Connected successfully', 'sell-ai-chatbot-for-woocommerce' ),
            'invalid_key' => __( 'Invalid key', 'sell-ai-chatbot-for-woocommerce' ),
            'connection_error' => __( '✗ Connection error', 'sell-ai-chatbot-for-woocommerce' ),
            'api_key_label' => __( 'API key:', 'sell-ai-chatbot-for-woocommerce' ),
            'configured' => __( 'configured ✓', 'sell-ai-chatbot-for-woocommerce' ),
            'not_configured' => __( 'not configured', 'sell-ai-chatbot-for-woocommerce' ),
            'name_label' => __( 'Name:', 'sell-ai-chatbot-for-woocommerce' ),
            'color_label' => __( 'Color:', 'sell-ai-chatbot-for-woocommerce' ),
            'test_btn' => _x( 'Test', 'test_btn', 'sell-ai-chatbot-for-woocommerce' ),
            'order_session_no_messages' => __( 'Session found, but no messages.', 'sell-ai-chatbot-for-woocommerce' ),
            'order_label_customer' => __( 'Customer', 'sell-ai-chatbot-for-woocommerce' ),
            'no_file_uploaded' => __( 'No file uploaded.', 'sell-ai-chatbot-for-woocommerce' ),
            'invalid_json_file' => __( 'Invalid JSON file format.', 'sell-ai-chatbot-for-woocommerce' ),
            'settings_imported' => __( 'Settings imported successfully.', 'sell-ai-chatbot-for-woocommerce' ),
            'lock_cleared' => __( 'Lock cleared. You can now start the rebuild.', 'sell-ai-chatbot-for-woocommerce' ),
            'index_sync_done' => __( 'Index synchronisation complete.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'openai_connection_error' => __( 'OpenAI connection error: %s', 'sell-ai-chatbot-for-woocommerce' ),
            'invalid_ai_response' => __( 'Invalid AI response. Please try again.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'synonyms_generated' => __( 'Generated and saved %d synonym pairs.', 'sell-ai-chatbot-for-woocommerce' ),
            'debug_mode_on' => __( 'Search debug mode enabled.', 'sell-ai-chatbot-for-woocommerce' ),
            'debug_mode_off' => __( 'Search debug mode disabled.', 'sell-ai-chatbot-for-woocommerce' ),
            'saving' => _x( 'Saving…', 'saving', 'sell-ai-chatbot-for-woocommerce' ),
            'saved' => __( 'Saved', 'sell-ai-chatbot-for-woocommerce' ),
            'save_error' => __( 'Save error', 'sell-ai-chatbot-for-woocommerce' ),
            'btn_save' => _x( 'Save settings', 'btn_save', 'sell-ai-chatbot-for-woocommerce' ),
            'testing' => __( 'Testing…', 'sell-ai-chatbot-for-woocommerce' ),
            'test_ok' => __( 'Connection OK', 'sell-ai-chatbot-for-woocommerce' ),
            'checking' => __( 'Checking…', 'sell-ai-chatbot-for-woocommerce' ),
            'error_label' => __( 'Error:', 'sell-ai-chatbot-for-woocommerce' ),
            'rebuild_confirm' => __( 'Rebuild the entire index?', 'sell-ai-chatbot-for-woocommerce' ),
            'rebuilding' => __( 'Rebuilding…', 'sell-ai-chatbot-for-woocommerce' ),
            'rebuild_index' => _x( 'Rebuild index', 'rebuild_index', 'sell-ai-chatbot-for-woocommerce' ),
            'syncing' => __( 'Synchronizing…', 'sell-ai-chatbot-for-woocommerce' ),
            'synchronize' => __( 'Synchronize', 'sell-ai-chatbot-for-woocommerce' ),
            'edit' => __( 'Edit', 'sell-ai-chatbot-for-woocommerce' ),
            'delete' => __( 'Delete', 'sell-ai-chatbot-for-woocommerce' ),
            'load_synonym_list' => _x( 'Load synonym list', 'load_synonym_list', 'sell-ai-chatbot-for-woocommerce' ),
            'delete_synonym_confirm' => __( 'Delete this synonym?', 'sell-ai-chatbot-for-woocommerce' ),
            'add' => __( '+ Add', 'sell-ai-chatbot-for-woocommerce' ),
            'save_changes' => __( 'Save changes', 'sell-ai-chatbot-for-woocommerce' ),
            'connected' => __( 'Connected', 'sell-ai-chatbot-for-woocommerce' ),
            'refresh' => __( 'Refresh', 'sell-ai-chatbot-for-woocommerce' ),
            'error_loading_reports' => __( 'Error loading reports.', 'sell-ai-chatbot-for-woocommerce' ),
            'no_reports' => __( 'No reports. Perform a search in the chatbot.', 'sell-ai-chatbot-for-woocommerce' ),
            'candidates' => __( 'candidates / ', 'sell-ai-chatbot-for-woocommerce' ),
            'selected' => __( 'selected', 'sell-ai-chatbot-for-woocommerce' ),
            'tokens' => __( 'Tokens:', 'sell-ai-chatbot-for-woocommerce' ),
            'col_title' => __( 'Title', 'sell-ai-chatbot-for-woocommerce' ),
            'col_score' => __( 'Score', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_api' => __( 'API & Model', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_appearance' => __( 'Appearance & Behaviour', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_advanced' => __( 'Advanced', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_license' => __( 'License', 'sell-ai-chatbot-for-woocommerce' ),
            'section_language' => __( 'Language settings', 'sell-ai-chatbot-for-woocommerce' ),
            'section_ai_prompt' => __( 'AI Prompt', 'sell-ai-chatbot-for-woocommerce' ),
            'field_admin_locale' => __( 'Admin panel language', 'sell-ai-chatbot-for-woocommerce' ),
            'field_widget_locale' => __( 'Widget language', 'sell-ai-chatbot-for-woocommerce' ),
            'field_ai_lang' => __( 'AI response language', 'sell-ai-chatbot-for-woocommerce' ),
            'field_industry' => __( 'Industry template', 'sell-ai-chatbot-for-woocommerce' ),
            'field_tone' => __( 'Response tone', 'sell-ai-chatbot-for-woocommerce' ),
            'tone_friendly' => __( 'Friendly', 'sell-ai-chatbot-for-woocommerce' ),
            'tone_balanced' => _x( 'Balanced', 'tone_balanced', 'sell-ai-chatbot-for-woocommerce' ),
            'tone_passive' => __( 'Passive', 'sell-ai-chatbot-for-woocommerce' ),
            'desc_admin_locale' => __( 'Language for admin panel UI elements, notifications and error messages.', 'sell-ai-chatbot-for-woocommerce' ),
            'desc_widget_locale' => __( 'Language of the chat widget buttons and labels (buttons, placeholders, error messages).', 'sell-ai-chatbot-for-woocommerce' ),
            'desc_ai_lang' => __( 'Force the AI to always respond in this language, regardless of the language the customer writes in.', 'sell-ai-chatbot-for-woocommerce' ),
            'section_triggers' => __( 'Smart Triggers', 'sell-ai-chatbot-for-woocommerce' ),
            'desc_triggers' => __( 'Automatically open the chat at the right moment based on visitor behaviour.', 'sell-ai-chatbot-for-woocommerce' ),
            'field_triggers_enabled' => __( 'Enable smart triggers', 'sell-ai-chatbot-for-woocommerce' ),
            'trigger_scroll_label' => __( 'Scroll depth', 'sell-ai-chatbot-for-woocommerce' ),
            'trigger_scroll_desc' => __( 'Open chat when the visitor scrolls past a set percentage of the page.', 'sell-ai-chatbot-for-woocommerce' ),
            'trigger_exit_label' => __( 'Exit intent', 'sell-ai-chatbot-for-woocommerce' ),
            'trigger_exit_desc' => __( 'Open chat when the cursor moves toward closing the browser tab (desktop only).', 'sell-ai-chatbot-for-woocommerce' ),
            'trigger_return_label' => __( 'Return visitor', 'sell-ai-chatbot-for-woocommerce' ),
            'trigger_return_desc' => __( 'Open chat when a visitor returns to your store within the configured time window.', 'sell-ai-chatbot-for-woocommerce' ),
            'trigger_time_label' => __( 'Time on page', 'sell-ai-chatbot-for-woocommerce' ),
            'trigger_time_desc' => __( 'Open chat after the visitor has spent a set number of seconds on the page.', 'sell-ai-chatbot-for-woocommerce' ),
            'lbl_active' => __( 'Enable', 'sell-ai-chatbot-for-woocommerce' ),
            'lbl_message' => __( 'Message', 'sell-ai-chatbot-for-woocommerce' ),
            'lbl_depth_pct' => __( 'Scroll depth (%)', 'sell-ai-chatbot-for-woocommerce' ),
            'lbl_return_window' => __( 'Return window (days)', 'sell-ai-chatbot-for-woocommerce' ),
            'lbl_seconds' => __( 'Seconds', 'sell-ai-chatbot-for-woocommerce' ),
            'section_ab_test' => __( 'A/B Testing', 'sell-ai-chatbot-for-woocommerce' ),
            'field_ab_test_enabled' => __( 'Enable A/B testing', 'sell-ai-chatbot-for-woocommerce' ),
            'field_ab_test_prompt_b' => __( 'Variant B system prompt', 'sell-ai-chatbot-for-woocommerce' ),
            'desc_ab_test' => __( 'Split new sessions 50/50 between your main prompt (Variant A) and this alternative prompt (Variant B). Results visible in Analytics.', 'sell-ai-chatbot-for-woocommerce' ),
            'field_wishlist' => __( '"Add to wishlist" button', 'sell-ai-chatbot-for-woocommerce' ),
            'desc_wishlist' => __( 'Show a wishlist button in product cards. Requires YITH WooCommerce Wishlist or a compatible plugin.', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_pos_bottom_right' => _x( 'Bottom right', 'opt_pos_bottom_right', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_pos_bottom_left' => _x( 'Bottom left', 'opt_pos_bottom_left', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_lang_auto' => __( 'Auto — match customer\'s language', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_tone_formal' => __( 'Formal', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_tone_casual' => __( 'Casual', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_len_concise' => __( 'Concise', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_len_balanced' => _x( 'Balanced', 'opt_len_balanced', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_len_detailed' => __( 'Detailed', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_mode_passive' => __( 'Passive', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_mode_active' => __( 'Active', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_mode_aggressive' => __( 'Aggressive sales', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_persona_helpful' => __( 'Helpful Assistant (balanced, low-pressure)', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_persona_sales' => __( 'Sales Agent (persuasive, max 1 product, always CTA)', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_persona_expert' => __( 'Expert Advisor (educational, up to 3 products)', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_persona_stylist' => __( 'Stylist / Experience Guide (lifestyle focus)', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_lead_oos' => __( 'Out of stock — show form when product is unavailable', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_lead_after_n' => __( 'After N messages — show form after a number of user messages', 'sell-ai-chatbot-for-woocommerce' ),
            'opt_lead_proactive' => __( 'Proactive — offer the email form once, after the first answer', 'sell-ai-chatbot-for-woocommerce' ),
            'lbl_activate_triggers' => __( 'Activate proactive chat triggers', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_rag' => __( 'Semantic Search (RAG)', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_enrichment' => __( 'AI Enrichment', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_running' => __( 'Running…', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$d, %2$d: value filled in by the plugin */
            'pro_processed' => __( 'Processed %1$d — %2$d remaining…', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_done' => __( 'Done.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_notice_features_inactive' => __( 'Pro features (semantic search, AI enrichment, AI synonyms, Smart Triggers, AI persona, analytics, email reports, settings export / import) are off until you activate your licence key. The free chatbot keeps working.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_enter_key_note_features' => __( 'Enter the licence key from your purchase email to activate Sell.AI Pro on this site. Pro features stay off until the licence is active; the free chatbot keeps working either way.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_lic_offline_note' => __( 'The licence server could not be reached for more than 30 days, so Pro features are paused. Click "Activate licence" to verify your key again.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$d: value filled in by the plugin */
            'pro_done_skipped' => __( 'Done. %1$d item(s) failed repeatedly and were skipped.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_batch_stalled' => __( 'Stopped: the last pass made no progress. Please try again later.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_batch_failed' => __( 'Stopped — no item could be processed: %s', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_batch_no_result' => __( 'the AI service returned no usable result. Check your OpenAI API key and usage limits.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_index_busy' => __( 'Background indexing is running right now. Please try again in a few minutes.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_embeddings_empty' => __( 'OpenAI returned no embedding.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_embeddings_no_text' => __( 'The product has no text to embed.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_error' => __( 'Error. Please try again.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_permission_denied' => __( 'Permission denied.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_not_licensed' => __( 'Sell.AI Pro is not licensed on this site.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_embeddings_unavailable' => __( 'Embeddings engine unavailable.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_enrichment_unavailable' => __( 'Enrichment engine unavailable.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_missing_api_key' => __( 'Add your OpenAI API key in Settings before running this.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_licence_requires_note' => __( 'these tools require an active Pro licence.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_activate_licence_link' => __( 'Activate your licence →', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_rag_card_title' => __( 'Semantic search (RAG)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_rag_desc' => __( 'Builds product embeddings (vectors) via OpenAI, so search understands the meaning of a query — not just exact keyword matches.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_indexed_label' => __( 'Indexed:', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_pending_label' => __( 'Pending:', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_rebuild_embeddings' => __( 'Rebuild embeddings', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_enrichment_card_title' => __( 'AI Enrichment (keywords / synonyms)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_enrichment_desc' => __( 'Generates search keywords and synonyms for every product (in the product\'s own language), which power synonym expansion in the chatbot search.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_enriched_label' => __( 'Enriched:', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_add_openai_key_note' => __( 'Add your OpenAI key in <a href="%s">Settings</a> to run enrichment.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_overwrite_existing' => __( 'Overwrite existing keywords', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_run_enrichment' => __( 'Run AI enrichment', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_reindex_hint' => __( 'After enriching, refresh the keyword index (Search & AI → Search Index → Rebuild index).', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_lic_active_unlocked' => __( 'License active — Sell.AI Pro is unlocked', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_plan_label' => __( 'Plan', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_licensed_to' => __( 'Licensed to', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_sites_used' => __( 'Sites used', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_valid_until' => __( 'Valid until', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_lifetime' => __( 'Lifetime', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_key_label' => __( 'Key', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_deactivate_site' => __( 'Deactivate this site', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_deactivate_note' => __( 'Deactivating frees the slot so you can use the licence on another site.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_enter_key_note' => __( 'Enter the licence key from your purchase email to activate Sell.AI Pro on this site. Until activated, the chatbot stays disabled on the front-end.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_activate_licence_btn' => __( 'Activate licence', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_get_key_note' => __( 'Don\'t have a key yet? <a href="%s" target="_blank" rel="noopener">Get Sell.AI Pro →</a>', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_please_enter_key' => __( 'Please enter your licence key.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_network_error' => __( 'Network error. Please try again.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_reach_server_error' => __( 'Could not reach the licence server. Please try again in a moment.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_licence_not_activated' => __( 'Licence could not be activated.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_licence_activated' => __( 'Licence activated. Sell.AI Pro is now unlocked on this site.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_licence_deactivated' => __( 'Licence deactivated on this site.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_notice_inactive' => __( 'the chatbot is inactive until you activate your licence key.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_notice_activate_now' => __( 'Activate now →', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dependency_notice' => __( 'Sell.AI Chatbot Pro requires the free Sell.AI Chatbot for WooCommerce plugin to be installed and active.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_cron_schedule_display' => __( 'Every 10 minutes (Sell.AI embeddings)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_embedding_rebuild_queued' => __( 'Embedding rebuild queued.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_suffix_days' => __( 'days', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_suffix_seconds' => __( 'seconds', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_syngen_card_title' => __( 'AI Synonym Auto-generate', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_syngen_desc' => __( 'Scans your product categories and tags and suggests alternate names (regional names, slang, abbreviations) for each, adding them straight to the list below.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_syngen_generated_label' => __( 'Generated:', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_run_syngen' => __( 'Generate synonyms', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_syngen_unavailable' => __( 'Synonym generator unavailable.', 'sell-ai-chatbot-for-woocommerce' ),
            'notice_146_title' => __( 'Sell.AI 1.4.6 — new protection settings', 'sell-ai-chatbot-for-woocommerce' ),
            'notice_146_intro' => __( 'Your existing settings were kept. Please review the new protections:', 'sell-ai-chatbot-for-woocommerce' ),
            'notice_146_rate_limits' => __( 'Message rate limits are off (0 = unlimited). We recommend 50 messages per session and 120 per IP address per hour (Settings → Advanced → Rate limiting). If the site is behind Cloudflare, a load balancer or another proxy, all visitors may share one IP address — pass the real visitor IP through the sellai_client_ip filter before enabling the per-IP limit.', 'sell-ai-chatbot-for-woocommerce' ),
            'notice_146_daily_cap' => __( 'New: a site-wide daily limit of AI requests protects your OpenAI budget. It is off on your site (0 = unlimited); we recommend e.g. 1000 per day.', 'sell-ai-chatbot-for-woocommerce' ),
            'notice_146_retention' => __( 'New: automatic deletion of old email leads and conversation history. It is off on your site (0 = keep forever), so no data is deleted; set retention periods in Settings → Advanced → Logs & Data if your privacy policy requires it.', 'sell-ai-chatbot-for-woocommerce' ),
            'notice_review_settings' => __( 'Review settings', 'sell-ai-chatbot-for-woocommerce' ),
            'notice_dismiss' => __( 'Dismiss', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'legacy_prompt_saved' => __( 'Saved from an earlier version: %s — still applied.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'legacy_prompt_persona' => __( 'persona %s', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'legacy_prompt_industry' => __( 'industry %s', 'sell-ai-chatbot-for-woocommerce' ),
            'legacy_prompt_note' => __( 'The free plugin keeps applying the persona and industry template saved before version 1.5.0. The neutral default removes them; the free plugin cannot select them again.', 'sell-ai-chatbot-for-woocommerce' ),
            'legacy_prompt_button' => __( 'Use the neutral default', 'sell-ai-chatbot-for-woocommerce' ),
            'legacy_prompt_done' => __( 'The assistant now uses the neutral default prompt.', 'sell-ai-chatbot-for-woocommerce' ),
            'upgrade_persona_title' => __( 'AI persona & industry templates', 'sell-ai-chatbot-for-woocommerce' ),
            'upgrade_persona_desc' => __( 'Sell.AI Pro lets you choose a sales personality for the assistant (sales agent, expert advisor, stylist) and tailor its questions and advice to your industry with ready-made templates.', 'sell-ai-chatbot-for-woocommerce' ),
            'wiz_step_store' => __( 'Your store', 'sell-ai-chatbot-for-woocommerce' ),
            'wiz_store_title' => __( 'Tell the assistant about your store', 'sell-ai-chatbot-for-woocommerce' ),
            'wiz_store_sub' => __( 'What you sell, shipping, returns, payment, contact — the assistant uses this to answer customer questions.', 'sell-ai-chatbot-for-woocommerce' ),
            'wiz_store_label' => __( 'Store information', 'sell-ai-chatbot-for-woocommerce' ),
            'wiz_store_placeholder' => __( 'We sell handmade ceramics and kitchenware.
Free shipping on orders over 50 EUR.
Returns accepted within 30 days.', 'sell-ai-chatbot-for-woocommerce' ),
            'wiz_store_hint' => __( 'Optional. You can change it later in Settings → Advanced → Store FAQ.', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_persona' => __( 'Persona & industry', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_persona_requires_licence' => __( 'the AI persona and industry templates require an active Pro licence.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_persona_card_title' => __( 'AI persona & industry', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_persona_desc' => __( 'Choose how the assistant sells and tailor its questions and advice to your industry. Applied to every chat answer.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_field_persona' => __( 'AI persona', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_persona_field_desc' => __( 'Sets the tone, whether every answer ends with a call to action, and how many products are shown per answer.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_industry_none' => __( '— No template —', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_industry_desc' => __( 'Adds industry know-how: which questions to ask first (size, vehicle, skin type…), which product attributes matter and which cross-sells make sense.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_persona_instructions' => __( 'Extra persona instructions', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'pro_persona_instructions_desc' => __( 'Optional. How the persona should speak or behave, e.g. "Address customers informally" or "Mention our 2-year warranty". Plain text, up to %d characters.', 'sell-ai-chatbot-for-woocommerce' ),
            'field_length' => __( 'Response length', 'sell-ai-chatbot-for-woocommerce' ),
            'field_sales_mode' => __( 'Sales mode', 'sell-ai-chatbot-for-woocommerce' ),
            'desc_sales_mode' => __( 'Passive: answers questions without pushing products. Active: recommends products naturally (default). Aggressive sales: recommends products in every answer and ends with a call to action.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$s, %2$d: value filled in by the plugin */
            'notice_daily_cap_hit' => __( 'Sell.AI: the daily AI request limit was reached on %1$s (%2$d requests) — the chat was paused until midnight UTC. You can raise the limit in Settings.', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_pro_analytics' => _x( 'Analytics', 'tab_pro_analytics', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_requires_licence' => __( 'the analytics dashboard requires an active Pro licence.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_period' => __( 'Period', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_preview_api_key_skipped' => __( 'The file contains an OpenAI API key. It will not be imported: only an administrator can replace the API key. The key saved on this site stays.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$s, %2$s, %3$s: value filled in by the plugin */
            'pro_update_needs_free' => __( 'Sell.AI Chatbot Pro %1$s is available, but it needs Sell.AI Chatbot for WooCommerce %2$s or newer (installed: %3$s). Update Sell.AI Chatbot first; the Pro update is offered afterwards.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_last_7_full' => __( 'Last 7 days (to yesterday)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_last_30_full' => __( 'Last 30 days (to yesterday)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_last_90_full' => __( 'Last 90 days (to yesterday)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_db_pending' => __( 'Database update pending — it runs automatically; reload in a minute. Experiments can start once it has run.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'pro_ab_msg_apply_wait' => __( 'Too early to apply a winner: an experiment must run at least %d days with enough data per variant, or reach its end date. Nothing was changed.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$s, %2$d: value filled in by the plugin */
            'pro_ab_apply_wait_date' => __( 'Available from %1$s, or on the end date: a winner is applied only after at least %2$d days with enough data per variant.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_decide_note' => __( 'Checking results repeatedly can show false winners — decide at the planned end.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$d, %2$s: value filled in by the plugin */
            'pro_ab_note_planned_end' => __( '"Apply the winner" is offered at the planned end: on the end date, or after at least %1$d days with %2$s conversations per variant.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_help_ip' => __( 'With a persistent object cache (Redis, Memcached) impressions are also limited per IP address and hour. Behind Cloudflare, a load balancer or another proxy all visitors may share one IP address — provide the real visitor IP with the sellai_client_ip filter.', 'sell-ai-chatbot-for-woocommerce' ),
            'api_key_admin_only' => __( 'Only an administrator can change the API key.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_custom' => __( 'Custom range', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_from' => _x( 'From', 'pro_an_from', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_to' => _x( 'To', 'pro_an_to', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_apply' => __( 'Apply', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$s, %2$s, %3$s, %4$s: value filled in by the plugin */
            'pro_an_range_note' => __( '%1$s – %2$s, compared with %3$s – %4$s', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_previous' => __( 'Previous period:', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_vs_prev' => __( 'vs previous period', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_new' => __( 'new', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_no_change' => __( 'no change', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_pp' => __( 'pp', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_conversations' => __( 'Conversations', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_messages' => __( 'Messages', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_avg_messages' => __( 'Messages per conversation', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_leads' => __( 'Leads captured', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_lead_rate' => __( 'Lead conversion rate', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_recommendations' => __( 'Product recommendations shown', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_clicks' => __( 'Product clicks', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_ctr' => __( 'Click-through rate', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_add_to_cart' => __( 'Add to cart from chat', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_orders' => __( 'Chat-assisted orders', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_revenue' => __( 'Chat-assisted revenue', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_cost' => __( 'Estimated OpenAI cost', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_cost_per_conv' => __( 'Cost per conversation', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_searches' => __( 'Product searches', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_kpi_zero_rate' => __( 'Zero-result rate', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_chart_conversations' => __( 'Conversations per day', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_chart_leads' => __( 'Leads per day', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_chart_revenue' => __( 'Chat-assisted revenue per day', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_chart_unavailable' => __( 'The chart could not be displayed.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_top_products' => __( 'Top recommended products', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_top_clicked' => __( 'Most clicked products', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_top_queries' => __( 'Top search queries', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_zero_queries' => __( 'Searches with no results', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_top_questions' => __( 'Most frequent customer questions', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_product' => __( 'Product', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_shown' => __( 'Shown', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_clicks' => __( 'Clicks', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_ctr' => __( 'CTR', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_add_to_cart' => __( 'Add to cart', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_query' => __( 'Query', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_searches' => __( 'Searches', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_zero' => __( 'No results', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_question' => __( 'First message', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_conversations' => __( 'Conversations', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'pro_an_deleted_product' => __( 'Deleted product #%d', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_no_data' => __( 'No data for this period.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_export_csv' => _x( 'Export CSV', 'pro_an_export_csv', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_leads_export_title' => __( 'Export leads', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$s, %2$s: value filled in by the plugin */
            'pro_an_leads_export_desc' => __( 'Leads captured from %1$s to %2$s, with name, status, context, consent time and chat session.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_leads_export_btn' => __( 'Export leads (CSV)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_note_logging_off' => __( 'Conversation logging is off: the estimated cost and the most frequent questions need logged messages. Turn logging on in Settings → Advanced.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'pro_an_note_attribution_paid' => __( 'Chat-assisted orders are orders placed within %d days after a chat in the same browser. Only paid and on-hold orders count; refunds are subtracted, and cancelled, failed or refunded orders drop out.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_per_currency' => __( 'per currency — several currencies are not added up', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_an_note_cost' => __( 'The cost is an estimate for chat answers from the logged token usage and the list prices of the current model (%s). Your OpenAI usage page shows the exact amount.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_note_tracking' => __( 'Product clicks and search statistics are recorded from Sell.AI Chatbot 1.5.0 on; earlier days show no data for them.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_note_cache' => __( 'Figures are refreshed every 10 minutes.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_invalid_export' => __( 'Unknown export.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_subject_weekly' => __( 'Sell.AI weekly report', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_subject_daily' => __( 'Sell.AI daily report', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_test_prefix' => __( '[Test]', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_weekly_report' => __( 'Weekly report', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_daily_report' => __( 'Daily report', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_dg_compared' => __( 'Compared with %s', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_previous' => __( 'previous', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_no_activity_week' => __( 'No chatbot activity last week.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_no_activity_day' => __( 'No chatbot activity yesterday.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_new_leads' => _x( 'New leads', 'pro_dg_new_leads', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_no_leads' => __( 'No new leads.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'pro_dg_more_leads' => __( 'and %d more', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_view_leads' => __( 'View all leads', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_top_questions' => __( 'Top customer questions', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_no_questions' => __( 'No questions in this period.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_logging_off' => __( 'Conversation logging is off, so questions are not recorded.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_zero_searches' => __( 'Searches with no results', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_no_zero' => __( 'Every search found products.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'pro_dg_times' => __( '%d×', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_open_analytics' => __( 'Open the analytics dashboard', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_dg_footer' => __( 'You receive this report because it is enabled in Sell.AI → Settings → Email reports on %s. Change the recipients or turn it off there.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_privacy' => __( 'This email contains personal data of your customers (names and email addresses of leads). Do not forward it outside your team.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_unnamed' => __( '(no name)', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_pro_reports' => __( 'Email reports', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_sending' => __( 'Sending…', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_test_failed' => __( 'The test report could not be sent.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_no_recipients' => __( 'Enter at least one valid email address.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_dg_test_sent' => __( 'Test report sent to %s.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_policy_text' => __( 'Our store staff receive a regular email report about the AI shopping assistant. If you left your name and email address in the chat form, they are included in this report. It is sent through our website\'s email service to the store staff only.', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_pro_transfer' => __( 'Export / Import', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_err_no_file' => __( 'Choose a settings file to import.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_tr_err_too_large' => __( 'The file is too large (maximum %s).', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_err_upload' => __( 'The file could not be uploaded. Please try again.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_err_empty' => __( 'The file is empty.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_err_json' => __( 'The file is not valid JSON.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_err_format' => __( 'This is not a Sell.AI settings file.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_err_schema' => __( 'The file has no valid format version.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_err_newer' => __( 'The file was created by a newer version of Sell.AI Pro. Update the plugin and try again.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_err_no_settings' => __( 'The file contains no settings.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_err_expired' => __( 'The uploaded file has expired. Upload it again.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_err_no_backup' => __( 'There is no backup to restore.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_empty_value' => __( '(empty)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_requires_licence' => __( 'email reports require an active Pro licence.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_card_title' => __( 'Email reports', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_desc' => __( 'Get the key figures of the chatbot by email: conversations, leads, chat-assisted orders and revenue, product clicks and the estimated cost compared with the previous period, the new leads, the most frequent questions and searches with no results.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_field_enabled' => __( 'Send reports', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_enable_label' => __( 'Email a report about the chatbot', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_field_frequency' => __( 'Frequency', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_daily' => __( 'Daily — yesterday\'s figures', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_weekly' => __( 'Weekly — last week\'s figures, sent on Monday', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_field_hour' => __( 'Send at', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_dg_hour_desc' => __( 'Site time zone (%s). WP-Cron sends the report with the first visit after this time.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_field_recipients' => __( 'Recipients', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$d, %2$s: value filled in by the plugin */
            'pro_dg_recipients_desc' => __( 'Email addresses separated by commas (up to %1$d). Invalid addresses are removed when you save. Empty: the site admin email (%2$s).', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_field_empty' => __( 'Quiet periods', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_send_empty_label' => __( 'Also send the report when there was no activity', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_privacy_note' => __( 'Privacy: the report contains the names and email addresses of new leads. Send it only to people who may process this data, and mention it in your privacy policy (a suggested text is added to Settings → Privacy while reports are on).', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_send_test' => __( 'Send test report now', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_test_desc' => __( 'Sends the report of the last period to the addresses above right away, even without activity. Save your settings to schedule the reports.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_dg_next_run' => __( 'Next report: %s.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_dg_off' => __( 'Reports are off.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_dg_last_period' => __( 'Last period handled: %s.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'pro_tr_done' => __( 'Settings imported: %d settings changed. The previous settings were kept as a backup.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_done_none' => __( 'Nothing to import: the file has the same settings as this site.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_restored' => __( 'The previous settings were restored.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_cancelled' => __( 'Import cancelled. Nothing was changed.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_requires_licence' => __( 'settings export and import require an active Pro licence.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_preview_title' => __( 'Review the import', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_same_site' => __( 'Exported from this site', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_other_site' => __( 'Exported from another site', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$d, %2$d: value filled in by the plugin */
            'pro_tr_preview_count' => __( '%1$d settings will change; %2$d are already the same.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_col_setting' => __( 'Setting', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_col_current' => __( 'Current value', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_col_new' => __( 'New value', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_preview_none' => __( 'The file has the same settings as this site. Nothing will change.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_preview_api_key' => __( 'The file contains an OpenAI API key; it will replace the key saved on this site.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_preview_ignored' => __( 'Ignored (unknown on this site, not importable or invalid):', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_preview_note' => __( 'Settings that are not in the file keep their current value. Your licence key, the uninstall setting and statistics are never changed by an import.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_apply' => __( 'Import these settings', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_cancel' => __( 'Cancel', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_export_title' => __( 'Export settings', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_export_desc' => __( 'Download the chatbot settings of this site as a JSON file (free and Pro settings: chat, design, prompt, limits, lead capture, Smart Triggers, persona, email reports, guided selling). Your licence key, statistics, conversations, leads and the uninstall setting are not included.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_include_key' => __( 'Include the OpenAI API key', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_include_key_warning' => __( 'Warning: anyone with the file can then use your OpenAI account. Keep the file private and delete it after the import.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_export_btn' => __( 'Download settings (JSON)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_import_title' => __( 'Import settings', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_import_desc' => __( 'Upload a settings file exported from Sell.AI Pro (JSON, up to 1 MB). You will see every change before anything is saved; settings missing from the file keep their value.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_upload_btn' => __( 'Upload and review', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_backup_title' => __( 'Previous settings', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_tr_backup_desc' => __( 'The settings from before the last import (%s) are kept. Restoring them replaces the current settings, so changes made since then are lost.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_restore_confirm' => __( 'Restore the settings from before the last import?', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_tr_restore_btn' => __( 'Restore previous settings', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_pro_guided' => __( 'Guided selling', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_requires_licence' => __( 'intent detection and guided selling require an active Pro licence.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_intent_title' => __( 'Intent detection', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_intent_desc' => __( 'The assistant recognises whether a customer is browsing, comparing, deciding or ready to buy, and adjusts its recommendations to that stage. The stage comes with the normal chat answer — no extra OpenAI request.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_intent_enable' => __( 'Detect the customer\'s purchase stage', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_stages_note' => __( 'Stages: browsing → comparing → deciding → ready to buy. Analytics shows the share of each stage.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_guided_title' => __( 'Guided selling', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_guided_desc' => __( 'When a customer does not know exactly what they need, the assistant asks a few short questions — one per message, with answers to tap — and then recommends products with a reason tied to the answers.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_guided_enable' => __( 'Ask clarifying questions when a request is vague', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_max_questions' => __( 'Questions per conversation', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_max_questions_desc' => __( 'At most this many clarifying questions per conversation; then the assistant recommends products. 0 = never ask.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_hints_title' => __( 'What to ask about, per category', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'pro_gs_hints_desc' => __( 'Optional. Topics for the clarifying questions in each category, e.g. "budget, size, purpose". Empty: the AI decides. Plain text, up to %d characters per category.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_col_category' => __( 'Category', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_col_hints' => __( 'Ask about', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_hints_placeholder' => __( 'e.g. budget, size, purpose', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_suggest' => __( 'Suggest from attributes', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_suggesting' => __( 'Looking up attributes…', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_suggest_none' => __( 'No product attributes found in this category.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_suggest_error' => __( 'Could not load the attributes. Please try again.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_no_categories' => __( 'No product categories yet.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'pro_gs_more_categories' => __( 'Only the first %d categories are listed.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_intent_title' => __( 'Intent distribution', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_intent_desc' => __( 'Purchase stage each conversation of this period reached (the last detected stage); "Ordered" = a chat-assisted order followed.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_stage_browsing' => __( 'Browsing', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_stage_comparing' => __( 'Comparing', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_stage_deciding' => __( 'Deciding', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_stage_ready' => __( 'Ready to buy', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_stage_ordered' => __( 'Ordered', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_stage' => __( 'Stage', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_share' => __( 'Share', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_an_intent_unclassified' => __( '%s conversations without a detected stage (intent detection off, or before it was turned on) are not included.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_guided_title' => __( 'Guided selling', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_guided_desc' => __( 'Conversations in which the assistant asked at least one clarifying question, compared with the others. Rates: share of conversations with an add to cart from the chat / a chat-assisted order.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_guided_row' => __( 'With clarifying questions', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_unguided_row' => __( 'Without clarifying questions', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_cart_rate' => _x( 'Add-to-cart rate', 'pro_an_col_cart_rate', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_col_order_rate' => _x( 'Order rate', 'pro_an_col_order_rate', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_an_note_stages' => __( 'Purchase stages and clarifying questions are recorded from Sell.AI Chatbot 1.5.0 on, while intent detection and guided selling are on (Settings → Guided selling).', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_notice_title' => __( 'New in Sell.AI Pro:', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_notice' => __( 'purchase-stage detection and guided selling. The assistant adapts to whether a customer is browsing, comparing, deciding or ready to buy, and asks short questions with tap-to-answer buttons when a request is vague. Both are off on this site until you enable them.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_gs_notice_link' => __( 'Enable in Settings → Guided selling', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %d: value filled in by the plugin */
            'pro_ab_default_name' => __( 'Experiment #%d', 'sell-ai-chatbot-for-woocommerce' ),
            'tab_pro_ab' => __( 'A/B testing', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_var_welcome' => __( 'Welcome message', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_var_persona' => __( 'AI persona', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_metric_cart' => _x( 'Add-to-cart rate', 'pro_ab_metric_cart', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_metric_order' => _x( 'Order rate', 'pro_ab_metric_order', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_metric_lead' => __( 'Lead rate', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_status_draft' => __( 'Draft', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_status_running' => __( 'Running', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_status_paused' => __( 'Paused', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_status_ended' => __( 'Ended', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_saved' => __( 'Experiment saved.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_saved_split' => __( 'Experiment saved. The traffic split must be whole percentages adding up to 100 — an equal split is used.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_locked' => __( 'A started experiment cannot be edited. End it and create a new one.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_started' => __( 'Experiment started. New visitors are now split between the variants.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_paused' => __( 'Experiment paused. Visitors see your normal settings until you resume it.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_resumed' => __( 'Experiment resumed.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_ended' => __( 'Experiment ended. Its results are kept below; your settings were not changed.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_applied' => __( 'Experiment ended and the winning variant was applied to your settings. The previous settings can be restored on System → Export / Import.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_apply_failed' => __( 'Experiment ended, but the winning variant could not be applied. Your settings were not changed.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_no_winner' => __( 'There is no significant winner yet, so nothing was applied.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_deleted' => __( 'Draft deleted.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_invalid' => __( 'The experiment cannot start yet — see the problems listed below.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_past_end' => __( 'The end date has passed. End the experiment, or save a later end date before starting.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_bad_status' => __( 'This action is not possible in the experiment\'s current status.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_none' => __( 'There is no current experiment.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_err_empty_welcome' => __( 'Every variant needs a welcome message.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_err_identical' => __( 'The variants are identical — change at least one of them.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_err_persona' => __( 'Testing the persona needs Sell.AI Chatbot 1.5.0 or newer.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_err_past_end' => __( 'The end date is in the past.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_requires_licence' => __( 'A/B testing requires an active Pro licence. While the licence is not active, visitors see your normal settings; experiment data is kept.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_ab_variant_control' => __( 'Variant %s (control)', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_ab_variant' => __( 'Variant %s', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_extra_instructions' => __( 'extra instructions', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_col_variant' => __( 'Variant', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_col_impressions' => __( 'Impressions', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_col_open_rate' => __( 'Open rate', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_col_orders' => __( 'Orders', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_col_revenue' => _x( 'Revenue', 'pro_ab_col_revenue', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_col_uplift' => __( 'Uplift vs A', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_col_significance' => __( 'Significance', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_winner_badge' => __( 'Winner', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_not_enough' => __( 'Not enough data yet', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_significant' => __( 'significant', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_not_significant' => __( 'not significant', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$s, %2$s: value filled in by the plugin */
            'pro_ab_verdict_collecting' => __( 'Not enough data yet: each variant needs at least %1$s conversations before a winner can be declared (now %2$s).', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_verdict_control' => __( 'The control (A) is significantly better than every other variant: keep your current settings.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$s, %2$s, %3$s, %4$s, %5$s, %6$s: value filled in by the plugin */
            'pro_ab_verdict_winner' => __( '%1$s wins: %2$s %3$s vs %4$s for A (%5$s, %6$s).', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_ab_verdict_none' => __( 'No significant difference yet (needs p < %s). Keep the experiment running, or end it without changing your settings.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_new_title' => __( 'New experiment', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_intro' => __( 'Test two or three versions of the welcome message or of the AI persona on real visitors. Each visitor is assigned one version at random and keeps it; the results show which version leads to more add-to-carts, orders or leads. One experiment runs at a time. Nothing changes for visitors until you start it.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_field_name' => __( 'Name', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_name_placeholder' => __( 'e.g. Short vs. friendly welcome', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_field_variable' => __( 'What to test', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_variable_desc' => __( 'Persona: the variant\'s persona and extra instructions replace your saved ones for visitors in that variant; the industry template stays.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_field_metric' => __( 'Primary metric', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_metric_desc' => __( 'Share of conversations with at least one add to cart from the chat / a chat-assisted order / a captured lead. The winner is decided on this metric.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_field_end' => __( 'End date (optional)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_end_desc' => __( 'After this day visitors see your normal settings again. The start date is set when you start the experiment.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_field_instructions' => __( 'Extra persona instructions (optional)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_field_split' => __( 'Traffic share (%)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_use_c' => __( 'Add a third variant (C)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_split_desc' => __( 'Traffic shares are whole percentages adding up to 100 (equal by default). Variant A is the control — it starts with your current settings.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_save_draft' => __( 'Save draft', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_start' => __( 'Start experiment', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_confirm_delete' => __( 'Delete this draft?', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_delete' => __( 'Delete draft', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_start_note' => __( 'Starting saves the form first; if something is wrong, the experiment stays a draft and the problems are listed. A started experiment can no longer be edited.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_confirm_start' => __( 'Save and start the experiment now? Once started it can no longer be edited.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_msg_split_not_started' => __( 'Draft saved but not started: the traffic split must be whole percentages adding up to 100, so an equal split was put in. Check it and start again.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_freeze_note' => __( 'Results are frozen when the experiment ends (also automatically on its end date, without applying a winner): chat-assisted orders placed afterwards are not added, even within the attribution window.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_ab_notice_ended' => __( 'A/B test "%s" ended on its end date. Its results are kept; no winner was applied.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_notice_link' => __( 'See results', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_status_end_reached' => __( 'End date reached', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_started' => __( 'Started', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_ends' => __( 'Ends', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_no_end' => __( 'when you end it', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_split' => __( 'Traffic split', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_inactive_note' => __( 'Visitors see your normal settings and no new data is collected until the experiment runs again.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_pause' => __( 'Pause', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_resume' => __( 'Resume', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_confirm_end' => __( 'End the experiment? Its results are kept; your settings are not changed.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_end' => __( 'End experiment', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_confirm_apply' => __( 'End the experiment and write the winning variant into your settings? The current settings are kept as a backup.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_end_apply' => __( 'End experiment & apply winner', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_apply_disabled' => __( 'Available once a variant wins significantly.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_ab_chart_title' => __( '%s per variant (cumulative, by day)', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_archive_title' => __( 'Ended experiments', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_ab_applied_badge' => __( '%s applied', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %s: value filled in by the plugin */
            'pro_ab_winner_letter' => __( 'Winner: %s', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_note_assign' => __( 'Visitors are assigned in their browser, so cached pages work: the cookie sellai_ab stores only the experiment number and the variant letter, until the experiment ends (at most 30 days).', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_note_counts' => __( 'Impressions: visitors shown the widget with a variant, counted once per visitor and day. Conversations: chats started in the variant. Open rate = conversations / impressions. Leads, add to cart and orders are counted for those conversations.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: %1$s, %2$s: value filled in by the plugin */
            'pro_ab_note_stats' => __( 'Significance: two-proportion z-test of each variant against A on the primary metric (two-sided). A winner is shown only with at least %1$s conversations per variant and p < %2$s (with three variants 0.025 per comparison).', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_note_orders' => __( 'Chat-assisted orders count paid and on-hold orders minus refunds, like the Analytics tab. Orders placed after an experiment ends are not added to its final results.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_ab_note_export' => __( 'Experiments are not part of the settings export. The last 10 ended experiments are kept with their final numbers.', 'sell-ai-chatbot-for-woocommerce' ),
            // Sell.AI Pro 6.0: knowledge base (free 2.0).
            'pro_table_error' => __( 'The embeddings table cannot be used, so nothing can be indexed. Database error:', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_kb_table_error' => __( 'The table for the knowledge base vectors could not be created.', 'sell-ai-chatbot-for-woocommerce' ),

            'pro_kb_title' => __( 'Pro: semantic search in the knowledge base', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_kb_need_license' => __( 'Activate your Sell.AI Pro licence to find the right part of long pages by meaning, and to import edited pages again automatically.', 'sell-ai-chatbot-for-woocommerce' ),
            /* translators: 1: indexed parts, 2: all parts */
            'pro_kb_coverage' => __( 'Parts indexed for semantic search: %1$s of %2$s.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_kb_desc' => __( 'For long knowledge bases the assistant gets the parts closest in meaning to the question ("can I send it back?" finds the returns page). Edited pages are imported again automatically and all pages are checked once a week.', 'sell-ai-chatbot-for-woocommerce' ),
            'pro_kb_index_now' => __( 'Index now', 'sell-ai-chatbot-for-woocommerce' ),
        ];
    }

    /* ── Locales ────────────────────────────────────────────────────── */

    /**
     * Chat widget locale: the site language (multilingual plugins switch it
     * per page). Since 2.0 there is no language setting; the
     * 'sellai_widget_locale' filter can force one.
     */
    public static function get_locale(): string {
        /**
         * Filters the language of the chat widget texts.
         *
         * @since 2.0.0
         *
         * @param string $locale Site locale.
         */
        return (string) apply_filters( 'sellai_widget_locale', get_locale() );
    }

    /**
     * Admin panel locale: the language of the user's WordPress profile
     * (Users → Profile → Language). Since 2.0 there is no separate setting.
     */
    public static function get_admin_locale(): string {
        return determine_locale();
    }

    /* ── Chat widget ────────────────────────────────────────────────── */

    public static function get( string $key ): string {
        $all = self::get_all();
        return $all[ $key ] ?? $key;
    }

    public static function get_all(): array {
        return self::map( 'widget', self::get_locale() );
    }

    /* ── Admin panel ────────────────────────────────────────────────── */

    /** Alias for get_admin() with a fallback, used for admin labels. */
    public static function ui( string $key, string $default = '' ): string {
        $all = self::get_admin_all();
        if ( isset( $all[ $key ] ) ) return $all[ $key ];
        return '' !== $default ? $default : $key;
    }

    public static function get_admin( string $key ): string {
        $all = self::get_admin_all();
        return $all[ $key ] ?? $key;
    }

    public static function get_admin_all(): array {
        return self::map( 'admin', self::get_admin_locale() );
    }

    /**
     * Admin panel in the admin_locale language: loads that .mo file for the
     * whole text domain, so __() in the admin views follows the setting too.
     * Runs on init in the admin panel (not for chat requests).
     */
    public static function apply_admin_locale(): void {
        // 2.0: the admin panel follows the user's profile language; the 1.x
        // admin_locale setting is no longer used. Kept for add-ons calling it.
    }

    /* ── Translation ────────────────────────────────────────────────── */

    /**
     * Translated map of one source (widget or admin) for a locale.
     */
    private static function map( string $type, string $locale ): array {
        $cache_key = $type . '|' . $locale;
        if ( isset( self::$cache[ $cache_key ] ) ) return self::$cache[ $cache_key ];

        $translator = self::translator( $locale );
        if ( null !== $translator ) {
            self::$active = $translator;
            add_filter( 'gettext_' . self::DOMAIN, [ __CLASS__, 'filter_gettext' ], 99, 2 );
            add_filter( 'gettext_with_context_' . self::DOMAIN, [ __CLASS__, 'filter_gettext_context' ], 99, 3 );
        }
        $map = 'admin' === $type ? self::admin_source() : self::widget_source();
        if ( null !== $translator ) {
            remove_filter( 'gettext_' . self::DOMAIN, [ __CLASS__, 'filter_gettext' ], 99 );
            remove_filter( 'gettext_with_context_' . self::DOMAIN, [ __CLASS__, 'filter_gettext_context' ], 99 );
            self::$active = null;
        }

        if ( 'widget' === $type ) {
            /**
             * Filter the chat widget strings.
             *
             * @param array  $map    Key => text.
             * @param string $locale Widget locale.
             */
            $map = (array) apply_filters( 'sellai_widget_strings', $map, $locale );
        }
        self::$cache[ $cache_key ] = $map;
        return $map;
    }

    /**
     * How to translate for a locale: null = the loaded text domain,
     * false = English, MO = that .mo file.
     *
     * @return MO|false|null
     */
    private static function translator( string $locale ) {
        if ( 'en' === $locale || 0 === strpos( $locale, 'en_' ) ) {
            return 0 === strpos( self::active_locale(), 'en' ) ? null : false;
        }
        if ( $locale === self::active_locale() ) {
            // Translations come from WordPress (translate.wordpress.org or languages/).
            __( 'Online', self::DOMAIN ); // phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction -- triggers just-in-time loading.
            if ( is_textdomain_loaded( self::DOMAIN ) ) return null;
        }
        if ( ! array_key_exists( $locale, self::$mo ) ) {
            $file = self::mo_file( $locale );
            $mo   = false;
            if ( $file && class_exists( 'MO' ) ) {
                $mo = new MO();
                if ( ! $mo->import_from_file( $file ) ) $mo = false;
            }
            self::$mo[ $locale ] = $mo;
        }
        // No translation for that language: English.
        return self::$mo[ $locale ] ?: false;
    }

    /** Locale the text domain is loaded in right now. */
    private static function active_locale(): string {
        return self::$forced ?: determine_locale();
    }

    /**
     * .mo file for a locale: WordPress languages folder first (translations
     * from translate.wordpress.org), then the plugin's languages folder, then
     * another variant of the same language (de_AT → de_DE).
     */
    private static function mo_file( string $locale ): string {
        $locale = preg_replace( '/[^A-Za-z_]/', '', $locale );
        if ( '' === $locale ) return '';
        $dirs = [ WP_LANG_DIR . '/plugins/', dirname( __DIR__ ) . '/languages/' ];
        foreach ( $dirs as $dir ) {
            $file = $dir . self::DOMAIN . '-' . $locale . '.mo';
            if ( is_readable( $file ) ) return $file;
        }
        $lang = strtolower( substr( $locale, 0, 2 ) );
        foreach ( $dirs as $dir ) {
            $found = glob( $dir . self::DOMAIN . '-' . $lang . '_*.mo' );
            if ( $found ) return $found[0];
            $file = $dir . self::DOMAIN . '-' . $lang . '.mo';
            if ( is_readable( $file ) ) return $file;
        }
        return '';
    }

    /** @internal gettext filter while a map is built. */
    public static function filter_gettext( $translation, $text ) {
        if ( false === self::$active ) return $text;
        if ( self::$active instanceof MO ) return self::$active->translate( $text );
        return $translation;
    }

    /** @internal gettext_with_context filter while a map is built. */
    public static function filter_gettext_context( $translation, $text, $context ) {
        if ( false === self::$active ) return $text;
        if ( self::$active instanceof MO ) return self::$active->translate( $text, $context );
        return $translation;
    }

    /* ── Choices ────────────────────────────────────────────────────── */

    public static function available_locales(): array {
        return [
            'auto'  => 'Auto (WordPress locale)',
            'en'    => 'English',
            'pl_PL' => 'Polish (Polski)',
            'de_DE' => 'German (Deutsch)',
            'fr_FR' => 'French (Français)',
            'es_ES' => 'Spanish (Español)',
            'it_IT' => 'Italian (Italiano)',
            'nl_NL' => 'Dutch (Nederlands)',
            'cs_CZ' => 'Czech (Čeština)',
            'pt_PT' => 'Portuguese (Português)',
            'sv_SE' => 'Swedish (Svenska)',
        ];
    }

    public static function available_admin_locales(): array {
        return [
            ''      => __( 'WordPress default', 'sell-ai-chatbot-for-woocommerce' ),
            'en'    => 'English',
            'pl_PL' => 'Polish (Polski)',
            'de_DE' => 'German (Deutsch)',
            'fr_FR' => 'French (Français)',
            'es_ES' => 'Spanish (Español)',
            'it_IT' => 'Italian (Italiano)',
        ];
    }
}
