<?php
/**
 * PVREV_Export_Reviews — stream all PVR reviews to a CSV file.
 *
 * Column set is EXACTLY the generic CSV import mapping (see
 * PVREV_Import_JudgeMe::mapping_candidates( 'generic' )), so an exported
 * file re-imports through the Import Reviews wizard without manual mapping.
 *
 * Free-core admin feature: Settings → Import / Export → Reviews sub-tab,
 * download via admin-post.php?action=pvr_export_reviews.
 */

defined( 'ABSPATH' ) || exit;

class PVREV_Export_Reviews {

	const BATCH = 100;

	/**
	 * CSV header — must stay in sync with the generic import candidates.
	 *
	 * @var string[]
	 */
	const HEADER = [
		'product_id',
		'sku',
		'product_name',
		'rating',
		'title',
		'review_body',
		'review_date',
		'reviewer_name',
		'reviewer_email',
		'status',
		'ip_address',
		'picture_urls',
		'reply',
		'reply_date',
	];

	public static function init() {
		add_action( 'admin_post_pvr_export_reviews', [ __CLASS__, 'handle_download' ] );
	}

	/**
	 * Export card for the Reviews sub-tab (no nested <form>: the card lives
	 * inside the settings form — the download is a plain nonce URL).
	 */
	public static function render_card() {
		$base = wp_nonce_url( admin_url( 'admin-post.php?action=pvr_export_reviews' ), 'pvr_export_reviews' );
		?>
		<p class="pvr-section-label"><?php esc_html_e( 'Export', 'pvr-media-reviews-for-woocommerce' ); ?></p>

		<div class="pvr-card">
			<p class="pvr-card-title"><?php esc_html_e( 'Export Reviews', 'pvr-media-reviews-for-woocommerce' ); ?></p>
			<div class="pvr-row" style="display: block;">
				<p style="margin: 0 0 12px; color: #666;">
					<?php esc_html_e( 'Download reviews as a CSV file. The columns match the reviews import — the file can be re-imported without mapping anything manually.', 'pvr-media-reviews-for-woocommerce' ); ?>
				</p>
				<div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
					<label style="display: flex; gap: 8px; align-items: center; font-size: 13px; color: #333;">
						<span><?php esc_html_e( 'Status', 'pvr-media-reviews-for-woocommerce' ); ?></span>
						<select class="pvr-export-status-select" data-base="<?php echo esc_url( $base ); ?>">
							<option value=""><?php esc_html_e( 'All statuses', 'pvr-media-reviews-for-woocommerce' ); ?></option>
							<option value="approved"><?php esc_html_e( 'Approved', 'pvr-media-reviews-for-woocommerce' ); ?></option>
							<option value="pending"><?php esc_html_e( 'Pending', 'pvr-media-reviews-for-woocommerce' ); ?></option>
							<option value="spam"><?php esc_html_e( 'Spam', 'pvr-media-reviews-for-woocommerce' ); ?></option>
						</select>
					</label>
					<a href="<?php echo esc_url( $base ); ?>"
						class="pvr-btn pvr-btn-primary pvr-export-link"
						data-base="<?php echo esc_url( $base ); ?>">
						<?php esc_html_e( 'Export Reviews (CSV)', 'pvr-media-reviews-for-woocommerce' ); ?>
					</a>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Map a WP comment_approved value to the exported status vocabulary.
	 *
	 * @param string $approved comment_approved column value.
	 * @return string approved | pending | spam | raw value.
	 */
	public static function status_label( $approved ): string {
		$approved = (string) $approved;
		if ( '1' === $approved ) {
			return 'approved';
		}
		if ( '0' === $approved ) {
			return 'pending';
		}
		return '' !== $approved ? $approved : 'pending';
	}

	/**
	 * Guard a CSV cell against spreadsheet formula injection (OWASP): a value
	 * starting with =, +, -, @, TAB or CR gets a leading apostrophe.
	 *
	 * @param mixed $value Raw cell value.
	 * @return string Safe cell.
	 */
	public static function sanitize_csv_cell( $value ): string {
		$value = (string) $value;
		if ( '' !== $value && false !== strpbrk( $value[0], "=+-@\t\r" ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Build one export row (pure assembly — tested directly).
	 *
	 * @param object $comment   WP comment row.
	 * @param string $rating    Rating meta value.
	 * @param string $title     Title meta value.
	 * @param string[] $photo_urls Ordered photo URLs for the comment.
	 * @param array  $reply     Store reply ['content','created_at'] or [].
	 * @param array  $product   ['id','sku','name'].
	 * @return string[] CSV cells (already guarded).
	 */
	public static function build_row( $comment, $rating, $title, array $photo_urls, array $reply, array $product ): array {
		$cells = [
			$product['id'] ?? '',
			$product['sku'] ?? '',
			$product['name'] ?? '',
			$rating,
			$title,
			$comment->comment_content ?? '',
			$comment->comment_date ?? '',
			$comment->comment_author ?? '',
			$comment->comment_author_email ?? '',
			self::status_label( $comment->comment_approved ?? '0' ),
			$comment->comment_author_IP ?? '',
			implode( ', ', $photo_urls ),
			$reply['content'] ?? '',
			$reply['created_at'] ?? '',
		];

		return array_map( [ __CLASS__, 'sanitize_csv_cell' ], $cells );
	}

	/**
	 * Stream the CSV download (keyset pagination, constant memory).
	 */
	public static function handle_download() {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'pvr_export_reviews' ) ) {
			wp_die( esc_html__( 'Security check failed', 'pvr-media-reviews-for-woocommerce' ), '', 403 );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ), '', 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified above; status is whitelisted below.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		if ( ! in_array( $status, [ '', 'approved', 'pending', 'spam' ], true ) ) {
			$status = '';
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_set_time_limit, Squiz.PHP.DiscouragedFunctions.Discouraged -- Long exports must not hit the PHP limit mid-file.
		@set_time_limit( 300 );
		nocache_headers();
		$filename = 'pvr-reviews-' . gmdate( 'Ymd-His' ) . ( '' !== $status ? '-' . $status : '' ) . '.csv';
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;

		$out = $wp_filesystem->fopen( 'php://output', 'w' );
		if ( ! $out ) {
			wp_die( esc_html__( 'Failed to open the output stream.', 'pvr-media-reviews-for-woocommerce' ), '', 500 );
		}
		$wp_filesystem->fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM — opens cleanly in Excel; the import strips it.
		fputcsv( $out, self::HEADER, ',', '"', '\\' );

		global $wpdb;

		// The comparison operator and the value come from a fixed whitelist —
		// only the values themselves are placeholders.
		$approved_op    = '=';
		$approved_value = '1';
		if ( 'approved' === $status ) {
			$approved_op    = '=';
			$approved_value = '1';
		} elseif ( 'pending' === $status ) {
			$approved_op    = '=';
			$approved_value = '0';
		} elseif ( 'spam' === $status ) {
			$approved_op    = '=';
			$approved_value = 'spam';
		} else {
			$approved_op    = '<>';
			$approved_value = 'trash';
		}

		$comments_table = $wpdb->comments;
		$cursor         = 0;

		do {
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and comparison operator are built above from a whitelist.
			$sql = $wpdb->prepare(
				"SELECT * FROM {$comments_table} WHERE comment_type = %s AND comment_ID > %d AND comment_approved {$approved_op} %s ORDER BY comment_ID ASC LIMIT %d",
				'review',
				$cursor,
				$approved_value,
				self::BATCH
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is prepared above, uncacheable by design.
			$rows = (array) $wpdb->get_results( $sql );
			if ( empty( $rows ) ) {
				break;
			}

			$details = self::fetch_details( $rows );
			foreach ( $rows as $comment ) {
				$comment_id = (int) $comment->comment_ID;
				$photo_urls = $details['photos'][ $comment_id ] ?? [];
				$reply      = $details['replies'][ $comment_id ] ?? [];
				$rating     = $details['ratings'][ $comment_id ] ?? '';
				$title      = $details['titles'][ $comment_id ] ?? '';
				$pid        = (int) $comment->comment_post_ID;
				$product    = [
					'id'   => $pid,
					'sku'  => $details['skus'][ $pid ] ?? '',
					'name' => $details['names'][ $pid ] ?? '',
				];

				fputcsv( $out, self::build_row( $comment, $rating, $title, $photo_urls, $reply, $product ), ',', '"', '\\' );
				$cursor = $comment_id;
			}

			@flush();
		} while ( count( $rows ) === self::BATCH );

		$wp_filesystem->fclose( $out );
		exit;
	}

	/**
	 * Batch-fetch meta, photos, replies and product data for one page of
	 * comments (6 queries per batch instead of 4 queries per review).
	 *
	 * @param array $rows Comment rows (objects).
	 * @return array{ratings: array<int,string>, titles: array<int,string>, photos: array<int,string[]>, replies: array<int,array>, skus: array<int,string>, names: array<int,string>}
	 */
	private static function fetch_details( array $rows ): array {
		global $wpdb;

		$details = [
			'ratings' => [],
			'titles'  => [],
			'photos'  => [],
			'replies' => [],
			'skus'    => [],
			'names'   => [],
		];

		$ids = [];
		foreach ( $rows as $row ) {
			$ids[] = (int) $row->comment_ID;
		}
		if ( empty( $ids ) ) {
			return $details;
		}

		$ids_sql = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// Rating + title meta.
		$cm = $wpdb->commentmeta;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholder list built from integer comment IDs, table name from $wpdb->prefix is safe.
		$sql = $wpdb->prepare(
			"SELECT comment_id, meta_key, meta_value FROM {$cm} WHERE comment_id IN ({$ids_sql}) AND meta_key IN ('rating', 'title')",
			$ids
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is prepared above, uncacheable by design.
		$meta_rows = (array) $wpdb->get_results( $sql );
		foreach ( $meta_rows as $meta_row ) {
			if ( 'rating' === $meta_row->meta_key ) {
				$details['ratings'][ (int) $meta_row->comment_id ] = (string) $meta_row->meta_value;
			} elseif ( 'title' === $meta_row->meta_key ) {
				$details['titles'][ (int) $meta_row->comment_id ] = (string) $meta_row->meta_value;
			}
		}

		if ( ! class_exists( 'PVREV_Media' ) ) {
			require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
		}

		// Photos in display order.
		$media = $wpdb->pvr_media;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholder list built from integer comment IDs, table name from $wpdb->prefix is safe.
		$sql = $wpdb->prepare(
			"SELECT comment_id, file_path FROM {$media} WHERE comment_id IN ({$ids_sql}) AND type = 'photo' ORDER BY comment_id ASC, sort_order ASC, id ASC",
			$ids
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is prepared above, uncacheable by design.
		$photo_rows = (array) $wpdb->get_results( $sql );
		foreach ( $photo_rows as $photo_row ) {
			$details['photos'][ (int) $photo_row->comment_id ][] = PVREV_Media::get_media_url( (string) $photo_row->file_path );
		}

		// Store-owner replies (oldest first — the first one is exported).
		$replies = $wpdb->pvr_replies;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholder list built from integer comment IDs, table name from $wpdb->prefix is safe.
		$sql = $wpdb->prepare(
			"SELECT comment_id, content, created_at, is_store_owner FROM {$replies} WHERE comment_id IN ({$ids_sql}) AND status = 'approved' AND is_store_owner = 1 ORDER BY comment_id ASC, created_at ASC",
			$ids
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is prepared above, uncacheable by design.
		$reply_rows = (array) $wpdb->get_results( $sql );
		foreach ( $reply_rows as $reply_row ) {
			$cid = (int) $reply_row->comment_id;
			if ( ! isset( $details['replies'][ $cid ] ) ) {
				$details['replies'][ $cid ] = [
					'content'    => (string) $reply_row->content,
					'created_at' => (string) $reply_row->created_at,
				];
			}
		}

		// Product titles + SKUs (only real product IDs).
		$product_ids = array_values( array_unique( array_filter( array_map( static function ( $row ) {
			return (int) $row->comment_post_ID;
		}, $rows ) ) ) );

		if ( ! empty( $product_ids ) ) {
			$pids_sql = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
			$posts    = $wpdb->posts;
			$postmeta = $wpdb->postmeta;

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholder list built from integer product IDs, table names from $wpdb->prefix are safe.
			$sql = $wpdb->prepare(
				"SELECT ID, post_title FROM {$posts} WHERE ID IN ({$pids_sql})",
				$product_ids
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is prepared above, uncacheable by design.
			$post_rows = (array) $wpdb->get_results( $sql );
			foreach ( $post_rows as $post_row ) {
				$details['names'][ (int) $post_row->ID ] = (string) $post_row->post_title;
			}

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholder list built from integer product IDs, table names from $wpdb->prefix are safe.
			$sql = $wpdb->prepare(
				"SELECT post_id, meta_value FROM {$postmeta} WHERE meta_key = '_sku' AND post_id IN ({$pids_sql})",
				$product_ids
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is prepared above, uncacheable by design.
			$sku_rows = (array) $wpdb->get_results( $sql );
			foreach ( $sku_rows as $sku_row ) {
				$details['skus'][ (int) $sku_row->post_id ] = (string) $sku_row->meta_value;
			}
		}

		return $details;
	}
}
