<?php
/**
 * Duplicate AdFusion ads (post + meta + groups).
 *
 * @package AdFusion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin "Duplicate" action for the adfusion_ad post type.
 */
class AdFusion_Ad_Duplicator {

	/**
	 * Nonce action prefix (appended with source post ID).
	 */
	const NONCE_ACTION = 'adfusion_duplicate_ad';

	/**
	 * Post meta keys that must not be copied to a new ad.
	 *
	 * @var string[]
	 */
	private const META_EXCLUDE = array(
		'_edit_lock',
		'_edit_last',
		'_adf_legacy_impressions',
		'_adf_legacy_clicks',
		'_adf_live_impressions',
		'_adf_live_clicks',
		'_adf_live_viewable_impressions',
		'_adf_share_token',
		'_adf_share_token_expires',
		'_adf_sync_primary_id',
		'_adf_sync_remote_id',
		'_adf_stripe_session_id',
		'_adf_payment_status',
		'_adf_submission_source_id',
	);

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_filter( 'post_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_action( 'post_submitbox_misc_actions', array( $this, 'render_submitbox_action' ) );
		add_action( 'admin_action_adfusion_duplicate_ad', array( $this, 'handle_admin_duplicate' ) );
	}

	/**
	 * "Duplicate" link on the All Ads list table.
	 *
	 * @param array<string,string> $actions Row actions.
	 * @param WP_Post              $post    Post.
	 * @return array<string,string>
	 */
	public function add_row_action( $actions, $post ) {
		if ( ! $post instanceof WP_Post || 'adfusion_ad' !== $post->post_type ) {
			return $actions;
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		$url = $this->get_duplicate_url( $post->ID );
		if ( '' === $url ) {
			return $actions;
		}
		$actions['adf_duplicate'] = sprintf(
			'<a href="%s" aria-label="%s">%s</a>',
			esc_url( $url ),
			esc_attr(
				sprintf(
					/* translators: %s: ad title */
					__( 'Duplicate "%s"', 'adfusion-ad-manager-and-monetization' ),
					$post->post_title
				)
			),
			esc_html__( 'Duplicate', 'adfusion-ad-manager-and-monetization' )
		);
		return $actions;
	}

	/**
	 * Duplicate link in the publish box on the ad edit screen.
	 *
	 * @return void
	 */
	public function render_submitbox_action() {
		global $post;
		if ( ! $post instanceof WP_Post || 'adfusion_ad' !== $post->post_type ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		$url = $this->get_duplicate_url( $post->ID );
		if ( '' === $url ) {
			return;
		}
		?>
		<div class="misc-pub-section adf-duplicate-ad-link">
			<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Duplicate this ad', 'adfusion-ad-manager-and-monetization' ); ?></a>
		</div>
		<?php
	}

	/**
	 * Build a nonce-protected duplicate URL.
	 *
	 * @param int $post_id Source ad ID.
	 * @return string
	 */
	private function get_duplicate_url( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return '';
		}
		return wp_nonce_url(
			admin_url( 'admin.php?action=adfusion_duplicate_ad&post=' . $post_id ),
			self::NONCE_ACTION . '_' . $post_id
		);
	}

	/**
	 * Handle admin.php?action=adfusion_duplicate_ad.
	 *
	 * @return void
	 */
	public function handle_admin_duplicate() {
		if ( ! isset( $_GET['post'] ) ) {
			wp_die( esc_html__( 'Invalid ad ID.', 'adfusion-ad-manager-and-monetization' ), 400 );
		}

		$source_id = absint( wp_unslash( $_GET['post'] ) );
		if ( $source_id <= 0 ) {
			wp_die( esc_html__( 'Invalid ad ID.', 'adfusion-ad-manager-and-monetization' ), 400 );
		}

		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE_ACTION . '_' . $source_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'adfusion-ad-manager-and-monetization' ), 403 );
		}

		if ( ! current_user_can( 'edit_post', $source_id ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this ad.', 'adfusion-ad-manager-and-monetization' ), 403 );
		}

		$new_id = $this->duplicate_ad( $source_id );
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ), 500 );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'post'   => $new_id,
					'action' => 'edit',
					'adf_duplicated' => '1',
				),
				admin_url( 'post.php' )
			)
		);
		exit;
	}

	/**
	 * Clone an ad post, its meta, and ad group terms.
	 *
	 * @param int $source_id Source ad post ID.
	 * @return int|WP_Error New post ID or error.
	 */
	public function duplicate_ad( $source_id ) {
		$source_id = absint( $source_id );
		$source    = get_post( $source_id );
		if ( ! $source instanceof WP_Post || 'adfusion_ad' !== $source->post_type ) {
			return new WP_Error( 'adf_invalid_ad', __( 'The source ad could not be found.', 'adfusion-ad-manager-and-monetization' ) );
		}

		$copy_title = $source->post_title . ' ' . __( '(Copy)', 'adfusion-ad-manager-and-monetization' );

		$new_post_data = array(
			'post_type'    => 'adfusion_ad',
			'post_status'  => 'draft',
			'post_title'   => $copy_title,
			'post_content' => $source->post_content,
			'post_excerpt' => $source->post_excerpt,
			'post_author'  => get_current_user_id() > 0 ? get_current_user_id() : (int) $source->post_author,
		);

		$new_post_data = apply_filters( 'adfusion_duplicate_ad_post_data', $new_post_data, $source_id );

		$new_id = wp_insert_post( $new_post_data, true );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		$exclude_keys = apply_filters(
			'adfusion_duplicate_ad_meta_exclude',
			self::META_EXCLUDE,
			$source_id,
			$new_id
		);
		$exclude_keys = is_array( $exclude_keys ) ? array_map( 'strval', $exclude_keys ) : self::META_EXCLUDE;

		$all_meta = get_post_meta( $source_id );
		if ( is_array( $all_meta ) ) {
			foreach ( $all_meta as $meta_key => $values ) {
				if ( ! is_string( $meta_key ) || in_array( $meta_key, $exclude_keys, true ) ) {
					continue;
				}
				if ( ! is_array( $values ) ) {
					continue;
				}
				foreach ( $values as $value ) {
					add_post_meta( $new_id, $meta_key, maybe_unserialize( $value ) );
				}
			}
		}

		$taxonomies = apply_filters(
			'adfusion_duplicate_ad_taxonomies',
			array( 'adfusion_group' ),
			$source_id,
			$new_id
		);
		if ( is_array( $taxonomies ) ) {
			foreach ( $taxonomies as $taxonomy ) {
				$taxonomy = sanitize_key( (string) $taxonomy );
				if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
					continue;
				}
				$term_ids = wp_get_object_terms( $source_id, $taxonomy, array( 'fields' => 'ids' ) );
				if ( ! is_wp_error( $term_ids ) && ! empty( $term_ids ) ) {
					wp_set_object_terms( $new_id, array_map( 'absint', $term_ids ), $taxonomy );
				}
			}
		}

		/**
		 * Fires after an ad has been duplicated.
		 *
		 * @param int $new_id    New ad post ID.
		 * @param int $source_id Source ad post ID.
		 */
		do_action( 'adfusion_after_duplicate_ad', $new_id, $source_id );

		return (int) $new_id;
	}
}