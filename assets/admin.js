/* Sitewire admin: copy buttons and confirm prompts. */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.sw-copy-btn' );
		if ( ! button ) {
			return;
		}
		var text = button.getAttribute( 'data-copy' ) || '';
		var done = function () {
			var label = button.textContent;
			button.textContent = '✓';
			window.setTimeout( function () {
				button.textContent = label;
			}, 1200 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text ).then( done );
			return;
		}
		var area = document.createElement( 'textarea' );
		area.value = text;
		document.body.appendChild( area );
		area.select();
		document.execCommand( 'copy' );
		document.body.removeChild( area );
		done();
	} );

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( form.classList && form.classList.contains( 'sw-confirm' ) ) {
			if ( ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				event.preventDefault();
			}
		}
	} );
}() );
