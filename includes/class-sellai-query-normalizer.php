<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SellAI_Query_Normalizer — Production-Grade Query Processing
 *
 * Multi-stage normalization pipeline comparable to Elasticsearch/Algolia analyzers:
 *   1. Unicode normalization + lowercase
 *   2. Diacritics removal (ICU or fallback mapping)
 *   3. Tokenization with compound word splitting
 *   4. Stop word removal (per-language, filterable)
 *   5. Multi-strategy stemming (suffix + pattern rules)
 *   6. N-gram generation for fuzzy matching
 *   7. Alphanumeric variant generation (b10 → "b 10", "b10")
 *
 * Language support: PL, EN, DE, FR, ES, CZ, SK, IT, PT, UK, RU
 * All lists filterable via WordPress hooks.
 * Zero hardcoded industry/product logic.
 */
class SellAI_Query_Normalizer {

    /** @var array Cached diacritics map */
    private static $diacritics_map = null;

    /**
     * Full normalization pipeline.
     *
     * @param  string $query  Raw user query (after intent prefix stripping)
     * @return array {
     *   normalized:     string,     — cleaned lowercase text (with diacritics)
     *   normalized_ascii: string,   — cleaned text without diacritics
     *   tokens:         string[],   — individual tokens (≥2 chars, after stop words)
     *   stemmed:        string[],   — stemmed tokens (originals + stems)
     *   ngrams:         string[],   — character trigrams for fuzzy matching
     *   alphanumeric_variants: string[], — variants like "b10" → "b 10"
     *   language:       string,     — detected language code
     *   token_count:    int,        — number of meaningful tokens
     * }
     */
    public static function normalize( string $query ): array {
        $empty = [
            'normalized' => '', 'normalized_ascii' => '',
            'tokens' => [], 'stemmed' => [], 'ngrams' => [],
            'alphanumeric_variants' => [],
            'language' => '', 'token_count' => 0,
        ];
        if ( ! $query || ! trim( $query ) ) return $empty;

        // Step 1: Language detection BEFORE any transformation
        $lang = self::detect_language( $query );

        // Step 2: Unicode normalization + lowercase
        $text = mb_strtolower( trim( $query ) );
        if ( function_exists( 'normalizer_normalize' ) ) {
            $text = \Normalizer::normalize( $text, \Normalizer::FORM_C ) ?: $text;
        }

        // Step 3: Clean up whitespace and trailing punctuation
        $text = preg_replace( '/\s+/u', ' ', $text );
        $normalized = trim( $text, " \t.,;:?!\"'" );

        // Step 4: ASCII version (diacritics removed)
        $ascii = self::remove_diacritics( $normalized );

        // Step 5: Tokenize BOTH versions
        $tokens_raw = self::tokenize( $normalized );
        $tokens_ascii = self::tokenize( $ascii );

        // Merge and deduplicate tokens from both versions
        $all_tokens = array_values( array_unique( array_merge( $tokens_raw, $tokens_ascii ) ) );

        // Step 6: Remove stop words
        $tokens = self::remove_stop_words( $all_tokens, $lang );
        if ( empty( $tokens ) ) {
            // If all tokens were stop words, fall back to raw tokens
            $tokens = $all_tokens;
        }

        // Step 7: Generate alphanumeric variants (b10 → "b 10", etc.)
        $alpha_variants = self::generate_alphanumeric_variants( $tokens );

        // Step 8: Stem tokens
        $stemmed = self::stem_tokens( $tokens, $lang );

        // Step 9: Generate character n-grams for fuzzy matching
        $ngrams = self::generate_ngrams( $tokens, 3 );

        return [
            'normalized'             => $normalized,
            'normalized_ascii'       => $ascii,
            'tokens'                 => $tokens,
            'stemmed'                => $stemmed,
            'ngrams'                 => $ngrams,
            'alphanumeric_variants'  => $alpha_variants,
            'language'               => $lang,
            'token_count'            => count( $tokens ),
        ];
    }

