<?php
/**
 * Settings → Import Reviews wizard (Judge.me).
 *
 * Rendered by PVREV_Import_JudgeMe::render_tab(); all interactivity lives
 * in admin/js/pvr-admin.js (initSettingsTabHandlers binding). Controls in
 * this template carry NO name attributes on purpose: the tab content is
 * injected into the settings form, and unnamed controls stay out of its
 * dirty-check snapshot.
 *
 * @package PVR
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$ctx        = $context;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$jm_step    = (int) ( $ctx['step'] ?? 1 );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$jm_state   = $ctx['state'];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$jm_mode    = (string) ( $ctx['mode'] ?? 'csv' );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$jm_format  = (string) ( $ctx['format'] ?? 'judgeme' );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$jm_preset  = (string) ( $ctx['preset'] ?? '' );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$jm_presets = is_array( $ctx['presets'] ?? null ) ? $ctx['presets'] : [];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$jm_fields  = PVREV_Import_JudgeMe::field_defs( $jm_format, $jm_preset );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$jm_is      = static function ( $n ) use ( $jm_step ) {
	return (int) $n === $jm_step ? '' : ' hidden';
};
?>
<p class="pvr-section-label"><?php esc_html_e( 'Import Reviews', 'pvr-media-reviews-for-woocommerce' ); ?></p>

<div class="pvr-card pvr-judgeme-import" id="pvr-judgeme-import" data-step="<?php echo esc_attr( $jm_step ); ?>">

	<ol class="pvr-jm-steps">
		<li data-ind="1" class="<?php echo 1 === $jm_step ? 'is-active' : ( $jm_step > 1 ? 'is-done' : '' ); ?>"><?php esc_html_e( 'Source', 'pvr-media-reviews-for-woocommerce' ); ?></li>
		<li data-ind="2" class="<?php echo 2 === $jm_step ? 'is-active' : ( $jm_step > 2 ? 'is-done' : '' ); ?>"><?php esc_html_e( 'Columns', 'pvr-media-reviews-for-woocommerce' ); ?></li>
		<li data-ind="3" class="<?php echo 3 === $jm_step ? 'is-active' : ( $jm_step > 3 ? 'is-done' : '' ); ?>"><?php esc_html_e( 'Products', 'pvr-media-reviews-for-woocommerce' ); ?></li>
		<li data-ind="4" class="<?php echo 4 === $jm_step ? 'is-active' : ( $jm_step > 4 ? 'is-done' : '' ); ?>"><?php esc_html_e( 'Options', 'pvr-media-reviews-for-woocommerce' ); ?></li>
		<li data-ind="5" class="<?php echo 5 === $jm_step ? 'is-active' : ( $jm_step > 5 ? 'is-done' : '' ); ?>"><?php esc_html_e( 'Import', 'pvr-media-reviews-for-woocommerce' ); ?></li>
		<li data-ind="6" class="<?php echo 6 === $jm_step ? 'is-active' : ''; ?>"><?php esc_html_e( 'Report', 'pvr-media-reviews-for-woocommerce' ); ?></li>
	</ol>

	<?php /* ---------------------------------------------------------------- */ ?>
	<section class="pvr-jm-step" data-step="1"<?php echo $jm_is( 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper above. ?>>

		<div class="pvr-jm-source-toggle">
			<button type="button" class="pvr-jm-toggle<?php echo 'csv' === $jm_mode && 'judgeme' === $jm_format ? ' is-active' : ''; ?>" data-role="jm-source" data-source="csv" data-format="judgeme">
				<?php esc_html_e( 'CSV (Judge.me)', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
			<button type="button" class="pvr-jm-toggle<?php echo 'csv' === $jm_mode && 'generic' === $jm_format ? ' is-active' : ''; ?>" data-role="jm-source" data-source="csv" data-format="generic">
				<?php esc_html_e( 'Generic CSV', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
			<button type="button" class="pvr-jm-toggle<?php echo 'api' === $jm_mode ? ' is-active' : ''; ?>" data-role="jm-source" data-source="api">
				<?php esc_html_e( 'Judge.me API', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
		</div>

		<div class="pvr-jm-source-block" data-block="csv"<?php echo 'csv' !== $jm_mode ? ' hidden' : ''; ?>>
			<p class="pvr-jm-hint" data-format-hint="judgeme"<?php echo 'generic' === $jm_format ? ' hidden' : ''; ?>>
				<?php esc_html_e( 'Upload the CSV exported from your Judge.me dashboard (All Reviews Export). The file is analyzed locally: columns are guessed automatically and product handles are matched against your catalog.', 'pvr-media-reviews-for-woocommerce' ); ?>
				<a href="https://judge.me/help/en/articles/8236266-exporting-reviews" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How to export reviews', 'pvr-media-reviews-for-woocommerce' ); ?></a>
			</p>
			<p class="pvr-jm-hint" data-format-hint="generic"<?php echo 'judgeme' === $jm_format ? ' hidden' : ''; ?>>
				<?php esc_html_e( 'Upload any CSV file with your reviews — map its columns to review fields below. Products are matched by store product ID, SKU or exact product name.', 'pvr-media-reviews-for-woocommerce' ); ?>
			</p>

			<?php if ( ! empty( $ctx['state']['csv']['path'] ) && ! empty( $ctx['total'] ) ) : ?>
				<p class="pvr-jm-note">
					<?php
					/* translators: %d is the number of review rows in the uploaded file */
					echo esc_html( sprintf( _n( 'Current file: %d review row.', 'Current file: %d review rows.', (int) $ctx['total'], 'pvr-media-reviews-for-woocommerce' ), (int) $ctx['total'] ) );
					?>
				</p>
			<?php endif; ?>

			<?php if ( ! empty( $jm_presets ) ) : ?>
				<div class="pvr-jm-row pvr-jm-preset-row"<?php echo ( 'csv' === $jm_mode && 'generic' === $jm_format ) ? '' : ' hidden'; ?>>
					<label class="pvr-jm-field">
						<span><?php esc_html_e( 'File format', 'pvr-media-reviews-for-woocommerce' ); ?></span>
						<select id="pvr-jm-preset">
							<option value=""><?php esc_html_e( 'Generic (auto-detect)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
							<?php foreach ( $jm_presets as $jm_preset_id => $jm_preset_def ) : ?>
								<option value="<?php echo esc_attr( $jm_preset_id ); ?>" <?php selected( $jm_preset, $jm_preset_id ); ?>>
									<?php echo esc_html( $jm_preset_def['label'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>
				</div>
			<?php endif; ?>

			<div class="pvr-jm-row">
				<input type="file" id="pvr-jm-csv" accept=".csv,.txt,text/csv,text/plain">
				<button type="button" class="pvr-btn pvr-btn-primary" id="pvr-jm-upload" data-role="jm-upload">
					<?php esc_html_e( 'Upload & Analyze', 'pvr-media-reviews-for-woocommerce' ); ?>
				</button>
			</div>
		</div>

		<div class="pvr-jm-source-block" data-block="api"<?php echo 'api' !== $jm_mode ? ' hidden' : ''; ?>>
			<p class="pvr-jm-hint">
				<?php esc_html_e( 'Import reviews page by page through the Judge.me Private API. Find the API token in Judge.me → Settings → Integrations.', 'pvr-media-reviews-for-woocommerce' ); ?>
			</p>

			<div class="pvr-jm-row pvr-jm-row--fields">
				<label class="pvr-jm-field">
					<span><?php esc_html_e( 'Store domain', 'pvr-media-reviews-for-woocommerce' ); ?></span>
					<input type="text" id="pvr-jm-domain" placeholder="example.myshopify.com" value="<?php echo esc_attr( $ctx['api_domain'] ?? '' ); ?>">
				</label>
				<label class="pvr-jm-field">
					<span><?php esc_html_e( 'API token', 'pvr-media-reviews-for-woocommerce' ); ?></span>
					<input type="password" id="pvr-jm-token" autocomplete="new-password" placeholder="<?php echo ! empty( $ctx['api_connected'] ) ? esc_attr__( 'Token saved — leave empty to keep it', 'pvr-media-reviews-for-woocommerce' ) : ''; ?>">
				</label>
				<button type="button" class="pvr-btn pvr-btn-primary" id="pvr-jm-connect" data-role="jm-connect">
					<?php esc_html_e( 'Connect', 'pvr-media-reviews-for-woocommerce' ); ?>
				</button>
			</div>

			<?php if ( ! empty( $ctx['api_connected'] ) ) : ?>
				<p class="pvr-jm-note pvr-jm-note--ok"><?php esc_html_e( 'Connection saved.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
			<?php endif; ?>
		</div>
	</section>

	<?php /* ---------------------------------------------------------------- */ ?>
	<section class="pvr-jm-step" data-step="2"<?php echo $jm_is( 2 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper above. ?>>
		<p class="pvr-jm-hint">
			<?php
			if ( 'generic' === $jm_format ) {
				esc_html_e( 'Match the CSV columns to review fields. Rating and one product column are required; a review needs a body or a title.', 'pvr-media-reviews-for-woocommerce' );
			} else {
				esc_html_e( 'Match the CSV columns to review fields. Body, rating and one product column are required.', 'pvr-media-reviews-for-woocommerce' );
			}
			?>
		</p>

		<div class="pvr-jm-map">
			<?php
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
			$jm_columns = $ctx['columns'] ?? [];
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
			$jm_mapping = $ctx['mapping'] ?? [];
			foreach ( $jm_fields as $jm_field => $jm_def ) :
				$jm_selected = isset( $jm_mapping[ $jm_field ] ) ? (int) $jm_mapping[ $jm_field ] : -1;
				?>
				<div class="pvr-jm-map__row" data-field="<?php echo esc_attr( $jm_field ); ?>">
					<span class="pvr-jm-map__label">
						<?php echo esc_html( $jm_def['label'] ); ?><?php echo ! empty( $jm_def['required'] ) ? ' *' : ''; ?>
					</span>
					<select data-role="jm-map-select" data-field="<?php echo esc_attr( $jm_field ); ?>">
						<option value="-1"><?php esc_html_e( '— skip —', 'pvr-media-reviews-for-woocommerce' ); ?></option>
						<?php foreach ( $jm_columns as $jm_i => $jm_col ) : ?>
							<option value="<?php echo esc_attr( $jm_i ); ?>" <?php selected( $jm_selected, (int) $jm_i ); ?>>
								<?php echo esc_html( '' !== trim( (string) $jm_col ) ? $jm_col : sprintf( /* translators: %d is the column position */ __( 'Column %d', 'pvr-media-reviews-for-woocommerce' ), (int) $jm_i + 1 ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endforeach; ?>
		</div>

		<p class="pvr-jm-hint pvr-jm-hint--muted">
			<?php esc_html_e( 'Photos: direct image URLs (jpg, png, gif, webp) — separate several links with commas, semicolons, spaces or new lines. No more than the "Photos per review" limit is downloaded.', 'pvr-media-reviews-for-woocommerce' ); ?>
		</p>

		<?php if ( 'cusrev' === $jm_preset ) : ?>
			<p class="pvr-jm-hint pvr-jm-hint--muted">
				<?php esc_html_e( 'CusRev exports contain reply rows: rows with Parent ID greater than 0 are imported as store replies to the matching review.', 'pvr-media-reviews-for-woocommerce' ); ?>
			</p>
		<?php endif; ?>

		<?php if ( ! empty( $ctx['preview'] ) ) : ?>
			<details class="pvr-jm-preview">
				<summary><?php esc_html_e( 'Preview first rows', 'pvr-media-reviews-for-woocommerce' ); ?></summary>
				<div class="pvr-jm-preview__scroll">
					<table class="pvr-jm-table">
						<thead>
							<tr>
								<?php foreach ( array_slice( $jm_columns, 0, 20, true ) as $jm_col ) : ?>
									<th><?php echo esc_html( $jm_col ); ?></th>
								<?php endforeach; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $ctx['preview'] as $jm_row ) : ?>
								<tr>
									<?php foreach ( array_slice( $jm_row, 0, 20 ) as $jm_cell ) : ?>
										<td><?php echo esc_html( $jm_cell ); ?></td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</details>
		<?php endif; ?>

		<div class="pvr-jm-actions">
			<button type="button" class="pvr-btn" data-jm-goto="1"><?php esc_html_e( 'Back', 'pvr-media-reviews-for-woocommerce' ); ?></button>
			<button type="button" class="pvr-btn pvr-btn-primary" data-role="jm-save-map"><?php esc_html_e( 'Continue', 'pvr-media-reviews-for-woocommerce' ); ?></button>
		</div>
	</section>

	<?php /* ---------------------------------------------------------------- */ ?>
	<section class="pvr-jm-step" data-step="3"<?php echo $jm_is( 3 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper above. ?>>
		<?php if ( 'api' === $jm_mode ) : ?>
			<p class="pvr-jm-hint">
				<?php esc_html_e( 'Products are matched automatically during the import (handle → product, then Shopify ID → product). Unmatched reviews are skipped and listed in the report — you can map them here afterwards and run the import again; already imported reviews are never duplicated.', 'pvr-media-reviews-for-woocommerce' ); ?>
			</p>
		<?php else : ?>
			<?php
			$jm_stats = $ctx['mapping_stats'] ?? [];
			?>
			<p class="pvr-jm-note">
				<?php
				/* translators: 1: total products 2: matched automatically 3: set manually 4: unresolved */
				echo esc_html(
					sprintf(
						__( 'Products: %1$d total — matched automatically: %2$d, set manually: %3$d, unresolved: %4$d.', 'pvr-media-reviews-for-woocommerce' ),
						(int) ( $jm_stats['total'] ?? 0 ),
						(int) ( $jm_stats['auto'] ?? 0 ),
						(int) ( $jm_stats['manual'] ?? 0 ),
						(int) ( $jm_stats['unresolved'] ?? 0 )
					)
				);
				?>
			</p>
			<p class="pvr-jm-hint"><?php esc_html_e( 'Override any row below if the wrong product was matched. Unresolved reviews will be skipped and listed in the report.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
		<?php endif; ?>

		<?php if ( ! empty( $ctx['handle_rows'] ) ) : ?>
			<?php if ( (int) ( $ctx['handle_rows_total'] ?? 0 ) > count( $ctx['handle_rows'] ?? [] ) ) : ?>
				<p class="pvr-jm-hint pvr-jm-hint--muted">
					<?php esc_html_e( 'Showing the first 1000 products (unresolved first). Unresolved ones are listed in the report after the import.', 'pvr-media-reviews-for-woocommerce' ); ?>
				</p>
			<?php endif; ?>
			<div class="pvr-jm-preview__scroll pvr-jm-products">
				<table class="pvr-jm-table" id="pvr-jm-products">
					<thead>
						<tr>
							<th>
								<?php
								if ( 'generic' === $jm_format ) {
									esc_html_e( 'Identifier (ID / SKU / name)', 'pvr-media-reviews-for-woocommerce' );
								} else {
									esc_html_e( 'Handle / Shopify ID', 'pvr-media-reviews-for-woocommerce' );
								}
								?>
							</th>
							<th><?php esc_html_e( 'Reviews', 'pvr-media-reviews-for-woocommerce' ); ?></th>
							<th><?php esc_html_e( 'Product', 'pvr-media-reviews-for-woocommerce' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $ctx['handle_rows'] as $jm_row ) : ?>
							<tr data-key="<?php echo esc_attr( $jm_row['key'] ); ?>">
								<td><code><?php echo esc_html( '' !== $jm_row['handle'] ? $jm_row['handle'] : (string) $jm_row['key'] ); ?></code></td>
								<td><?php echo esc_html( (string) $jm_row['count'] ); ?></td>
								<td class="pvr-jm-product-cell">
									<input type="hidden" class="pvr-jm-pid" value="<?php echo esc_attr( (string) $jm_row['product_id'] ); ?>">
									<span class="pvr-jm-product-badge <?php echo $jm_row['product_id'] > 0 ? ( $jm_row['manual'] ? 'is-manual' : 'is-auto' ) : 'is-missing'; ?>">
										<?php echo $jm_row['product_id'] > 0 ? esc_html( $jm_row['product_title'] ) : esc_html__( 'Unresolved', 'pvr-media-reviews-for-woocommerce' ); ?>
									</span>
									<input type="text" class="pvr-jm-psearch" data-role="jm-product-search" placeholder="<?php esc_attr_e( 'Search product to override…', 'pvr-media-reviews-for-woocommerce' ); ?>">
									<div class="pvr-autocomplete-dropdown"></div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<div class="pvr-jm-actions">
			<button type="button" class="pvr-btn" data-jm-goto="<?php echo 'api' === $jm_mode ? 1 : 2; ?>">
				<?php esc_html_e( 'Back', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
			<button type="button" class="pvr-btn pvr-btn-primary" data-role="jm-save-products">
				<?php esc_html_e( 'Continue', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
		</div>
	</section>

	<?php /* ---------------------------------------------------------------- */ ?>
	<section class="pvr-jm-step" data-step="4"<?php echo $jm_is( 4 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper above. ?>>
		<div class="pvr-jm-options">
			<p class="pvr-card-title"><?php esc_html_e( 'Review status', 'pvr-media-reviews-for-woocommerce' ); ?></p>
			<div class="pvr-jm-source-toggle" data-role="jm-approved">
				<button type="button" class="pvr-jm-toggle is-active" data-value="all"><?php esc_html_e( 'Approve all imported reviews', 'pvr-media-reviews-for-woocommerce' ); ?></button>
				<button type="button" class="pvr-jm-toggle" data-value="by_status"><?php esc_html_e( 'Keep Judge.me status (pending stays pending)', 'pvr-media-reviews-for-woocommerce' ); ?></button>
			</div>

			<label class="pvr-jm-check">
				<input type="checkbox" id="pvr-jm-images" checked>
				<span>
					<?php
					if ( 'generic' === $jm_format ) {
						esc_html_e( 'Download review photos from their URLs (recommended — external links can disappear at any time)', 'pvr-media-reviews-for-woocommerce' );
					} else {
						esc_html_e( 'Download review photos (recommended — Judge.me photo links stop working after you leave Shopify)', 'pvr-media-reviews-for-woocommerce' );
					}
					?>
				</span>
			</label>

			<p class="pvr-jm-hint pvr-jm-hint--muted">
				<?php esc_html_e( 'Imported reviews never trigger notification emails, coupons or customer requests — the import stays silent.', 'pvr-media-reviews-for-woocommerce' ); ?>
			</p>
		</div>

		<div class="pvr-jm-actions">
			<button type="button" class="pvr-btn" data-jm-goto="<?php echo 'api' === $jm_mode ? 1 : 3; ?>">
				<?php esc_html_e( 'Back', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
			<button type="button" class="pvr-btn pvr-btn-primary" data-role="jm-start">
				<?php esc_html_e( 'Start Import', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
		</div>
	</section>

	<?php /* ---------------------------------------------------------------- */ ?>
	<section class="pvr-jm-step" data-step="5"<?php echo $jm_is( 5 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper above. ?>>
		<?php
		$jm_status    = (string) ( $jm_state['status'] ?? 'idle' );
		$jm_progress  = (int) ( $jm_state['total'] ?? 0 ) > 0 ? min( 100, (int) round( 100 * ( (int) $jm_state['processed'] / (int) $jm_state['total'] ) ) ) : 0;
		?>
		<div class="pvr-jm-progress">
			<div class="pvr-jm-progress__bar"><span id="pvr-jm-bar" style="width: <?php echo esc_attr( (string) $jm_progress ); ?>%"></span></div>
			<p id="pvr-jm-progress-text" class="pvr-jm-progress__text">
				<?php
				$jm_processed = (int) ( $jm_state['processed'] ?? 0 );
				$jm_total     = (int) ( $jm_state['total'] ?? 0 );
				if ( $jm_total > 0 ) {
					/* translators: 1: processed rows 2: total rows */
					echo esc_html( sprintf( __( '%1$d / %2$d rows processed', 'pvr-media-reviews-for-woocommerce' ), $jm_processed, $jm_total ) );
				} else {
					/* translators: %d is the number of processed rows */
					echo esc_html( sprintf( __( '%d rows processed', 'pvr-media-reviews-for-woocommerce' ), $jm_processed ) );
				}
				?>
			</p>
			<p id="pvr-jm-run-status" class="pvr-jm-progress__status <?php echo 'paused' === $jm_status ? 'is-paused' : ''; ?>">
				<?php echo 'paused' === $jm_status ? esc_html__( 'Paused', 'pvr-media-reviews-for-woocommerce' ) : esc_html__( 'Importing…', 'pvr-media-reviews-for-woocommerce' ); ?>
			</p>
		</div>

		<div class="pvr-jm-actions">
			<button type="button" class="pvr-btn" id="pvr-jm-stop" data-role="jm-stop" <?php echo 'running' === $jm_status ? '' : ' hidden'; ?>>
				<?php esc_html_e( 'Stop', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
			<button type="button" class="pvr-btn pvr-btn-primary" id="pvr-jm-resume" data-role="jm-resume" <?php echo 'paused' === $jm_status ? '' : ' hidden'; ?>>
				<?php esc_html_e( 'Resume', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
		</div>
	</section>

	<?php /* ---------------------------------------------------------------- */ ?>
	<section class="pvr-jm-step" data-step="6"<?php echo $jm_is( 6 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper above. ?>>
		<?php
		$jm_stats = $jm_state['stats'] ?? [];
		$jm_pairs = [
			[ __( 'Imported reviews', 'pvr-media-reviews-for-woocommerce' ), $jm_stats['imported'] ?? 0 ],
			[ __( 'Skipped duplicates', 'pvr-media-reviews-for-woocommerce' ), $jm_stats['duplicates'] ?? 0 ],
			[ __( 'Skipped: product unresolved', 'pvr-media-reviews-for-woocommerce' ), $jm_stats['unmatched'] ?? 0 ],
			[ __( 'Skipped: spam', 'pvr-media-reviews-for-woocommerce' ), $jm_stats['spam'] ?? 0 ],
			[ __( 'Failed', 'pvr-media-reviews-for-woocommerce' ), $jm_stats['failed'] ?? 0 ],
			[ __( 'Imported store replies', 'pvr-media-reviews-for-woocommerce' ), $jm_stats['replies'] ?? 0 ],
			[ __( 'Downloaded photos', 'pvr-media-reviews-for-woocommerce' ), $jm_stats['media_ok'] ?? 0 ],
			[ __( 'Failed photo downloads', 'pvr-media-reviews-for-woocommerce' ), $jm_stats['media_failed'] ?? 0 ],
		];
		// Shown only for presets that produce reply rows (or when it happened).
		if ( 'cusrev' === ( $jm_state['preset'] ?? '' ) || (int) ( $jm_stats['orphan_replies'] ?? 0 ) > 0 ) {
			$jm_pairs[] = [
				__( 'Replies skipped (parent review missing)', 'pvr-media-reviews-for-woocommerce' ),
				$jm_stats['orphan_replies'] ?? 0,
			];
		}
		?>
		<div class="pvr-jm-stats">
			<?php foreach ( $jm_pairs as $jm_pair ) : ?>
				<div class="pvr-jm-stat">
					<span class="pvr-jm-stat__value"><?php echo esc_html( (string) (int) $jm_pair[1] ); ?></span>
					<span class="pvr-jm-stat__label"><?php echo esc_html( $jm_pair[0] ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>

		<?php
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
		$jm_show_video_checklist = ( 'csv' === $jm_mode && 'judgeme' === $jm_format )
			|| ( 'api' === $jm_mode && (int) ( $jm_stats['videos'] ?? 0 ) > 0 );
		?>
		<?php if ( $jm_show_video_checklist ) : ?>
			<div class="pvr-jm-note pvr-jm-video-checklist">
				<p class="pvr-card-title"><?php esc_html_e( 'Videos need a manual step', 'pvr-media-reviews-for-woocommerce' ); ?></p>
				<?php if ( (int) ( $jm_stats['videos'] ?? 0 ) > 0 ) : ?>
					<?php
					/* translators: %d is the number of imported reviews that contain videos */
					echo '<p>' . esc_html( sprintf( __( '%d imported reviews contain videos.', 'pvr-media-reviews-for-woocommerce' ), (int) $jm_stats['videos'] ) ) . '</p>';
					?>
				<?php endif; ?>
				<p><?php esc_html_e( 'Judge.me does not provide video files for download through its export or API. Download the videos from your Judge.me dashboard and attach them to the matching reviews in the PVR review editor.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
				<a href="https://judge.me/help/en/articles/11313652-reviews-dashboard" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the Judge.me reviews dashboard', 'pvr-media-reviews-for-woocommerce' ); ?></a>
			</div>
		<?php elseif ( 'generic' === $jm_format ) : ?>
			<div class="pvr-jm-note">
				<p><?php esc_html_e( 'Only photos are imported from CSV files — add videos to reviews manually in the PVR review editor.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $jm_state['unmatched'] ) ) : ?>
			<div class="pvr-jm-note pvr-jm-note--warn">
				<p class="pvr-card-title"><?php esc_html_e( 'Unmatched products', 'pvr-media-reviews-for-woocommerce' ); ?></p>
				<div class="pvr-jm-chips">
					<?php foreach ( $jm_state['unmatched'] as $jm_key => $jm_count ) : ?>
						<span class="pvr-jm-chip"><code><?php echo esc_html( (string) $jm_key ); ?></code> × <?php echo esc_html( (string) (int) $jm_count ); ?></span>
					<?php endforeach; ?>
				</div>
				<p><?php esc_html_e( 'Map these products on the previous step and run the import again — imported reviews are never duplicated.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $jm_state['errors'] ) ) : ?>
			<details class="pvr-jm-preview" <?php echo count( $jm_state['errors'] ) <= 5 ? 'open' : ''; ?>>
				<summary>
					<?php
					/* translators: %d is the number of import errors */
					echo esc_html( sprintf( __( 'Errors (%d)', 'pvr-media-reviews-for-woocommerce' ), count( $jm_state['errors'] ) ) );
					?>
				</summary>
				<ul class="pvr-jm-errors">
					<?php foreach ( $jm_state['errors'] as $jm_error ) : ?>
						<li>
							<span class="pvr-jm-errors__where">#<?php echo esc_html( (string) (int) $jm_error['w'] ); ?></span>
							<?php echo esc_html( (string) $jm_error['m'] ); ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>

		<div class="pvr-jm-actions">
			<button type="button" class="pvr-btn" data-jm-goto="<?php echo 'api' === $jm_mode ? 1 : 3; ?>">
				<?php esc_html_e( 'Fix product mapping', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
			<button type="button" class="pvr-btn pvr-btn-delete" data-role="jm-rollback">
				<?php esc_html_e( 'Rollback imported reviews', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
			<button type="button" class="pvr-btn pvr-btn-primary" data-role="jm-new">
				<?php esc_html_e( 'New Import', 'pvr-media-reviews-for-woocommerce' ); ?>
			</button>
		</div>
	</section>

</div>
