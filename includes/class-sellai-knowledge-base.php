<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Knowledge_Base
 *
 * Lightweight, admin-editable store of curated data that other classes
 * consult when available (all callers already guard with class_exists(),
 * so this class is optional infrastructure — but its two current entry
 * types are:
 *
 *   - 'synonym_pair' — a manually-entered "term -> comma-separated synonyms"
 *     mapping, edited via the Synonym manager (System -> Tools tab) and
 *     consumed by SellAI_Synonym_Engine::expand() as a query-expansion source.
 *   - 'brand'        — known brand names, consulted by
 *     SellAI_Query_Understanding::get_known_brands() alongside WC attribute
 *     taxonomies (no admin UI writes this type yet; reserved for future use).
 *
 * Stored as a single option (small, admin-curated dataset — no need for a
 * custom table). Entries: { id, type, term, related, lang, source, weight,
 * created_at, updated_at }.
 */
class SellAI_Knowledge_Base {

    const OPTION_KEY = 'sellai_knowledge_base';

    /** @return array<int,array<string,mixed>> */
    private static function all_entries(): array {
        return (array) get_option( self::OPTION_KEY, [] );
    }

    /** @param array<int,array<string,mixed>> $entries */
    private static function save_entries( array $entries ): void {
        update_option( self::OPTION_KEY, array_values( $entries ), false );
    }

    /**
     * All 'synonym_pair' entries, shaped for the admin Synonym manager table
     * (id / entity_name / related_name / language — matches sellai-system.js).
     *
     * @return array<int,array{id:int,entity_name:string,related_name:string,language:string}>
     */
    public static function get_all_synonym_pairs(): array {
        $out = [];
        foreach ( self::all_entries() as $entry ) {
            if ( ( $entry['type'] ?? '' ) !== 'synonym_pair' ) {
                continue;
            }
            $out[] = [
                'id'           => (int) ( $entry['id'] ?? 0 ),
                'entity_name'  => (string) ( $entry['term'] ?? '' ),
                'related_name' => (string) ( $entry['related'] ?? '' ),
                'language'     => (string) ( $entry['lang'] ?? '' ),
            ];
        }
        usort( $out, static fn( $a, $b ) => strcasecmp( $a['entity_name'], $b['entity_name'] ) );
        return $out;
    }

    /**
     * Create or update an entry. Returns the entry's id.
     */
    public static function upsert( string $type, string $term, string $related, string $lang, string $source, float $weight, ?int $id = null ): int {
        $entries = self::all_entries();
        $now     = current_time( 'mysql', true );

        if ( $id ) {
            foreach ( $entries as &$entry ) {
                if ( (int) ( $entry['id'] ?? 0 ) === $id ) {
                    $entry['type']       = $type;
                    $entry['term']       = $term;
                    $entry['related']    = $related;
                    $entry['lang']       = $lang;
                    $entry['source']     = $source;
                    $entry['weight']     = $weight;
                    $entry['updated_at'] = $now;
                    self::save_entries( $entries );
                    return $id;
                }
            }
            unset( $entry );
        }

        $next_id = 1;
        foreach ( $entries as $entry ) {
            $next_id = max( $next_id, (int) ( $entry['id'] ?? 0 ) + 1 );
        }

        $entries[] = [
            'id'         => $next_id,
            'type'       => $type,
            'term'       => $term,
            'related'    => $related,
            'lang'       => $lang,
            'source'     => $source,
            'weight'     => $weight,
            'created_at' => $now,
        ];
        self::save_entries( $entries );
        return $next_id;
    }

    public static function delete( int $id ): void {
        $entries = array_filter( self::all_entries(), static fn( $entry ) => (int) ( $entry['id'] ?? 0 ) !== $id );
        self::save_entries( $entries );
    }

    /**
     * Comma-list of related synonyms stored for an exact term match (case-insensitive).
     *
     * @return string[]
     */
    public static function get_synonyms( string $term ): array {
        $term = mb_strtolower( trim( $term ) );
        if ( $term === '' ) {
            return [];
        }
        $out = [];
        foreach ( self::all_entries() as $entry ) {
            if ( ( $entry['type'] ?? '' ) !== 'synonym_pair' ) {
                continue;
            }
            if ( mb_strtolower( trim( (string) ( $entry['term'] ?? '' ) ) ) !== $term ) {
                continue;
            }
            foreach ( explode( ',', (string) ( $entry['related'] ?? '' ) ) as $related ) {
                $related = trim( $related );
                if ( $related !== '' ) {
                    $out[] = $related;
                }
            }
        }
        return $out;
    }

    /**
     * Count 'synonym_pair' entries written by a given source (e.g. 'ai' for
     * Pro's AI Synonym Auto-generate, vs. manually-entered pairs).
     */
    public static function count_synonym_pairs_by_source( string $source ): int {
        $count = 0;
        foreach ( self::all_entries() as $entry ) {
            if ( ( $entry['type'] ?? '' ) === 'synonym_pair' && ( $entry['source'] ?? '' ) === $source ) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Known brand names ('brand' type entries). No current UI writes this
     * type; reserved so callers can already consult it once one does.
     *
     * @return string[]
     */
    public static function get_brands(): array {
        $out = [];
        foreach ( self::all_entries() as $entry ) {
            if ( ( $entry['type'] ?? '' ) === 'brand' ) {
                $out[] = (string) ( $entry['term'] ?? '' );
            }
        }
        return array_values( array_unique( $out ) );
    }
}
