=== Sell.AI Chatbot for WooCommerce ===
Contributors: creatywniwsiecipl
Tags: woocommerce, chatbot, ai, openai, product search
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI-powered sales chatbot for WooCommerce. Helps customers find products, captures leads, and drives conversions — powered by your own OpenAI API key.

== Description ==

**Sell.AI** is an AI sales assistant that lives in a chat widget on your WooCommerce store. Customers describe what they're looking for in plain language, and the chatbot searches your product catalog, shows interactive product cards, and helps them buy — without leaving the chat.

= How it works =

1. A customer opens the chat and types what they need — in any language.
2. Sell.AI searches your WooCommerce catalog using fast keyword-based search.
3. The chatbot responds with a helpful answer and interactive product cards (image, price, stock, Add to Cart).
4. The customer adds products to cart directly from the chat.

= What's included in the free version =

**AI Chat Widget**

* Streaming responses (SSE) — answers appear word by word, just like ChatGPT
* Works with any OpenAI model you configure: gpt-5, gpt-5-mini, and others
* Customers use their own natural language — any language, no setup required
* Conversation history for logged-in users across sessions
* Up to 4 quick questions as buttons (e.g. "Show me your bestsellers")
* Welcome screen with your products (best sellers, featured, on sale, newest or chosen) and an optional AI notice
* Follow-up questions under each answer, "Thinking… / Searching the shop…" states and a stop button
* Thumbs up / down ratings with comments, shown in the admin panel
* Larger window button on computers, tall bottom sheet on phones

**Product Search**

* Real-time keyword search across your full WooCommerce catalog
* Handles SKU lookups and product code queries
* Detects bulk order requests ("5x SKU-123 and 10x SKU-456")
* Reads current cart context to make relevant suggestions
* Product blacklist and whitelist controls
* Wishlist integration (YITH WooCommerce Wishlist and compatible plugins)

**Product Cards**

* Rich product cards: thumbnail, name, price, stock status
* Product carousel with a cart button on each photo (or a list)
* One-click Add to Cart with quantity selector
* Supports WooCommerce variable products and product variations
* Compatible with WooCommerce block-based cart and checkout (HPOS)

**Contact form and enquiries**

* When a customer needs a person (an order question, a custom or bulk order, a product that is out of stock), the chat offers a short contact form, filled in from the conversation
* Customers leave a name and a phone number or e-mail address; a phone number or e-mail typed in the chat becomes a one-tap enquiry and is not sent to OpenAI
* E-mail to you with an AI summary of the conversation ("Reply" answers the customer), optional confirmation e-mail to the customer
* Enquiries tab with statuses (new / contacted / done / closed), notes, the conversation and CSV export; "missed contacts" shows customers who wanted contact but sent no enquiry

**Knowledge base**

* Import pages of your site (shipping, returns, terms, FAQ, about us …) or write your own entries; the parts matching each question go to the AI
* Edited pages are marked as changed and imported again with one click
* Shipping costs, free shipping threshold, payment methods and store address read from WooCommerce, always current

**Customization**

* Five widget styles: Classic, Soft, Minimal, Bold and Glass, all in your colour
* Chat button with a label ("Ask AI") or round, chat icon (6 built-in icons or your own image), position, window size (Compact / Standard / Large / Custom)
* Custom welcome message and placeholder text
* Hide chatbot on specific pages (page IDs or URLs)
* Shortcodes: `[sellai_chatbot]` (a search bar in the page content that opens the answers below it), `[sellai_fullpage]` (a full-page shopping assistant) and `[sellai_recommendations]` (products picked for the visitor with "Add to cart" and "Ask AI")
* Store FAQ textarea — AI uses this to answer shipping/returns questions
* Response tone (formal / friendly / casual), response length and sales mode (passive / active / aggressive)
* Custom system prompt instructions
* Forbidden topics list

**Admin Panel**

* Native WordPress look, one "Sell.AI" menu with tabs: Start, Enquiries, Conversations, Analytics, Search & AI, Settings, System (the same layout as the other Sell.AI plugins)
* Start: setup checklist, new enquiries, conversations and chat-assisted sales
* Conversations: one row per conversation, the full transcript, viewed products and enquiries
* Search index management (rebuild, reconcile, status)
* Synonym manager for search accuracy
* Diagnostics page: PHP/WC version, DB tables, cron status, API connection test
* Setup wizard for first-time configuration

