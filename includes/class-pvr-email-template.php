<?php
/**
 * PVREV_Email_Template class
 *
 * Shared HTML email wrapper providing consistent header/footer across all PVR emails.
 * Matches the style of the Pro reminder emails (gradient header, white body, styled footer).
 */

defined( 'ABSPATH' ) || exit;

class PVREV_Email_Template {

    /**
     * Wrap email content in the shared header/footer template.
     *
     * @param string $heading  Email heading text (displayed in body).
     * @param string $content  HTML content to render inside the body.
     * @param string $subject  Page title / email subject for <title> tag.
     * @return string Full HTML email.
     */
    public static function wrap( string $heading, string $content, string $subject = '' ): string {
        if ( '' === $subject ) {
            $subject = $heading;
        }

        $logo_html    = self::get_logo_html();
        $store_name   = self::get_store_name();
        $contact_line = self::get_footer_contact();
        $accent       = self::get_accent_gradient();
        $body_heading = '' !== $heading
            ? '<h1 style="margin: 0 0 16px; font-size: 22px; font-weight: 700; color: #1c1c1e; line-height: 1.3; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;">' . esc_html( $heading ) . '</h1>'
            : '';

        $html = '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>' . esc_html( $subject ) . '</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f3f4f6; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #f3f4f6;">
	<tr>
		<td align="center" style="padding: 32px 16px;">
			<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" style="max-width: 600px; width: 100%;">

				<!-- Header -->
				<tr>
					<td style="background: ' . esc_attr( $accent ) . '; border-radius: 16px 16px 0 0; padding: 5px 32px; text-align: center;">
						' . $logo_html . '
					</td>
				</tr>

				<!-- Body -->
				<tr>
					<td style="background-color: #ffffff; padding: 32px;">
						' . $body_heading . '
						' . $content . '
					</td>
				</tr>

				<!-- Footer -->
				<tr>
					<td style="background-color: #f9fafb; border-radius: 0 0 16px 16px; padding: 24px 32px; text-align: center; border-top: 1px solid #e5e7eb;">
						<p style="margin: 0 0 8px; font-size: 13px; font-weight: 600; color: #374151; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;">' . esc_html( $store_name ) . '</p>
						' . ( $contact_line ? '<p style="margin: 0; font-size: 12px; color: #6b7280; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;">' . $contact_line . '</p>' : '' ) . '
					</td>
				</tr>

			</table>
		</td>
	</tr>
</table>
</body>
</html>';

        return $html;
    }

    /**
     * Get the logo HTML for email header.
     *
     * Resolution order:
     * 1. Custom logo from pvr_reminders_email_logo option (Pro)
     * 2. WordPress custom logo from theme
     * 3. Store name as styled text
     *
     * @return string HTML for the logo or store name.
     */
    public static function get_logo_html(): string {
        $store_name = self::get_store_name();
        $accent_text = self::get_accent_text();

        $custom = get_option( 'pvr_email_logo', '' );
        if ( empty( $custom ) ) {
            $custom = get_option( 'pvr_reminders_email_logo', '' );
        }
        if ( ! empty( $custom ) ) {
            return '<img src="' . esc_url( $custom ) . '" alt="' . esc_attr( $store_name ) . '" style="max-height: 80px; display: block; margin: 0 auto;">';
        }

        $logo_id = get_theme_mod( 'custom_logo' );
        if ( $logo_id ) {
            $url = wp_get_attachment_image_url( $logo_id, 'medium' );
            if ( $url ) {
                return '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $store_name ) . '" style="max-height: 80px; display: block; margin: 0 auto;">';
            }
        }

        return '<span style="font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; font-size: 20px; font-weight: 700; color: ' . esc_attr( $accent_text ) . '; letter-spacing: -0.3px;">' . esc_html( $store_name ) . '</span>';
    }

    /**
     * Get the store name for emails.
     *
     * Falls back to pvr_reminders_email_store_name (Pro), then site name.
     *
     * @return string
     */
    public static function get_store_name(): string {
        $custom = get_option( 'pvr_email_store_name', '' );
        if ( empty( $custom ) ) {
            $custom = get_option( 'pvr_reminders_email_store_name', '' );
        }
        if ( ! empty( $custom ) ) {
            return $custom;
        }
        return get_bloginfo( 'name' );
    }

    /**
     * Get the footer contact line HTML.
     *
     * @return string HTML contact line or empty string.
     */
    public static function get_footer_contact(): string {
        $phone  = self::get_store_phone();
        $email  = self::get_store_email();
        $parts  = [];

        if ( $phone ) {
            $parts[] = '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '" style="color: #6b7280; text-decoration: none;">' . esc_html( $phone ) . '</a>';
        }
        if ( $email ) {
            $parts[] = '<a href="mailto:' . esc_attr( $email ) . '" style="color: #6b7280; text-decoration: none;">' . esc_html( $email ) . '</a>';
        }

        return $parts ? implode( '&nbsp;&nbsp;|&nbsp;&nbsp;', $parts ) : '';
    }

