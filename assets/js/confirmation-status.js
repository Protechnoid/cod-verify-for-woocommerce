/**
 * COD Verify - keep the verification card clear of fixed/sticky headers.
 *
 * Many themes pin their header (and top bars) with position: fixed and then
 * offset their *own* page templates by a theme-specific amount. The
 * verification page uses the plugin's template, so it can't know that
 * amount. Instead, measure whatever fixed/sticky bars cover the top of the
 * viewport and push the card down just enough to clear them. On themes
 * without a fixed header this does nothing.
 */
( function () {
	'use strict';

	var GAP = 24;

	function coveredHeight( wrapper ) {
		var bottom = 0;
		var viewportWidth = window.innerWidth || document.documentElement.clientWidth;
		var nodes = document.body.getElementsByTagName( '*' );

		for ( var i = 0; i < nodes.length; i++ ) {
			var el = nodes[ i ];

			if ( wrapper.contains( el ) ) {
				continue;
			}

			var rect = el.getBoundingClientRect();

			// Only bars pinned at the very top, spanning most of the width.
			if ( rect.height <= 0 || rect.top > bottom + 1 || rect.width < viewportWidth / 2 || rect.height > window.innerHeight / 2 ) {
				continue;
			}

			var position = window.getComputedStyle( el ).position;

			if ( 'fixed' === position || 'sticky' === position ) {
				bottom = Math.max( bottom, rect.bottom );
			}
		}

		return bottom;
	}

	function clearHeader() {
		var wrapper = document.querySelector( '.cod-verify-wrapper' );

		if ( ! wrapper || window.pageYOffset > 0 ) {
			return;
		}

		wrapper.style.marginTop = '';

		var card = wrapper.querySelector( '.cod-verify-card' ) || wrapper;
		var needed = coveredHeight( wrapper ) + GAP - card.getBoundingClientRect().top;

		if ( needed > 0 ) {
			wrapper.style.marginTop = Math.ceil( needed ) + 'px';
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', clearHeader );
	} else {
		clearHeader();
	}

	// Fonts/images in the header can change its height after first paint.
	window.addEventListener( 'load', clearHeader );
	window.addEventListener( 'resize', clearHeader );
}() );
