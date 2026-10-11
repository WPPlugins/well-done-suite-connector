/**
 * Fits a [welldosu_form] frame to the form inside it.
 *
 * The form reports its own height with postMessage. A message is acted on only when it comes from
 * the window of one of these frames and from that frame's own origin, and the only thing it can
 * change is the frame's height.
 *
 * @package Welldosu_Connector
 */

( function () {
	'use strict';

	function fit( event ) {
		var data = event.data;
		if ( ! data || 'object' !== typeof data || 'wds-mechanism-height' !== data.type ) {
			return;
		}
		var frames = document.querySelectorAll( 'iframe.welldosu-form-frame' );
		var count  = frames.length;
		for ( var i = 0; i < count; i++ ) {
			var frame = frames[ i ];
			if ( frame.contentWindow !== event.source ) {
				continue;
			}
			var origin;
			try {
				origin = new URL( frame.src ).origin;
			} catch ( error ) {
				continue;
			}
			if ( event.origin !== origin ) {
				continue;
			}
			var height = parseInt( data.height, 10 );
			if ( height > 0 && height < 20000 ) {
				frame.style.height    = height + 'px';
				frame.style.minHeight = '0';
			}
		}
	}

	window.addEventListener( 'message', fit );
}() );
