<?php
/**
 * PVREV_Import_JudgeMe — review import wizard.
 *
 * Free-core admin feature: Settings → Import Reviews.
 * Sources: a Judge.me CSV export, a GENERIC store CSV (field mapping +
 * product ID/SKU/name matching) and the Judge.me Private API
 * (`GET https://api.judge.me/api/v1/reviews`). Photos are downloaded into
 * the local pvr-reviews storage through PVREV_Media::import_remote_file();
 * videos are not exposed programmatically by Judge.me — the report shows a
 * manual checklist instead.
 *
 * @see RESEARCH-judgeme-import.md  — research behind this implementation.
 * @see PLAN-judgeme-import.md      — implementation plan.
 */

defined( 'ABSPATH' ) || exit;

class PVREV_Import_JudgeMe {

	const STATE_OPTION = 'pvr_judgeme_import_state';
	const DOMAIN_OPTION = 'pvr_judgeme_shop_domain';
	const TOKEN_OPTION  = 'pvr_judgeme_api_token';

	// Dedup / rollback marker comment-meta keys per source format.
	const META_KEY_JUDGEME = 'pvr_judgeme_id';
	const META_KEY_CSV      = 'pvr_csv_import_id';

	const CSV_DIR_NAME    = 'pvr-judgeme-import';
	const CSV_MAX_BYTES   = 67108864; // 64 MB.
	const HANDLES_MAX     = 5000;
	const ERRORS_MAX      = 500;
	const UNMATCHED_MAX   = 200;
	const PRODUCTS_MAX    = 1000;
	const PER_PAGE        = 100;
	const RUN_TIME_BUDGET = 12; // seconds per AJAX unit.
	const RUN_MAX_FILES   = 4;  // downloads per AJAX unit.
	const RUN_MAX_ROWS    = 60; // CSV rows per AJAX unit.
	const ROLLBACK_BATCH  = 50;
	const PENDING_REPLIES_MAX = 2000; // Queued preset reply rows.

	/**
	 * Registry of source-CSV presets for the generic importer.
	 *
	 * A preset = extra header aliases for standard fields + extra mapping
	 * fields (pseudo-columns of the source format) + row rules applied at
	 * run time (see consume_csv_row()). Only formats verified against the
	 * source plugin's export code belong here — see
	 * RESEARCH-review-plugins-import.md for the evidence per plugin.
	 *
	 * @return array<string, array{label: string, fields: array, aliases: array<string, string[]>}>
	 */
	public static function import_presets(): array {
		return [
			'cusrev' => [
				'label'   => __( 'CusRev (Customer Reviews)', 'pvr-media-reviews-for-woocommerce' ),
				// Verified against customer-reviews-woocommerce 5.124.0,
				// includes/import-export/class-cr-import-reviews.php L16-30.
				'fields'  => [
					'preset_id'     => [
						'label'   => __( 'Review ID (source file)', 'pvr-media-reviews-for-woocommerce' ),
						'aliases' => [ 'id' ],
						'required' => false,
					],
					'preset_parent' => [
						'label'   => __( 'Parent ID (0 = review)', 'pvr-media-reviews-for-woocommerce' ),
						'aliases' => [ 'parent' ],
						'required' => true,
					],
				],
				'aliases' => [
					'body'          => [ 'review_content' ],
					'rating'        => [ 'review_score' ],
					'reviewer_name' => [ 'display_name' ],
					'picture_urls'  => [ 'media' ],
				],
			],
		];
	}

