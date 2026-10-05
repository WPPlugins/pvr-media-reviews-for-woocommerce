<?php
defined( 'ABSPATH' ) || exit;

/**
 * Builds and prints the front-end CSS variable overrides configured on the
 * Design settings tab, and pins the color scheme via a body class.
 */
class PVREV_Frontend_Styles {

    public static function init() {
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'print_css_vars' ], 20 );
        add_filter( 'body_class', [ __CLASS__, 'add_scheme_class' ] );
    }

    /**
     * Attach the inline :root variable block right after the plugin stylesheet.
     *
     * @return void
     */
    public static function print_css_vars() {
        if ( ! wp_style_is( 'pvr-frontend', 'enqueued' ) ) {
            return;
        }

        $css = self::build_css();

        if ( '' !== $css ) {
            wp_add_inline_style( 'pvr-frontend', $css );
        }
    }

    /**
     * Pin the configured color scheme on <body> so the CSS dark palette
     * blocks can target it (auto = no class here; JS detects the site theme
     * at runtime and pins pvr-scheme-dark only when the site itself is dark).
     *
     * @param array $classes Body classes.
     * @return array
     */
    public static function add_scheme_class( $classes ) {
        $scheme = self::get_scheme();

        if ( 'dark' === $scheme ) {
            $classes[] = 'pvr-scheme-dark';
        } elseif ( 'light' === $scheme ) {
            $classes[] = 'pvr-scheme-light';
        }

        return $classes;
    }

    /**
     * Configured color scheme: auto|light|dark.
     *
     * @return string
     */
    public static function get_scheme() {
        $scheme = sanitize_key( (string) get_option( 'pvr_front_scheme', 'auto' ) );

        return in_array( $scheme, [ 'auto', 'light', 'dark' ], true ) ? $scheme : 'auto';
    }

    /**
     * Assemble the inline :root block. Empty option values mean "not
     * customized" — the stylesheet defaults stay in effect. The accent-driven
     * gradients are recomputed from the accent color so the whole palette
     * follows the brand.
     *
     * @return string
     */
    public static function build_css() {
        $values = self::get_var_values();

        if ( empty( $values ) ) {
            return '';
        }

        $lines = [];
        foreach ( $values as $name => $value ) {
            $lines[] = sprintf( '  %s: %s;', $name, $value );
        }

        return ":root {\n" . implode( "\n", $lines ) . "\n}";
    }

    /**
     * Map stored options to CSS variables. Returns only non-empty values.
     *
     * @return array<string, string>
     */
    public static function get_var_values() {
        $color_map = [
            '--pvr-accent-color'     => 'pvr_front_accent',
            '--pvr-star-color'       => 'pvr_front_star',
            '--pvr-card-bg'          => 'pvr_front_card_bg',
            '--pvr-card-bg-soft'     => 'pvr_front_card_bg_soft',
            '--pvr-surface-color'    => 'pvr_front_surface',
            '--pvr-text-color'       => 'pvr_front_text',
            '--pvr-muted-color'      => 'pvr_front_text_muted',
            '--pvr-border-color'     => 'pvr_front_border',
            '--pvr-text-link'        => 'pvr_front_link',
        ];

        $values = [];
        foreach ( $color_map as $var => $option ) {
            $color = self::get_color_option( $option );
            if ( '' !== $color ) {
                $values[ $var ] = $color;
            }
        }

        $accent = $values['--pvr-accent-color'] ?? '';
        if ( '' !== $accent && '' === ( $values['--pvr-accent-color-dark'] ?? '' ) ) {
            $values['--pvr-accent-color-dark'] = self::darken_hex( $accent, 0.18 );
            $values['--pvr-gradient-accent']   = sprintf(
                'linear-gradient(135deg, %s, %s)',
                $accent,
                self::lighten_hex( $accent, 0.25 )
            );
            $values['--pvr-gradient-soft']     = sprintf(
                'linear-gradient(135deg, %s, %s)',
                self::hex_to_rgba( $accent, 0.08 ),
                self::hex_to_rgba( self::lighten_hex( $accent, 0.3 ), 0.08 )
            );
        }

        $radius = absint( get_option( 'pvr_front_radius', 12 ) );
        if ( $radius > 0 && $radius !== 12 ) {
            $values['--pvr-radius'] = $radius . 'px';
        }

        /**
         * Filter the front-end CSS variable overrides printed on :root.
         *
         * @param array<string, string> $values Variable name => value.
         */
        return (array) apply_filters( 'pvrev_frontend_css_vars', $values );
    }

    /**
     * Read a sanitized color option ('' when not customized).
     *
     * @param string $option Option name.
     * @return string
     */
    public static function get_color_option( $option ) {
        $value = strtolower( trim( (string) get_option( $option, '' ) ) );

        if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $value ) ) {
            return self::normalize_hex( $value );
        }

        return '';
    }

    /**
     * Expand #abc to #aabbcc for arithmetic helpers.
     *
     * @param string $hex Color value.
     * @return string
     */
    private static function normalize_hex( $hex ) {
        if ( 4 === strlen( $hex ) ) {
            return '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
        }

        return $hex;
    }

    /**
     * Blend a hex color towards white. $amount 0..1.
     *
     * @param string $hex    Color value.
     * @param float  $amount Amount.
     * @return string
     */
    private static function lighten_hex( $hex, $amount ) {
        return self::mix_hex( $hex, '#ffffff', $amount );
    }

    /**
     * Blend a hex color towards black. $amount 0..1.
     *
     * @param string $hex    Color value.
     * @param float  $amount Amount.
     * @return string
     */
    private static function darken_hex( $hex, $amount ) {
        return self::mix_hex( $hex, '#000000', $amount );
    }

    /**
     * Linear blend of two hex colors.
     *
     * @param string $hex    Base color.
     * @param string $target Target color.
     * @param float  $amount Blend amount 0..1.
     * @return string
     */
    private static function mix_hex( $hex, $target, $amount ) {
        $base   = self::hex_to_rgb( $hex );
        $target = self::hex_to_rgb( $target );

        if ( null === $base || null === $target ) {
            return $hex;
        }

        $out = '#';
        for ( $i = 0; $i < 3; $i++ ) {
            $out .= sprintf( '%02x', (int) round( $base[ $i ] + ( $target[ $i ] - $base[ $i ] ) * $amount ) );
        }

        return $out;
    }

    /**
     * Hex to [r, g, b] or null.
     *
     * @param string $hex Color value.
     * @return array|null
     */
    private static function hex_to_rgb( $hex ) {
        $hex = self::normalize_hex( $hex );

        if ( ! preg_match( '/^#([0-9a-f]{6})$/', $hex, $m ) ) {
            return null;
        }

        return [
            (int) hexdec( substr( $m[1], 0, 2 ) ),
            (int) hexdec( substr( $m[1], 2, 2 ) ),
            (int) hexdec( substr( $m[1], 4, 2 ) ),
        ];
    }

    /**
     * Hex to rgba() string.
     *
     * @param string $hex   Color value.
     * @param float  $alpha Alpha 0..1.
     * @return string
     */
    private static function hex_to_rgba( $hex, $alpha ) {
        $rgb = self::hex_to_rgb( $hex );

        if ( null === $rgb ) {
            return $hex;
        }

        return sprintf( 'rgba(%d, %d, %d, %s)', $rgb[0], $rgb[1], $rgb[2], round( $alpha, 3 ) );
    }
}
