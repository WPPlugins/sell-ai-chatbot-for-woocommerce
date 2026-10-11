<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit;
$opts = array_merge( SellAI_Options::defaults(), (array) SellAI_Options::get() );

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
            2 => SellAI_I18n::ui( 'wiz_step_store', 'Your store' ),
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
                        <strong><?php esc_html_e( 'Smart product search', 'sell-ai-chatbot-for-woocommerce' ); ?></strong>
                        <span><?php esc_html_e( 'Finds products by name, SKU, category and synonyms, and shows them as cards with Add to Cart', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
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

        <!-- 2: About the store (used as Store FAQ / store knowledge) -->
        <div class="sa-wiz-panel" data-panel="2">
            <div class="sa-wiz-title"><?php echo esc_html( SellAI_I18n::ui( 'wiz_store_title', 'Tell the assistant about your store' ) ); ?></div>
            <div class="sa-wiz-sub"><?php echo esc_html( SellAI_I18n::ui( 'wiz_store_sub', 'What you sell, shipping, returns, payment, contact — the assistant uses this to answer customer questions.' ) ); ?></div>

            <div class="sa-wiz-field">
                <label class="sa-wiz-label" for="wizard_store_faq"><?php echo esc_html( SellAI_I18n::ui( 'wiz_store_label', 'Store information' ) ); ?></label>
                <textarea id="wizard_store_faq" class="sa-wiz-textarea" rows="6"
                          placeholder="<?php echo esc_attr( SellAI_I18n::ui( 'wiz_store_placeholder', "We sell handmade ceramics and kitchenware.\nFree shipping on orders over 50 EUR.\nReturns accepted within 30 days." ) ); ?>"><?php echo esc_textarea( (string) ( $opts['store_faq'] ?? '' ) ); ?></textarea>
                <div class="sa-wiz-hint"><?php echo esc_html( SellAI_I18n::ui( 'wiz_store_hint', 'Optional. You can change it later in Settings → Advanced → Store FAQ.' ) ); ?></div>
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
                    <?php if ( SellAI_Options::can_change_api_key() ) : ?>
                    <input type="password" id="wizard_api_key" class="sa-wiz-input"
                           value=""
                           placeholder="<?php echo esc_attr( $has_api_key ? '••••••••' . substr( (string) $opts['openai_api_key'], -4 ) : 'sk-proj-…' ); ?>"
                           data-has-key="<?php echo $has_api_key ? '1' : '0'; ?>"
                           autocomplete="new-password" />
                    <?php else : ?>
                    <code><?php echo esc_html( $has_api_key ? '••••••••' . substr( (string) $opts['openai_api_key'], -4 ) : '—' ); ?></code>
                    <input type="hidden" id="wizard_api_key" value="" data-has-key="<?php echo $has_api_key ? '1' : '0'; ?>" />
                    <?php endif; ?>
                    <button type="button" id="wizard_test_api" class="sa-btn sa-btn-secondary"><?php esc_html_e( 'Test', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                </div>
                <div id="wizard_api_test_result" class="sa-wiz-api-msg" style="display:none;"></div>
                <div class="sa-wiz-hint"><?php esc_html_e( 'Key starts with', 'sell-ai-chatbot-for-woocommerce' ); ?> <code>sk-</code> <?php esc_html_e( 'and is stored in your WordPress database; it is never displayed again after saving.', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
                <?php if ( ! SellAI_Options::can_change_api_key() ) : ?>
                <div class="sa-wiz-hint sellai-api-key-admin-only"><?php echo esc_html( SellAI_I18n::ui( 'api_key_admin_only', 'Only an administrator can change the API key.' ) ); ?></div>
                <?php endif; ?>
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
