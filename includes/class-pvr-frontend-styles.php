<?php
defined( 'ABSPATH' ) || exit;

/**
 * Builds and prints the front-end CSS variable overrides configured on the
 * Design settings tab, and pins the color scheme via a body class.
 */
class PVREV_Frontend_Styles {

    /**
     * Reference base font size (px) the whole module type scale is derived from.
     */
    const FONT_BASE = 14;

    public static function init() {
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'print_css_vars' ], 20 );
        add_filter( 'body_class', [ __CLASS__, 'add_scheme_class' ] );
        add_action( 'wp_head', [ __CLASS__, 'print_custom_css' ], 20 );
        add_action( 'wp_footer', [ __CLASS__, 'print_custom_js' ], 20 );
    }

    /**
     * Print the custom CSS from the Design tab in the front-end <head>.
     *
     * The code is written by a shop manager in the admin, so it is printed
     * as-is — escaping it would break the CSS.
     *
     * @return void
     */
    public static function print_custom_css() {
        $css = trim( (string) get_option( 'pvr_custom_css', '' ) );

        if ( '' === $css ) {
            return;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Admin-provided CSS, printed verbatim.
        echo "<style id=\"pvr-custom-css\">\n" . $css . "\n</style>\n";
    }

    /**
     * Print the custom JS from the Design tab in the front-end footer.
     *
     * The code is written by a shop manager in the admin, so it is printed
     * as-is — escaping it would break the script.
     *
     * @return void
     */
    public static function print_custom_js() {
        $js = trim( (string) get_option( 'pvr_custom_js', '' ) );

        if ( '' === $js ) {
            return;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Admin-provided JS, printed verbatim.
        echo "<script id=\"pvr-custom-js\">\n" . $js . "\n</script>\n";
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
     * Active front-end style preset.
     *
     * branded  — the plugin look (default)
     * adaptive — the module inherits the active theme (no own backgrounds,
     *            no own font sizes, theme-relative spacing)
     * flat     — adaptive + zero radii, tighter spacing, text-style buttons
     *
     * @return string
     */
    public static function get_preset() {
        return self::sanitize_preset( get_option( 'pvr_front_style_preset', 'branded' ) );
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

        $classes[] = 'pvr-preset-' . self::get_preset();
        $classes[] = 'pvr-card-hover-' . self::get_card_hover();
        $classes[] = 'pvr-theme-buttons-' . ( 'yes' === get_option( 'pvr_front_theme_buttons', 'no' ) ? 'on' : 'off' );

        return $classes;
    }

    /**
     * Active card hover effect (none|lift|shadow).
     *
     * @return string
     */
    public static function get_card_hover() {
        $hover = sanitize_key( (string) get_option( 'pvr_front_card_hover', 'none' ) );

        return in_array( $hover, [ 'none', 'lift', 'shadow' ], true ) ? $hover : 'none';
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
    public static function build_css( array $overrides = [] ) {
        $values = self::get_var_values( $overrides );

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
     * @param array<string, mixed> $overrides Option overrides (Design preview).
     * @return array<string, string>
     */
    public static function get_var_values( array $overrides = [] ) {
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
            $color = array_key_exists( $option, $overrides )
                ? self::sanitize_color( $overrides[ $option ] )
                : self::get_color_option( $option );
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

        $radius = self::get_int_option( 'pvr_front_radius', 12, $overrides );
        // 0 is a valid value (square corners), so only the default is skipped.
        if ( 12 !== $radius ) {
            $values['--pvr-radius'] = $radius . 'px';
        }

        // --- Button corner radius ---------------------------------------------
        // The option is empty until the store owner switches the "custom
        // radius" toggle on: an empty value keeps every button on its own
        // plugin default, a number overrides all of them at once.
        $btn_radius = self::get_radius_option( 'pvr_front_btn_radius', $overrides );
        if ( null !== $btn_radius ) {
            $values['--pvr-btn-corner'] = $btn_radius . 'px';
        }

        // --- Input field radius -----------------------------------------------
        // 16 px is the plugin default, so only a different value is printed.
        $input_radius = self::get_radius_option( 'pvr_front_input_radius', $overrides );
        if ( null !== $input_radius && 16 !== $input_radius ) {
            $values['--pvr-input-radius'] = $input_radius . 'px';
        }

        // --- Layout sizes -----------------------------------------------------
        $avatar = self::get_int_option( 'pvr_front_avatar_size', 70, $overrides );
        if ( $avatar > 0 && 70 !== $avatar ) {
            $values['--pvr-avatar-size'] = $avatar . 'px';
        }

        $star = self::get_int_option( 'pvr_front_star_size', 14, $overrides );
        if ( $star > 0 && 14 !== $star ) {
            $values['--pvr-star-size'] = $star . 'px';
        }

        $thumb = self::get_int_option( 'pvr_front_thumb_width', 120, $overrides );
        if ( $thumb > 0 && 120 !== $thumb ) {
            $values['--pvr-thumb-w'] = $thumb . 'px';
        }

        $width = self::get_int_option( 'pvr_front_content_width', 0, $overrides );
        if ( $width > 0 ) {
            $values['--pvr-content-width'] = $width . 'px';
        }

        // --- Spacing density --------------------------------------------------
        $spacing = self::get_int_option( 'pvr_front_spacing', 100, $overrides );
        if ( $spacing > 0 && 100 !== $spacing ) {
            $values['--pvr-space-scale'] = round( $spacing / 100, 2 );
        }

        // --- Card shadow ------------------------------------------------------
        $shadow = self::get_string_option( 'pvr_front_card_shadow', 'yes', $overrides );
        if ( 'no' === $shadow ) {
            $values['--pvr-card-shadow'] = 'none';
        }

        // --- Accent button style ----------------------------------------------
        $button_style = self::get_string_option( 'pvr_front_button_style', 'gradient', $overrides );
        foreach ( self::get_button_style_values( $button_style ) as $var => $value ) {
            $values[ $var ] = $value;
        }

        // --- Review separator -------------------------------------------------
        $separator = self::get_string_option( 'pvr_front_separator', 'line', $overrides );
        foreach ( self::get_separator_values( $separator ) as $var => $value ) {
            $values[ $var ] = $value;
        }

        // --- Dark palette -----------------------------------------------------
        $dark_map = [
            '--pvr-dark-card-bg'  => 'pvr_front_dark_surface',
            '--pvr-dark-text'     => 'pvr_front_dark_text',
            '--pvr-dark-border'   => 'pvr_front_dark_border',
        ];
        foreach ( $dark_map as $var => $option ) {
            $color = array_key_exists( $option, $overrides )
                ? self::sanitize_color( $overrides[ $option ] )
                : self::get_color_option( $option );
            if ( '' !== $color ) {
                $values[ $var ] = $color;
            }
        }

        /**
         * Filter the front-end CSS variable overrides printed on :root.
         *
         * @param array<string, string> $values Variable name => value.
         */
        $values = (array) apply_filters( 'pvrev_frontend_css_vars', $values );

        $preset = isset( $overrides['pvr_front_style_preset'] )
            ? self::sanitize_preset( $overrides['pvr_front_style_preset'] )
            : self::get_preset();
        $base = isset( $overrides['pvr_front_font_size'] )
            ? max( 12, min( 20, (int) $overrides['pvr_front_font_size'] ) )
            : self::get_base_font_size();

        // Preset first, then the font scale derived from the chosen base size,
        // then the custom colors from the Design tab (they always win).
        return array_merge(
            self::get_preset_values_for( $preset ),
            self::get_font_scale_values( $preset, $base ),
            $values
        );
    }

    /**
     * Read an integer option with a default (option overrides win).
     *
     * @param string               $option    Option name.
     * @param int                  $default   Default value.
     * @param array<string, mixed> $overrides Option overrides.
     * @return int
     */
    public static function get_int_option( string $option, int $default, array $overrides = [] ): int {
        if ( array_key_exists( $option, $overrides ) ) {
            $raw = $overrides[ $option ];
        } else {
            $raw = get_option( $option, null );
        }

        // An unset option falls back to the default; a stored 0 is a real
        // value (square corners) and must survive.
        if ( null === $raw || false === $raw || '' === $raw ) {
            return $default;
        }

        return absint( $raw );
    }

    /**
     * Read a radius option: null when it is not customized, the clamped
     * pixel value otherwise (0 is valid — square corners).
     *
     * @param string               $option    Option name.
     * @param array<string, mixed> $overrides Option overrides.
     * @return int|null
     */
    public static function get_radius_option( string $option, array $overrides = [] ): ?int {
        if ( array_key_exists( $option, $overrides ) ) {
            $raw = $overrides[ $option ];
        } else {
            $raw = get_option( $option, null );
        }

        if ( null === $raw || false === $raw || '' === $raw ) {
            return null;
        }

        return max( 0, min( 40, absint( $raw ) ) );
    }

    /**
     * Read a string option with a default (option overrides win).
     *
     * @param string               $option    Option name.
     * @param string               $default   Default value.
     * @param array<string, mixed> $overrides Option overrides.
     * @return string
     */
    public static function get_string_option( string $option, string $default, array $overrides = [] ): string {
        $value = array_key_exists( $option, $overrides )
            ? (string) $overrides[ $option ]
            : (string) get_option( $option, $default );

        return '' === $value ? $default : $value;
    }

    /**
     * CSS variables of the accent button style.
     *
     * @param string $style Style id (gradient|solid|outline|text).
     * @return array<string, string>
     */
    public static function get_button_style_values( string $style ): array {
        switch ( $style ) {
            case 'solid':
                return [
                    '--pvr-btn-accent-bg'     => 'var(--pvr-accent-color)',
                    '--pvr-btn-accent-color'  => '#ffffff',
                    '--pvr-btn-accent-border' => 'transparent',
                ];
            case 'outline':
                return [
                    '--pvr-btn-accent-bg'     => 'transparent',
                    '--pvr-btn-accent-color'  => 'var(--pvr-accent-color)',
                    '--pvr-btn-accent-border' => 'var(--pvr-accent-color)',
                ];
            case 'text':
                return [
                    '--pvr-btn-accent-bg'     => 'transparent',
                    '--pvr-btn-accent-color'  => 'var(--pvr-accent-color)',
                    '--pvr-btn-accent-border' => 'transparent',
                ];
            case 'gradient':
            default:
                return [
                    '--pvr-btn-accent-bg'     => 'var(--pvr-gradient-accent)',
                    '--pvr-btn-accent-color'  => '#ffffff',
                    '--pvr-btn-accent-border' => 'transparent',
                ];
        }
    }

    /**
     * CSS variables of the review separator style.
     *
     * @param string $style Style id (none|line|accent).
     * @return array<string, string>
     */
    public static function get_separator_values( string $style ): array {
        switch ( $style ) {
            case 'none':
                return [ '--pvr-card-separator' => '0' ];
            case 'accent':
                return [ '--pvr-card-separator' => 'var(--pvr-card-accent-line)' ];
            case 'line':
            default:
                return [ '--pvr-card-separator' => '1px solid var(--pvr-border-color)' ];
        }
    }

    /**
     * Sanitize a style preset id.
     *
     * @param mixed $preset Preset id.
     * @return string
     */
    public static function sanitize_preset( $preset ) {
        $preset = sanitize_key( (string) $preset );

        return in_array( $preset, [ 'branded', 'adaptive', 'flat', 'minimal' ], true ) ? $preset : 'branded';
    }

    /**
     * Sanitize a hex color ('' when invalid).
     *
     * @param mixed $color Color value.
     * @return string
     */
    public static function sanitize_color( $color ) {
        $color = strtolower( trim( (string) $color ) );

        return preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $color ) ? $color : '';
    }

    /**
     * Base font size (px) the whole module type scale is derived from.
     *
     * @return int
     */
    public static function get_base_font_size() {
        $size = (int) get_option( 'pvr_front_font_size', self::FONT_BASE );

        return max( 12, min( 20, $size ) );
    }

    /**
     * Type scale ratios relative to the reference base font size.
     *
     * @return array<string, float>
     */
    public static function get_font_ratios() {
        return [
            '--pvr-content-font-size'    => 14 / 14,
            '--pvr-title-font-size'      => 15 / 14,
            '--pvr-meta-font-size'       => 13 / 14,
            '--pvr-small-font-size'      => 12 / 14,
            '--pvr-tiny-font-size'       => 11 / 14,
            '--pvr-lead-font-size'       => 16 / 14,
            '--pvr-subheading-font-size' => 18 / 14,
            '--pvr-display-font-size'    => 20 / 14,
            '--pvr-heading-font-size'    => 22 / 14,
        ];
    }

    /**
     * CSS variable values of the type scale derived from the chosen base size.
     *
     * Branded preset: the scale is built in pixels from the base size.
     * Theme-relative presets (adaptive / flat): the theme-relative scale is
     * zoomed by the same factor, so the slider scales the whole module.
     *
     * @param string|null $preset Preset id; null = the active preset.
     * @param int|null    $base   Base font size in px; null = the saved one.
     * @return array<string, string>
     */
    public static function get_font_scale_values( $preset = null, $base = null ) {
        $preset = null === $preset ? self::get_preset() : (string) $preset;
        $base   = null === $base ? self::get_base_font_size() : (int) $base;
        $base   = max( 12, min( 20, $base ) );
        $zoom   = $base / self::FONT_BASE;

        if ( 'branded' === $preset || 'minimal' === $preset ) {
            if ( self::FONT_BASE === $base ) {
                return [];
            }

            $values = [ '--pvr-font-size' => $base . 'px' ];

            foreach ( self::get_font_ratios() as $var => $ratio ) {
                $values[ $var ] = round( $base * $ratio, 2 ) . 'px';
            }

            return $values;
        }

        if ( 1.0 === (float) $zoom ) {
            return [];
        }

        $values = [];

        foreach ( self::get_preset_values_for( $preset ) as $var => $value ) {
            if ( false !== strpos( $var, 'font-size' ) ) {
                $values[ $var ] = 'calc(' . $value . ' * ' . round( $zoom, 4 ) . ')';
            }
        }

        return $values;
    }

    /**
     * CSS variable values of the active style preset.
     *
     * The preset values are printed on :root together with the custom
     * colors, so the dark palette (declared on <body>) keeps priority over
     * both and the custom colors keep priority over the preset.
     *
     * @return array<string, string>
     */
    public static function get_preset_values() {
        return self::get_preset_values_for( self::get_preset() );
    }

    /**
     * CSS variable values of a given style preset.
     *
     * branded  — the plugin look (no overrides at all)
     * adaptive — the module inherits the active theme
     * flat     — adaptive + zero radii, tighter spacing, text-style buttons
     * minimal  — the branded type scale without own surfaces and shadows
     *
     * @param string $preset Preset id (branded|adaptive|flat|minimal).
     * @return array<string, string>
     */
    public static function get_preset_values_for( $preset ) {
        if ( 'branded' === $preset ) {
            return [];
        }

        $values = [
            // Typography follows the theme, but stays bounded: many themes
            // blow the content font up to ~22px, which would inflate the whole
            // module. The clamp keeps the theme scale within ±10% of the root
            // font size instead of copying it one-to-one.
            '--pvr-font-size'             => 'clamp(0.9rem, 1em, 1.05rem)',
            '--pvr-content-font-size'     => '1em',
            '--pvr-heading-font-size'     => '1.4em',
            '--pvr-title-font-size'       => '1.05em',
            '--pvr-meta-font-size'        => '.92em',
            '--pvr-small-font-size'       => '.85em',
            '--pvr-tiny-font-size'        => '.78em',
            '--pvr-lead-font-size'        => '1.1em',
            '--pvr-subheading-font-size'  => '1.2em',
            '--pvr-display-font-size'     => '1.35em',
            '--pvr-line-height'           => 'inherit',
            '--pvr-content-line-height'   => 'inherit',

            // Spacing follows the theme font size and the density slider.
            '--pvr-space-1'               => 'calc(.28em * var(--pvr-space-scale))',
            '--pvr-space-2'               => 'calc(.55em * var(--pvr-space-scale))',
            '--pvr-space-3'               => 'calc(.85em * var(--pvr-space-scale))',
            '--pvr-space-4'               => 'calc(1.1em * var(--pvr-space-scale))',
            '--pvr-space-5'               => 'calc(1.4em * var(--pvr-space-scale))',
            '--pvr-space-6'               => 'calc(1.7em * var(--pvr-space-scale))',

            // Buttons: no own background, no own font, theme-relative padding.
            '--pvr-btn-font-size'         => '1em',
            '--pvr-btn-padding-y'         => '.35em',
            '--pvr-btn-padding-x'         => '.9em',
            '--pvr-btn-cta-padding-y'     => '.4em',
            '--pvr-btn-cta-padding-x'     => '1.1em',
            '--pvr-btn-bg'                => 'transparent',
            '--pvr-btn-color'             => 'inherit',
            '--pvr-btn-border-color'      => 'currentColor',
            '--pvr-btn-accent-bg'         => 'transparent',
            '--pvr-btn-accent-color'      => 'inherit',
            '--pvr-btn-accent-border'     => 'currentColor',

            // Surfaces: the theme background shows through.
            '--pvr-card-bg'               => 'transparent',
            '--pvr-card-bg-soft'          => 'transparent',
            '--pvr-surface-color'         => 'transparent',
            '--pvr-card-shadow'           => 'none',
            '--pvr-card-border'           => '0',
            '--pvr-card-accent-line'      => 'none',
            '--pvr-card-padding'          => '0',
            '--pvr-surface-border'        => '0',
            '--pvr-surface-padding'       => '0',
            '--pvr-text-color'            => 'inherit',
            '--pvr-modal-text'            => '#111827',
            '--pvr-muted-color'           => 'color-mix(in srgb, currentColor 72%, transparent)',
            '--pvr-border-color'          => 'color-mix(in srgb, currentColor 18%, transparent)',
            '--pvr-chip-bg'               => 'transparent',
            '--pvr-info-bg'               => 'transparent',
            '--pvr-info-border'           => 'color-mix(in srgb, currentColor 18%, transparent)',
            '--pvr-success-bg'            => 'transparent',
            '--pvr-error-bg'              => 'transparent',
            '--pvr-card-separator'        => '1px solid color-mix(in srgb, currentColor 14%, transparent)',
            '--pvr-track-bg'              => 'color-mix(in srgb, currentColor 10%, transparent)',
        ];

        if ( 'flat' === $preset ) {
            $values['--pvr-card-radius']    = '0';
            $values['--pvr-surface-radius'] = '0';
            $values['--pvr-btn-radius']     = '0';
            $values['--pvr-btn-border-color']   = 'transparent';
            $values['--pvr-btn-accent-border']  = 'transparent';
            $values['--pvr-space-1']        = 'calc(.2em * var(--pvr-space-scale))';
            $values['--pvr-space-2']        = 'calc(.4em * var(--pvr-space-scale))';
            $values['--pvr-space-3']        = 'calc(.6em * var(--pvr-space-scale))';
            $values['--pvr-space-4']        = 'calc(.8em * var(--pvr-space-scale))';
            $values['--pvr-space-5']        = 'calc(1em * var(--pvr-space-scale))';
            $values['--pvr-space-6']        = 'calc(1.2em * var(--pvr-space-scale))';
        }

        if ( 'minimal' === $preset ) {
            // No own surfaces and no shadows, but the branded type scale and
            // the branded spacing stay in place.
            foreach ( [
                '--pvr-font-size',
                '--pvr-content-font-size',
                '--pvr-heading-font-size',
                '--pvr-title-font-size',
                '--pvr-meta-font-size',
                '--pvr-small-font-size',
                '--pvr-tiny-font-size',
                '--pvr-lead-font-size',
                '--pvr-subheading-font-size',
                '--pvr-display-font-size',
                '--pvr-line-height',
                '--pvr-content-line-height',
                '--pvr-space-1',
                '--pvr-space-2',
                '--pvr-space-3',
                '--pvr-space-4',
                '--pvr-space-5',
                '--pvr-space-6',
            ] as $var ) {
                unset( $values[ $var ] );
            }

            // Outlined accent buttons keep the brand color.
            $values['--pvr-btn-accent-bg']     = 'transparent';
            $values['--pvr-btn-accent-color']  = 'var(--pvr-accent-color)';
            $values['--pvr-btn-accent-border'] = 'var(--pvr-accent-color)';
        }

        /**
         * Filter the CSS variable values of the active style preset.
         *
         * @param array<string, string> $values Variable name => value.
         * @param string                 $preset Preset id (branded|adaptive|flat).
         */
        return (array) apply_filters( 'pvrev_frontend_preset_css_vars', $values, $preset );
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
