<?php
/**
 * Settings page template.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$tabs       = PVREV_Settings::get_tabs();
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template variable; nonce verified in save handler.
$current_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$active_tab = isset( $tabs[ $current_tab ] ) ? $current_tab : 'general';
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$license_active = class_exists( 'Protect' ) && Protect::is_active();

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template variable; flash message parameter.
$feedback_saved  = isset( $_GET['saved'] ) ? '1' : '0';
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template variable; flash message parameter.
$feedback_synced = isset( $_GET['synced'] ) ? '1' : '0';
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template variable; flash message parameter.
$feedback_error  = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
?>
<div class="wrap pvr-settings-wrap pvr-admin-page">
<form class="pvr-settings-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
<div class="pvr-settings-header">
<h1><?php echo esc_html__( 'PVR Media Reviews - Settings', 'pvr-media-reviews-for-woocommerce' ); ?></h1>

<div class="pvr-save-row" id="pvr-save-row" <?php echo ( PVREV_Settings::should_show_save( $active_tab ) ) ? '' : 'style="display:none;"'; ?>>
<button type="submit" name="pvr_save" class="pvr-btn pvr-btn-primary"><?php echo esc_html__( 'Save Changes', 'pvr-media-reviews-for-woocommerce' ); ?></button>
</div>
</div>

<div id="pvr-settings-feedback" hidden data-saved="<?php echo esc_attr( $feedback_saved ); ?>" data-synced="<?php echo esc_attr( $feedback_synced ); ?>" data-error="<?php echo esc_attr( $feedback_error ); ?>"></div>

<div class="pvr-settings-layout">
	<nav class="pvr-settings-sidebar">
		<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
		<?php foreach ( $tabs as $tab_id => $tab_label ) : ?>
			<?php
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable in foreach loop.
			$tab_classes = [ 'pvr-sidebar-tab' ];
			if ( $active_tab === $tab_id ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable in foreach loop.
				$tab_classes[] = 'pvr-sidebar-tab--active';
			}
			if ( 'license' === $tab_id ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable in foreach loop.
				$tab_classes[] = $license_active ? 'pvr-license-tab--active' : 'pvr-license-tab--inactive';
			}
			?>
			<a href="<?php echo esc_url( add_query_arg( 'tab', $tab_id ) ); ?>" class="<?php echo esc_attr( implode( ' ', $tab_classes ) ); ?>" data-tab="<?php echo esc_attr( $tab_id ); ?>">
				<?php echo esc_html( $tab_label ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div class="pvr-settings-content">
		<input type="hidden" name="action" value="pvr_save_settings">
		<input type="hidden" name="pvr_active_tab" id="pvr_active_tab" value="<?php echo esc_attr( $active_tab ); ?>">
		<?php wp_nonce_field( 'pvr_save_settings', 'pvr_settings_nonce' ); ?>

		<div class="pvr-settings-tab-content" id="pvr-settings-tab-content">
			<?php PVREV_Settings::render_tab_content( $active_tab ); ?>
		</div>
	</div>
</div>
</form>
</div>
