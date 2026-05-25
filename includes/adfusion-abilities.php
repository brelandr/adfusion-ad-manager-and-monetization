<?php
/**
 * WordPress Abilities API integration (WordPress 6.9+).
 *
 * @package AdFusion
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta key: when set to '1', the ad is hidden from the frontend rotator and shortcode output.
 *
 * @var string
 */
define( 'ADF_AD_HIDDEN_META_KEY', '_adf_ad_hidden' );

/**
 * Bootstrap Abilities API hooks on init (categories/init fire lazily after init).
 *
 * @return void
 */
function adf_bootstrap_adfusion_abilities_on_init() {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	add_action( 'wp_abilities_api_categories_init', 'adf_register_adfusion_ability_categories', 5 );
	add_action( 'wp_abilities_api_init', 'adf_register_adfusion_block_abilities', 15 );
}
add_action( 'init', 'adf_bootstrap_adfusion_abilities_on_init', 5 );

/**
 * Registers AdFusion ability categories (before abilities).
 *
 * @return void
 */
function adf_register_adfusion_ability_categories() {
	wp_register_ability_category(
		'adfusion-ad-manager-and-monetization',
		array(
			'label'       => __( 'AdFusion', 'adfusion-ad-manager-and-monetization' ),
			'description' => __( 'Ad management, monetization, and AdSense-related abilities.', 'adfusion-ad-manager-and-monetization' ),
		)
	);
}

/**
 * Registers AdFusion abilities via the Abilities API.
 *
 * @return void
 */
function adf_register_adfusion_block_abilities() {
	adf_register_block_ability(
		ADFUSION_PLUGIN_SLUG . '/toggle-ad-visibility',
		array(
			'label'               => __( 'Toggle ad visibility', 'adfusion-ad-manager-and-monetization' ),
			'description'         => __( 'Shows or hides an ad on the frontend by ad post ID. If visible is omitted, the current state is toggled. Requires manage_options.', 'adfusion-ad-manager-and-monetization' ),
			'category'            => 'adfusion-ad-manager-and-monetization',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'ad_id'   => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'The adfusion_ad post ID.', 'adfusion-ad-manager-and-monetization' ),
					),
					'visible' => array(
						'type'        => 'boolean',
						'description' => __( 'Optional. Set false to hide, true to show. Omit to toggle.', 'adfusion-ad-manager-and-monetization' ),
					),
				),
				'required'             => array( 'ad_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success' => array(
						'type'        => 'boolean',
						'description' => __( 'Whether the update succeeded.', 'adfusion-ad-manager-and-monetization' ),
					),
					'ad_id'   => array(
						'type'        => 'integer',
						'description' => __( 'The ad post ID.', 'adfusion-ad-manager-and-monetization' ),
					),
					'visible' => array(
						'type'        => 'boolean',
						'description' => __( 'Whether the ad is visible after the operation.', 'adfusion-ad-manager-and-monetization' ),
					),
				),
				'required'   => array( 'success', 'ad_id', 'visible' ),
			),
			'execute_callback'    => 'adf_ability_execute_toggle_ad_visibility',
			'permission_callback' => 'adf_ability_permission_manage_options',
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
			),
		)
	);

	adf_register_block_ability(
		ADFUSION_PLUGIN_SLUG . '/fetch-revenue-last-7-days',
		array(
			'label'               => __( 'Fetch last 7 days revenue', 'adfusion-ad-manager-and-monetization' ),
			'description'         => __( 'Returns revenue summary for the last 7 days. AdFusion Free does not store revenue data; use AdFusion Premium for reporting integrations. Requires manage_options.', 'adfusion-ad-manager-and-monetization' ),
			'category'            => 'adfusion-ad-manager-and-monetization',
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'period_days'   => array(
						'type'        => 'integer',
						'description' => __( 'Rolling window in days.', 'adfusion-ad-manager-and-monetization' ),
					),
					'total_revenue' => array(
						'type'        => 'number',
						'description' => __( 'Total revenue in site currency when available.', 'adfusion-ad-manager-and-monetization' ),
					),
					'currency'      => array(
						'type'        => 'string',
						'description' => __( 'ISO currency code when available.', 'adfusion-ad-manager-and-monetization' ),
					),
					'available'     => array(
						'type'        => 'boolean',
						'description' => __( 'Whether detailed revenue data is available in this installation.', 'adfusion-ad-manager-and-monetization' ),
					),
					'message'       => array(
						'type'        => 'string',
						'description' => __( 'Human-readable status.', 'adfusion-ad-manager-and-monetization' ),
					),
				),
				'required'   => array( 'period_days', 'total_revenue', 'currency', 'available', 'message' ),
			),
			'execute_callback'    => 'adf_ability_execute_fetch_revenue_last_7_days',
			'permission_callback' => 'adf_ability_permission_manage_options',
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);
}

