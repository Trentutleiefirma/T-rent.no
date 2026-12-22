( function () {
	'use strict';

	var mal = document.getElementById( 'trf-mal' );
	var merke = document.querySelector( '#masthead .site-branding' );
	var panel = document.getElementById( 'trf-panel' );

	if ( ! mal || ! merke || ! panel ) {
		return;
	}

	merke.appendChild( mal.content.cloneNode( true ) );

	merke.addEventListener( 'click', function ( event ) {
		if ( event.target.closest( '.trf-apne' ) ) {
			panel.showModal();
		}
	} );

	// Trykk utenfor panelet lukker det.
	panel.addEventListener( 'click', function ( event ) {
		if ( event.target === panel && event.clientY < panel.getBoundingClientRect().top ) {
			panel.close();
		}
	} );
}() );
