/**
 * SharkCaptcha for WordPress: fresh tokens for AJAX-submitted forms.
 *
 * A token can be verified once. Forms that submit without a page reload
 * (Contact Form 7, WPForms, WooCommerce checkout) would otherwise send the same
 * token again on the next try and be refused as "replayed".
 */
( function () {
	'use strict';

	function api() {
		return window.sharkcaptcha || null;
	}

	/** Reset every widget inside the given element (or all of them). */
	function resetWithin( root ) {
		var sc = api();
		if ( ! sc ) {
			return;
		}
		var nodes = ( root || document ).querySelectorAll( '.sharkcaptcha[data-sitekey]' );
		for ( var i = 0; i < nodes.length; i++ ) {
			sc.reset( nodes[ i ] );
		}
	}

	/** Render widgets that were added to the page after it loaded. */
	function renderNew() {
		var sc = api();
		if ( sc ) {
			sc.auto();
		}
	}

	// Contact Form 7 fires this on the form after every send, whatever the outcome.
	document.addEventListener( 'wpcf7submit', function ( event ) {
		resetWithin( event.target );
	} );

	if ( window.jQuery ) {
		var $ = window.jQuery;

		// WPForms AJAX submissions.
		$( document ).on( 'wpformsAjaxSubmitCompleted wpformsAjaxSubmitFailed', function ( event ) {
			resetWithin( event.target && event.target.nodeType === 1 ? event.target : null );
		} );

		// WooCommerce checkout: the payment section (which holds the widget) is
		// re-rendered on every order review update, and a failed order keeps the
		// page, so the next try needs a new token.
		$( document.body ).on( 'updated_checkout', renderNew );
		$( document.body ).on( 'checkout_error', function () {
			resetWithin( document.querySelector( 'form.checkout' ) );
		} );
	}
}() );
