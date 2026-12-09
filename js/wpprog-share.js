/*
 * CSJ Programmation — sharing buttons behaviour.
 *
 * @package   CSJ_Programmation
 * @author    Klodd65
 * @copyright 2026 Klodd65 — CSJ Programmation
 * @license   GPL v2 or later
 */
( function () {
	'use strict';

	function copyToClipboard( text ) {
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			return navigator.clipboard.writeText( text );
		}

		return new Promise( function ( resolve, reject ) {
			var area = document.createElement( 'textarea' );
			area.value = text;
			area.setAttribute( 'readonly', '' );
			area.style.position = 'fixed';
			area.style.opacity = '0';
			document.body.appendChild( area );
			area.select();
			var ok = document.execCommand( 'copy' );
			document.body.removeChild( area );
			if ( ok ) {
				resolve();
			} else {
				reject( new Error( 'copy failed' ) );
			}
		} );
	}

	function init() {
		var buttons = document.querySelectorAll( '[data-wpprog-share-copy]' );
		Array.prototype.forEach.call( buttons, function ( button ) {
			button.addEventListener( 'click', function () {
				var text = button.getAttribute( 'data-wpprog-share-copy' );
				var original = button.textContent;
				copyToClipboard( text ).then( function () {
					button.textContent = 'Copié !';
				} ).catch( function () {
					button.textContent = 'Copier manuellement';
				} );
				window.setTimeout( function () {
					button.textContent = original;
				}, 1800 );
			} );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
