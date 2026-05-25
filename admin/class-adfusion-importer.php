<?php
/**
 * Importer functionality to migrate ads and groups from other plugins.
 *
 * @package AdFusion
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Importer for migrating ads and groups from other plugins.
 */
class AdFusion_Importer {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_import_page' ) );
		add_action( 'admin_init', array( $this, 'process_import' ) );
	}

	/**
	 * Add the Import Tools submenu page.
	 *
	 * @return void
	 */
	public function add_import_page() {
		add_submenu_page(
			'edit.php?post_type=adfusion_ad',
			__( 'Import Ads', 'adfusion-ad-manager-and-monetization' ),
			__( 'Import Tools', 'adfusion-ad-manager-and-monetization' ),
			'manage_options',
			'adfusion-import',
			array( $this, 'render_import_page' )
		);
	}

	/**
	 * Render the Import Tools page.
	 *
	 * @return void
	 */
	public function render_import_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import Ads from Other Plugins', 'adfusion-ad-manager-and-monetization' ); ?></h1>

			<div style="display: flex; gap: 20px; flex-wrap: wrap; margin-top: 20px;">
				<div class="card" style="max-width: 500px; padding: 20px; margin: 0;">
					<h2><?php esc_html_e( '1. Main Importer', 'adfusion-ad-manager-and-monetization' ); ?></h2>
					<p><?php esc_html_e( 'Import all Ad Groups and Ads from WP Advanced Ads. This will automatically extract images and Destination URLs.', 'adfusion-ad-manager-and-monetization' ); ?></p>
					<p><em><?php esc_html_e( 'Note: Ads that have already been imported will be skipped.', 'adfusion-ad-manager-and-monetization' ); ?></em></p>

					<form method="post" action="">
						<?php wp_nonce_field( 'adfusion_import_advanced_ads', 'adfusion_import_nonce' ); ?>
						<input type="hidden" name="adfusion_action" value="import_advanced_ads">
						<?php submit_button( __( 'Run Main Import', 'adfusion-ad-manager-and-monetization' ), 'primary' ); ?>
					</form>
				</div>

				<div class="card" style="max-width: 500px; padding: 20px; margin: 0;">
					<h2><?php esc_html_e( '2. Retroactive Image & URL Update', 'adfusion-ad-manager-and-monetization' ); ?></h2>
					<p><?php esc_html_e( 'Did you run the importer before the Image/URL feature was added? Use this tool to scan previously imported ads and attach their missing images and links.', 'adfusion-ad-manager-and-monetization' ); ?></p>
					<p><em><?php esc_html_e( 'This safely matches ads by their exact title.', 'adfusion-ad-manager-and-monetization' ); ?></em></p>

					<form method="post" action="">
						<?php wp_nonce_field( 'adfusion_update_advanced_ads_images', 'adfusion_update_nonce' ); ?>
						<input type="hidden" name="adfusion_action" value="update_advanced_ads_images">
						<?php submit_button( __( 'Run Retroactive Update', 'adfusion-ad-manager-and-monetization' ), 'secondary' ); ?>
					</form>
				</div>
			</div>
		</div>
		<?php
		do_action( 'adfusion_after_import_page' );
	}

	/**
	 * Process import form submissions.
	 *
	 * @return void
	 */
	public function process_import() {
		if ( ! isset( $_POST['adfusion_action'] ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['adfusion_action'] ) );

		if ( 'import_advanced_ads' === $action ) {
			check_admin_referer( 'adfusion_import_advanced_ads', 'adfusion_import_nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'adfusion-ad-manager-and-monetization' ) );
			}
			$this->run_main_import();
			return;
		}

		if ( 'update_advanced_ads_images' === $action ) {
			check_admin_referer( 'adfusion_update_advanced_ads_images', 'adfusion_update_nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'adfusion-ad-manager-and-monetization' ) );
			}
			$this->run_retroactive_update();
			return;
		}
	}

	/**
	 * Run the main import from WP Advanced Ads.
	 *
	 * @return void
	 */
	private function run_main_import() {
		$imported_groups_count = 0;
		$imported_ads_count    = 0;
		$group_mapping         = array();

		// Step 1: Import groups (taxonomy).
		$adv_groups = get_terms(
			array(
				'taxonomy'   => 'advanced_ads_groups',
				'hide_empty' => false,
			)
		);

		if ( ! is_wp_error( $adv_groups ) && ! empty( $adv_groups ) ) {
			foreach ( $adv_groups as $old_term ) {
				$existing_term = term_exists( $old_term->name, 'adfusion_group' );

				if ( ! $existing_term ) {
					$new_term = wp_insert_term(
						$old_term->name,
						'adfusion_group',
						array(
							'description' => $old_term->description,
							'slug'        => $old_term->slug,
						)
					);

					if ( ! is_wp_error( $new_term ) ) {
						$group_mapping[ $old_term->term_id ] = $new_term['term_id'];
						++$imported_groups_count;
					}
				} else {
					$group_mapping[ $old_term->term_id ] = is_array( $existing_term ) ? $existing_term['term_id'] : $existing_term;
				}
			}
		}

		// Step 2: Import ads and assign to groups.
		$args = array(
			'post_type'      => 'advanced_ads',
			'posts_per_page' => -1,
			'post_status'    => 'any',
		);

		$adv_ads = get_posts( $args );

		if ( $adv_ads ) {
			foreach ( $adv_ads as $ad ) {
				if ( get_post_meta( $ad->ID, '_adfusion_imported', true ) ) {
					continue;
				}

				$new_ad_data = array(
					'post_title'  => sanitize_text_field( $ad->post_title ),
					'post_status' => $ad->post_status,
					'post_type'   => 'adfusion_ad',
				);

				$new_ad_id = wp_insert_post( $new_ad_data );

				if ( $new_ad_id && ! is_wp_error( $new_ad_id ) ) {
					$ad_options = get_post_meta( $ad->ID, 'advanced_ads_ad_options', true );
					$ad_options = is_array( $ad_options ) ? $ad_options : array();

					$image_id = $this->extract_image_id( $ad_options );
					$dest_url = $this->extract_destination_url( $ad_options );

					if ( $image_id && absint( $image_id ) ) {
						set_post_thumbnail( $new_ad_id, absint( $image_id ) );
						update_post_meta( $new_ad_id, '_adf_ad_type', 'image' );
						update_post_meta( $new_ad_id, '_adf_destination_url', esc_url_raw( $dest_url ) );
					} else {
						update_post_meta( $new_ad_id, '_adf_ad_type', 'code' );
						// Sanitize imported content with the same kses allowlist used for manually-entered ad code.
						update_post_meta( $new_ad_id, '_adf_ad_code', wp_kses( $ad->post_content, adfusion_get_allowed_ad_html_kses() ) );
					}

					update_post_meta( $ad->ID, '_adfusion_imported', true );

					$old_ad_terms = wp_get_post_terms( $ad->ID, 'advanced_ads_groups' );
					if ( ! is_wp_error( $old_ad_terms ) && ! empty( $old_ad_terms ) ) {
						$new_terms_to_assign = array();
						foreach ( $old_ad_terms as $old_term ) {
							if ( isset( $group_mapping[ $old_term->term_id ] ) ) {
								$new_terms_to_assign[] = (int) $group_mapping[ $old_term->term_id ];
							}
						}
						if ( ! empty( $new_terms_to_assign ) ) {
							wp_set_object_terms( $new_ad_id, $new_terms_to_assign, 'adfusion_group' );
						}
					}

					++$imported_ads_count;
				}
			}
		}

		$groups_count = $imported_groups_count;
		$ads_count    = $imported_ads_count;
		add_action(
			'admin_notices',
			function () use ( $ads_count, $groups_count ) {
				$class   = ( $ads_count > 0 || $groups_count > 0 ) ? 'notice-success' : 'notice-warning';
				$message = ( $ads_count > 0 || $groups_count > 0 )
				? sprintf(
					/* translators: 1: number of groups imported, 2: number of ads imported */
					__( 'Successfully imported %1$d groups and %2$d ads. You can now assign these groups to placements in the AdFusion Settings page.', 'adfusion-ad-manager-and-monetization' ),
					$groups_count,
					$ads_count
				)
				: __( 'No new WP Advanced Ads or Groups found to import.', 'adfusion-ad-manager-and-monetization' );

				printf( '<div class="notice %1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $message ) );
			}
		);

		do_action( 'adfusion_after_import', $imported_groups_count, $imported_ads_count );
	}

	/**
	 * Run the retroactive update: attach images and URLs to previously imported ads.
	 *
	 * @return void
	 */
	private function run_retroactive_update() {
		$updated_count = 0;

		$adfusion_ads = get_posts(
			array(
				'post_type'      => 'adfusion_ad',
				'posts_per_page' => -1,
				'post_status'    => 'any',
			)
		);

		$adv_ads = get_posts(
			array(
				'post_type'      => 'advanced_ads',
				'posts_per_page' => -1,
				'post_status'    => 'any',
			)
		);

		if ( empty( $adv_ads ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'No WP Advanced Ads found. Cannot run retroactive update.', 'adfusion-ad-manager-and-monetization' ) . '</p></div>';
				}
			);
			return;
		}

		// Index Advanced Ads by title for matching.
		$adv_ads_by_title = array();
		foreach ( $adv_ads as $adv_ad ) {
			$title = $adv_ad->post_title;
			if ( ! isset( $adv_ads_by_title[ $title ] ) ) {
				$adv_ads_by_title[ $title ] = array();
			}
			$adv_ads_by_title[ $title ][] = $adv_ad;
		}

		foreach ( $adfusion_ads as $adfusion_ad ) {
			$title = $adfusion_ad->post_title;
			if ( empty( $title ) || ! isset( $adv_ads_by_title[ $title ] ) ) {
				continue;
			}

			// Use the first matching Advanced Ad (exact title match).
			$adv_ad     = $adv_ads_by_title[ $title ][0];
			$ad_options = get_post_meta( $adv_ad->ID, 'advanced_ads_ad_options', true );
			$ad_options = is_array( $ad_options ) ? $ad_options : array();

			$image_id = $this->extract_image_id( $ad_options );
			$dest_url = $this->extract_destination_url( $ad_options );

			// Only update if we have an image to attach.
			if ( $image_id && absint( $image_id ) ) {
				// Verify attachment exists.
				if ( wp_attachment_is_image( absint( $image_id ) ) ) {
					set_post_thumbnail( $adfusion_ad->ID, absint( $image_id ) );
					update_post_meta( $adfusion_ad->ID, '_adf_ad_type', 'image' );
					update_post_meta( $adfusion_ad->ID, '_adf_destination_url', esc_url_raw( $dest_url ) );
					++$updated_count;
				}
			}
		}

		$count = $updated_count;
		add_action(
			'admin_notices',
			function () use ( $count ) {
				$class   = $count > 0 ? 'notice-success' : 'notice-warning';
				$message = $count > 0
				? sprintf(
					/* translators: 1: number of ads updated */
					__( 'Retroactive update complete: %1$d ad(s) now have images and destination URLs attached.', 'adfusion-ad-manager-and-monetization' ),
					$count
				)
				: __( 'No ads were updated. Either no matching ads were found (by title) or the source Advanced Ads had no image data.', 'adfusion-ad-manager-and-monetization' );

				printf( '<div class="notice %1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $message ) );
			}
		);

		do_action( 'adfusion_after_retroactive_update', $updated_count );
	}

	/**
	 * Extract image ID from Advanced Ads ad options.
	 *
	 * @param array<string,mixed> $ad_options Advanced Ads ad options.
	 * @return int|false Image attachment ID or false.
	 */
	private function extract_image_id( $ad_options ) {
		if ( empty( $ad_options ) || ! is_array( $ad_options ) ) {
			return false;
		}

		if ( ! empty( $ad_options['output']['image_id'] ) ) {
			return absint( $ad_options['output']['image_id'] );
		}

		if ( ! empty( $ad_options['image_id'] ) ) {
			return absint( $ad_options['image_id'] );
		}

		return false;
	}

	/**
	 * Extract destination URL from Advanced Ads ad options.
	 *
	 * @param array<string,mixed> $ad_options Advanced Ads ad options.
	 * @return string URL or empty string.
	 */
	private function extract_destination_url( $ad_options ) {
		if ( empty( $ad_options ) || ! is_array( $ad_options ) ) {
			return '';
		}

		$output = isset( $ad_options['output'] ) && is_array( $ad_options['output'] ) ? $ad_options['output'] : $ad_options;

		$url_keys = array( 'url', 'link', 'output_url' );
		foreach ( $url_keys as $key ) {
			if ( ! empty( $output[ $key ] ) && is_string( $output[ $key ] ) ) {
				return esc_url_raw( $output[ $key ] );
			}
		}

		foreach ( $url_keys as $key ) {
			if ( ! empty( $ad_options[ $key ] ) && is_string( $ad_options[ $key ] ) ) {
				return esc_url_raw( $ad_options[ $key ] );
			}
		}

		return '';
	}
}
