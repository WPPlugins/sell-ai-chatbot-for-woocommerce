<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
/**
 * Database upgrades of existing installs: columns and indexes that later
 * versions added to the plugin's tables (new installs get them from CREATE TABLE).
 *
 * Safe on large tables and busy stores:
 *  - Schema changes never run on a visitor request. They run in wp-admin
 *    (not AJAX), in WP-Cron and in WP-CLI. A visitor request that sees an
 *    outdated schema only schedules one single cron event.
 *  - One run at a time: a lock row in wp_options, inserted atomically
 *    (INSERT IGNORE, like WP_Upgrader::create_lock()), holding a timestamp.
 *    A lock older than LOCK_TTL is stale and taken over.
 *  - One ALTER TABLE per table (all missing columns and indexes together,
 *    no AFTER), so each table is rebuilt at most once. SHOW COLUMNS /
 *    SHOW INDEX checks make every step idempotent; a "duplicate column"
 *    error from a concurrent run is tolerated. Only a database layer that
 *    refuses the combined statement (the SQLite integration) gets one
 *    clause at a time.
 *  - A failed run (e.g. no ALTER privilege) is retried after RETRY_DELAY,
 *    not on every request.
 *
 * Until a table is upgraded, the code works without the new columns: it
 * checks the schema flags (sellai_leads_schema, sellai_conversations_schema,
 * sellai_conversions_schema; see SellAI_Leads::has_consent_column(),
 * SellAI_Conversations::has_signal_columns() / has_ab_column() /
 * has_summary_columns(), SellAI_Conversion::has_order_columns()), which are
 * set only once the columns exist.
 *
 * @package WooAIChatbot
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_DB_Upgrade {

    /** Plugin version whose database upgrade has completed. */
    const VERSION_OPTION = 'sellai_db_version';

    /** Lock row (timestamp) while an upgrade runs. */
    const LOCK_OPTION = 'sellai_db_upgrade_lock';
    const LOCK_TTL    = 15 * MINUTE_IN_SECONDS;

    /** Timestamp before which a failed upgrade is not retried. */
    const RETRY_OPTION = 'sellai_db_upgrade_retry';
    const RETRY_DELAY  = HOUR_IN_SECONDS;

    /** Single cron event scheduled by a visitor request that saw an outdated schema. */
    const CRON_HOOK = 'sellai_db_upgrade';

    /** @var string|null Value of the lock row this request holds. */
    private static $lock = null;

    public static function init(): void {
        add_action( self::CRON_HOOK, [ __CLASS__, 'maybe_run' ] );
        add_action( 'upgrader_process_complete', [ __CLASS__, 'on_upgrader_complete' ], 10, 2 );

        if ( ! self::needs_upgrade() ) {
            return;
        }
        if ( self::can_run_here() ) {
            add_action( 'wp_loaded', [ __CLASS__, 'maybe_run' ] );
        } else {
            self::schedule();
        }
    }

    /**
     * Whether this request may change the schema: wp-admin (not AJAX),
     * WP-Cron or WP-CLI — never a visitor request.
     */
    public static function can_run_here(): bool {
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return true;
        }
        if ( wp_doing_cron() ) {
            return true;
        }
        return is_admin() && ! wp_doing_ajax();
    }

    /**
     * Whether the database upgrade of this plugin version has not completed.
     */
    public static function needs_upgrade(): bool {
        return get_option( self::VERSION_OPTION ) !== SELLAI_VERSION || ! self::schema_ready();
    }

    /**
     * Whether every table has the current columns and indexes.
     */
    public static function schema_ready(): bool {
        return SellAI_Leads::has_enquiry_columns()
            && ( ! class_exists( 'SellAI_Knowledge' ) || SellAI_Knowledge::ready() )
            && (int) get_option( 'sellai_conversations_schema', 0 ) >= SellAI_Conversations::SCHEMA_VERSION
            && SellAI_Conversion::has_order_columns()
            && (int) get_option( SellAI_Conversations::INDEX_OPTION, 0 ) >= SellAI_Conversations::INDEX_VERSION
            && ( ! class_exists( 'SellAI_Feedback' ) || SellAI_Feedback::ready() );
    }

    /**
     * Visitor request: leave the upgrade to WP-Cron (one single event).
     */
    public static function schedule(): void {
        if ( (int) get_option( self::RETRY_OPTION, 0 ) > time() ) {
            return;
        }
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_single_event( time(), self::CRON_HOOK );
        }
    }

    /**
     * After a plugin update the old code is still loaded in this request,
     * so the upgrade itself is left to the next cron run.
     *
     * @param mixed $upgrader   WP_Upgrader instance.
     * @param mixed $hook_extra Update details.
     */
    public static function on_upgrader_complete( $upgrader = null, $hook_extra = [] ): void {
        $hook_extra = is_array( $hook_extra ) ? $hook_extra : [];
        if ( ( $hook_extra['type'] ?? '' ) !== 'plugin' ) {
            return;
        }
        $plugins = (array) ( $hook_extra['plugins'] ?? ( isset( $hook_extra['plugin'] ) ? [ $hook_extra['plugin'] ] : [] ) );
        if ( in_array( plugin_basename( SELLAI_PLUGIN_FILE ), $plugins, true ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_single_event( time(), self::CRON_HOOK );
        }
    }

    /**
     * Hook callback (wp_loaded / cron): run the upgrade if it is due.
     */
    public static function maybe_run(): void {
        self::run();
    }

    /**
     * Run the upgrade under the lock.
     *
     * @param bool $force Ignore the retry delay (plugin activation).
     * @return bool Whether the schema is current afterwards.
     */
    public static function run( bool $force = false ): bool {
        if ( ! self::needs_upgrade() ) {
            return true;
        }
        if ( ! $force && (int) get_option( self::RETRY_OPTION, 0 ) > time() ) {
            return false;
        }
        if ( ! self::acquire_lock() ) {
            return false;
        }
        try {
            $ok = self::migrate();
        } finally {
            self::release_lock();
        }
        if ( $ok ) {
            update_option( self::VERSION_OPTION, SELLAI_VERSION );
            delete_option( self::RETRY_OPTION );
        } else {
            update_option( self::RETRY_OPTION, time() + self::RETRY_DELAY, false );
        }
        return $ok;
    }

    /**
     * Create missing tables, then add missing columns / indexes, one ALTER
     * TABLE per table. Sets each schema flag once its columns exist.
     */
    private static function migrate(): bool {
        global $wpdb;
        // CREATE TABLE IF NOT EXISTS is a no-op for existing tables; some database
        // layers (SQLite integration) still report errors, which must not be
        // printed into an admin page. A table that really failed shows up below
        // as missing columns, and the run is retried.
        $suppress = $wpdb->suppress_errors( true );
        self::create_tables();
        $wpdb->suppress_errors( $suppress );

        $p        = $wpdb->prefix;
        $need_idx = (int) get_option( SellAI_Conversations::INDEX_OPTION, 0 ) < SellAI_Conversations::INDEX_VERSION;
        $idx      = $need_idx ? [ 'created_at' => 'created_at' ] : [];
        $idx_ok   = true;

        // Leads: consent column (1.4.6), enquiry columns (2.0.0) + indexes.
        $leads_cols = [];
        $leads_idx  = $idx;
        if ( ! SellAI_Leads::has_consent_column() ) {
            $leads_cols['consent_at'] = 'DATETIME NULL DEFAULT NULL';
        }
        if ( ! SellAI_Leads::has_enquiry_columns() ) {
            $leads_cols += [
                'phone'        => "VARCHAR(50) NOT NULL DEFAULT ''",
                'subject'      => "VARCHAR(190) NOT NULL DEFAULT ''",
                'details'      => 'TEXT',
                'contact_pref' => "VARCHAR(10) NOT NULL DEFAULT 'any'",
                'notes'        => 'TEXT',
                'summary'      => 'TEXT',
                'page_url'     => "VARCHAR(500) NOT NULL DEFAULT ''",
                'source'       => "VARCHAR(20) NOT NULL DEFAULT 'form'",
                'updated_at'   => 'DATETIME NULL DEFAULT NULL',
            ];
            $leads_idx['session_id'] = 'session_id';
        }
        $ok_leads = self::upgrade_table( $p . 'sellai_leads', $leads_cols, $leads_idx );
        if ( $ok_leads && ! SellAI_Leads::has_enquiry_columns() ) {
            // Several enquiries per e-mail address: the unique key becomes a plain one.
            $ok_leads = self::drop_unique_email( $p . 'sellai_leads' );
        }
        if ( $ok_leads && $leads_cols ) {
            update_option( 'sellai_leads_schema', SellAI_Leads::SCHEMA_VERSION );
        }
        $idx_ok = $ok_leads && $idx_ok;

        // Conversations: summary retry columns (1.4.6), purchase stage +
        // clarifying questions + A/B variant (1.5.0), created_at index.
        $conv_cols = (int) get_option( 'sellai_conversations_schema', 0 ) >= SellAI_Conversations::SCHEMA_VERSION ? [] : [
            'summary_attempts'     => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
            'summary_attempted_at' => 'DATETIME NULL DEFAULT NULL',
            'stage'                => 'VARCHAR(16) NULL DEFAULT NULL',
            'guided_questions'     => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
            'ab_variant'           => 'VARCHAR(24) NULL DEFAULT NULL',
            'lead_level'           => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
            'lead_contact'         => "VARCHAR(190) NOT NULL DEFAULT ''",
            'page_url'             => "VARCHAR(500) NOT NULL DEFAULT ''",
        ];
        $ok_conv = self::upgrade_table( $p . SellAI_Conversations::TABLE_CONV, $conv_cols, $idx );
        if ( $ok_conv && $conv_cols ) {
            update_option( 'sellai_conversations_schema', SellAI_Conversations::SCHEMA_VERSION );
        }
        $idx_ok = $ok_conv && $idx_ok;

        // Product interest: created_at index.
        $idx_ok = self::upgrade_table( $p . SellAI_Conversations::TABLE_INTEREST, [], $idx ) && $idx_ok;
        if ( $need_idx && $idx_ok ) {
            update_option( SellAI_Conversations::INDEX_OPTION, SellAI_Conversations::INDEX_VERSION );
        }

        // Conversions: order status, currency and refunds (1.5.0); rows
        // recorded earlier are filled in the background.
        $ok_orders = true;
        if ( ! SellAI_Conversion::has_order_columns() ) {
            $ok_orders = self::upgrade_table( $p . 'sellai_conversions', [
                'order_status'   => 'VARCHAR(32) NULL DEFAULT NULL',
                'order_currency' => 'CHAR(3) NULL DEFAULT NULL',
                'refunded_value' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
            ] );
            if ( $ok_orders ) {
                update_option( SellAI_Conversion::SCHEMA_OPTION, SellAI_Conversion::SCHEMA_VERSION );
                SellAI_Conversion::schedule_backfill();
            }
        }

        // Knowledge base (2.0.0): table + the 1.x store documents moved into it.
        $ok_kb = class_exists( 'SellAI_Knowledge' ) ? SellAI_Knowledge::upgrade() : true;

        // Answer ratings (2.1): a new table, nothing altered.
        $ok_fb = ! class_exists( 'SellAI_Feedback' ) || SellAI_Feedback::ready() || SellAI_Feedback::create_table();

        return $ok_leads && $ok_conv && $idx_ok && $ok_orders && $ok_kb && $ok_fb;
    }

    /**
     * Create the plugin's tables that do not exist yet (CREATE TABLE IF NOT
     * EXISTS: existing tables are not touched).
     */
    public static function create_tables(): void {
        global $wpdb;
        $c = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sellai_chat_logs (
            id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id  VARCHAR(64)  NOT NULL,
            user_id     BIGINT(20)   UNSIGNED DEFAULT 0,
            role        ENUM('user','assistant') NOT NULL,
            message     LONGTEXT     NOT NULL,
            tokens_used INT(11)      DEFAULT 0,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY session_id (session_id), KEY created_at (created_at)
        ) $c;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sellai_conversions (
            id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id  VARCHAR(64)  NOT NULL,
            event_type  VARCHAR(32)  NOT NULL,
            product_id  BIGINT(20)   UNSIGNED DEFAULT 0,
            order_id    BIGINT(20)   UNSIGNED DEFAULT 0,
            order_value DECIMAL(10,2) DEFAULT 0,
            order_status VARCHAR(32) NULL DEFAULT NULL,
            order_currency CHAR(3)   NULL DEFAULT NULL,
            refunded_value DECIMAL(10,2) NOT NULL DEFAULT 0,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY session_id (session_id),
            KEY event_type (event_type),
            KEY order_id (order_id),
            KEY created_at (created_at)
        ) $c;" );

        SellAI_Leads::create_table();
        SellAI_Conversations::create_tables();
        if ( class_exists( 'SellAI_Knowledge' ) ) {
            SellAI_Knowledge::create_table();
        }
        if ( class_exists( 'SellAI_Feedback' ) ) {
            SellAI_Feedback::create_table();
        }
        if ( class_exists( 'SellAI_Search_Log' ) ) {
            SellAI_Search_Log::create_table();
        }
        if ( class_exists( 'SellAI_Search_Indexer' ) ) {
            SellAI_Search_Indexer::create_table();
        }
    }

    /**
     * Add the missing columns and indexes of a table with ONE ALTER TABLE.
     * A concurrent "duplicate column / key" error leaves the others missing,
     * so the remainder is tried once more.
     *
     * @param string               $table   Full table name.
     * @param array<string,string> $columns Column => definition (no AFTER).
     * @param array<string,string> $indexes Index name => column list.
     * @return bool Whether every column and index exists now.
     */
    public static function upgrade_table( string $table, array $columns, array $indexes = [] ): bool {
        if ( ! $columns && ! $indexes ) {
            return true;
        }
        $missing = self::missing( $table, $columns, $indexes );
        for ( $try = 0; $try < 2 && ( $missing[0] || $missing[1] ); $try++ ) {
            self::alter( $table, $missing[0], $missing[1] );
            $before  = $missing;
            $missing = self::missing( $table, $columns, $indexes );
            if ( $missing === $before ) {
                break; // No progress: the statement itself was refused.
            }
        }
        // A database layer that refuses the combined statement (e.g. the
        // SQLite integration with "DECIMAL(10,2)" among several clauses):
        // one clause at a time, still in this locked background run. MySQL /
        // MariaDB never get here, a failure there (no ALTER privilege) just
        // fails each clause too and the run is retried later.
        if ( count( $missing[0] ) + count( $missing[1] ) > 1 ) {
            foreach ( $missing[0] as $column => $definition ) {
                self::alter( $table, [ $column => $definition ], [] );
            }
            foreach ( $missing[1] as $index => $cols ) {
                self::alter( $table, [], [ $index => $cols ] );
            }
            $missing = self::missing( $table, $columns, $indexes );
        }
        return ! $missing[0] && ! $missing[1];
    }

    /**
     * Replace the unique "email" key of the leads table with a plain index
     * (2.0.0: several enquiries per address). True when no unique key on
     * email is left.
     */
    private static function drop_unique_email( string $table ): bool {
        global $wpdb;
        $unique = static function () use ( $wpdb, $table ): bool {
            foreach ( (array) $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A ) as $row ) {
                if ( (string) ( $row['Column_name'] ?? '' ) === 'email' && (int) ( $row['Non_unique'] ?? 1 ) === 0 ) {
                    return true;
                }
            }
            return false;
        };
        if ( ! $unique() ) {
            return true;
        }
        $suppress = $wpdb->suppress_errors( true );
        $wpdb->query( "ALTER TABLE {$table} DROP INDEX email" );
        $wpdb->query( "ALTER TABLE {$table} ADD INDEX email (email)" );
        $wpdb->suppress_errors( $suppress );
        return ! $unique();
    }

    /**
     * Columns and indexes of the given lists the table does not have.
     *
     * @return array{0: array<string,string>, 1: array<string,string>}
     */
    private static function missing( string $table, array $columns, array $indexes ): array {
        global $wpdb;
        $have_cols = [];
        if ( $columns ) {
            foreach ( (array) $wpdb->get_results( "SHOW COLUMNS FROM {$table}", ARRAY_A ) as $row ) {
                $have_cols[ (string) ( $row['Field'] ?? '' ) ] = true;
            }
        }
        $have_idx = [];
        if ( $indexes ) {
            foreach ( (array) $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A ) as $row ) {
                $have_idx[ (string) ( $row['Key_name'] ?? '' ) ] = true;
            }
        }
        return [ array_diff_key( $columns, $have_cols ), array_diff_key( $indexes, $have_idx ) ];
    }

    /**
     * One ALTER TABLE with all the given ADD COLUMN / ADD INDEX clauses.
     */
    private static function alter( string $table, array $columns, array $indexes ): void {
        global $wpdb;
        $clauses = [];
        foreach ( $columns as $column => $definition ) {
            $clauses[] = "ADD COLUMN {$column} {$definition}";
        }
        foreach ( $indexes as $index => $cols ) {
            $clauses[] = "ADD INDEX {$index} ({$cols})";
        }
        $suppress = $wpdb->suppress_errors( true );
        $wpdb->query( "ALTER TABLE {$table} " . implode( ', ', $clauses ) );
        $wpdb->suppress_errors( $suppress );
    }

    /* ── Lock ─────────────────────────────────────────────────────────── */

    /**
     * Take the upgrade lock. The row is inserted with INSERT IGNORE, so of
     * two concurrent requests only one gets it; a lock older than LOCK_TTL
     * is stale (the request holding it died) and is taken over.
     */
    private static function acquire_lock(): bool {
        global $wpdb;
        if ( self::insert_lock() ) {
            return true;
        }
        $held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
        if ( $held !== null && (int) $held > time() - self::LOCK_TTL ) {
            return false;
        }
        // Stale: delete exactly the row we saw (not a newer lock), then try once more.
        if ( $held !== null ) {
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK_OPTION, (string) $held ) );
        }
        return self::insert_lock();
    }

    private static function insert_lock(): bool {
        global $wpdb;
        $value = (string) time();
        $added = (int) $wpdb->query( $wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            self::LOCK_OPTION, $value
        ) );
        self::$lock = $added === 1 ? $value : null;
        return self::$lock !== null;
    }

    private static function release_lock(): void {
        global $wpdb;
        if ( self::$lock === null ) {
            return;
        }
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK_OPTION, self::$lock ) );
        self::$lock = null;
    }
}