	/**
	 * Registered mapping fields (CSV column → record field), in UI order.
	 *
	 * `judgeme` — a Judge.me export (Shopify handle / Shopify ID / source);
	 * `generic` — any store CSV (store post ID / SKU / product name).
	 * When a preset is active, its pseudo-fields are appended.
	 *
	 * @param string $format judgeme | generic.
	 * @param string $preset Preset id ('' = none).
	 * @return array<string, array{label: string, required: bool}>
	 */
	public static function field_defs( $format = 'judgeme', $preset = '' ): array {
		$defs = [
			'body'           => [ 'label' => __( 'Review body', 'pvr-media-reviews-for-woocommerce' ), 'required' => 'generic' !== $format ],
			'rating'         => [ 'label' => __( 'Rating', 'pvr-media-reviews-for-woocommerce' ), 'required' => true ],
			'title'          => [ 'label' => __( 'Review title', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ],
			'review_date'    => [ 'label' => __( 'Review date', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ],
			'reviewer_name'  => [ 'label' => __( 'Reviewer name', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ],
			'reviewer_email' => [ 'label' => __( 'Reviewer email', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ],
		];

		if ( 'generic' === $format ) {
			$defs['product_id']   = [ 'label' => __( 'Product ID (store)', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ];
			$defs['product_sku']  = [ 'label' => __( 'SKU', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ];
			$defs['product_name'] = [ 'label' => __( 'Product name', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ];
		} else {
			$defs['product_handle'] = [ 'label' => __( 'Product handle', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ];
			$defs['product_id']     = [ 'label' => __( 'Product ID (Shopify)', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ];
			$defs['product_url']    = [ 'label' => __( 'Product URL', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ];
		}

		$defs['picture_urls'] = [ 'label' => __( 'Photos', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ];
		$defs['reply']        = [ 'label' => __( 'Store reply', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ];
		$defs['reply_date']   = [ 'label' => __( 'Reply date', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ];

		if ( 'generic' !== $format ) {
			$defs['source'] = [ 'label' => __( 'Source', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ];
		}

		$defs['status'] = [
			'label'    => 'generic' === $format
				? __( 'Status (approved, pending, spam)', 'pvr-media-reviews-for-woocommerce' )
				: __( 'Status', 'pvr-media-reviews-for-woocommerce' ),
			'required' => false,
		];
		$defs['ip_address'] = [ 'label' => __( 'Reviewer IP', 'pvr-media-reviews-for-woocommerce' ), 'required' => false ];

		// Preset pseudo-fields (e.g. CusRev id / parent) come last.
		$registry = self::import_presets();
		if ( '' !== $preset && isset( $registry[ $preset ] ) ) {
			foreach ( $registry[ $preset ]['fields'] as $preset_field => $preset_def ) {
				$defs[ $preset_field ] = [
					'label'    => $preset_def['label'],
					'required' => ! empty( $preset_def['required'] ),
				];
			}
		}

		return $defs;
	}

	/**
	 * Column-header candidates per field and format, best guess first.
	 *
	 * @param string $format judgeme | generic.
	 * @return array<string, string[]>
	 */
	public static function mapping_candidates( $format = 'judgeme' ): array {
		if ( 'generic' === $format ) {
			return [
				'body'           => [ 'body', 'review_body', 'content', 'text', 'comment', 'description', 'review_text', 'review', 'feedback' ],
				'rating'         => [ 'rating', 'star_rating', 'stars', 'score', 'rate', 'overall_rating', 'overall' ],
				'title'          => [ 'title', 'review_title', 'headline', 'subject' ],
				'review_date'    => [ 'review_date', 'date', 'created_at', 'submitted_at', 'submitted_date', 'timestamp', 'datetime', 'review_time', 'time' ],
				'reviewer_name'  => [ 'reviewer_name', 'name', 'author', 'author_name', 'customer_name', 'customer', 'reviewer' ],
				'reviewer_email' => [ 'reviewer_email', 'email', 'author_email', 'customer_email', 'mail' ],
				'product_id'     => [ 'product_id', 'post_id', 'productid', 'product_post_id', 'product_object_id', 'woocommerce_id' ],
				'product_sku'    => [ 'sku', 'product_sku', 'variant_sku', 'item_sku' ],
				'product_name'   => [ 'product_name', 'product_title', 'product', 'item_name' ],
				'picture_urls'   => [ 'picture_urls', 'pictures', 'images', 'image_urls', 'photo_urls', 'media_urls', 'photos', 'image_url', 'photo_url' ],
				'reply'          => [ 'reply', 'response', 'reply_text', 'public_reply', 'store_reply' ],
				'reply_date'     => [ 'reply_date', 'replied_at', 'response_date', 'reply_time' ],
				'status'         => [ 'status', 'review_status', 'moderation_status' ],
				'ip_address'     => [ 'ip_address', 'ip', 'reviewer_ip', 'customer_ip' ],
			];
		}

		return [
			'body'           => [ 'body', 'review_body', 'content', 'review', 'review_content', 'text' ],
			'rating'         => [ 'rating', 'rate', 'star_rating', 'stars', 'score' ],
			'title'          => [ 'title', 'review_title', 'headline' ],
			'review_date'    => [ 'review_date', 'date', 'created_at', 'submitted_at', 'submitted_date' ],
			'reviewer_name'  => [ 'reviewer_name', 'name', 'author', 'author_name', 'customer_name', 'reviewer' ],
			'reviewer_email' => [ 'reviewer_email', 'email', 'author_email', 'customer_email' ],
			'product_handle' => [ 'product_handle', 'handle' ],
			'product_id'     => [ 'product_id', 'product_external_id', 'external_id', 'shopify_product_id', 'shopify_id' ],
			'product_url'    => [ 'product_url', 'url', 'product_link' ],
			'picture_urls'   => [ 'picture_urls', 'pictures', 'pictures_urls', 'images', 'image_urls', 'photos', 'all_images_in_the_review_if_any' ],
			'reply'          => [ 'reply', 'reply_content', 'public_reply', 'response' ],
			'reply_date'     => [ 'reply_date', 'replied_at', 'response_date' ],
			'source'         => [ 'source', 'review_source' ],
			'status'         => [ 'status', 'curated', 'moderation_status' ],
			'ip_address'     => [ 'ip_address', 'ip', 'reviewer_ip' ],
		];
	}

	/* ---------------------------------------------------------------------
	 * Bootstrap
	 * ------------------------------------------------------------------ */

	public static function init() {
		add_action( 'wp_ajax_pvrev_judgeme_upload_csv', [ __CLASS__, 'ajax_upload_csv' ] );
		add_action( 'wp_ajax_pvrev_judgeme_connect_api', [ __CLASS__, 'ajax_connect_api' ] );
		add_action( 'wp_ajax_pvrev_judgeme_save_mapping', [ __CLASS__, 'ajax_save_mapping' ] );
		add_action( 'wp_ajax_pvrev_judgeme_save_products', [ __CLASS__, 'ajax_save_products' ] );
		add_action( 'wp_ajax_pvrev_judgeme_goto', [ __CLASS__, 'ajax_goto' ] );
		add_action( 'wp_ajax_pvrev_judgeme_start', [ __CLASS__, 'ajax_start' ] );
		add_action( 'wp_ajax_pvrev_judgeme_run', [ __CLASS__, 'ajax_run' ] );
		add_action( 'wp_ajax_pvrev_judgeme_rollback', [ __CLASS__, 'ajax_rollback' ] );
		add_action( 'wp_ajax_pvrev_judgeme_reset', [ __CLASS__, 'ajax_reset' ] );
		// The wizard tab was merged into Import / Export (Reviews sub-tab) —
		// its content renders through PVREV_Settings::render_tab_import_export().
	}

	/**
	 * Nonce + capability gate for every wizard AJAX call.
	 */
	private static function guard() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
		}
	}

	/**
	 * Read a map-shaped POST value: JSON string (client sends JSON to keep
	 * handle keys with dots intact — PHP rewrites dots in field names) or a
	 * plain array.
	 *
	 * @param string $key POST key.
	 * @return array<string, mixed>
	 */
	private static function post_map( $key ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in guard(), the payload is decoded and filtered by the caller.
		if ( ! isset( $_POST[ $key ] ) ) {
			return [];
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in guard(), the payload is decoded and filtered by the caller.
		$raw = wp_unslash( $_POST[ $key ] );
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			return is_array( $decoded ) ? $decoded : [];
		}
		return is_array( $raw ) ? $raw : [];
	}

	/* ---------------------------------------------------------------------
	 * State
	 * ------------------------------------------------------------------ */

	public static function default_state(): array {
		return [
			'status'      => 'idle', // idle | running | paused | done.
			'step'        => 1,
			'mode'        => 'csv', // csv | api.
			'format'      => 'judgeme', // judgeme | generic (CSV only).
			'preset'      => '', // Source-CSV preset id (generic CSV only).
			'csv'         => null,
			'api'         => null,
			'analysis'    => null,
			'mapping'     => [],
			'product_map' => [],
			'options'     => [
				'approved'      => 'all',
				'import_images' => 1,
			],
			'queue'          => [],
			'pending_media'  => [],
			'pending_replies' => [], // Preset reply rows awaiting their parent review.
			'stats'        => [
				'imported'      => 0,
				'duplicates'    => 0,
				'unmatched'     => 0,
				'spam'          => 0,
				'failed'        => 0,
				'replies'       => 0,
				'orphan_replies' => 0,
				'media_ok'      => 0,
				'media_failed'  => 0,
				'videos'        => 0,
			],
			'errors'      => [],
			'unmatched'   => [],
			'products'    => [],
			'total'       => 0,
			'processed'   => 0,
		];
	}

	public static function get_state(): array {
		$saved = get_option( self::STATE_OPTION, null );
		if ( ! is_array( $saved ) ) {
			return self::default_state();
		}
		return array_replace_recursive( self::default_state(), $saved );
	}

	public static function save_state( array $state ) {
		// Hard caps keep the option bounded on 100k-row imports.
		if ( isset( $state['errors'] ) && count( $state['errors'] ) > self::ERRORS_MAX ) {
			$state['errors'] = array_slice( $state['errors'], 0, self::ERRORS_MAX );
		}
		if ( isset( $state['unmatched'] ) && count( $state['unmatched'] ) > self::UNMATCHED_MAX ) {
			$state['unmatched'] = array_slice( $state['unmatched'], 0, self::UNMATCHED_MAX, true );
		}
		if ( isset( $state['products'] ) && count( $state['products'] ) > self::PRODUCTS_MAX ) {
			$state['products'] = array_slice( $state['products'], 0, self::PRODUCTS_MAX );
		}
		return update_option( self::STATE_OPTION, $state, false );
	}

	public static function reset_state( $delete_csv = true ) {
		$old = get_option( self::STATE_OPTION, null );
		if ( $delete_csv && is_array( $old ) && ! empty( $old['csv']['path'] ) ) {
			self::delete_csv_file( (string) $old['csv']['path'] );
		}
		delete_option( self::STATE_OPTION );
	}

	/* ---------------------------------------------------------------------
	 * CSV storage & analysis
	 * ------------------------------------------------------------------ */

	private static function csv_dir() {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) {
			return '';
		}
		return trailingslashit( $upload['basedir'] ) . self::CSV_DIR_NAME;
	}

	private static function ensure_csv_dir() {
		$dir = self::csv_dir();
		if ( '' === $dir ) {
			return '';
		}
		if ( ! file_exists( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		// The file holds customer emails — deny direct web access where the
		// server honors .htaccess (Apache/LiteSpeed), plus a PHP guard.
		if ( ! file_exists( $dir . '/index.php' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Static guard file.
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			$deny = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Static deny rule.
			@file_put_contents( $dir . '/.htaccess', $deny );
		}
		return $dir;
	}

	private static function delete_csv_file( $path ) {
		$path = (string) $path;
		if ( '' === $path ) {
			return;
		}
		$dir = self::csv_dir();
		// Never unlink outside our own directory.
		if ( '' === $dir || 0 !== strpos( wp_normalize_path( $path ), wp_normalize_path( $dir ) ) ) {
			return;
		}
		if ( file_exists( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- File lives in our private uploads subdir.
			@unlink( $path );
		}
	}

	/**
	 * Normalize a CSV header cell for fuzzy matching: lowercase, only
	 * letters/digits/underscores.
	 */
	public static function normalize_header( $header ): string {
		$header = strtolower( trim( (string) $header ) );
		$header = preg_replace( '/[^a-z0-9]+/', '_', $header );
		return trim( (string) $header, '_' );
	}

	/**
	 * Guess field → column mapping from header names.
	 *
	 * Preset aliases are checked BEFORE the format candidates so source-
	 * specific header names (review_content, review_score, …) win.
	 *
	 * @param string[] $columns Raw header cells.
	 * @param string   $format  judgeme | generic.
	 * @param string   $preset  Preset id ('' = none).
	 * @return array<string, int> field => column index (-1 = unmapped).
	 */
	public static function suggest_mapping( array $columns, $format = 'judgeme', $preset = '' ): array {
		$normalized = [];
		foreach ( $columns as $i => $column ) {
			$normalized[ self::normalize_header( $column ) ] = (int) $i;
		}

		$registry = self::import_presets();
		$active   = ( '' !== $preset && isset( $registry[ $preset ] ) ) ? $registry[ $preset ] : null;

		$mapping = [];
		foreach ( self::field_defs( $format, $preset ) as $field => $def ) {
			$mapping[ $field ] = -1;

			$candidates = [];
			if ( $active ) {
				if ( isset( $active['fields'][ $field ]['aliases'] ) ) {
					$candidates = array_merge( $candidates, (array) $active['fields'][ $field ]['aliases'] );
				}
				if ( isset( $active['aliases'][ $field ] ) ) {
					$candidates = array_merge( $candidates, (array) $active['aliases'][ $field ] );
				}
			}
			$format_candidates = self::mapping_candidates( $format );
			if ( isset( $format_candidates[ $field ] ) ) {
				$candidates = array_merge( $candidates, $format_candidates[ $field ] );
			}

			foreach ( $candidates as $candidate ) {
				if ( isset( $normalized[ $candidate ] ) ) {
					$mapping[ $field ] = $normalized[ $candidate ];
					break;
				}
			}
		}
		return $mapping;
	}

	/**
	 * Extract photo URLs from a raw CSV cell (comma/space/pipe separated).
	 *
	 * @param string $raw Raw cell value.
	 * @return string[]
	 */
	public static function parse_picture_urls( $raw ): array {
		$raw = (string) $raw;
		if ( '' === trim( $raw ) ) {
			return [];
		}
		if ( ! preg_match_all( '#https?://[^\s,;|]+#iu', $raw, $matches ) ) {
			return [];
		}
		$urls = [];
		foreach ( $matches[0] as $url ) {
			$url = rtrim( $url, '.,)' );
			if ( '' !== $url && ! in_array( $url, $urls, true ) ) {
				$urls[] = $url;
			}
			if ( count( $urls ) >= 10 ) {
				break;
			}
		}
		return $urls;
	}

	/**
	 * Parse a Shopify product URL → handle.
	 *
	 * @param string $url Product URL.
	 * @return string Handle ('' when not found).
	 */
	public static function parse_handle_from_url( $url ): string {
		$url   = (string) $url;
		$match = preg_match( '~/products/([^/?#]+)~', $url, $m );
		return $match ? rawurldecode( $m[1] ) : '';
	}

	/**
	 * Parse a Judge.me date cell to a Unix timestamp.
	 *
	 * @param string $raw Raw date cell.
	 * @return int 0 when unparseable.
	 */
	public static function parse_date_ts( $raw ): int {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return 0;
		}
		if ( ctype_digit( $raw ) ) {
			$ts = (int) $raw;
			if ( $ts > 100000000000 ) { // Milliseconds.
				$ts = (int) floor( $ts / 1000 );
			}
			return $ts > 0 ? $ts : 0;
		}
		$ts = strtotime( $raw );
		return $ts ? $ts : 0;
	}

	/**
	 * Validate, move the uploaded CSV into our private dir and analyze it.
	 *
	 * @param array  $file   $_FILES['csv'] entry.
	 * @param string $format judgeme | generic.
	 * @return array|WP_Error { path, delimiter, start_offset, columns, preview, handles, total, suggested }.
	 */
	public static function store_uploaded_csv( $file, $format = 'judgeme' ) {
		if ( ! is_array( $file ) || ( $file['error'] ?? UPLOAD_ERR_OK ) !== UPLOAD_ERR_OK ) {
			return new WP_Error( 'pvr_csv_upload', __( 'Failed to upload the CSV file.', 'pvr-media-reviews-for-woocommerce' ) );
		}
		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'pvr_csv_upload', __( 'Failed to upload the CSV file.', 'pvr-media-reviews-for-woocommerce' ) );
		}
		if ( (int) $file['size'] > self::CSV_MAX_BYTES ) {
			return new WP_Error( 'pvr_csv_size', __( 'The CSV file is too large (max 64 MB).', 'pvr-media-reviews-for-woocommerce' ) );
		}

		$original = isset( $file['name'] ) ? (string) $file['name'] : 'reviews.csv';
		$check    = wp_check_filetype( $original );
		$ext      = isset( $check['ext'] ) ? strtolower( (string) $check['ext'] ) : '';
		if ( ! in_array( $ext, [ 'csv', 'txt' ], true ) ) {
			return new WP_Error( 'pvr_csv_type', __( 'Please upload a .csv file exported from Judge.me.', 'pvr-media-reviews-for-woocommerce' ) );
		}

		$dir = self::ensure_csv_dir();
		if ( '' === $dir ) {
			return new WP_Error( 'pvr_csv_dir', __( 'Uploads directory is not available', 'pvr-media-reviews-for-woocommerce' ) );
		}

		// Drop a previously uploaded file first.
		$previous = get_option( self::STATE_OPTION, null );
		if ( is_array( $previous ) && ! empty( $previous['csv']['path'] ) ) {
			self::delete_csv_file( (string) $previous['csv']['path'] );
		}

		$path = trailingslashit( $dir ) . wp_unique_filename( $dir, 'judgeme-' . wp_generate_password( 12, false, false ) . '.csv' );

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;

		if ( ! $wp_filesystem->move( (string) $file['tmp_name'], $path ) ) {
			return new WP_Error( 'pvr_csv_move', __( 'Failed to read the uploaded file.', 'pvr-media-reviews-for-woocommerce' ) );
		}

		return self::analyze_csv( $path, $format );
	}

	/**
	 * Read header, detect delimiter, collect preview rows and unique product
	 * identifiers from the whole file (single pass).
	 *
	 * @param string $path   File path.
	 * @param string $format judgeme | generic.
	 * @return array|WP_Error Analysis payload.
	 */
	public static function analyze_csv( $path, $format = 'judgeme' ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading the uploaded import file.
		$fh = @fopen( $path, 'rb' );
		if ( ! $fh ) {
			return new WP_Error( 'pvr_csv_open', __( 'Failed to read the uploaded file.', 'pvr-media-reviews-for-woocommerce' ) );
		}

		$first_line = fgets( $fh );
		if ( false === $first_line ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Reading the uploaded import file.
			fclose( $fh );
			return new WP_Error( 'pvr_csv_empty', __( 'The CSV file is empty.', 'pvr-media-reviews-for-woocommerce' ) );
		}
		// Strip UTF-8 BOM.
		if ( substr( $first_line, 0, 3 ) === "\xEF\xBB\xBF" ) {
			$first_line = substr( $first_line, 3 );
		}

		// Delimiter = the candidate producing the most columns in the header.
		$delimiter = ',';
		$max_cols  = 0;
		foreach ( [ ',', ';', "\t", '|' ] as $candidate ) {
			$cols = count( str_getcsv( rtrim( $first_line, "\r\n" ), $candidate, '"', '\\' ) );
			if ( $cols > $max_cols ) {
				$max_cols  = $cols;
				$delimiter = $candidate;
			}
		}

		// Keep positional indexes: empty header cells must not shift columns.
		$columns = array_values( array_map( 'trim', str_getcsv( rtrim( $first_line, "\r\n" ), $delimiter, '"', '\\' ) ) );
		$named   = array_filter( $columns, static function ( $c ) { return '' !== $c; } );
		if ( empty( $named ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Reading the uploaded import file.
			fclose( $fh );
			return new WP_Error( 'pvr_csv_header', __( 'No header row found in the CSV file.', 'pvr-media-reviews-for-woocommerce' ) );
		}

		$start_offset = ftell( $fh );
		$suggested    = self::suggest_mapping( $columns, $format );

		// Column indexes used for the identifier scan (best effort before mapping).
		$handle_idx  = $suggested['product_handle'] ?? -1;
		$url_idx     = $suggested['product_url'] ?? -1;
		$shopify_idx = $suggested['product_id'] ?? -1;

		$preview = [];
		$handles = [];
		$total   = 0;

		while ( ( $row = fgetcsv( $fh, 0, $delimiter, '"', '\\' ) ) !== false ) {
			if ( null === $row || ( 1 === count( $row ) && ( null === $row[0] || '' === trim( (string) $row[0] ) ) ) ) {
				continue; // Blank line.
			}
			++$total;
			if ( count( $preview ) < 5 ) {
				$preview[] = array_slice( array_map( 'strval', $row ), 0, 20 );
			}

			if ( 'generic' === $format ) {
				$ident = self::generic_identifiers( $row, $suggested );
				$key   = self::generic_key( $ident['product_id'], $ident['product_sku'], $ident['product_name'] );
				if ( '' === $key ) {
					continue;
				}
				if ( ! isset( $handles[ $key ] ) ) {
					if ( count( $handles ) >= self::HANDLES_MAX ) {
						continue;
					}
					$handles[ $key ] = [
						'key'         => $key,
						'product_id'  => $ident['product_id'],
						'product_sku' => $ident['product_sku'],
						'product_name' => $ident['product_name'],
						'count'       => 0,
					];
				}
				++$handles[ $key ]['count'];
				continue;
			}

			$handle = '';
			if ( $handle_idx >= 0 && isset( $row[ $handle_idx ] ) ) {
				$handle = trim( (string) $row[ $handle_idx ] );
			}
			if ( '' === $handle && $url_idx >= 0 && isset( $row[ $url_idx ] ) ) {
				$handle = self::parse_handle_from_url( (string) $row[ $url_idx ] );
			}
			$shopify_id = '';
			if ( $shopify_idx >= 0 && isset( $row[ $shopify_idx ] ) && is_numeric( $row[ $shopify_idx ] ) ) {
				$shopify_id = (string) (int) $row[ $shopify_idx ];
			}
			if ( '' === $handle && '' === $shopify_id ) {
				continue;
			}

			$key = '' !== $handle ? $handle : 'id:' . $shopify_id;
			if ( ! isset( $handles[ $key ] ) ) {
				if ( count( $handles ) >= self::HANDLES_MAX ) {
					continue;
				}
				$handles[ $key ] = [
					'key'        => $key,
					'handle'     => $handle,
					'shopify_id' => $shopify_id,
					'count'      => 0,
				];
			}
			++$handles[ $key ]['count'];
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Reading the uploaded import file.
		fclose( $fh );

		return [
			'path'         => $path,
			'delimiter'    => $delimiter,
			'start_offset' => (int) $start_offset,
			'columns'      => $columns,
			'preview'      => $preview,
			'handles'      => array_values( $handles ),
			'total'        => (int) $total,
			'suggested'    => $suggested,
		];
	}

	/**
	 * Read the mapped product identifier cells of one generic CSV row.
	 *
	 * @param array             $row     Raw CSV row.
	 * @param array<string,int> $mapping field => column index.
	 * @return array{product_id: string, product_sku: string, product_name: string}
	 */
	public static function generic_identifiers( array $row, array $mapping ): array {
		$get = static function ( $field ) use ( $row, $mapping ) {
			$idx = isset( $mapping[ $field ] ) ? (int) $mapping[ $field ] : -1;
			return $idx >= 0 && isset( $row[ $idx ] ) ? trim( (string) $row[ $idx ] ) : '';
		};

		$raw_id = $get( 'product_id' );
		return [
			'product_id'   => is_numeric( $raw_id ) ? (string) (int) $raw_id : '',
			'product_sku'  => $get( 'product_sku' ),
			'product_name' => $get( 'product_name' ),
		];
	}

	/**
	 * Canonical identifier key for a generic row (id → sku → name priority).
	 *
	 * The same priority is used by the analysis scan and by row_to_record()
	 * so manual mappings bind to the same key on both sides.
	 *
	 * @param string $product_id Store post ID.
	 * @param string $sku        Product SKU.
	 * @param string $name       Product name.
	 * @return string Key ('' when the row has no identifier at all).
	 */
	public static function generic_key( $product_id, $sku, $name ): string {
		if ( '' !== trim( (string) $product_id ) ) {
			return 'id:' . (int) $product_id;
		}
		if ( '' !== trim( (string) $sku ) ) {
			return 'sku:' . trim( (string) $sku );
		}
		return trim( (string) $name );
	}

	/**
	 * Normalize a generic CSV status cell to the internal status vocabulary
	 * (ok | not-yet | spam). Unknown non-empty values become `not-yet` — a
	 * false positive would rather pause moderation than publish junk.
	 *
	 * @param string $raw Raw status cell.
	 * @return string ok | not-yet | spam
	 */
	public static function normalize_generic_status( $raw ): string {
		$raw = strtolower( trim( (string) $raw ) );
		if ( '' === $raw ) {
			return 'ok';
		}
		if ( preg_match( '/spam|reject|trash|disapprov/', $raw ) ) {
			return 'spam';
		}
		if ( preg_match( '/pend|hold|await|unapprov|not.?approv|moderat|^0$|^no$/', $raw ) ) {
			return 'not-yet';
		}
		if ( preg_match( '/approv|publish|live|active|^1$|^yes$|^ok$/', $raw ) ) {
			return 'ok';
		}
		return 'not-yet';
	}

	/* ---------------------------------------------------------------------
	 * Judge.me Private API
	 * ------------------------------------------------------------------ */

	/**
	 * Fetch one page of reviews from the Judge.me Private API.
	 *
	 * @param int $page 1-based page number.
	 * @return array|WP_Error List of raw review items.
	 */
	public static function api_fetch_page( $page ) {
		$domain = (string) get_option( self::DOMAIN_OPTION, '' );
		$token  = (string) get_option( self::TOKEN_OPTION, '' );
		if ( '' === $domain || '' === $token ) {
			return new WP_Error( 'pvr_api_no_connection', __( 'Connect to Judge.me first.', 'pvr-media-reviews-for-woocommerce' ) );
		}

		$url = add_query_arg(
			[
				'shop_domain' => rawurlencode( $domain ),
				'page'        => max( 1, (int) $page ),
				'per_page'    => self::PER_PAGE,
				'published'   => 1,
			],
			'https://api.judge.me/api/v1/reviews'
		);

		$response = wp_remote_get(
			$url,
			[
				'timeout' => 25,
				'headers' => [ 'X-Api-Token' => $token ],
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'pvr_api_auth', __( 'Judge.me rejected the credentials — check the store domain and API token.', 'pvr-media-reviews-for-woocommerce' ) );
		}
		if ( 429 === $code ) {
			$retry = (int) wp_remote_retrieve_header( $response, 'Retry-After' );
			return new WP_Error( 'pvr_api_rate', __( 'Judge.me rate limit reached — the import will pause and retry.', 'pvr-media-reviews-for-woocommerce' ), [ 'retry_after' => $retry > 0 ? $retry : 10 ] );
		}
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code */
			return new WP_Error( 'pvr_api_http', sprintf( __( 'Judge.me API error (HTTP %d).', 'pvr-media-reviews-for-woocommerce' ), $code ) );
		}

		$payload = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'pvr_api_json', __( 'Unexpected Judge.me API response.', 'pvr-media-reviews-for-woocommerce' ) );
		}

		if ( isset( $payload['reviews'] ) && is_array( $payload['reviews'] ) ) {
			return array_values( $payload['reviews'] );
		}
		if ( isset( $payload['data'] ) && is_array( $payload['data'] ) ) {
			return array_values( $payload['data'] );
		}
		// Bare list fallback.
		$is_list = array_keys( $payload ) === range( 0, count( $payload ) - 1 );
		if ( $is_list && ( empty( $payload ) || is_array( reset( $payload ) ) ) ) {
			return array_values( $payload );
		}

		return new WP_Error( 'pvr_api_shape', __( 'Unexpected Judge.me API response.', 'pvr-media-reviews-for-woocommerce' ) );
	}

	/**
	 * Verify connection credentials: one lightweight page-1 request against
	 * the reviews endpoint (200 = credentials accepted).
	 *
	 * @param string $domain Store domain (example.myshopify.com).
	 * @param string $token  Private API token.
	 * @return int|WP_Error Total published reviews (0 when the API does not expose a count).
	 */
	public static function api_connect( $domain, $token ) {
		$domain = sanitize_text_field( $domain );
		$token  = sanitize_text_field( $token );
		if ( '' === $domain || '' === $token ) {
			return new WP_Error( 'pvr_api_fields', __( 'Store domain and API token are required.', 'pvr-media-reviews-for-woocommerce' ) );
		}

		$url = add_query_arg(
			[
				'shop_domain' => rawurlencode( $domain ),
				'page'        => 1,
				'per_page'    => 1,
				'published'   => 1,
			],
			'https://api.judge.me/api/v1/reviews'
		);
		$response = wp_remote_get( $url, [ 'timeout' => 20, 'headers' => [ 'X-Api-Token' => $token ] ] );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'pvr_api_auth', __( 'Judge.me rejected the credentials — check the store domain and API token.', 'pvr-media-reviews-for-woocommerce' ) );
		}
		if ( 429 === $code ) {
			return new WP_Error( 'pvr_api_rate', __( 'Judge.me rate limit reached — try again in a minute.', 'pvr-media-reviews-for-woocommerce' ) );
		}
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code */
			return new WP_Error( 'pvr_api_http', sprintf( __( 'Judge.me API error (HTTP %d).', 'pvr-media-reviews-for-woocommerce' ), $code ) );
		}

		$payload = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'pvr_api_json', __( 'Unexpected Judge.me API response.', 'pvr-media-reviews-for-woocommerce' ) );
		}

		$count = 0;
		if ( isset( $payload['count'] ) ) {
			$count = (int) $payload['count'];
		} elseif ( isset( $payload['total_count'] ) ) {
			$count = (int) $payload['total_count'];
		} elseif ( isset( $payload['data']['count'] ) ) {
			$count = (int) $payload['data']['count'];
		}

		update_option( self::DOMAIN_OPTION, $domain, false );
		update_option( self::TOKEN_OPTION, $token, false );

		return $count;
	}

	/**
	 * Normalize one API review item into the internal record shape.
	 *
	 * @param array $item Raw API item.
	 * @return array Record.
	 */
	public static function api_item_to_record( array $item ): array {
		$reviewer = isset( $item['reviewer'] ) && is_array( $item['reviewer'] ) ? $item['reviewer'] : [];

		$images = [];
		if ( isset( $item['pictures'] ) && is_array( $item['pictures'] ) ) {
			foreach ( $item['pictures'] as $picture ) {
				if ( ! is_array( $picture ) ) {
					continue;
				}
				$original = '';
				if ( isset( $picture['urls']['original'] ) ) {
					$original = (string) $picture['urls']['original'];
				} elseif ( isset( $picture['url'] ) ) {
					$original = (string) $picture['url'];
				}
				if ( '' !== $original ) {
					$images[] = $original;
				}
				if ( count( $images ) >= 10 ) {
					break;
				}
			}
		}

		$verified = false;
		if ( ! empty( $item['verified'] ) && is_string( $item['verified'] ) ) {
			$verified = in_array( strtolower( $item['verified'] ), [ 'confirmed-buyer', 'buyer', 'verified-purchase', 'verified' ], true );
		}
		if ( isset( $item['verified_buyer'] ) ) {
			$verified = (bool) $item['verified_buyer'];
		}

		$has_video = ! empty( $item['has_published_videos'] );

		return [
			'external_id' => ! empty( $item['id'] ) ? 'jm_' . $item['id'] : '',
			'title'       => isset( $item['title'] ) ? (string) $item['title'] : '',
			'body'        => isset( $item['content'] ) ? (string) $item['content'] : ( isset( $item['body'] ) ? (string) $item['body'] : '' ),
			'rating'      => (int) ( $item['rating'] ?? 0 ),
			'date_ts'     => self::parse_date_ts( $item['created_at'] ?? '' ),
			'name'        => isset( $reviewer['name'] ) ? (string) $reviewer['name'] : (string) ( $item['reviewer_name'] ?? '' ),
			'email'       => isset( $reviewer['email'] ) ? (string) $reviewer['email'] : '',
			'handle'      => (string) ( $item['product_handle'] ?? '' ),
			'shopify_id'  => isset( $item['product_external_id'] ) && is_numeric( $item['product_external_id'] ) ? (string) (int) $item['product_external_id'] : '',
			'images'      => $images,
			'reply'       => (string) ( $item['reply_content'] ?? '' ),
			'reply_date'  => '',
			'source'      => (string) ( $item['source'] ?? '' ),
			'status'      => strtolower( (string) ( $item['curated'] ?? 'ok' ) ),
			'verified'    => $verified ? 1 : 0,
			'ip'          => '',
			'has_video'   => $has_video,
		];
	}

	/* ---------------------------------------------------------------------
	 * Mapping → record
	 * ------------------------------------------------------------------ */

	/**
	 * Map one CSV row to the internal record shape.
	 *
	 * @param array              $row     Raw CSV row.
	 * @param array<string,int>  $mapping field => column index (-1 = absent).
	 * @return array Record.
	 */
	/**
	 * Map one CSV row to the internal record shape.
	 *
	 * @param array             $row     Raw CSV row.
	 * @param array<string,int> $mapping field => column index (-1 = absent).
	 * @param string            $format  judgeme | generic.
	 * @return array Record.
	 */
	public static function row_to_record( array $row, array $mapping, $format = 'judgeme' ): array {
		$get = static function ( $field ) use ( $row, $mapping ) {
			$idx = isset( $mapping[ $field ] ) ? (int) $mapping[ $field ] : -1;
			return $idx >= 0 && isset( $row[ $idx ] ) ? trim( (string) $row[ $idx ] ) : '';
		};

		if ( 'generic' === $format ) {
			$ident = self::generic_identifiers( $row, $mapping );
			$key   = self::generic_key( $ident['product_id'], $ident['product_sku'], $ident['product_name'] );

			return [
				'external_id'  => '',
				'title'        => $get( 'title' ),
				'body'         => $get( 'body' ),
				'rating'       => (int) round( (float) str_replace( ',', '.', $get( 'rating' ) ) ),
				'date_ts'      => self::parse_date_ts( $get( 'review_date' ) ),
				'name'         => $get( 'reviewer_name' ),
				'email'        => sanitize_email( $get( 'reviewer_email' ) ),
				// Identifier key doubles as the dedup-hash component.
				'handle'       => $key,
				'shopify_id'   => '',
				'key'          => $key,
				'product_id_wp' => $ident['product_id'],
				'product_sku'  => $ident['product_sku'],
				'product_name' => $ident['product_name'],
				'images'       => self::parse_picture_urls( $get( 'picture_urls' ) ),
				'reply'        => $get( 'reply' ),
				'reply_date'   => $get( 'reply_date' ),
				'source'       => '',
				'status'       => self::normalize_generic_status( $get( 'status' ) ),
				'verified'     => 0,
				'ip'           => $get( 'ip_address' ),
				'has_video'    => false,
			];
		}

		$handle = $get( 'product_handle' );
		if ( '' === $handle ) {
			$handle = self::parse_handle_from_url( $get( 'product_url' ) );
		}

		$shopify_raw = $get( 'product_id' );
		$shopify_id  = is_numeric( $shopify_raw ) ? (string) (int) $shopify_raw : '';

		$source = $get( 'source' );

		return [
			'external_id' => '',
			'title'       => $get( 'title' ),
			'body'        => $get( 'body' ),
			'rating'      => (int) round( (float) str_replace( ',', '.', $get( 'rating' ) ) ),
			'date_ts'     => self::parse_date_ts( $get( 'review_date' ) ),
			'name'        => $get( 'reviewer_name' ),
			'email'       => sanitize_email( $get( 'reviewer_email' ) ),
			'handle'      => $handle,
			'shopify_id'  => $shopify_id,
			'images'      => self::parse_picture_urls( $get( 'picture_urls' ) ),
			'reply'       => $get( 'reply' ),
			'reply_date'  => $get( 'reply_date' ),
			'source'      => $source,
			// Shared vocabulary (ok | not-yet | spam) — also accepts exported
			// 'approved'/'pending' values for export → re-import round trips.
			'status'      => self::normalize_generic_status( $get( 'status' ) ),
			'verified'    => self::csv_verified( $source ),
			'ip'          => $get( 'ip_address' ),
			'has_video'   => false,
		];
	}

	/**
	 * Judge.me verified-buyer rule: email/sms/purchase-requested sources are
	 * verified buyers, imported sources are not.
	 *
	 * @param string $source Judge.me source string.
	 * @return int 1|0
	 */
	public static function csv_verified( $source ): int {
		$source = strtolower( (string) $source );
		if ( '' === $source ) {
			return 0;
		}
		if ( false !== strpos( $source, 'import' ) ) {
			return 0;
		}
		return preg_match( '/email|sms|purchase|order|verified/', $source ) ? 1 : 0;
	}

	/* ---------------------------------------------------------------------
	 * Product resolution & dedup
	 * ------------------------------------------------------------------ */

	/**
	 * slug => [ id, title ] for all published products (one query per request).
	 *
	 * @return array<string, array{0: int, 1: string}>
	 */
	private static function product_slug_map(): array {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		global $wpdb;

		$map = [];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Read-only lookup on core tables, warmed once per request.
		$rows = $wpdb->get_results(
			"SELECT ID, post_name, post_title FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'"
		);
		foreach ( (array) $rows as $row ) {
			if ( ! isset( $map[ $row->post_name ] ) ) {
				$map[ $row->post_name ] = [ (int) $row->ID, (string) $row->post_title ];
			}
		}
		return $map;
	}

	/**
	 * Shopify product ID => WooCommerce product ID (one query per request).
	 *
	 * @return array<string, int>
	 */
	private static function shopify_id_map(): array {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		global $wpdb;

		$map   = [];
		$pmeta = $wpdb->postmeta;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Read-only lookup on core tables, warmed once per request; no user input in the query.
		$rows  = $wpdb->get_results(
			"SELECT post_id, meta_value FROM {$pmeta} WHERE meta_key IN ('_shopify_object_id', 'shopify_product_id') AND meta_value <> ''"
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		foreach ( (array) $rows as $row ) {
			$key = (string) $row->meta_value;
			if ( ! isset( $map[ $key ] ) ) {
				$map[ $key ] = (int) $row->post_id;
			}
		}
		return $map;
	}

	/**
	 * Product ID => title (derived from the slug map).
	 *
	 * @return array<int, string>
	 */
	private static function product_title_map(): array {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$map = [];
		foreach ( self::product_slug_map() as $entry ) {
			if ( ! isset( $map[ $entry[0] ] ) ) {
				$map[ $entry[0] ] = $entry[1];
			}
		}
		return $map;
	}

	/**
	 * Resolve a WooCommerce product for a Judge.me record.
	 *
	 * Channels (plan §3): manual map → handle == post_name → Shopify ID meta.
	 *
	 * @param string $handle      Shopify product handle.
	 * @param string $shopify_id  Shopify numeric product ID.
	 * @param array  $product_map Manual overrides (handle or id:<id> => product_id).
	 * @return int Product ID (0 = unresolved).
	 */
	public static function resolve_product( $handle, $shopify_id, array $product_map ): int {
		$handle     = trim( (string) $handle );
		$shopify_id = trim( (string) $shopify_id );

		if ( '' !== $handle && isset( $product_map[ $handle ] ) && (int) $product_map[ $handle ] > 0 ) {
			return (int) $product_map[ $handle ];
		}
		if ( '' !== $shopify_id && isset( $product_map[ 'id:' . $shopify_id ] ) && (int) $product_map[ 'id:' . $shopify_id ] > 0 ) {
			return (int) $product_map[ 'id:' . $shopify_id ];
		}

		if ( '' !== $handle ) {
			$slugs = self::product_slug_map();
			if ( isset( $slugs[ $handle ] ) ) {
				return (int) $slugs[ $handle ][0];
			}
		}

		if ( '' !== $shopify_id ) {
			$ids = self::shopify_id_map();
			if ( isset( $ids[ $shopify_id ] ) ) {
				return (int) $ids[ $shopify_id ];
			}
		}

		return 0;
	}

	/**
	 * Resolve a WooCommerce product for a generic CSV record.
	 *
	 * Channels (plan §3, generic variant): manual map by row key → store post
	 * ID → SKU → exact product name (case-insensitive).
	 *
	 * @param array $record    Normalized generic record.
	 * @param array $product_map Manual overrides (row key => product_id).
	 * @return int Product ID (0 = unresolved).
	 */
	public static function resolve_product_generic( array $record, array $product_map ): int {
		$key = (string) ( $record['key'] ?? '' );
		if ( '' !== $key && isset( $product_map[ $key ] ) && (int) $product_map[ $key ] > 0 ) {
			return (int) $product_map[ $key ];
		}

		$titles = self::product_title_map();

		$wp_id = (int) ( $record['product_id_wp'] ?? 0 );
		if ( $wp_id > 0 && isset( $titles[ $wp_id ] ) ) {
			return $wp_id;
		}

		$sku = trim( (string) ( $record['product_sku'] ?? '' ) );
		if ( '' !== $sku && function_exists( 'wc_get_product_id_by_sku' ) ) {
			$by_sku = (int) wc_get_product_id_by_sku( $sku );
			if ( $by_sku > 0 && isset( $titles[ $by_sku ] ) ) {
				return $by_sku;
			}
		}

		$name = trim( (string) ( $record['product_name'] ?? '' ) );
		if ( '' !== $name ) {
			$by_name = self::product_name_lc_map()[ mb_strtolower( $name ) ] ?? 0;
			if ( $by_name > 0 ) {
				return (int) $by_name;
			}
		}

		return 0;
	}

	/**
	 * Lowercased product title => ID (derived from the title map).
	 *
	 * @return array<string, int>
	 */
	private static function product_name_lc_map(): array {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$map = [];
		foreach ( self::product_title_map() as $id => $title ) {
			$lc = mb_strtolower( trim( (string) $title ) );
			if ( '' !== $lc && ! isset( $map[ $lc ] ) ) {
				$map[ $lc ] = (int) $id;
			}
		}
		return $map;
	}

	/**
	 * Dedup guard: is this external review already imported?
	 *
	 * Both marker keys are checked so an exported-then-reimported review
	 * dedups against its original import regardless of the source format.
	 *
	 * @param string $key External key (jm_*, csv_*).
	 * @return int Existing comment ID (0 = not imported yet).
	 */
	public static function find_by_external_key( $key ): int {
		global $wpdb;
		$key = (string) $key;
		if ( '' === $key ) {
			return 0;
		}
		$cm         = $wpdb->commentmeta;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Comment meta dedup lookup, one row.
		$comment_id = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
				"SELECT comment_id FROM {$cm} WHERE meta_key IN ('pvr_judgeme_id', 'pvr_csv_import_id') AND meta_value = %s LIMIT 1",
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$key
			)
		);
		return (int) $comment_id;
	}

	/* ---------------------------------------------------------------------
	 * Review insertion
	 * ------------------------------------------------------------------ */

	/**
	 * Insert one normalized record as a PVR review.
	 *
	 * Uses wp_insert_comment() deliberately: no comment_post action → no
	 * PVR emails/coupons fire for imported reviews; approved inserts still
	 * bump WooCommerce rating transients via wp_update_comment_count().
	 *
	 * @param array $record Normalized record.
	 * @param array $state  Import state (options are read from it).
	 * @return array{outcome: string, comment_id?: int, product_id?: int, error?: string}
	 */
	public static function insert_record( array $record, array $state ): array {
		global $wpdb;

		$is_generic = 'generic' === ( $state['format'] ?? 'judgeme' );
		$meta_key   = $is_generic ? self::META_KEY_CSV : self::META_KEY_JUDGEME;
		$source     = $is_generic ? 'csv' : 'judgeme';

		if ( 'spam' === ( $record['status'] ?? '' ) ) {
			return [ 'outcome' => 'spam' ];
		}

		$rating = (int) ( $record['rating'] ?? 0 );
		if ( $rating < 1 || $rating > 5 ) {
			return [ 'outcome' => 'failed', 'error' => __( 'Invalid rating', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		$content = wp_kses_post( (string) ( $record['body'] ?? '' ) );
		$title   = sanitize_text_field( (string) ( $record['title'] ?? '' ) );
		if ( '' === trim( wp_strip_all_tags( $content ) ) && '' === $title ) {
			return [ 'outcome' => 'failed', 'error' => __( 'Review text is required', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		$product_id = $is_generic
			? self::resolve_product_generic( $record, $state['product_map'] ?? [] )
			: self::resolve_product( $record['handle'] ?? '', $record['shopify_id'] ?? '', $state['product_map'] ?? [] );
		if ( $product_id <= 0 ) {
			return [ 'outcome' => 'unmatched' ];
		}

		$external_id = (string) ( $record['external_id'] ?? '' );
		if ( '' === $external_id ) {
			// Hash on the RESOLVED product: id/sku/name identifiers for the
			// same product must dedup to the same key (export → re-import).
			$external_id = 'csv_' . md5(
				implode(
					'|',
					[
						$product_id,
						$record['email'] ?? '',
						$record['date_ts'] ?? 0,
						$rating,
						substr( (string) ( $record['body'] ?? '' ), 0, 64 ),
					]
				)
			);
		}
		if ( self::find_by_external_key( $external_id ) > 0 ) {
			return [ 'outcome' => 'duplicate' ];
		}

		$approved = '1';
		if ( ( $state['options']['approved'] ?? 'all' ) === 'by_status' ) {
			$approved = 'ok' === ( $record['status'] ?? '' ) ? '1' : '0';
		}

		$comment_data = [
			'comment_post_ID'      => $product_id,
			'comment_author'       => sanitize_text_field( (string) ( $record['name'] ?? '' ) ),
			'comment_author_email' => sanitize_email( (string) ( $record['email'] ?? '' ) ),
			'comment_author_url'   => '',
			'comment_content'      => $content,
			'comment_type'         => 'review',
			'comment_parent'       => 0,
			'user_id'              => 0,
			'comment_approved'     => $approved,
			'comment_meta'         => [
				'rating'     => $rating,
				$meta_key    => $external_id,
			],
		];

		if ( ! empty( $record['ip'] ) ) {
			$comment_data['comment_author_IP'] = substr( sanitize_text_field( (string) $record['ip'] ), 0, 45 );
		}
		if ( '' !== $title ) {
			$comment_data['comment_meta']['title'] = $title;
		}
		if ( ! empty( $record['date_ts'] ) ) {
			$ts = (int) $record['date_ts'];
			// Backdating: both columns must be set together.
			// phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- Server-local comment_date paired with a gmdate() GMT value (WP core does the same in wp_insert_comment()).
			$comment_data['comment_date']     = date( 'Y-m-d H:i:s', $ts );
			$comment_data['comment_date_gmt'] = gmdate( 'Y-m-d H:i:s', $ts );
		}

		$comment_id = wp_insert_comment( $comment_data );
		if ( ! $comment_id ) {
			return [ 'outcome' => 'failed', 'error' => __( 'Failed to save review', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		$is_verified = ! empty( $record['verified'] ) ? 1 : 0;
		$meta_table  = $wpdb->pvr_review_meta;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
		$meta_saved  = $wpdb->query(
			$wpdb->prepare(
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
				"INSERT INTO {$meta_table}
				(comment_id, is_verified_buyer, helpful_yes, helpful_no, source)
				VALUES (%d, %d, 0, 0, %s)",
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$comment_id,
				$is_verified,
				$source
			)
		);
		if ( false === $meta_saved ) {
			wp_delete_comment( $comment_id, true );
			return [ 'outcome' => 'failed', 'error' => __( 'Failed to save review', 'pvr-media-reviews-for-woocommerce' ) ];
		}

		$replied = false;
		if ( ! empty( $record['reply'] ) ) {
			if ( ! class_exists( 'PVREV_Replies' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-replies.php';
			}
			$reply_id = PVREV_Replies::insert_imported_reply( $comment_id, (string) $record['reply'], (string) ( $record['reply_date'] ?? '' ) );
			$replied  = ! is_wp_error( $reply_id );
		}

		return [
			'outcome'    => 'imported',
			'comment_id' => (int) $comment_id,
			'product_id' => $product_id,
			'replied'    => $replied,
		];
	}

	/* ---------------------------------------------------------------------
	 * Import run (one bounded AJAX unit)
	 * ------------------------------------------------------------------ */

	/**
	 * Execute one bounded unit of import work and persist the state.
	 *
	 * Order per unit: drain queued media downloads first, then produce more
	 * records (CSV rows / API page items). State is saved after every unit
	 * and periodically inside it — the dedup guard makes a lost cursor
	 * harmless (re-read rows skip already-inserted reviews).
	 *
	 * @param array $state Import state.
	 * @return array Run summary for the client.
	 */
	public static function run_once( array $state ): array {
		$started = microtime( true );
		$files   = 0;
		$rows    = 0;

		$csv_fh = null;
		if ( 'csv' === $state['mode'] && empty( $state['csv']['eof'] ) ) {
			$csv_fh = self::csv_open( $state );
			if ( is_wp_error( $csv_fh ) ) {
				$state['status'] = 'paused';
				self::save_state( $state );
				return self::run_summary( $state, $csv_fh->get_error_message() );
			}
		}

		$force_error = null;

		while ( microtime( true ) - $started < self::RUN_TIME_BUDGET ) {
			// 1. Media queue has priority — reviews already inserted.
			if ( ! empty( $state['pending_media'] ) ) {
				if ( $files >= self::RUN_MAX_FILES ) {
					break;
				}
				self::drain_one_media_item( $state, $files, $started );
				continue;
			}

			// Preset reply rows drain only after EOF: their parent review may
			// be a later row of the same file.
			if ( ! empty( $state['pending_replies'] ) && ! empty( $state['csv']['eof'] ) ) {
				if ( ! self::drain_pending_replies( $state, $started ) ) {
					break; // Budget spent mid-queue.
				}
				continue;
			}

			// 2. Nothing pending → produce the next record.
			if ( 'csv' === $state['mode'] && empty( $state['csv']['eof'] ) && is_resource( $csv_fh ) ) {
				if ( $rows >= self::RUN_MAX_ROWS ) {
					break;
				}
				$row = self::csv_next_row( $csv_fh, $state );
				if ( false === $row ) {
					$state['csv']['eof'] = true;
					continue;
				}
				if ( null === $row ) {
					continue; // Blank line — offset already advanced.
				}
				++$rows;
				self::consume_csv_row( $row, $state );
				continue;
			}

			if ( 'api' === $state['mode'] ) {
				if ( ! empty( $state['queue'] ) ) {
					$item   = array_shift( $state['queue'] );
					$record = is_array( $item ) ? self::api_item_to_record( $item ) : null;
					if ( $record ) {
						self::consume_record( $record, $state );
					}
					continue;
				}
				if ( empty( $state['api']['done'] ) ) {
					$page  = (int) ( $state['api']['page'] ?? 1 );
					$items = self::api_fetch_page( $page );
					if ( is_wp_error( $items ) ) {
						$force_error = $items;
						break;
					}
					$count = count( $items );
					foreach ( $items as $item ) {
						if ( is_array( $item ) && ! empty( $item['has_published_videos'] ) ) {
							++$state['stats']['videos'];
						}
					}
					$state['queue']       = $items;
					$state['api']['page'] = $page + 1;
					if ( $count < self::PER_PAGE ) {
						$state['api']['done'] = true;
					}
					continue;
				}
			}

			break; // Work exhausted.
		}

		if ( is_resource( $csv_fh ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Reading the uploaded import file.
			fclose( $csv_fh );
		}

		if ( $force_error ) {
			$state['stats']['failed'] = (int) $state['stats']['failed'];
			self::push_error( $state, 0, $force_error->get_error_message() );
			// Rate limits / network hiccups pause instead of failing hard —
			// the client resumes after a delay (or on the next click).
			$state['status'] = 'paused';
			self::save_state( $state );
			$summary         = self::run_summary( $state, $force_error->get_error_message() );
			$data            = $force_error->get_error_data();
			$summary['retry_after'] = is_array( $data ) && ! empty( $data['retry_after'] ) ? (int) $data['retry_after'] : 15;
			$summary['paused_reason'] = $force_error->get_error_code();
			return $summary;
		}

		// Completion check.
		$media_empty   = empty( $state['pending_media'] );
		$replies_empty = empty( $state['pending_replies'] );
		$done          = false;
		if ( 'csv' === $state['mode'] ) {
			$done = ! empty( $state['csv']['eof'] ) && $media_empty && $replies_empty;
		} else {
			$done = ! empty( $state['api']['done'] ) && empty( $state['queue'] ) && $media_empty && $replies_empty;
		}

		if ( $done ) {
			$state['status'] = 'done';
			$state['step']   = 6;
			self::finalize_run( $state );
		}

		self::save_state( $state );
		return self::run_summary( $state );
	}

	/**
	 * Open the CSV at the persisted byte cursor.
	 *
	 * @param array $state Import state.
	 * @return resource|WP_Error File handle.
	 */
	private static function csv_open( array $state ) {
		$path = (string) ( $state['csv']['path'] ?? '' );
		if ( '' === $path || ! file_exists( $path ) ) {
			return new WP_Error( 'pvr_csv_missing', __( 'The uploaded CSV file is no longer available — upload it again.', 'pvr-media-reviews-for-woocommerce' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading the uploaded import file.
		$fh = @fopen( $path, 'rb' );
		if ( ! $fh ) {
			return new WP_Error( 'pvr_csv_open', __( 'Failed to read the uploaded file.', 'pvr-media-reviews-for-woocommerce' ) );
		}
		fseek( $fh, (int) ( $state['csv']['offset'] ?? 0 ) );
		return $fh;
	}

	/**
	 * Read the next CSV row and advance the persisted byte cursor.
	 *
	 * @param resource $fh    File handle.
	 * @param array    $state Import state (cursor updated in place).
	 * @return array|null|false Row, null = blank line, false = EOF.
	 */
	private static function csv_next_row( $fh, array &$state ) {
		$delimiter = (string) ( $state['csv']['delimiter'] ?? ',' );
		while ( ( $row = fgetcsv( $fh, 0, $delimiter, '"', '\\' ) ) !== false ) {
			$state['csv']['offset'] = (int) ftell( $fh );
			if ( null === $row || ( 1 === count( $row ) && ( null === $row[0] || '' === trim( (string) $row[0] ) ) ) ) {
				return null;
			}
			return $row;
		}
		$state['csv']['eof'] = true;
		return false;
	}

	private static function consume_csv_row( array $row, array &$state ) {
		$mapping = $state['mapping'] ?? [];
		$record  = self::row_to_record( $row, $mapping, $state['format'] ?? 'judgeme' );

		// Preset row rules. CusRev exports mix reviews and store replies in
		// one file: rows with parent > 0 are replies and are queued until the
		// whole file is read (their parent review may be a LATER row).
		if ( 'cusrev' === ( $state['preset'] ?? '' ) ) {
			$parent_idx = isset( $mapping['preset_parent'] ) ? (int) $mapping['preset_parent'] : -1;
			$parent     = ( $parent_idx >= 0 && isset( $row[ $parent_idx ] ) ) ? (int) $row[ $parent_idx ] : 0;

			if ( $parent > 0 ) {
				++$state['processed'];
				if ( count( $state['pending_replies'] ) >= self::PENDING_REPLIES_MAX ) {
					self::push_error( $state, $parent, __( 'Reply queue limit reached — reply row skipped.', 'pvr-media-reviews-for-woocommerce' ) );
					return;
				}
				$state['pending_replies'][] = [
					'parent'  => $parent,
					'content' => (string) ( $record['body'] ?? '' ),
					'date_ts' => (int) ( $record['date_ts'] ?? 0 ),
				];
				return;
			}

			// Stable source id → dedup across re-imports + reply linking key.
			$id_idx = isset( $mapping['preset_id'] ) ? (int) $mapping['preset_id'] : -1;
			if ( $id_idx >= 0 && isset( $row[ $id_idx ] ) && is_numeric( $row[ $id_idx ] ) ) {
				$record['external_id'] = 'cr_' . (int) $row[ $id_idx ];
			}
		}

		self::consume_record( $record, $state );
	}

	private static function consume_record( array $record, array &$state ) {
		++$state['processed'];

		$result = self::insert_record( $record, $state );

		switch ( $result['outcome'] ) {
			case 'imported':
				++$state['stats']['imported'];
				if ( ! empty( $result['replied'] ) ) {
					++$state['stats']['replies'];
				}
				if ( ! empty( $result['product_id'] ) && ! in_array( $result['product_id'], $state['products'], true ) ) {
					$state['products'][] = (int) $result['product_id'];
				}
				$import_images = ! empty( $state['options']['import_images'] );
				$images        = ! empty( $record['images'] ) ? array_values( (array) $record['images'] ) : [];
				if ( $import_images && $images && ! empty( $result['comment_id'] ) ) {
					// Respect the module's per-review photo quota — an import
					// must not produce reviews the front-end quota rules reject.
					$max_photos = (int) get_option( 'pvr_max_photos', 5 );
					if ( $max_photos > 0 && count( $images ) > $max_photos ) {
						$images = array_slice( $images, 0, $max_photos );
					}
					$state['pending_media'][] = [
						'comment_id' => (int) $result['comment_id'],
						'product_id' => (int) $result['product_id'],
						'urls'       => $images,
					];
				}
				break;

			case 'duplicate':
				++$state['stats']['duplicates'];
				break;

			case 'unmatched':
				++$state['stats']['unmatched'];
				$key                     = '' !== ( $record['handle'] ?? '' ) ? $record['handle'] : 'id:' . ( $record['shopify_id'] ?? '' );
				$state['unmatched'][ $key ] = ( $state['unmatched'][ $key ] ?? 0 ) + 1;
				break;

			case 'spam':
				++$state['stats']['spam'];
				break;

			default:
				++$state['stats']['failed'];
				self::push_error( $state, $state['processed'], $result['error'] ?? __( 'Failed to save review', 'pvr-media-reviews-for-woocommerce' ) );
		}
	}

	/**
	 * Download one queued media item (or part of it under the file budget).
	 *
	 * @param array $state   Import state (mutated in place).
	 * @param int   $files   Files downloaded in this unit (by reference).
	 * @param float $started Unit start time (microtime).
	 */
	private static function drain_one_media_item( array &$state, &$files, $started ) {
		if ( empty( $state['pending_media'] ) ) {
			return;
		}

		$item   = $state['pending_media'][0];
		$spent  = false;

		while ( ! empty( $item['urls'] ) ) {
			if ( $files >= self::RUN_MAX_FILES || microtime( true ) - $started >= self::RUN_TIME_BUDGET - 1 ) {
				$spent = true;
				break; // Budget spent — keep the remainder queued.
			}

			$url = array_shift( $item['urls'] );
			++$files;

			if ( ! class_exists( 'PVREV_Media' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
			}

			$result = PVREV_Media::import_remote_file( $url, (int) $item['product_id'], (int) $item['comment_id'] );
			if ( is_wp_error( $result ) ) {
				++$state['stats']['media_failed'];
				self::push_error( $state, (int) $item['comment_id'], $result->get_error_message() );
			} else {
				++$state['stats']['media_ok'];
			}
		}

		if ( empty( $item['urls'] ) ) {
			array_shift( $state['pending_media'] );
		} else {
			$state['pending_media'][0] = $item;
		}

		if ( $spent ) {
			return;
		}
	}

	/**
	 * Attach queued preset reply rows to their imported parent reviews.
	 *
	 * Runs only after the CSV is fully read, so a parent review is either
	 * already imported (reply attached, duplicate-safe via content check) or
	 * genuinely missing (counted as an orphan + reported).
	 *
	 * @param array $state   Import state (mutated in place).
	 * @param float $started Unit start time (microtime).
	 * @return bool True when the queue is fully drained within budget.
	 */
	private static function drain_pending_replies( array &$state, $started ) {
		if ( ! class_exists( 'PVREV_Replies' ) ) {
			require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-replies.php';
		}

		while ( ! empty( $state['pending_replies'] ) ) {
			if ( microtime( true ) - $started >= self::RUN_TIME_BUDGET - 1 ) {
				return false;
			}

			$item = $state['pending_replies'][0];
			array_shift( $state['pending_replies'] );

			$content = trim( (string) ( $item['content'] ?? '' ) );
			$parent  = (int) ( $item['parent'] ?? 0 );

			if ( '' === $content ) {
				++$state['stats']['orphan_replies'];
				self::push_error( $state, $parent, __( 'Empty reply row skipped.', 'pvr-media-reviews-for-woocommerce' ) );
				continue;
			}

			$parent_comment_id = self::find_by_external_key( 'cr_' . $parent );
			if ( $parent_comment_id <= 0 ) {
				++$state['stats']['orphan_replies'];
				/* translators: %d: source-file id of the missing parent review */
				self::push_error( $state, $parent, sprintf( __( 'Parent review %d not found in this file — reply skipped.', 'pvr-media-reviews-for-woocommerce' ), $parent ) );
				continue;
			}

			if ( PVREV_Replies::reply_exists( $parent_comment_id, $content ) ) {
				++$state['stats']['duplicates'];
				continue;
			}

			$when = ! empty( $item['date_ts'] )
				// phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- Server-local datetime stored in the replies table (NOW() semantics).
				? date( 'Y-m-d H:i:s', (int) $item['date_ts'] )
				: '';
			$reply_id = PVREV_Replies::insert_imported_reply( $parent_comment_id, $content, $when );
			if ( is_wp_error( $reply_id ) ) {
				++$state['stats']['failed'];
				self::push_error( $state, $parent, $reply_id->get_error_message() );
			} else {
				++$state['stats']['replies'];
			}
		}

		return true;
	}

	private static function push_error( array &$state, $where, $message ) {
		if ( count( $state['errors'] ) >= self::ERRORS_MAX ) {
			return;
		}
		$state['errors'][] = [
			'w' => (int) $where,
			'm' => (string) $message,
		];
	}

	/**
	 * Post-run bookkeeping: refresh WooCommerce rating transients for all
	 * products that received approved reviews (belt and braces — approved
	 * inserts already trigger this per comment).
	 *
	 * @param array $state Import state.
	 */
	private static function finalize_run( array &$state ) {
		if ( ! class_exists( 'WC_Comments' ) ) {
			return;
		}
		foreach ( array_slice( $state['products'], 0, 500 ) as $product_id ) {
			WC_Comments::clear_transients( (int) $product_id );
		}
	}

	/**
	 * Client-facing run summary.
	 *
	 * @param array       $state   Import state.
	 * @param string|null $message Optional notice.
	 * @return array Summary payload.
	 */
	private static function run_summary( array $state, $message = null ): array {
		return [
			'status'       => $state['status'],
			'step'         => (int) $state['step'],
			'processed'    => (int) $state['processed'],
			'total'        => (int) $state['total'],
			'stats'        => $state['stats'],
			'errors_count' => count( $state['errors'] ),
			'pending_left' => count( $state['pending_media'] ) + count( $state['queue'] ) + count( $state['pending_replies'] ),
			'message'      => $message ? (string) $message : '',
		];
	}

	/* ---------------------------------------------------------------------
	 * Rollback
	 * ------------------------------------------------------------------ */

	/**
	 * Delete one batch of imported reviews (and their media/replies/meta).
	 *
	 * @param int $cursor Last deleted comment ID.
	 * @return array { deleted, remaining, cursor }
	 */
	public static function rollback_batch( $cursor = 0 ): array {
		global $wpdb;

		$cursor = absint( $cursor );
		$cm     = $wpdb->commentmeta;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batched rollback cursor query, placeholders prepared below.
		$comment_ids = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe, meta keys are literals.
				"SELECT comment_id FROM {$cm} WHERE meta_key IN ('pvr_judgeme_id', 'pvr_csv_import_id') AND comment_id > %d ORDER BY comment_id ASC LIMIT %d",
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cursor,
				self::ROLLBACK_BATCH
			)
		);

		$deleted  = 0;
		$products = [];

		foreach ( (array) $comment_ids as $comment_id ) {
			$comment_id = (int) $comment_id;
			$comment    = get_comment( $comment_id );
			if ( $comment ) {
				$products[] = (int) $comment->comment_post_ID;
			}

			if ( class_exists( 'PVREV_Media' ) ) {
				$media_rows = PVREV_Media::get_by_comment( $comment_id );
				foreach ( $media_rows as $media_row ) {
					// get_by_comment rows are stdClass objects (prepare_media_item).
					$media_id = 0;
					if ( is_object( $media_row ) && isset( $media_row->id ) ) {
						$media_id = (int) $media_row->id;
					} elseif ( is_array( $media_row ) && isset( $media_row['id'] ) ) {
						$media_id = (int) $media_row['id'];
					}
					if ( $media_id > 0 ) {
						PVREV_Media::delete( $media_id, $comment_id );
					}
				}
			}

			$replies_table = $wpdb->pvr_replies;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
					"DELETE FROM {$replies_table} WHERE comment_id = %d",
					// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$comment_id
				)
			);

			$review_meta = $wpdb->pvr_review_meta;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
					"DELETE FROM {$review_meta} WHERE comment_id = %d",
					// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$comment_id
				)
			);

			wp_delete_comment( $comment_id, true );
			++$deleted;
			$cursor = $comment_id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remaining rollback count.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remaining rollback count, meta keys are literals.
		$remaining = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
				"SELECT COUNT(1) FROM {$cm} WHERE meta_key IN ('pvr_judgeme_id', 'pvr_csv_import_id') AND comment_id > %d",
				$cursor
			)
		);

		if ( $deleted > 0 && class_exists( 'WC_Comments' ) ) {
			foreach ( array_unique( array_filter( $products ) ) as $product_id ) {
				WC_Comments::clear_transients( (int) $product_id );
			}
		}

		return [
			'deleted'   => $deleted,
			'remaining' => $remaining,
			'cursor'    => (int) $cursor,
		];
	}

	/* ---------------------------------------------------------------------
	 * AJAX handlers
	 * ------------------------------------------------------------------ */

	public static function ajax_upload_csv() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are verified by guard().

		$format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'judgeme';
		if ( ! in_array( $format, [ 'judgeme', 'generic' ], true ) ) {
			$format = 'judgeme';
		}

		$preset = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		$registry = self::import_presets();
		// Presets are a generic-CSV feature only.
		if ( 'generic' !== $format || ! isset( $registry[ $preset ] ) ) {
			$preset = '';
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated via wp_check_filetype() and handled by store_uploaded_csv().
		$file = isset( $_FILES['csv'] ) ? $_FILES['csv'] : null;
		$analysis = self::store_uploaded_csv( $file, $format );
		if ( is_wp_error( $analysis ) ) {
			wp_send_json_error( [ 'message' => $analysis->get_error_message() ], 400 );
		}

		$suggested = self::suggest_mapping( $analysis['columns'], $format, $preset );

		$state             = self::get_state();
		$state             = array_merge( self::default_state(), [ 'product_map' => $state['product_map'] ?? [] ] );
		$state['mode']     = 'csv';
		$state['format']   = $format;
		$state['preset']   = $preset;
		$state['csv']      = [
			'path'         => $analysis['path'],
			'delimiter'    => $analysis['delimiter'],
			'offset'       => (int) $analysis['start_offset'],
			'start_offset' => (int) $analysis['start_offset'],
			'eof'          => false,
		];
		$state['analysis'] = [
			'columns'   => $analysis['columns'],
			'preview'   => $analysis['preview'],
			'handles'   => $analysis['handles'],
			'suggested' => $suggested,
		];
		$state['mapping'] = $suggested;
		$state['total']   = (int) $analysis['total'];
		$state['status']  = 'idle';
		$state['step']    = 2;
		self::save_state( $state );

		wp_send_json_success(
			[
				'step'      => 2,
				'format'    => $format,
				'preset'    => $preset,
				'columns'   => $analysis['columns'],
				'preview'   => $analysis['preview'],
				'total'     => (int) $analysis['total'],
				'mapping'   => $suggested,
				'handles'   => count( $analysis['handles'] ),
			]
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	public static function ajax_connect_api() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are verified by guard().

		$domain = isset( $_POST['shop_domain'] ) ? sanitize_text_field( wp_unslash( $_POST['shop_domain'] ) ) : '';
		$token  = isset( $_POST['api_token'] ) ? sanitize_text_field( wp_unslash( $_POST['api_token'] ) ) : '';

		// Allow "already saved" reconnection: empty token keeps the stored one.
		if ( '' === $token ) {
			$token = (string) get_option( self::TOKEN_OPTION, '' );
		}

		$count = self::api_connect( $domain, $token );
		if ( is_wp_error( $count ) ) {
			wp_send_json_error( [ 'message' => $count->get_error_message() ], 400 );
		}

		$state            = self::get_state();
		$state            = array_merge( self::default_state(), [ 'product_map' => $state['product_map'] ?? [] ] );
		$state['mode']    = 'api';
		$state['api']     = [
			'page' => 1,
			'done' => false,
		];
		$state['total']   = $count;
		$state['status']  = 'idle';
		// API mode has no CSV columns — product mapping runs on the fly,
		// the report lists unmatched handles (plan §3, API-channel note).
		$state['step']    = 4;
		self::save_state( $state );

		wp_send_json_success(
			[
				'step'  => 4,
				'count' => $count,
			]
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Validate a column mapping before it is stored (pure — unit tested).
	 *
	 * @param array<string,int> $mapping field => column index.
	 * @param string            $format  judgeme | generic.
	 * @param string            $preset  Preset id ('' = none).
	 * @return string|null Error message, null = valid.
	 */
	public static function validate_mapping( array $mapping, $format, $preset = '' ) {
		$is_generic = 'generic' === $format;

		$rating_mapped  = ( $mapping['rating'] ?? -1 ) >= 0;
		$content_mapped = $is_generic
			? ( ( $mapping['body'] ?? -1 ) >= 0 || ( $mapping['title'] ?? -1 ) >= 0 )
			: ( ( $mapping['body'] ?? -1 ) >= 0 );
		$product_mapped = $is_generic
			? ( ( $mapping['product_id'] ?? -1 ) >= 0 || ( $mapping['product_sku'] ?? -1 ) >= 0 || ( $mapping['product_name'] ?? -1 ) >= 0 )
			: ( ( $mapping['product_handle'] ?? -1 ) >= 0 || ( $mapping['product_id'] ?? -1 ) >= 0 || ( $mapping['product_url'] ?? -1 ) >= 0 );

		if ( ! $product_mapped ) {
			return $is_generic
				? __( 'Map a product column (store ID, SKU or name) to continue.', 'pvr-media-reviews-for-woocommerce' )
				: __( 'Map a product column (handle, ID or URL) to continue.', 'pvr-media-reviews-for-woocommerce' );
		}
		if ( ! $rating_mapped || ! $content_mapped ) {
			return $is_generic
				? __( 'Map the review body (or title) and rating columns to continue.', 'pvr-media-reviews-for-woocommerce' )
				: __( 'Map the review body and rating columns to continue.', 'pvr-media-reviews-for-woocommerce' );
		}

		// The CusRev preset relies on the parent column to tell reviews from
		// reply rows — without it reply rows would be imported as reviews.
		$registry = self::import_presets();
		if ( '' !== $preset && isset( $registry[ $preset ] ) ) {
			foreach ( $registry[ $preset ]['fields'] as $preset_field => $preset_def ) {
				if ( ! empty( $preset_def['required'] ) && ( $mapping[ $preset_field ] ?? -1 ) < 0 ) {
					/* translators: %s: preset label, e.g. CusRev (Customer Reviews) */
					return sprintf( __( 'Map the parent ID column (0 = review, greater than 0 = reply) to continue for %s.', 'pvr-media-reviews-for-woocommerce' ), $registry[ $preset ]['label'] );
				}
			}
		}

		return null;
	}

	public static function ajax_save_mapping() {
		self::guard();

		$state   = self::get_state();
		$format  = 'generic' === ( $state['format'] ?? 'judgeme' ) ? 'generic' : 'judgeme';
		$preset  = (string) ( $state['preset'] ?? '' );

		$raw_mapping = self::post_map( 'mapping' );
		$mapping     = [];
		foreach ( self::field_defs( $format, $preset ) as $field => $def ) {
			$idx               = isset( $raw_mapping[ $field ] ) ? (int) $raw_mapping[ $field ] : -1;
			$mapping[ $field ] = $idx;
		}

		$validation_error = self::validate_mapping( $mapping, $format, $preset );
		if ( null !== $validation_error ) {
			wp_send_json_error( [ 'message' => $validation_error ], 400 );
		}

		$state['mapping'] = $mapping;
		$state['step']    = 3;
		self::save_state( $state );

		wp_send_json_success(
			[
				'step'    => 3,
				'handles' => self::render_handle_rows( $state ),
			]
		);
	}

	public static function ajax_save_products() {
		self::guard();

		$raw_map     = self::post_map( 'product_map' );
		$product_map = [];
		foreach ( $raw_map as $key => $product_id ) {
			$key        = sanitize_text_field( (string) $key );
			$product_id = absint( $product_id );
			if ( '' !== $key && $product_id > 0 ) {
				$product_map[ $key ] = $product_id;
			}
		}

		$state               = self::get_state();
		$state['product_map'] = $product_map;
		$state['step']       = 4;
		$state['status']     = 'idle';
		self::save_state( $state );

		$rows = self::render_handle_rows( $state );
		wp_send_json_success(
			[
				'step'     => 4,
				'stats'    => self::mapping_stats( $rows ),
				'resolved' => count( $product_map ),
			]
		);
	}

	public static function ajax_goto() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are verified by guard().

		$step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 1;
		$state = self::get_state();

		if ( 'running' === $state['status'] ) {
			wp_send_json_error( [ 'message' => __( 'The import is running — stop it first.', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
		}

		$allowed = 1 === $step
			|| ( 2 === $step && 'csv' === $state['mode'] && ! empty( $state['analysis'] ) )
			|| ( 3 === $step && ( ! empty( $state['analysis'] ) || 'api' === $state['mode'] ) )
			|| ( 4 === $step && ( 'api' === $state['mode'] || ! empty( $state['mapping'] ) ) );

		if ( ! $allowed ) {
			wp_send_json_error( [ 'message' => __( 'Invalid wizard step.', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
		}

		$state['step']   = $step;
		$state['status'] = 'idle';
		self::save_state( $state );

		wp_send_json_success( [ 'step' => $step ] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	public static function ajax_start() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are verified by guard().

		$state = self::get_state();

		// Resume a paused run without touching the cursor.
		if ( 'paused' === $state['status'] ) {
			$state['status'] = 'running';
			$state['step']   = 5;
			self::save_state( $state );
			wp_send_json_success( [ 'step' => 5, 'status' => 'running', 'resume' => true ] + self::run_summary( $state ) );
		}

		$is_csv = 'csv' === $state['mode'];
		if ( $is_csv && ( empty( $state['csv']['path'] ) || empty( $state['mapping'] ) ) ) {
			wp_send_json_error( [ 'message' => __( 'Upload and map a CSV file first.', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
		}
		if ( ! $is_csv ) {
			$domain = (string) get_option( self::DOMAIN_OPTION, '' );
			$token  = (string) get_option( self::TOKEN_OPTION, '' );
			if ( '' === $domain || '' === $token ) {
				wp_send_json_error( [ 'message' => __( 'Connect to Judge.me first.', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}
		}

		$approved = isset( $_POST['approved'] ) ? sanitize_key( wp_unslash( $_POST['approved'] ) ) : 'all';
		if ( ! in_array( $approved, [ 'all', 'by_status' ], true ) ) {
			$approved = 'all';
		}
		$import_images = isset( $_POST['import_images'] ) ? absint( $_POST['import_images'] ) : 1;

		// Fresh run: reset cursors/stats, keep mapping/options/report inputs.
		if ( $is_csv ) {
			$state['csv']['offset'] = (int) ( $state['csv']['start_offset'] ?? 0 );
			$state['csv']['eof']    = false;
		} else {
			$state['api'] = [ 'page' => 1, 'done' => false ];
		}
		$state['queue']          = [];
		$state['pending_media']  = [];
		$state['pending_replies'] = [];
		$state['stats']          = self::default_state()['stats'];
		$state['errors']        = [];
		$state['unmatched']     = [];
		$state['products']      = [];
		$state['processed']     = 0;
		$state['options']       = [
			'approved'      => $approved,
			'import_images' => $import_images ? 1 : 0,
		];
		$state['status'] = 'running';
		$state['step']   = 5;
		self::save_state( $state );

		wp_send_json_success( [ 'step' => 5, 'status' => 'running' ] + self::run_summary( $state ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	public static function ajax_run() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are verified by guard().

		$state = self::get_state();

		if ( isset( $_POST['stop'] ) && absint( $_POST['stop'] ) ) {
			if ( 'running' === $state['status'] ) {
				$state['status'] = 'paused';
				self::save_state( $state );
			}
			wp_send_json_success( self::run_summary( $state ) );
		}

		if ( 'running' !== $state['status'] ) {
			wp_send_json_success( self::run_summary( $state ) );
		}

		$summary = self::run_once( $state );
		wp_send_json_success( $summary );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	public static function ajax_rollback() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are verified by guard().

		$cursor = isset( $_POST['cursor'] ) ? absint( $_POST['cursor'] ) : 0;
		$result = self::rollback_batch( $cursor );

		if ( 0 === $result['remaining'] ) {
			self::reset_state( true );
		}

		wp_send_json_success( $result );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	public static function ajax_reset() {
		self::guard();

		self::reset_state( true );
		wp_send_json_success( [ 'step' => 1 ] );
	}

	/* ---------------------------------------------------------------------
	 * Render context (tab template)
	 * ------------------------------------------------------------------ */

	/**
	 * Resolve current wizard step from state.
	 *
	 * @param array $state Import state.
	 * @return int 1..6
	 */
	public static function current_step( array $state ): int {
		if ( 'running' === $state['status'] || 'paused' === $state['status'] ) {
			return 5;
		}
		if ( 'done' === $state['status'] ) {
			return 6;
		}
		return max( 1, min( 4, (int) ( $state['step'] ?: 1 ) ) );
	}

	/**
	 * Handle rows for the manual product-mapping table (step 3), with the
	 * current auto-resolution status per handle.
	 *
	 * @param array $state Import state.
	 * @return array<int, array{key: string, handle: string, count: int, product_id: int, product_title: string}>
	 */
	public static function render_handle_rows( array $state ): array {
		$rows        = [];
		$product_map = $state['product_map'] ?? [];
		$entries     = $state['analysis']['handles'] ?? [];

		// API mode has no pre-scan: after a run, offer the unmatched keys
		// collected in the report as the manual mapping rows.
		if ( empty( $entries ) && ! empty( $state['unmatched'] ) ) {
			foreach ( $state['unmatched'] as $key => $count ) {
				$key     = (string) $key;
				$is_id   = 0 === strpos( $key, 'id:' );
				$entries[] = [
					'key'        => $key,
					'handle'     => $is_id ? '' : $key,
					'shopify_id' => $is_id ? substr( $key, 3 ) : '',
					'count'      => (int) $count,
				];
			}
		}

		$is_generic = 'generic' === ( $state['format'] ?? 'judgeme' );

		foreach ( $entries as $entry ) {
			$key        = (string) ( $entry['key'] ?? '' );
			$handle     = (string) ( $entry['handle'] ?? '' );
			$shopify_id = (string) ( $entry['shopify_id'] ?? '' );

			if ( $is_generic ) {
				$ref = [
					'key'           => $key,
					'product_id_wp' => (string) ( $entry['product_id'] ?? '' ),
					'product_sku'   => (string) ( $entry['product_sku'] ?? '' ),
					'product_name'  => (string) ( $entry['product_name'] ?? '' ),
				];
				$product_id = self::resolve_product_generic( $ref, $product_map );
				$manual     = isset( $product_map[ $key ] ) && (int) $product_map[ $key ] > 0;
				$handle     = $key;
			} else {
				$product_id = self::resolve_product( $handle, $shopify_id, $product_map );
				$manual     = ( '' !== $handle && isset( $product_map[ $handle ] ) )
					|| ( '' !== $shopify_id && isset( $product_map[ 'id:' . $shopify_id ] ) );
			}

			$title = '';
			if ( $product_id > 0 ) {
				$titles = self::product_title_map();
				$title  = $titles[ $product_id ] ?? (string) get_the_title( $product_id );
			}

			$rows[] = [
				'key'           => $key,
				'handle'        => $handle,
				'count'         => (int) ( $entry['count'] ?? 0 ),
				'product_id'    => $product_id,
				'product_title' => $title,
				'manual'        => $manual,
			];
		}

		// Unresolved rows need attention first — the template caps the table
		// for very large catalogs, stats always use the full list.
		usort(
			$rows,
			static function ( $a, $b ) {
				$rank = static function ( $r ) {
					if ( empty( $r['product_id'] ) ) {
						return 0;
					}
					return ! empty( $r['manual'] ) ? 1 : 2;
				};
				return $rank( $a ) <=> $rank( $b );
			}
		);
		return $rows;
	}

	/**
	 * Auto/manual mapping statistics for step 3/4 headers.
	 *
	 * @param array $rows Rows from render_handle_rows().
	 * @return array{total: int, manual: int, auto: int, unresolved: int}
	 */
	public static function mapping_stats( array $rows ): array {
		$stats = [ 'total' => count( $rows ), 'manual' => 0, 'auto' => 0, 'unresolved' => 0 ];

		foreach ( $rows as $row ) {
			if ( ! empty( $row['product_id'] ) ) {
				if ( ! empty( $row['manual'] ) ) {
					++$stats['manual'];
				} else {
					++$stats['auto'];
				}
			} else {
				++$stats['unresolved'];
			}
		}
		return $stats;
	}

	/**
	 * Render the Import Reviews wizard tab.
	 */
	public static function render_tab() {
		$state = self::get_state();
		$step  = self::current_step( $state );

		$handle_rows = self::render_handle_rows( $state );
		$table_rows  = count( $handle_rows ) > 1000 ? array_slice( $handle_rows, 0, 1000 ) : $handle_rows;

		$context = [
			'step'              => $step,
			'state'             => $state,
			'mode'              => (string) ( $state['mode'] ?: 'csv' ),
			'format'            => (string) ( $state['format'] ?: 'judgeme' ),
			'preset'            => (string) ( $state['preset'] ?: '' ),
			'presets'           => self::import_presets(),
			'api_domain'        => (string) get_option( self::DOMAIN_OPTION, '' ),
			'api_connected'     => '' !== (string) get_option( self::DOMAIN_OPTION, '' ) && '' !== (string) get_option( self::TOKEN_OPTION, '' ),
			'columns'           => $state['analysis']['columns'] ?? [],
			'preview'           => $state['analysis']['preview'] ?? [],
			'mapping'           => $state['mapping'] ?: ( $state['analysis']['suggested'] ?? [] ),
			'handle_rows'       => $table_rows,
			'handle_rows_total' => count( $handle_rows ),
			'mapping_stats'     => self::mapping_stats( $handle_rows ),
			'total'             => (int) ( $state['total'] ?: 0 ),
		];

		include PVREV_PLUGIN_DIR . 'admin/templates/judgeme-import.php';
	}
}
