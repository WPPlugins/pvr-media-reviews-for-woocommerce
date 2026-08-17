<?php
/**
 * PVREV_Pro_Updater class
 *
 * Handles upgrading from Free to Pro by downloading a bootstrap package
 * (license validation), then the full Pro files.
 *
 * @package PhotoVideoReviews
 */

defined( 'ABSPATH' ) || exit;

class PVREV_Pro_Updater {

	/**
	 * License server base URL.
	 */
	const SERVER_URL = 'https://admin.claz.site/api.php';

	/**
	 * Directory for temporary files during upgrade.
	 */
	const TEMP_DIR = 'pvr-upgrade';

	/**
	 * Maximum time in seconds for a single download.
	 */
	const DOWNLOAD_TIMEOUT = 60;

	/**
	 * Get the temporary directory path.
	 *
	 * @return string Full path to the temp directory.
	 */
	public static function get_temp_dir(): string {
		$upload_dir = wp_upload_dir();
		$dir = $upload_dir['basedir'] . '/' . self::TEMP_DIR;

		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		return $dir;
	}

	/**
	 * Check if the Pro version is already installed.
	 *
	 * @return bool True if pro/class-pvr-pro-loader.php exists.
	 */
	public static function is_pro_installed(): bool {
		return file_exists( PVREV_PLUGIN_DIR . 'pro/class-pvr-pro-loader.php' );
	}

	/**
	 * Check if the bootstrap (license module) is available.
	 *
	 * @return bool True if pro/license/class-protect.php exists.
	 */
	public static function is_bootstrap_available(): bool {
		return file_exists( PVREV_PLUGIN_DIR . 'pro/license/class-protect.php' );
	}