    /**
     * Tokenize text into words.
     * Handles hyphenated compounds, slashes, and preserves alphanumeric codes.
     */
    public static function tokenize( string $text ): array {
        if ( ! $text ) return [];

        // Split on whitespace, commas, semicolons, colons
        $parts = preg_split( '/[\s,;:]+/u', $text );
        $tokens = [];

        foreach ( $parts as $part ) {
            $part = trim( $part, '.,;:?"\'()[]{}!@#$%^&*' );
            if ( $part === '' ) continue;

            // Keep hyphenated terms as one token + split into sub-tokens
            if ( mb_strpos( $part, '-' ) !== false && mb_strlen( $part ) > 3 ) {
                $tokens[] = $part; // "puszka-hermetyczna" as-is
                $sub = preg_split( '/[-\/]+/u', $part );
                foreach ( $sub as $s ) {
                    $s = trim( $s );
                    if ( mb_strlen( $s ) >= 2 ) $tokens[] = $s;
                }
            } elseif ( mb_strpos( $part, '/' ) !== false ) {
                // "IP65/67" → "ip65/67", "ip65", "67"
                $tokens[] = $part;
                $sub = explode( '/', $part );
                foreach ( $sub as $s ) {
                    $s = trim( $s );
                    if ( mb_strlen( $s ) >= 2 ) $tokens[] = $s;
                }
            } elseif ( mb_strlen( $part ) >= 2 ) {
                $tokens[] = $part;
            }
        }

        return array_values( array_unique( $tokens ) );
    }

    /**
     * Generate alphanumeric variants for product codes.
     * "b10" → ["b 10"], "16a" → ["16 a"], "ip65" → ["ip 65"]
     * Also generates the joined form for spaced inputs: "b 10" → ["b10"]
     */
    public static function generate_alphanumeric_variants( array $tokens ): array {
        $variants = [];
        foreach ( $tokens as $token ) {
            if ( mb_strlen( $token ) < 2 ) continue;

            // Split at letter↔digit boundaries
            if ( preg_match( '/[a-z]\d|\d[a-z]/i', $token ) ) {
                $spaced = preg_replace( '/([a-z])(\d)/i', '$1 $2', $token );
                $spaced = preg_replace( '/(\d)([a-z])/i', '$1 $2', $spaced );
                if ( $spaced !== $token ) {
                    $variants[] = $spaced;
                }
            }

            // Join spaced codes: "b 10" → "b10"
            if ( preg_match( '/^([a-z]+)\s+(\d+)$/i', $token, $m ) ) {
                $joined = $m[1] . $m[2];
                $variants[] = $joined;
            }
            if ( preg_match( '/^(\d+)\s+([a-z]+)$/i', $token, $m ) ) {
                $joined = $m[1] . $m[2];
                $variants[] = $joined;
            }
        }

        return array_values( array_unique( $variants ) );
    }

    /**
     * Remove diacritics / accents from text.
     * Uses ICU Transliterator when available, falls back to mapping.
     */
    public static function remove_diacritics( string $text ): string {
        if ( function_exists( 'transliterator_transliterate' ) ) {
            $result = transliterator_transliterate(
                'Any-Latin; Latin-ASCII',
                $text
            );
            if ( $result !== false ) return $result;
        }

        if ( self::$diacritics_map === null ) {
            self::$diacritics_map = [
                // Polish
                'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n',
                'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
                // German
                'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
                // French
                'à' => 'a', 'â' => 'a', 'ç' => 'c', 'è' => 'e', 'é' => 'e',
                'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o',
                'ù' => 'u', 'û' => 'u', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae',
                // Spanish/Portuguese
                'á' => 'a', 'í' => 'i', 'ú' => 'u', 'ñ' => 'n', 'ã' => 'a', 'õ' => 'o',
                // Czech/Slovak
                'č' => 'c', 'ď' => 'd', 'ě' => 'e', 'ň' => 'n', 'ř' => 'r',
                'š' => 's', 'ť' => 't', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z',
                'ľ' => 'l', 'ĺ' => 'l', 'ŕ' => 'r',
                // Romanian
                'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ț' => 't',
                // Turkish
                'ğ' => 'g', 'ı' => 'i', 'ş' => 's',
                // Scandinavian
                'å' => 'a', 'ø' => 'o',
                // Cyrillic → Latin
                'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'yo',
                'ж'=>'zh','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m',
                'н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u',
                'ф'=>'f','х'=>'kh','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'shch',
                'ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya',
                'і'=>'i','ї'=>'yi','є'=>'ye','ґ'=>'g',
            ];
        }

        return strtr( $text, self::$diacritics_map );
    }

