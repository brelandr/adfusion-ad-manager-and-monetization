<?php
/**
 * Same-request ad deduplication helpers (prevent one adfusion_ad from rotating into multiple placements).
 *
 * @package AdFusion
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Global keyed by adfusion_ad post ID; see adf_register_rendered_ad_id_this_request().
$GLOBALS['_adf_request_rendered_ads'] = array();

/**
 * Whether to avoid showing the same ad twice on one pageload across groups/placements.
 *
 * @since 1.2.2
 * @return bool
 */
function adf_should_deduplicate_ads_same_request() {
	return (bool) apply_filters( 'adfusion_deduplicate_ads_same_request', true );
}

/**
 * IDs already surfaced this HTTP request when dedupe is enabled.
 *
 * @since 1.2.2
 * @return array<int>
 */
function adf_get_rendered_ad_ids_this_request() {
	if ( empty( $GLOBALS['_adf_request_rendered_ads'] ) || ! is_array( $GLOBALS['_adf_request_rendered_ads'] ) ) {
		return array();
	}
	return array_map( 'absint', array_keys( $GLOBALS['_adf_request_rendered_ads'] ) );
}

/**
 * Mark an ad as shown for this pageload rotation pool.
 *
 * @since 1.2.2
 * @param int $post_id Ad post ID (adfusion_ad).
 * @return void
 */
function adf_register_rendered_ad_id_this_request( $post_id ) {
	if ( ! adf_should_deduplicate_ads_same_request() ) {
		return;
	}
	$id = absint( $post_id );
	if ( $id < 1 ) {
		return;
	}
	if ( empty( $GLOBALS['_adf_request_rendered_ads'] ) || ! is_array( $GLOBALS['_adf_request_rendered_ads'] ) ) {
		$GLOBALS['_adf_request_rendered_ads'] = array();
	}
	$GLOBALS['_adf_request_rendered_ads'][ $id ] = true;
}

/**
 * Merge caller excludes with IDs already surfaced this request.
 *
 * @since 1.2.2
 * @param array<int|string> $exclude_ids Candidate IDs.
 * @return array<int>
 */
function adf_merge_exclude_ids_with_request_dedupes( $exclude_ids ) {
	$merged = array_map( 'absint', (array) $exclude_ids );
	$merged = array_values( array_unique( array_filter( $merged ) ) );
	if ( ! adf_should_deduplicate_ads_same_request() ) {
		return $merged;
	}
	return array_values( array_unique( array_merge( $merged, adf_get_rendered_ad_ids_this_request() ) ) );
}

/**
 * Hook: record shortcode-rendered ads for dedupe ordering.
 *
 * @since 1.2.2
 * @param int $post_id Ad post ID.
 * @return void
 */
function adf_dedupe_on_after_shortcode_render( $post_id ) {
	adf_register_rendered_ad_id_this_request( $post_id );
}
add_action( 'adfusion_after_ad_rendered', 'adf_dedupe_on_after_shortcode_render', 1, 1 );
