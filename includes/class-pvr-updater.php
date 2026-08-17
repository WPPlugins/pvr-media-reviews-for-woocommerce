<?php
/**
 * PVREV_Updater class
 *
 * Handles plugin update checking and installation for both Free and Pro versions.
 *
 * @package PhotoVideoReviews
 */

defined( 'ABSPATH' ) || exit;

class PVREV_Updater {

	/**
	 * Update server URL.
	 */
	const UPDATE_SERVER = 'https://admin.claz.site/api.php';

	/**
	 * Option key for cached update info.
	 */
	const OPTION_UPDATE_INFO = 'pvr_update_info';

	/**
	 * Option key for last check timestamp.
	 */
	const OPTION_LAST_CHECK = 'pvr_last_update_check';

	/**
	 * Check if Pro version is installed.
	 *
	 * @return bool
	 */
	public static function is_pro(): bool {
		return file_exists( PVREV_PLUGIN_DIR . 'pro/class-pvr-pro-loader.php' );
	}

	/**
	 * Get the current installed version.
	 *
	 * @return string
	 */
	public static function get_installed_version(): string {
		return PVREV_VERSION;
	}

	/**
	 * Get the distribution type.
	 *
	 * @return string 'free' or 'pro'
	 */
	public static function get_distribution(): string {
		return self::is_pro() ? 'pro' : 'free';
	}

