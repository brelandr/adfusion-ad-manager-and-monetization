<?php
/**
 * Admin-specific functionality of the plugin.
 *
 * @package AdFusion
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin-specific functionality for AdFusion.
 */
class AdFusion_Admin {

	/**
	 * Bulk tools instance (Export/Import CSV).
	 *
	 * @var AdFusion_Bulk_Tools
	 */
	private $bulk_tools;

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Hook into WordPress to add and save meta boxes.
		add_action( 'add_meta_boxes', array( $this, 'add_ad_meta_boxes' ) );
		add_action( 'save_post_adfusion_ad', array( $this, 'save_ad_meta_data' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_ad_edit_scripts' ) );

		// Settings page for automatic ad injection.
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );

		// Initialize the Importer Tools.
		require_once ADFUSION_PLUGIN_DIR . 'admin/class-adfusion-importer.php';
		new AdFusion_Importer();

		// Initialize Bulk Tools (Export/Import CSV).
		require_once ADFUSION_PLUGIN_DIR . 'admin/class-adfusion-bulk-tools.php';
		$this->bulk_tools = new AdFusion_Bulk_Tools();

		require_once ADFUSION_PLUGIN_DIR . 'admin/class-adfusion-ad-duplicator.php';
		new AdFusion_Ad_Duplicator();

		add_action( 'admin_post_adfusion_save_group_dimensions', array( $this, 'handle_save_group_dimensions' ) );
	}

	/** Term meta keys for Ad Group max dimensions (shared with Premium). */
	const META_MAX_WIDTH        = '_adf_max_width';
	const META_MAX_HEIGHT       = '_adf_max_height';
	const META_MAX_WIDTH_UNIT   = '_adf_max_width_unit';
	const META_MAX_HEIGHT_UNIT  = '_adf_max_height_unit';

	/**
	 * Enqueue media library and admin scripts on Ad edit and Add New screens only.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_ad_edit_scripts( $hook_suffix ) {
		if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'adfusion_ad' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_media();
		$script_url = defined( 'ADFUSION_PREMIUM_URL' )
			? ADFUSION_PREMIUM_URL . 'assets/js/adf-admin-media.js'
			: ADFUSION_PLUGIN_URL . 'assets/js/adf-admin-media.js';
		wp_enqueue_script(
			'adf-admin-media',
			$script_url,
			array( 'jquery' ),
			defined( 'ADFUSION_PREMIUM_VERSION' ) ? ADFUSION_PREMIUM_VERSION : ADFUSION_VERSION,
			true
		);
		wp_localize_script(
			'adf-admin-media',
			'adfAdminMedia',
			array(
				'selectImage'  => __( 'Select or Upload Image', 'adfusion-ad-manager-and-monetization' ),
				'useThisImage' => __( 'Use this image', 'adfusion-ad-manager-and-monetization' ),
			)
		);
	}

	/**
	 * Register the custom meta box for the 'adfusion_ad' post type.
	 *
	 * @return void
	 */
	public function add_ad_meta_boxes() {
		add_meta_box(
			'adfusion_ad_details',               // Unique ID for the meta box.
			__( 'Ad Details & Configuration', 'adfusion-ad-manager-and-monetization' ), // Meta box title.
			array( $this, 'render_ad_meta_box' ), // Callback function to render the HTML.
			'adfusion_ad',                       // Post type to display it on.
			'normal',                            // Placement on the screen (normal, side, advanced).
			'high'                               // Priority.
		);
	}

