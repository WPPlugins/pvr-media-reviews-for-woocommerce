<?php
defined( 'ABSPATH' ) || exit;

// Wrapper for the reviews list: renders review-list.php and exposes the
// final HTML to the pvrev_review_list_html filter. Returned by
// PVREV_Hooks::override_reviews_template() instead of review-list.php.
// Theme override must keep the ob_start()/ob_get_clean() shape and the
// pvrev_review_list_html filter call, or the list breaks on every surface.
// @version 1.3.1
ob_start();
include pvrev_get_template_path( 'review-list.php' );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$list_html = (string) ob_get_clean();

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filterable markup, escaping is the overriding party's responsibility.
echo apply_filters( 'pvrev_review_list_html', $list_html );
