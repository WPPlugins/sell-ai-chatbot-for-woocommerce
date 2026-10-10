<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit;
$opts = array_merge( SellAI_Options::defaults(), (array) SellAI_Options::get() );

// Preset keys are industry template keys (SellAI_Options::industry_templates()).
$industry_presets = [
    'fashion'     => [
        'icon'      => '👗',
        'name'      => __( 'Fashion & Apparel', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Hi! I'm your personal style advisor. Tell me what you're looking for — occasion, style, size — and I'll find the perfect match.", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "What are your newest arrivals?", 'sell-ai-chatbot-for-woocommerce' ), __( "Show me dresses under $100", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you have free returns?", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "Free returns within 30 days.\nStandard shipping: 3–5 business days.\nExpress shipping available at checkout.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
    'electronics' => [
        'icon'      => '💻',
        'name'      => __( 'Electronics & Tech', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Hello! I'm your tech advisor. Describe what you need — budget, use case, features — and I'll help you find the right product.", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "What's the best laptop for under $800?", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you have wireless earbuds?", 'sell-ai-chatbot-for-woocommerce' ), __( "What's your warranty policy?", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "1-year warranty on all electronics.\nFree shipping on orders over $50.\n30-day returns for unopened items.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
    'home_garden' => [
        'icon'      => '🛋️',
        'name'      => __( 'Home & Furniture', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Welcome! I can help you find the perfect furniture and home décor. Tell me about your space and style.", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "Show me sofas for a small apartment", 'sell-ai-chatbot-for-woocommerce' ), __( "What dining tables do you have?", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you offer assembly services?", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "Free delivery on orders over $100.\nAssembly service available for $49.\n30-day hassle-free returns.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
    'sports'      => [
        'icon'      => '⚽',
        'name'      => __( 'Sports & Outdoors', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Hey! Ready to gear up? Tell me your sport, activity level, or what you need and I'll find the right equipment.", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "What running shoes do you recommend?", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you have camping gear?", 'sell-ai-chatbot-for-woocommerce' ), __( "Show me gym equipment", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "Free shipping on orders over $75.\n60-day returns on unused items.\nExpert advice available via chat.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
    'cosmetics'   => [
        'icon'      => '💄',
        'name'      => __( 'Beauty & Personal Care', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Hi! I'm your beauty consultant. Share your skin type, concerns, or what you're looking for and I'll recommend the perfect products.", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "What moisturizers do you have for dry skin?", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you carry cruelty-free brands?", 'sell-ai-chatbot-for-woocommerce' ), __( "What are your bestselling serums?", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "Free samples with orders over $40.\nStandard shipping: 3–5 business days.\nReturns accepted within 30 days.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
    'food'        => [
        'icon'      => '🍷',
        'name'      => __( 'Food & Drink', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Welcome! Let me help you discover amazing products. Tell me what you're craving or looking for.", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "What are your bestselling products?", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you have organic options?", 'sell-ai-chatbot-for-woocommerce' ), __( "How long does delivery take?", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "All perishables ship with ice packs for freshness.\nNext-day delivery available in most areas.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
    'petshop'     => [
        'icon'      => '🐾',
        'name'      => __( 'Pet Supplies', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Hello, pet parent! Tell me about your furry friend — species, breed, age — and I'll help you find everything they need.", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "What food do you recommend for senior dogs?", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you have cat toys?", 'sell-ai-chatbot-for-woocommerce' ), __( "Show me dog beds", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "Free shipping on auto-ship orders.\n30-day returns.\nAll food products are vet-formulated.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
    'toys'        => [
        'icon'      => '🧸',
        'name'      => __( 'Toys & Kids', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Hi there! I can help you find the perfect toy. Tell me the child's age and interests and I'll suggest something they'll love.", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "What toys are suitable for a 3-year-old?", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you have educational toys?", 'sell-ai-chatbot-for-woocommerce' ), __( "What are your bestselling gifts?", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "All toys meet safety standards.\nGift wrapping available at checkout.\nFree shipping on orders over $35.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
    'books'       => [
        'icon'      => '📚',
        'name'      => __( 'Books & Media', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Welcome to the store! Tell me what genre, author, or topic interests you and I'll help you find your next great read.", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "Recommend a thriller novel", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you have audiobooks?", 'sell-ai-chatbot-for-woocommerce' ), __( "What are your bestselling books this month?", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "Standard shipping: 2–4 business days.\nE-books available for instant download.\nReturns accepted on undamaged physical books.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
    'medical'     => [
        'icon'      => '💊',
        'name'      => __( 'Health & Wellness', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Hello! I'm here to help you find the right health and wellness products. What are your health goals?", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "What vitamins do you recommend for energy?", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you have protein supplements?", 'sell-ai-chatbot-for-woocommerce' ), __( "Show me sleep aids", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "All supplements are third-party tested.\nFree shipping on orders over $50.\nConsult your doctor before use.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
    'automotive'  => [
        'icon'      => '🔧',
        'name'      => __( 'Automotive Parts', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Hi! To find the right part, tell me your vehicle's make, model, and year, and what you're looking for.", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "I need brake pads for a 2019 Toyota Camry", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you have engine oil filters?", 'sell-ai-chatbot-for-woocommerce' ), __( "What's your return policy on electrical parts?", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "Parts are compatible with listed vehicles.\n90-day returns on unused parts.\nFree shipping on orders over $100.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
    'jewelry'     => [
        'icon'      => '💍',
        'name'      => __( 'Jewelry & Accessories', 'sell-ai-chatbot-for-woocommerce' ),
        'welcome'   => __( "Welcome! Let me help you find something special. Tell me the occasion, who it's for, and your budget.", 'sell-ai-chatbot-for-woocommerce' ),
        'questions' => [ __( "Show me engagement rings under $1000", 'sell-ai-chatbot-for-woocommerce' ), __( "Do you offer engraving?", 'sell-ai-chatbot-for-woocommerce' ), __( "What are your most popular necklaces?", 'sell-ai-chatbot-for-woocommerce' ) ],
        'faq'       => __( "Free gift box with every order.\nResizing available for rings.\n30-day returns on unworn items.", 'sell-ai-chatbot-for-woocommerce' ),
    ],
];
$industry_presets = array_intersect_key( $industry_presets, SellAI_Options::industry_templates() );
$has_api_key      = (string) $opts['openai_api_key'] !== '';
?>
<div class="sa-wizard-bg">
<div class="sa-wizard">

    <!-- Header -->
    <div class="sa-wiz-header">
        <div class="sa-wiz-brand">
            <img src="<?php echo esc_url( plugins_url( 'admin/images/sellia-logo.png', SELLAI_PLUGIN_FILE ) ); ?>" alt="Sell.AI" class="sa-wiz-brand-logo">
        </div>
        <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sellai-dashboard&skip_wizard=1' ), 'sellai_skip_wizard' ) ); ?>"
           class="sa-wiz-skip"
           onclick="return confirm('<?php esc_attr_e( 'Skip setup? You can run it again from the dashboard.', 'sell-ai-chatbot-for-woocommerce' ); ?>')">
            <?php esc_html_e( 'Skip', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </a>
    </div>

    <!-- Step indicators -->
    <div class="sa-wiz-steps">
        <?php
        $steps = [
            1 => __( 'Start', 'sell-ai-chatbot-for-woocommerce' ),
            2 => __( 'Industry', 'sell-ai-chatbot-for-woocommerce' ),
            3 => __( 'API', 'sell-ai-chatbot-for-woocommerce' ),
            4 => __( 'Look', 'sell-ai-chatbot-for-woocommerce' ),
            5 => __( 'Behaviour', 'sell-ai-chatbot-for-woocommerce' ),
            6 => __( 'Done', 'sell-ai-chatbot-for-woocommerce' ),
        ];
        foreach ( $steps as $n => $label ) :
        ?>
        <div class="sa-wiz-step <?php echo esc_attr( $n === 1 ? 'active' : '' ); ?>" data-step="<?php echo (int) $n; ?>">
            <div class="sa-wiz-step-dot"><?php echo (int) $n; ?></div>
            <div class="sa-wiz-step-name"><?php echo esc_html( $label ); ?></div>
        </div>
        <?php if ( $n < count( $steps ) ) : ?>
        <div class="sa-wiz-step-line" data-after="<?php echo (int) $n; ?>"></div>
        <?php endif; endforeach; ?>
    </div>

    <!-- Panels -->
    <div class="sa-wiz-body">

        <!-- 1: Welcome -->
        <div class="sa-wiz-panel active" data-panel="1">
            <div class="sa-wiz-title"><?php esc_html_e( 'Welcome to Sell.AI', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
            <div class="sa-wiz-sub"><?php esc_html_e( "We'll set up your AI sales chatbot in 5 steps.", 'sell-ai-chatbot-for-woocommerce' ); ?></div>
<div class="sa-wiz-welcome-row">
                <div class="sa-wiz-feature">
                    <span class="sa-wiz-feature-icon"><span class="dashicons dashicons-format-chat"></span></span>
                    <div>
                        <strong><?php esc_html_e( '24/7 sales assistant', 'sell-ai-chatbot-for-woocommerce' ); ?></strong>
                        <span><?php esc_html_e( 'Answers questions and helps customers find products', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                    </div>
                </div>
                <div class="sa-wiz-feature">
                    <span class="sa-wiz-feature-icon"><span class="dashicons dashicons-search"></span></span>
                    <div>
                        <strong><?php esc_html_e( 'AI semantic search', 'sell-ai-chatbot-for-woocommerce' ); ?></strong>
                        <span><?php esc_html_e( 'OpenAI embeddings understand intent, not just keywords', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                    </div>
                </div>
                <div class="sa-wiz-feature">
                    <span class="sa-wiz-feature-icon"><span class="dashicons dashicons-chart-bar"></span></span>
                    <div>
                        <strong><?php esc_html_e( 'Analytics and leads', 'sell-ai-chatbot-for-woocommerce' ); ?></strong>
                        <span><?php esc_html_e( 'Track conversions and collect customer contacts', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2: Industry -->
        <div class="sa-wiz-panel" data-panel="2">
            <div class="sa-wiz-title"><?php esc_html_e( 'What kind of store do you run?', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
            <div class="sa-wiz-sub"><?php esc_html_e( "We'll pre-configure the chatbot for your industry. You can change everything later.", 'sell-ai-chatbot-for-woocommerce' ); ?></div>

            <div class="sa-wiz-industry-grid">
                <?php foreach ( $industry_presets as $key => $preset ) : ?>
                <div class="sa-wiz-industry-tile"
                     data-industry="<?php echo esc_attr( $key ); ?>"
                     data-welcome="<?php echo esc_attr( $preset['welcome'] ); ?>"
                     data-questions="<?php echo esc_attr( implode( "\n", $preset['questions'] ) ); ?>"
                     data-faq="<?php echo esc_attr( $preset['faq'] ); ?>">
                    <span class="sa-wiz-industry-icon"><?php echo esc_html( $preset['icon'] ); ?></span>
                    <span class="sa-wiz-industry-name"><?php echo esc_html( $preset['name'] ); ?></span>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="sa-wiz-industry-skip">
                <a href="#" id="wizard_skip_industry"><?php esc_html_e( "Skip — I'll configure manually", 'sell-ai-chatbot-for-woocommerce' ); ?></a>
            </div>
        </div>

        <!-- 3: API Key -->
        <div class="sa-wiz-panel" data-panel="3">
            <div class="sa-wiz-title"><?php esc_html_e( 'Connect with OpenAI', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
            <div class="sa-wiz-sub"><?php esc_html_e( 'Sell.AI uses your OpenAI API key to generate responses.', 'sell-ai-chatbot-for-woocommerce' ); ?></div>

            <div class="sa-wiz-api-steps">
                <div class="sa-wiz-api-step">
                    <span class="sa-wiz-api-step-num">1</span>
                    <span><?php /* translators: %s: link to platform.openai.com/api-keys */ printf( wp_kses( __( 'Go to %s', 'sell-ai-chatbot-for-woocommerce' ), [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ] ), '<a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener">platform.openai.com/api-keys</a>' ); ?></span>
                </div>
                <div class="sa-wiz-api-step">
                    <span class="sa-wiz-api-step-num">2</span>
                    <span><?php esc_html_e( 'Click "Create new secret key" and copy it', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                </div>
                <div class="sa-wiz-api-step">
                    <span class="sa-wiz-api-step-num">3</span>
                    <span><?php esc_html_e( 'Paste it below and click Test', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                </div>
            </div>

            <div class="sa-wiz-field">
                <label class="sa-wiz-label"><?php esc_html_e( 'API Key', 'sell-ai-chatbot-for-woocommerce' ); ?> <span class="req">*</span></label>
                <div class="sa-wiz-input-row">
                    <input type="password" id="wizard_api_key" class="sa-wiz-input"
                           value=""
                           placeholder="<?php echo esc_attr( $has_api_key ? '••••••••' . substr( (string) $opts['openai_api_key'], -4 ) : 'sk-proj-…' ); ?>"
                           data-has-key="<?php echo $has_api_key ? '1' : '0'; ?>"
                           autocomplete="new-password" />
                    <button type="button" id="wizard_test_api" class="sa-btn sa-btn-secondary"><?php esc_html_e( 'Test', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                </div>
                <div id="wizard_api_test_result" class="sa-wiz-api-msg" style="display:none;"></div>
                <div class="sa-wiz-hint"><?php esc_html_e( 'Key starts with', 'sell-ai-chatbot-for-woocommerce' ); ?> <code>sk-</code> <?php esc_html_e( 'and is stored in your WordPress database; it is never displayed again after saving.', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
            </div>

            <div class="sa-wiz-field">
                <label class="sa-wiz-label"><?php esc_html_e( 'Model', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
                <select id="wizard_model" class="sa-wiz-select">
                    <?php foreach ( [
                        'gpt-5'         => __( 'GPT-5 — best quality (recommended)', 'sell-ai-chatbot-for-woocommerce' ),
                        'gpt-5-mini'    => __( 'GPT-5 Mini — fast and economical', 'sell-ai-chatbot-for-woocommerce' ),
                    ] as $val => $name ) : ?>
                    <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $opts['openai_model'] ?? 'gpt-5', $val ); ?>>
                        <?php echo esc_html( $name ); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <div class="sa-wiz-hint"><?php esc_html_e( 'Typical cost: $5–15/month. You pay OpenAI directly — Sell.AI never charges for API usage.', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
            </div>
        </div>

        <!-- 4: Appearance -->
        <div class="sa-wiz-panel" data-panel="4">
            <div class="sa-wiz-title"><?php esc_html_e( 'Chatbot appearance', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
            <div class="sa-wiz-sub"><?php esc_html_e( 'Customize to match your store.', 'sell-ai-chatbot-for-woocommerce' ); ?></div>

            <div class="sa-wiz-field-row">
                <div class="sa-wiz-field">
                    <label class="sa-wiz-label"><?php esc_html_e( 'Name', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
                    <input type="text" id="wizard_chat_title" class="sa-wiz-input"
                           value="<?php echo esc_attr( $opts['chat_title'] ?? __( 'Store assistant', 'sell-ai-chatbot-for-woocommerce' ) ); ?>" />
                </div>
                <div class="sa-wiz-field">
                    <label class="sa-wiz-label"><?php esc_html_e( 'Accent color', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
                    <div class="sa-wiz-color-row">
                        <input type="color" id="wizard_primary_color" class="sa-wiz-color-swatch"
                               value="<?php echo esc_attr( $opts['primary_color'] ?? '#7c3aed' ); ?>" />
                        <span class="sa-wiz-color-val" id="wizard_primary_color_val"><?php echo esc_html( $opts['primary_color'] ?? '#7c3aed' ); ?></span>
                    </div>
                </div>
            </div>

            <div class="sa-wiz-field">
                <label class="sa-wiz-label"><?php esc_html_e( 'Welcome message', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
                <textarea id="wizard_welcome_message" class="sa-wiz-textarea"><?php echo esc_textarea( $opts['welcome_message'] ?? __( 'Hi! How can I help you?', 'sell-ai-chatbot-for-woocommerce' ) ); ?></textarea>
            </div>

            <div class="sa-wiz-field">
                <label class="sa-wiz-label"><?php esc_html_e( 'Button position', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
                <div class="sa-wiz-pos-row">
                    <label class="sa-wiz-pos-opt <?php echo ( $opts['button_position'] ?? 'right' ) === 'right' ? 'sel' : ''; ?>">
                        <input type="radio" name="wizard_position" value="right" <?php checked( $opts['button_position'] ?? 'right', 'right' ); ?> />
                        <?php esc_html_e( 'Bottom right', 'sell-ai-chatbot-for-woocommerce' ); ?>
                    </label>
                    <label class="sa-wiz-pos-opt <?php echo ( $opts['button_position'] ?? 'right' ) === 'left' ? 'sel' : ''; ?>">
                        <input type="radio" name="wizard_position" value="left" <?php checked( $opts['button_position'] ?? 'right', 'left' ); ?> />
                        <?php esc_html_e( 'Bottom left', 'sell-ai-chatbot-for-woocommerce' ); ?>
                    </label>
                </div>
            </div>
        </div>

        <!-- 5: Behaviour -->
        <div class="sa-wiz-panel" data-panel="5">
            <div class="sa-wiz-title"><?php esc_html_e( 'Behaviour', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
            <div class="sa-wiz-sub"><?php esc_html_e( 'Decide how the chatbot will behave.', 'sell-ai-chatbot-for-woocommerce' ); ?></div>

            <?php
            $default_questions = implode( "\n", (array) ( $opts['suggested_questions'] ?? [] ) );
            if ( empty( trim( $default_questions ) ) ) {
                $default_questions = implode( "\n", [
                    __( "What are your bestsellers?", 'sell-ai-chatbot-for-woocommerce' ),
                    __( "How much does shipping cost?", 'sell-ai-chatbot-for-woocommerce' ),
                    __( "What's your return policy?", 'sell-ai-chatbot-for-woocommerce' ),
                ] );
            }
            ?>
            <div class="sa-wiz-field">
                <label class="sa-wiz-label"><?php esc_html_e( 'Suggested questions', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
                <textarea id="wizard_suggested_questions" class="sa-wiz-textarea" rows="4"
                          placeholder="<?php esc_attr_e( "What are your bestsellers?\nHow much does shipping cost?", 'sell-ai-chatbot-for-woocommerce' ); ?>"><?php echo esc_textarea( $default_questions ); ?></textarea>
                <div class="sa-wiz-hint"><?php esc_html_e( 'One question per line. Will appear as buttons when chat opens.', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
            </div>

            <div class="sa-wiz-toggle-list">
                <label class="sa-wiz-toggle-row">
                    <div class="sa-wiz-toggle-info">
                        <strong><?php esc_html_e( 'Auto-open', 'sell-ai-chatbot-for-woocommerce' ); ?></strong>
                        <span><?php esc_html_e( 'Chat opens a few seconds after visiting the page', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                    </div>
                    <label class="sa-switch">
                        <input type="checkbox" id="wizard_auto_open" <?php checked( ! empty( $opts['auto_open'] ) ); ?> />
                        <span class="sa-switch-track"></span>
                    </label>
                </label>
                <label class="sa-wiz-toggle-row">
                    <div class="sa-wiz-toggle-info">
                        <strong><?php esc_html_e( 'Product carousel', 'sell-ai-chatbot-for-woocommerce' ); ?></strong>
                        <span><?php esc_html_e( 'Shows products as cards with a "Buy now" button', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                    </div>
                    <label class="sa-switch">
                        <input type="checkbox" id="wizard_product_carousel" <?php checked( ! empty( $opts['product_carousel'] ) ); ?> />
                        <span class="sa-switch-track"></span>
                    </label>
                </label>
                <label class="sa-wiz-toggle-row">
                    <div class="sa-wiz-toggle-info">
                        <strong><?php esc_html_e( 'Lead capture', 'sell-ai-chatbot-for-woocommerce' ); ?></strong>
                        <span><?php esc_html_e( 'Asks for email after the conversation ends', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                    </div>
                    <label class="sa-switch">
                        <input type="checkbox" id="wizard_lead_capture" <?php checked( ! empty( $opts['lead_capture_enabled'] ) ); ?> />
                        <span class="sa-switch-track"></span>
                    </label>
                </label>
            </div>
        </div>

        <!-- 6: Done -->
        <div class="sa-wiz-panel" data-panel="6">
            <div class="sa-wiz-done-icon">🎉</div>
            <div class="sa-wiz-title" style="text-align:center;"><?php esc_html_e( 'Done!', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
            <div class="sa-wiz-sub" style="text-align:center;"><?php esc_html_e( 'The AI chatbot is active in your store.', 'sell-ai-chatbot-for-woocommerce' ); ?></div>

            <div class="sa-wiz-summary" id="wizard_summary">
                <div class="sa-wiz-summary-row"><span>🔑</span><span id="wizard_summary_api"><?php esc_html_e( 'API Key:', 'sell-ai-chatbot-for-woocommerce' ); ?> <strong>—</strong></span></div>
                <div class="sa-wiz-summary-row"><span><span class="dashicons dashicons-superhero"></span></span><span id="wizard_summary_title"><?php esc_html_e( 'Name:', 'sell-ai-chatbot-for-woocommerce' ); ?> <strong>—</strong></span></div>
                <div class="sa-wiz-summary-row"><span>🎨</span><span id="wizard_summary_color"><?php esc_html_e( 'Color:', 'sell-ai-chatbot-for-woocommerce' ); ?> <strong>—</strong></span></div>
            </div>

            <div class="sa-wiz-done-btns">
                <a href="<?php echo esc_url( get_home_url() ); ?>"
                   target="_blank" rel="noopener"
                   class="sa-btn sa-btn-primary sa-btn-lg">
                    <?php esc_html_e( 'See chatbot on your store →', 'sell-ai-chatbot-for-woocommerce' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-dashboard' ) ); ?>"
                   class="sa-btn sa-btn-secondary">
                    <?php esc_html_e( 'Open dashboard', 'sell-ai-chatbot-for-woocommerce' ); ?>
                </a>
            </div>
            <div style="text-align:center;margin-top:12px;">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-settings' ) ); ?>" style="font-size:12px;color:var(--sa-text-3);">
                    <?php esc_html_e( 'Advanced settings', 'sell-ai-chatbot-for-woocommerce' ); ?>
                </a>
            </div>
        </div>

    </div><!-- /.sa-wiz-body -->

    <!-- Footer nav -->
    <div class="sa-wiz-footer">
        <button type="button" id="wizard_prev" class="sa-btn sa-btn-secondary" style="display:none;">← <?php esc_html_e( 'Back', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
        <div style="display:flex;align-items:center;gap:10px;margin-left:auto;">
            <div class="sa-wiz-saving" id="wizard_saving" style="display:none;">
                <span class="sa-wiz-spinner"></span> <?php esc_html_e( 'Saving…', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </div>
            <button type="button" id="wizard_next" class="sa-btn sa-btn-primary"><?php esc_html_e( 'Next →', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
        </div>
    </div>

</div><!-- /.sa-wizard -->
</div><!-- /.sa-wizard-bg -->
