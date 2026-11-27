<?php
/**
 * SellAI_Knowledge: the store's knowledge base (since 2.0).
 *
 * Text entries imported from the site's pages (shipping, returns, terms,
 * FAQ, about us …) or written by hand. For each chat message the entries
 * that match the question go into the system prompt (keyword relevance;
 * Sell.AI Pro replaces the selection with semantic search through the
 * 'sellai_knowledge_select' filter). As in Sell.AI Services.
 *
 * Not to be confused with SellAI_Knowledge_Base (synonyms and brands).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_Knowledge {

    const TABLE          = 'sellai_knowledge';
    const SCHEMA_OPTION  = 'sellai_knowledge_schema';
    const SCHEMA_VERSION = 1;

    /** Prompt budget for knowledge text, in characters (about 3k tokens). */
    const CHAR_BUDGET = 12000;

    /** Max characters stored per entry. */
    const MAX_CONTENT = 60000;

    /** Post types never offered for import (products are in the catalog already). */
    const SKIP_TYPES = [ 'attachment', 'product', 'product_variation', 'shop_order', 'shop_coupon' ];

    public static function init(): void {
        add_action( 'save_post', [ __CLASS__, 'on_save_post' ], 20, 2 );
        add_action( 'before_delete_post', [ __CLASS__, 'on_delete_post' ] );
        add_action( 'wp_trash_post', [ __CLASS__, 'on_delete_post' ] );
    }

    public static function table(): string {
        global $wpdb;
        return $wpdb->prefix . self::TABLE;
    }

    /** Whether the table exists (after the 2.0 database upgrade). */
    public static function ready(): bool {
        return (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA_VERSION;
    }

    public static function create_table(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        dbDelta( "CREATE TABLE IF NOT EXISTS " . self::table() . " (
            id             BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            title          VARCHAR(255) NOT NULL DEFAULT '',
            content        LONGTEXT     NOT NULL,
            source_type    VARCHAR(20)  NOT NULL DEFAULT 'manual',
            source_id      BIGINT(20)   UNSIGNED NOT NULL DEFAULT 0,
            source_url     VARCHAR(500) NOT NULL DEFAULT '',
            source_hash    CHAR(32)     NOT NULL DEFAULT '',
            source_changed TINYINT(1)   NOT NULL DEFAULT 0,
            active         TINYINT(1)   NOT NULL DEFAULT 1,
            created_at     DATETIME     NULL DEFAULT NULL,
            updated_at     DATETIME     NULL DEFAULT NULL,
            PRIMARY KEY (id),
            KEY source (source_type, source_id),
            KEY active (active)
        ) $c;" );
    }

    /**
     * Database upgrade: create the table and move the 1.x store documents
     * (FAQ page, privacy policy and terms texts) into entries.
     *
     * @return bool Whether the table exists.
     */
    public static function upgrade(): bool {
        global $wpdb;
        if ( self::ready() ) return true;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check.
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
            return false;
        }
        $legacy = [
            'sellai_doc_faq'     => [ __( 'FAQ', 'sell-ai-chatbot-for-woocommerce' ), 'faq_url' ],
            'sellai_doc_terms'   => [ __( 'Terms and conditions', 'sell-ai-chatbot-for-woocommerce' ), 'terms_url' ],
            'sellai_doc_privacy' => [ __( 'Privacy policy', 'sell-ai-chatbot-for-woocommerce' ), 'privacy_url' ],
        ];
        foreach ( $legacy as $option => $info ) {
            $text = trim( (string) get_option( $option, '' ) );
            if ( '' === $text ) continue;
            $id = self::save( [
                'title'       => $info[0],
                'content'     => $text,
                'source_type' => 'manual',
                'source_url'  => (string) SellAI_Options::get( $info[1], '' ),
                'active'      => 1,
            ] );
            if ( $id ) delete_option( $option );
        }
        update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );
        return true;
    }

    /* ── Storage ──────────────────────────────────────────────────── */

    public static function get( int $id ): ?array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A );
        return $row ?: null;
    }

    public static function find_by_post( int $post_id ): ?array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE source_type = 'post' AND source_id = %d", $post_id ), ARRAY_A );
        return $row ?: null;
    }

    /** IDs of posts already imported. */
    public static function imported_post_ids(): array {
        global $wpdb;
        if ( ! self::ready() ) return [];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
        return array_map( 'intval', (array) $wpdb->get_col( 'SELECT source_id FROM ' . self::table() . " WHERE source_type = 'post'" ) );
    }

    /**
     * All entries (admin list, prompt).
     *
     * @param array $args active (0|1), changed (bool).
     */
    public static function all( array $args = [] ): array {
        global $wpdb;
        if ( ! self::ready() ) return [];
        $where = [ '1=1' ];
        if ( isset( $args['active'] ) ) $where[] = 'active = ' . ( (int) $args['active'] ? 1 : 0 );
        if ( ! empty( $args['changed'] ) ) $where[] = 'source_changed = 1';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- plugin table, fixed conditions.
        return (array) $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY title ASC', ARRAY_A );
    }

    public static function count( array $args = [] ): int {
        return count( self::all( $args ) );
    }

    /**
     * Insert or update an entry.
     *
     * @param array $data id?, title, content, source_type, source_id, source_url, source_hash, source_changed, active.
     * @return int ID (0 on failure).
     */
    public static function save( array $data ): int {
        global $wpdb;
        $now = current_time( 'mysql' );
        $row = [
            'title'      => mb_substr( sanitize_text_field( (string) ( $data['title'] ?? '' ) ), 0, 250 ),
            'content'    => mb_substr( sanitize_textarea_field( (string) ( $data['content'] ?? '' ) ), 0, self::MAX_CONTENT ),
            'active'     => empty( $data['active'] ) ? 0 : 1,
            'updated_at' => $now,
        ];
        foreach ( [ 'source_type', 'source_id', 'source_url', 'source_hash', 'source_changed' ] as $key ) {
            if ( array_key_exists( $key, $data ) ) $row[ $key ] = $data[ $key ];
        }
        $id = (int) ( $data['id'] ?? 0 );
        if ( $id > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
            $wpdb->update( self::table(), $row, [ 'id' => $id ] );
        } else {
            $row['created_at'] = $now;
            $row += [ 'source_type' => 'manual', 'source_id' => 0, 'source_url' => '', 'source_hash' => '', 'source_changed' => 0 ];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
            $id = $wpdb->insert( self::table(), $row ) ? (int) $wpdb->insert_id : 0;
        }
        if ( $id > 0 && empty( $data['source_changed'] ) ) {
            /**
             * Fires after an entry's text was saved or imported (Pro: embeddings).
             *
             * @since 2.0.0
             *
             * @param int $id Entry ID.
             */
            do_action( 'sellai_knowledge_saved', $id );
        }
        return $id;
    }

    public static function set_active( array $ids, bool $active ): void {
        global $wpdb;
        foreach ( array_filter( array_map( 'absint', $ids ) ) as $id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
            $wpdb->update( self::table(), [ 'active' => $active ? 1 : 0 ], [ 'id' => $id ], [ '%d' ], [ '%d' ] );
        }
    }

    public static function delete( array $ids ): int {
        global $wpdb;
        $ids     = array_values( array_filter( array_map( 'absint', $ids ) ) );
        $deleted = 0;
        foreach ( $ids as $id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
            $deleted += (int) $wpdb->delete( self::table(), [ 'id' => $id ], [ '%d' ] );
        }
        if ( $ids ) {
            /**
             * Fires after entries were deleted.
             *
             * @since 2.0.0
             *
             * @param int[] $ids Entry IDs.
             */
            do_action( 'sellai_knowledge_deleted', $ids );
        }
        return $deleted;
    }

    /* ── Import ───────────────────────────────────────────────────── */

    /** Post types that can be imported (public, not products). */
    public static function post_types(): array {
        $types = get_post_types( [ 'public' => true ], 'objects' );
        foreach ( self::SKIP_TYPES as $skip ) unset( $types[ $skip ] );
        /**
         * Filters the post types offered for import.
         *
         * @since 2.0.0
         *
         * @param WP_Post_Type[] $types Post types.
         */
        return (array) apply_filters( 'sellai_knowledge_post_types', $types );
    }

    /** Published, public, no password. */
    public static function importable( $post ): bool {
        return $post instanceof WP_Post
            && 'publish' === $post->post_status
            && '' === $post->post_password
            && isset( self::post_types()[ $post->post_type ] );
    }

    /**
     * Import a post (or refresh its entry). New entries are active.
     *
     * @return int|WP_Error Entry ID.
     */
    public static function import_post( int $post_id ) {
        $post = get_post( $post_id );
        if ( ! self::importable( $post ) ) {
            return new WP_Error( 'sellai_kb_not_public', __( 'Only published pages without a password can be imported.', 'sell-ai-chatbot-for-woocommerce' ) );
        }
        $text = self::post_text( $post );
        if ( '' === $text ) {
            return new WP_Error( 'sellai_kb_empty', __( 'No text found on this page.', 'sell-ai-chatbot-for-woocommerce' ) );
        }
        $existing = self::find_by_post( $post_id );
        return self::save( [
            'id'             => $existing ? (int) $existing['id'] : 0,
            'title'          => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
            'content'        => $text,
            'source_type'    => 'post',
            'source_id'      => $post_id,
            'source_url'     => (string) get_permalink( $post ),
            'source_hash'    => md5( $text ),
            'source_changed' => 0,
            'active'         => $existing ? (int) $existing['active'] : 1,
        ] );
    }

    /**
     * Visible text of a post. The rendered page is fetched first, so content
     * from page builders (Elementor, Divi …) is included; if that fails the
     * post content is rendered with the_content.
     */
    public static function post_text( WP_Post $post ): string {
        $text = '';
        $url  = get_permalink( $post );
        if ( $url ) {
            $response = wp_remote_get( $url, [
                'timeout'     => 20,
                'redirection' => 3,
                'headers'     => [ 'Accept' => 'text/html' ],
                'user-agent'  => 'SellAI-Chatbot-Knowledge/' . SELLAI_VERSION . '; ' . home_url( '/' ),
            ] );
            if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
                $text = self::html_to_text( (string) wp_remote_retrieve_body( $response ), true );
            }
        }
        if ( mb_strlen( $text ) < 40 ) {
            $GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- needed by the_content filters; restored below.
            setup_postdata( $post );
            $html = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
            wp_reset_postdata();
            $fallback = self::html_to_text( (string) $html, false );
            if ( mb_strlen( $fallback ) > mb_strlen( $text ) ) $text = $fallback;
        }
        return mb_substr( $text, 0, self::MAX_CONTENT );
    }

    /**
     * HTML to readable text with headings and lists.
     *
     * @param bool $full_page Whole page: keep only the main content area.
     */
    public static function html_to_text( string $html, bool $full_page ): string {
        if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
            return trim( wp_strip_all_tags( $html ) );
        }
        $doc  = new DOMDocument();
        $prev = libxml_use_internal_errors( true );
        $doc->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
        libxml_clear_errors();
        libxml_use_internal_errors( $prev );
        $xpath = new DOMXPath( $doc );

        $remove = '//script|//style|//noscript|//svg|//iframe|//form|//template|//button|//select|//*[@aria-hidden="true"]|//*[@hidden]';
        if ( $full_page ) {
            $remove .= '|//header|//footer|//nav|//aside|//*[@role="navigation"]|//*[@role="banner"]|//*[@role="contentinfo"]'
                . '|//*[contains(concat(" ",normalize-space(@class)," ")," screen-reader-text ")]'
                . '|//*[contains(@class,"cookie")]|//*[contains(@id,"cookie")]|//*[@id="wpadminbar"]'
                . '|//*[@id="sellai-chatbot-root"]|//*[contains(@class,"sellai-chat")]|//*[contains(@class,"sellai-toggle")]';
        }
        foreach ( iterator_to_array( $xpath->query( $remove ) ) as $node ) {
            if ( $node->parentNode ) $node->parentNode->removeChild( $node );
        }

        $root = null;
        if ( $full_page ) {
            foreach ( [ '//main', '//*[@role="main"]', '//article', '//*[@id="content"]', '//*[contains(@class,"entry-content")]', '//body' ] as $q ) {
                $found = $xpath->query( $q );
                if ( $found && $found->length > 0 ) {
                    $root = $found->item( 0 );
                    break;
                }
            }
        }
        if ( ! $root ) {
            $body = $doc->getElementsByTagName( 'body' );
            $root = $body->length ? $body->item( 0 ) : $doc->documentElement;
        }
        if ( ! $root ) return '';

        $out = self::node_text( $root );
        $out = preg_replace( "/[ \t\x{00A0}]+/u", ' ', $out );
        $out = preg_replace( "/ *\n */", "\n", (string) $out );
        $out = preg_replace( "/\n{3,}/", "\n\n", (string) $out );
        return trim( (string) $out );
    }

    private static function node_text( DOMNode $node ): string {
        if ( XML_TEXT_NODE === $node->nodeType ) {
            return (string) preg_replace( '/\s+/u', ' ', $node->textContent );
        }
        if ( XML_ELEMENT_NODE !== $node->nodeType ) return '';
        $tag   = strtolower( $node->nodeName );
        $inner = '';
        foreach ( $node->childNodes as $child ) $inner .= self::node_text( $child );
        switch ( $tag ) {
            case 'h1': case 'h2': case 'h3': case 'h4': case 'h5': case 'h6':
                return "\n\n## " . trim( $inner ) . "\n";
            case 'li':
                return "\n- " . trim( $inner );
            case 'br':
                return "\n";
            case 'tr':
                return "\n" . trim( $inner, " |\t" );
            case 'td': case 'th':
                return trim( $inner ) . ' | ';
            case 'p': case 'div': case 'section': case 'article': case 'ul': case 'ol':
            case 'table': case 'dl': case 'blockquote': case 'figure':
                return "\n" . $inner . "\n";
            case 'dt':
                return "\n" . trim( $inner ) . ': ';
            default:
                return $inner;
        }
    }

    /**
     * Pages that usually hold store information, not imported yet:
     * WooCommerce terms page, privacy policy and pages whose title or slug
     * mentions shipping, returns, payment, FAQ, contact or about us.
     *
     * @return WP_Post[]
     */
    public static function suggested_pages(): array {
        $imported = self::imported_post_ids();
        $ids      = [];
        foreach ( [ (int) get_option( 'woocommerce_terms_page_id', 0 ), (int) get_option( 'wp_page_for_privacy_policy', 0 ) ] as $id ) {
            if ( $id > 0 ) $ids[] = $id;
        }
        $pattern = '/(dostaw|wysy[lł]k|shipping|delivery|versand|liefer|livraison|env[ií]o|spedizion|consegn|zwrot|reklamac|return|refund|r[üu]ckgabe|widerruf|retour|devoluc|reso|resi|garanc|gwaranc|warrant|faq|pytani|questions|fragen|regulamin|terms|agb|cgv|condiz|condicion|kontakt|contact|contatt|o-nas|about|[uü]ber-uns|qui-sommes|chi-siamo|quienes|p[lł]atno|payment|zahlung|paiement|pago|pagament|jak-kupowa|how-to-order)/iu';
        $pages = get_posts( [
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => 200,
            'orderby'        => 'menu_order title',
            'order'          => 'ASC',
            'fields'         => 'ids',
            'has_password'   => false,
        ] );
        foreach ( (array) $pages as $id ) {
            $post = get_post( (int) $id );
            if ( $post && preg_match( $pattern, $post->post_name . ' ' . remove_accents( $post->post_title ) . ' ' . $post->post_title ) ) {
                $ids[] = (int) $id;
            }
        }
        $out = [];
        foreach ( array_unique( $ids ) as $id ) {
            if ( in_array( $id, $imported, true ) ) continue;
            $post = get_post( $id );
            if ( self::importable( $post ) && 'shop' !== $post->post_name ) $out[] = $post;
        }
        return array_slice( $out, 0, 30 );
    }

    /* ── Changes on the site ─────────────────────────────────────── */

    /** Mark an imported page as changed when it is saved. */
    public static function on_save_post( int $post_id, $post = null ): void {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! self::ready() ) return;
        $entry = self::find_by_post( $post_id );
        if ( ! $entry ) return;
        if ( ! (int) $entry['source_changed'] ) {
            self::save( [ 'id' => (int) $entry['id'], 'title' => $entry['title'], 'content' => $entry['content'], 'active' => (int) $entry['active'], 'source_changed' => 1 ] );
        }
        /**
         * Fires when an imported page was saved, trashed or deleted
         * (Pro: automatic re-import).
         *
         * @since 2.0.0
         *
         * @param int   $post_id Post ID.
         * @param array $entry   Knowledge entry.
         */
        do_action( 'sellai_knowledge_source_changed', $post_id, $entry );
    }

    public static function on_delete_post( $post_id ): void {
        self::on_save_post( (int) $post_id, get_post( (int) $post_id ) );
    }

    /* ── Prompt ──────────────────────────────────────────────────── */

    /**
     * Knowledge text for the system prompt: the active entries that match
     * the customer's question, within the character budget.
     */
    public static function prompt_text( string $query ): string {
        $entries = self::all( [ 'active' => 1 ] );
        if ( ! $entries ) return '';
        $chunks = [];
        foreach ( $entries as $e ) {
            foreach ( self::chunks( (string) $e['content'] ) as $i => $text ) {
                $chunks[] = [
                    'entry' => (int) $e['id'],
                    'order' => $i,
                    'title' => (string) $e['title'],
                    'url'   => (string) $e['source_url'],
                    'text'  => $text,
                ];
            }
        }
        /**
         * Filters the knowledge chunks put into the prompt (Pro: semantic search).
         *
         * @since 2.0.0
         *
         * @param array|null $selected null = the default keyword selection.
         * @param array      $chunks   All chunks: entry, order, title, url, text.
         * @param string     $query    Customer's question.
         * @param int        $budget   Character budget.
         */
        $selected = apply_filters( 'sellai_knowledge_select', null, $chunks, $query, self::CHAR_BUDGET );
        if ( ! is_array( $selected ) ) {
            $selected = self::select( $chunks, $query, self::CHAR_BUDGET );
        }
        if ( ! $selected ) return '';

        usort( $selected, static function ( $a, $b ) {
            return [ $a['entry'], $a['order'] ] <=> [ $b['entry'], $b['order'] ];
        } );
        $out  = [];
        $last = 0;
        foreach ( $selected as $c ) {
            if ( $c['entry'] !== $last ) {
                $out[] = '';
                $out[] = '### ' . $c['title'] . ( '' !== $c['url'] ? ' (source: ' . $c['url'] . ')' : '' );
                $last  = $c['entry'];
            }
            $out[] = $c['text'];
        }
        return trim( implode( "\n", $out ) );
    }

    /** Chunks of about 1500 characters on paragraph boundaries. */
    public static function chunks( string $text ): array {
        $paras  = preg_split( "/\n\s*\n/", trim( $text ) );
        $chunks = [];
        $buf    = '';
        foreach ( (array) $paras as $p ) {
            $p = trim( (string) $p );
            if ( '' === $p ) continue;
            while ( mb_strlen( $p ) > 2000 ) {
                if ( '' !== $buf ) {
                    $chunks[] = $buf;
                    $buf      = '';
                }
                $chunks[] = mb_substr( $p, 0, 1500 );
                $p        = mb_substr( $p, 1500 );
            }
            if ( '' !== $buf && mb_strlen( $buf ) + mb_strlen( $p ) > 1500 ) {
                $chunks[] = $buf;
                $buf      = '';
            }
            $buf .= ( '' === $buf ? '' : "\n\n" ) . $p;
        }
        if ( '' !== $buf ) $chunks[] = $buf;
        return $chunks;
    }

    /**
     * Default selection: everything when it fits, otherwise the chunks that
     * share the most words with the question.
     */
    public static function select( array $chunks, string $query, int $budget ): array {
        $total = array_sum( array_map( static function ( $c ) { return mb_strlen( $c['text'] ); }, $chunks ) );
        if ( $total <= $budget ) return $chunks;
        $terms = array_unique( self::terms( $query ) );
        foreach ( $chunks as $i => $c ) {
            $score = 0.0;
            if ( $terms ) {
                $words = array_count_values( self::terms( $c['text'] ) );
                $title = self::terms( $c['title'] );
                foreach ( $terms as $t ) {
                    $score += min( 3, $words[ $t ] ?? 0 );
                    $score += in_array( $t, $title, true ) ? 2 : 0;
                }
            }
            $chunks[ $i ]['score'] = $score - $c['order'] * 0.01; // Ties: earlier chunks first.
        }
        usort( $chunks, static function ( $a, $b ) { return $b['score'] <=> $a['score']; } );
        $out  = [];
        $used = 0;
        foreach ( $chunks as $c ) {
            $len = mb_strlen( $c['text'] );
            if ( $used + $len > $budget ) continue;
            $out[] = $c;
            $used += $len;
        }
        return $out;
    }

    /** Word stems (lowercase, no accents, first 5 letters): "zwrotu" / "zwroty". */
    private static function terms( string $text ): array {
        $text  = mb_strtolower( remove_accents( $text ) );
        $words = preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
        $out   = [];
        foreach ( (array) $words as $w ) {
            if ( mb_strlen( $w ) >= 3 ) $out[] = mb_substr( $w, 0, 5 );
        }
        return $out;
    }
}
