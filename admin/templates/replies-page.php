<?php
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap pvr-admin-wrap pvr-admin-page">
	<div class="pvr-admin-header">
		<h1><?php echo esc_html__( 'Comments', 'pvr-media-reviews-for-woocommerce' ); ?></h1>
		<div class="pvr-header-actions">
			<button type="button" class="pvr-icon-btn pvr-bulk-trigger pvr-btn-approve" data-action="approve" title="<?php echo esc_attr__( 'Approve selected', 'pvr-media-reviews-for-woocommerce' ); ?>">
				<svg viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="M8,5.14V19.14L19,12.14L8,5.14Z"/></svg>
			</button>
			<button type="button" class="pvr-icon-btn pvr-bulk-trigger pvr-btn-delete" data-action="delete" title="<?php echo esc_attr__( 'Delete selected', 'pvr-media-reviews-for-woocommerce' ); ?>">
				<svg viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="M9,3V4H4V6H5V19A2,2 0 0,0 7,21H17A2,2 0 0,0 19,19V6H20V4H15V3H9M7,6H17V19H7V6M9,8V17H11V8H9M13,8V17H15V8H13Z"/></svg>
			</button>
		</div>
	</div>

	<div class="pvr-admin-filters">
		<div class="pvr-filter-group">
			<input type="text" id="pvr-filter-search" placeholder="<?php echo esc_attr__( 'Search replies...', 'pvr-media-reviews-for-woocommerce' ); ?>">
			<select id="pvr-filter-status">
				<option value="all"><?php echo esc_html__( 'All statuses', 'pvr-media-reviews-for-woocommerce' ); ?></option>
				<option value="approved"><?php echo esc_html__( 'Approved', 'pvr-media-reviews-for-woocommerce' ); ?></option>
				<option value="pending"><?php echo esc_html__( 'Pending', 'pvr-media-reviews-for-woocommerce' ); ?></option>
			</select>
			<div class="pvr-filter-actions">
				<button type="button" id="pvr-filter-apply" class="pvr-btn pvr-btn-primary"><?php echo esc_html__( 'Filter', 'pvr-media-reviews-for-woocommerce' ); ?></button>
				<button type="button" id="pvr-filter-reset" class="pvr-btn"><?php echo esc_html__( 'Reset', 'pvr-media-reviews-for-woocommerce' ); ?></button>
			</div>
		</div>
	</div>

	<table class="wp-list-table widefat fixed striped pvr-replies-table">
		<thead>
			<tr>
				<th class="pvr-col-check"><input type="checkbox" id="pvr-select-all"></th>
				<th><?php echo esc_html__( 'Product', 'pvr-media-reviews-for-woocommerce' ); ?></th>
				<th><?php echo esc_html__( 'Author', 'pvr-media-reviews-for-woocommerce' ); ?></th>
				<th><?php echo esc_html__( 'Comment', 'pvr-media-reviews-for-woocommerce' ); ?></th>
				<th><?php echo esc_html__( 'Review Author', 'pvr-media-reviews-for-woocommerce' ); ?></th>
				<th><?php echo esc_html__( 'Status', 'pvr-media-reviews-for-woocommerce' ); ?></th>
				<th><?php echo esc_html__( 'Date', 'pvr-media-reviews-for-woocommerce' ); ?></th>
				<th><?php echo esc_html__( 'Actions', 'pvr-media-reviews-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody id="pvr-replies-tbody"></tbody>
	</table>

	<div class="pvr-admin-pagination" id="pvr-pagination"></div>
	<div id="pvr-loading" style="display:none;"><?php echo esc_html__( 'Loading...', 'pvr-media-reviews-for-woocommerce' ); ?></div>
	<div id="pvr-no-results" style="display:none;"><?php echo esc_html__( 'No replies found.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
</div>

<?php PVREV_Plugin::render_svg_icons(); ?>