    /**
     * Remove stop words from token array.
     * Filterable via 'sellai_stop_words' hook.
     */
    public static function remove_stop_words( array $tokens, string $lang = '' ): array {
        static $cache = [];
        $cache_key = $lang ?: '_all';

        if ( ! isset( $cache[ $cache_key ] ) ) {
            $cache[ $cache_key ] = array_flip( self::get_stop_words( $lang ) );
        }

        $stop_flip = $cache[ $cache_key ];
        return array_values( array_filter( $tokens, fn( $t ) => ! isset( $stop_flip[ $t ] ) ) );
    }

    /**
     * Get stop words for a language.
     * Only removes words that NEVER carry product meaning.
     */
    private static function get_stop_words( string $lang ): array {
        $common = [
            // Universal short words
            'i', 'w', 'z', 'a', 'o', 'u',
            // Currency symbols and codes
            'zł', 'zl', 'pln', 'eur', 'usd', 'gbp', 'czk', 'kč', 'kc',
        ];

        $per_lang = [
            'pl' => [
                'na', 'do', 'od', 'po', 'za', 'ze', 'to', 'ten', 'ta', 'te',
                'jak', 'ale', 'lub', 'czy', 'nie', 'jest', 'sa', 'sie', 'mi',
                'mam', 'dla', 'ich', 'co', 'tak', 'juz', 'jeszcze', 'bardzo',
                'moze', 'chce', 'tylko', 'tez', 'przy', 'nad', 'pod', 'przed',
            ],
            'en' => [
                'an', 'the', 'is', 'are', 'was', 'were', 'be', 'been', 'it',
                'its', 'of', 'in', 'on', 'at', 'to', 'for', 'by', 'and', 'or',
                'but', 'not', 'no', 'so', 'if', 'as', 'this', 'that', 'with',
                'from', 'my', 'me', 'we', 'you', 'he', 'she', 'they', 'them',
                'what', 'which', 'who', 'how', 'when', 'where', 'just', 'also',
            ],
            'de' => [
                'der', 'die', 'das', 'ein', 'eine', 'und', 'ist', 'im', 'zu',
                'den', 'dem', 'es', 'ich', 'auf', 'fur', 'mit', 'von', 'nicht',
                'sich', 'auch', 'noch', 'wie', 'nur', 'dann', 'schon',
            ],
            'fr' => [
                'le', 'la', 'les', 'un', 'une', 'des', 'et', 'est', 'en',
                'au', 'du', 'de', 'ce', 'il', 'elle', 'nous', 'vous', 'pas',
                'que', 'qui', 'ne', 'se', 'sur', 'pour', 'par', 'avec', 'dans',
            ],
            'es' => [
                'el', 'los', 'las', 'un', 'una', 'es', 'en', 'por', 'con',
                'del', 'al', 'que', 'se', 'su', 'nos', 'yo', 'pero', 'como',
            ],
            'it' => [
                'il', 'lo', 'la', 'le', 'gli', 'un', 'uno', 'una', 'e', 'ed',
                'in', 'di', 'da', 'su', 'per', 'con', 'tra', 'fra', 'che',
                'si', 'non', 'mi', 'ti', 'ci', 'vi', 'se', 'ma', 'anche',
                'del', 'della', 'dei', 'delle', 'dal', 'al', 'nei', 'nelle',
            ],
            'nl' => [
                'de', 'het', 'een', 'en', 'van', 'in', 'is', 'op', 'aan',
                'met', 'voor', 'te', 'dat', 'er', 'niet', 'ook', 'hij', 'ze',
                'we', 'als', 'maar', 'dan', 'nog', 'wel', 'dit', 'die', 'naar',
                'om', 'bij', 'uit', 'door', 'over', 'ben', 'zijn', 'was', 'worden',
            ],
            'pt' => [
                'o', 'a', 'os', 'as', 'um', 'uma', 'uns', 'umas', 'e', 'ou',
                'em', 'de', 'do', 'da', 'dos', 'das', 'por', 'para', 'com',
                'que', 'se', 'no', 'na', 'nos', 'nas', 'ao', 'aos', 'mas',
                'não', 'mais', 'já', 'como', 'isso', 'este', 'esse', 'aquele',
            ],
            'sv' => [
                'en', 'ett', 'och', 'i', 'på', 'av', 'är', 'till', 'för',
                'med', 'det', 'den', 'de', 'som', 'inte', 'om', 'men', 'vi',
                'du', 'han', 'hon', 'från', 'vid', 'var', 'eller', 'att', 'sig',
                'kan', 'har', 'hade', 'ska', 'bli', 'det', 'när', 'här', 'där',
            ],
        ];

        $words = $common;
        if ( $lang && isset( $per_lang[ $lang ] ) ) {
            $words = array_merge( $words, $per_lang[ $lang ] );
        } else {
            // Include all if language unknown
            foreach ( $per_lang as $lw ) {
                $words = array_merge( $words, $lw );
            }
        }

        return apply_filters( 'sellai_stop_words', array_unique( $words ), $lang );
    }

