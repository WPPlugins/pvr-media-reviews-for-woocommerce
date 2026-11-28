<?php
/**
 * Reply form modal — shared by every surface that can render review cards.
 *
 * Printed once per request: review-list.php and js-dom-templates.php both
 * include this partial (the media gallery, grid/carousel widgets, hub page,
 * My Reviews and the standalone form all get it through js-dom-templates.php).
 * Duplicated IDs would break the getElementById() lookups in pvrInitReplies(),
 * hence the render-once guard.
 *
 * The markup is permission-agnostic (it stays `hidden` until opened): the
 * per-card `.pvr-reply-toggle` is what enforces the reply permission on the
 * server-rendered card, and a product-scoped gate here would hide the modal
 * on pages without a product context (media gallery, hub) — with the
 * 'buyers' permission it would never render at all, leaving the Reply button
 * in the media details modal dead.
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Render-once guard for a shared template.
if ( ! empty( $GLOBALS['pvr_reply_modal_printed'] ) ) {
	return;
}
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Render-once guard for a shared template.
$GLOBALS['pvr_reply_modal_printed'] = true;
?>
<div class="pvr-reply-form-modal" id="pvr-reply-form-modal" hidden aria-hidden="true">
	<div class="pvr-reply-form-modal__dialog" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Reply', 'pvr-media-reviews-for-woocommerce' ); ?>">
		<button type="button" class="pvr-btn pvr-reply-form-modal__close" id="pvr-close-reply-form" aria-label="<?php esc_attr_e( 'Close', 'pvr-media-reviews-for-woocommerce' ); ?>">
			<svg class="pvr-reply-form-modal__close-icon" aria-hidden="true" focusable="false">
				<use href="#pvr-icon-close" xlink:href="#pvr-icon-close"></use>
			</svg>
		</button>
		<div class="pvr-form-section pvr-reply-form-section">
			<div class="pvr-form__hero">
				<div class="pvr-form__intro">
					<h3 class="pvr-form__title"><?php esc_html_e( 'Reply', 'pvr-media-reviews-for-woocommerce' ); ?></h3>
					<p class="pvr-form__description">
						<?php esc_html_e( 'Write your response to this review.', 'pvr-media-reviews-for-woocommerce' ); ?>
					</p>
				</div>
			</div>
			<form class="pvr-form pvr-reply-form" id="pvr-reply-form" novalidate>
				<input type="hidden" name="comment_id" id="pvr-reply-comment-id" value="">
				<?php echo wp_kses_post( PVREV_Hooks::render_honeypot() ); ?>

				<div class="pvr-form__group">
					<label class="pvr-form__label" for="pvr-reply-content">
						<?php esc_html_e( 'Reply', 'pvr-media-reviews-for-woocommerce' ); ?>
						<span class="pvr-required">*</span>
					</label>
					<textarea id="pvr-reply-content" name="content"
							  class="pvr-form__textarea pvr-reply-input" rows="3" required
							  placeholder="<?php esc_attr_e( 'Write a reply...', 'pvr-media-reviews-for-woocommerce' ); ?>"></textarea>
				</div>

				<?php if ( ! is_user_logged_in() ) : ?>
				<div class="pvr-form__row">
					<div class="pvr-form__group">
						<label class="pvr-form__label" for="pvr-reply-name">
							<?php esc_html_e( 'Name', 'pvr-media-reviews-for-woocommerce' ); ?>
							<span class="pvr-required">*</span>
						</label>
						<input type="text" id="pvr-reply-name" name="author_name"
							   class="pvr-form__input pvr-reply-name" required
							   maxlength="100">
						<?php
						// pvr_replies.author_name is varchar(100) — cap
						// the input at the database limit.
						?>
					</div>
					<div class="pvr-form__group">
						<label class="pvr-form__label" for="pvr-reply-email">
							<?php esc_html_e( 'Email', 'pvr-media-reviews-for-woocommerce' ); ?>
							<span class="pvr-required">*</span>
						</label>
						<input type="email" id="pvr-reply-email" name="author_email"
							   class="pvr-form__input pvr-reply-email" required
							   maxlength="100">
					</div>
				</div>
				<?php endif; ?>

				<?php
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
				$privacy_url = get_option( 'pvr_privacy_policy_url', '' );
				if ( ! empty( $privacy_url ) ) :
				?>
				<div class="pvr-form__group pvr-privacy-group">
					<label class="pvr-privacy-label">
						<input type="checkbox" name="privacy_consent" class="pvr-reply-privacy-consent" required>
						<span class="pvr-privacy-text">
							<?php
							// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
							$privacy_text = sprintf(
								/* translators: %s is the link to privacy policy */
								__( 'I agree to the %s', 'pvr-media-reviews-for-woocommerce' ),
								'<a href="' . esc_url( $privacy_url ) . '" target="_blank">' . esc_html__( 'privacy policy', 'pvr-media-reviews-for-woocommerce' ) . '</a>'
							);
							echo wp_kses_post( $privacy_text );
							?>
						</span>
						<span class="pvr-required">*</span>
					</label>
				</div>
				<?php endif; ?>

				<div class="pvr-form__submit">
					<button type="submit" class="pvr-btn pvr-submit-btn pvr-reply-submit<?php echo ( 'yes' === get_option( 'pvr_front_theme_buttons', 'no' ) ) ? ' button wp-block-button__link' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed class list. ?>" id="pvr-reply-submit-btn">
						<?php esc_html_e( 'Submit Reply', 'pvr-media-reviews-for-woocommerce' ); ?>
					</button>
				</div>
			</form>
		</div>
	</div>
</div>
