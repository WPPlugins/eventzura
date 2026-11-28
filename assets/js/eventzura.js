/**
 * Eventzura front end.
 *
 * Without this script the calendar still works: every control is a normal link or form.
 * With it, moving through months does not reload the page, and the RSVP form gets a
 * fresh security token on sites that serve pages from a cache.
 */
( function () {
	'use strict';

	var data = window.eventzuraData || {};

	function stateFromUrl( url, base ) {
		var params = new URL( url, window.location.href ).searchParams;
		return {
			view: params.get( 'ez_view' ) || base.view,
			month: params.get( 'ez_month' ) || '',
			page: params.get( 'ez_page' ) || 1,
			category: base.fixed ? base.category : params.get( 'ez_cat' ) || 0,
		};
	}

	function load( root, url, push ) {
		var base, state, query;
		if ( ! data.view || ! window.fetch ) {
			window.location.href = url;
			return;
		}
		try {
			base = JSON.parse( root.getAttribute( 'data-eventzura' ) );
		} catch ( e ) {
			window.location.href = url;
			return;
		}
		state = stateFromUrl( url, base );
		query = new URLSearchParams( {
			view: state.view,
			month: state.month,
			page: state.page,
			category: state.category,
			fixed: base.fixed ? 1 : 0,
			limit: base.limit,
			switcher: base.switcher ? 1 : 0,
			base: window.location.origin + window.location.pathname,
		} );

		root.classList.add( 'is-loading' );
		window
			.fetch( data.view + ( data.view.indexOf( '?' ) === -1 ? '?' : '&' ) + query.toString(), {
				credentials: 'same-origin',
			} )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'HTTP ' + response.status );
				}
				return response.json();
			} )
			.then( function ( json ) {
				var template = document.createElement( 'template' );
				var inner = root.querySelector( '.eventzura__inner' );
				var focus;
				template.innerHTML = json.html;
				if ( ! template.content.firstElementChild || ! inner ) {
					throw new Error( 'Empty response' );
				}
				inner.replaceWith( template.content.firstElementChild );
				root.classList.remove( 'is-loading' );
				if ( push && window.history.pushState ) {
					window.history.pushState( { eventzura: true }, '', url.split( '#' )[ 0 ] );
				}
				focus = root.querySelector( '.eventzura__title, .eventzura__list' );
				if ( focus ) {
					focus.setAttribute( 'tabindex', '-1' );
					focus.focus( { preventScroll: true } );
				}
			} )
			.catch( function () {
				window.location.href = url;
			} );
	}

	function initCalendar( root ) {
		root.classList.add( 'has-js' );

		root.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( 'a[data-eventzura-nav]' );
			if ( ! link || event.metaKey || event.ctrlKey || event.shiftKey || event.button ) {
				return;
			}
			event.preventDefault();
			load( root, link.href, true );
		} );

		root.addEventListener( 'change', function ( event ) {
			var select = event.target.closest( 'select[data-eventzura-filter]' );
			var url;
			if ( ! select ) {
				return;
			}
			url = new URL( window.location.href );
			[ 'ez_page', 'ez_cat' ].forEach( function ( key ) {
				url.searchParams.delete( key );
			} );
			new FormData( select.form ).forEach( function ( value, key ) {
				if ( value ) {
					url.searchParams.set( key, value );
				}
			} );
			load( root, url.toString(), true );
		} );
	}

	function initRsvp( form ) {
		var refreshed = false;
		form.addEventListener( 'focusin', function () {
			var id = form.getAttribute( 'data-eventzura-rsvp' );
			if ( refreshed || ! data.nonce || ! window.fetch ) {
				return;
			}
			refreshed = true;
			window
				.fetch( data.nonce + ( data.nonce.indexOf( '?' ) === -1 ? '?' : '&' ) + 'event=' + encodeURIComponent( id ), {
					credentials: 'same-origin',
					cache: 'no-store',
				} )
				.then( function ( response ) {
					return response.ok ? response.json() : null;
				} )
				.then( function ( json ) {
					if ( json && json.nonce && json.time ) {
						form.querySelector( '[name="ez_nonce"]' ).value = json.nonce;
						form.querySelector( '[name="ez_time"]' ).value = json.time;
					}
				} )
				.catch( function () {} );
		} );
	}

	function init() {
		document.querySelectorAll( '.eventzura[data-eventzura]' ).forEach( initCalendar );
		document.querySelectorAll( 'form[data-eventzura-rsvp]' ).forEach( initRsvp );

		window.addEventListener( 'popstate', function () {
			var root = document.querySelector( '.eventzura[data-eventzura]' );
			if ( root ) {
				load( root, window.location.href, false );
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
