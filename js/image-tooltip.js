/**
 * Lightweight hover preview used by PPOM image inputs.
 *
 * Product-page image choices can carry a larger image URL in
 * `data-image-tooltip`; this plugin renders that preview near the cursor
 * without opening the full media modal flow.
 */
( function ( $ ) {
	$.fn.imageTooltip = function ( options ) {
		const defaults = {
			imgWidth: 'initial',
			backgroundColor: '#fff',
		};

		if ( typeof options === 'object' ) {
			options = $.extend( defaults, options );
		} else {
			const tempOptions = {};
			tempOptions.imgWidth = arguments[ 0 ] || defaults.imgWidth;
			tempOptions.backgroundColor =
				arguments[ 1 ] || defaults.backgroundColor;
			options = tempOptions;
		}

		function calLeft( x, imgWidth ) {
			return window.innerWidth - x > imgWidth ? x : x - imgWidth;
		}

		function calTop( y, imgHeight ) {
			return window.innerHeight - y > imgHeight
				? y + 25
				: y - imgHeight - 25;
		}

		return this.each( function () {
			const thumb = $( this );
			/** @type {jQuery|null} */
			let imgContainer = null;
			/** @type {{x: number, y: number}} */
			const pointer = { x: 0, y: 0 };

			function position() {
				imgContainer.css( {
					left:
						calLeft( pointer.x, imgContainer.outerWidth() ) + 'px',
					top: calTop( pointer.y, imgContainer.outerHeight() ) + 'px',
				} );
			}

			// Built on first hover so the large image is only fetched when used.
			function getContainer() {
				if ( imgContainer ) {
					return imgContainer;
				}

				imgContainer = $( '<p>', {
					css: {
						display: 'none',
						backgroundColor: options.backgroundColor,
						padding: '5px',
						position: 'fixed',
						'max-width': '350px',
						'z-index': '9999',
					},
				} );

				const img = $( '<img>', {
					alt: 'Image Not Available',
					width: options.imgWidth,
				} );

				// Size is unknown until the image arrives.
				img.on( 'load', position );
				img.attr(
					'src',
					thumb.data( 'image-tooltip' ) || thumb.attr( 'src' )
				);

				return imgContainer.append( img );
			}

			thumb
				.hover(
					function ( e ) {
						pointer.x = e.clientX;
						pointer.y = e.clientY;
						$( 'body' ).append( getContainer() );
						position();
						imgContainer.fadeIn( 'fast' );
					},
					function () {
						// Detach, not remove: remove() drops the image's load handler.
						if ( imgContainer ) {
							imgContainer.detach();
						}
					}
				)
				.mousemove( function ( e ) {
					pointer.x = e.clientX;
					pointer.y = e.clientY;
					if ( imgContainer ) {
						position();
					}
				} );
		} );
	};
} )( jQuery );
