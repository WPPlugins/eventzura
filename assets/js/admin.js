/**
 * Eventzura event editor: shows only the repeat options that fit the chosen pattern,
 * and hides the time fields for all-day events.
 */
( function () {
	'use strict';

	function init() {
		var freq = document.getElementById( 'eventzura-freq' );
		var allDay = document.getElementById( 'eventzura-all-day' );
		var repeat = document.querySelector( '[data-eventzura-repeat]' );
		var startDate = document.getElementById( 'eventzura-start-date' );
		var endDate = document.getElementById( 'eventzura-end-date' );

		if ( ! freq || ! repeat ) {
			return;
		}

		function update() {
			var value = freq.value;
			repeat.hidden = value === 'none';
			repeat.querySelectorAll( '[data-eventzura-for]' ).forEach( function ( el ) {
				el.hidden = el.getAttribute( 'data-eventzura-for' ) !== value;
			} );
			repeat.querySelectorAll( '.eventzura-unit' ).forEach( function ( el ) {
				el.hidden = el.getAttribute( 'data-unit' ) !== value;
			} );
			document.querySelectorAll( '.eventzura-time' ).forEach( function ( el ) {
				el.hidden = allDay && allDay.checked;
			} );
		}

		freq.addEventListener( 'change', update );
		if ( allDay ) {
			allDay.addEventListener( 'change', update );
		}
		if ( startDate && endDate ) {
			startDate.addEventListener( 'change', function () {
				if ( ! endDate.value || endDate.value < startDate.value ) {
					endDate.value = startDate.value;
				}
			} );
		}
		update();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
