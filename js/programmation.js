( function () {
	'use strict';

	/**
	 * Format a Date with the visitor's own browser timezone.
	 * Intl is built into the browser: no external service, no data sent anywhere.
	 */
	function localTime( date ) {
		try {
			return new Intl.DateTimeFormat( undefined, {
				hour: '2-digit',
				minute: '2-digit',
				hour12: false
			} ).format( date );
		} catch ( e ) {
			return '';
		}
	}

	function init() {
		var ranges = document.querySelectorAll( '.wpprog-visitor-time[data-wpprog-start][data-wpprog-end]' );
		var i;
		for ( i = 0; i < ranges.length; i++ ) {
			var start = localTime( new Date( ranges[ i ].getAttribute( 'data-wpprog-start' ) ) );
			var end   = localTime( new Date( ranges[ i ].getAttribute( 'data-wpprog-end' ) ) );
			if ( start && end ) {
				ranges[ i ].textContent = start + '–' + end;
			}
		}

		var nows = document.querySelectorAll( '.wpprog-visitor-now' );
		for ( i = 0; i < nows.length; i++ ) {
			var now = localTime( new Date() );
			if ( now ) {
				nows[ i ].textContent = now;
			}
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