    /**
     * Get the store phone for emails.
     *
     * @return string
     */
    public static function get_store_phone(): string {
        $custom = get_option( 'pvr_email_store_phone', '' );
        if ( empty( $custom ) ) {
            $custom = get_option( 'pvr_reminders_email_store_phone', '' );
        }
        if ( ! empty( $custom ) ) {
            return $custom;
        }
        return (string) get_option( 'woocommerce_store_phone', '' );
    }

    /**
     * Get the store email for emails.
     *
     * @return string
     */
    public static function get_store_email(): string {
        $custom = get_option( 'pvr_email_store_email', '' );
        if ( empty( $custom ) ) {
            $custom = get_option( 'pvr_reminders_email_store_email', '' );
        }
        if ( ! empty( $custom ) ) {
            return $custom;
        }
        return (string) get_option( 'woocommerce_store_email', get_option( 'admin_email', '' ) );
    }

    /**
     * Get the accent gradient used for the email header and buttons.
     *
     * Reads the two accent colors from the Emails & Notifications tab;
     * falls back to the default purple gradient when unset or invalid.
     *
     * @return string CSS background value.
     */
    public static function get_accent_gradient(): string {
        $from = self::sanitize_hex( (string) get_option( 'pvr_email_accent_from', '' ), '#667eea' );
        $to   = self::sanitize_hex( (string) get_option( 'pvr_email_accent_to', '' ), '#764ba2' );

        return 'linear-gradient(135deg, ' . $from . ' 0%, ' . $to . ' 100%)';
    }

