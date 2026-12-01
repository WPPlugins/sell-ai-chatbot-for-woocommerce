<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
/**
 * Chatbot widget template v2.1.0
 * Variables injected by SellAI_Frontend::inject_widget() or SellAI_Shortcode::render():
 *   bool $inline      — true = embedded shortcode block (no toggle/overlay)
 *   int  $product_id  — pre-load product context (0 = none)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$title       = SellAI_Options::get( 'chat_title',      'AI Assistant' );
if ( ! empty( $inline_title ) ) $title = (string) $inline_title; // [sellai_chatbot title=""] (2.1)
$placeholder = SellAI_Options::get( 'placeholder_text','Ask me anything...' );
$chat_icon   = SellAI_Options::get( 'chat_icon',       'chat' );
$icon_url    = SellAI_Options::get( 'chat_icon_url',   '' );
$position    = SellAI_Options::get( 'position',        'bottom-right' );
$show_mob    = (bool) SellAI_Options::get( 'show_on_mobile', 1 );
$widget_id   = 'sellai-' . wp_rand( 1000, 9999 );

// CSS modifier classes
$side_toggle = ( ! $inline && $position === 'bottom-left' ) ? ' sellai-toggle-left' : '';
// 2.0: widget style (as in Sell.AI Services); "classic" = the 1.x look. Floating widget only.
$widget_style = (string) SellAI_Options::get( 'widget_style', 'classic' );
// 2.1: also the chat in the page content ([sellai_chatbot]); not the full-page chat, which has its own look.
$style_class  = ( empty( $fullpage ) && in_array( $widget_style, [ 'soft', 'minimal', 'bold', 'glass' ], true ) ) ? ' sellai-style-' . $widget_style : '';
$side_toggle .= $style_class;
$side_chat   = ( ! $inline && $position === 'bottom-left' ) ? ' sellai-chat-left'   : '';
$side_chat  .= $style_class;
// 2.1: chat button with a label ("pill"); on phones it stays round.
$launcher_pill  = ( ! $inline && 'pill' === (string) SellAI_Options::get( 'launcher_style', 'pill' ) );
$launcher_label = trim( (string) SellAI_Options::get( 'launcher_label', '' ) );
if ( '' === $launcher_label ) $launcher_label = SellAI_I18n::get( 'launcher_label' );
if ( $launcher_pill ) $side_toggle .= ' has-label';
$hide_mob    = ( ! $inline && ! $show_mob ) ? ' sellai-hide-mobile' : '';
$fullpage_class = ( ! empty( $fullpage ) ) ? ' sellai-fullpage' . ( ! empty( $fp_compact ) ? ' sellai-fp-compact' : '' ) : '';

// SVG icon library — keyed by chat_icon option value
$icons = [
    'chat' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M4.913 2.658c2.075-.27 4.19-.408 6.337-.408 2.147 0 4.262.139 6.337.408 1.922.25 3.291 1.861 3.405 3.727a4.403 4.403 0 0 0-1.032-.211 50.89 50.89 0 0 0-8.42 0c-2.358.196-4.04 2.19-4.04 4.434v4.286a4.47 4.47 0 0 0 2.433 3.984L7.28 21.53A.75.75 0 0 1 6 21v-4.03a48.527 48.527 0 0 1-1.087-.128C2.905 16.58 1.5 14.833 1.5 12.862V6.638c0-1.97 1.405-3.718 3.413-3.979Z"/><path d="M15.75 7.5c-1.376 0-2.739.057-4.086.169C10.124 7.797 9 9.103 9 10.609v4.285c0 1.507 1.128 2.814 2.67 2.94 1.243.102 2.5.157 3.768.165l2.782 2.781a.75.75 0 0 0 1.28-.53v-2.39l.33-.026c1.542-.125 2.67-1.433 2.67-2.94v-4.286c0-1.505-1.125-2.811-2.664-2.94A49.392 49.392 0 0 0 15.75 7.5Z"/></svg>',
    'robot' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M16.5 7.5h-9v9h9v-9Z"/><path fill-rule="evenodd" d="M8.25 2.25A.75.75 0 0 1 9 3v.75h2.25V3a.75.75 0 0 1 1.5 0v.75H15V3a.75.75 0 0 1 1.5 0v.75h.75a3 3 0 0 1 3 3v.75H21A.75.75 0 0 1 21 9h-.75v2.25H21a.75.75 0 0 1 0 1.5h-.75V15H21a.75.75 0 0 1 0 1.5h-.75v.75a3 3 0 0 1-3 3h-.75V21a.75.75 0 0 1-1.5 0v-.75h-2.25V21a.75.75 0 0 1-1.5 0v-.75H9V21a.75.75 0 0 1-1.5 0v-.75h-.75a3 3 0 0 1-3-3v-.75H3A.75.75 0 0 1 3 15h.75v-2.25H3a.75.75 0 0 1 0-1.5h.75V9H3a.75.75 0 0 1 0-1.5h.75v-.75a3 3 0 0 1 3-3h.75V3a.75.75 0 0 1 .75-.75ZM6 6.75A.75.75 0 0 1 6.75 6h10.5a.75.75 0 0 1 .75.75v10.5a.75.75 0 0 1-.75.75H6.75a.75.75 0 0 1-.75-.75V6.75Z" clip-rule="evenodd"/></svg>',
    'star' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M10.788 3.21c.448-1.077 1.976-1.077 2.424 0l2.082 5.006 5.404.434c1.164.093 1.636 1.545.749 2.305l-4.117 3.527 1.257 5.273c.271 1.136-.964 2.033-1.96 1.425L12 18.354 7.373 21.18c-.996.608-2.231-.29-1.96-1.425l1.257-5.273-4.117-3.527c-.887-.76-.415-2.212.749-2.305l5.404-.434 2.082-5.005Z" clip-rule="evenodd"/></svg>',
    'lightning' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M14.615 1.595a.75.75 0 0 1 .359.852L12.982 9.75h7.268a.75.75 0 0 1 .548 1.262l-10.5 11.25a.75.75 0 0 1-1.272-.71l1.992-7.302H3.818a.75.75 0 0 1-.548-1.262l10.5-11.25a.75.75 0 0 1 .845-.143Z" clip-rule="evenodd"/></svg>',
    'heart'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="m11.645 20.91-.007-.003-.022-.012a15.247 15.247 0 0 1-.383-.218 25.18 25.18 0 0 1-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0 1 12 5.052 5.5 5.5 0 0 1 16.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 0 1-4.244 3.17 15.247 15.247 0 0 1-.383.219l-.022.012-.007.004-.003.001a.752.752 0 0 1-.704 0l-.003-.001Z"/></svg>',
    'sparkles'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M9 4.5a.75.75 0 0 1 .721.544l.813 2.846a3.75 3.75 0 0 0 2.576 2.576l2.846.813a.75.75 0 0 1 0 1.442l-2.846.813a3.75 3.75 0 0 0-2.576 2.576l-.813 2.846a.75.75 0 0 1-1.442 0l-.813-2.846a3.75 3.75 0 0 0-2.576-2.576l-2.846-.813a.75.75 0 0 1 0-1.442l2.846-.813A3.75 3.75 0 0 0 7.466 7.89l.813-2.846A.75.75 0 0 1 9 4.5ZM18 1.5a.75.75 0 0 1 .728.568l.258 1.036c.236.94.97 1.674 1.91 1.91l1.036.258a.75.75 0 0 1 0 1.456l-1.036.258c-.94.236-1.674.97-1.91 1.91l-.258 1.036a.75.75 0 0 1-1.456 0l-.258-1.036a2.625 2.625 0 0 0-1.91-1.91l-1.036-.258a.75.75 0 0 1 0-1.456l1.036-.258a2.625 2.625 0 0 0 1.91-1.91l.258-1.036A.75.75 0 0 1 18 1.5ZM16.5 15a.75.75 0 0 1 .712.513l.394 1.183c.15.447.5.799.948.948l1.183.395a.75.75 0 0 1 0 1.422l-1.183.395c-.447.15-.799.5-.948.948l-.395 1.183a.75.75 0 0 1-1.422 0l-.395-1.183a1.5 1.5 0 0 0-.948-.948l-1.183-.395a.75.75 0 0 1 0-1.422l1.183-.395c.447-.15.799-.5.948-.948l.395-1.183A.75.75 0 0 1 16.5 15Z" clip-rule="evenodd"/></svg>',
];
$icon_svg = isset( $icons[ $chat_icon ] ) ? $icons[ $chat_icon ] : $icons['chat'];
// Custom image overrides SVG when URL is set
$use_custom_img = ( $chat_icon === 'custom' && $icon_url !== '' );
?>

<?php if ( ! $inline ) : ?>
<!-- ═══════════════════════════════════════════════════
     Floating toggle button
     Uses div[role=button] so theme button{} never applies
     ═══════════════════════════════════════════════════ -->
<div class="sellai-toggle<?php echo esc_attr( $side_toggle . $hide_mob ); ?>"
     role="button" tabindex="0" aria-label="<?php echo esc_attr( SellAI_I18n::get( 'open_label' ) ); ?>"
     data-sellai-target="<?php echo esc_attr( $widget_id ); ?>">
    <?php if ( $use_custom_img ) : ?>
        <span class="sellai-icon-open"><img src="<?php echo esc_url( $icon_url ); ?>" alt="" /></span>
    <?php else : ?>
        <span class="sellai-icon-open"><?php echo wp_kses( $icon_svg, [ 'svg' => [ 'xmlns' => [], 'viewbox' => [], 'fill' => [], 'aria-hidden' => [], 'class' => [] ], 'path' => [ 'd' => [], 'fill-rule' => [], 'clip-rule' => [], 'fill' => [] ], 'circle' => [ 'cx' => [], 'cy' => [], 'r' => [], 'fill' => [] ] ] ); ?></span>
    <?php endif; ?>
    <?php if ( $launcher_pill ) : ?>
        <span class="sellai-toggle-label"><?php echo esc_html( $launcher_label ); ?></span>
    <?php endif; ?>
    <span class="sellai-toggle-thumbs" aria-hidden="true"></span>
    <!-- X icon shown when chat is open -->
    <svg class="sellai-icon-close" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
        <path fill-rule="evenodd" d="M5.47 5.47a.75.75 0 0 1 1.06 0L12 10.94l5.47-5.47a.75.75 0 1 1 1.06 1.06L13.06 12l5.47 5.47a.75.75 0 1 1-1.06 1.06L12 13.06l-5.47 5.47a.75.75 0 0 1-1.06-1.06L10.94 12 5.47 6.53a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/>
    </svg>
    <span class="sellai-badge" aria-hidden="true"></span>
</div>
<!-- Backdrop overlay — click closes chat -->
<div class="sellai-overlay" id="sellai-overlay-<?php echo esc_attr( $widget_id ); ?>"></div>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════
     Chat window — class "sellai-chat" (JS looks for this)
     ═══════════════════════════════════════════════════ -->
<div class="sellai-chat<?php echo esc_attr( $inline ? ' sellai-inline' . $fullpage_class . ( empty( $fullpage ) ? $style_class : '' ) : ( $side_chat . $hide_mob ) ); ?>"
     id="<?php echo esc_attr( $widget_id ); ?>"
     <?php if ( ! empty( $fullpage ) ) : // 2.1: [sellai_fullpage title="" welcome="" height=""] ?>
     data-fp-title="<?php echo esc_attr( (string) ( $fp_title ?? '' ) ); ?>" data-fp-welcome="<?php echo esc_attr( (string) ( $fp_welcome ?? '' ) ); ?>"
     data-fp-placeholder="<?php echo esc_attr( (string) ( $fp_placeholder ?? '' ) ); ?>" data-fp-products="<?php echo ( empty( $fp_compact ) || ! empty( $fp_products ) ) ? '1' : '0'; ?>"
     <?php if ( ! empty( $fp_height ) ) : ?>style="--sellai-fp-height: <?php echo esc_attr( (string) $fp_height ); ?>"<?php endif; ?>
     <?php endif; ?>
     <?php if ( $inline && empty( $fullpage ) && ! empty( $inline_height ) ) : ?>style="--sellai-inline-height: <?php echo esc_attr( (string) $inline_height ); ?>"<?php endif; ?>
     aria-live="polite" role="region" aria-label="<?php echo esc_attr( $title ); ?>">


    <!-- Header -->
    <div class="sellai-header">
        <div class="sellai-header-info">
            <div class="sellai-avatar" aria-hidden="true">
                <?php if ( $use_custom_img ) : ?>
                    <img src="<?php echo esc_url( $icon_url ); ?>" alt="" />
                <?php else : ?>
                    <?php echo wp_kses( $icon_svg, [ 'svg' => [ 'xmlns' => [], 'viewbox' => [], 'fill' => [], 'aria-hidden' => [], 'class' => [] ], 'path' => [ 'd' => [], 'fill-rule' => [], 'clip-rule' => [], 'fill' => [] ], 'circle' => [ 'cx' => [], 'cy' => [], 'r' => [], 'fill' => [] ] ] ); ?>
                <?php endif; ?>
            </div>
            <div>
                <div class="sellai-title"><?php echo esc_html( $title ); ?></div>
                <div class="sellai-status">
                    <span class="sellai-dot" aria-hidden="true"></span>
                    <?php echo esc_html( SellAI_I18n::get( 'status_online' ) ); ?>
                </div>
            </div>
        </div>
        <div class="sellai-header-actions">
            <!-- 2.1: "New conversation" (was a bin icon) -->
            <div class="sellai-btn-clear" role="button" tabindex="0"
                 title="<?php echo esc_attr( SellAI_I18n::get( 'new_chat_title' ) ); ?>" aria-label="<?php echo esc_attr( SellAI_I18n::get( 'new_chat_title' ) ); ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="m5.433 13.917 1.262-3.155A4 4 0 0 1 7.58 9.42l6.92-6.918a2.121 2.121 0 0 1 3 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 0 1-.65-.65Z"/>
                    <path d="M3.5 5.75c0-.69.56-1.25 1.25-1.25H10A.75.75 0 0 0 10 3H4.75A2.75 2.75 0 0 0 2 5.75v9.5A2.75 2.75 0 0 0 4.75 18h9.5A2.75 2.75 0 0 0 17 15.25V10a.75.75 0 0 0-1.5 0v5.25c0 .69-.56 1.25-1.25 1.25h-9.5c-.69 0-1.25-.56-1.25-1.25v-9.5Z"/>
                </svg>
            </div>
            <?php if ( ! $inline ) : ?>
            <!-- 2.1: larger window on computers -->
            <div class="sellai-btn-expand" role="button" tabindex="0" aria-pressed="false"
                 title="<?php echo esc_attr( SellAI_I18n::get( 'expand_title' ) ); ?>" aria-label="<?php echo esc_attr( SellAI_I18n::get( 'expand_title' ) ); ?>"
                 data-title-expand="<?php echo esc_attr( SellAI_I18n::get( 'expand_title' ) ); ?>" data-title-collapse="<?php echo esc_attr( SellAI_I18n::get( 'collapse_title' ) ); ?>">
                <svg class="sellai-ico-expand" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M13.28 7.78 15.5 5.56v1.69a.75.75 0 0 0 1.5 0v-3.5a.75.75 0 0 0-.75-.75h-3.5a.75.75 0 0 0 0 1.5h1.69l-2.22 2.22a.75.75 0 0 0 1.06 1.06ZM4.5 13.44v-1.69a.75.75 0 0 0-1.5 0v3.5c0 .414.336.75.75.75h3.5a.75.75 0 0 0 0-1.5H5.56l2.22-2.22a.75.75 0 0 0-1.06-1.06L4.5 13.44Z"/>
                </svg>
                <svg class="sellai-ico-collapse" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M3.28 2.22a.75.75 0 0 0-1.06 1.06L4.44 5.5H2.75a.75.75 0 0 0 0 1.5h3.5A.75.75 0 0 0 7 6.25v-3.5a.75.75 0 0 0-1.5 0v1.69L3.28 2.22ZM13.5 2.75a.75.75 0 0 0-1.5 0v3.5c0 .414.336.75.75.75h3.5a.75.75 0 0 0 0-1.5h-1.69l2.22-2.22a.75.75 0 0 0-1.06-1.06L13.5 4.44V2.75ZM3.28 17.78l2.22-2.22v1.69a.75.75 0 0 0 1.5 0v-3.5a.75.75 0 0 0-.75-.75h-3.5a.75.75 0 0 0 0 1.5h1.69l-2.22 2.22a.75.75 0 1 0 1.06 1.06ZM13.5 15.56l2.22 2.22a.75.75 0 1 0 1.06-1.06l-2.22-2.22h1.69a.75.75 0 0 0 0-1.5h-3.5a.75.75 0 0 0-.75.75v3.5a.75.75 0 0 0 1.5 0v-1.69Z"/>
                </svg>
            </div>
            <div class="sellai-btn-close" role="button" tabindex="0"
                 title="<?php echo esc_attr( SellAI_I18n::get( 'close_title' ) ); ?>" aria-label="<?php echo esc_attr( SellAI_I18n::get( 'close_title' ) ); ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                    <path d="M5.28 4.22a.75.75 0 0 0-1.06 1.06L6.94 8l-2.72 2.72a.75.75 0 1 0 1.06 1.06L8 9.06l2.72 2.72a.75.75 0 1 0 1.06-1.06L9.06 8l2.72-2.72a.75.75 0 0 0-1.06-1.06L8 6.94 5.28 4.22Z"/>
                </svg>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Messages area — JS injects welcome message and responses here -->
    <div class="sellai-messages" id="sellai-msgs-<?php echo esc_attr( $widget_id ); ?>" aria-live="polite"></div>

    <!-- Quick action buttons — JS renders from SellAI.quick_btns array -->
    <div class="sellai-quick-actions"></div>

    <!-- File attachment preview strip -->
    <div class="sellai-file-preview"></div>

    <?php if ( SellAI_Options::get( 'lead_capture_enabled', 0 ) ) : ?>
    <!-- 2.0: stays above the input once the contact form was offered, until an enquiry is sent -->
    <button type="button" class="sellai-enq-bar" hidden>
        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z"/></svg>
        <span><?php echo esc_html( SellAI_I18n::get( 'enq_bar' ) ); ?></span>
    </button>
    <?php endif; ?>

    <!-- Input area -->
    <div class="sellai-input-area">
        <label class="sellai-btn-attach" title="<?php echo esc_attr( SellAI_I18n::get( 'attach_label' ) ); ?>" aria-label="<?php echo esc_attr( SellAI_I18n::get( 'attach_label' ) ); ?>">
            <input type="file" class="sellai-file-input" multiple
                   accept="image/jpeg,image/png,image/webp,image/gif,application/pdf"
                   style="display:none !important" />
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/>
            </svg>
        </label>
        <textarea class="sellai-input" rows="1" maxlength="1000"
                  placeholder="<?php echo esc_attr( $placeholder ); ?>"
                  aria-label="<?php echo esc_attr( SellAI_I18n::get( 'input_label' ) ); ?>"></textarea>
        <div class="sellai-btn-send" role="button" tabindex="0" aria-label="<?php echo esc_attr( SellAI_I18n::get( 'send_label' ) ); ?>">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M3.478 2.405a.75.75 0 0 0-.926.94l2.432 7.905H13.5a.75.75 0 0 1 0 1.5H4.984l-2.432 7.905a.75.75 0 0 0 .926.94 60.519 60.519 0 0 0 18.445-8.986.75.75 0 0 0 0-1.218A60.517 60.517 0 0 0 3.478 2.405Z"/>
            </svg>
        </div>
    </div>

</div>
