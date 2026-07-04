<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
/**
 * Search Maintenance admin view — v3.0.0
 * Provides safe tools to rebuild indexes, clear caches and debug search relevance.
 *
 * Variables available from SellAI_Admin::render_search_maintenance_page():
 *   $debug_enabled   bool
 *   $index_stats     array  (from SellAI_Search_Indexer::get_health_stats())
 *   $emb_stats       array  ['indexed'=>N, 'total'=>N]
 *   $transient_count int
 *   $debug_history   array
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$nonce = wp_create_nonce( 'sellai_admin_nonce' );
?>
<div class="wrap sellai-maintenance">
    <h1><?php esc_html_e( 'AI Search Maintenance', 'sell-ai-chatbot-for-woocommerce' ); ?></h1>
    <p style="color:#6b7280;margin-top:-6px">
        <?php esc_html_e( 'Tools for safely managing search indexes, cache and debug mode.', 'sell-ai-chatbot-for-woocommerce' ); ?>
    </p>

    <!-- Status bar -->
    <div style="display:flex;gap:16px;flex-wrap:wrap;margin:16px 0 24px">
        <?php
        $index_rows  = $index_stats['total_tokens'] ?? $index_stats['indexed'] ?? '—';
        $emb_pct     = $emb_stats['total'] > 0 ? round( $emb_stats['indexed'] / $emb_stats['total'] * 100 ) : 0;
        $debug_badge = $debug_enabled
            ? '<span style="background:#d1fae5;color:#065f46;padding:2px 10px;border-radius:20px;font-size:12px;font-weight:600">ON</span>'
            : '<span style="background:#f3f4f6;color:#6b7280;padding:2px 10px;border-radius:20px;font-size:12px;font-weight:600">OFF</span>';
        $stat_cards = [
            [ 'label' => __( 'Tokens in index', 'sell-ai-chatbot-for-woocommerce' ),       'value' => number_format( (int) $index_rows ) ],
            [ 'label' => __( 'Embeddings coverage', 'sell-ai-chatbot-for-woocommerce' ),   'value' => $emb_pct . '%' ],
            [ 'label' => __( 'Transients in cache', 'sell-ai-chatbot-for-woocommerce' ),   'value' => number_format( $transient_count ) ],
            [ 'label' => __( 'Search debug mode', 'sell-ai-chatbot-for-woocommerce' ),     'value' => $debug_badge, 'raw' => true ],
        ];
        foreach ( $stat_cards as $card ) :
        ?>
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:12px 20px;min-width:160px">
            <div style="font-size:11px;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px">
                <?php echo esc_html( $card['label'] ); ?>
            </div>
            <div style="font-size:22px;font-weight:700;color:#111827">
                <?php echo ! empty( $card['raw'] ) ? wp_kses_post( $card['value'] ) : esc_html( $card['value'] ); ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div id="sellai-maintenance-notice" style="display:none;margin-bottom:16px"></div>

    <!-- Action cards grid -->
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px">

        <!-- Rebuild Search Index -->
        <div class="sellai-card" style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:20px">
            <h3 style="margin:0 0 6px;font-size:15px">🔨 <?php esc_html_e( 'Rebuild search index', 'sell-ai-chatbot-for-woocommerce' ); ?></h3>
            <p style="color:#6b7280;font-size:13px;margin:0 0 14px">
                <?php esc_html_e( 'Clears and rebuilds the', 'sell-ai-chatbot-for-woocommerce' ); ?> <code>wp_sellai_search_index</code>. <?php esc_html_e( 'Required after importing new products or changing category names.', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </p>
            <button class="button button-primary sellai-maint-btn"
                data-action="sellai_index_rebuild"
                data-nonce="<?php echo esc_attr( $nonce ); ?>">
                <?php esc_html_e( 'Rebuild token index', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </button>
        </div>

        <!-- Rebuild AI Keywords -->
        <div class="sellai-card" style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:20px">
            <h3 style="margin:0 0 6px;font-size:15px"><?php esc_html_e( 'Rebuild AI keywords', 'sell-ai-chatbot-for-woocommerce' ); ?></h3>
            <p style="color:#6b7280;font-size:13px;margin:0 0 14px">
                <?php esc_html_e( 'Re-generates', 'sell-ai-chatbot-for-woocommerce' ); ?> <code>_sellai_keywords</code> <?php esc_html_e( 'meta for all products. Useful when product descriptions have been changed.', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </p>
            <button class="button button-primary sellai-maint-btn"
                data-action="sellai_maintenance_rebuild_ai_keywords"
                data-nonce="<?php echo esc_attr( $nonce ); ?>">
                <?php esc_html_e( 'Run AI enrichment', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </button>
        </div>

        <!-- Clear Search Cache -->
        <div class="sellai-card" style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:20px">
            <h3 style="margin:0 0 6px;font-size:15px">🧹 <?php esc_html_e( 'Clear search cache', 'sell-ai-chatbot-for-woocommerce' ); ?></h3>
            <p style="color:#6b7280;font-size:13px;margin:0 0 14px">
                <?php esc_html_e( 'Removes all', 'sell-ai-chatbot-for-woocommerce' ); ?> <code>sellai_*</code> <?php esc_html_e( 'transients and resets runtime caches (synonyms, ranker, query analyzer). Safe operation.', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </p>
            <button class="button sellai-maint-btn"
                data-action="sellai_maintenance_clear_cache"
                data-nonce="<?php echo esc_attr( $nonce ); ?>">
                <?php esc_html_e( 'Clear cache', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </button>
        </div>

        <!-- Reset Embedding Cache -->
        <div class="sellai-card" style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:20px">
            <h3 style="margin:0 0 6px;font-size:15px">🔮 <?php esc_html_e( 'Reset embeddings cache', 'sell-ai-chatbot-for-woocommerce' ); ?></h3>
            <p style="color:#6b7280;font-size:13px;margin:0 0 14px">
                <?php esc_html_e( 'Clears category and product embedding transients. New searches will rebuild the cache automatically. Does not delete database data.', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </p>
            <button class="button sellai-maint-btn"
                data-action="sellai_maintenance_reset_embeddings"
                data-nonce="<?php echo esc_attr( $nonce ); ?>">
                <?php esc_html_e( 'Reset embeddings cache', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </button>
        </div>

        <!-- Recalculate Field Lengths (= rebuild index) -->
        <div class="sellai-card" style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:20px">
            <h3 style="margin:0 0 6px;font-size:15px">📐 <?php esc_html_e( 'Recalculate field lengths (BM25)', 'sell-ai-chatbot-for-woocommerce' ); ?></h3>
            <p style="color:#6b7280;font-size:13px;margin:0 0 14px">
                <?php esc_html_e( 'Rebuilds the index, recalibrating BM25 field-length normalization. Recommended after bulk changes to product descriptions.', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </p>
            <button class="button sellai-maint-btn"
                data-action="sellai_index_rebuild"
                data-nonce="<?php echo esc_attr( $nonce ); ?>">
                <?php esc_html_e( 'Recalculate and rebuild', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </button>
        </div>

        <!-- Flush Runtime Cache -->
        <div class="sellai-card" style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:20px">
            <h3 style="margin:0 0 6px;font-size:15px"><?php esc_html_e( 'Flush runtime cache', 'sell-ai-chatbot-for-woocommerce' ); ?></h3>
            <p style="color:#6b7280;font-size:13px;margin:0 0 14px">
                <?php esc_html_e( 'Resets static PHP class caches (ranker, synonyms, analyzer). No database impact. Useful after deploying a new version.', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </p>
            <button class="button sellai-maint-btn"
                data-action="sellai_maintenance_flush_runtime"
                data-nonce="<?php echo esc_attr( $nonce ); ?>">
                <?php esc_html_e( 'Flush runtime cache', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </button>
        </div>

    </div><!-- /grid -->

    <!-- Debug Mode section -->
    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:20px;margin-top:24px">
        <h2 style="margin:0 0 6px;font-size:16px">🐛 <?php esc_html_e( 'Search debug mode', 'sell-ai-chatbot-for-woocommerce' ); ?></h2>
        <p style="color:#6b7280;font-size:13px;margin:0 0 14px">
            <?php esc_html_e( 'When enabled, every query logs a full scoring breakdown for all candidates.', 'sell-ai-chatbot-for-woocommerce' ); ?>
            <?php /* translators: %s: maximum number of queries stored */ printf( esc_html__( 'Results available in the history below (last %s queries).', 'sell-ai-chatbot-for-woocommerce' ), esc_html( SellAI_Search_Debugger::MAX_HISTORY ) ); ?>
            <strong><?php esc_html_e( 'Do not leave enabled permanently in production', 'sell-ai-chatbot-for-woocommerce' ); ?></strong> — <?php esc_html_e( 'increases CPU and storage usage.', 'sell-ai-chatbot-for-woocommerce' ); ?>
        </p>

        <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px">
            <button id="sellai-toggle-debug" class="button <?php echo esc_attr( $debug_enabled ? 'button-secondary' : 'button-primary' ); ?>"
                data-action="sellai_maintenance_toggle_debug"
                data-nonce="<?php echo esc_attr( $nonce ); ?>">
                <?php echo $debug_enabled ? esc_html__( 'Disable debug', 'sell-ai-chatbot-for-woocommerce' ) : esc_html__( 'Enable debug', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </button>
            <span id="sellai-debug-status" style="font-size:13px;color:<?php echo esc_attr( $debug_enabled ? '#065f46' : '#6b7280' ); ?>">
                <?php echo $debug_enabled ? esc_html__( 'Debug is active — queries are being logged.', 'sell-ai-chatbot-for-woocommerce' ) : esc_html__( 'Debug disabled.', 'sell-ai-chatbot-for-woocommerce' ); ?>
            </span>
        </div>

        <?php if ( ! empty( $debug_history ) ) : ?>
        <h3 style="margin:0 0 10px;font-size:14px"><?php /* translators: %d: number of queries in history */ printf( esc_html__( 'Query history (last %d)', 'sell-ai-chatbot-for-woocommerce' ), count( $debug_history ) ); ?></h3>
        <table class="wp-list-table widefat fixed striped" style="font-size:13px">
            <thead>
                <tr>
                    <th style="width:200px"><?php esc_html_e( 'Query', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                    <th style="width:80px"><?php esc_html_e( 'Language', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                    <th style="width:80px"><?php esc_html_e( 'Time', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                    <th style="width:80px"><?php esc_html_e( 'Results', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                    <th><?php esc_html_e( 'Timestamp', 'sell-ai-chatbot-for-woocommerce' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $debug_history as $item ) : ?>
                <tr>
                    <td><code><?php echo esc_html( mb_substr( $item['query'] ?? '', 0, 60 ) ); ?></code></td>
                    <td><?php echo esc_html( $item['lang'] ?? '—' ); ?></td>
                    <td><?php echo esc_html( ( $item['duration'] ?? '—' ) . ' ms' ); ?></td>
                    <td><?php echo esc_html( $item['results'] ?? '—' ); ?></td>
                    <td><?php echo esc_html( $item['time'] ?? '' ); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else : ?>
            <p style="color:#9ca3af;font-size:13px">
                <?php if ( $debug_enabled ) : ?>
                    <?php esc_html_e( 'No history yet. Send a chat message to log the first query.', 'sell-ai-chatbot-for-woocommerce' ); ?>
                <?php else : ?>
                    <?php esc_html_e( 'Enable debug mode to start logging queries.', 'sell-ai-chatbot-for-woocommerce' ); ?>
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </div>

</div><!-- /wrap -->