    /**
     * Sanitize a hex color, falling back to the default when invalid.
     *
     * @param string $value    Raw color value.
     * @param string $fallback Default color.
     * @return string Valid hex color.
     */
    private static function sanitize_hex( string $value, string $fallback ): string {
        $value = strtolower( trim( $value ) );
        if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $value ) ) {
            return $value;
        }
        return $fallback;
    }

    /**
     * Get the primary (start) accent color.
     *
     * Used for single-color accents on light backgrounds (links, labels,
     * dashed borders) where a gradient would not render well.
     *
     * @return string Valid hex color.
     */
    public static function get_accent_from(): string {
        return self::sanitize_hex( (string) get_option( 'pvr_email_accent_from', '' ), '#667eea' );
    }

    /**
     * Get the text color used on top of the accent gradient.
     *
     * Read from the Emails & Notifications tab; falls back to white
     * when unset or invalid.
     *
     * @return string Valid hex color.
     */
    public static function get_accent_text(): string {
        return self::sanitize_hex( (string) get_option( 'pvr_email_accent_text', '' ), '#ffffff' );
    }

    /**
     * Convert a hex color to an rgba() CSS value.
     *
     * @param string $hex   Hex color (3 or 6 digits).
     * @param float  $alpha Opacity between 0 and 1.
     * @return string rgba() value, or the original hex when invalid.
     */
    public static function hex_to_rgba( string $hex, float $alpha ): string {
        $hex = ltrim( strtolower( trim( $hex ) ), '#' );

        if ( preg_match( '/^([0-9a-f]{3})$/', $hex ) ) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if ( ! preg_match( '/^([0-9a-f]{6})$/', $hex ) ) {
            return '#' . $hex;
        }

        $r = hexdec( substr( $hex, 0, 2 ) );
        $g = hexdec( substr( $hex, 2, 2 ) );
        $b = hexdec( substr( $hex, 4, 2 ) );
        $alpha = max( 0.0, min( 1.0, $alpha ) );

        return 'rgba(' . $r . ', ' . $g . ', ' . $b . ', ' . round( $alpha, 2 ) . ')';
    }

    /**
     * Normalize a hex color to 6 lowercase digits (no leading "#").
     *
     * @param string $hex Raw color value.
     * @return string 6-digit hex body, or an empty string when invalid.
     */
    private static function normalize_hex_body( string $hex ): string {
        $hex = ltrim( strtolower( trim( $hex ) ), '#' );

        if ( preg_match( '/^([0-9a-f]{3})$/', $hex ) ) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if ( ! preg_match( '/^([0-9a-f]{6})$/', $hex ) ) {
            return '';
        }

        return $hex;
    }

    /**
     * Relative luminance of a hex color (WCAG 2.1 definition).
     *
     * @param string $hex Hex color (3 or 6 digits, with or without "#").
     * @return float Luminance between 0 (black) and 1 (white); 0 when invalid.
     */
    public static function hex_luminance( string $hex ): float {
        $hex = self::normalize_hex_body( $hex );
        if ( $hex === '' ) {
            return 0.0;
        }

        $channel = static function ( int $value ): float {
            $c = $value / 255.0;
            return $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
        };

        return 0.2126 * $channel( (int) hexdec( substr( $hex, 0, 2 ) ) )
             + 0.7152 * $channel( (int) hexdec( substr( $hex, 2, 2 ) ) )
             + 0.0722 * $channel( (int) hexdec( substr( $hex, 4, 2 ) ) );
    }

    /**
     * WCAG contrast ratio between two hex colors.
     *
     * @param string $hex_a First color.
     * @param string $hex_b Second color.
     * @return float Ratio (1.0 = identical); 1.0 when a color is invalid.
     */
    public static function contrast_ratio( string $hex_a, string $hex_b ): float {
        $la = self::hex_luminance( $hex_a );
        $lb = self::hex_luminance( $hex_b );

        if ( $la === 0.0 && $lb === 0.0 && self::normalize_hex_body( $hex_a ) === '' ) {
            return 1.0;
        }

        $lighter = max( $la, $lb );
        $darker  = min( $la, $lb );

        return ( $lighter + 0.05 ) / ( $darker + 0.05 );
    }

    /**
     * Darken a hex color by mixing it toward black.
     *
     * @param string $hex    Hex color (3 or 6 digits).
     * @param float  $amount Mixing amount between 0 (unchanged) and 1 (black).
     * @return string Valid 6-digit hex color.
     */
    public static function darken_hex( string $hex, float $amount ): string {
        $hex = self::normalize_hex_body( $hex );
        if ( $hex === '' ) {
            return '#000000';
        }

        $amount = max( 0.0, min( 1.0, $amount ) );

        $r = (int) round( hexdec( substr( $hex, 0, 2 ) ) * ( 1.0 - $amount ) );
        $g = (int) round( hexdec( substr( $hex, 2, 2 ) ) * ( 1.0 - $amount ) );
        $b = (int) round( hexdec( substr( $hex, 4, 2 ) ) * ( 1.0 - $amount ) );

        return sprintf( '#%02x%02x%02x', $r, $g, $b );
    }

    /**
     * Get the accent color adjusted for use as text on a light surface.
     *
     * Light accent colors (pastels) are unreadable when rendered as text
     * on white backgrounds. This returns the accent unchanged when it
     * already meets the contrast ratio, otherwise a progressively
     * darkened variant until the ratio is met.
     *
     * @param string $background Surface the text sits on (hex).
     * @param float  $min_ratio  Minimum WCAG contrast ratio (3.0 = large bold text).
     * @return string Valid hex color.
     */
    public static function get_accent_on_light( string $background = '#ffffff', float $min_ratio = 3.0 ): string {
        $accent = self::get_accent_from();

        if ( self::contrast_ratio( $accent, $background ) >= $min_ratio ) {
            return $accent;
        }

        foreach ( [ 0.25, 0.45, 0.6, 0.75, 0.85 ] as $amount ) {
            $candidate = self::darken_hex( $accent, $amount );
            if ( self::contrast_ratio( $candidate, $background ) >= $min_ratio ) {
                return $candidate;
            }
        }

        return '#4b5563';
    }

    /**
     * Build a styled paragraph for use inside email body.
     *
     * @param string $text      The text content.
     * @param array  $overrides Optional style overrides.
     * @return string HTML paragraph.
     */
    public static function p( string $text, array $overrides = [] ): string {
        $font   = $overrides['font']   ?? 'font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;';
        $size   = $overrides['size']   ?? 'font-size: 15px;';
        $color  = $overrides['color']  ?? 'color: #4b5563;';
        $margin = $overrides['margin'] ?? 'margin: 0 0 16px;';
        $lh     = $overrides['lh']     ?? 'line-height: 1.6;';

        return '<p style="' . $margin . ' ' . $size . ' ' . $lh . ' ' . $color . ' ' . $font . '">' . $text . '</p>';
    }

    /**
     * Build a styled link button for use inside email body.
     *
     * @param string $url   The link URL.
     * @param string $label The button text.
     * @return string HTML link button.
     */
    public static function button( string $url, string $label ): string {
        return '<p style="margin: 24px 0 0;">
			<a href="' . esc_url( $url ) . '" style="display: inline-block; background: ' . self::get_accent_gradient() . '; color: ' . self::get_accent_text() . '; text-decoration: none; font-size: 14px; font-weight: 600; padding: 12px 28px; border-radius: 8px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;">' . esc_html( $label ) . '</a>
		</p>';
    }
}