**Privacy & Data**

* All conversation logs and leads are stored in **your own WordPress database**
* Configurable retention for chat logs, leads and conversation history (automatic cleanup via WP-Cron)
* Lead form with a consent checkbox linked to your privacy policy
* WordPress personal data export and erase tools (Tools → Export / Erase Personal Data) and suggested privacy policy text
* Full data deletion on uninstall (optional)

= Pro version =

Sell.AI Pro adds features for stores that want more from their chatbot:

* **Semantic Search (RAG)** — understands intent beyond keyword matching; "something warm for winter" returns jackets, fleeces, sweaters
* **AI Product Enrichment** — auto-generate search keywords for your catalog
* **AI Synonym Generator** — suggests alternate names for your categories and tags and adds them to the synonym list
* **Smart Triggers** — open the chat with a message on exit intent, scroll depth, return visit or time on page
* **AI persona & industry templates** — give the assistant a sales personality (sales agent, expert advisor, stylist) and tailor its questions and advice to your industry with 14 ready-made templates
* **Intent detection** — knows whether a customer is browsing, comparing, deciding or ready to buy, and adjusts its recommendations to that stage (no extra OpenAI request)
* **Guided selling** — for vague requests the assistant asks up to three short questions with tap-to-answer buttons, then recommends products with a reason tied to the answers
* **Analytics** — conversations, leads and lead conversion rate, product recommendations, clicks and click-through rate, add-to-cart, chat-assisted orders and revenue, estimated OpenAI cost and zero-result searches for 7 / 30 / 90 days or a custom range, compared with the previous period; daily charts, top products, search queries and customer questions, CSV exports and a leads export by date
* **A/B testing** — test two or three versions of the welcome message or of the AI persona on real visitors and see which one brings more add-to-carts, orders or leads, with statistical significance and one-click "apply the winner"
* **Email reports** — a daily or weekly email with conversations, leads, chat-assisted orders and revenue, product clicks and estimated cost compared with the previous period, plus the new leads, top questions and searches with no results
* **Settings export / import** — save the chatbot settings as a JSON file and import them on another site, with a preview of every change and one-click restore (the API key is included only on request)

