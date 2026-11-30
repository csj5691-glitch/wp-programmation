( function () {
	'use strict';

	/*
	 * First-party functional cookie: the IANA timezone name only.
	 * No IP lookup, no external request, no analytics.
	 *
	 * Server-side, the "Votre heure" cells contain the Eastern time. When the
	 * browser detects its timezone and can store the cookie, those cells are
	 * replaced with the local time. If cookies are refused or Intl is missing,
	 * the Eastern fallback stays visible.
	 */
	var COOKIE  = 'wpprog_tz';
	var MAX_AGE = 31536000; // One year.

	function readCookie() {
		try {
			var parts = document.cookie.split( ';' );
			for ( var i = 0; i < parts.length; i++ ) {
				var part = parts[ i ].replace( /^\s+|\s+$/g, '' );
				if ( 0 === part.indexOf( COOKIE + '=' ) ) {
					return decodeURIComponent( part.slice( COOKIE.length + 1 ) );
				}
			}
		} catch ( e ) {}
		return '';
	}

	function writeCookie( tz ) {
		try {
			document.cookie = COOKIE + '=' + encodeURIComponent( tz ) + ';max-age=' + MAX_AGE + ';path=/;samesite=lax';
			return readCookie() === tz;
		} catch ( e ) {
			return false;
		}
	}

	function validTimezone( tz ) {
		if ( ! tz || tz.length > 64 || ! /^[A-Za-z0-9_/+:-]+$/.test( tz ) || typeof Intl === 'undefined' ) {
			return false;
		}
		try {
			new Intl.DateTimeFormat( 'en', { timeZone: tz } );
			return true;
		} catch ( e ) {
			return false;
		}
	}

	/**
	 * Read the browser timezone with the native Intl API.
	 * Nothing is sent anywhere: the value comes from the device settings.
	 */
	function detectTimezone() {
		try {
			if ( typeof Intl === 'undefined' || ! Intl.DateTimeFormat ) {
				return '';
			}
			var tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
			return validTimezone( tz ) ? tz : '';
		} catch ( e ) {
			return '';
		}
	}

	function formatTime( date, tz ) {
		var options = {
			hour: '2-digit',
			minute: '2-digit',
			hourCycle: 'h23',
			timeZone: tz
		};
		try {
			/* Build HH:mm explicitly: some locales render "17 h 00". */
			var parts = new Intl.DateTimeFormat( 'en-GB', options ).formatToParts( date );
			var hour = '';
			var minute = '';
			for ( var i = 0; i < parts.length; i++ ) {
				if ( 'hour' === parts[ i ].type ) {
					hour = parts[ i ].value;
				} else if ( 'minute' === parts[ i ].type ) {
					minute = parts[ i ].value;
				}
			}
			return hour && minute ? hour + ':' + minute : '';
		} catch ( e ) {
			try {
				return new Intl.DateTimeFormat( 'en-GB', options ).format( date );
			} catch ( e2 ) {
				return '';
			}
		}
	}

	/**
	 * Short zone name such as PST, EDT or CEST, when available.
	 */
	function zoneName( date, tz ) {
		try {
			var parts = new Intl.DateTimeFormat( 'en', { timeZone: tz, timeZoneName: 'short' } ).formatToParts( date );
			for ( var i = 0; i < parts.length; i++ ) {
				if ( 'timeZoneName' === parts[ i ].type ) {
					return parts[ i ].value;
				}
			}
		} catch ( e ) {}
		return '';
	}

	function setTime( el, text, tz, date ) {
		var zone = zoneName( date, tz );
		el.textContent = text + ( zone ? ' ' + zone : '' );
	}

	function init() {
		var stored   = readCookie();
		var detected = detectTimezone();

		if ( ! validTimezone( stored ) ) {
			stored = '';
		}

		var tz = detected || stored;

		/* The visitor must be able to store the cookie for local time to be used. */
		if ( tz && tz !== stored && ! writeCookie( tz ) ) {
			return;
		}
		if ( ! tz ) {
			return;
		}

		var ranges = document.querySelectorAll( '.wpprog-visitor-time[data-wpprog-start][data-wpprog-end]' );
		for ( var i = 0; i < ranges.length; i++ ) {
			var startAt = ranges[ i ].getAttribute( 'data-wpprog-start' );
			var endAt   = ranges[ i ].getAttribute( 'data-wpprog-end' );
			var startDate = new Date( startAt );
			var endDate   = new Date( endAt );
			if ( isNaN( startDate.getTime() ) || isNaN( endDate.getTime() ) ) {
				continue;
			}
			var start = formatTime( startDate, tz );
			var end   = formatTime( endDate, tz );
			if ( start && end ) {
				setTime( ranges[ i ], start + '–' + end, tz, startDate );
			}
		}

		var nows = document.querySelectorAll( '.wpprog-visitor-now' );
		for ( var j = 0; j < nows.length; j++ ) {
			var now  = new Date();
			var text = formatTime( now, tz );
			if ( text ) {
				setTime( nows[ j ], text, tz, now );
			}
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