	/**
	 * Render the HTML inside the custom meta box.
	 *
	 * @param WP_Post $post The current post object.
	 * @return void
	 */
	public function render_ad_meta_box( $post ) {
		// Add a nonce field for security to verify the request later.
		wp_nonce_field( 'adfusion_save_ad_data', 'adfusion_ad_meta_nonce' );

		// Retrieve existing values from the database if they exist.
		$ad_type         = get_post_meta( $post->ID, '_adf_ad_type', true );
		$destination_url = get_post_meta( $post->ID, '_adf_destination_url', true );
		if ( empty( $destination_url ) ) {
			$destination_url = get_post_meta( $post->ID, '_adf_ad_url', true );
		}
		$start_datetime  = get_post_meta( $post->ID, '_adf_start_datetime', true );
		$end_datetime    = get_post_meta( $post->ID, '_adf_end_datetime', true );
		if ( empty( $start_datetime ) ) {
			$start_date     = get_post_meta( $post->ID, '_adf_start_date', true );
			$start_datetime = ! empty( $start_date ) ? $start_date . ' 00:00:00' : '';
		}
		if ( empty( $end_datetime ) ) {
			$end_date     = get_post_meta( $post->ID, '_adf_end_date', true );
			$end_datetime = ! empty( $end_date ) ? $end_date . ' 23:59:59' : '';
		}
		$start_date_val   = ! empty( $start_datetime ) ? substr( $start_datetime, 0, 10 ) : '';
		$start_time_val   = ! empty( $start_datetime ) ? substr( $start_datetime, 11, 5 ) : '';
		$end_date_val     = ! empty( $end_datetime ) ? substr( $end_datetime, 0, 10 ) : '';
		$end_time_val     = ! empty( $end_datetime ) ? substr( $end_datetime, 11, 5 ) : '';
		$ad_code          = get_post_meta( $post->ID, '_adf_ad_code', true );
		$google_ad_slot   = get_post_meta( $post->ID, '_adf_google_ad_slot', true );
		$ad_image         = get_post_meta( $post->ID, '_adf_ad_image', true );
		$ad_image_mobile  = get_post_meta( $post->ID, '_adf_ad_image_mobile', true );
		$adf_desktop_only = get_post_meta( $post->ID, '_adf_desktop_only', true );
		$adf_mobile_only  = get_post_meta( $post->ID, '_adf_mobile_only', true );

		// Default to 'image' if no type is set.
		if ( empty( $ad_type ) ) {
			$ad_type = 'image';
		}

		// Begin HTML output.
		?>
		<style>
			.adf-meta-row { margin-bottom: 15px; }
			.adf-meta-row label { display: block; font-weight: bold; margin-bottom: 5px; }
			.adf-meta-row input[type="text"],
			.adf-meta-row input[type="url"],
			.adf-meta-row input[type="date"],
			.adf-meta-row input[type="time"],
			.adf-meta-row select,
			.adf-meta-row textarea { width: 100%; max-width: 100%; }
			.adf-help-text { font-size: 12px; color: #666; font-style: italic; display: block; margin-top: 3px; }
		</style>

		<div class="adf-meta-row">
			<label for="adf_ad_type"><?php esc_html_e( 'Ad Type', 'adfusion-ad-manager-and-monetization' ); ?></label>
			<select name="adf_ad_type" id="adf_ad_type">
				<option value="image" <?php selected( $ad_type, 'image' ); ?>><?php esc_html_e( 'Image Ad (Use Featured Image)', 'adfusion-ad-manager-and-monetization' ); ?></option>
				<option value="code" <?php selected( $ad_type, 'code' ); ?>><?php esc_html_e( 'Custom Code / HTML / AdSense', 'adfusion-ad-manager-and-monetization' ); ?></option>
				<option value="text" <?php selected( $ad_type, 'text' ); ?>><?php esc_html_e( 'Plain Text', 'adfusion-ad-manager-and-monetization' ); ?></option>
			</select>
		</div>

		<div class="adf-meta-row">
			<label for="adf_destination_url"><?php esc_html_e( 'Destination URL', 'adfusion-ad-manager-and-monetization' ); ?></label>
			<input type="url" name="adf_destination_url" id="adf_destination_url" value="<?php echo esc_attr( esc_url( $destination_url ? $destination_url : '' ) ); ?>" placeholder="https://example.com" />
			<span class="adf-help-text"><?php esc_html_e( 'Where should the user go when they click this ad?', 'adfusion-ad-manager-and-monetization' ); ?></span>
		</div>

		<div class="adf-meta-row">
			<label for="adf_ad_image"><?php esc_html_e( 'Desktop Image (Standard)', 'adfusion-ad-manager-and-monetization' ); ?></label>
			<div class="adf-media-field">
				<input type="text" name="adf_ad_image" id="adf_ad_image" value="<?php echo esc_attr( esc_url( $ad_image ? $ad_image : '' ) ); ?>" placeholder="https://example.com/ad-desktop.jpg" style="width:70%;" />
				<button type="button" class="button adf-upload-button" data-target="adf_ad_image"><?php esc_html_e( 'Select Image', 'adfusion-ad-manager-and-monetization' ); ?></button>
				<div class="adf-preview" id="adf_ad_image_preview" style="margin-top:10px;">
					<?php if ( ! empty( $ad_image ) ) : ?>
						<img src="<?php echo esc_url( $ad_image ); ?>" alt="" style="max-width:150px;" />
					<?php endif; ?>
				</div>
			</div>
			<span class="adf-help-text"><?php esc_html_e( 'Image URL for desktop. If empty, Featured Image is used.', 'adfusion-ad-manager-and-monetization' ); ?></span>
		</div>

		<div class="adf-meta-row">
			<label for="adf_ad_image_mobile"><?php esc_html_e( 'Mobile Image (Optional)', 'adfusion-ad-manager-and-monetization' ); ?></label>
			<div class="adf-media-field">
				<input type="text" name="adf_ad_image_mobile" id="adf_ad_image_mobile" value="<?php echo esc_attr( esc_url( $ad_image_mobile ? $ad_image_mobile : '' ) ); ?>" placeholder="https://example.com/ad-mobile.jpg" style="width:70%;" />
				<button type="button" class="button adf-upload-button" data-target="adf_ad_image_mobile"><?php esc_html_e( 'Select Image', 'adfusion-ad-manager-and-monetization' ); ?></button>
				<div class="adf-preview" id="adf_ad_image_mobile_preview" style="margin-top:10px;">
					<?php if ( ! empty( $ad_image_mobile ) ) : ?>
						<img src="<?php echo esc_url( $ad_image_mobile ); ?>" alt="" style="max-width:150px;" />
					<?php endif; ?>
				</div>
			</div>
			<span class="adf-help-text"><?php esc_html_e( 'Image URL for mobile devices. If set, used when visitor is on mobile.', 'adfusion-ad-manager-and-monetization' ); ?></span>
		</div>

		<div class="adf-meta-row">
			<strong><?php esc_html_e( 'Device Targeting', 'adfusion-ad-manager-and-monetization' ); ?></strong>
			<span class="adf-help-text"><?php esc_html_e( 'Restrict this ad to specific device types. Leave both unchecked to show on all devices.', 'adfusion-ad-manager-and-monetization' ); ?></span>
			<div style="margin-top: 8px;">
				<label><input type="checkbox" name="adf_desktop_only" value="1" <?php checked( $adf_desktop_only, '1' ); ?> /> <?php esc_html_e( 'Show on Desktop only', 'adfusion-ad-manager-and-monetization' ); ?></label><br>
				<label><input type="checkbox" name="adf_mobile_only" value="1" <?php checked( $adf_mobile_only, '1' ); ?> /> <?php esc_html_e( 'Show on Mobile only', 'adfusion-ad-manager-and-monetization' ); ?></label>
			</div>
		</div>

		<div class="adf-meta-row">
			<label for="adf_ad_code"><?php esc_html_e( 'Ad Code / Snippet (For Code or Text Ads)', 'adfusion-ad-manager-and-monetization' ); ?></label>
			<textarea name="adf_ad_code" id="adf_ad_code" rows="5" placeholder=""><?php echo esc_textarea( is_string( $ad_code ) ? $ad_code : '' ); ?></textarea>
			<span class="adf-help-text"><?php esc_html_e( 'Leave blank if this is an Image Ad.', 'adfusion-ad-manager-and-monetization' ); ?></span>
		</div>

		<div class="adf-meta-row">
			<label for="adf_google_ad_slot"><?php esc_html_e( 'Google AdSense Slot ID', 'adfusion-ad-manager-and-monetization' ); ?></label>
			<input type="text" name="adf_google_ad_slot" id="adf_google_ad_slot" value="<?php echo esc_attr( is_scalar( $google_ad_slot ) ? (string) $google_ad_slot : '' ); ?>" placeholder="1234567890" />
			<span class="adf-help-text"><?php esc_html_e( 'Optional. Used when AdSense fallback is enabled and no local ad is available.', 'adfusion-ad-manager-and-monetization' ); ?></span>
		</div>

		<div class="adf-meta-row">
			<strong><?php esc_html_e( 'Schedule', 'adfusion-ad-manager-and-monetization' ); ?></strong>
			<span class="adf-help-text"><?php esc_html_e( 'Ads automatically expire outside this range. Uses site timezone. Time format: HH:MM (e.g. 09:00). Leave blank to run indefinitely.', 'adfusion-ad-manager-and-monetization' ); ?></span>
		</div>
		<div class="adf-schedule-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px 24px; max-width: 600px;">
			<div class="adf-meta-row">
				<label for="adf_start_date"><?php esc_html_e( 'Start Date', 'adfusion-ad-manager-and-monetization' ); ?></label>
				<input type="date" name="adf_start_date" id="adf_start_date" value="<?php echo esc_attr( $start_date_val ); ?>" />
			</div>
			<div class="adf-meta-row">
				<label for="adf_start_time"><?php esc_html_e( 'Start Time', 'adfusion-ad-manager-and-monetization' ); ?></label>
				<input type="text" name="adf_start_time" id="adf_start_time" value="<?php echo esc_attr( $start_time_val ); ?>" placeholder="<?php esc_attr_e( '09:00', 'adfusion-ad-manager-and-monetization' ); ?>" maxlength="5" style="width: 100px;" />
			</div>
			<div class="adf-meta-row">
				<label for="adf_end_date"><?php esc_html_e( 'End Date', 'adfusion-ad-manager-and-monetization' ); ?></label>
				<input type="date" name="adf_end_date" id="adf_end_date" value="<?php echo esc_attr( $end_date_val ); ?>" />
			</div>
			<div class="adf-meta-row">
				<label for="adf_end_time"><?php esc_html_e( 'End Time', 'adfusion-ad-manager-and-monetization' ); ?></label>
				<input type="text" name="adf_end_time" id="adf_end_time" value="<?php echo esc_attr( $end_time_val ); ?>" placeholder="<?php esc_attr_e( '23:59', 'adfusion-ad-manager-and-monetization' ); ?>" maxlength="5" style="width: 100px;" />
			</div>
		</div>
		<?php
	}

	/**
	 * Save the meta box data to the database when the post is saved.
	 *
	 * @param int $post_id The ID of the post being saved.
	 * @return void
	 */
	public function save_ad_meta_data( $post_id ) {
		// 1. Verify the nonce for security (must be first).
		if ( ! isset( $_POST['adfusion_ad_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['adfusion_ad_meta_nonce'] ) ), 'adfusion_save_ad_data' ) ) {
			return;
		}

		// 2. Ignore autosaves.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// 3. Do not save meta on revisions.
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		// 4. Check the user's permissions.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// 5. Sanitize and save the Ad Type.
		if ( isset( $_POST['adf_ad_type'] ) ) {
			$ad_type = sanitize_text_field( wp_unslash( $_POST['adf_ad_type'] ) );
			$allowed = array( 'image', 'code', 'text' );
			if ( in_array( $ad_type, $allowed, true ) ) {
				update_post_meta( $post_id, '_adf_ad_type', $ad_type );
			}
		}

		// 6. Sanitize and save the Destination URL.
		if ( isset( $_POST['adf_destination_url'] ) ) {
			$destination_url = esc_url_raw( wp_unslash( $_POST['adf_destination_url'] ) );
			update_post_meta( $post_id, '_adf_destination_url', $destination_url );
			update_post_meta( $post_id, '_adf_ad_url', $destination_url );
		}

		// 7. Sanitize and save Desktop Image URL.
		if ( isset( $_POST['adf_ad_image'] ) ) {
			update_post_meta( $post_id, '_adf_ad_image', esc_url_raw( wp_unslash( $_POST['adf_ad_image'] ) ) );
		}

		// 8. Sanitize and save Mobile Image URL.
		if ( isset( $_POST['adf_ad_image_mobile'] ) ) {
			update_post_meta( $post_id, '_adf_ad_image_mobile', esc_url_raw( wp_unslash( $_POST['adf_ad_image_mobile'] ) ) );
		}

		// 9. Device targeting (checkboxes only submit when checked).
		$desktop_only = '';
		if ( isset( $_POST['adf_desktop_only'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['adf_desktop_only'] ) ) ) {
			$desktop_only = '1';
		}
		update_post_meta( $post_id, '_adf_desktop_only', $desktop_only );

		$mobile_only = '';
		if ( isset( $_POST['adf_mobile_only'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['adf_mobile_only'] ) ) ) {
			$mobile_only = '1';
		}
		update_post_meta( $post_id, '_adf_mobile_only', $mobile_only );

		// 10. Ad Code (AdSense/custom HTML requires unfiltered_html).
		if ( isset( $_POST['adf_ad_code'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Ad code intentionally stored raw for AdSense; sanitized via wp_kses_post for users without unfiltered_html.
			$ad_code = wp_unslash( $_POST['adf_ad_code'] );
			if ( current_user_can( 'unfiltered_html' ) ) {
				update_post_meta( $post_id, '_adf_ad_code', $ad_code );
			} else {
				update_post_meta( $post_id, '_adf_ad_code', wp_kses_post( $ad_code ) );
			}
		}

		// 11. Google Ad Slot (alphanumeric / typical slot format).
		if ( isset( $_POST['adf_google_ad_slot'] ) ) {
			$google_ad_slot = preg_replace( '/[^0-9a-zA-Z_-]/', '', sanitize_text_field( wp_unslash( $_POST['adf_google_ad_slot'] ) ) );
			update_post_meta( $post_id, '_adf_google_ad_slot', $google_ad_slot );
		}

		// 12. Start Date & Time (dates must be Y-m-d).
		$start_date = '';
		if ( isset( $_POST['adf_start_date'] ) ) {
			$start_date = $this->validate_adf_date_ymd( sanitize_text_field( wp_unslash( $_POST['adf_start_date'] ) ) );
		}
		$start_time = '';
		if ( isset( $_POST['adf_start_time'] ) ) {
			$start_time = preg_replace( '/[^0-9:]/', '', sanitize_text_field( wp_unslash( $_POST['adf_start_time'] ) ) );
		}
		if ( preg_match( '/^\d{1,2}:\d{2}$/', $start_time ) ) {
			$parts      = explode( ':', $start_time );
			$start_time = sprintf( '%02d:%02d', (int) $parts[0], (int) $parts[1] );
		} else {
			$start_time = '';
		}
		$start_val = ( ! empty( $start_date ) && ! empty( $start_time ) ) ? $start_date . ' ' . $start_time . ':00' : ( ! empty( $start_date ) ? $start_date . ' 00:00:00' : '' );
		update_post_meta( $post_id, '_adf_start_datetime', $start_val );

		// 13. End Date & Time.
		$end_date = '';
		if ( isset( $_POST['adf_end_date'] ) ) {
			$end_date = $this->validate_adf_date_ymd( sanitize_text_field( wp_unslash( $_POST['adf_end_date'] ) ) );
		}
		$end_time = '';
		if ( isset( $_POST['adf_end_time'] ) ) {
			$end_time = preg_replace( '/[^0-9:]/', '', sanitize_text_field( wp_unslash( $_POST['adf_end_time'] ) ) );
		}
		if ( preg_match( '/^\d{1,2}:\d{2}$/', $end_time ) ) {
			$parts    = explode( ':', $end_time );
			$end_time = sprintf( '%02d:%02d', (int) $parts[0], (int) $parts[1] );
		} else {
			$end_time = '';
		}
		$end_val = ( ! empty( $end_date ) && ! empty( $end_time ) ) ? $end_date . ' ' . $end_time . ':00' : ( ! empty( $end_date ) ? $end_date . ' 23:59:59' : '' );
		update_post_meta( $post_id, '_adf_end_datetime', $end_val );

		do_action( 'adfusion_after_save_ad_meta', $post_id );
	}

	/**
	 * Validate a sanitized string is Y-m-d or return empty.
	 *
	 * @param string $sanitized Already sanitized text (e.g. from sanitize_text_field).
	 * @return string Empty or Y-m-d.
	 */
	private function validate_adf_date_ymd( $sanitized ) {
		if ( '' === $sanitized || ! is_string( $sanitized ) ) {
			return '';
		}
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $sanitized ) ) {
			return '';
		}
		return $sanitized;
	}

	/**
	 * Add Settings submenu under AdFusion CPT.
	 *
	 * @return void
	 */
	public function add_settings_page() {
		add_submenu_page(
			'edit.php?post_type=adfusion_ad',
			__( 'Settings', 'adfusion-ad-manager-and-monetization' ),
			__( 'Settings', 'adfusion-ad-manager-and-monetization' ),
			'manage_options',
			'adfusion-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings for automatic ad injection.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'adfusion_settings_group',
			'adfusion_before_content_group',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
		register_setting(
			'adfusion_settings_group',
			'adfusion_after_content_group',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
		register_setting(
			'adfusion_settings_group',
			'adfusion_premium_popup_duration_seconds',
			array(
				'type'              => 'integer',
				'default'           => 30,
				'sanitize_callback' => function ( $value ) {
					$val = absint( $value );
					return $val >= 0 ? $val : 30;
				},
			)
		);
		register_setting(
			'adfusion_settings_group',
			'adfusion_story_header_position',
			array(
				'type'              => 'string',
				'default'           => 'above',
				'sanitize_callback' => function ( $value ) {
					return in_array( $value, array( 'above', 'below' ), true ) ? $value : 'above';
				},
			)
		);
		register_setting(
			'adfusion_settings_group',
			'adf_ads_txt_enabled',
			array(
				'type'              => 'string',
				'default'           => '1',
				'sanitize_callback' => function ( $value ) {
					return ( ! empty( $value ) && '1' === (string) $value ) ? '1' : '0';
				},
			)
		);
		if ( ! defined( 'ADFUSION_PREMIUM_VERSION' ) ) {
			register_setting(
				'adfusion_settings_group',
				'adf_google_adsense_id',
				array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'default'           => '',
				)
			);
		}
	}

	/**
	 * Render the Settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'adfusion-ad-manager-and-monetization' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab is display-only; sanitized.
		$current_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
		$base_url    = add_query_arg(
			array(
				'post_type' => 'adfusion_ad',
				'page'      => 'adfusion-settings',
			),
			admin_url( 'edit.php' )
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AdFusion Settings', 'adfusion-ad-manager-and-monetization' ); ?></h1>
			<nav class="nav-tab-wrapper wp-clearfix" style="margin-bottom: 20px;">
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'settings', $base_url ) ); ?>" class="nav-tab <?php echo esc_attr( 'settings' === $current_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Settings', 'adfusion-ad-manager-and-monetization' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'dimensions', $base_url ) ); ?>" class="nav-tab <?php echo esc_attr( 'dimensions' === $current_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Max Dimensions', 'adfusion-ad-manager-and-monetization' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'tools', $base_url ) ); ?>" class="nav-tab <?php echo esc_attr( 'tools' === $current_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Tools', 'adfusion-ad-manager-and-monetization' ); ?></a>
			</nav>
		<?php
		if ( 'dimensions' === $current_tab ) {
			$this->render_dimensions_tab();
			echo '</div>';
			return;
		}
		if ( 'tools' === $current_tab ) {
			$this->render_import_notices();
			$this->bulk_tools->render_tools_tab();
			echo '</div>';
			return;
		}

		$cache_key = ADFUSION_PLUGIN_SLUG . '_ad_groups';
		$ad_groups = get_transient( $cache_key );
		if ( false === $ad_groups ) {
			$ad_groups = get_terms(
				array(
					'taxonomy'   => 'adfusion_group',
					'hide_empty' => false,
				)
			);
			if ( ! is_wp_error( $ad_groups ) ) {
				set_transient( $cache_key, $ad_groups, DAY_IN_SECONDS );
			} else {
				$ad_groups = array();
			}
		}

		if ( is_wp_error( $ad_groups ) ) {
			$ad_groups = array();
		}
		?>
			<form method="post" action="options.php">
				<?php settings_fields( 'adfusion_settings_group' ); ?>
				<table class="form-table">
					<tr valign="top">
						<th scope="row"><?php esc_html_e( 'Before Content Ad Group', 'adfusion-ad-manager-and-monetization' ); ?></th>
						<td>
							<select name="adfusion_before_content_group">
								<option value=""><?php esc_html_e( '— Select a Group —', 'adfusion-ad-manager-and-monetization' ); ?></option>
								<?php foreach ( $ad_groups as $group ) : ?>
									<option value="<?php echo esc_attr( $group->slug ); ?>" <?php selected( get_option( 'adfusion_before_content_group' ), $group->slug ); ?>>
										<?php echo esc_html( $group->name ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Select an Ad Group to automatically display at the top of every post.', 'adfusion-ad-manager-and-monetization' ); ?></p>
						</td>
					</tr>
					<tr valign="top">
						<th scope="row"><?php esc_html_e( 'After Content Ad Group', 'adfusion-ad-manager-and-monetization' ); ?></th>
						<td>
							<select name="adfusion_after_content_group">
								<option value=""><?php esc_html_e( '— Select a Group —', 'adfusion-ad-manager-and-monetization' ); ?></option>
								<?php foreach ( $ad_groups as $group ) : ?>
									<option value="<?php echo esc_attr( $group->slug ); ?>" <?php selected( get_option( 'adfusion_after_content_group' ), $group->slug ); ?>>
										<?php echo esc_html( $group->name ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Select an Ad Group to automatically display at the bottom of every post.', 'adfusion-ad-manager-and-monetization' ); ?></p>
						</td>
					</tr>
					<tr valign="top">
						<th scope="row"><?php esc_html_e( 'Popup Visible Duration (seconds)', 'adfusion-ad-manager-and-monetization' ); ?></th>
						<td>
							<input type="number" name="adfusion_premium_popup_duration_seconds" value="<?php echo esc_attr( get_option( 'adfusion_premium_popup_duration_seconds', 30 ) ); ?>" min="0" step="1" style="width: 80px;" />
							<p class="description"><?php esc_html_e( 'How long the popup ad stays visible before it automatically closes. Use 0 for no auto-close (user must click X). Applies when Premium popups are enabled.', 'adfusion-ad-manager-and-monetization' ); ?></p>
						</td>
					</tr>
					<tr valign="top">
						<th scope="row"><?php esc_html_e( 'Story Header Ad Position', 'adfusion-ad-manager-and-monetization' ); ?></th>
						<td>
							<select name="adfusion_story_header_position">
								<option value="above" <?php selected( get_option( 'adfusion_story_header_position', 'above' ), 'above' ); ?>><?php esc_html_e( 'Above the story title', 'adfusion-ad-manager-and-monetization' ); ?></option>
								<option value="below" <?php selected( get_option( 'adfusion_story_header_position', 'above' ), 'below' ); ?>><?php esc_html_e( 'Below the story title', 'adfusion-ad-manager-and-monetization' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Where to place the Story Header ad: above the post title or below it (before the first paragraph). Applies when Premium Story Header is enabled.', 'adfusion-ad-manager-and-monetization' ); ?></p>
						</td>
					</tr>
					<tr valign="top">
						<th scope="row"><?php esc_html_e( 'ads.txt (AdSense verification)', 'adfusion-ad-manager-and-monetization' ); ?></th>
						<td>
							<input type="hidden" name="adf_ads_txt_enabled" value="0" />
							<label>
								<input type="checkbox" name="adf_ads_txt_enabled" value="1" <?php checked( get_option( 'adf_ads_txt_enabled', '1' ), '1' ); ?> />
								<?php esc_html_e( 'Publish a Google AdSense / ads.txt line at', 'adfusion-ad-manager-and-monetization' ); ?>
								<a href="<?php echo esc_url( home_url( '/ads.txt' ) ); ?>" target="_blank" rel="noopener noreferrer">ads.txt</a>
							</label>
							<p class="description">
							<?php
							if ( defined( 'ADFUSION_PREMIUM_VERSION' ) ) {
								esc_html_e( 'Uses your AdSense publisher ID (pub- plus 16 digits) from AdFusion → Premium Placements (Google AdSense fallback). If a real ads.txt file already exists in your site root, your host may serve that file before WordPress.', 'adfusion-ad-manager-and-monetization' );
							} else {
								esc_html_e( 'Set your AdSense publisher ID below so the line is valid. If you install AdFusion Premium, you can set the same ID on the Premium Placements page instead. If a real ads.txt file already exists in your site root, your host may serve that file before WordPress.', 'adfusion-ad-manager-and-monetization' );
							}
							?>
							</p>
						</td>
					</tr>
					<?php if ( ! defined( 'ADFUSION_PREMIUM_VERSION' ) ) : ?>
					<tr valign="top">
						<th scope="row"><label for="adf_google_adsense_id"><?php esc_html_e( 'Google AdSense publisher ID', 'adfusion-ad-manager-and-monetization' ); ?></label></th>
						<td>
							<input type="text" name="adf_google_adsense_id" id="adf_google_adsense_id" class="regular-text" value="<?php echo esc_attr( (string) get_option( 'adf_google_adsense_id', '' ) ); ?>" placeholder="pub-xxxxxxxxxxxxxxxx" autocomplete="off" />
							<p class="description"><?php esc_html_e( 'Format: pub- plus 16 digits. Required for ads.txt and for loading the AdSense script when you use Google ad options.', 'adfusion-ad-manager-and-monetization' ); ?></p>
						</td>
					</tr>
					<?php endif; ?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
		do_action( 'adfusion_after_settings_page' );
	}

	/**
	 * Render the Max Dimensions tab (Ad Group max width/height).
	 *
	 * @return void
	 */
	private function render_dimensions_tab() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'adfusion-ad-manager-and-monetization' ) );
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'adfusion_group',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			echo '<p>' . esc_html__( 'No Ad Groups found. Create Ad Groups first under Ads → Ad Groups.', 'adfusion-ad-manager-and-monetization' ) . '</p>';
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only from our redirect.
		$saved = isset( $_GET['adfusion_dimensions_saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['adfusion_dimensions_saved'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		?>
		<h2><?php esc_html_e( 'Ad Group Max Dimensions', 'adfusion-ad-manager-and-monetization' ); ?></h2>
		<p><?php esc_html_e( 'Set maximum width and height for image ads in each Ad Group. Use pixels (px) or % of screen width/height. Leave empty for no limit.', 'adfusion-ad-manager-and-monetization' ); ?></p>

		<?php if ( $saved ) : ?>
			<div class="notice notice-success inline" style="margin: 15px 0;">
				<p><?php esc_html_e( 'Dimensions saved.', 'adfusion-ad-manager-and-monetization' ); ?></p>
			</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="adfusion_save_group_dimensions" />
			<?php wp_nonce_field( 'adfusion_save_group_dimensions', 'adfusion_dimensions_nonce' ); ?>
			<table class="widefat striped" style="max-width: 700px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Ad Group', 'adfusion-ad-manager-and-monetization' ); ?></th>
						<th><?php esc_html_e( 'Max Width', 'adfusion-ad-manager-and-monetization' ); ?></th>
						<th><?php esc_html_e( 'Max Height', 'adfusion-ad-manager-and-monetization' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $terms as $term ) : ?>
						<?php
						$max_width       = get_term_meta( $term->term_id, self::META_MAX_WIDTH, true );
						$max_height      = get_term_meta( $term->term_id, self::META_MAX_HEIGHT, true );
						$max_width_unit  = get_term_meta( $term->term_id, self::META_MAX_WIDTH_UNIT, true );
						$max_height_unit = get_term_meta( $term->term_id, self::META_MAX_HEIGHT_UNIT, true );
						$max_width_unit  = in_array( $max_width_unit, array( 'px', 'vw' ), true ) ? $max_width_unit : 'px';
						$max_height_unit = in_array( $max_height_unit, array( 'px', 'vh' ), true ) ? $max_height_unit : 'px';
						$tid             = (int) $term->term_id;
						?>
						<tr>
							<td><strong><?php echo esc_html( $term->name ); ?></strong></td>
							<td>
								<input type="number" name="adf_max_width[<?php echo esc_attr( (string) $tid ); ?>]" value="<?php echo esc_attr( $max_width ); ?>" min="0" step="1" placeholder="<?php esc_attr_e( 'No limit', 'adfusion-ad-manager-and-monetization' ); ?>" style="width: 70px;" />
								<select name="adf_max_width_unit[<?php echo esc_attr( (string) $tid ); ?>]" style="width: 120px; margin-left: 4px;">
									<option value="px" <?php selected( $max_width_unit, 'px' ); ?>><?php esc_html_e( 'px', 'adfusion-ad-manager-and-monetization' ); ?></option>
									<option value="vw" <?php selected( $max_width_unit, 'vw' ); ?>><?php esc_html_e( '% of screen width', 'adfusion-ad-manager-and-monetization' ); ?></option>
								</select>
							</td>
							<td>
								<input type="number" name="adf_max_height[<?php echo esc_attr( (string) $tid ); ?>]" value="<?php echo esc_attr( $max_height ); ?>" min="0" step="1" placeholder="<?php esc_attr_e( 'No limit', 'adfusion-ad-manager-and-monetization' ); ?>" style="width: 70px;" />
								<select name="adf_max_height_unit[<?php echo esc_attr( (string) $tid ); ?>]" style="width: 120px; margin-left: 4px;">
									<option value="px" <?php selected( $max_height_unit, 'px' ); ?>><?php esc_html_e( 'px', 'adfusion-ad-manager-and-monetization' ); ?></option>
									<option value="vh" <?php selected( $max_height_unit, 'vh' ); ?>><?php esc_html_e( '% of screen height', 'adfusion-ad-manager-and-monetization' ); ?></option>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="submit" style="margin-top: 15px;">
				<?php submit_button( __( 'Save Dimensions', 'adfusion-ad-manager-and-monetization' ) ); ?>
			</p>
		</form>
		<?php
	}

	/**
	 * Handle Save Group Dimensions form submission.
	 *
	 * @return void
	 */
	public function handle_save_group_dimensions() {
		check_admin_referer( 'adfusion_save_group_dimensions', 'adfusion_dimensions_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'adfusion-ad-manager-and-monetization' ) );
		}
		$raw_w  = isset( $_POST['adf_max_width'] ) && is_array( $_POST['adf_max_width'] ) ? map_deep( wp_unslash( $_POST['adf_max_width'] ), 'sanitize_text_field' ) : array();
		$raw_h  = isset( $_POST['adf_max_height'] ) && is_array( $_POST['adf_max_height'] ) ? map_deep( wp_unslash( $_POST['adf_max_height'] ), 'sanitize_text_field' ) : array();
		$raw_wu = isset( $_POST['adf_max_width_unit'] ) && is_array( $_POST['adf_max_width_unit'] ) ? map_deep( wp_unslash( $_POST['adf_max_width_unit'] ), 'sanitize_text_field' ) : array();
		$raw_hu = isset( $_POST['adf_max_height_unit'] ) && is_array( $_POST['adf_max_height_unit'] ) ? map_deep( wp_unslash( $_POST['adf_max_height_unit'] ), 'sanitize_text_field' ) : array();
		$terms  = get_terms(
			array(
				'taxonomy'   => 'adfusion_group',
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $tid ) {
				$tid = (int) $tid;
				$w   = isset( $raw_w[ $tid ] ) ? absint( $raw_w[ $tid ] ) : 0;
				$h   = isset( $raw_h[ $tid ] ) ? absint( $raw_h[ $tid ] ) : 0;
				$wu  = isset( $raw_wu[ $tid ] ) && in_array( $raw_wu[ $tid ], array( 'px', 'vw' ), true ) ? $raw_wu[ $tid ] : 'px';
				$hu  = isset( $raw_hu[ $tid ] ) && in_array( $raw_hu[ $tid ], array( 'px', 'vh' ), true ) ? $raw_hu[ $tid ] : 'px';
				update_term_meta( $tid, self::META_MAX_WIDTH, $w > 0 ? $w : '' );
				update_term_meta( $tid, self::META_MAX_HEIGHT, $h > 0 ? $h : '' );
				update_term_meta( $tid, self::META_MAX_WIDTH_UNIT, $w > 0 ? $wu : '' );
				update_term_meta( $tid, self::META_MAX_HEIGHT_UNIT, $h > 0 ? $hu : '' );
			}
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type'                 => 'adfusion_ad',
					'page'                      => 'adfusion-settings',
					'tab'                       => 'dimensions',
					'adfusion_dimensions_saved' => 1,
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * Render admin notices for CSV import results.
	 *
	 * @return void
	 */
	private function render_import_notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Import/sync result params from our own redirect; sanitized.
		if ( isset( $_GET['adfusion_sync_urls'] ) && 'success' === sanitize_key( wp_unslash( $_GET['adfusion_sync_urls'] ) ) ) {
			$count = isset( $_GET['adfusion_sync_count'] ) ? absint( $_GET['adfusion_sync_count'] ) : 0;
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo esc_html(
				sprintf(
					/* translators: %d: number of ads updated */
					__( 'Destination URLs synced. %d ad(s) updated.', 'adfusion-ad-manager-and-monetization' ),
					$count
				)
			);
			echo '</p></div>';
			return;
		}
		if ( ! isset( $_GET['adfusion_import'] ) ) {
			return;
		}
		$status = isset( $_GET['adfusion_import'] ) ? sanitize_key( wp_unslash( $_GET['adfusion_import'] ) ) : '';
		if ( 'success' === $status ) {
			$created = isset( $_GET['adfusion_created'] ) ? absint( $_GET['adfusion_created'] ) : 0;
			$updated = isset( $_GET['adfusion_updated'] ) ? absint( $_GET['adfusion_updated'] ) : 0;
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo esc_html(
				sprintf(
				/* translators: 1: number of ads created, 2: number of ads updated */
					__( 'Import complete. %1$d ad(s) created, %2$d ad(s) updated.', 'adfusion-ad-manager-and-monetization' ),
					$created,
					$updated
				)
			);
			echo '</p></div>';
		} elseif ( 'error' === $status ) {
			$msg      = isset( $_GET['adfusion_import_msg'] ) ? sanitize_key( wp_unslash( $_GET['adfusion_import_msg'] ) ) : '';
			$messages = array(
				'no_file'     => __( 'No file was uploaded.', 'adfusion-ad-manager-and-monetization' ),
				'read_failed' => __( 'Could not read the uploaded file.', 'adfusion-ad-manager-and-monetization' ),
				'empty_file'  => __( 'The CSV file is empty or invalid.', 'adfusion-ad-manager-and-monetization' ),
			);
			$text     = isset( $messages[ $msg ] ) ? $messages[ $msg ] : __( 'An error occurred during import.', 'adfusion-ad-manager-and-monetization' );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}
}

// Instantiate the class.
if ( is_admin() ) {
	new AdFusion_Admin();
}
