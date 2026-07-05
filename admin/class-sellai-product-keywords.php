<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Product_Keywords
 *
 * Adds a "Sell.AI Search Keywords" meta box to the WooCommerce product edit
 * screen so store owners can view and manually adjust the `_sellai_keywords`
 * meta — the same field the AI Enrichment tool (Pro) writes to, and that the
 * chatbot's own keyword search/ranking already reads directly (product-
 * context.php, result-ranker.php, search-indexer.php, product-selector.php).
 * Editable regardless of whether Pro/AI Enrichment is installed.
 */
class SellAI_Product_Keywords {

    const META_KEY   = '_sellai_keywords';
    const NONCE_NAME = 'sellai_product_keywords_nonce';

    public static function init() {
        add_action( 'add_meta_boxes_product', [ __CLASS__, 'add_meta_box' ] );
        add_action( 'save_post_product',      [ __CLASS__, 'save' ] );
    }

    public static function add_meta_box() {
        if ( ! sellai_can_manage() ) return;

        add_meta_box(
            'sellai_product_keywords',
            __( 'Sell.AI Search Keywords', 'sell-ai-chatbot-for-woocommerce' ),
            [ __CLASS__, 'render' ],
            'product',
            'side',
            'default'
        );
    }

    public static function render( \WP_Post $post ) {
        wp_nonce_field( 'sellai_product_keywords_save', self::NONCE_NAME );
        $value = (string) get_post_meta( $post->ID, self::META_KEY, true );
        ?>
        <p class="description" style="margin-top:0;">
            <?php esc_html_e( 'Comma-separated search keywords and synonyms for this product (e.g. colloquial names, common misspellings). Used by the chatbot search to match customer queries that don\'t use the exact product title.', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </p>
        <textarea name="sellai_keywords" rows="4" style="width:100%;" placeholder="<?php esc_attr_e( 'e.g. pendrive, flash drive, usb stick', 'sell-ai-chatbot-for-woocommerce' ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
        <?php if ( class_exists( 'SellAI_Pro_Enrichment' ) ) : ?>
        <p class="description" style="margin-top:6px;">
            <?php esc_html_e( 'This field can also be filled automatically for all products via Sell.AI → Search & AI → AI Enrichment.', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </p>
        <?php endif; ?>
        <?php
    }

    public static function save( int $post_id ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), 'sellai_product_keywords_save' ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
        if ( ! current_user_can( 'edit_post', $post_id ) ) return;
        if ( ! isset( $_POST['sellai_keywords'] ) ) return;

        $value = sanitize_textarea_field( wp_unslash( $_POST['sellai_keywords'] ) );
        // Collapse newlines/whitespace to a single-line comma list, consistent
        // with how AI Enrichment stores this field.
        $value = trim( preg_replace( '/\s*[\r\n]+\s*/', ', ', $value ) );

        // Always update() rather than delete() when clearing the field — the
        // search indexer's re-index scheduler listens for updated/added_post_meta
        // only, so this keeps the token index in sync in both directions.
        update_post_meta( $post_id, self::META_KEY, $value );
    }
}
