<?php
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
global $wpdb;
?>

<div class="pvr-reply <?php echo $reply->is_store_owner ? 'pvr-reply--owner' : ''; ?>">
    <div class="pvr-reply__header">
        <span class="pvr-reply__author">
            <?php echo esc_html( $reply->author_name ); ?>
            <?php if ( $reply->is_store_owner ) : ?>
                <span class="pvr-owner-badge">
                    <?php esc_html_e( 'Support Team', 'pvr-media-reviews-for-woocommerce' ); ?>
                </span>
            <?php endif; ?>
        </span>
        <span class="pvr-reply__date">
            <?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $reply->created_at ) ) ); ?>
        </span>
    </div>
    <div class="pvr-reply__content">
        <?php echo wp_kses_post( wpautop( $reply->content ) ); ?>
    </div>

    <?php
    // Nested replies, max 2 levels deep.
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
    if ( ! isset( $depth ) ) $depth = 0;

    if ( $depth < 1 ) :
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Template variable; table name from $wpdb->prefix is safe.
        $nested = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $wpdb->pvr_replies 
             WHERE parent_reply_id = %d AND status = 'approved'
             ORDER BY created_at ASC",
            $reply->id
        ) );

        if ( ! empty( $nested ) ) : ?>
            <div class="pvr-replies pvr-replies--nested">
                <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
                <?php foreach ( $nested as $reply ) :
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                    $depth = 1;
                    include PVREV_PLUGIN_DIR . 'frontend/templates/replies.php';
                endforeach; ?>
            </div>
        <?php endif;
    endif;
    ?>
</div>