	/**
	 * Download class-protect.php directly from the license server.
	 *
	 * @param string $license_key The license key to validate.
	 * @return array{success: bool, error: string}
	 */
	public static function download_bootstrap( string $license_key ): array {
		$domain = wp_parse_url( home_url(), PHP_URL_HOST );
		$url    = add_query_arg( [
			'action'  => 'pvr_download_protect',
			'key'     => $license_key,
			'domain'  => $domain,
		], self::SERVER_URL );

		$response = wp_remote_get( $url, [
			'timeout'    => self::DOWNLOAD_TIMEOUT,
			'sslverify'  => true,
			'user-agent' => 'PVR-Pro-Updater/' . PVREV_VERSION,
		] );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'error' => $response->get_error_message() ];
		}

		$status = wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			$body = wp_remote_retrieve_body( $response );
			$json = json_decode( $body, true );
			$msg  = ( isset( $json['message'] ) && '' !== $json['message'] )
				? $json['message']
				/* translators: %d: HTTP status code */
				: sprintf( __( 'Server returned HTTP %d', 'pvr-media-reviews-for-woocommerce' ), $status );
			return [ 'success' => false, 'error' => $msg ];
		}

		$body = wp_remote_retrieve_body( $response );
		if ( strpos( $body, 'class Protect' ) === false ) {
			return [ 'success' => false, 'error' => __( 'Invalid license module received from server.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		$protect_dst = PVREV_PLUGIN_DIR . 'pro/license/class-protect.php';

		if ( ! file_exists( PVREV_PLUGIN_DIR . 'pro/' ) ) {
			wp_mkdir_p( PVREV_PLUGIN_DIR . 'pro/' );
		}
		if ( ! file_exists( PVREV_PLUGIN_DIR . 'pro/license/' ) ) {
			wp_mkdir_p( PVREV_PLUGIN_DIR . 'pro/license/' );
		}

		$written = file_put_contents( $protect_dst, $body );
		if ( false === $written ) {
			return [ 'success' => false, 'error' => __( 'Failed to save license module.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		return [ 'success' => true, 'error' => '' ];
	}

	/**
	 * Validate a license key using the bootstrap (Protect class).
	 *
	 * Downloads class-protect.php if not already present, then validates.
	 *
	 * @param string $license_key The license key to validate.
	 * @return array{success: bool, error: string, details: array}
	 */
	public static function validate_license( string $license_key ): array {
		if ( ! self::is_bootstrap_available() ) {
			$dl = self::download_bootstrap( $license_key );
			if ( ! $dl['success'] ) {
				return [ 'success' => false, 'error' => $dl['error'], 'details' => [] ];
			}
		}

		require_once PVREV_PLUGIN_DIR . 'pro/license/class-protect.php';

		if ( ! class_exists( 'Protect' ) ) {
			return [ 'success' => false, 'error' => __( 'License module failed to load.', 'pvr-media-reviews-for-woocommerce' ), 'details' => [] ];
		}

		update_option( Protect::OPTION_LOCAL_KEY, $license_key );
		update_option( Protect::OPTION_ACTIVATION_KEY, $license_key );

		$valid = Protect::force_refresh();

		if ( ! $valid ) {
			$p     = new Protect( false );
			$valid = $p->validate() === true;

			if ( ! $valid ) {
				$msg = is_object( $p->errors ) ? wp_strip_all_tags( (string) $p->errors ) : __( 'License is not valid for this domain.', 'pvr-media-reviews-for-woocommerce' );
				return [ 'success' => false, 'error' => $msg, 'details' => [] ];
			}
		}

		$details = Protect::get_status( false, true );

		return [ 'success' => true, 'error' => '', 'details' => $details ];
	}

	/**
	 * Download the full Pro package from the license server.
	 *
	 * @param string $license_key The validated license key.
	 * @return array{success: bool, error: string, path: string}
	 */
	public static function download_pro( string $license_key ): array {
		$domain = wp_parse_url( home_url(), PHP_URL_HOST );
		$url    = add_query_arg( [
			'action'  => 'pvr_download_pro',
			'key'     => $license_key,
			'domain'  => $domain,
		], self::SERVER_URL );

		$response = wp_remote_get( $url, [
			'timeout'    => self::DOWNLOAD_TIMEOUT * 2,
			'sslverify'  => true,
			'user-agent' => 'PVR-Pro-Updater/' . PVREV_VERSION,
		] );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'error' => $response->get_error_message(), 'path' => '' ];
		}

		$status = wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			$body = wp_remote_retrieve_body( $response );
			$json = json_decode( $body, true );
			$msg  = ( isset( $json['message'] ) && '' !== $json['message'] )
				? $json['message']
				/* translators: %d: HTTP status code */
				: sprintf( __( 'Server returned HTTP %d', 'pvr-media-reviews-for-woocommerce' ), $status );
			return [ 'success' => false, 'error' => $msg, 'path' => '' ];
		}

		$dir  = self::get_temp_dir();
		$zip_path = $dir . '/pro-package.zip';
		$written  = file_put_contents( $zip_path, wp_remote_retrieve_body( $response ) );

		if ( false === $written ) {
			return [ 'success' => false, 'error' => __( 'Failed to save Pro package.', 'pvr-media-reviews-for-woocommerce' ), 'path' => '' ];
		}

		$expected_hash = wp_remote_retrieve_header( $response, 'x-pvr-checksum' );
		if ( $expected_hash && hash_file( 'sha256', $zip_path ) !== $expected_hash ) {
			wp_delete_file( $zip_path );
			return [ 'success' => false, 'error' => __( 'Package checksum mismatch. Please try again.', 'pvr-media-reviews-for-woocommerce' ), 'path' => '' ];
		}

		return [ 'success' => true, 'error' => '', 'path' => $zip_path ];
	}

	/**
	 * Install the full Pro package by extracting it over the plugin directory.
	 *
	 * Files are backed up before overwriting. Only the pro/ directory
	 * and new files are affected — free core files are not touched.
	 *
	 * @param string $zip_path Path to the pro package zip.
	 * @return array{success: bool, error: string}
	 */
	public static function install_pro( string $zip_path ): array {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return [ 'success' => false, 'error' => __( 'PHP ZipExtension is not available.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path ) ) {
			return [ 'success' => false, 'error' => __( 'Failed to open Pro package.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		$backup_dir = self::get_temp_dir() . '/backup-' . gmdate( 'Y-m-d-His' );
		wp_mkdir_p( $backup_dir );

		$pro_dir = PVREV_PLUGIN_DIR . 'pro/';
		if ( file_exists( $pro_dir ) ) {
			self::copy_dir( $pro_dir, $backup_dir . '/pro' );
		}

		$extract_to = self::get_temp_dir() . '/pro-extract';
		if ( ! file_exists( $extract_to ) ) {
			wp_mkdir_p( $extract_to );
		}

		$zip->extractTo( $extract_to );
		$zip->close();

		$source = $extract_to;
		$nested = $extract_to . '/pvr-media-reviews-for-woocommerce';
		if ( is_dir( $nested ) ) {
			$source = $nested;
		}

		$pro_source = $source . '/pro/';
		if ( ! is_dir( $pro_source ) ) {
			self::cleanup_dir( $backup_dir );
			self::cleanup_dir( $extract_to );
			wp_delete_file( $zip_path );
			return [ 'success' => false, 'error' => __( 'Invalid Pro package structure.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		self::copy_dir( $pro_source, $pro_dir );

		$lang_source = $source . '/languages/';
		if ( is_dir( $lang_source ) ) {
			$lang_dest = PVREV_PLUGIN_DIR . 'languages/';
			if ( ! is_dir( $lang_dest ) ) {
				wp_mkdir_p( $lang_dest );
			}
			self::copy_dir( $lang_source, $lang_dest );
		}

		self::cleanup_dir( $extract_to );
		wp_delete_file( $zip_path );

		if ( ! file_exists( $pro_dir . 'class-pvr-pro-loader.php' ) ) {
			self::copy_dir( $backup_dir . '/pro', $pro_dir );
			self::cleanup_dir( $backup_dir );
			return [ 'success' => false, 'error' => __( 'Installation failed. Previous version restored.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		update_option( 'pvr_pro_installed', true );
		update_option( 'pvr_pro_installed_at', time() );

		return [ 'success' => true, 'error' => '' ];
	}

	/**
	 * Full upgrade flow: validate → download → install.
	 *
	 * @param string $license_key The license key.
	 * @return array{success: bool, error: string, step: string}
	 */
	public static function upgrade( string $license_key ): array {
		if ( self::is_pro_installed() ) {
			return [ 'success' => true, 'error' => '', 'step' => 'already_installed' ];
		}

		$validation = self::validate_license( $license_key );
		if ( ! $validation['success'] ) {
			return [ 'success' => false, 'error' => $validation['error'], 'step' => 'validate' ];
		}

		$download = self::download_pro( $license_key );
		if ( ! $download['success'] ) {
			return [ 'success' => false, 'error' => $download['error'], 'step' => 'download' ];
		}

		$install = self::install_pro( $download['path'] );
		if ( ! $install['success'] ) {
			return [ 'success' => false, 'error' => $install['error'], 'step' => 'install' ];
		}

		return [ 'success' => true, 'error' => '', 'step' => 'complete' ];
	}

	/**
	 * Clean up all temporary files.
	 *
	 * @return void
	 */
	public static function cleanup(): void {
		$dir = self::get_temp_dir();
		if ( is_dir( $dir ) ) {
			self::cleanup_dir( $dir );
		}
	}

	/**
	 * Recursively copy a directory.
	 *
	 * @param string $src Source directory.
	 * @param string $dst Destination directory.
	 * @return void
	 */
	private static function copy_dir( string $src, string $dst ): void {
		if ( ! is_dir( $dst ) ) {
			wp_mkdir_p( $dst );
		}

		$items = scandir( $src );
		if ( ! is_array( $items ) ) {
			return;
		}

		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}

			$src_path = $src . '/' . $item;
			$dst_path = $dst . '/' . $item;

			if ( is_dir( $src_path ) ) {
				self::copy_dir( $src_path, $dst_path );
			} else {
				@copy( $src_path, $dst_path );
			}
		}
	}

	/**
	 * Recursively delete a directory.
	 *
	 * @param string $dir Directory to delete.
	 * @return void
	 */
	private static function cleanup_dir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$items = scandir( $dir );
		if ( ! is_array( $items ) ) {
			return;
		}

		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}

			$path = $dir . '/' . $item;
			if ( is_dir( $path ) ) {
				self::cleanup_dir( $path );
			} else {
				wp_delete_file( $path );
			}
		}

		wp_delete_file( $dir );
	}
}
