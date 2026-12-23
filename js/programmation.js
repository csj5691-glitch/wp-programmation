/*
 * CSJ Programmation — front-end behaviour (visitor timezone opt-in).
 *
 * @package   CSJ_Programmation
 * @author    Klodd65
 * @copyright 2026 Klodd65 — CSJ Programmation
 * @license   GPL v2 or later
 */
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
	var COOKIE  = 'wpprog_tz_optin';
	var MAX_AGE = 31536000; // One year.
	var i18n    = window.wpprogI18n || {};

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

	function convert( tz ) {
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

		var dates = document.querySelectorAll( '.wpprog-visitor-date[data-wpprog-date]' );
		for ( var d = 0; d < dates.length; d++ ) {
			var stamp = new Date( dates[ d ].getAttribute( 'data-wpprog-date' ) );
			if ( isNaN( stamp.getTime() ) ) {
				continue;
			}
			try {
				dates[ d ].textContent = new Intl.DateTimeFormat( undefined, {
					day: 'numeric',
					month: 'long',
					year: 'numeric',
					timeZone: tz
				} ).format( stamp );
			} catch ( e ) {}
		}

		/* Update the labels once the visitor opted in. */
		var headings = document.querySelectorAll( '.wpprog-time-heading' );
		for ( var h = 0; h < headings.length; h++ ) {
			headings[ h ].textContent = i18n.yourTime || 'Your time';
		}
		var labels = document.querySelectorAll( '.wpprog-time-label-text' );
		for ( var l = 0; l < labels.length; l++ ) {
			labels[ l ].textContent = ( i18n.yourTimeLabel || 'Your time:' ) + ' ';
		}

		/* Remove the opt-in buttons once the conversion is done. */
		var buttons = document.querySelectorAll( '.wpprog-tz-optin' );
		for ( var k = 0; k < buttons.length; k++ ) {
			if ( buttons[ k ].parentNode ) {
				buttons[ k ].parentNode.removeChild( buttons[ k ] );
			}
		}
	}

	/*
	 * Keep the current-event card up to date during an event: the card carries
	 * a data-wpprog-refresh URL and is replaced with fresh server HTML every
	 * minute, so the next event appears without reloading the page.
	 */
	var REFRESH_MS = 60000;

	function reapplyVisitorTime() {
		var tz = readCookie();
		if ( validTimezone( tz ) ) {
			convert( tz );
			return;
		}
		var ranges = document.querySelectorAll( '.wpprog-visitor-time' );
		if ( ranges.length ) {
			addOptInButton( ranges[ 0 ] );
		}
	}

	function refreshCard( card ) {
		var url = card.getAttribute( 'data-wpprog-refresh' );
		if ( ! url || typeof window.fetch !== 'function' ) {
			return;
		}
		window.fetch( url, { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
			.then( function ( response ) { return response.ok ? response.json() : null; } )
			.then( function ( data ) {
				if ( ! data || typeof data.html !== 'string' ) {
					return;
				}
				var parent = card.parentNode;
				if ( ! parent ) {
					return;
				}
				if ( '' === data.html.replace( /\s/g, '' ) ) {
					parent.removeChild( card );
				} else {
					var holder = document.createElement( 'div' );
					holder.innerHTML = data.html;
					var fresh = holder.firstElementChild;
					if ( ! fresh ) {
						return;
					}
					parent.replaceChild( fresh, card );
				}
				reapplyVisitorTime();
			} )
			.catch( function () {} );
	}

	function refreshCards() {
		if ( document.hidden ) {
			return;
		}
		var cards = document.querySelectorAll( '[data-wpprog-refresh]' );
		for ( var i = 0; i < cards.length; i++ ) {
			refreshCard( cards[ i ] );
		}
	}

	function startAutoRefresh() {
		if ( ! document.querySelector( '[data-wpprog-refresh]' ) ) {
			return;
		}
		window.setInterval( refreshCards, REFRESH_MS );
		document.addEventListener( 'visibilitychange', function () {
			if ( ! document.hidden ) {
				refreshCards();
			}
		} );
	}

	function acceptTimezone() {
		var tz = detectTimezone();
		if ( ! tz ) {
			return;
		}
		if ( ! writeCookie( tz ) ) {
			return;
		}
		convert( tz );
	}

	function addOptInButton( container ) {
		if ( ! container || container.querySelector( '.wpprog-tz-optin' ) ) {
			return;
		}
		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'wpprog-tz-optin';
		btn.textContent = i18n.showMyTime || 'Show in my time';
		btn.addEventListener( 'click', acceptTimezone );
		container.appendChild( btn );
	}

	function init() {
		startAutoRefresh();
		var stored = readCookie();
		if ( validTimezone( stored ) ) {
			convert( stored );
			return;
		}

		/* Opt-in: the visitor must click to store the timezone cookie. */
		var ranges = document.querySelectorAll( '.wpprog-visitor-time' );
		if ( ranges.length ) {
			addOptInButton( ranges[0] );
		}
		var nows = document.querySelectorAll( '.wpprog-visitor-now' );
		if ( nows.length ) {
			addOptInButton( nows[0] );
		}
	}

	if ( 'loading' === document.readyState ) {
		window.addEventListener( 'load', init );
	} else {
		init();
	}
}() );