	/**
	 * Check for available updates from the update server.
	 *
	 * @return array{success: bool, error: string, update: array}
	 */
	public static function check_for_update(): array {
		$installed_version = self::get_installed_version();
		$distribution      = self::get_distribution();

		$params = [
			'action'       => 'pvr_check_update',
			'version'      => $installed_version,
			'distribution' => $distribution,
			'domain'       => wp_parse_url( home_url(), PHP_URL_HOST ),
		];

		$response = wp_remote_post( self::UPDATE_SERVER, [
			'body'      => $params,
			'timeout'   => 15,
			'sslverify' => true,
			'headers'   => [
				'Content-Type' => 'application/x-www-form-urlencoded',
			],
		] );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'error' => $response->get_error_message(), 'update' => [] ];
		}

		$status = wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );

		if ( 200 !== $status ) {
			/* translators: %d: HTTP status code */
			return [ 'success' => false, 'error' => sprintf( __( 'Server returned HTTP %d', 'pvr-media-reviews-for-woocommerce' ), $status ), 'update' => [] ];
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return [ 'success' => false, 'error' => __( 'Invalid response from update server.', 'pvr-media-reviews-for-woocommerce' ), 'update' => [] ];
		}

		if ( isset( $data['error'] ) && $data['error'] ) {
			return [
				'success' => false,
				'error'   => $data['message'] ?? __( 'Update check failed.', 'pvr-media-reviews-for-woocommerce' ),
				'update'  => [],
			];
		}

		$has_update = ! empty( $data['new_version'] ) && version_compare( $data['new_version'], $installed_version, '>' );

		$update_info = [
			'new_version'     => $data['new_version'] ?? '',
			'download_url'    => $data['download_url'] ?? '',
			'changelog'       => $data['changelog'] ?? '',
			'requirements'    => $data['requirements'] ?? '',
			'last_check'      => time(),
		];

		update_option( self::OPTION_LAST_CHECK, time() );
		update_option( self::OPTION_UPDATE_INFO, $has_update ? $update_info : [] );

		return [
			'success' => true,
			'error'   => '',
			'update'  => $has_update ? $update_info : [],
		];
	}

	/**
	 * Download and install an update.
	 *
	 * @param string $download_url URL to download the update package.
	 * @return array{success: bool, error: string}
	 */
	public static function install_update( string $download_url ): array {
		if ( '' === $download_url ) {
			return [ 'success' => false, 'error' => __( 'No download URL provided.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		$response = wp_remote_get( $download_url, [
			'timeout'    => 120,
			'sslverify'  => true,
			'user-agent' => 'PVR-Updater/' . PVREV_VERSION,
		] );

		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'error' => $response->get_error_message() ];
		}

		$status = wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			/* translators: %d: HTTP status code */
			return [ 'success' => false, 'error' => sprintf( __( 'Download failed (HTTP %d).', 'pvr-media-reviews-for-woocommerce' ), $status ) ];
		}

		$body = wp_remote_retrieve_body( $response );
		if ( strlen( $body ) < 1000 ) {
			$json = json_decode( $body, true );
			if ( is_array( $json ) && isset( $json['error'] ) ) {
				return [ 'success' => false, 'error' => $json['message'] ?? __( 'Download failed.', 'pvr-media-reviews-for-woocommerce' ) ];
			}
		}

		if ( ! class_exists( 'ZipArchive' ) ) {
			return [ 'success' => false, 'error' => __( 'PHP ZipExtension is not available.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		$upload_dir = wp_upload_dir();
		$tmp_dir    = $upload_dir['basedir'] . '/pvr-update';
		if ( ! is_dir( $tmp_dir ) ) {
			wp_mkdir_p( $tmp_dir );
		}

		$zip_path = $tmp_dir . '/update.zip';
		$written  = file_put_contents( $zip_path, $body );
		if ( false === $written ) {
			return [ 'success' => false, 'error' => __( 'Failed to save update package.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path ) ) {
			wp_delete_file( $zip_path );
			return [ 'success' => false, 'error' => __( 'Failed to open update package.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		$backup_dir = $tmp_dir . '/backup-' . gmdate( 'Y-m-d-His' );
		wp_mkdir_p( $backup_dir );

		$plugin_dir = PVREV_PLUGIN_DIR;
		self::backup_plugin( $plugin_dir, $backup_dir );

		$extract_dir = $tmp_dir . '/extract';
		wp_mkdir_p( $extract_dir );
		$zip->extractTo( $extract_dir );
		$zip->close();

		$source = $extract_dir;
		$nested = $extract_dir . '/pvr-media-reviews-for-woocommerce';
		if ( is_dir( $nested ) ) {
			$source = $nested;
		} elseif ( is_dir( $extract_dir . '/photo-video-reviews-for-woocommerce' ) ) {
			$source = $extract_dir . '/photo-video-reviews-for-woocommerce';
		}

		$bootstrap_file = $source . '/photo-video-reviews-for-woocommerce.php';
		if ( ! file_exists( $bootstrap_file ) ) {
			self::restore_from_backup( $backup_dir, $plugin_dir );
			self::cleanup_temp( $tmp_dir );
			wp_delete_file( $zip_path );
			return [ 'success' => false, 'error' => __( 'Invalid update package structure.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		self::copy_extracted( $source, $plugin_dir );

		if ( ! file_exists( $plugin_dir . '/photo-video-reviews-for-woocommerce.php' ) ) {
			self::restore_from_backup( $backup_dir, $plugin_dir );
			self::cleanup_temp( $tmp_dir );
			return [ 'success' => false, 'error' => __( 'Update failed. Previous version restored.', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		update_option( self::OPTION_UPDATE_INFO, [] );
		update_option( 'pvr_last_update_installed', time() );

		self::cleanup_temp( $tmp_dir );

		return [ 'success' => true, 'error' => '' ];
	}

	/**
	 * Backup plugin files.
	 */
	private static function backup_plugin( string $src, string $dst ): void {
		$excludes = [ '.git', '.DS_Store', 'tests', '.kilo', 'pro-update' ];
		self::copy_dirSelective( $src, $dst, $excludes );
	}

	/**
	 * Restore from backup.
	 */
	private static function restore_from_backup( string $backup_dir, string $dest ): void {
		$items = scandir( $backup_dir );
		if ( ! is_array( $items ) ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$src = $backup_dir . '/' . $item;
			$dst = $dest . '/' . $item;
			if ( is_dir( $src ) ) {
				self::copy_dirSelective( $src, $dst, [] );
			} else {
				@copy( $src, $dst );
			}
		}
	}

	/**
	 * Copy extracted update files to plugin directory.
	 */
	private static function copy_extracted( string $src, string $dst ): void {
		$items = scandir( $src );
		if ( ! is_array( $items ) ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item || 'pro-update' === $item ) {
				continue;
			}
			$src_path = $src . '/' . $item;
			$dst_path = $dst . '/' . $item;
			if ( is_dir( $src_path ) ) {
				if ( ! is_dir( $dst_path ) ) {
					wp_mkdir_p( $dst_path );
				}
				self::copy_extracted( $src_path, $dst_path );
			} else {
				@copy( $src_path, $dst_path );
			}
		}
	}

	/**
	 * Copy directory with exclusions.
	 */
	private static function copy_dirSelective( string $src, string $dst, array $excludes ): void {
		if ( ! is_dir( $dst ) ) {
			wp_mkdir_p( $dst );
		}
		$items = scandir( $src );
		if ( ! is_array( $items ) ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item || in_array( $item, $excludes, true ) ) {
				continue;
			}
			$src_path = $src . '/' . $item;
			$dst_path = $dst . '/' . $item;
			if ( is_dir( $src_path ) ) {
				self::copy_dirSelective( $src_path, $dst_path, $excludes );
			} else {
				@copy( $src_path, $dst_path );
			}
		}
	}

	/**
	 * Clean up temporary directory.
	 */
	private static function cleanup_temp( string $dir ): void {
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
				self::cleanup_temp( $path );
			} else {
				wp_delete_file( $path );
			}
		}
		wp_delete_file( $dir );
	}

	/**
	 * Get cached update info.
	 *
	 * @return array
	 */
	public static function get_cached_update(): array {
		$info = get_option( self::OPTION_UPDATE_INFO, [] );
		return is_array( $info ) ? $info : [];
	}

	/**
	 * Get last check timestamp.
	 *
	 * @return int
	 */
	public static function get_last_check(): int {
		return (int) get_option( self::OPTION_LAST_CHECK, 0 );
	}
}
