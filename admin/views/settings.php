<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap sellai-admin-wrap">

<!-- Top bar -->
<div class="sa-topbar">
    <div class="sa-topbar-left">
        <img src="<?php echo esc_url( plugins_url( 'admin/images/sellia-icon.svg', SELLAI_PLUGIN_FILE ) ); ?>" alt="Sell.AI" class="sa-topbar-logo-img">
        <div>
            <h1><?php esc_html_e( 'Settings', 'sell-ai-chatbot-for-woocommerce' ); ?> <span class="sa-pill">v<?php echo esc_html( SELLAI_VERSION ); ?></span></h1>
        </div>
    </div>
    <div class="sa-topbar-right">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-dashboard' ) ); ?>" class="sa-btn sa-btn-secondary">← <?php esc_html_e( 'Dashboard', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
    </div>
</div>

<?php if ( isset( $_GET['settings-updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></div>
<?php endif; ?>

<!-- Tab nav -->
<div class="sa-tab-nav">
    <?php foreach ( $tabs as $slug => $label ) : ?>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=sellai-settings&tab=' . $slug ) ); ?>"
       class="<?php echo esc_attr( $tab === $slug ? 'active' : '' ); ?>">
        <?php echo esc_html( $label ); ?>
    </a>
    <?php endforeach; ?>
</div>

<?php
// Advanced tab: persona / industry saved before 1.5.0 (own form, outside the settings form).
if ( $tab === 'advanced' ) {
    SellAI_Admin::render_legacy_prompt_notice();
}
?>

<form id="sellai-settings-form" class="sa-settings-form" data-tab="<?php echo esc_attr( $tab ); ?>">
<?php wp_nonce_field( 'sellai_save_tab', 'sellai_tab_nonce' ); ?>
<input type="hidden" name="tab" value="<?php echo esc_attr( $tab === 'advanced' ? 'advanced_all' : $tab ); ?>" />
<?php /* license tab removed in free version */ ?>
<div id="sellai-save-notice" style="display:none;margin-bottom:12px;" class="notice is-dismissible"></div>

<?php /* ════════════════════════════════════ TAB: API ══ */ if ( $tab === 'api' ) : ?>

<div class="sa-card">
    <div class="sa-card-title"><?php esc_html_e( 'OpenAI Connection', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <table class="form-table">
        <tr>
            <th><label for="sellai_api_key"><?php esc_html_e( 'API Key', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <?php
                $has_key       = (string) $opts['openai_api_key'] !== '';
                $key_hint      = $has_key ? '••••••••' . substr( (string) $opts['openai_api_key'], -4 ) : 'sk-…';
                $can_set_key   = SellAI_Options::can_change_api_key();
                ?>
                <div style="display:flex;gap:8px;align-items:center;">
                    <?php if ( $can_set_key ) : ?>
                    <input type="password" id="sellai_api_key" name="sellai_settings[openai_api_key]"
                           value=""
                           placeholder="<?php echo esc_attr( $key_hint ); ?>"
                           data-has-key="<?php echo $has_key ? '1' : '0'; ?>"
                           class="regular-text" autocomplete="new-password" />
                    <?php else : ?>
                    <?php /* Shop Managers: masked key only; the hidden field (no name, not submitted) lets "Test" check the saved key. */ ?>
                    <code><?php echo esc_html( $has_key ? $key_hint : '—' ); ?></code>
                    <input type="hidden" id="sellai_api_key" value="" data-has-key="<?php echo $has_key ? '1' : '0'; ?>" />
                    <?php endif; ?>
                    <button type="button" id="sellai-test-btn" class="sa-btn sa-btn-secondary"><?php esc_html_e( 'Test', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                    <span id="sellai-test-result"></span>
                </div>
                <?php if ( $can_set_key ) : ?>
                <div id="sellai-api-key-saved"<?php if ( ! $has_key ) : ?> style="display:none"<?php endif; ?>>
                <p class="description"><?php esc_html_e( 'A key is saved. Leave the field empty to keep it, or paste a new key to replace it.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
                <label style="display:inline-block;margin-top:4px;"><input type="checkbox" id="sellai_api_key_remove" name="sellai_settings[openai_api_key_remove]" value="1" />
                    <?php esc_html_e( 'Remove the saved API key', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
                </div>
                <?php else : ?>
                <p class="description sellai-api-key-admin-only"><?php echo esc_html( SellAI_I18n::ui( 'api_key_admin_only', 'Only an administrator can change the API key.' ) ); ?></p>
                <?php endif; ?>
                <p class="description"><?php /* translators: %s: URL link to platform.openai.com */ printf( esc_html__( 'Get your key at %s.', 'sell-ai-chatbot-for-woocommerce' ), '<a href="https://platform.openai.com/api-keys" target="_blank">platform.openai.com</a>' ); ?></p>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_model"><?php esc_html_e( 'Model', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <select id="sellai_model" name="sellai_settings[openai_model]">
                    <?php foreach ( [
                        'gpt-5'       => __( 'GPT-5 (recommended)', 'sell-ai-chatbot-for-woocommerce' ),
                        'gpt-5-mini'  => __( 'GPT-5 Mini — fast and cheap', 'sell-ai-chatbot-for-woocommerce' ),
                    ] as $v => $l ) : ?>
                    <option value="<?php echo esc_attr($v); ?>" <?php selected($opts['openai_model'],$v); ?>><?php echo esc_html($l); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_max_tokens"><?php esc_html_e( 'Max tokens', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <input type="number" id="sellai_max_tokens" name="sellai_settings[max_tokens]"
                       value="<?php echo esc_attr($opts['max_tokens']); ?>" min="100" max="4000" class="small-text" />
                <p class="description"><?php esc_html_e( 'Max response length (100–4000). Default: 600.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_temperature"><?php esc_html_e( 'Temperature', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <input type="number" id="sellai_temperature" name="sellai_settings[temperature]"
                       value="<?php echo esc_attr($opts['temperature']); ?>" min="0" max="1" step="0.1" class="small-text" />
                <p class="description"><?php esc_html_e( 'Response creativity (0–1). Lower = more predictable.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
    </table>
</div>

<div class="sa-card">
    <div class="sa-card-title"><?php esc_html_e( 'Chatbot status', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <?php
    $is_on      = (bool) SellAI_Options::get( 'global_enabled', 1 );
    $toggle_url = wp_nonce_url( admin_url( 'admin.php?action=sellai_toggle_global&state=' . ( $is_on ? 0 : 1 ) ), 'sellai_toggle_global' );
    ?>
    <div style="display:flex;align-items:center;justify-content:space-between;padding:4px 0;">
        <div>
            <strong><?php echo $is_on ? esc_html__( 'Chatbot active', 'sell-ai-chatbot-for-woocommerce' ) : esc_html__( 'Chatbot disabled', 'sell-ai-chatbot-for-woocommerce' ); ?></strong>
            <p class="description" style="margin:2px 0 0;"><?php esc_html_e( 'Quick enable/disable without changing settings.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
        </div>
        <div style="display:flex;align-items:center;gap:10px;">
            <span class="sa-badge <?php echo esc_attr( $is_on ? 'sa-badge-green' : 'sa-badge-red' ); ?>">
                <span class="sa-dot <?php echo esc_attr( $is_on ? 'sa-dot-green' : 'sa-dot-red' ); ?>"></span>
                <?php echo $is_on ? esc_html__( 'Online', 'sell-ai-chatbot-for-woocommerce' ) : esc_html__( 'Offline', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </span>
            <a href="<?php echo esc_url($toggle_url); ?>" class="sa-btn sa-btn-secondary">
                <?php echo $is_on ? esc_html__( 'Disable', 'sell-ai-chatbot-for-woocommerce' ) : esc_html__( 'Enable', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </a>
        </div>
    </div>
</div>

<details class="sa-card">
    <summary><?php esc_html_e( 'Shortcodes', 'sell-ai-chatbot-for-woocommerce' ); ?></summary>
    <div class="sa-details-body">
    <table class="form-table">
        <tr>
            <th><?php esc_html_e( 'Embedded chat', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td><code style="font-size:14px;padding:5px 10px;background:var(--sa-bg);border-radius:6px;display:inline-block;">[sellai_chatbot]</code>
                <p class="description"><?php esc_html_e( 'Embeds the chat widget in page content.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Full screen', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td><code style="font-size:14px;padding:5px 10px;background:var(--sa-bg);border-radius:6px;display:inline-block;">[sellai_fullpage]</code>
                <p class="description"><?php esc_html_e( 'Full page dedicated to chat.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></td>
        </tr>
    </table>
    </div>
</details>

<?php /* ══════════════════════════════ TAB: DESIGN ══ */ elseif ( $tab === 'design' ) : ?>

<div style="display:flex;gap:16px;">
<div style="flex:1;min-width:0;">

<div class="sa-card">
    <div class="sa-card-title"><?php esc_html_e( 'Appearance', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <table class="form-table">
        <tr>
            <th><label for="sellai_chat_title"><?php esc_html_e( 'Chatbot name', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><input type="text" id="sellai_chat_title" name="sellai_settings[chat_title]"
                       value="<?php echo esc_attr($opts['chat_title']); ?>" class="regular-text" /></td>
        </tr>
        <tr>
            <th><label for="sellai_welcome_message"><?php esc_html_e( 'Welcome message', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><textarea id="sellai_welcome_message" name="sellai_settings[welcome_message]"
                          rows="3" class="large-text"><?php echo esc_textarea( SellAI_Options::decode_emoji( (string) $opts['welcome_message'] ) ); ?></textarea></td>
        </tr>
        <tr>
            <th><label for="sellai_placeholder_text"><?php esc_html_e( 'Message input placeholder', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><input type="text" id="sellai_placeholder_text" name="sellai_settings[placeholder_text]"
                       value="<?php echo esc_attr( $opts['placeholder_text'] ); ?>" class="large-text" /></td>
        </tr>
        <tr>
            <th><label for="sellai_primary_color"><?php esc_html_e( 'Accent color', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <input type="text" id="sellai_primary_color" name="sellai_settings[primary_color]"
                       value="<?php echo esc_attr($opts['primary_color']); ?>" class="sellai-color-field" data-default-color="#7c3aed" />
            </td>
        </tr>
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
        <tr>
            <th><?php esc_html_e( 'Button position', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <select name="sellai_settings[position]">
                    <option value="bottom-right" <?php selected($opts['position'],'bottom-right'); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_pos_bottom_right', 'Bottom right' ) ); ?></option>
                    <option value="bottom-left"  <?php selected($opts['position'],'bottom-left'); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_pos_bottom_left', 'Bottom left' ) ); ?></option>
                </select>
            </td>
        </tr>
    </table>
</div>

<details class="sa-card">
    <summary><?php esc_html_e( 'Advanced positioning', 'sell-ai-chatbot-for-woocommerce' ); ?></summary>
    <div class="sa-details-body">
    <table class="form-table">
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
            <th><?php esc_html_e( 'Window size', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <div class="sellai-size-row">
                    <label><?php esc_html_e( 'W.', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
                    <input type="range" min="280" max="900" value="<?php echo esc_attr($opts['chat_width']); ?>" class="sellai-range" id="chat_width_range" />
                    <input type="number" name="sellai_settings[chat_width]" id="chat_width_val" class="sellai-range-num"
                           value="<?php echo esc_attr($opts['chat_width']); ?>" min="280" max="900" />
                    <span class="sellai-range-unit">px</span>
                </div>
                <div class="sellai-size-row" style="margin-top:8px;">
                    <label><?php esc_html_e( 'H.', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
                    <input type="range" min="300" max="900" value="<?php echo esc_attr($opts['chat_height']); ?>" class="sellai-range" id="chat_height_range" />
                    <input type="number" name="sellai_settings[chat_height]" id="chat_height_val" class="sellai-range-num"
                           value="<?php echo esc_attr($opts['chat_height']); ?>" min="300" max="900" />
                    <span class="sellai-range-unit">px</span>
                </div>
            </td>
        </tr>
    </table>
    </div>
</details>

<div class="sa-card">
    <div class="sa-card-title"><?php esc_html_e( 'Behaviour', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <table class="form-table">
        <tr>
            <th><?php esc_html_e( 'Visibility', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <label><input type="checkbox" name="sellai_settings[show_on_mobile]" value="1" <?php checked($opts['show_on_mobile'],1); ?> />
                    <?php esc_html_e( 'Show on mobile devices', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
            </td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Auto-open', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <label><input type="checkbox" name="sellai_settings[auto_open]" value="1" <?php checked($opts['auto_open'],1); ?> />
                    <?php esc_html_e( 'Open automatically after', 'sell-ai-chatbot-for-woocommerce' ); ?>
                    <input type="number" name="sellai_settings[auto_open_delay]"
                           value="<?php echo esc_attr($opts['auto_open_delay']); ?>" min="1" max="60" class="small-text" style="width:50px;margin:0 4px;" />
                    <?php esc_html_e( 'seconds', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
            </td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Product cards', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <label><input type="checkbox" name="sellai_settings[show_product_cards]" value="1" <?php checked($opts['show_product_cards'],1); ?> />
                    <?php esc_html_e( 'Display products as cards', 'sell-ai-chatbot-for-woocommerce' ); ?></label><br>
                <label><input type="checkbox" name="sellai_settings[enable_cart_add]" value="1" <?php checked($opts['enable_cart_add'],1); ?> />
                    <?php esc_html_e( '"Add to cart" button in cards', 'sell-ai-chatbot-for-woocommerce' ); ?></label><br>
                <label><input type="checkbox" name="sellai_settings[enable_wishlist]" value="1" <?php checked($opts['enable_wishlist']??0,1); ?> />
                    <?php echo esc_html( SellAI_I18n::ui( 'field_wishlist', '"Add to wishlist" button' ) ); ?></label>
                <p class="description" style="margin-top:4px;"><?php echo esc_html( SellAI_I18n::ui( 'desc_wishlist', 'Requires YITH WooCommerce Wishlist or compatible plugin.' ) ); ?></p>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_products_in_context"><?php esc_html_e( 'Products in context', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <input type="number" id="sellai_products_in_context" name="sellai_settings[products_in_context]"
                       value="<?php echo esc_attr($opts['products_in_context']); ?>" min="5" max="100" class="small-text" />
                <p class="description"><?php esc_html_e( 'How many products AI considers per response (5–100).', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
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
    </table>
</div>

<details class="sa-card">
    <summary><?php esc_html_e( 'Quick actions', 'sell-ai-chatbot-for-woocommerce' ); ?></summary>
    <div class="sa-details-body">
    <table class="form-table">
        <tr>
            <th><?php esc_html_e( 'Enable', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td><label><input type="checkbox" name="sellai_settings[quick_actions_enabled]" value="1"
                <?php checked($opts['quick_actions_enabled'],1); ?> /> <?php esc_html_e( 'Show quick action buttons below message input', 'sell-ai-chatbot-for-woocommerce' ); ?></label></td>
        </tr>
        <?php for ( $i = 1; $i <= 3; $i++ ) : ?>
        <tr>
            <th><?php /* translators: %d: action number */ echo esc_html( sprintf( __( 'Action %d', 'sell-ai-chatbot-for-woocommerce' ), (int) $i ) ); ?></th>
            <td>
                <input type="text" name="sellai_settings[quick_action_<?php echo (int) $i; ?>_label]"
                       value="<?php echo esc_attr($opts["quick_action_{$i}_label"]); ?>"
                       class="regular-text" placeholder="<?php esc_attr_e( 'Label', 'sell-ai-chatbot-for-woocommerce' ); ?>" style="margin-bottom:4px;" /><br>
                <input type="text" name="sellai_settings[quick_action_<?php echo (int) $i; ?>_msg]"
                       value="<?php echo esc_attr($opts["quick_action_{$i}_msg"]); ?>"
                       class="regular-text" placeholder="<?php esc_attr_e( 'Message to send', 'sell-ai-chatbot-for-woocommerce' ); ?>" />
            </td>
        </tr>
        <?php endfor; ?>
    </table>
    </div>
</details>

</div><!-- col left -->

<!-- Live preview -->
<div style="flex-shrink:0;width:280px;position:sticky;top:32px;align-self:flex-start;">
    <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--sa-text-3);margin-bottom:8px;"><?php esc_html_e( 'Live preview', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <div id="sellai-live-preview" style="position:static;transform:none;pointer-events:auto;flex-direction:column;">
        <div class="sellai-preview-window">
            <div class="sellai-preview-header" id="sellai-preview-header" style="background:<?php echo esc_attr($opts['primary_color']); ?>;">
                <div class="sellai-preview-avatar" id="sellai-preview-avatar" style="background:<?php echo esc_attr($opts['primary_color']); ?>;border-radius:8px;"></div>
                <div>
                    <div class="sellai-preview-title" id="sellai-preview-title"><?php echo esc_html($opts['chat_title']); ?></div>
                    <div class="sellai-preview-status">● <?php esc_html_e( 'Online', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
                </div>
            </div>
            <div class="sellai-preview-messages">
                <div class="sellai-preview-bubble" id="sellai-preview-bubble"><?php echo esc_html( mb_substr( SellAI_Options::decode_emoji( (string) $opts['welcome_message'] ), 0, 80 ) ); ?></div>
            </div>
            <div class="sellai-preview-input">
                <span class="sellai-preview-placeholder"><?php esc_html_e( 'Write a message…', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                <div class="sellai-preview-send-btn" id="sellai-preview-send" style="background:<?php echo esc_attr($opts['primary_color']); ?>">➤</div>
            </div>
        </div>
        <div class="sellai-preview-toggle" id="sellai-preview-toggle" style="align-self:flex-end;background:<?php echo esc_attr($opts['primary_color']); ?>;">&#9679;</div>
    </div>
</div>

</div><!-- flex row -->

<?php /* ════════════════════════════════ TAB: ADVANCED ══ */ elseif ( $tab === 'advanced' ) : ?>

<div class="sa-card">
    <div class="sa-card-title"><?php echo esc_html( SellAI_I18n::ui( 'section_language', 'Language settings' ) ); ?></div>
    <table class="form-table">
        <tr>
            <th><label for="sellai_admin_locale"><?php echo esc_html( SellAI_I18n::ui( 'field_admin_locale', 'Admin panel language' ) ); ?></label></th>
            <td>
                <select id="sellai_admin_locale" name="sellai_settings[admin_locale]">
                    <?php foreach ( SellAI_I18n::available_admin_locales() as $v => $l ) : ?>
                    <option value="<?php echo esc_attr( $v ); ?>" <?php selected( $opts['admin_locale'] ?? '', $v ); ?>><?php echo esc_html( $l ); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php echo esc_html( SellAI_I18n::ui( 'desc_admin_locale', 'Language for admin panel UI elements, notifications and error messages.' ) ); ?></p>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_widget_locale"><?php echo esc_html( SellAI_I18n::ui( 'field_widget_locale', 'Widget language' ) ); ?></label></th>
            <td>
                <select id="sellai_widget_locale" name="sellai_settings[widget_locale]">
                    <?php foreach ( SellAI_I18n::available_locales() as $v => $l ) : ?>
                    <option value="<?php echo esc_attr( $v ); ?>" <?php selected( $opts['widget_locale'] ?? 'auto', $v ); ?>><?php echo esc_html( $l ); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php echo esc_html( SellAI_I18n::ui( 'desc_widget_locale', 'Language of the chat widget buttons and labels (buttons, placeholders, error messages).' ) ); ?></p>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_store_language"><?php echo esc_html( SellAI_I18n::ui( 'field_ai_lang', 'AI response language' ) ); ?></label></th>
            <td>
                <select id="sellai_store_language" name="sellai_settings[store_language]">
                    <option value="auto" <?php selected( $opts['store_language'] ?? 'auto', 'auto' ); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_lang_auto', "Auto — match customer's language" ) ); ?></option>
                    <?php foreach ( [
                        'Polish'     => 'Polish',
                        'English'    => 'English',
                        'German'     => 'German',
                        'French'     => 'French',
                        'Spanish'    => 'Spanish',
                        'Italian'    => 'Italian',
                        'Dutch'      => 'Dutch',
                        'Czech'      => 'Czech',
                        'Portuguese' => 'Portuguese',
                        'Swedish'    => 'Swedish',
                    ] as $v => $l ) : ?>
                    <option value="<?php echo esc_attr( $v ); ?>" <?php selected( $opts['store_language'] ?? 'auto', $v ); ?>><?php echo esc_html( $l ); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php echo esc_html( SellAI_I18n::ui( 'desc_ai_lang', 'Force the AI to always respond in this language, regardless of the language the customer writes in.' ) ); ?></p>
            </td>
        </tr>
    </table>
</div>

<div class="sa-card">
    <div class="sa-card-title"><?php echo esc_html( SellAI_I18n::ui( 'section_ai_prompt', 'AI Prompt' ) ); ?></div>
    <table class="form-table">
        <tr>
            <th><label for="sellai_response_tone"><?php echo esc_html( SellAI_I18n::ui( 'field_tone', 'Response tone' ) ); ?></label></th>
            <td>
                <select id="sellai_response_tone" name="sellai_settings[response_tone]">
                    <option value="formal"   <?php selected($opts['response_tone'],'formal'); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_tone_formal', 'Formal' ) ); ?></option>
                    <option value="friendly" <?php selected($opts['response_tone'],'friendly'); ?>><?php echo esc_html( SellAI_I18n::ui( 'tone_friendly', 'Friendly' ) ); ?></option>
                    <option value="casual"   <?php selected($opts['response_tone'],'casual'); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_tone_casual', 'Casual' ) ); ?></option>
                </select>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_response_length"><?php echo esc_html( SellAI_I18n::ui( 'field_length', 'Response length' ) ); ?></label></th>
            <td>
                <select id="sellai_response_length" name="sellai_settings[response_length]">
                    <option value="concise"  <?php selected($opts['response_length'],'concise'); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_len_concise', 'Concise' ) ); ?></option>
                    <option value="balanced" <?php selected($opts['response_length'],'balanced'); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_len_balanced', 'Balanced' ) ); ?></option>
                    <option value="detailed" <?php selected($opts['response_length'],'detailed'); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_len_detailed', 'Detailed' ) ); ?></option>
                </select>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_sales_mode"><?php echo esc_html( SellAI_I18n::ui( 'field_sales_mode', 'Sales mode' ) ); ?></label></th>
            <td>
                <select id="sellai_sales_mode" name="sellai_settings[sales_mode]">
                    <option value="passive"    <?php selected($opts['sales_mode'],'passive'); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_mode_passive', 'Passive' ) ); ?></option>
                    <option value="active"     <?php selected($opts['sales_mode'],'active'); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_mode_active', 'Active' ) ); ?></option>
                    <option value="aggressive" <?php selected($opts['sales_mode'],'aggressive'); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_mode_aggressive', 'Aggressive sales' ) ); ?></option>
                </select>
                <p class="description"><?php echo esc_html( SellAI_I18n::ui( 'desc_sales_mode', 'Passive: answers questions without pushing products. Active: recommends products naturally (default). Aggressive sales: recommends products in every answer and ends with a call to action.' ) ); ?></p>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_store_faq"><?php esc_html_e( 'Store FAQ', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><textarea id="sellai_store_faq" name="sellai_settings[store_faq]"
                          rows="4" class="large-text"><?php echo esc_textarea($opts['store_faq']??''); ?></textarea>
                <p class="description"><?php esc_html_e( 'Info about shipping, returns, etc. — AI will use this.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></td>
        </tr>
        <tr>
            <th><label for="sellai_system_prompt"><?php esc_html_e( 'Custom instructions', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><textarea id="sellai_system_prompt" name="sellai_settings[system_prompt]"
                          rows="5" class="large-text"><?php echo esc_textarea($opts['system_prompt']??''); ?></textarea>
                <p class="description"><?php esc_html_e( 'Additional instructions appended to every system prompt.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></td>
        </tr>
        <tr>
            <th><label for="sellai_forbidden_topics"><?php esc_html_e( 'Forbidden topics', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><textarea id="sellai_forbidden_topics" name="sellai_settings[forbidden_topics]"
                          rows="3" class="large-text"><?php echo esc_textarea($opts['forbidden_topics']??''); ?></textarea></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Options', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <label><input type="checkbox" name="sellai_settings[use_emoji]" value="1" <?php checked($opts['use_emoji'],1); ?> /> <?php esc_html_e( 'Use emoji in responses', 'sell-ai-chatbot-for-woocommerce' ); ?></label><br>
                <label style="margin-top:6px;display:inline-block;"><?php esc_html_e( 'Conversation memory:', 'sell-ai-chatbot-for-woocommerce' ); ?>
                    <input type="number" name="sellai_settings[history_turns]"
                           value="<?php echo esc_attr($opts['history_turns']); ?>" min="1" max="30" class="small-text" style="width:50px;margin:0 4px;" /> <?php esc_html_e( 'turns', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
            </td>
        </tr>
    </table>
</div>

<?php sellai_upgrade_banner(
    SellAI_I18n::ui( 'upgrade_persona_title', 'AI persona & industry templates' ),
    SellAI_I18n::ui( 'upgrade_persona_desc', 'Sell.AI Pro lets you choose a sales personality for the assistant (sales agent, expert advisor, stylist) and tailor its questions and advice to your industry with ready-made templates.' )
); ?>

<details class="sa-card">
    <summary><?php esc_html_e( 'Rate limiting (anti-bot)', 'sell-ai-chatbot-for-woocommerce' ); ?></summary>
    <div class="sa-details-body">
    <table class="form-table">
        <tr>
            <th><label><?php esc_html_e( 'Per session', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <input type="number" name="sellai_settings[msg_limit_session]"
                       value="<?php echo esc_attr($opts['msg_limit_session'] ?? 0); ?>"
                       min="0" max="500" class="small-text" />
                <span style="margin-left:5px"><?php esc_html_e( 'messages (0 = unlimited)', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                <p class="description"><?php esc_html_e( 'Max messages per single chat session. Resets when the customer clears the chat.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
        <tr>
            <th><label><?php esc_html_e( 'Per IP / hour', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <input type="number" name="sellai_settings[msg_limit_hour]"
                       value="<?php echo esc_attr($opts['msg_limit_hour'] ?? 0); ?>"
                       min="0" max="1000" class="small-text" />
                <span style="margin-left:5px"><?php esc_html_e( 'messages (0 = unlimited)', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                <p class="description"><?php esc_html_e( 'Max messages from the same IP address within one hour. Effective against simple bots.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
                <p class="description"><?php
                    /* translators: %s: filter name */
                    printf( esc_html__( 'Behind Cloudflare, a load balancer or another proxy all visitors may share one IP address — provide the real visitor IP with the %s filter.', 'sell-ai-chatbot-for-woocommerce' ), '<code>sellai_client_ip</code>' );
                ?></p>
            </td>
        </tr>
        <tr>
            <th><label><?php esc_html_e( 'Per IP / day', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <input type="number" name="sellai_settings[msg_limit_day]"
                       value="<?php echo esc_attr($opts['msg_limit_day'] ?? 0); ?>"
                       min="0" max="5000" class="small-text" />
                <span style="margin-left:5px"><?php esc_html_e( 'messages (0 = unlimited)', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                <p class="description"><?php esc_html_e( 'Max messages from the same IP address within 24 hours. Catches slow bots that stay under the hourly limit.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_daily_request_limit"><?php esc_html_e( 'Site-wide daily limit', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <input type="number" id="sellai_daily_request_limit" name="sellai_settings[daily_request_limit]"
                       value="<?php echo esc_attr( $opts['daily_request_limit'] ?? 1000 ); ?>"
                       min="0" max="1000000" class="small-text" style="width:90px;" />
                <span style="margin-left:5px"><?php esc_html_e( 'AI requests per day (0 = unlimited)', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                <p class="description"><?php esc_html_e( 'Cost safety net for the whole store. When reached, the chat shows a "temporarily unavailable" message until the next day (UTC) and no OpenAI requests are made.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
    </table>
    </div>
</details>

<div class="sa-card">
    <div class="sa-card-title"><?php esc_html_e( 'Logs & Data', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <table class="form-table">
        <tr>
            <th><?php esc_html_e( 'Logging', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td><label><input type="checkbox" name="sellai_settings[enable_logging]" value="1" <?php checked($opts['enable_logging'],1); ?> />
                <?php esc_html_e( 'Save all conversations to the database', 'sell-ai-chatbot-for-woocommerce' ); ?></label></td>
        </tr>
        <tr>
            <th><label><?php esc_html_e( 'Log retention', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><input type="number" name="sellai_settings[log_retention_days]"
                       value="<?php echo esc_attr($opts['log_retention_days']); ?>" min="1" max="365" class="small-text" />
                <span style="margin-left:5px"><?php esc_html_e( 'days', 'sell-ai-chatbot-for-woocommerce' ); ?></span></td>
        </tr>
        <tr>
            <th><label for="sellai_lead_retention_days"><?php esc_html_e( 'Lead retention', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><input type="number" id="sellai_lead_retention_days" name="sellai_settings[lead_retention_days]"
                       value="<?php echo esc_attr( $opts['lead_retention_days'] ?? 365 ); ?>" min="0" max="3650" class="small-text" />
                <span style="margin-left:5px"><?php esc_html_e( 'days (0 = keep forever)', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                <p class="description"><?php esc_html_e( 'Captured email leads older than this are deleted automatically.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></td>
        </tr>
        <tr>
            <th><label for="sellai_history_retention_days"><?php esc_html_e( 'Conversation history retention', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><input type="number" id="sellai_history_retention_days" name="sellai_settings[history_retention_days]"
                       value="<?php echo esc_attr( $opts['history_retention_days'] ?? 180 ); ?>" min="0" max="3650" class="small-text" />
                <span style="margin-left:5px"><?php esc_html_e( 'days (0 = keep forever)', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                <p class="description"><?php esc_html_e( 'Conversation summaries and viewed-product history older than this are deleted automatically.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></td>
        </tr>
        <?php sellai_upgrade_banner(
            __( 'Email Reports', 'sell-ai-chatbot-for-woocommerce' ),
            __( 'Pro emails you a daily or weekly report with conversations, new leads, chat-assisted orders and revenue — so you stay informed without logging in to WordPress.', 'sell-ai-chatbot-for-woocommerce' )
        ); ?>
    </table>
</div>

<details class="sa-card">
    <summary><?php esc_html_e( 'Product filtering', 'sell-ai-chatbot-for-woocommerce' ); ?></summary>
    <div class="sa-details-body">
    <table class="form-table">
        <tr>
            <th><label><?php esc_html_e( 'Blacklist (exclude)', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><textarea name="sellai_settings[product_blacklist]" rows="2" class="large-text"
                          placeholder="<?php esc_attr_e( 'Product IDs separated by commas', 'sell-ai-chatbot-for-woocommerce' ); ?>"><?php echo esc_textarea($opts['product_blacklist']??''); ?></textarea></td>
        </tr>
        <tr>
            <th><label><?php esc_html_e( 'Whitelist (only these)', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><textarea name="sellai_settings[product_whitelist]" rows="2" class="large-text"
                          placeholder="<?php esc_attr_e( 'Empty = all products', 'sell-ai-chatbot-for-woocommerce' ); ?>"><?php echo esc_textarea($opts['product_whitelist']??''); ?></textarea></td>
        </tr>
        <tr>
            <th><label><?php esc_html_e( 'Hide on pages', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><textarea name="sellai_settings[hide_on_pages]" rows="2" class="large-text"
                          placeholder="<?php esc_attr_e( 'e.g. 42, checkout, my-account/orders', 'sell-ai-chatbot-for-woocommerce' ); ?>"><?php echo esc_textarea($opts['hide_on_pages']??''); ?></textarea>
                <p class="description"><?php esc_html_e( 'Page/post IDs, slugs or URL paths, separated by commas or new lines. A path also hides the chat on its sub-pages.', 'sell-ai-chatbot-for-woocommerce' ); ?></p></td>
        </tr>
    </table>
    </div>
</details>

<details class="sa-card">
    <summary><?php esc_html_e( 'Content sources (FAQ, Privacy Policy, Terms)', 'sell-ai-chatbot-for-woocommerce' ); ?></summary>
    <div class="sa-details-body">
    <p style="font-weight:600;margin:0 0 8px;font-size:13px;"><?php esc_html_e( 'FAQ page', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
    <table class="form-table">
        <tr>
            <th><label for="sellai_faq_url"><?php esc_html_e( 'FAQ page URL', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <input type="url" id="sellai_faq_url" name="sellai_settings[faq_url]"
                           value="<?php echo esc_attr($opts['faq_url']??''); ?>"
                           class="regular-text" placeholder="https://yourstore.com/faq" />
                    <button type="button" id="sellai-btn-fetch-faq" class="sa-btn sa-btn-secondary"
                            data-doc-key="faq" data-source="faq_url">
                        ↓ <?php esc_html_e( 'Fetch content', 'sell-ai-chatbot-for-woocommerce' ); ?>
                    </button>
                    <span id="sellai-fetch-faq-status" style="font-size:13px;"></span>
                </div>
                <p class="description"><?php esc_html_e( 'AI will read this page and use it to answer customer questions about shipping, returns, etc. Click "Fetch content" after saving the URL to download and index the page.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
                <?php
                $has_faq_doc = trim( get_option('sellai_doc_faq','') ) !== '';
                if ( $has_faq_doc ) :
                    $faq_len = mb_strlen( get_option('sellai_doc_faq','') );
                ?>
                <div style="margin-top:8px;padding:8px 12px;background:var(--sa-surface);border:1px solid var(--sa-border-soft);border-radius:var(--sa-r-sm);display:flex;align-items:center;gap:10px;">
                    <span style="color:var(--sa-green);">✓ <?php /* translators: %d: character count */ echo esc_html( sprintf( __( 'Page indexed (%d characters)', 'sell-ai-chatbot-for-woocommerce' ), $faq_len ) ); ?></span>
                    <button type="button" class="sa-btn sa-btn-danger" style="font-size:11px;padding:3px 8px;"
                            onclick="if(confirm('<?php esc_attr_e( 'Delete the indexed FAQ content?', 'sell-ai-chatbot-for-woocommerce' ); ?>')){jQuery.post(SellAI_Admin.ajaxurl,{action:'sellai_delete_faq_doc',nonce:SellAI_Admin.nonce},function(){location.reload();});}">
                        <?php esc_html_e( 'Delete content', 'sell-ai-chatbot-for-woocommerce' ); ?>
                    </button>
                </div>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <p style="font-weight:600;margin:20px 0 8px;font-size:13px;"><?php esc_html_e( 'Privacy Policy &amp; Terms', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
    <table class="form-table">
        <tr>
            <th><label for="sellai_privacy_url"><?php esc_html_e( 'Privacy policy URL', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <input type="url" id="sellai_privacy_url" name="sellai_settings[privacy_url]"
                       value="<?php echo esc_attr($opts['privacy_url']??''); ?>"
                       class="regular-text" placeholder="https://yourstore.com/privacy-policy" />
                <p class="description"><?php esc_html_e( 'If provided, AI will direct customers to this page for GDPR/privacy questions.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
                <?php
                $has_privacy_doc = trim( get_option('sellai_doc_privacy','') ) !== '';
                if ( $has_privacy_doc ) : ?>
                <div style="margin-top:8px;padding:8px 12px;background:var(--sa-surface);border:1px solid var(--sa-border-soft);border-radius:var(--sa-r-sm);display:flex;align-items:center;gap:10px;">
                    <span style="color:var(--sa-green);">✓ <?php esc_html_e( 'PDF/DOCX document uploaded', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                    <button type="button" class="sa-btn sa-btn-danger" style="font-size:11px;padding:3px 8px;"
                            onclick="if(confirm('<?php esc_attr_e( 'Delete the uploaded privacy policy document?', 'sell-ai-chatbot-for-woocommerce' ); ?>')){jQuery('#sellai_delete_doc_privacy').val('1');jQuery('#sellai-settings-form').submit();}">
                        <?php esc_html_e( 'Delete document', 'sell-ai-chatbot-for-woocommerce' ); ?>
                    </button>
                    <input type="hidden" id="sellai_delete_doc_privacy" name="sellai_delete_doc_privacy" value="" />
                </div>
                <?php else : ?>
                <div style="margin-top:8px;">
                    <label style="font-size:12px;color:var(--sa-text-2);"><?php esc_html_e( 'Or upload a PDF/DOCX/TXT file (content will be read by AI):', 'sell-ai-chatbot-for-woocommerce' ); ?></label><br>
                    <div style="display:flex;gap:8px;align-items:center;margin-top:4px;">
                        <input type="file" id="sellai_doc_privacy_file" accept=".pdf,.docx,.txt" style="font-size:12px;" />
                        <button type="button" class="sa-btn sa-btn-secondary sellai-upload-doc-btn"
                                data-input="sellai_doc_privacy_file" data-doc-key="privacy">↑ <?php esc_html_e( 'Upload', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                        <span id="sellai-doc-status-privacy" style="font-size:12px;"></span>
                    </div>
                </div>
                <?php endif; ?>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_terms_url"><?php esc_html_e( 'Terms of service URL', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <input type="url" id="sellai_terms_url" name="sellai_settings[terms_url]"
                       value="<?php echo esc_attr($opts['terms_url']??''); ?>"
                       class="regular-text" placeholder="https://yourstore.com/terms" />
                <p class="description"><?php esc_html_e( 'If provided, AI will direct customers to this page for returns/purchase conditions questions.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
                <?php
                $has_terms_doc = trim( get_option('sellai_doc_terms','') ) !== '';
                if ( $has_terms_doc ) : ?>
                <div style="margin-top:8px;padding:8px 12px;background:var(--sa-surface);border:1px solid var(--sa-border-soft);border-radius:var(--sa-r-sm);display:flex;align-items:center;gap:10px;">
                    <span style="color:var(--sa-green);">✓ <?php esc_html_e( 'PDF/DOCX document uploaded', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                    <button type="button" class="sa-btn sa-btn-danger" style="font-size:11px;padding:3px 8px;"
                            onclick="if(confirm('<?php esc_attr_e( 'Delete the uploaded terms document?', 'sell-ai-chatbot-for-woocommerce' ); ?>')){jQuery('#sellai_delete_doc_terms').val('1');jQuery('#sellai-settings-form').submit();}">
                        <?php esc_html_e( 'Delete document', 'sell-ai-chatbot-for-woocommerce' ); ?>
                    </button>
                    <input type="hidden" id="sellai_delete_doc_terms" name="sellai_delete_doc_terms" value="" />
                </div>
                <?php else : ?>
                <div style="margin-top:8px;">
                    <label style="font-size:12px;color:var(--sa-text-2);"><?php esc_html_e( 'Or upload a PDF/DOCX/TXT file:', 'sell-ai-chatbot-for-woocommerce' ); ?></label><br>
                    <div style="display:flex;gap:8px;align-items:center;margin-top:4px;">
                        <input type="file" id="sellai_doc_terms_file" accept=".pdf,.docx,.txt" style="font-size:12px;" />
                        <button type="button" class="sa-btn sa-btn-secondary sellai-upload-doc-btn"
                                data-input="sellai_doc_terms_file" data-doc-key="terms">↑ <?php esc_html_e( 'Upload', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                        <span id="sellai-doc-status-terms" style="font-size:12px;"></span>
                    </div>
                </div>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <p style="font-weight:600;margin:20px 0 8px;font-size:13px;"><?php esc_html_e( 'FAQ auto-replies', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
    <table class="form-table">
        <tr>
            <th><label><?php esc_html_e( 'Question|Answer pairs', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td><textarea name="sellai_settings[faq_auto_replies]" rows="5" class="large-text"
                          placeholder="<?php esc_attr_e( "What is the delivery time?|Shipping takes 1-3 days.\nHow to return a product?|You have 14 days to return.", 'sell-ai-chatbot-for-woocommerce' ); ?>"><?php echo esc_textarea($opts['faq_auto_replies']??''); ?></textarea>
                <p class="description"><?php /* translators: %s: format example code */ printf( esc_html__( 'Format: %s — one pair per line. Answered without calling the OpenAI API.', 'sell-ai-chatbot-for-woocommerce' ), '<code>question|answer</code>' ); ?></p></td>
        </tr>
    </table>
    </div>
</details>

<div class="sa-card">
    <div class="sa-card-title"><?php esc_html_e( 'Lead Capture', 'sell-ai-chatbot-for-woocommerce' ); ?></div>
    <table class="form-table">
        <tr>
            <th><label><?php esc_html_e( 'Enable lead capture', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <label><input type="checkbox" name="sellai_settings[lead_capture_enabled]" value="1"
                    <?php checked( $opts['lead_capture_enabled'] ?? 0, 1 ); ?> />
                    <?php esc_html_e( 'Collect customer emails via the chatbot', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
                <p class="description"><?php esc_html_e( 'When enabled, the chatbot can show a lead capture form to collect customer contact information.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </td>
        </tr>
        <tr>
            <th><label for="sellai_lead_capture_trigger"><?php esc_html_e( 'Trigger mode', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <select id="sellai_lead_capture_trigger" name="sellai_settings[lead_capture_trigger]">
                    <option value="out_of_stock" <?php selected( $opts['lead_capture_trigger'] ?? 'out_of_stock', 'out_of_stock' ); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_lead_oos', 'Out of stock — show form when product is unavailable' ) ); ?></option>
                    <option value="after_n_messages" <?php selected( $opts['lead_capture_trigger'] ?? 'out_of_stock', 'after_n_messages' ); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_lead_after_n', 'After N messages — show form after a number of user messages' ) ); ?></option>
                    <option value="proactive" <?php selected( $opts['lead_capture_trigger'] ?? 'out_of_stock', 'proactive' ); ?>><?php echo esc_html( SellAI_I18n::ui( 'opt_lead_proactive', 'Proactive — offer the email form once, after the first answer' ) ); ?></option>
                </select>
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
        <tr>
            <th><label><?php esc_html_e( 'Email notification', 'sell-ai-chatbot-for-woocommerce' ); ?></label></th>
            <td>
                <label><input type="checkbox" name="sellai_settings[lead_notify_admin]" value="1"
                    <?php checked( $opts['lead_notify_admin'] ?? 1, 1 ); ?> />
                    <?php esc_html_e( 'Notify admin by email when a new lead is captured', 'sell-ai-chatbot-for-woocommerce' ); ?></label>
            </td>
        </tr>
    </table>
</div>

<?php sellai_upgrade_banner(
    __( 'A/B Testing', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'Test two or three versions of the welcome message or the AI persona on real visitors. Pro shows which version brings more add-to-carts, orders or leads — and whether the difference is significant.', 'sell-ai-chatbot-for-woocommerce' )
); ?>

<?php sellai_upgrade_banner(
    __( 'Settings Export / Import', 'sell-ai-chatbot-for-woocommerce' ),
    __( 'Save your full configuration as a JSON file and restore it on any site in one click — perfect for staging-to-production workflows or managing multiple stores.', 'sell-ai-chatbot-for-woocommerce' )
); ?>

<details class="sa-card" style="border-color:#facfcd;">
    <summary style="color:#b32d2e;">⚠ <?php esc_html_e( 'Data removal (uninstall behaviour)', 'sell-ai-chatbot-for-woocommerce' ); ?></summary>
    <div class="sa-details-body">
    <table class="form-table">
        <tr>
            <th><?php esc_html_e( 'On uninstall', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
            <td>
                <label><input type="checkbox" name="sellai_settings[delete_data_on_uninstall]" value="1"
                    <?php checked($opts['delete_data_on_uninstall']??0,1); ?> />
                    <strong><?php esc_html_e( 'Delete all data when plugin is removed', 'sell-ai-chatbot-for-woocommerce' ); ?></strong></label>
                <p class="description" style="color:#b32d2e;">
                    ⚠️ <?php esc_html_e( 'Permanently deletes all tables, settings and logs. Cannot be undone.', 'sell-ai-chatbot-for-woocommerce' ); ?>
                </p>
            </td>
        </tr>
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

<!-- Save bar -->
<div style="position:sticky;bottom:0;background:var(--sa-bg);padding:12px 0;border-top:1px solid var(--sa-border-soft);margin-top:8px;display:flex;align-items:center;gap:10px;">
    <button type="submit" class="sa-btn sa-btn-primary"><?php esc_html_e( 'Save settings', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
    <span id="sellai-save-status" style="font-size:13px;color:var(--sa-text-3);"></span>
</div>

</form>
</div>

