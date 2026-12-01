<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php require_once __DIR__ . '/settings-fields.php'; ?>
<?php SellAI_Admin::page_header( 'sellai-settings', $tabs, (string) $tab ); ?>

<?php if ( isset( $_GET['settings-updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></div>
<?php endif; ?>



<?php
// Assistant tab: persona / industry saved before 1.5.0 (own form, outside the settings form).
if ( $tab === 'assistant' ) {
    SellAI_Admin::render_legacy_prompt_notice();
}
?>

<form id="sellai-settings-form" class="sa-settings-form" data-tab="<?php echo esc_attr( $tab ); ?>">
<?php wp_nonce_field( 'sellai_save_tab', 'sellai_tab_nonce' ); ?>
<input type="hidden" name="tab" value="<?php echo esc_attr( $tab === 'advanced' ? 'advanced_all' : $tab ); ?>" />
<?php /* 2.0: five simple tabs as in Sell.AI Services. "advanced" (Limits and data) is still saved as "advanced_all" for add-ons. */ ?>
<?php /* license tab removed in free version */ ?>
<div id="sellai-save-notice" style="display:none;margin-bottom:12px;" class="notice is-dismissible"></div>

<?php /* ══ TAB: AI connection (as in Sell.AI Services) ══ */ if ( $tab === 'api' ) : ?>

<div class="sa-card">
    <h2><?php esc_html_e( 'AI connection', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <table class="form-table" role="presentation">
    <?php sellai_settings_row( $opts, 'global_enabled', 'bool', __( 'Chat enabled', 'sell-ai-chatbot-for-woocommerce' ), __( 'Show the chat on the website.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <tr><th scope="row"><label for="sellai_api_key"><?php esc_html_e( 'OpenAI API key', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th><td>
        <?php
        $has_key     = (string) $opts['openai_api_key'] !== '';
        $key_hint    = $has_key ? __( 'Saved (enter a new key to replace it)', 'sell-ai-chatbot-for-woocommerce' ) : 'sk-...';
        $can_set_key = SellAI_Options::can_change_api_key();
        ?>
        <?php if ( $can_set_key ) : ?>
            <input type="password" id="sellai_api_key" name="sellai_settings[openai_api_key]" value="" placeholder="<?php echo esc_attr( $key_hint ); ?>" data-has-key="<?php echo $has_key ? '1' : '0'; ?>" class="regular-text" autocomplete="new-password" />
        <?php else : ?>
            <code><?php echo esc_html( $has_key ? '••••••••' . substr( (string) $opts['openai_api_key'], -4 ) : '—' ); ?></code>
            <input type="hidden" id="sellai_api_key" value="" data-has-key="<?php echo $has_key ? '1' : '0'; ?>" />
        <?php endif; ?>
        <button type="button" id="sellai-test-btn" class="button"><?php esc_html_e( 'Test connection', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
        <span id="sellai-test-result" aria-live="polite"></span>
        <p class="description"><?php echo $can_set_key ? esc_html__( 'Create a key at platform.openai.com → API keys. OpenAI bills you directly for usage.', 'sell-ai-chatbot-for-woocommerce' ) : esc_html( SellAI_I18n::ui( 'api_key_admin_only', 'Only an administrator can change the API key.' ) ); ?></p>
        <?php if ( $can_set_key ) : ?>
            <input type="hidden" id="sellai_api_key_remove" name="sellai_settings[openai_api_key_remove]" value="" />
            <p id="sellai-api-key-saved"<?php if ( ! $has_key ) : ?> style="display:none"<?php endif; ?>><button type="button" class="button-link button-link-delete" onclick="if(confirm('<?php echo esc_js( __( 'Remove the saved API key', 'sell-ai-chatbot-for-woocommerce' ) ); ?>?')){document.getElementById('sellai_api_key_remove').value='1';jQuery('#sellai-settings-form').trigger('submit');}"><?php esc_html_e( 'Remove the saved API key', 'sell-ai-chatbot-for-woocommerce' ); ?></button></p>
        <?php endif; ?>
    </td></tr>
    <?php sellai_settings_row( $opts, 'openai_model', 'model', __( 'Model', 'sell-ai-chatbot-for-woocommerce' ), __( 'GPT-5 gives the best answers; GPT-5 mini is faster and cheaper.', 'sell-ai-chatbot-for-woocommerce' ), [ 'choices' => [ 'gpt-5' => 'GPT-5', 'gpt-5-mini' => 'GPT-5 mini', 'gpt-5-nano' => 'GPT-5 nano', 'gpt-4.1-mini' => 'GPT-4.1 mini', 'gpt-4o-mini' => 'GPT-4o mini' ] ] ); ?>
    <?php sellai_settings_row( $opts, 'max_tokens', 'int', __( 'Max reply length (tokens)', 'sell-ai-chatbot-for-woocommerce' ), __( 'About 600 is enough for a few sentences.', 'sell-ai-chatbot-for-woocommerce' ), [ 'min' => 100, 'max' => 4000 ] ); ?>
    <?php sellai_settings_row( $opts, 'temperature', 'float', __( 'Creativity', 'sell-ai-chatbot-for-woocommerce' ), __( '0 = precise, 1 = more varied. Ignored by GPT-5 models.', 'sell-ai-chatbot-for-woocommerce' ), [ 'min' => 0, 'max' => 1 ] ); ?>
    </table>
</div>

<?php /* ══ TAB: Assistant ══ */ elseif ( $tab === 'assistant' ) : ?>

<div class="sa-card">
    <h2><?php esc_html_e( 'Assistant', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <table class="form-table" role="presentation">
    <?php sellai_settings_row( $opts, 'response_tone', 'select', __( 'Tone', 'sell-ai-chatbot-for-woocommerce' ), '', [ 'choices' => [ 'friendly' => __( 'Friendly', 'sell-ai-chatbot-for-woocommerce' ), 'formal' => __( 'Professional', 'sell-ai-chatbot-for-woocommerce' ), 'casual' => __( 'Casual', 'sell-ai-chatbot-for-woocommerce' ) ] ] ); ?>
    <?php sellai_settings_row( $opts, 'store_faq', 'textarea', __( 'Additional information', 'sell-ai-chatbot-for-woocommerce' ), __( 'Anything else the assistant may tell customers that is not in the products, the WooCommerce settings or the knowledge base. The assistant does not invent facts that are not in your data.', 'sell-ai-chatbot-for-woocommerce' ), [ 'rows' => 8 ] ); ?>
    <?php sellai_settings_row( $opts, 'system_prompt', 'textarea', __( 'Extra instructions', 'sell-ai-chatbot-for-woocommerce' ), __( 'Optional, e.g. "Always mention free returns."', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'response_length', 'select', __( 'Reply length', 'sell-ai-chatbot-for-woocommerce' ), '', [ 'choices' => [ 'concise' => __( 'Concise', 'sell-ai-chatbot-for-woocommerce' ), 'balanced' => __( 'Balanced', 'sell-ai-chatbot-for-woocommerce' ), 'detailed' => __( 'Detailed', 'sell-ai-chatbot-for-woocommerce' ) ] ] ); ?>
    <?php sellai_settings_row( $opts, 'sales_mode', 'select', __( 'Sales mode', 'sell-ai-chatbot-for-woocommerce' ), __( 'Passive: answers questions without pushing products. Active: recommends products naturally. Aggressive: recommends products in every answer and ends with a call to action.', 'sell-ai-chatbot-for-woocommerce' ), [ 'choices' => [ 'passive' => __( 'Passive', 'sell-ai-chatbot-for-woocommerce' ), 'active' => __( 'Active', 'sell-ai-chatbot-for-woocommerce' ), 'aggressive' => __( 'Aggressive', 'sell-ai-chatbot-for-woocommerce' ) ] ] ); ?>
    <?php sellai_settings_row( $opts, 'use_emoji', 'bool', __( 'Emoji', 'sell-ai-chatbot-for-woocommerce' ), __( 'Use emoji in replies.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    </table>
</div>
<details class="sa-card">
    <summary><?php esc_html_e( 'More', 'sell-ai-chatbot-for-woocommerce' ); ?></summary>
    <div class="sa-details-body">
    <table class="form-table" role="presentation">
    <?php sellai_settings_row( $opts, 'store_language', 'select', __( 'Reply language', 'sell-ai-chatbot-for-woocommerce' ), __( 'Automatic: the assistant replies in the language the customer writes in.', 'sell-ai-chatbot-for-woocommerce' ), [ 'choices' => [ 'auto' => __( 'Automatic', 'sell-ai-chatbot-for-woocommerce' ), 'Polish' => 'Polski', 'English' => 'English', 'German' => 'Deutsch', 'French' => 'Français', 'Spanish' => 'Español', 'Italian' => 'Italiano', 'Dutch' => 'Nederlands', 'Czech' => 'Čeština', 'Portuguese' => 'Português', 'Swedish' => 'Svenska' ] ] ); ?>
    <?php sellai_settings_row( $opts, 'forbidden_topics', 'textarea', __( 'Forbidden topics', 'sell-ai-chatbot-for-woocommerce' ), __( 'Topics the assistant does not talk about, one per line.', 'sell-ai-chatbot-for-woocommerce' ), [ 'rows' => 3 ] ); ?>
    <?php sellai_settings_row( $opts, 'terms_url', 'url', __( 'Terms page', 'sell-ai-chatbot-for-woocommerce' ), __( 'The assistant links it for questions about purchase conditions.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'faq_auto_replies', 'textarea', __( 'Ready answers without AI', 'sell-ai-chatbot-for-woocommerce' ), __( 'One per line: question|answer. Answered without calling the AI.', 'sell-ai-chatbot-for-woocommerce' ), [ 'rows' => 5 ] ); ?>
    </table>
    </div>
</details>
<p class="description"><a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-search-ai&tab=knowledge' ) ); ?>"><?php esc_html_e( 'Pages of your site (shipping, returns, FAQ): knowledge base →', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
<?php sellai_upgrade_banner(
    SellAI_I18n::ui( 'upgrade_persona_title', 'AI persona & industry templates' ),
    SellAI_I18n::ui( 'upgrade_persona_desc', 'Sell.AI Pro lets you choose a sales personality for the assistant (sales agent, expert advisor, stylist) and tailor its questions and advice to your industry with ready-made templates.' )
); ?>

<?php /* ══ TAB: Chat window ══ */ elseif ( $tab === 'design' ) : ?>

<div class="sa-card">
    <h2><?php esc_html_e( 'Chat window', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <table class="form-table" role="presentation">
    <?php sellai_settings_row( $opts, 'chat_title', 'text', __( 'Chat title', 'sell-ai-chatbot-for-woocommerce' ), '' ); ?>
    <?php sellai_settings_row( $opts, 'welcome_message', 'textarea', __( 'Welcome message', 'sell-ai-chatbot-for-woocommerce' ), '', [ 'rows' => 3, 'value' => SellAI_Options::decode_emoji( (string) $opts['welcome_message'] ) ] ); ?>
    <?php sellai_settings_row( $opts, 'quick_replies', 'textarea', __( 'Quick replies', 'sell-ai-chatbot-for-woocommerce' ), __( 'One per line, up to 4. Shown as buttons under the welcome message.', 'sell-ai-chatbot-for-woocommerce' ), [ 'rows' => 4, 'value' => SellAI_Options::quick_replies_field(), 'placeholder' => implode( "\n", SellAI_Options::default_quick_replies() ) ] ); ?>
        <tr>
            <th><?php esc_html_e( 'Style', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <fieldset class="sellai-styles">
                    <legend class="screen-reader-text"><?php esc_html_e( 'Style', 'sell-ai-chatbot-for-woocommerce' ); ?></legend>
                    <?php
                    $sellai_styles = [
                        'classic' => __( 'Classic', 'sell-ai-chatbot-for-woocommerce' ),
                        'soft'    => __( 'Soft', 'sell-ai-chatbot-for-woocommerce' ),
                        'minimal' => __( 'Minimal', 'sell-ai-chatbot-for-woocommerce' ),
                        'bold'    => __( 'Bold', 'sell-ai-chatbot-for-woocommerce' ),
                        'glass'   => __( 'Glass', 'sell-ai-chatbot-for-woocommerce' ),
                    ];
                    foreach ( $sellai_styles as $sellai_style => $sellai_style_label ) :
                        ?>
                        <label class="sellai-style-option">
                            <input type="radio" name="sellai_settings[widget_style]" value="<?php echo esc_attr( $sellai_style ); ?>" <?php checked( (string) ( $opts['widget_style'] ?? 'classic' ), $sellai_style ); ?> />
                            <img src="<?php echo esc_url( SELLAI_PLUGIN_URL . 'admin/images/style-' . $sellai_style . '.png' ); ?>" alt="" width="152" height="200" loading="lazy" />
                            <span><?php echo esc_html( $sellai_style_label ); ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <p class="description"><?php esc_html_e( 'All styles use your colour.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
    <?php sellai_settings_row( $opts, 'primary_color', 'color', __( 'Colour', 'sell-ai-chatbot-for-woocommerce' ), '' ); ?>
    <?php sellai_settings_row( $opts, 'position', 'select', __( 'Position', 'sell-ai-chatbot-for-woocommerce' ), '', [ 'choices' => [ 'bottom-right' => __( 'Bottom right', 'sell-ai-chatbot-for-woocommerce' ), 'bottom-left' => __( 'Bottom left', 'sell-ai-chatbot-for-woocommerce' ) ] ] ); ?>
        <tr>
            <th scope="row"><?php esc_html_e( 'Window size', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <?php
                // 2.1: sizes to click instead of two sliders; "Custom" shows the pixels.
                $sellai_w     = (int) ( $opts['chat_width'] ?? 380 );
                $sellai_h     = (int) ( $opts['chat_height'] ?? 560 );
                $sellai_sizes = [
                    'compact'  => [ __( 'Compact', 'sell-ai-chatbot-for-woocommerce' ), 340, 520 ],
                    'standard' => [ __( 'Standard', 'sell-ai-chatbot-for-woocommerce' ), 380, 560 ],
                    'large'    => [ __( 'Large', 'sell-ai-chatbot-for-woocommerce' ), 440, 680 ],
                ];
                $sellai_size = 'custom';
                foreach ( $sellai_sizes as $sellai_key => $sellai_def ) {
                    if ( $sellai_def[1] === $sellai_w && $sellai_def[2] === $sellai_h ) $sellai_size = $sellai_key;
                }
                ?>
                <fieldset class="sellai-sizes">
                    <legend class="screen-reader-text"><?php esc_html_e( 'Window size', 'sell-ai-chatbot-for-woocommerce' ); ?></legend>
                    <?php foreach ( $sellai_sizes + [ 'custom' => [ __( 'Custom', 'sell-ai-chatbot-for-woocommerce' ), $sellai_w, $sellai_h ] ] as $sellai_key => $sellai_def ) : ?>
                        <label class="sellai-size-option">
                            <input type="radio" name="sellai_chat_size" value="<?php echo esc_attr( $sellai_key ); ?>" data-w="<?php echo (int) $sellai_def[1]; ?>" data-h="<?php echo (int) $sellai_def[2]; ?>" <?php checked( $sellai_size, $sellai_key ); ?> />
                            <span class="sellai-size-card">
                                <span class="sellai-size-frame"><span class="sellai-size-win" style="width:<?php echo (int) round( $sellai_def[1] / 14 ); ?>px;height:<?php echo (int) round( $sellai_def[2] / 14 ); ?>px"></span></span>
                                <strong><?php echo esc_html( $sellai_def[0] ); ?></strong>
                                <small class="sellai-size-dims"><?php echo 'custom' === $sellai_key ? esc_html__( 'your size', 'sell-ai-chatbot-for-woocommerce' ) : esc_html( $sellai_def[1] . ' × ' . $sellai_def[2] ); ?></small>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <div class="sellai-size-custom"<?php echo 'custom' === $sellai_size ? '' : ' hidden'; ?>>
                    <label><?php esc_html_e( 'Width', 'sell-ai-chatbot-for-woocommerce' ); ?> <input type="number" name="sellai_settings[chat_width]" id="chat_width_val" class="small-text" value="<?php echo esc_attr( (string) $sellai_w ); ?>" min="320" max="900" /> px</label>
                    <label><?php esc_html_e( 'Height', 'sell-ai-chatbot-for-woocommerce' ); ?> <input type="number" name="sellai_settings[chat_height]" id="chat_height_val" class="small-text" value="<?php echo esc_attr( (string) $sellai_h ); ?>" min="400" max="900" /> px</label>
                </div>
                <p class="description"><?php esc_html_e( 'On computers. On phones the chat fills almost the whole screen. Customers can also make the window larger with the button in its header.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
    <?php sellai_settings_row( $opts, 'placeholder_text', 'text', __( 'Message field placeholder', 'sell-ai-chatbot-for-woocommerce' ), '' ); ?>
    <?php sellai_settings_row( $opts, 'launcher_style', 'select', __( 'Chat button', 'sell-ai-chatbot-for-woocommerce' ), __( 'On phones the button is always round.', 'sell-ai-chatbot-for-woocommerce' ), [ 'choices' => [ 'pill' => __( 'Icon and text', 'sell-ai-chatbot-for-woocommerce' ), 'round' => __( 'Round, icon only', 'sell-ai-chatbot-for-woocommerce' ) ] ] ); ?>
    <?php sellai_settings_row( $opts, 'launcher_label', 'text', __( 'Button text', 'sell-ai-chatbot-for-woocommerce' ), __( 'Empty = "Ask AI" in the chat language.', 'sell-ai-chatbot-for-woocommerce' ), [ 'placeholder' => SellAI_I18n::get( 'launcher_label' ) ] ); ?>
    <?php sellai_settings_row( $opts, 'launcher_thumbs', 'bool', __( 'Product photos in the button', 'sell-ai-chatbot-for-woocommerce' ), __( 'On phones, show 2 photos of the welcome screen products in the round button instead of the icon.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'showcase', 'select', __( 'Products on the welcome screen', 'sell-ai-chatbot-for-woocommerce' ), __( 'Photos of up to 3 products under the welcome message. A tap asks the assistant about them.', 'sell-ai-chatbot-for-woocommerce' ), [ 'choices' => [
        'bestsellers' => __( 'Best sellers', 'sell-ai-chatbot-for-woocommerce' ),
        'featured'    => __( 'Featured products', 'sell-ai-chatbot-for-woocommerce' ),
        'sale'        => __( 'Products on sale', 'sell-ai-chatbot-for-woocommerce' ),
        'latest'      => __( 'Newest products', 'sell-ai-chatbot-for-woocommerce' ),
        'manual'      => __( 'Products I choose', 'sell-ai-chatbot-for-woocommerce' ),
        'off'         => __( 'None', 'sell-ai-chatbot-for-woocommerce' ),
    ] ] ); ?>
    <?php sellai_settings_row( $opts, 'showcase_ids', 'text', __( 'Chosen products', 'sell-ai-chatbot-for-woocommerce' ), __( 'Product IDs separated by commas (for "Products I choose").', 'sell-ai-chatbot-for-woocommerce' ), [ 'placeholder' => '12, 34, 56' ] ); ?>
    <?php sellai_settings_row( $opts, 'ai_notice', 'bool', __( 'AI notice', 'sell-ai-chatbot-for-woocommerce' ), __( 'Show under the welcome message that an AI answers, with a link to the privacy policy.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
        <tr>
            <th><?php esc_html_e( 'Button icon', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <?php
                $current_icon = $opts['chat_icon'] ?? 'chat';
                $icon_options = [
                    'chat'      => [ 'label' => __( 'Chat bubble', 'sell-ai-chatbot-for-woocommerce' ), 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M4.913 2.658c2.075-.27 4.19-.408 6.337-.408 2.147 0 4.262.139 6.337.408 1.922.25 3.291 1.861 3.405 3.727a4.403 4.403 0 0 0-1.032-.211 50.89 50.89 0 0 0-8.42 0c-2.358.196-4.04 2.19-4.04 4.434v4.286a4.47 4.47 0 0 0 2.433 3.984L7.28 21.53A.75.75 0 0 1 6 21v-4.03a48.527 48.527 0 0 1-1.087-.128C2.905 16.58 1.5 14.833 1.5 12.862V6.638c0-1.97 1.405-3.718 3.413-3.979Z"/><path d="M15.75 7.5c-1.376 0-2.739.057-4.086.169C10.124 7.797 9 9.103 9 10.609v4.285c0 1.507 1.128 2.814 2.67 2.94 1.243.102 2.5.157 3.768.165l2.782 2.781a.75.75 0 0 0 1.28-.53v-2.39l.33-.026c1.542-.125 2.67-1.433 2.67-2.94v-4.286c0-1.505-1.125-2.811-2.664-2.94A49.392 49.392 0 0 0 15.75 7.5Z"/></svg>' ],
                    'robot'     => [ 'label' => __( 'Robot', 'sell-ai-chatbot-for-woocommerce' ), 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M16.5 7.5h-9v9h9v-9Z"/><path fill-rule="evenodd" d="M8.25 2.25A.75.75 0 0 1 9 3v.75h2.25V3a.75.75 0 0 1 1.5 0v.75H15V3a.75.75 0 0 1 1.5 0v.75h.75a3 3 0 0 1 3 3v.75H21A.75.75 0 0 1 21 9h-.75v2.25H21a.75.75 0 0 1 0 1.5h-.75V15H21a.75.75 0 0 1 0 1.5h-.75v.75a3 3 0 0 1-3 3h-.75V21a.75.75 0 0 1-1.5 0v-.75h-2.25V21a.75.75 0 0 1-1.5 0v-.75H9V21a.75.75 0 0 1-1.5 0v-.75h-.75a3 3 0 0 1-3-3v-.75H3A.75.75 0 0 1 3 15h.75v-2.25H3a.75.75 0 0 1 0-1.5h.75V9H3a.75.75 0 0 1 0-1.5h.75v-.75a3 3 0 0 1 3-3h.75V3a.75.75 0 0 1 .75-.75ZM6 6.75A.75.75 0 0 1 6.75 6h10.5a.75.75 0 0 1 .75.75v10.5a.75.75 0 0 1-.75.75H6.75a.75.75 0 0 1-.75-.75V6.75Z" clip-rule="evenodd"/></svg>' ],
                    'star'      => [ 'label' => __( 'Star', 'sell-ai-chatbot-for-woocommerce' ), 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M10.788 3.21c.448-1.077 1.976-1.077 2.424 0l2.082 5.006 5.404.434c1.164.093 1.636 1.545.749 2.305l-4.117 3.527 1.257 5.273c.271 1.136-.964 2.033-1.96 1.425L12 18.354 7.373 21.18c-.996.608-2.231-.29-1.96-1.425l1.257-5.273-4.117-3.527c-.887-.76-.415-2.212.749-2.305l5.404-.434 2.082-5.005Z" clip-rule="evenodd"/></svg>' ],
                    'lightning' => [ 'label' => __( 'Lightning', 'sell-ai-chatbot-for-woocommerce' ), 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M14.615 1.595a.75.75 0 0 1 .359.852L12.982 9.75h7.268a.75.75 0 0 1 .548 1.262l-10.5 11.25a.75.75 0 0 1-1.272-.71l1.992-7.302H3.818a.75.75 0 0 1-.548-1.262l10.5-11.25a.75.75 0 0 1 .845-.143Z" clip-rule="evenodd"/></svg>' ],
                    'heart'     => [ 'label' => __( 'Heart', 'sell-ai-chatbot-for-woocommerce' ), 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="m11.645 20.91-.007-.003-.022-.012a15.247 15.247 0 0 1-.383-.218 25.18 25.18 0 0 1-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0 1 12 5.052 5.5 5.5 0 0 1 16.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 0 1-4.244 3.17 15.247 15.247 0 0 1-.383.219l-.022.012-.007.004-.003.001a.752.752 0 0 1-.704 0l-.003-.001Z"/></svg>' ],
                    'sparkles'  => [ 'label' => __( 'Sparkles', 'sell-ai-chatbot-for-woocommerce' ), 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M9 4.5a.75.75 0 0 1 .721.544l.813 2.846a3.75 3.75 0 0 0 2.576 2.576l2.846.813a.75.75 0 0 1 0 1.442l-2.846.813a3.75 3.75 0 0 0-2.576 2.576l-.813 2.846a.75.75 0 0 1-1.442 0l-.813-2.846a3.75 3.75 0 0 0-2.576-2.576l-2.846-.813a.75.75 0 0 1 0-1.442l2.846-.813A3.75 3.75 0 0 0 7.466 7.89l.813-2.846A.75.75 0 0 1 9 4.5ZM18 1.5a.75.75 0 0 1 .728.568l.258 1.036c.236.94.97 1.674 1.91 1.91l1.036.258a.75.75 0 0 1 0 1.456l-1.036.258c-.94.236-1.674.97-1.91 1.91l-.258 1.036a.75.75 0 0 1-1.456 0l-.258-1.036a2.625 2.625 0 0 0-1.91-1.91l-1.036-.258a.75.75 0 0 1 0-1.456l1.036-.258a2.625 2.625 0 0 0 1.91-1.91l.258-1.036A.75.75 0 0 1 18 1.5ZM16.5 15a.75.75 0 0 1 .712.513l.394 1.183c.15.447.5.799.948.948l1.183.395a.75.75 0 0 1 0 1.422l-1.183.395c-.447.15-.799.5-.948.948l-.395 1.183a.75.75 0 0 1-1.422 0l-.395-1.183a1.5 1.5 0 0 0-.948-.948l-1.183-.395a.75.75 0 0 1 0-1.422l1.183-.395c.447-.15.799-.5.948-.948l.395-1.183A.75.75 0 0 1 16.5 15Z" clip-rule="evenodd"/></svg>' ],
                    'custom'    => [ 'label' => __( 'Custom image', 'sell-ai-chatbot-for-woocommerce' ), 'svg' => '' ],
                ];
                ?>
                <?php
                $svg_allowed = [
                    'svg'    => [ 'xmlns' => [], 'viewBox' => [], 'fill' => [], 'class' => [], 'aria-hidden' => [], 'focusable' => [] ],
                    'path'   => [ 'd' => [], 'fill-rule' => [], 'clip-rule' => [], 'fill' => [] ],
                    'g'      => [ 'fill' => [] ],
                    'rect'   => [ 'x' => [], 'y' => [], 'width' => [], 'height' => [], 'fill' => [], 'rx' => [] ],
                    'circle' => [ 'cx' => [], 'cy' => [], 'r' => [], 'fill' => [] ],
                ];
                ?>
                <div class="sellai-icon-picker" id="sellai-icon-picker">
                    <?php foreach ( $icon_options as $val => $ico ) : ?>
                    <label class="sellai-icon-option <?php echo $current_icon === $val ? 'is-selected' : ''; ?>" title="<?php echo esc_attr($ico['label']); ?>">
                        <input type="radio" name="sellai_settings[chat_icon]" value="<?php echo esc_attr($val); ?>"
                               <?php checked($current_icon,$val); ?> style="display:none">
                        <span class="sellai-icon-option-inner">
                            <?php if ( $val === 'custom' ) : ?>
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M1.5 6a2.25 2.25 0 0 1 2.25-2.25h16.5A2.25 2.25 0 0 1 22.5 6v12a2.25 2.25 0 0 1-2.25 2.25H3.75A2.25 2.25 0 0 1 1.5 18V6ZM3 16.06V18c0 .414.336.75.75.75h16.5A.75.75 0 0 0 21 18v-1.94l-2.69-2.689a1.5 1.5 0 0 0-2.12 0l-.88.879.97.97a.75.75 0 1 1-1.06 1.06l-5.16-5.159a1.5 1.5 0 0 0-2.12 0L3 16.061Zm10.125-7.81a1.125 1.125 0 1 1 2.25 0 1.125 1.125 0 0 1-2.25 0Z" clip-rule="evenodd"/></svg>
                            <?php else : ?>
                                <?php echo wp_kses( $ico['svg'], $svg_allowed ); ?>
                            <?php endif; ?>
                            <span class="sellai-icon-option-label"><?php echo esc_html($ico['label']); ?></span>
                        </span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div id="sellai-custom-icon-wrap" style="<?php echo esc_attr( ($current_icon === 'custom') ? '' : 'display:none;' ); ?>margin-top:10px;">
                    <input type="url" name="sellai_settings[chat_icon_url]"
                           value="<?php echo esc_attr($opts['chat_icon_url'] ?? ''); ?>"
                           class="large-text"
                           placeholder="<?php esc_attr_e( 'https://…/icon.png', 'sell-ai-chatbot-for-woocommerce' ); ?>" />
                    <p class="description"><?php esc_html_e( 'URL of a custom icon image (PNG, SVG, WebP). Recommended size: 40×40 px.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
                </div>
            </td>
        </tr>
    <?php sellai_settings_row( $opts, 'show_on_mobile', 'bool', __( 'Phones', 'sell-ai-chatbot-for-woocommerce' ), __( 'Show the chat on phones.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'hide_on_pages', 'textarea', __( 'Hide on pages', 'sell-ai-chatbot-for-woocommerce' ), __( 'Page IDs, slugs or URL paths, separated by commas or new lines.', 'sell-ai-chatbot-for-woocommerce' ), [ 'rows' => 2 ] ); ?>
    </table>
</div>
<div class="sa-card">
    <h2><?php esc_html_e( 'Products in the chat', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <table class="form-table" role="presentation">
    <?php sellai_settings_row( $opts, 'show_product_cards', 'bool', __( 'Product cards', 'sell-ai-chatbot-for-woocommerce' ), __( 'Show products as cards.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'cards_layout', 'select', __( 'Card layout', 'sell-ai-chatbot-for-woocommerce' ), __( 'In a row, several products scroll sideways and a cart button sits on each photo.', 'sell-ai-chatbot-for-woocommerce' ), [ 'choices' => [ 'carousel' => __( 'In a row (carousel)', 'sell-ai-chatbot-for-woocommerce' ), 'list' => __( 'List', 'sell-ai-chatbot-for-woocommerce' ) ] ] ); ?>
    <?php sellai_settings_row( $opts, 'enable_cart_add', 'bool', __( 'Add to cart', 'sell-ai-chatbot-for-woocommerce' ), __( '"Add to cart" button on the cards.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'enable_wishlist', 'bool', __( 'Wishlist', 'sell-ai-chatbot-for-woocommerce' ), __( '"Add to wishlist" button (needs YITH WooCommerce Wishlist or a compatible plugin).', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    </table>
</div>
<div class="sa-card">
    <h2><?php esc_html_e( 'Answers', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <table class="form-table" role="presentation">
    <?php sellai_settings_row( $opts, 'follow_ups', 'bool', __( 'Follow-up questions', 'sell-ai-chatbot-for-woocommerce' ), __( 'Under an answer, suggest 2-3 questions the customer may ask next.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'feedback_enabled', 'bool', __( 'Answer ratings', 'sell-ai-chatbot-for-woocommerce' ), __( 'Thumbs up / down under answers. Ratings and comments are shown in Conversations (needs conversation logging).', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    </table>
</div>
<details class="sa-card">
    <summary><?php esc_html_e( 'More', 'sell-ai-chatbot-for-woocommerce' ); ?></summary>
    <div class="sa-details-body">
    <table class="form-table" role="presentation">
    <?php sellai_settings_row( $opts, 'quick_actions_enabled', 'bool', __( 'Quick replies', 'sell-ai-chatbot-for-woocommerce' ), __( 'Show the quick replies.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'auto_open', 'bool', __( 'Open by itself', 'sell-ai-chatbot-for-woocommerce' ), __( 'Open the chat by itself after the number of seconds below.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'auto_open_delay', 'int', __( 'Open after (seconds)', 'sell-ai-chatbot-for-woocommerce' ), '', [ 'min' => 1, 'max' => 60 ] ); ?>
        <tr>
            <th><?php esc_html_e( 'Button offset', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <div style="display:flex;align-items:center;gap:20px;">
                    <label style="display:flex;align-items:center;gap:6px;font-size:13px;">
                        <?php esc_html_e( 'Side', 'sell-ai-chatbot-for-woocommerce' ); ?>
                        <input type="number" name="sellai_settings[offset_x]"
                               value="<?php echo esc_attr($opts['offset_x'] ?? 24); ?>" min="0" max="500" class="small-text" style="width:64px;" />
                        px
                    </label>
                    <label style="display:flex;align-items:center;gap:6px;font-size:13px;">
                        <?php esc_html_e( 'Bottom', 'sell-ai-chatbot-for-woocommerce' ); ?>
                        <input type="number" name="sellai_settings[offset_y]"
                               value="<?php echo esc_attr($opts['offset_y'] ?? 24); ?>" min="0" max="500" class="small-text" style="width:64px;" />
                        px
                    </label>
                </div>
                <p class="description"><?php esc_html_e( 'Distance of the button from the screen edge (in pixels).', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Product cards shown', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                    <label style="display:flex;align-items:center;gap:6px;font-size:13px;">
                        <?php esc_html_e( 'Min', 'sell-ai-chatbot-for-woocommerce' ); ?>
                        <input type="number" name="sellai_settings[min_product_cards]"
                               value="<?php echo esc_attr($opts['min_product_cards'] ?? 1); ?>"
                               min="0" max="20" class="small-text" style="width:60px;" />
                    </label>
                    <label style="display:flex;align-items:center;gap:6px;font-size:13px;">
                        <?php esc_html_e( 'Max', 'sell-ai-chatbot-for-woocommerce' ); ?>
                        <input type="number" name="sellai_settings[max_product_cards]"
                               value="<?php echo esc_attr($opts['max_product_cards'] ?? 6); ?>"
                               min="1" max="20" class="small-text" style="width:60px;" />
                    </label>
                </div>
                <p class="description"><?php esc_html_e( 'Min — minimum cards shown per response (0 = no minimum). Max — hard cap on cards per response (1–20).', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
    <?php sellai_settings_row( $opts, 'products_in_context', 'int', __( 'Products considered per reply', 'sell-ai-chatbot-for-woocommerce' ), __( '5–100.', 'sell-ai-chatbot-for-woocommerce' ), [ 'min' => 5, 'max' => 100 ] ); ?>
    <tr><th scope="row"><?php esc_html_e( 'Shortcodes', 'sell-ai-chatbot-for-woocommerce' ); ?></th><td><code>[sellai_chatbot]</code> <?php esc_html_e( 'chat in the page content: a search bar with suggested questions, the answers open right below it', 'sell-ai-chatbot-for-woocommerce' ); ?> (<code>title="…" placeholder="…" products="1" height="600px"</code>; <code>layout="window"</code> <?php esc_html_e( 'for a chat window', 'sell-ai-chatbot-for-woocommerce' ); ?>)<br><code>[sellai_fullpage]</code> <?php esc_html_e( 'full page chat', 'sell-ai-chatbot-for-woocommerce' ); ?><br><code>[sellai_fullpage title="…" welcome="…" height="720px"]</code> <?php esc_html_e( 'heading and text of the start screen, chat height (px or vh)', 'sell-ai-chatbot-for-woocommerce' ); ?><br><code>[sellai_recommendations limit="4" context="auto"]</code> <?php esc_html_e( 'products picked for the visitor with "Add to cart" and "Ask AI"; context: auto, cart, history or popular', 'sell-ai-chatbot-for-woocommerce' ); ?></td></tr>
    </table>
    </div>
</details>


<?php /* ══ TAB: Enquiries (as in Sell.AI Services) ══ */ elseif ( $tab === 'contact' ) : ?>

<div class="sa-card">
    <h2><?php esc_html_e( 'Enquiries', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <table class="form-table" role="presentation">
    <?php sellai_settings_row( $opts, 'lead_capture_enabled', 'bool', __( 'Enquiry form', 'sell-ai-chatbot-for-woocommerce' ), __( 'The assistant offers a short form when a customer wants help from a person, a quote or a bulk order, or to be contacted.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'lead_open', 'select', __( 'How the form opens', 'sell-ai-chatbot-for-woocommerce' ), __( 'With a button, the customer decides when to leave their details.', 'sell-ai-chatbot-for-woocommerce' ), [ 'choices' => [ 'button' => __( 'The assistant shows a "Leave your contact details" button (recommended)', 'sell-ai-chatbot-for-woocommerce' ), 'auto' => __( 'The form opens by itself', 'sell-ai-chatbot-for-woocommerce' ) ] ] ); ?>
    <?php sellai_settings_row( $opts, 'lead_notify_email', 'email', __( 'Send enquiries to', 'sell-ai-chatbot-for-woocommerce' ), __( 'Empty = the site admin e-mail.', 'sell-ai-chatbot-for-woocommerce' ), [ 'placeholder' => (string) get_option( 'admin_email' ) ] ); ?>
    <?php sellai_settings_row( $opts, 'lead_confirm_message', 'textarea', __( 'Confirmation in the chat', 'sell-ai-chatbot-for-woocommerce' ), '', [ 'rows' => 2, 'placeholder' => SellAI_Leads::default_confirm_message() ] ); ?>
    <?php sellai_settings_row( $opts, 'privacy_url', 'url', __( 'Privacy policy link', 'sell-ai-chatbot-for-woocommerce' ), __( 'Shown next to the consent checkbox. Empty = the privacy policy page set in Settings → Privacy.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'lead_customer_email', 'bool', __( 'Confirmation e-mail', 'sell-ai-chatbot-for-woocommerce' ), __( 'Also send a confirmation e-mail to the customer (when they gave an e-mail address).', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'lead_customer_subject', 'text', __( 'Confirmation subject', 'sell-ai-chatbot-for-woocommerce' ), __( 'Empty = "We have received your enquiry".', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'lead_customer_body', 'textarea', __( 'Confirmation text', 'sell-ai-chatbot-for-woocommerce' ), __( 'Empty = a short default text. You can use {name} and {business}.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    </table>
</div>
<details class="sa-card">
    <summary><?php esc_html_e( 'More', 'sell-ai-chatbot-for-woocommerce' ); ?></summary>
    <div class="sa-details-body">
    <table class="form-table" role="presentation">
    <?php sellai_settings_row( $opts, 'lead_notify_admin', 'bool', __( 'E-mail to you', 'sell-ai-chatbot-for-woocommerce' ), __( 'Send me each enquiry with an AI summary of the conversation.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
        <tr>
            <th><label for="sellai_lead_capture_trigger"><?php esc_html_e( 'Also offer the form', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <select id="sellai_lead_capture_trigger" name="sellai_settings[lead_capture_trigger]">
                    <option value="out_of_stock" <?php selected( $opts['lead_capture_trigger'] ?? 'out_of_stock', 'out_of_stock' ); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_lead_oos', 'Out of stock — show form when product is unavailable' ) ); ?></option>
                    <option value="after_n_messages" <?php selected( $opts['lead_capture_trigger'] ?? 'out_of_stock', 'after_n_messages' ); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_lead_after_n', 'After N messages — show form after a number of user messages' ) ); ?></option>
                    <option value="proactive" <?php selected( $opts['lead_capture_trigger'] ?? 'out_of_stock', 'proactive' ); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_lead_proactive', 'Proactive — offer the email form once, after the first answer' ) ); ?></option>
                </select>
                <p class="description"><?php esc_html_e( 'The form is always offered when the customer asks to be contacted.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
        <tr id="sellai-lead-delay-row" style="<?php echo esc_attr( ( $opts['lead_capture_trigger'] ?? 'out_of_stock' ) === 'after_n_messages' ? '' : 'display:none;' ); ?>">
            <th><label for="sellai_lead_capture_delay"><?php esc_html_e( 'Messages before form', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <input type="number" id="sellai_lead_capture_delay" name="sellai_settings[lead_capture_delay]"
                       value="<?php echo esc_attr( $opts['lead_capture_delay'] ?? 3 ); ?>"
                       min="1" max="20" step="1" style="width:70px;" />
                <p class="description"><?php esc_html_e( 'Number of user messages before the lead form appears automatically.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
    </table>
    </div>
</details>

<?php /* ══ TAB: Limits and data (as in Sell.AI Services) ══ */ elseif ( $tab === 'advanced' ) : ?>

<div class="sa-card">
    <h2><?php esc_html_e( 'Limits and data', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
    <table class="form-table" role="presentation">
    <?php sellai_settings_row( $opts, 'msg_limit_session', 'int', __( 'Messages per conversation', 'sell-ai-chatbot-for-woocommerce' ), __( '0 = no limit.', 'sell-ai-chatbot-for-woocommerce' ), [ 'max' => 500 ] ); ?>
    <?php sellai_settings_row( $opts, 'msg_limit_hour', 'int', __( 'Messages per visitor per hour', 'sell-ai-chatbot-for-woocommerce' ), __( 'Counted by IP address. 0 = no limit.', 'sell-ai-chatbot-for-woocommerce' ), [ 'max' => 1000 ] ); ?>
    <?php sellai_settings_row( $opts, 'daily_request_limit', 'int', __( 'AI replies per day (whole site)', 'sell-ai-chatbot-for-woocommerce' ), __( 'Protects your AI budget. 0 = no limit.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'history_turns', 'int', __( 'Conversation memory (exchanges)', 'sell-ai-chatbot-for-woocommerce' ), __( 'How many previous questions and answers are sent with each message.', 'sell-ai-chatbot-for-woocommerce' ), [ 'min' => 1, 'max' => 30 ] ); ?>
    <?php sellai_settings_row( $opts, 'log_retention_days', 'int', __( 'Keep conversations for (days)', 'sell-ai-chatbot-for-woocommerce' ), __( 'Older conversations are deleted automatically.', 'sell-ai-chatbot-for-woocommerce' ), [ 'min' => 1, 'max' => 365 ] ); ?>
    </table>
</div>
<details class="sa-card">
    <summary><?php esc_html_e( 'More', 'sell-ai-chatbot-for-woocommerce' ); ?></summary>
    <div class="sa-details-body">
    <table class="form-table" role="presentation">
    <?php sellai_settings_row( $opts, 'msg_limit_day', 'int', __( 'Messages per visitor per day', 'sell-ai-chatbot-for-woocommerce' ), __( 'Counted by IP address. 0 = no limit.', 'sell-ai-chatbot-for-woocommerce' ), [ 'max' => 5000 ] ); ?>
    <?php sellai_settings_row( $opts, 'enable_logging', 'bool', __( 'Save conversations', 'sell-ai-chatbot-for-woocommerce' ), __( 'Save the conversations in the database (Conversations tab).', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    <?php sellai_settings_row( $opts, 'lead_retention_days', 'int', __( 'Keep enquiries for (days)', 'sell-ai-chatbot-for-woocommerce' ), __( '0 = keep forever.', 'sell-ai-chatbot-for-woocommerce' ), [ 'max' => 3650 ] ); ?>
    <?php sellai_settings_row( $opts, 'history_retention_days', 'int', __( 'Keep conversation summaries for (days)', 'sell-ai-chatbot-for-woocommerce' ), __( '0 = keep forever.', 'sell-ai-chatbot-for-woocommerce' ), [ 'max' => 3650 ] ); ?>
    <?php sellai_settings_row( $opts, 'product_blacklist', 'textarea', __( 'Hidden products', 'sell-ai-chatbot-for-woocommerce' ), __( 'Product IDs the assistant never shows, separated by commas.', 'sell-ai-chatbot-for-woocommerce' ), [ 'rows' => 2 ] ); ?>
    <?php sellai_settings_row( $opts, 'product_whitelist', 'textarea', __( 'Only these products', 'sell-ai-chatbot-for-woocommerce' ), __( 'Product IDs separated by commas. Empty = all products.', 'sell-ai-chatbot-for-woocommerce' ), [ 'rows' => 2 ] ); ?>
    <?php sellai_settings_row( $opts, 'delete_data_on_uninstall', 'bool', __( 'Delete data', 'sell-ai-chatbot-for-woocommerce' ), __( 'Delete all data of the plugin when it is deleted. Cannot be undone.', 'sell-ai-chatbot-for-woocommerce' ) ); ?>
    </table>
    </div>
</details>

<?php /* ═══════════════════════════ ADD-ON TABS (sellai_settings_tabs) ══ */ elseif ( isset( $extra_tabs[ $tab ] ) ) : ?>

<?php
/**
 * Renders an add-on Settings tab registered through sellai_settings_tabs.
 *
 * @since 1.5.0
 *
 * @param string $tab  Active tab slug.
 * @param array  $opts Current settings.
 */
do_action( 'sellai_settings_render_tab', $tab, $opts );
?>

<?php endif; ?>

<?php
/**
 * Extension point (G): Pro can render extra settings cards for the active tab.
 * No listeners by default = nothing rendered, form output unchanged.
 * Fired before the Save bar (regardless of which tab is active, same as
 * before) so Pro's cards (e.g. Smart Triggers on the Advanced tab) group
 * with their sibling cards instead of appearing detached below Save.
 */
do_action( 'sellai_settings_after_tab', $tab ?? '', $opts ?? array() );
?>

<p class="submit">
    <button type="submit" class="button button-primary"><?php esc_html_e( 'Save Changes', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
    <span id="sellai-save-status" aria-live="polite"></span>
</p>

</form>
<?php SellAI_Admin::page_footer(); ?>
