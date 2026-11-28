<?php
/**
 * PVREV_Schema class
 *
 * Handles Schema.org markup for reviews by extending WooCommerce JSON-LD.
 *
 * @package PhotoVideoReviews
 */

defined( "ABSPATH" ) || exit;

/**
 * Class PVREV_Schema
 */
class PVREV_Schema {

/**
 * Register hooks for schema injection.
 *
 * @return void
 */
public function init() {
add_filter( "woocommerce_structured_data_product", [ $this, "inject_reviews_schema" ], 10, 2 );

// Yoast SEO compatibility
add_filter( "wpseo_schema_product", [ $this, "inject_reviews_schema_yoast" ], 10, 2 );

// Rank Math compatibility
add_filter( "rank_math/schema/product", [ $this, "inject_reviews_schema_rankmath" ], 10, 2 );
}

/**
 * Inject reviews and aggregate rating into WooCommerce product markup.
 *
 * @param array       $markup  Original structured data.
 * @param \WC_Product $product WooCommerce product object.
 * @return array Modified structured data.
 */
public function inject_reviews_schema( $markup, $product ) {
if ( ! is_a( $product, "WC_Product" ) ) {
return $markup;
}

[ $reviews_schema, $aggregate ] = $this->build_reviews_data( $product );

if ( ! empty( $reviews_schema ) ) {
$markup["review"] = $reviews_schema;
}

if ( null !== $aggregate ) {
$markup["aggregateRating"] = $aggregate;
}

return $markup;
}

/**
 * Yoast SEO schema compatibility.
 *
 * @param array $schema_data Original schema data.
 * @param mixed $context     Yoast schema context.
 * @return array Modified schema data.
 */
public function inject_reviews_schema_yoast( $schema_data, $context ) {
if ( ! defined( "WPSEO_VERSION" ) ) {
return $schema_data;
}

$product_id = get_the_ID();
if ( ! function_exists( "is_product" ) || ! is_product() || ! $product_id ) {
return $schema_data;
}

$product = wc_get_product( $product_id );
if ( ! is_a( $product, "WC_Product" ) ) {
return $schema_data;
}

[ $reviews_schema, $aggregate ] = $this->build_reviews_data( $product );

if ( ! empty( $reviews_schema ) ) {
$schema_data["review"] = $reviews_schema;
}

if ( null !== $aggregate ) {
$schema_data["aggregateRating"] = $aggregate;
}

return $schema_data;
}

/**
 * Rank Math schema compatibility.
 *
 * @param array $schema_data Original schema data.
 * @param array $jsonld      Rank Math JSON-LD data.
 * @return array Modified schema data.
 */
public function inject_reviews_schema_rankmath( $schema_data, $jsonld ) {
if ( ! defined( "RANK_MATH_VERSION" ) ) {
return $schema_data;
}

$product_id = get_the_ID();
if ( ! function_exists( "is_product" ) || ! is_product() || ! $product_id ) {
return $schema_data;
}

$product = wc_get_product( $product_id );
if ( ! is_a( $product, "WC_Product" ) ) {
return $schema_data;
}

[ $reviews_schema, $aggregate ] = $this->build_reviews_data( $product );

if ( ! empty( $reviews_schema ) ) {
$schema_data["review"] = $reviews_schema;
}

if ( null !== $aggregate ) {
$schema_data["aggregateRating"] = $aggregate;
}

return $schema_data;
}

/**
 * Shared logic to build reviews and aggregate rating data.
 *
 * @param \WC_Product $product WooCommerce product object.
 * @return array [ $reviews_schema, $aggregate ]
 */
private function build_reviews_data( $product ) {
$product_id = $product->get_id();

// Fetch last 10 approved reviews
$comments = get_comments( [
"post_id" => $product_id,
"status"  => "approve",
"type"    => "review",
"number"  => 10,
] );

$reviews_schema = [];
if ( ! empty( $comments ) ) {
foreach ( $comments as $comment ) {
$rating = get_comment_meta( $comment->comment_ID, "rating", true );

if ( "" === $rating || ! is_numeric( $rating ) ) {
continue;
}

$reviews_schema[] = [
"@type"         => "Review",
"author"        => [
"@type" => "Person",
"name"  => $comment->comment_author,
],
"datePublished" => gmdate( "Y-m-d", strtotime( $comment->comment_date ) ),
"reviewBody"    => wp_strip_all_tags( $comment->comment_content ),
"reviewRating"  => [
"@type"       => "Rating",
"ratingValue" => (int) $rating,
"bestRating"  => 5,
"worstRating" => 1,
],
];
}
}

$aggregate = null;
$review_count = $product->get_review_count();
if ( $review_count > 0 ) {
$aggregate = [
"@type"       => "AggregateRating",
"ratingValue" => $product->get_average_rating(),
"reviewCount" => $review_count,
"bestRating"  => 5,
"worstRating" => 1,
];
}

return [ $reviews_schema, $aggregate ];
}

/**
 * Calculate product rating summary including star distribution.
 *
 * @param int $product_id Product ID.
 * @return array Rating summary data.
 */
public function get_product_rating_summary( $product_id ) {
global $wpdb;

$product = wc_get_product( $product_id );
if ( ! $product ) {
return [
"average"      => 0.0,
"count"        => 0,
"distribution" => [ 5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0 ],
];
}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema rating aggregation query.
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT meta_value as rating, COUNT(*) as cnt
			FROM {$wpdb->comments}
			JOIN {$wpdb->commentmeta} ON {$wpdb->comments}.comment_ID = {$wpdb->commentmeta}.comment_id
			WHERE {$wpdb->comments}.comment_post_ID = %d
			  AND {$wpdb->comments}.comment_approved = \"1\"
			  AND {$wpdb->comments}.comment_type = \"review\"
			  AND {$wpdb->commentmeta}.meta_key = \"rating\"
			GROUP BY {$wpdb->commentmeta}.meta_value",
			$product_id
		) );

$distribution = [ 5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0 ];
foreach ( $results as $row ) {
$r = (int) $row->rating;
if ( isset( $distribution[ $r ] ) ) {
$distribution[ $r ] = (int) $row->cnt;
}
}

return [
"average"      => (float) $product->get_average_rating(),
"count"        => (int) $product->get_review_count(),
"distribution" => $distribution,
];
}
}
