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
					<td style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 16px 16px 0 0; padding: 28px 32px; text-align: center;">
						' . $logo_html . '
					</td>
				</tr>

				<!-- Body -->
				<tr>
					<td style="background-color: #ffffff; padding: 32px;">
						<h1 style="margin: 0 0 16px; font-size: 22px; font-weight: 700; color: #1c1c1e; line-height: 1.3; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;">' . esc_html( $heading ) . '</h1>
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

        $custom = get_option( 'pvr_email_logo', '' );
        if ( empty( $custom ) ) {
            $custom = get_option( 'pvr_reminders_email_logo', '' );
        }
        if ( ! empty( $custom ) ) {
            return '<img src="' . esc_url( $custom ) . '" alt="' . esc_attr( $store_name ) . '" style="max-height: 48px; display: block; margin: 0 auto;">';
        }

        $logo_id = get_theme_mod( 'custom_logo' );
        if ( $logo_id ) {
            $url = wp_get_attachment_image_url( $logo_id, 'medium' );
            if ( $url ) {
                return '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $store_name ) . '" style="max-height: 48px; display: block; margin: 0 auto;">';
            }
        }

        return '<span style="font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; font-size: 20px; font-weight: 700; color: #ffffff; letter-spacing: -0.3px;">' . esc_html( $store_name ) . '</span>';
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
			<a href="' . esc_url( $url ) . '" style="display: inline-block; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 600; padding: 12px 28px; border-radius: 8px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;">' . esc_html( $label ) . '</a>
		</p>';
    }
}