    /**
     * Multi-strategy stemming.
     *
     * Strategy 1: Language-specific suffix stripping (longest match)
     * Strategy 2: Common suffix folding (plural → singular patterns)
     * Strategy 3: Multi-length root generation (4, 5, 6 chars) as fallback
     *
     * Returns BOTH originals AND stems. Min stem length: 3 chars.
     */
    public static function stem_tokens( array $tokens, string $lang = '' ): array {
        $result = [];

        foreach ( $tokens as $token ) {
            $result[] = $token; // Always keep original
            $len = mb_strlen( $token );

            // Skip short tokens and alphanumeric codes
            if ( $len < 4 || preg_match( '/\d/', $token ) ) continue;

            // Strategy 1: Suffix stripping
            $stem = self::strip_suffix( $token, $lang );
            if ( $stem && $stem !== $token && mb_strlen( $stem ) >= 3 ) {
                $result[] = $stem;
            }

            // Strategy 2: Plural folding patterns (language-specific)
            $plural_stems = self::fold_plurals( $token, $lang );
            foreach ( $plural_stems as $ps ) {
                if ( mb_strlen( $ps ) >= 3 ) {
                    $result[] = $ps;
                }
            }

            // Strategy 3: Multi-length roots (fallback for unknown forms)
            // Only generate if suffix stripping produced nothing
            if ( ! $stem || $stem === $token ) {
                if ( $len >= 5 ) $result[] = mb_substr( $token, 0, $len - 1 );
                if ( $len >= 6 ) $result[] = mb_substr( $token, 0, $len - 2 );
            }
        }

        return array_values( array_unique( $result ) );
    }

    /**
     * Strip the longest matching suffix from a token.
     */
    private static function strip_suffix( string $token, string $lang ): ?string {
        $suffixes = self::get_stem_suffixes( $lang );

        foreach ( $suffixes as $suffix ) {
            $slen = mb_strlen( $suffix );
            $remaining = mb_strlen( $token ) - $slen;
            if ( $remaining < 3 ) continue;

            if ( mb_substr( $token, -$slen ) === $suffix ) {
                return mb_substr( $token, 0, -$slen );
            }
        }

        return null;
    }

