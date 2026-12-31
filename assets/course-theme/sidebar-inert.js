/**
 * Keep the open outline and its controls interactive, even inside the lesson.
 *
 * @param {Element}   sidebar  Active outline.
 * @param {Element[]} sidebars All lesson sidebars.
 * @param {Element}   toggle   Outline toggle.
 * @param {Element}   [exit]   Optional exit control.
 * @return {function({ open: boolean, closed: boolean }): void} Update inert attributes for the current navigation state.
 */
export default function createSidebarInert( sidebar, sidebars, toggle, exit ) {
	const managed = new Set();
	const controls = [
		sidebar,
		toggle.closest( '.sensei-course-theme__header' ) ?? toggle,
		exit,
	].filter( Boolean );

	const disable = ( element ) => {
		if ( element && ! element.hasAttribute( 'inert' ) ) {
			element.setAttribute( 'inert', '' );
			managed.add( element );
		}
	};

	// An inert ancestor would also disable the outline. Only block branches
	// that contain none of the controls.
	const disableBackground = ( element ) => {
		if ( controls.includes( element ) ) {
			return;
		}

		if ( controls.some( ( control ) => element.contains( control ) ) ) {
			Array.from( element.children ).forEach( disableBackground );
		} else {
			disable( element );
		}
	};

	return ( { open, closed } ) => {
		managed.forEach( ( element ) => element.removeAttribute( 'inert' ) );
		managed.clear();

		if ( closed ) {
			disable( exit );
		} else if ( open ) {
			const content =
				document.querySelector( '.wp-site-blocks' ) ??
				document.querySelector( '.sensei-course-theme__main-content' );
			if ( content ) {
				disableBackground( content );
			}
		}

		sidebars.forEach( ( panel ) => {
			if ( closed || ( open && ! panel.contains( sidebar ) ) ) {
				disable( panel );
			}
		} );
	};
}