/**
 * Permission callback: only users who can manage options may run AdFusion abilities.
 *
 * @param mixed $input Optional validated input (same as execute).
 * @return bool
 */
function adf_ability_permission_manage_options( $input = null ) {
	unset( $input );
	return current_user_can( 'manage_options' );
}

/**
 * Execute: toggle ad visibility.
 *
 * @param array<string,mixed> $input Validated input.
 * @return array<string,mixed>|\WP_Error
 */
function adf_ability_execute_toggle_ad_visibility( $input ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return new WP_Error(
			'adfusion_ability_forbidden',
			__( 'You do not have permission to run this ability.', 'adfusion-ad-manager-and-monetization' ),
			array( 'status' => 403 )
		);
	}

	$ad_id = isset( $input['ad_id'] ) ? absint( $input['ad_id'] ) : 0;
	if ( $ad_id < 1 ) {
		return new WP_Error(
			'adfusion_ability_invalid_ad',
			__( 'A valid ad ID is required.', 'adfusion-ad-manager-and-monetization' ),
			array( 'status' => 400 )
		);
	}

	$post = get_post( $ad_id );
	if ( ! $post || 'adfusion_ad' !== $post->post_type ) {
		return new WP_Error(
			'adfusion_ability_invalid_ad',
			__( 'The specified post is not an AdFusion ad.', 'adfusion-ad-manager-and-monetization' ),
			array( 'status' => 404 )
		);
	}

	$currently_hidden = ( '1' === get_post_meta( $ad_id, ADF_AD_HIDDEN_META_KEY, true ) );

	if ( isset( $input['visible'] ) ) {
		$new_visible = (bool) $input['visible'];
	} else {
		$new_visible = ! $currently_hidden;
	}

	if ( $new_visible ) {
		delete_post_meta( $ad_id, ADF_AD_HIDDEN_META_KEY );
	} else {
		update_post_meta( $ad_id, ADF_AD_HIDDEN_META_KEY, '1' );
	}

	adf_invalidate_ad_caches_after_visibility_change( $ad_id );

	return array(
		'success' => true,
		'ad_id'   => $ad_id,
		'visible' => $new_visible,
	);
}

/**
 * Execute: revenue placeholder for Free (Premium may extend via filters later).
 *
 * @param mixed $input Optional input (unused).
 * @return array<string,mixed>|\WP_Error
 */
function adf_ability_execute_fetch_revenue_last_7_days( $input = null ) {
	unset( $input );
	if ( ! current_user_can( 'manage_options' ) ) {
		return new WP_Error(
			'adfusion_ability_forbidden',
			__( 'You do not have permission to run this ability.', 'adfusion-ad-manager-and-monetization' ),
			array( 'status' => 403 )
		);
	}

	$data = array(
		'period_days'   => 7,
		'total_revenue' => 0.0,
		'currency'      => '',
		'available'     => false,
		'message'       => __( 'Revenue tracking is not available in AdFusion Free. Install AdFusion Premium for AdSense and monetization reporting.', 'adfusion-ad-manager-and-monetization' ),
	);

	return apply_filters( 'adfusion_ability_revenue_last_7_days', $data );
}

/**
 * Invalidate group transients after visibility changes.
 *
 * @param int $ad_id Ad post ID.
 * @return void
 */
function adf_invalidate_ad_caches_after_visibility_change( $ad_id ) {
	$ad_id = absint( $ad_id );
	if ( $ad_id < 1 ) {
		return;
	}
	$terms = wp_get_post_terms( $ad_id, 'adfusion_group', array( 'fields' => 'slugs' ) );
	if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
		foreach ( $terms as $slug ) {
			delete_transient( ADFUSION_PLUGIN_SLUG . '_group_' . $slug );
		}
	}
	delete_transient( ADFUSION_PLUGIN_SLUG . '_ad_groups' );
}

/**
 * Meta query fragment: exclude ads hidden via the Abilities API.
 *
 * @return array<string,mixed>
 */
function adf_get_visible_ads_meta_query() {
	return array(
		'relation' => 'OR',
		array(
			'key'     => ADF_AD_HIDDEN_META_KEY,
			'compare' => 'NOT EXISTS',
		),
		array(
			'key'     => ADF_AD_HIDDEN_META_KEY,
			'value'   => '1',
			'compare' => '!=',
		),
	);
}

/**
 * Registers an ability with WordPress (Abilities API).
 *
 * WordPress core provides wp_register_ability(). This is the AdFusion wrapper used for block/editor tooling.
 *
 * @param string $name Ability name (namespace/ability-name).
 * @param array  $args Ability arguments.
 * @return \WP_Ability|null
 */
function adf_register_block_ability( $name, $args ) {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return null;
	}
	return wp_register_ability( $name, $args );
}