    /**
     * Fold common plural patterns to singular forms.
     * Returns array of possible singular forms.
     */
    private static function fold_plurals( string $token, string $lang ): array {
        $results = [];
        $len = mb_strlen( $token );

        // Polish plural patterns
        if ( $lang === 'pl' || $lang === '' ) {
            $patterns = [
                // -ki → -ka (puszki → puszka)
                [ 'ki', 'ka' ],
                // -ek → -ka (puszek → puszka) — genitive plural
                [ 'ek', 'ka' ],
                // -ków → -k (wyłączników → wyłącznik... but too aggressive)
                // -ów → remove (kontaktów → kontakt)
                [ 'ow', '' ],
                // -ce → -ka (puszce → puszka) — locative
                [ 'ce', 'ka' ],
                // -ach → remove (puszkach → puszka is complex)
                // -ami → remove (puszkami → puszk)
                // -nic → -nica (rozdzielnic → rozdzielnica)
                [ 'nic', 'nica' ],
                // -nie → -nica (rozdzielnie → rozdzielnica)
                [ 'nie', 'nica' ],
                // -nie → -nia (rozdzielnie → rozdzielnia)
                [ 'nie', 'nia' ],
                // -y → -a (lampy → lampa)
                [ 'y', 'a' ],
                // -ów → remove (kablów → kabl → kabel... too complex, skip)
                // -owe → -owy (podtynkowe → podtynkowy)
                [ 'owe', 'owy' ],
                // -ych → -y (elektrycznych → elektryczny)
                [ 'ych', 'ny' ],
                // -nych → -ny (elektrycznych → elektryczny)
                [ 'nych', 'ny' ],
            ];

            foreach ( $patterns as [ $ending, $replacement ] ) {
                $elen = mb_strlen( $ending );
                if ( $len > $elen + 2 && mb_substr( $token, -$elen ) === $ending ) {
                    $base = mb_substr( $token, 0, -$elen ) . $replacement;
                    if ( mb_strlen( $base ) >= 3 ) {
                        $results[] = $base;
                    }
                }
            }
        }

        // English plural patterns
        if ( $lang === 'en' || $lang === '' ) {
            if ( $len > 4 && mb_substr( $token, -3 ) === 'ies' ) {
                $results[] = mb_substr( $token, 0, -3 ) . 'y'; // batteries → battery
            } elseif ( $len > 3 && mb_substr( $token, -2 ) === 'es' ) {
                $results[] = mb_substr( $token, 0, -2 ); // boxes → box
                $results[] = mb_substr( $token, 0, -1 ); // cables → cable (actually -s, but catch "es" first)
            } elseif ( $len > 3 && mb_substr( $token, -1 ) === 's' && mb_substr( $token, -2 ) !== 'ss' ) {
                $results[] = mb_substr( $token, 0, -1 ); // switches → switch (after -es handled)
            }
        }

        // German plural patterns
        if ( $lang === 'de' || $lang === '' ) {
            if ( $len > 3 && mb_substr( $token, -1 ) === 'n' ) {
                $results[] = mb_substr( $token, 0, -1 ); // Lampen → Lampe
            }
            if ( $len > 3 && mb_substr( $token, -2 ) === 'en' ) {
                $results[] = mb_substr( $token, 0, -2 ); // Schaltern → Schalter... but also Schalten → Schalt
            }
        }

        return $results;
    }

    /**
     * Get stem suffixes sorted longest first.
     */
    private static function get_stem_suffixes( string $lang ): array {
        static $cache = [];
        if ( isset( $cache[ $lang ] ) ) return $cache[ $lang ];

        $suffixes = [
            // Polish inflection endings
            'owego', 'owej', 'owym', 'owych', 'owym',
            'iego', 'iej', 'iemu', 'iego',
            'kami', 'ami', 'ach', 'owi', 'iem',
            'ow', 'om', 'em', 'ie', 'ce', 'ej',
            'ek', 'ki', 'ka', 'ke', 'ku', 'ko',
            'ym', 'im', 'ny', 'na', 'ne',
            'y', 'i', 'e', 'a', 'u',
            // English derivational
            'ness', 'ment', 'tion', 'sion', 'able', 'ible', 'ical',
            'ally', 'ling', 'ious', 'eous',
            'ing', 'ous', 'ful', 'ive', 'ity', 'ual',
            'ly', 'er', 'ed', 'es', 'en',
            's',
            // German
            'ung', 'heit', 'keit', 'lich', 'isch', 'ieren',
            'ern', 'eln', 'bar',
            'en', 'er', 'es', 'em', 'e',
            // French
            'tion', 'ment', 'ique', 'isme', 'iste', 'ence', 'ance',
            'eur', 'eux', 'ent', 'ant',
            'er', 'es', 'ez', 'e',
            // Spanish
            'cion', 'idad', 'mente', 'ismo', 'ista',
            'ando', 'endo', 'ador',
            'ar', 'er', 'ir', 'es', 'os', 'as',
        ];

        usort( $suffixes, fn( $a, $b ) => mb_strlen( $b ) - mb_strlen( $a ) );
        $suffixes = array_values( array_unique( $suffixes ) );

        $cache[ $lang ] = apply_filters( 'sellai_stem_suffixes', $suffixes, $lang );
        return $cache[ $lang ];
    }

