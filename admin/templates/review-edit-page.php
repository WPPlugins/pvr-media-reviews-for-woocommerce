<?php
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template variable; nonce verified in AJAX handler.
$comment_id = isset( $_GET['comment_id'] ) ? absint( wp_unslash( $_GET['comment_id'] ) ) : 0;
?>
<div class="wrap pvr-admin-wrap pvr-admin-page">
	<div class="pvr-admin-header pvr-editor-top-actions--header">
		<div class="pvr-editor-top-actions__left">
			<h1 class="pvr-editor-page-title"><?php echo $comment_id ? esc_html__( 'Edit Review', 'pvr-media-reviews-for-woocommerce' ) : esc_html__( 'Add New Review', 'pvr-media-reviews-for-woocommerce' ); ?></h1>
		</div>
	</div>

	<div class="pvr-editor-top-actions">
		<div class="pvr-editor-top-actions__left">
			<a class="pvr-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=pvr-reviews' ) ); ?>">
				<?php echo esc_html__( 'Back to Reviews', 'pvr-media-reviews-for-woocommerce' ); ?>
			</a>
		</div>
		<div class="pvr-editor-top-actions__right pvr-header-actions">
				<div class="pvr-editor-status-buttons" role="group" aria-label="<?php echo esc_attr__( 'Review status', 'pvr-media-reviews-for-woocommerce' ); ?>">
					<button
						type="button"
						class="pvr-icon-btn pvr-status-icon-btn pvr-status-icon-btn--approve pvr-btn-approve"
						id="pvr-editor-status-approve"
						title="<?php echo esc_attr__( 'Enable review', 'pvr-media-reviews-for-woocommerce' ); ?>"
						aria-label="<?php echo esc_attr__( 'Enable review', 'pvr-media-reviews-for-woocommerce' ); ?>"
					>
						<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8,5.14V19.14L19,12.14L8,5.14Z"/></svg>
					</button>
					<button
						type="button"
						class="pvr-icon-btn pvr-status-icon-btn pvr-status-icon-btn--hold pvr-btn-hold"
						id="pvr-editor-status-hold"
						title="<?php echo esc_attr__( 'Disable review', 'pvr-media-reviews-for-woocommerce' ); ?>"
						aria-label="<?php echo esc_attr__( 'Disable review', 'pvr-media-reviews-for-woocommerce' ); ?>"
					>
						<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M14,19H18V5H14M6,19H10V5H6V19Z"/></svg>
					</button>
				</div>
				<select id="pvr-editor-status" style="display:none;">
					<option value="approve"><?php echo esc_html__( 'Enabled', 'pvr-media-reviews-for-woocommerce' ); ?></option>
					<option value="hold"><?php echo esc_html__( 'Disabled', 'pvr-media-reviews-for-woocommerce' ); ?></option>
				</select>
			<button
				type="button"
				class="pvr-icon-btn pvr-btn-save"
				id="pvr-editor-save"
				title="<?php echo esc_attr__( 'Save Changes', 'pvr-media-reviews-for-woocommerce' ); ?>"
				aria-label="<?php echo esc_attr__( 'Save Changes', 'pvr-media-reviews-for-woocommerce' ); ?>"
			>
				<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M17 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7l-4-4zM12 19a3 3 0 1 1 0-6 3 3 0 0 1 0 6zM6 8V5h9v3H6z"/></svg>
			</button>
		</div>
	</div>

	<div id="pvr-review-editor-page" class="pvr-editor-page" data-comment-id="<?php echo esc_attr( $comment_id ); ?>">
		<div id="pvr-editor-notice" class="notice" style="display:none;"></div>
		<input type="hidden" id="pvr-editor-comment-id" value="<?php echo esc_attr( $comment_id ); ?>">

		<div class="pvr-card pvr-editor-metabox">
			<div class="pvr-card-title pvr-editor-metabox__title">
				<span class="pvr-editor-metabox__icon pvr-editor-metabox__icon--product" aria-hidden="true">
					<svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">
						<path d="M5.75 7.25h12.5a1.5 1.5 0 0 1 1.47 1.82l-1.42 7.1a2 2 0 0 1-1.96 1.61H7.66a2 2 0 0 1-1.96-1.61L4.28 9.07a1.5 1.5 0 0 1 1.47-1.82Z"></path>
						<path d="M8.5 7.25a3.5 3.5 0 1 1 7 0"></path>
						<path d="M9 11.25h6"></path>
						<path d="M10.25 14.25h3.5"></path>
					</svg>
				</span>
				<?php echo esc_html__( 'Product Information', 'pvr-media-reviews-for-woocommerce' ); ?>
			</div>
			<div class="pvr-editor-product-top">
				<div class="pvr-editor-product-preview" id="pvr-editor-product-preview-box">
					<a id="pvr-editor-product-thumb-link" href="" target="_blank" style="display:none;">
						<img id="pvr-editor-product-thumb" src="" alt="<?php echo esc_attr__( 'Product preview', 'pvr-media-reviews-for-woocommerce' ); ?>">
					</a>
					<span id="pvr-editor-product-thumb-placeholder" class="dashicons dashicons-format-image"></span>
				</div>
				<div class="pvr-editor-product-details">
					<div class="pvr-editor-product-rating-wrap">
						<div class="pvr-editor-small-label"><?php echo esc_html__( 'Product Rating:', 'pvr-media-reviews-for-woocommerce' ); ?></div>
						<div id="pvr-editor-rating-stars" class="pvr-editor-stars" role="radiogroup" aria-label="<?php echo esc_attr__( 'Rating', 'pvr-media-reviews-for-woocommerce' ); ?>"></div>
						<input type="hidden" id="pvr-editor-rating" value="0">
					</div>

					<div class="pvr-editor-product-row pvr-product-autocomplete-wrap" id="pvr-editor-product-wrap">
						<div class="pvr-editor-field-group">
							<label class="pvr-editor-inline-label" for="pvr-editor-product-search"><?php echo esc_html__( 'Product:', 'pvr-media-reviews-for-woocommerce' ); ?></label>
							<div class="pvr-autocomplete-container pvr-editor-product-search-wrap">
								<input type="text" id="pvr-editor-product-search" class="pvr-styled-input" placeholder="<?php echo esc_attr__( 'Start typing product name...', 'pvr-media-reviews-for-woocommerce' ); ?>" autocomplete="off">
								<input type="hidden" id="pvr-editor-product-id">
								<div id="pvr-product-results" class="pvr-autocomplete-results"></div>
							</div>
						</div>
						<div class="pvr-editor-product-toggle-wrap" id="pvr-editor-product-toggle-wrap">
							<div class="pvr-editor-small-label pvr-editor-control-title pvr-inline-with-help">
								<?php echo esc_html__( 'Product Purchased', 'pvr-media-reviews-for-woocommerce' ); ?>
							</div>
							<label class="pvr-toggle" for="pvr-editor-verified-buyer">
								<input type="checkbox" id="pvr-editor-verified-buyer" value="1">
								<span class="pvr-toggle-slider"></span>
							</label>
						</div>
					</div>

					<div id="pvr-selected-product-info" class="pvr-selected-info"></div>
				</div>
			</div>
		</div>

		<div class="pvr-card pvr-editor-metabox">
			<div class="pvr-card-title pvr-editor-metabox__title">
				<span class="pvr-editor-metabox__icon" aria-hidden="true"><span class="dashicons dashicons-admin-users"></span></span>
				<?php echo esc_html__( 'User Information', 'pvr-media-reviews-for-woocommerce' ); ?>
			</div>
			<div class="pvr-editor-user-head-row">
				<div class="pvr-editor-user-author-wrap">
					<div class="pvr-editor-avatar-box">
						<img id="pvr-editor-avatar-img" src="" alt="<?php echo esc_attr__( 'Avatar', 'pvr-media-reviews-for-woocommerce' ); ?>" style="display:none;">
						<span id="pvr-editor-avatar-initial" class="pvr-editor-avatar-initial">A</span>
						<button type="button" class="pvr-btn pvr-editor-avatar-edit" id="pvr-editor-avatar-edit" aria-label="<?php echo esc_attr__( 'Choose Avatar', 'pvr-media-reviews-for-woocommerce' ); ?>">
							<span class="dashicons dashicons-edit"></span>
						</button>
					</div>
					<div class="pvr-editor-user-main-fields">
						<label class="pvr-editor-inline-label" for="pvr-editor-author-name"><?php echo esc_html__( 'Author:', 'pvr-media-reviews-for-woocommerce' ); ?></label>
						<div class="pvr-autocomplete-container">
							<input type="text" id="pvr-editor-author-name" class="pvr-styled-input" autocomplete="off">
							<div id="pvr-user-results-name" class="pvr-autocomplete-results"></div>
						</div>
						<div id="pvr-editor-user-status" class="pvr-editor-user-status"><?php echo esc_html__( 'User is not registered.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
					</div>
				</div>
				</div>

			<hr class="pvr-editor-divider">

			<div class="pvr-editor-user-contact-row">
				<div class="pvr-editor-user-contact-main">
					<label class="pvr-editor-inline-label" for="pvr-editor-author-email"><?php echo esc_html__( 'Email:', 'pvr-media-reviews-for-woocommerce' ); ?></label>
					<div class="pvr-autocomplete-container">
						<input type="email" id="pvr-editor-author-email" class="pvr-styled-input" autocomplete="off">
						<div id="pvr-user-results-email" class="pvr-autocomplete-results"></div>
					</div>
				</div>
				<div class="pvr-editor-user-contact-toggle">
					<div class="pvr-editor-small-label pvr-editor-control-title"><?php echo esc_html__( 'Notifications', 'pvr-media-reviews-for-woocommerce' ); ?></div>
					<label class="pvr-toggle" for="pvr-editor-notifications">
						<input type="checkbox" id="pvr-editor-notifications" value="yes">
						<span class="pvr-toggle-slider"></span>
					</label>
				</div>
			</div>

			<div class="pvr-editor-user-contact-row">
				<div class="pvr-editor-user-contact-main">
					<label class="pvr-editor-inline-label" for="pvr-editor-phone"><?php echo esc_html__( 'Phone', 'pvr-media-reviews-for-woocommerce' ); ?></label>
					<div class="pvr-autocomplete-container">
						<input type="text" id="pvr-editor-phone" class="pvr-styled-input" autocomplete="off">
						<div id="pvr-user-results-phone" class="pvr-autocomplete-results"></div>
					</div>
				</div>
			</div>

			<div class="pvr-editor-user-contact-row">
				<div class="pvr-editor-user-contact-main">
					<label class="pvr-editor-inline-label" for="pvr-editor-city"><?php echo esc_html__( 'City', 'pvr-media-reviews-for-woocommerce' ); ?></label>
					<input type="text" id="pvr-editor-city" class="pvr-styled-input">
				</div>
			</div>
			<input type="hidden" id="pvr-editor-avatar-url" value="">
			<input type="hidden" id="pvr-editor-user-id" value="0">
		</div>

		<div class="pvr-card pvr-editor-metabox">
			<div class="pvr-card-title pvr-editor-metabox__title">
				<span class="pvr-editor-metabox__icon" aria-hidden="true"><span class="dashicons dashicons-testimonial"></span></span>
				<?php echo esc_html__( 'Review Content', 'pvr-media-reviews-for-woocommerce' ); ?>
			</div>
			
			<div class="pvr-editor-field-wrapper">
				<label class="pvr-editor-inline-label" for="pvr-editor-title-input"><?php echo esc_html__( 'Review title:', 'pvr-media-reviews-for-woocommerce' ); ?></label>
				<input type="text" id="pvr-editor-title-input" class="pvr-styled-input" maxlength="200">
			</div>

			<div class="pvr-editor-field-wrapper">
				<label class="pvr-editor-inline-label" for="pvr-editor-content"><?php echo esc_html__( 'Review Text:', 'pvr-media-reviews-for-woocommerce' ); ?></label>
				<textarea id="pvr-editor-content" class="pvr-styled-textarea pvr-textarea-large" rows="6"></textarea>
			</div>

			<div class="pvr-editor-field-wrapper">
				<label class="pvr-editor-inline-label" for="pvr-editor-pros"><?php echo esc_html__( 'Pros:', 'pvr-media-reviews-for-woocommerce' ); ?></label>
				<textarea id="pvr-editor-pros" class="pvr-styled-textarea pvr-textarea-small" placeholder="<?php echo esc_attr__( 'Pros', 'pvr-media-reviews-for-woocommerce' ); ?>" rows="3"></textarea>
			</div>

			<div class="pvr-editor-field-wrapper">
				<label class="pvr-editor-inline-label" for="pvr-editor-cons"><?php echo esc_html__( 'Cons:', 'pvr-media-reviews-for-woocommerce' ); ?></label>
				<textarea id="pvr-editor-cons" class="pvr-styled-textarea pvr-textarea-small" placeholder="<?php echo esc_attr__( 'Cons', 'pvr-media-reviews-for-woocommerce' ); ?>" rows="3"></textarea>
			</div>

			<div class="pvr-editor-helpful-section">
				<div class="pvr-editor-inline-label"><?php echo esc_html__( 'Helpfulness:', 'pvr-media-reviews-for-woocommerce' ); ?></div>
				<div class="pvr-editor-helpful-counters">
					<div class="pvr-helpful-counter-box">
						<span class="pvr-counter-label"><?php echo esc_html__( 'Yes', 'pvr-media-reviews-for-woocommerce' ); ?></span>
						<div class="pvr-counter-controls">
							<button type="button" class="pvr-counter-btn pvr-counter-minus minus" data-target="pvr-editor-helpful-yes">−</button>
							<input type="number" id="pvr-editor-helpful-yes" value="0" min="0">
							<button type="button" class="pvr-counter-btn pvr-counter-plus plus" data-target="pvr-editor-helpful-yes">+</button>
						</div>
					</div>
					<div class="pvr-helpful-counter-box">
						<span class="pvr-counter-label"><?php echo esc_html__( 'No', 'pvr-media-reviews-for-woocommerce' ); ?></span>
						<div class="pvr-counter-controls">
							<button type="button" class="pvr-counter-btn pvr-counter-minus minus" data-target="pvr-editor-helpful-no">−</button>
							<input type="number" id="pvr-editor-helpful-no" value="0" min="0">
							<button type="button" class="pvr-counter-btn pvr-counter-plus plus" data-target="pvr-editor-helpful-no">+</button>
						</div>
					</div>
				</div>
			</div>

			<div class="pvr-editor-field-wrapper pvr-date-picker-row">
				<label class="pvr-editor-inline-label" for="pvr-editor-date"><?php echo esc_html__( 'Date Added:', 'pvr-media-reviews-for-woocommerce' ); ?></label>
				<div class="pvr-date-input-wrap">
					<input type="text" id="pvr-editor-date" class="pvr-styled-input pvr-datetime-input" placeholder="0000-00-00 00:00:00">
					<button type="button" class="pvr-date-trigger-btn pvr-date-picker-trigger" title="<?php echo esc_attr__( 'Select Date', 'pvr-media-reviews-for-woocommerce' ); ?>">
						<span class="dashicons dashicons-calendar-alt"></span>
					</button>
				</div>
			</div>
		</div>

		<div class="pvr-card pvr-editor-metabox">
			<div class="pvr-card-title pvr-editor-metabox__title">
				<span class="pvr-editor-metabox__icon" aria-hidden="true"><span class="dashicons dashicons-admin-comments"></span></span>
				<?php echo esc_html__( 'Admin Response', 'pvr-media-reviews-for-woocommerce' ); ?>
			</div>

			<div class="pvr-editor-field-wrapper">
				<label class="pvr-editor-inline-label" for="pvr-editor-owner-name"><?php echo esc_html__( 'Admin Name:', 'pvr-media-reviews-for-woocommerce' ); ?></label>
				<input type="text" id="pvr-editor-owner-name" class="pvr-styled-input" value="<?php echo esc_attr( get_option( 'pvr_default_admin_name', 'Manager' ) ); ?>">
			</div>

			<div class="pvr-editor-field-wrapper pvr-editor-content-wrapper">
				<label class="pvr-editor-inline-label"><?php echo esc_html__( 'Admin Reply:', 'pvr-media-reviews-for-woocommerce' ); ?></label>
				<div class="pvr-wp-editor-container">
					<?php
					wp_editor( '', 'pvreditorreply', [
						'textarea_name' => 'pvr_editor_reply',
						'media_buttons' => true,
						'textarea_rows' => 8,
						'tinymce'       => [
							'toolbar1' => 'bold,italic,underline,strikethrough,bullist,numlist,blockquote,hr,alignleft,aligncenter,alignright,link,unlink,wp_adv',
							'toolbar2' => 'formatselect,fontselect,fontsizeselect,forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo,wp_help',
						],
						'quicktags'     => true,
					] );
					?>
				</div>
			</div>
		</div>

			<div class="pvr-editor-media">
			<div class="pvr-editor-media__row">
				<div class="pvr-editor-media__header">
					<strong><?php echo esc_html__( 'Images', 'pvr-media-reviews-for-woocommerce' ); ?></strong>
					<button type="button" class="pvr-btn" id="pvr-editor-add-images"><?php echo esc_html__( 'Add Images', 'pvr-media-reviews-for-woocommerce' ); ?></button>
				</div>
				<div id="pvr-editor-media-list-images" class="pvr-editor-media__list"></div>
			</div>
			<div class="pvr-editor-media__row">
				<div class="pvr-editor-media__header">
					<strong><?php echo esc_html__( 'Videos', 'pvr-media-reviews-for-woocommerce' ); ?></strong>
					<button type="button" class="pvr-btn" id="pvr-editor-add-videos"><?php echo esc_html__( 'Add Videos', 'pvr-media-reviews-for-woocommerce' ); ?></button>
				</div>
				<div id="pvr-editor-media-list-videos" class="pvr-editor-media__list"></div>
			</div>
		</div>

		<?php
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable; nonce verified in AJAX handlers.
		do_action( 'pvrev_admin_review_edit_bottom', $comment_id );
		?>

	</div>
</div>
