<?php
/**
 * Search & AI → Knowledge base tab (since 2.0, as in Sell.AI Services):
 * import pages of the site, own entries, changed pages, store facts read
 * from WooCommerce.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Admin_Knowledge {

    const ACTION = 'sellai_kb';

    public static function init(): void {
        add_action( 'admin_post_' . self::ACTION, [ __CLASS__, 'handle' ] );
    }

    public static function url( array $args = [] ): string {
        return add_query_arg( array_merge( [ 'page' => 'sellai-search-ai', 'tab' => 'knowledge' ], $args ), admin_url( 'admin.php' ) );
    }

    /** Form header: action + nonce. */
    private static function form_fields( string $do ): void {
        echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
        echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
        wp_nonce_field( self::ACTION );
    }

    /** All form posts of the tab. */
    public static function handle(): void {
        if ( ! sellai_can_manage() ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-chatbot-for-woocommerce' ) );
        }
        check_admin_referer( self::ACTION );
        $do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
        $ids  = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : [];
        $args = [];

        switch ( $do ) {
            case 'import':
                $post_ids = isset( $_POST['post_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['post_ids'] ) ) : [];
                $ref      = isset( $_POST['page_ref'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['page_ref'] ) ) ) : '';
                if ( '' !== $ref ) {
                    $pid = ctype_digit( $ref ) ? (int) $ref : url_to_postid( $ref );
                    if ( $pid ) {
                        $post_ids[] = $pid;
                    } else {
                        $args['kb_error'] = rawurlencode( __( 'No page of this site was found at this address.', 'sell-ai-chatbot-for-woocommerce' ) );
                    }
                }
                $done = 0;
                foreach ( array_unique( array_filter( $post_ids ) ) as $pid ) {
                    $r = SellAI_Knowledge::import_post( $pid );
                    if ( is_wp_error( $r ) ) {
                        $args['kb_error'] = rawurlencode( get_the_title( $pid ) . ': ' . $r->get_error_message() );
                    } else {
                        ++$done;
                    }
                }
                $args['kb_imported'] = $done;
                break;

            case 'save':
                $id      = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
                $title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
                $content = isset( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';
                if ( '' === trim( $title ) || '' === trim( $content ) ) {
                    $args['kb_error'] = rawurlencode( __( 'Enter a title and the text.', 'sell-ai-chatbot-for-woocommerce' ) );
                    $args['edit']     = $id ?: 'new';
                    break;
                }
                $entry = $id ? SellAI_Knowledge::get( $id ) : null;
                SellAI_Knowledge::save( [
                    'id'      => $entry ? $id : 0,
                    'title'   => $title,
                    'content' => $content,
                    'active'  => $entry ? (int) $entry['active'] : 1,
                ] );
                $args['kb_msg'] = 'saved';
                break;

            case 'reimport':
                if ( ! $ids ) {
                    $ids = wp_list_pluck( SellAI_Knowledge::all( [ 'changed' => true ] ), 'id' );
                }
                $done = 0;
                foreach ( $ids as $id ) {
                    $e = SellAI_Knowledge::get( (int) $id );
                    if ( ! $e || 'post' !== $e['source_type'] ) continue;
                    $r = SellAI_Knowledge::import_post( (int) $e['source_id'] );
                    if ( is_wp_error( $r ) ) {
                        // The page is gone or private: keep the text, switch the entry off.
                        SellAI_Knowledge::set_active( [ (int) $id ], false );
                        $args['kb_error'] = rawurlencode( $e['title'] . ': ' . $r->get_error_message() );
                    } else {
                        ++$done;
                    }
                }
                $args['kb_imported'] = $done;
                break;

            case 'activate':
            case 'deactivate':
                SellAI_Knowledge::set_active( $ids, 'activate' === $do );
                $args['kb_msg'] = 'saved';
                break;

            case 'delete':
                SellAI_Knowledge::delete( $ids );
                $args['kb_msg'] = 'deleted';
                break;

            case 'facts':
                $opts                        = (array) get_option( SellAI_Options::OPTION_KEY, [] );
                $opts['store_facts_enabled'] = empty( $_POST['store_facts_enabled'] ) ? 0 : 1;
                update_option( SellAI_Options::OPTION_KEY, $opts );
                SellAI_Store_Facts::flush();
                $args['kb_msg'] = 'saved';
                break;
        }
        wp_safe_redirect( self::url( $args ) );
        exit;
    }

    private static function source_label( array $e ): string {
        if ( 'post' === $e['source_type'] ) {
            $type = get_post_type_object( (string) get_post_type( (int) $e['source_id'] ) );
            return $type ? (string) $type->labels->singular_name : __( 'Page', 'sell-ai-chatbot-for-woocommerce' );
        }
        return __( 'Own entry', 'sell-ai-chatbot-for-woocommerce' );
    }

    /** Tab content. */
    public static function render(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only notices and routing.
        $msg      = isset( $_GET['kb_msg'] ) ? sanitize_key( wp_unslash( $_GET['kb_msg'] ) ) : '';
        $error    = isset( $_GET['kb_error'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['kb_error'] ) ) ) : '';
        $imported = isset( $_GET['kb_imported'] ) ? absint( $_GET['kb_imported'] ) : -1;
        $edit     = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
        $note     = isset( $_GET['kb_note'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['kb_note'] ) ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( ! SellAI_Knowledge::ready() ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The database update of Sell.AI is still running. The knowledge base will be available in a moment: reload this page.', 'sell-ai-chatbot-for-woocommerce' ) . '</p></div>';
            return;
        }
        if ( 'saved' === $msg ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'sell-ai-chatbot-for-woocommerce' ) . '</p></div>';
        } elseif ( 'deleted' === $msg ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Deleted.', 'sell-ai-chatbot-for-woocommerce' ) . '</p></div>';
        }
        if ( $imported > 0 ) {
            /* translators: %s: number of pages */
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%s page imported.', '%s pages imported.', $imported, 'sell-ai-chatbot-for-woocommerce' ), number_format_i18n( $imported ) ) ) . '</p></div>';
        }
        if ( '' !== $note ) {
            echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $note ) . '</p></div>';
        }
        if ( '' !== $error ) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $error ) . '</p></div>';
        }

        if ( '' !== $edit ) {
            self::render_edit( 'new' === $edit ? 0 : (int) $edit );
            return;
        }

        $entries = SellAI_Knowledge::all();
        $changed = array_filter( $entries, static function ( $e ) { return (int) $e['source_changed']; } );
        ?>
        <p class="description sellai-intro">
            <?php esc_html_e( 'What the assistant knows about your store besides the products: imported pages of your site (shipping, returns, terms, FAQ, about us) and your own entries. For each question the matching parts go to the AI, so long pages are fine.', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </p>

        <?php if ( $changed ) : ?>
            <div class="notice notice-warning inline">
                <p>
                    <?php
                    /* translators: %s: number of pages */
                    echo esc_html( sprintf( _n( '%s imported page was changed on the site. Import it again so the assistant uses the new text.', '%s imported pages were changed on the site. Import them again so the assistant uses the new text.', count( $changed ), 'sell-ai-chatbot-for-woocommerce' ), number_format_i18n( count( $changed ) ) ) );
                    ?>
                </p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php self::form_fields( 'reimport' ); ?>
                    <p><button class="button button-primary"><?php esc_html_e( 'Import changed pages again', 'sell-ai-chatbot-for-woocommerce' ); ?></button></p>
                </form>
            </div>
        <?php endif; ?>

        <div class="sellai-grid">
            <div>
                <div class="sa-card">
                    <h2>
                        <?php esc_html_e( 'Entries', 'sell-ai-chatbot-for-woocommerce' ); ?>
                        <span class="sellai-badge"><?php echo esc_html( number_format_i18n( count( $entries ) ) ); ?></span>
                    </h2>
                    <?php if ( ! $entries ) : ?>
                        <p><?php esc_html_e( 'No entries yet. Import the pages suggested on the right, or write an entry.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
                    <?php else : ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="sellai-kb-list">
                            <?php self::form_fields( 'activate' ); ?>
                            <table class="widefat striped sellai-kb-table">
                                <thead><tr>
                                    <td class="check-column"><input type="checkbox" onclick="jQuery('#sellai-kb-list input[name=&quot;ids[]&quot;]').prop('checked',this.checked)"></td>
                                    <th><?php esc_html_e( 'Title', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                                    <th><?php esc_html_e( 'Source', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                                    <th><?php esc_html_e( 'Length', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                                    <th><?php esc_html_e( 'Status', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                                </tr></thead>
                                <tbody>
                                <?php foreach ( $entries as $e ) : ?>
                                    <tr>
                                        <th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $e['id']; ?>"></th>
                                        <td>
                                            <strong><a href="<?php echo esc_url( self::url( [ 'edit' => (int) $e['id'] ] ) ); ?>"><?php echo esc_html( $e['title'] ?: __( '(no title)', 'sell-ai-chatbot-for-woocommerce' ) ); ?></a></strong>
                                            <?php if ( '' !== $e['source_url'] ) : ?>
                                                <br><a class="sellai-muted-link" href="<?php echo esc_url( $e['source_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_parse_url( $e['source_url'], PHP_URL_PATH ) ?: $e['source_url'] ); ?></a>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo esc_html( self::source_label( $e ) ); ?></td>
                                        <td><?php echo esc_html( number_format_i18n( mb_strlen( (string) $e['content'] ) ) ); ?></td>
                                        <td>
                                            <?php if ( (int) $e['source_changed'] ) : ?>
                                                <span class="sellai-badge sellai-badge-yellow"><?php esc_html_e( 'Changed on the site', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                                            <?php elseif ( (int) $e['active'] ) : ?>
                                                <span class="sellai-badge sellai-badge-green"><?php esc_html_e( 'Used', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                                            <?php else : ?>
                                                <span class="sellai-badge sellai-badge-gray"><?php esc_html_e( 'Off', 'sell-ai-chatbot-for-woocommerce' ); ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            <p class="sellai-kb-actions">
                                <button class="button" name="do" value="activate"><?php esc_html_e( 'Use', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                                <button class="button" name="do" value="deactivate"><?php esc_html_e( 'Do not use', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                                <button class="button" name="do" value="reimport"><?php esc_html_e( 'Import again', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                                <button class="button button-link-delete" name="do" value="delete" onclick="return confirm('<?php echo esc_js( __( 'Delete the selected entries?', 'sell-ai-chatbot-for-woocommerce' ) ); ?>')"><?php esc_html_e( 'Delete', 'sell-ai-chatbot-for-woocommerce' ); ?></button>
                            </p>
                        </form>
                    <?php endif; ?>
                    <p><a class="button" href="<?php echo esc_url( self::url( [ 'edit' => 'new' ] ) ); ?>"><?php esc_html_e( 'Write an entry', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
                </div>

                <?php
                /**
                 * Extra cards under the entries (Sell.AI Pro: semantic search status).
                 *
                 * @since 2.0.0
                 */
                do_action( 'sellai_knowledge_tab_cards' );
                ?>
            </div>
            <div>
                <?php self::render_import_card(); ?>
                <?php self::render_facts_card(); ?>
            </div>
        </div>
        <?php
    }

    private static function render_import_card(): void {
        $suggested = SellAI_Knowledge::suggested_pages();
        ?>
        <div class="sa-card">
            <h2><?php esc_html_e( 'Import pages of your site', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php self::form_fields( 'import' ); ?>
                <?php if ( $suggested ) : ?>
                    <p class="description"><?php esc_html_e( 'Pages that usually answer customer questions:', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
                    <ul class="sellai-kb-suggest">
                        <?php foreach ( $suggested as $post ) : ?>
                            <li><label><input type="checkbox" name="post_ids[]" value="<?php echo (int) $post->ID; ?>" checked> <?php echo esc_html( get_the_title( $post ) ?: $post->post_name ); ?></label></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else : ?>
                    <p class="description"><?php esc_html_e( 'No more suggested pages: add another page by its address.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
                <?php endif; ?>
                <p>
                    <label for="sellai-kb-ref"><?php esc_html_e( 'Other page (address or ID)', 'sell-ai-chatbot-for-woocommerce' ); ?></label><br>
                    <input type="text" id="sellai-kb-ref" name="page_ref" class="regular-text" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>…">
                </p>
                <p><button class="button button-primary"><?php esc_html_e( 'Import', 'sell-ai-chatbot-for-woocommerce' ); ?></button></p>
                <p class="description"><?php esc_html_e( 'The text of the page is read as visitors see it (page builders included). When you edit an imported page, it is marked as changed here.', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
            </form>
        </div>
        <?php
    }

    private static function render_facts_card(): void {
        $on    = SellAI_Store_Facts::enabled();
        $facts = $on && function_exists( 'WC' ) ? SellAI_Store_Facts::build() : '';
        ?>
        <div class="sa-card">
            <h2><?php esc_html_e( 'Store facts from WooCommerce', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php self::form_fields( 'facts' ); ?>
                <p><label><input type="checkbox" name="store_facts_enabled" value="1" <?php checked( $on ); ?> onchange="this.form.submit()">
                    <?php esc_html_e( 'Tell the assistant the shipping methods and costs, free shipping, payment methods and the store address from the WooCommerce settings', 'sell-ai-chatbot-for-woocommerce' ); ?></label></p>
                <noscript><p><button class="button"><?php esc_html_e( 'Save', 'sell-ai-chatbot-for-woocommerce' ); ?></button></p></noscript>
            </form>
            <?php if ( $on ) : ?>
                <p class="description"><?php esc_html_e( 'Always current: when you change shipping or payment in WooCommerce, the assistant knows it. This is what it gets:', 'sell-ai-chatbot-for-woocommerce' ); ?></p>
                <?php if ( '' !== $facts ) : ?>
                    <pre class="sellai-kb-preview"><?php echo esc_html( $facts ); ?></pre>
                <?php else : ?>
                    <p><em><?php esc_html_e( 'No shipping or payment methods are set up in WooCommerce yet.', 'sell-ai-chatbot-for-woocommerce' ); ?></em></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }

    private static function render_edit( int $id ): void {
        $e = $id ? SellAI_Knowledge::get( $id ) : null;
        if ( $id && ! $e ) {
            echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Entry not found.', 'sell-ai-chatbot-for-woocommerce' ) . '</p></div>';
            return;
        }
        $is_post = $e && 'post' === $e['source_type'];
        ?>
        <p><a href="<?php echo esc_url( self::url() ); ?>">← <?php esc_html_e( 'Knowledge base', 'sell-ai-chatbot-for-woocommerce' ); ?></a></p>
        <div class="sa-card">
            <h2><?php echo $e ? esc_html( $e['title'] ) : esc_html__( 'New entry', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
            <?php if ( $is_post ) : ?>
                <p class="description">
                    <?php esc_html_e( 'Imported from a page. Changes here are kept until the page is imported again.', 'sell-ai-chatbot-for-woocommerce' ); ?>
                    <a href="<?php echo esc_url( (string) get_edit_post_link( (int) $e['source_id'] ) ); ?>"><?php esc_html_e( 'Edit the page', 'sell-ai-chatbot-for-woocommerce' ); ?></a>
                </p>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php self::form_fields( 'save' ); ?>
                <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
                <p>
                    <label for="sellai-kb-title"><?php esc_html_e( 'Title', 'sell-ai-chatbot-for-woocommerce' ); ?></label><br>
                    <input type="text" id="sellai-kb-title" name="title" class="large-text" maxlength="250" value="<?php echo esc_attr( $e['title'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Returns and complaints', 'sell-ai-chatbot-for-woocommerce' ); ?>">
                </p>
                <p>
                    <label for="sellai-kb-content"><?php esc_html_e( 'Text', 'sell-ai-chatbot-for-woocommerce' ); ?></label><br>
                    <textarea id="sellai-kb-content" name="content" class="large-text" rows="18"><?php echo esc_textarea( $e['content'] ?? '' ); ?></textarea>
                </p>
                <p><button class="button button-primary"><?php esc_html_e( 'Save', 'sell-ai-chatbot-for-woocommerce' ); ?></button></p>
            </form>
        </div>
        <?php
    }
}