    /**
     * Generate character n-grams (trigrams) for fuzzy matching.
     * Used to find products even with typos or unusual word forms.
     */
    public static function generate_ngrams( array $tokens, int $n = 3 ): array {
        $ngrams = [];
        foreach ( $tokens as $token ) {
            $len = mb_strlen( $token );
            if ( $len < $n ) continue;
            // Skip short common tokens
            if ( $len <= 3 ) continue;

            for ( $i = 0; $i <= $len - $n; $i++ ) {
                $ngrams[] = mb_substr( $token, $i, $n );
            }
        }
        return array_values( array_unique( $ngrams ) );
    }

    /**
     * Detect language from text using character/word heuristics.
     */
    public static function detect_language( string $text ): string {
        $lower = mb_strtolower( $text );

        // Cyrillic
        if ( preg_match( '/[а-яёіїєґ]/u', $lower ) ) {
            return preg_match( '/[іїєґ]/u', $lower ) ? 'uk' : 'ru';
        }

        // Character-based detection (most reliable)
        $char_langs = [
            '/[ąćęłńśźż]/u'        => 'pl',
            '/[äöüß]/u'            => 'de',
            '/[àâçèéêëîïôùûÿœæ]/u' => 'fr',
            '/[ñ¿¡]/u'             => 'es',
            '/[čďěňřšťůžý]/u'     => 'cs',
            '/[ãõáéíóúâêôç]/u'    => 'pt',
            '/[åæø]/u'             => 'sv',
        ];
        foreach ( $char_langs as $pattern => $code ) {
            if ( preg_match( $pattern, $lower ) ) return $code;
        }

        // Word-based heuristics for pure ASCII text
        $word_langs = [
            'pl' => [ 'szukam', 'pokaz', 'macie', 'potrzebuje', 'chce', 'prosze', 'gdzie', 'ktory' ],
            'de' => [ 'suche', 'zeig', 'haben', 'brauche', 'mochte', 'gibt', 'bitte', 'welche' ],
            'fr' => [ 'cherche', 'montrez', 'avez', 'besoin', 'voudrais', 'trouver' ],
            'es' => [ 'busco', 'necesito', 'quiero', 'tienen', 'tienes', 'donde' ],
            'it' => [ 'cerco', 'mostrate', 'avete', 'bisogno', 'vorrei', 'trovare', 'quanto', 'cosa' ],
            'pt' => [ 'procuro', 'preciso', 'quero', 'tem', 'onde', 'quanto', 'mostrar', 'produto' ],
            'sv' => [ 'soker', 'visar', 'behover', 'vill', 'finns', 'var', 'produkt', 'kostar' ],
            'nl' => [ 'zoek', 'hebben', 'nodig', 'wil', 'waar', 'hoeveel', 'product', 'toon' ],
        ];
        foreach ( $word_langs as $code => $words ) {
            foreach ( $words as $w ) {
                if ( mb_strpos( $lower, $w ) !== false ) return $code;
            }
        }

        // Try to detect from WordPress locale
        $locale = get_locale();
        if ( $locale ) {
            $lang_code = substr( $locale, 0, 2 );
            if ( in_array( $lang_code, [ 'pl', 'de', 'fr', 'es', 'it', 'pt', 'cs', 'sk', 'nl', 'sv' ], true ) ) {
                return $lang_code;
            }
        }

        return 'en';
    }

    /**
     * Compute similarity between two strings using character n-grams.
     * Returns 0.0 (no match) to 1.0 (identical).
     * Used for fuzzy matching in ranking.
     */
    public static function ngram_similarity( string $a, string $b, int $n = 3 ): float {
        $a = mb_strtolower( $a );
        $b = mb_strtolower( $b );

        if ( $a === $b ) return 1.0;
        if ( mb_strlen( $a ) < $n || mb_strlen( $b ) < $n ) return 0.0;

        $ngrams_a = [];
        for ( $i = 0; $i <= mb_strlen( $a ) - $n; $i++ ) {
            $ngrams_a[] = mb_substr( $a, $i, $n );
        }
        $ngrams_b = [];
        for ( $i = 0; $i <= mb_strlen( $b ) - $n; $i++ ) {
            $ngrams_b[] = mb_substr( $b, $i, $n );
        }

        $intersection = count( array_intersect( $ngrams_a, $ngrams_b ) );
        $union = count( array_unique( array_merge( $ngrams_a, $ngrams_b ) ) );

        return $union > 0 ? $intersection / $union : 0.0;
    }
}
