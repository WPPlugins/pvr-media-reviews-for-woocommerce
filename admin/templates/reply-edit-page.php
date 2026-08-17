<?php
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template variable; nonce verified in AJAX handler.
$reply_id = isset( $_GET['reply_id'] ) ? absint( wp_unslash( $_GET['reply_id'] ) ) : 0;
?>
<div class="wrap pvr-admin-wrap pvr-admin-page">
	<div class="pvr-admin-header pvr-editor-top-actions--header">
		<div class="pvr-editor-top-actions__left">
			<h1 class="pvr-editor-page-title"><?php echo $reply_id ? esc_html__( 'Edit Comment', 'pvr-media-reviews-for-woocommerce' ) : esc_html__( 'Add New Comment', 'pvr-media-reviews-for-woocommerce' ); ?></h1>
		</div>
	</div>

	<div class="pvr-editor-top-actions">
		<div class="pvr-editor-top-actions__left">
			<a class="pvr-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=pvr-replies' ) ); ?>">
				<?php echo esc_html__( 'Back to Comments', 'pvr-media-reviews-for-woocommerce' ); ?>
			</a>
		</div>
		<div class="pvr-editor-top-actions__right pvr-header-actions">
				<div class="pvr-editor-status-buttons" role="group" aria-label="<?php echo esc_attr__( 'Comment status', 'pvr-media-reviews-for-woocommerce' ); ?>">
					<button
						type="button"
						class="pvr-icon-btn pvr-status-icon-btn pvr-status-icon-btn--approve pvr-btn-approve"
						id="pvr-reply-editor-status-approve"
						title="<?php echo esc_attr__( 'Approve comment', 'pvr-media-reviews-for-woocommerce' ); ?>"
						aria-label="<?php echo esc_attr__( 'Approve comment', 'pvr-media-reviews-for-woocommerce' ); ?>"
					>
						<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8,5.14V19.14L19,12.14L8,5.14Z"/></svg>
					</button>
					<button
						type="button"
						class="pvr-icon-btn pvr-status-icon-btn pvr-status-icon-btn--hold pvr-btn-hold"
						id="pvr-reply-editor-status-hold"
						title="<?php echo esc_attr__( 'Mark as pending', 'pvr-media-reviews-for-woocommerce' ); ?>"
						aria-label="<?php echo esc_attr__( 'Mark as pending', 'pvr-media-reviews-for-woocommerce' ); ?>"
					>
						<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M14,19H18V5H14M6,19H10V5H6V19Z"/></svg>
					</button>
				</div>
				<select id="pvr-editor-reply-status" style="display:none;">
					<option value="approved"><?php echo esc_html__( 'Approved', 'pvr-media-reviews-for-woocommerce' ); ?></option>
					<option value="pending"><?php echo esc_html__( 'Pending', 'pvr-media-reviews-for-woocommerce' ); ?></option>
				</select>
			<button
				type="button"
				class="pvr-icon-btn pvr-btn-save"
				id="pvr-reply-editor-save"
				title="<?php echo esc_attr__( 'Save Changes', 'pvr-media-reviews-for-woocommerce' ); ?>"
				aria-label="<?php echo esc_attr__( 'Save Changes', 'pvr-media-reviews-for-woocommerce' ); ?>"
			>
				<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M17 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7l-4-4zM12 19a3 3 0 1 1 0-6 3 3 0 0 1 0 6zM6 8V5h9v3H6z"/></svg>
			</button>
		</div>
	</div>

	<div id="pvr-reply-editor-page" class="pvr-editor-page" data-reply-id="<?php echo esc_attr( $reply_id ); ?>">
		<div id="pvr-editor-notice" class="notice" style="display:none;"></div>
		<input type="hidden" id="pvr-editor-reply-id" value="<?php echo esc_attr( $reply_id ); ?>">

		<div class="pvr-card pvr-editor-metabox">
			<div class="pvr-card-title pvr-editor-metabox__title">
				<span class="pvr-editor-metabox__icon" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm0 14H5.17L4 17.17V4h16v12z"/></svg>
				</span>
				<?php echo esc_html__( 'Comment Information', 'pvr-media-reviews-for-woocommerce' ); ?>
			</div>
			<div class="pvr-card-body">
				<div class="pvr-editor-field-wrapper">
					<label class="pvr-editor-inline-label" for="pvr-editor-reply-author"><?php echo esc_html__( 'Author Name', 'pvr-media-reviews-for-woocommerce' ); ?></label>
					<input type="text" id="pvr-editor-reply-author" class="pvr-styled-input">
				</div>
				<div class="pvr-editor-field-wrapper">
					<label class="pvr-editor-inline-label" for="pvr-editor-reply-email"><?php echo esc_html__( 'Author Email', 'pvr-media-reviews-for-woocommerce' ); ?></label>
					<input type="email" id="pvr-editor-reply-email" class="pvr-styled-input">
				</div>
				<div class="pvr-editor-field-wrapper">
					<label class="pvr-editor-inline-label" for="pvr-editor-reply-content"><?php echo esc_html__( 'Reply Content', 'pvr-media-reviews-for-woocommerce' ); ?></label>
					<textarea id="pvr-editor-reply-content" class="pvr-styled-textarea pvr-textarea-large" rows="6"></textarea>
				</div>
			</div>
		</div>

		<div class="pvr-card pvr-editor-metabox">
			<div class="pvr-card-title pvr-editor-metabox__title">
				<span class="pvr-editor-metabox__icon" aria-hidden="true"><span class="dashicons dashicons-admin-settings"></span></span>
				<?php echo esc_html__( 'Settings', 'pvr-media-reviews-for-woocommerce' ); ?>
			</div>
			<div class="pvr-card-body">
				<div class="pvr-editor-user-contact-row">
					<div class="pvr-editor-user-contact-main">
						<div class="pvr-editor-small-label pvr-editor-control-title"><?php echo esc_html__( 'Type', 'pvr-media-reviews-for-woocommerce' ); ?></div>
						<div class="pvr-editor-reply-type-hint"><?php echo esc_html__( 'Mark this reply as posted by the support team.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
					</div>
					<div class="pvr-editor-user-contact-toggle">
						<div class="pvr-editor-small-label pvr-editor-control-title"><?php echo esc_html__( 'Support Team', 'pvr-media-reviews-for-woocommerce' ); ?></div>
						<label class="pvr-toggle" for="pvr-editor-reply-store-owner">
							<input type="checkbox" id="pvr-editor-reply-store-owner" value="1">
							<span class="pvr-toggle-slider"></span>
						</label>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<?php PVREV_Plugin::render_svg_icons(); ?>