[View Pro plans → trysellai.com](https://trysellai.com/#pricing)

= Requirements =

* WordPress 6.0 or higher
* WooCommerce 7.0 or higher
* PHP 8.0 or higher
* An OpenAI API key — [get one at platform.openai.com](https://platform.openai.com)

You pay OpenAI directly for API usage. A typical store with 50–100 daily chatbot conversations spends approximately $5–15/month.

= Developers =

The plugin has documented actions and filters, so a theme, a custom plugin or an add-on can extend the assistant. The optional ones are off by default and change nothing until code hooks into them. The full list with arguments is in `includes/pro-bridge/class-sellai-hook-extension-points.php`. Among them:

* `sellai_system_prompt` and `sellai_system_prompt_sections` — change the chat system prompt, as a whole or per named section (for example `persona` or `industry`).
* `sellai_product_card_limit` — maximum number of product cards per answer.
* `sellai_stage_detection_enabled` (default false) — ask the model to tag each answer with the customer's purchase stage (browsing, comparing, deciding, ready); the stage is stored on the conversation and passed to `sellai_stage_detected`.
* `sellai_quick_replies_enabled` (default false) and `sellai_quick_replies` — let the model offer tap-to-answer reply buttons, which the widget shows under the answer.
* `sellai_attribution_window_days` (default 7, 0 = off) and `sellai_revenue_order_statuses` — chat-assisted order attribution and which order statuses count as revenue.
* `sellai_client_ip` — the visitor IP used for rate limits (for sites behind a proxy).
* `sellai_settings_tabs` / `sellai_settings_render_tab` / `sellai_sanitize_settings` and `sellai_data_tabs` / `sellai_data_render_tab` — add your own tabs to the Settings and Analytics pages.

The persona and industry template texts live in `includes/class-sellai-prompt-presets.php`. The plugin applies the persona or industry template a store saved before version 1.5.0; extensions can apply them through `sellai_system_prompt_sections`.

== Installation ==

1. Upload the plugin via **Plugins → Add New → Upload Plugin**, or search for "Sell.AI" in the WordPress plugin directory.
2. Click **Activate**.
3. The setup wizard will open automatically — follow the steps to connect your OpenAI API key and configure the widget.
4. The chatbot is now live on your store.

= Manual installation =

1. Download the plugin zip file.
2. Extract it and upload the `sell-ai` folder to `/wp-content/plugins/`.
3. Activate the plugin from **Plugins → Installed Plugins**.
4. Go to **Sell.AI → Settings** and enter your OpenAI API key.

== Frequently Asked Questions ==

= Do I need an OpenAI API key? =

Yes. Sell.AI uses OpenAI's GPT models to generate responses. You need your own API key from [platform.openai.com](https://platform.openai.com). OpenAI charges separately for API usage — typically $5–15/month for most stores.

= Is the free version fully functional? =

Yes. There are no time limits, message limits, or product count limits. The free version includes a fully working chatbot, product search, lead capture, and an admin panel — no subscription required.

= What does the Pro version add? =

Pro adds semantic (vector) search, AI product enrichment, an AI synonym generator, smart behavioral triggers, an AI persona with industry templates, intent detection, guided selling with clarifying questions, an analytics dashboard, A/B testing of the welcome message and the AI persona, daily or weekly email reports, and settings export / import. See the description above for details. [View plans →](https://trysellai.com/#pricing)

= What languages does it support? =

The AI automatically responds in whatever language your customer writes in — no configuration needed. The admin panel is available in English, Polish, German, French, Spanish and Italian. The chat widget labels are available in those languages plus Dutch, Czech, Portuguese and Swedish. All texts are standard WordPress translations (.po / .mo files), so they can also be translated on translate.wordpress.org.

= Does it slow down my store? =

No. The chatbot loads asynchronously and does not affect page load time. AI responses are only generated when a customer sends a message.

= Does it work with product variations? =

Yes. Sell.AI handles WooCommerce variable products, showing available variants and correct pricing for each combination.

= Can I control which products the chatbot recommends? =

Yes. Use the product blacklist to exclude specific product IDs, or the whitelist to restrict recommendations to selected products only. You can also hide the chatbot on specific page IDs.

= Where is my data stored? =

All conversation logs, leads, and settings are stored in your own WordPress database — nothing is sent to Sell.AI servers. The only external service used is the OpenAI API (for generating AI responses).

To report chat-assisted orders, an order placed within 7 days after a chat (in the same browser) gets the chat session ID as order meta (`_sellai_session`); no name, email or message text is added. Change the window with the `sellai_attribution_window_days` filter (0 turns it off). Product views, clicks on recommended products, add-to-cart from the chat and product searches are recorded with the same session ID and kept for 365 days for statistics.

= Is it compatible with WooCommerce HPOS? =

Yes. Sell.AI is fully compatible with WooCommerce High-Performance Order Storage (HPOS) and the block-based cart and checkout.

= Can I use it with a caching plugin? =

Yes. The chatbot loads asynchronously via JavaScript and is not affected by full-page caching. The AJAX endpoints are excluded from cache automatically.

== Third-Party Services ==

= OpenAI API =

Customer messages, relevant product data, the current cart contents and, for logged-in customers, short summaries of their earlier conversations are sent to the [OpenAI API](https://openai.com) to generate AI-powered responses. This requires your own OpenAI API key. Data is transmitted only when a customer sends a message in the chat widget.

* [OpenAI Terms of Use](https://openai.com/policies/terms-of-use)
* [OpenAI Privacy Policy](https://openai.com/policies/privacy-policy)

No other external services are used by this plugin.

== Screenshots ==

1. Chat widget on a store page — customer asks a question and gets product recommendations with Add to Cart buttons
2. Start — setup checklist, enquiries, conversations and sales after a chat
3. Settings — API & model, appearance with live preview, and behaviour, organised in tabs
4. Enquiries — contact requests from the chat with status, notes, the conversation and CSV export
5. Conversations — one row per conversation with viewed products and the full transcript
6. Search & AI — search index status and a synonym manager that expands customer queries

== Changelog ==

= 2.1.0 =
* New: chat button with a label ("Ask AI" in the chat language or your own text). On phones it stays round with your icon (optionally with photos of your products: "Product photos in the button"). Settings → Chat window → Chat button.
* New: welcome screen. Under the welcome message the chat shows photos of up to 3 products as a fanned stack (best sellers, featured, on sale, newest or products you choose); a tap asks the assistant about them. Optional note that an AI answers, with a link to your privacy policy.
* New: products scroll sideways in a row (carousel) with arrows; a cart button on each photo adds a simple product in one tap. The list layout is still available (Settings → Products in the chat → Card layout).
* New: follow-up questions. Under an answer the assistant suggests 2-3 questions the customer may ask next, as buttons (Settings → Answers).
* New: answer ratings. Thumbs up / down under answers with an optional comment; ratings show on the Start tab (last 30 days) and next to the answer in the conversation. Stored in a new small table; included in the personal data export and erasure.
* New: "Thinking…", "Searching the shop…", "Checking your order…" while the answer is prepared, and a stop button that ends an answer being written.
* New: "Larger window" button on computers; on phones the chat opens as a tall sheet from the bottom.
* New: "New conversation" button in the header (replaces the bin icon).
* New: widget style Glass (frosted window in your colour).
* Window size: choose Compact, Standard or Large (or Custom with width and height) in Settings → Chat window, instead of two sliders under "More". The width is at least 320 px so the product cards fit.
* New: full-page chat (`[sellai_fullpage]`) redesigned. A start screen with your chat icon, a heading, the welcome text and a large question field in the middle, suggested questions as cards and your products as tiles; after the first message the conversation runs in a centred column with the product carousel and the field at the bottom. The chat scrolls inside its own frame. New attributes: `title`, `welcome` and `height` (e.g. `[sellai_fullpage title="Shopping assistant" height="720px"]`). The side panel with the Sell.AI logo is gone.
* New: `[sellai_recommendations]` redesigned: product tiles with a sale badge, price, "Add to cart" ("Choose options" for variable products, which used to be added without options) and "Ask AI", which asks the chat about the product; on phones one row that scrolls sideways. The heading is translated ("Picked for you"; `title="none"` hides it). The `context` attribute now works: `auto`, `cart`, `history` or `popular`; new `ask="0"` hides "Ask AI".
* New: `[sellai_chatbot]` (chat in the page content) starts as a search bar with suggested questions; the first question opens the conversation with the answers and product cards right below it. Attributes: `title`, `welcome`, `placeholder`, `products="1"` (product tiles under the bar), `height`. `layout="window"` keeps a chat window, now in the chat style from the settings.
* Phones: 16px message field (iOS no longer zooms into the page), follow-up questions in one row, the "add all" bar on one line, smaller product cards; the full-page chat goes edge to edge.
* For developers: filters `sellai_showcase_products` and `sellai_follow_ups_enabled`; `SellAI_Session::log_to_db()` returns the row ID.

= 2.0.0 =
* New admin panel in the native WordPress look, the same as the other Sell.AI plugins: one "Sell.AI" menu item with tabs Start, Enquiries, Conversations, Analytics, Search & AI, Settings and System, a chat on/off switch in the header and the number of new enquiries in the menu. Old links (Analytics → Logs, Analytics → Leads) still work.
* New: Start tab with a setup checklist, new enquiries, conversations and sales after a chat.
* New: contact form and enquiries (replaces the e-mail lead form). When a customer wants help from a person, the chat shows a "Leave your contact details" button; the form is filled in from the conversation and takes a name and a phone number or e-mail address. If the customer types a phone number or e-mail address in the chat, it is not sent to OpenAI: the chat offers a one-tap enquiry instead. You get an e-mail with an AI summary of the conversation ("Reply" answers the customer); the customer can get a confirmation e-mail. Settings: Settings → Contact form and enquiries.
* New: Enquiries tab with statuses, internal notes, the conversation, "Reply by e-mail" and CSV export. Existing leads are kept and shown as enquiries.
* New: Conversations tab with one row per conversation, the transcript, viewed products, enquiries and "missed contacts" (customers who wanted to be contacted but sent no enquiry).
* New: knowledge base (Search & AI → Knowledge base). Import the pages of your site (suggested: shipping, returns, terms, FAQ, contact, about us; page builders included) or write your own entries. For each question the assistant gets the parts that match it, so long pages are fine. Pages edited on the site are marked as changed and can be imported again with one click. Replaces "Fetch content" and the PDF/DOCX upload of the settings, which did not work; texts saved there are moved into the knowledge base.
* New: store facts from WooCommerce. The assistant knows your shipping zones and methods with their costs, the free shipping threshold, the payment methods and the store address straight from the WooCommerce settings, always current. Can be switched off on the Knowledge base tab.
* Settings that Sell.AI Chatbot and Sell.AI Services share are set the same way in both: same names, order, choices and help texts (chat on/off, model, creativity, tone, additional information, extra instructions, quick replies, style, colour, position, enquiry form, how the form opens, confirmation e-mail with its own subject and text using {name} and {business}, limits). Shop-only options follow under "More".
* Settings simplified into five tabs, as in Sell.AI Services: AI connection, Assistant, Chat window, Enquiries, Limits and data. Rarely used options are under "More".
* Quick questions (replaces the three quick action pairs): one question per line, up to 4, shown as buttons in the chat; empty = default questions in the chat language. Quick actions changed in 1.x keep working.
* The language settings are removed: the admin panel uses the language of your WordPress profile and the chat the language of the site (also with WPML / Polylang). Developers can force the chat language with the `sellai_widget_locale` filter.
* New: widget styles Classic (as before), Soft, Minimal and Bold. Settings → Appearance → Style.
* Translations: all texts are now standard WordPress translations (.po / .mo), ready for translate.wordpress.org. The admin panel and chat languages chosen in the settings now work also for languages that are not installed in WordPress. New files for Dutch, Czech, Portuguese and Swedish (chat texts).
* Fix: new and edited products are indexed again automatically (the index job had no handler outside the request that scheduled it, so changes reached the search only after a manual rebuild). A daily check adds missing products and removes deleted ones.
* Fix: synonyms (your synonym list, store terms, Sell.AI Pro AI synonyms) now find products by their title, keywords and description, not only by category and tag names; products found through a synonym are no longer dropped by the ranking.
* Fix: a normal question starting with a capital letter ("Znajdź produkt", "Gniazdo białe") was treated as a product code, so the assistant said it had found "the product with the code you gave". A code now needs a digit (or is an upper-case code with a dash); sizes, units, prices and dates are not codes; a 3–4 digit number counts when the message says "code" / "nr" or is just the number.
* Fix: searching by product code (e.g. "419134", "AM-N12110-00") works again: the code pattern contained invisible characters and never matched.
* Faster search in large catalogs: the AI keyword scan runs only when the index finds few products, the category / tag / attribute lookup is one database query instead of one per word and taxonomy, and the index statistics are cached.
* Rebuilding the search index keeps the old index while it runs (it was emptied first, so the chat found few products during a rebuild of a large catalog).
* Fix: deleting the plugin with "Delete all data" no longer removes temporary data (transients) of Sell.AI Stock, Returns and Services.
* For developers: new actions `sellai_enquiry_created`, `sellai_lead_sidebar`, `sellai_conversation_sidebar`, filters `sellai_admin_main_tabs`, `sellai_setup_steps`, `sellai_chat_contact`, `sellai_widget_strings`, `sellai_form_mention_pattern`; knowledge base: actions `sellai_knowledge_saved`, `sellai_knowledge_deleted`, `sellai_knowledge_source_changed`, `sellai_knowledge_tab_cards`, filters `sellai_knowledge_select`, `sellai_knowledge_post_types`, `sellai_store_facts`. The `sellai_lead_captured` action and the admin page slugs are unchanged.
* Works with Sell.AI Chatbot Pro 5.x; Pro 6.0 shows enquiries with phone numbers in its e-mail report and CSV export.

= 1.5.3 =
* Fix: the assistant could quote internal catalog codes such as "INSTOCK" to customers and guess dispatch or delivery times. It now describes availability in plain words and states delivery times only when the shop provides them.
* Fix: the assistant named the cart button "Add to cart" in English even in a Polish or German chat. It now uses the button label exactly as the widget shows it, also in the automatic "Ready to order?" call to action.
* Fix: in "Your previous conversations" the summaries are now written in the chat language (they were always in English), and "2d ago" / "3 msg" are translated. Summaries saved earlier stay as they are.
* Product cards in the chat can show a delivery line under the stock label (filled by add-ons such as Sell.AI Chatbot Pro with Sell.AI Stock, e.g. "Ships today if you order by 14:00"). Without an add-on nothing changes.
* For developers: new filters `sellai_catalog_product_line` (one product line of the catalog sent to the AI) and `sellai_product_card_extra` (delivery line of a product card).

= 1.5.2 =
* For developers: new filter `sellai_pre_chat_reply`. An add-on can answer a chat message itself, before the FAQ answers and OpenAI (Sell.AI Pro 5.1 uses it for order status in the chat). Without an add-on nothing changes.

= 1.5.1 =
* Fix: the accent colour, size and position from Settings → Appearance now apply in the store. Before, the widget always used the default colour and size.
* Fix: "Est. total" uses the shop's price format (currency position, decimal and thousand separators).
* Fix: the quick-action buttons hide after the first message, as intended.
* Fix: in the conversation log, messages inside a session run from oldest to newest, and the session preview shows the customer's first question.
* Fix: Diagnostics no longer reports the knowledge base as a missing table (it is stored as a setting). The knowledge base is now also removed on uninstall.

= 1.5.0 =
* No locked features in the free plugin any more: every setting you see works. Pro features are only mentioned in short "Upgrade to Pro" banners, which disappear once Sell.AI Pro is installed.
* Response tone (formal / friendly / casual), response length and sales mode (passive / active / aggressive) are now regular free settings (Settings → Advanced → AI Prompt).
* Fixed: saving one Settings tab could clear settings of another tab (for example the sales mode) and cause PHP notices. Settings missing from a saved form now keep their value, and values damaged by 1.4.6 are repaired automatically.
* Fixed: saving the API tab of the settings switched the chatbot off (Chatbot status → Offline). Saving it now leaves the on/off status unchanged.
* The setup wizard and the "Upgrade to Pro" banners now describe only what each version really does: the free plugin uses fast keyword search (with SKUs, categories and synonyms); semantic AI search, AI keyword enrichment, email reports and A/B testing are Sell.AI Pro features.
* Changed: choosing an AI persona or an industry template is now a Sell.AI Pro feature. A persona or industry template you already saved (for example in the setup wizard) keeps working exactly as before — nothing changes on your store. The setup wizard now asks for your store information (what you sell, shipping, returns) instead.
* The chat widget can show tap-to-answer reply buttons under an answer (used by Sell.AI Pro's guided selling; customers can always type instead).
* Fixed: while an answer was streamed, fragments of hidden control tags could briefly appear in the chat bubble.
* Statistics: clicks on recommended products and every product search (including searches with no results) are recorded in your own database (the figures are shown in Sell.AI Pro's analytics dashboard). Recording is limited per chat session and IP address and covers only products visitors can see.
* Chat-assisted orders: an order placed within 7 days after a chat in the same browser gets the chat session ID as order meta (`_sellai_session`), and the revenue is counted only while the order is paid or on hold, minus refunds. Privacy: this uses the existing first-party `sellai_session` cookie (a random ID, 7 days; longer only if you set a longer window), and no name, email or message text is added to the order. Change the window, or set it to 0 to turn this off, with the `sellai_attribution_window_days` filter. The suggested privacy policy text (Settings → Privacy) now describes the click, search and order recording.
* Privacy: the WordPress personal data export and erase tools (Tools → Export / Erase Personal Data) now also cover the customer's chatbot searches, product clicks and chat-assisted orders. They also find the chat sessions of the customer's WooCommerce orders (by billing email and customer account), export the chat session stored on each order and remove it on erasure; WooCommerce's own order eraser removes it as well.
* The suggested privacy policy text now states that search terms and product view, click and cart events are kept with the chat session ID for 365 days for statistics (also with conversation logging off), and shows the retention periods you set for chat messages, email leads and conversation history (0 = kept until deleted).
* Fixed: saving Settings → Advanced switched off settings that tab does not show (upsell and cross-sell suggestions, the wishlist button and search debug mode). Each tab now only changes the checkboxes it shows.
* Settings → Advanced shows the persona or industry template saved by an earlier version that the assistant still applies, with a "Use the neutral default" button.
* Safer database updates: new columns and indexes are added once, in the background (WP-Cron) or when an administrator opens wp-admin, with one change per table and never while a visitor loads a page. Until then the chatbot works as before.
* Fixed: an order could be counted twice as chat-assisted when the thank-you page and the payment confirmation arrived at the same time.
* Chat-assisted orders: renewal, resubscribe and switch orders of WooCommerce Subscriptions are not counted, an order counts only when it was placed within the attribution window after the chat, and the chat session is not copied to subscriptions and renewals.
* Product view statistics no longer write to the options table on every page view; repeated events are ignored before any counter is updated.
* PHP 8.4 compatibility: no deprecation notice when exporting leads or conversions as CSV.
* Security: only administrators can set, replace or remove the OpenAI API key (Settings → API and the setup wizard). Shop Managers see the masked key and can use the rest of the tab.
* Uninstall (with "Delete all data") now also removes scheduled events that carry arguments, such as Sell.AI Pro's email reports.
* For developers: new filters `sellai_system_prompt`, `sellai_system_prompt_sections`, `sellai_product_card_limit`, `sellai_attribution_window_days`, `sellai_revenue_order_statuses`, `sellai_quick_replies_enabled`, `sellai_quick_replies`, `sellai_stage_detection_enabled`, `sellai_settings_tabs` and `sellai_data_tabs`, plus actions `sellai_settings_render_tab`, `sellai_data_render_tab` and `sellai_stage_detected` (see `includes/pro-bridge/class-sellai-hook-extension-points.php`).
* If you use Sell.AI Chatbot Pro, update it to 5.0.0 to get its new features (analytics, A/B testing, email reports and more).

= 1.4.6 =
* Fixed: a script error stopped part of the chat widget from running — the conversation history for logged-in customers, Pro Smart Triggers, the full-page quick buttons and variation sync now work.
* Fixed: conversation summaries failed with GPT-5 models; failed summaries are no longer retried every hour.
* Fixed: "Hide on pages" accepts page IDs as well as URLs; the settings show the real shortcode `[sellai_chatbot]`; all 12 industry templates from the setup wizard now apply; FAQ auto-replies no longer show an empty bubble; "Test API" checks the key you typed; "proactive" lead capture now offers the form after the first answer.
* Security: new installs get rate limits (50 messages per session, 120 per IP per hour) and a site-wide daily request limit (1000) that protects your OpenAI budget. Existing installs keep their current settings — nothing changes by itself; a notice on the plugin screens recommends the new limits. Messages are capped at 1000 characters, history sent to OpenAI is capped, and the global on/off switch now stops all chat requests. When the daily limit pauses the chat, the admin sees a notice.
* Sites behind Cloudflare, a load balancer or another proxy can pass the real visitor IP to the per-IP limit with the `sellai_client_ip` filter.
* Security: draft, private, hidden and password-protected products can no longer be shown or added to the cart through the chat.
* Security: hardened link formatting in chat replies, lead submissions (throttled, never overwrite existing leads, consent required), session cookies, CSV exports and API error handling — visitors never see raw API errors; the admin sees them as a notice.
* The API key is no longer printed into the settings page; admin pages and actions consistently require the manage_woocommerce capability.
* Privacy: retention periods for leads and conversation history (new installs: 365 / 180 days; existing installs: 0 = keep forever until you set a period, so no data is deleted by the update), personal data export/erase tools, privacy policy text, no customer queries in debug.log.
* Purchases attributed to the chat are now recorded server-side only (HPOS compatible).
* The Pro feature list in this readme now lists only features available today.


= 1.4.5 =
* Fixed: the chatbot and the "Test API connection" check failed with GPT-5 models (which are now the default), showing errors such as "✗ Error: [object Object]" when saving the API key. GPT-5 / o-series models use the Chat Completions API differently — they require `max_completion_tokens` instead of `max_tokens` and do not accept a custom temperature — so every request was rejected with an HTTP 400. Requests are now built correctly for these models (with minimal reasoning effort for fast, low-cost replies), while GPT-4-era models keep working as before.
* Fixed: API-error messages returned by the server are now displayed in full on the Settings and Setup Wizard screens instead of the placeholder "[object Object]".

= 1.4.4 =
* Updated the AI model options to OpenAI's current GPT-5 family. New default is GPT-5, with GPT-5 Mini as the fast/economical option; the old GPT-4o / GPT-4 Turbo / GPT-3.5 choices were retired from the pickers. Existing configurations keep working. Refreshed the API cost estimates to GPT-5 pricing.

= 1.4.3 =
* Compatibility: tested with WordPress 7.1.

= 1.4.2 =
* Added a `SellAI_Knowledge_Base::count_synonym_pairs_by_source()` helper so Pro can report how many synonym pairs it has generated, distinct from manually-entered ones.
* Supports Sell.AI Pro's new "AI Synonym Auto-generate" feature (see Pro changelog), which now writes its suggestions into the same Synonym manager table shown in Search & AI → Synonyms.

= 1.4.1 =
* Fixed incomplete admin-panel translations: several strings introduced in recent releases (Search & AI page, product-keyword meta box, setup wizard, settings) were missing from the Polish, German, French, Spanish and Italian language files and always rendered in English regardless of the selected admin panel language. All are now translated.
* Sell.AI Pro's admin UI (tab labels, License/RAG/AI Enrichment screens) previously had no translation files at all and always rendered in English. It now reads its labels through the free plugin's language system, so it follows the same admin panel language setting.
* Fixed a stale menu reference in the product-keyword meta box hint pointing at the old "AI / Embeddings" page name.

= 1.4.0 =
* Admin menu reorganized: "Data" renamed to "Analytics" (translated across all supported languages). System now only covers Diagnostics (plus a License tab when Pro is active). Search index, Synonyms, and Pro's Semantic Search (RAG) / AI Enrichment are consolidated into one new "Search & AI" page.

= 1.3.2 =
* Fixed the Synonym manager (System → Tools) — "Load synonym list" always returned an empty list and saving always failed, because the manual synonym storage class was referenced but never implemented. Implemented it, so admin-defined synonym pairs now save, load and power search as intended.
* Added a "Sell.AI Search Keywords" meta box on the WooCommerce product edit screen to view and manually edit each product's search keywords (the same field used by keyword search/ranking and by Pro's AI Enrichment tool).

= 1.3.1 =
* Admin panel redesign: native WordPress-style look (nav-tab navigation, metabox-style cards, standard buttons) while keeping the Sell.AI brand accent. Rarely-used settings are now tucked into collapsible sections so the Settings page is less overwhelming at a glance. Fixed two pre-existing CSS bugs (dashboard stat colour, danger-button colour) and an invalid inline style on the Data removal card.

= 1.3.0 =
* Added developer extension points (hooks and filters) so the Sell.AI Chatbot Pro add-on can extend the plugin without conflicts. No change to behaviour when the add-on is not installed.

= 1.2.3 =
* Security: the per-session message rate-limit transient key is now hashed, so a user-controlled session cookie can no longer be used to create arbitrary plugin-prefixed transient names.

= 1.0.2 =
* Setup wizard: step-by-step OpenAI API key guide with direct link and cost transparency
* Setup wizard: pre-filled suggested questions so chatbot looks good out of the box
* Setup wizard: "See chatbot on your store" button on the Done screen
* Setup wizard: welcome screen features corrected to free-only capabilities

= 1.0.1 =
* Free version: 200 messages/month limit with dashboard usage indicator
* Dashboard: monthly usage bar showing messages used, remaining, and upgrade prompt

= 1.0.0 =
* Initial release on WordPress.org

== Upgrade Notice ==

= 2.1.0 =
New chat look: button with a label, welcome screen with your products, product carousel, follow-up questions, answer ratings, stop button, larger window and the Glass style. Every new element can be switched off in Settings → Chat window.

= 2.0.0 =
New admin panel, contact form and enquiries instead of the e-mail lead form, a knowledge base from your pages, store facts from WooCommerce, four widget styles and WordPress translations. Your settings, conversations and leads are kept. Back up your database before updating, as for every major version.

= 1.5.3 =
Adds the extension points that Sell.AI Pro 5.3 needs for delivery times in the chat. No changes for the free chatbot.

= 1.5.2 =
Adds the extension point that Sell.AI Pro 5.1 needs for order status in the chat. No changes for the free chatbot.

= 1.5.1 =
The widget colour and size from Settings now apply in the store, and "Est. total" follows your shop's price format. Several smaller fixes.

= 1.5.0 =
Response tone, length and sales mode are now free settings, and two settings-save bugs are fixed (one switched the chatbot off when the API tab was saved). Persona and industry templates move to Pro; choices you already saved keep working. Sell.AI Chatbot Pro users: update Pro to 5.0.0 after this update.
