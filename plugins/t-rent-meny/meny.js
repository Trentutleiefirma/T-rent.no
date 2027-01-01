( function () {
	'use strict';

	var panel = document.getElementById( 'trm-panel' );
	var knapp = document.querySelector( '#masthead button.menu-toggle' );
	var meny = document.getElementById( 'primary-menu' );

	// Mangler noe, eller er nettleseren gammel, beholdes temaets vanlige meny.
	if ( ! panel || ! knapp || ! meny || ! panel.showModal ) {
		return;
	}

	var liste = panel.querySelector( 'ul' );
	var plass = panel.querySelector( '.trm-sprak' );
	var sprakHjem = null;

	var ikoner = {
		utstyr: '<path d="M14.5 5.5a4 4 0 0 0-5 5L4 16v4h4l5.500-5.500a4 4 0 0 0 5-5L16 12l-4-4z"/>',
		konto: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
		kurv: '<path d="M3 4h2l2.500 11h10L20 7H6"/><circle cx="9" cy="19.500" r="1"/><circle cx="17" cy="19.500" r="1"/>',
		hjelp: '<circle cx="12" cy="12" r="9"/><path d="M9.500 9.500a2.500 2.500 0 1 1 3.500 2.300c-.800.400-1 .900-1 1.700M12 17v.100"/>',
		annet: '<path d="M5 12h14M13 6l6 6-6 6"/>'
	};

	function ikonFor( lenke ) {
		var sti = lenke.pathname;
		if ( sti === '/' ) {
			return ikoner.utstyr;
		}
		if ( /my-account|min-konto/.test( sti ) ) {
			return ikoner.konto;
		}
		if ( /cart|handlekurv/.test( sti ) ) {
			return ikoner.kurv;
		}
		return /slik-|hjelp|faq/.test( sti ) ? ikoner.hjelp : ikoner.annet;
	}

	function fyll() {
		liste.textContent = '';
		meny.querySelectorAll( 'a[href]' ).forEach( function ( original ) {
			var punkt = document.createElement( 'li' );
			var lenke = document.createElement( 'a' );
			var tekst = document.createElement( 'span' );

			lenke.href = original.href;
			if ( original.closest( '.current-menu-item' ) ) {
				lenke.setAttribute( 'aria-current', 'page' );
			}
			lenke.innerHTML = '<span class="trm-ikon"><svg viewBox="0 0 24 24" aria-hidden="true">' + ikonFor( lenke ) + '</svg></span>';
			tekst.textContent = original.textContent.trim();
			lenke.appendChild( tekst );
			punkt.appendChild( lenke );
			liste.appendChild( punkt );
		} );
	}

	// Selve språkvelgeren flyttes inn mens menyen er åpen, så språkskriptet fortsatt kjenner den igjen.
	function hentSprak() {
		var velger = document.getElementById( 'trent-language-switcher' );
		if ( velger && velger.parentNode !== plass ) {
			sprakHjem = velger.parentNode;
			plass.appendChild( velger );
		}
	}

	function leverSprak() {
		var velger = plass.firstElementChild;
		if ( velger && sprakHjem ) {
			sprakHjem.insertBefore( velger, sprakHjem.firstChild );
		}
	}

	// Skjuler språkvalget i hjørnet først når menyen faktisk virker.
	document.body.classList.add( 'trm-klar' );

	// Fanger trykket før temaet får åpne sin egen meny.
	window.addEventListener( 'click', function ( event ) {
		if ( ! event.target.closest( '#masthead button.menu-toggle' ) ) {
			return;
		}
		event.preventDefault();
		event.stopImmediatePropagation();
		fyll();
		hentSprak();
		panel.showModal();
		knapp.setAttribute( 'aria-expanded', 'true' );
	}, true );

	panel.addEventListener( 'close', function () {
		leverSprak();
		knapp.setAttribute( 'aria-expanded', 'false' );
	} );

	// Trykk utenfor panelet lukker det.
	panel.addEventListener( 'click', function ( event ) {
		if ( event.target === panel && event.clientY < panel.getBoundingClientRect().top ) {
			panel.close();
		}
	} );

	// Tilbake-knappen skal ikke vise en meny som står åpen.
	window.addEventListener( 'pageshow', function () {
		if ( panel.open ) {
			panel.close();
		}
	} );
}() );
