<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_OpenAI {

    const API_ENDPOINT = 'https://api.openai.com/v1/chat/completions';

    /** Max characters of conversation history sent with each request. */
    const HISTORY_CHAR_BUDGET = 40000;

    /** Option holding the last API error, shown to admins on the plugin screens. */
    const LAST_ERROR_OPTION = 'sellai_last_api_error';

    /**
     * Standard (non-streaming) chat. Returns full reply at once.
     *
     * @param string $api_key Optional key to use instead of the saved one (connection test).
     */
    public static function chat( array $messages, string $system = '', string $api_key = '' ): array {
        $api_key = $api_key !== '' ? $api_key : SellAI_Options::get( 'openai_api_key' );
        if ( empty( $api_key ) ) {
            return [ 'content' => '', 'tokens' => 0, 'error' => 'OpenAI API key is not configured.' ];
        }

        $body = wp_json_encode( self::build_payload( $messages, $system, false ) );

        $response = wp_remote_post( self::API_ENDPOINT, [
            'timeout' => 45,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body' => $body,
        ] );

        if ( is_wp_error( $response ) ) {
            return [ 'content' => '', 'tokens' => 0, 'error' => $response->get_error_message() ];
        }

        $status = wp_remote_retrieve_response_code( $response );
        $data   = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $status !== 200 ) {
            $msg = $data['error']['message'] ?? 'Unknown API error (HTTP ' . $status . ')';
            return [ 'content' => '', 'tokens' => 0, 'error' => $msg ];
        }

        $content = $data['choices'][0]['message']['content'] ?? '';
        $tokens  = $data['usage']['total_tokens'] ?? 0;

        return [ 'content' => $content, 'tokens' => $tokens, 'error' => null ];
    }

    /**
     * Streaming chat — outputs SSE chunks directly to the browser.
     * Caller MUST set Content-Type: text/event-stream before calling this.
     * Returns the full accumulated content + token estimate for logging.
     */
    public static function chat_stream( array $messages, string $system = '' ): array {
        $api_key = SellAI_Options::get( 'openai_api_key' );
        if ( empty( $api_key ) ) {
            self::log_api_error( 'OpenAI API key is not configured.' );
            self::sse_error( SellAI_I18n::get( 'error_generic' ) );
            return [ 'content' => '', 'tokens' => 0, 'error' => 'No API key.' ];
        }

        // Disable any output buffering so chunks reach the browser immediately
        while ( ob_get_level() > 0 ) {
            ob_end_flush();
        }

        $payload      = self::build_payload( $messages, $system, true );
        $accumulated  = '';
        $line_buf     = '';
        $usage_tokens = 0;
        $error_body   = '';

        // SSE streaming requires CURLOPT_WRITEFUNCTION which WP HTTP API does not expose
        // directly. We route through wp_remote_post() and customise the underlying cURL
        // handle via the 'http_api_curl' filter so we stay within the WordPress HTTP layer.
        $write_cb = function( $curl, $chunk ) use ( &$accumulated, &$line_buf, &$usage_tokens, &$error_body ) {
            // Non-200 responses carry a JSON error body, not SSE — keep it for logging
            // and never forward it to the visitor.
            if ( (int) curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ) !== 200 ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo
                if ( strlen( $error_body ) < 8192 ) {
                    $error_body .= $chunk;
                }
                return strlen( $chunk );
            }

            $line_buf .= $chunk;
            $lines     = explode( "\n", $line_buf );
            $line_buf  = array_pop( $lines );

            foreach ( $lines as $line ) {
                $line = trim( $line );
                if ( $line === '' || $line === 'data: [DONE]' ) continue;
                if ( strpos( $line, 'data: ' ) !== 0 ) continue;

                $obj = json_decode( substr( $line, 6 ), true );
                if ( ! is_array( $obj ) ) continue;

                if ( isset( $obj['usage']['total_tokens'] ) ) {
                    $usage_tokens = (int) $obj['usage']['total_tokens'];
                }

                $delta = $obj['choices'][0]['delta']['content'] ?? null;
                if ( $delta === null ) continue;

                $accumulated .= $delta;
                echo 'data: ' . wp_json_encode( [ 'text' => $delta ] ) . "\n\n";
                flush();
            }
            return strlen( $chunk );
        };

        $curl_setup = function( $handle ) use ( $write_cb ) {
            curl_setopt( $handle, CURLOPT_RETURNTRANSFER, false ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
            curl_setopt( $handle, CURLOPT_WRITEFUNCTION, $write_cb ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
        };
        add_action( 'http_api_curl', $curl_setup );

        $response = wp_remote_post( self::API_ENDPOINT, [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
                'Accept'        => 'text/event-stream',
            ],
            'body'    => wp_json_encode( $payload ),
            'timeout' => 90,
        ] );

        remove_action( 'http_api_curl', $curl_setup );

        if ( is_wp_error( $response ) ) {
            $err = $response->get_error_message();
            self::log_api_error( $err );
            self::sse_error( SellAI_I18n::get( 'error_generic' ) );
            return [ 'content' => '', 'tokens' => 0, 'error' => $err ];
        }

        $status = (int) wp_remote_retrieve_response_code( $response );
        if ( $status !== 200 ) {
            $data = json_decode( $error_body, true );
            $err  = $data['error']['message'] ?? 'Unknown API error (HTTP ' . $status . ')';
            self::log_api_error( $err, $status );
            self::sse_error( SellAI_I18n::get( 'error_generic' ) );
            return [ 'content' => '', 'tokens' => 0, 'error' => $err ];
        }

        // Use accurate token count from API if available; fall back to char estimate
        $tokens = $usage_tokens ?: (int) ( mb_strlen( $accumulated ) / 4 );

        return [ 'content' => $accumulated, 'tokens' => $tokens, 'error' => null ];
    }

    private static function sse_error( string $msg ) {
        echo 'data: ' . wp_json_encode( [ 'error' => $msg ] ) . "\n\n";
        if ( ob_get_level() ) ob_flush();
        flush();
    }

    /**
     * Record an API failure for the shop admin (shown on the plugin's admin screens).
     * Visitors only ever receive a generic message.
     */
    public static function log_api_error( string $message, int $status = 0 ): void {
        update_option( self::LAST_ERROR_OPTION, [
            'message' => mb_substr( sanitize_text_field( $message ), 0, 500 ),
            'status'  => $status,
            'time'    => time(),
        ], false );
    }

    /**
     * Retry wrapper for non-streaming chat.
     * Retries on 429 (rate limit) and 5xx (server errors) with exponential backoff.
     * Never retries on 401 (bad key) or 400 (bad request).
     */
    public static function chat_with_retry( array $messages, string $system = '', int $max_retries = 2 ): array {
        $last_error = '';
        for ( $attempt = 0; $attempt <= $max_retries; $attempt++ ) {
            if ( $attempt > 0 ) {
                sleep( (int) pow( 2, $attempt ) ); // 2s after 1st fail, 4s after 2nd
            }
            $result = self::chat( $messages, $system );
            if ( ! $result['error'] ) {
                return $result;
            }
            $last_error = $result['error'];
            // Do not retry on authentication or bad request errors
            if ( strpos( $last_error, '401' ) !== false
              || strpos( $last_error, '400' ) !== false
              || strpos( $last_error, 'API key' ) !== false ) {
                break;
            }
        }
        return [ 'content' => '', 'tokens' => 0, 'error' => $last_error ];
    }

    /**
     * Whether a model is a GPT-5 / o-series "reasoning" model, which the Chat
     * Completions API treats differently from GPT-4-era models (no max_tokens,
     * no custom temperature).
     */
    private static function is_reasoning_model( string $model ): bool {
        return str_starts_with( $model, 'gpt-5' )
            || (bool) preg_match( '/^o[0-9]/', $model );
    }

    private static function build_payload( array $messages, string $system, bool $stream ): array {
        $model       = SellAI_Options::get( 'openai_model', 'gpt-5' );
        $max_tokens  = (int) SellAI_Options::get( 'max_tokens', 600 );
        $temperature = (float) SellAI_Options::get( 'temperature', 0.7 );

        // ── Context window management ──────────────────────────────────────────
        // Keep only the most recent messages that fit in HISTORY_CHAR_BUDGET so a
        // long conversation (or an oversized message) cannot inflate request cost.
        $history_chars_limit = self::HISTORY_CHAR_BUDGET;
        $history_chars_used  = 0;
        $trimmed_messages    = [];

        foreach ( array_reverse( $messages ) as $m ) {
            $content_str = is_array( $m['content'] )
                ? wp_json_encode( $m['content'] )
                : (string) $m['content'];
            $len = mb_strlen( $content_str );
            if ( $history_chars_used + $len > $history_chars_limit ) {
                break; // budget exhausted — drop older messages
            }
            $history_chars_used += $len;
            array_unshift( $trimmed_messages, $m );
        }
        // Always keep at least the last message — truncated to the budget if needed
        if ( empty( $trimmed_messages ) && ! empty( $messages ) ) {
            $last = end( $messages );
            if ( is_string( $last['content'] ) ) {
                $last['content'] = mb_substr( $last['content'], 0, $history_chars_limit );
            }
            $trimmed_messages = [ $last ];
        }

        $payload_messages = [];
        if ( $system ) {
            $payload_messages[] = [ 'role' => 'system', 'content' => $system ];
        }

        foreach ( $trimmed_messages as $m ) {
            $role    = sanitize_text_field( $m['role'] );
            $content = $m['content'];

            if ( is_array( $content ) ) {
                $safe_parts = [];
                foreach ( $content as $part ) {
                    if ( ! isset( $part['type'] ) ) continue;
                    if ( $part['type'] === 'text' ) {
                        $safe_parts[] = [ 'type' => 'text', 'text' => wp_strip_all_tags( $part['text'] ?? '' ) ];
                    } elseif ( $part['type'] === 'image_url' && isset( $part['image_url']['url'] ) ) {
                        $url = $part['image_url']['url'];
                        if ( str_starts_with( $url, 'data:image/' ) ) {
                            $safe_parts[] = [ 'type' => 'image_url', 'image_url' => [ 'url' => $url, 'detail' => $part['image_url']['detail'] ?? 'auto' ] ];
                        }
                    }
                }
                $payload_messages[] = [ 'role' => $role, 'content' => $safe_parts ];
            } else {
                $payload_messages[] = [ 'role' => $role, 'content' => wp_strip_all_tags( (string) $content ) ];
            }
        }

        $payload = [
            'model'    => $model,
            'messages' => $payload_messages,
        ];
        // GPT-5 / o-series ("reasoning") models use the Chat Completions API
        // differently: max_completion_tokens instead of max_tokens, they only
        // accept the default temperature, and take a reasoning_effort hint. For
        // a shopping chatbot we want minimal reasoning (fast, cheap, and it
        // keeps reasoning tokens from eating the answer budget).
        if ( self::is_reasoning_model( $model ) ) {
            $payload['max_completion_tokens'] = $max_tokens;
            $payload['reasoning_effort']      = 'minimal';
        } else {
            $payload['max_tokens']  = $max_tokens;
            $payload['temperature'] = $temperature;
        }
        if ( $stream ) {
            $payload['stream']         = true;
            $payload['stream_options'] = [ 'include_usage' => true ]; // accurate token count
        }
        return $payload;
    }

    /**
     * Simple single-prompt chat for lightweight AI tasks (e.g. query understanding).
     * Uses the explicitly provided model/max_tokens rather than plugin settings.
     *
     * @param  string $prompt     The user prompt.
     * @param  string $model      Model ID (default: gpt-5-mini).
     * @param  int    $max_tokens Max response tokens.
     * @return string Response content, or '' on error.
     */
    public static function chat_simple( string $prompt, string $model = 'gpt-5-mini', int $max_tokens = 150 ): string {
        $api_key = SellAI_Options::get( 'openai_api_key' );
        if ( empty( $api_key ) ) return '';

        $params = [
            'model'    => $model,
            'messages' => [ [ 'role' => 'user', 'content' => $prompt ] ],
        ];
        if ( self::is_reasoning_model( $model ) ) {
            $params['max_completion_tokens'] = $max_tokens;
            $params['reasoning_effort']      = 'minimal';
        } else {
            $params['max_tokens']  = $max_tokens;
            $params['temperature'] = 0.1;
        }
        $body = wp_json_encode( $params );

        $response = wp_remote_post( self::API_ENDPOINT, [
            'timeout' => 20,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body' => $body,
        ] );

        if ( is_wp_error( $response ) ) return '';
        if ( wp_remote_retrieve_response_code( $response ) !== 200 ) return '';

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        return $data['choices'][0]['message']['content'] ?? '';
    }

    /**
     * @param string $api_key Key to test; empty = the saved key.
     */
    public static function test_connection( string $api_key = '' ): bool|WP_Error {
        $result = self::chat(
            [ [ 'role' => 'user', 'content' => 'Reply with the single word: OK' ] ],
            'You are a test assistant.',
            $api_key
        );
        if ( $result['error'] ) {
            return new WP_Error( 'openai_error', $result['error'] );
        }
        return true;
    }
}
