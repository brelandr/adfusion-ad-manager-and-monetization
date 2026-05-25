/**
 * AdFusion Admin Media Uploader
 * Opens wp.media frame for Desktop and Mobile image selection.
 *
 * @package AdFusion
 */

(function ( $ ) {
	'use strict';

	function initAdfMediaUploader() {
		var mediaFrame;
		var currentTarget = { $input: null, $preview: null };

		$( '.adf-upload-button' ).on(
			'click',
			function ( e ) {
				e.preventDefault();
				var $btn      = $( this );
				var targetId  = $btn.data( 'target' );
				var $input    = $( '#' + targetId );
				var previewId = targetId + '_preview';
				var $preview  = $( '#' + previewId );

				if ( ! targetId || ! $input.length ) {
					return;
				}

				currentTarget = { $input: $input, $preview: $preview };

				if ( mediaFrame ) {
					mediaFrame.open();
					return;
				}

				mediaFrame = wp.media(
					{
						title: ( typeof adfAdminMedia !== 'undefined' && adfAdminMedia.selectImage ) ? adfAdminMedia.selectImage : 'Select or Upload Image',
						button: { text: ( typeof adfAdminMedia !== 'undefined' && adfAdminMedia.useThisImage ) ? adfAdminMedia.useThisImage : 'Use this image' },
						library: { type: 'image' },
						multiple: false
					}
				);

				mediaFrame.on(
					'select',
					function () {
						var attachment = mediaFrame.state().get( 'selection' ).first().toJSON();
						var url        = attachment.url;

						currentTarget.$input.val( url );
						currentTarget.$preview.empty();
						if ( url ) {
							currentTarget.$preview.append( $( '<img />' ).attr( 'src', url ).css( 'max-width', '150px' ) );
						}
					}
				);

				mediaFrame.open();
			}
		);
	}

	$( document ).ready( initAdfMediaUploader );

})( jQuery );
