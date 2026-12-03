( function () {
	'use strict';

	var labels = window.satkAdmin || { copied: 'Copied!', copy: 'Copy' };

	function fallbackCopy( text ) {
		var area = document.createElement( 'textarea' );
		area.value = text;
		area.setAttribute( 'readonly', '' );
		area.style.position = 'absolute';
		area.style.left = '-9999px';
		document.body.appendChild( area );
		area.select();
		try {
			document.execCommand( 'copy' );
		} catch ( e ) {}
		document.body.removeChild( area );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '.satk-copy' ) : null;
		if ( ! button ) {
			return;
		}
		var text = button.getAttribute( 'data-copy' ) || '';
		var done = function () {
			var original = button.textContent;
			button.textContent = labels.copied;
			setTimeout( function () {
				button.textContent = original || labels.copy;
			}, 1500 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text ).then( done, function () {
				fallbackCopy( text );
				done();
			} );
		} else {
			fallbackCopy( text );
			done();
		}
	} );

	// Show the date inputs only when "Custom dates" is picked.
	document.querySelectorAll( '.satk-filter' ).forEach( function ( form ) {
		var select = form.querySelector( '.satk-period' );
		if ( ! select ) {
			return;
		}
		var update = function () {
			form.classList.toggle( 'is-custom', 'custom' === select.value );
		};
		select.addEventListener( 'change', update );
		update();
	} );
} )();
