<?php
/**
 * One settings row, rendered as in Sell.AI Services (label, field, one help
 * line under it). Shared by the Settings tabs.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'sellai_settings_row' ) ) {
    /**
     * @param array  $opts  Current settings.
     * @param string $key   Option key.
     * @param string $type  bool | text | textarea | int | float | select | email | url | color | model.
     * @param string $label Label.
     * @param string $help  Help text (for bool: the checkbox label).
     * @param array  $args  choices (select), min / max / step (numbers), rows (textarea), placeholder, value, id.
     */
    function sellai_settings_row( array $opts, string $key, string $type, string $label, string $help = '', array $args = [] ): void {
        $id    = $args['id'] ?? 'sellai_' . $key;
        $name  = 'sellai_settings[' . $key . ']';
        $value = array_key_exists( 'value', $args ) ? $args['value'] : ( $opts[ $key ] ?? '' );
        $ph    = isset( $args['placeholder'] ) ? ' placeholder="' . esc_attr( (string) $args['placeholder'] ) . '"' : '';
        echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
        switch ( $type ) {
            case 'bool':
                printf(
                    '<input type="hidden" name="%1$s" value="0"><label><input type="checkbox" id="%2$s" name="%1$s" value="1" %3$s> %4$s</label>',
                    esc_attr( $name ), esc_attr( $id ), checked( (int) $value, 1, false ), esc_html( $help )
                );
                $help = '';
                break;
            case 'textarea':
                printf( '<textarea id="%1$s" name="%2$s" rows="%3$d" class="large-text"%5$s>%4$s</textarea>', esc_attr( $id ), esc_attr( $name ), (int) ( $args['rows'] ?? 4 ), esc_textarea( (string) $value ), $ph ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ph escaped above.
                break;
            case 'int':
            case 'float':
                printf(
                    '<input type="number" id="%1$s" name="%2$s" value="%3$s" class="small-text" min="%4$s" max="%5$s" step="%6$s">',
                    esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ),
                    esc_attr( (string) ( $args['min'] ?? 0 ) ), esc_attr( (string) ( $args['max'] ?? 1000000 ) ),
                    esc_attr( (string) ( $args['step'] ?? ( 'float' === $type ? '0.1' : '1' ) ) )
                );
                break;
            case 'select':
                echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
                foreach ( (array) ( $args['choices'] ?? [] ) as $v => $l ) {
                    echo '<option value="' . esc_attr( (string) $v ) . '" ' . selected( (string) $value, (string) $v, false ) . '>' . esc_html( (string) $l ) . '</option>';
                }
                echo '</select>';
                break;
            case 'email':
            case 'url':
                printf( '<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="regular-text"%5$s>', esc_attr( $type ), esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), $ph ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ph escaped above.
                break;
            case 'color':
                printf( '<input type="text" id="%1$s" name="%2$s" value="%3$s" class="sellai-color-field" data-default-color="#7c3aed">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
                break;
            case 'model':
                echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text" list="' . esc_attr( $id ) . '-list">';
                echo '<datalist id="' . esc_attr( $id ) . '-list">';
                foreach ( (array) ( $args['choices'] ?? [] ) as $v => $l ) {
                    echo '<option value="' . esc_attr( (string) $v ) . '">' . esc_html( (string) $l ) . '</option>';
                }
                echo '</datalist>';
                break;
            default:
                printf( '<input type="text" id="%1$s" name="%2$s" value="%3$s" class="regular-text"%4$s>', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), $ph ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ph escaped above.
        }
        if ( '' !== $help ) {
            echo '<p class="description">' . esc_html( $help ) . '</p>';
        }
        echo '</td></tr>';
    }
}
