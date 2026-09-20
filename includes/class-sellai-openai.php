<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SellAI_OpenAI {

    const API_ENDPOINT = 'https://api.openai.com/v1/chat/completions';

    /**
     * Standard (non-streaming) chat. Returns full reply at once.
     */
    public static function chat( array $messages, string $system = '' ): array {
        $api_key = SellAI_Options::get( 'openai_api_key' );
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
            self::sse_error( 'OpenAI API key is not configured.' );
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
        $curl_error   = '';

        // SSE streaming requires CURLOPT_WRITEFUNCTION which WP HTTP API does not expose
        // directly. We route through wp_remote_post() and customise the underlying cURL
        // handle via the 'http_api_curl' filter so we stay within the WordPress HTTP layer.
        $write_cb = function( $curl, $chunk ) use ( &$accumulated, &$line_buf, &$usage_tokens ) {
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
            self::sse_error( $err );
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
        // System prompt can be 8000+ chars. Dynamically trim history to stay
        // within a safe token budget (GPT-5: 128k+ context).
        // Reserve 80k chars for system prompt + response, leaving 304k for history.
        $system_chars        = mb_strlen( $system );
        $history_chars_limit = max( 20000, 304000 - $system_chars );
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
        // Always keep at least the last user message
        if ( empty( $trimmed_messages ) && ! empty( $messages ) ) {
            $trimmed_messages = [ end( $messages ) ];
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

    public static function test_connection(): bool|WP_Error {
        $result = self::chat(
            [ [ 'role' => 'user', 'content' => 'Reply with the single word: OK' ] ],
            'You are a test assistant.'
        );
        if ( $result['error'] ) {
            return new WP_Error( 'openai_error', $result['error'] );
        }
        return true;
    }
}
