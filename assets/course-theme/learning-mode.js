/**
 * WordPress dependencies
 */
import { focus } from '@wordpress/dom';
import domReady from '@wordpress/dom-ready';

/**
 * Internal dependencies
 */
import './adminbar-layout';
import './featured-video-size';
import './scroll-direction';
import { initCompleteLessonTransition } from './complete-lesson-button';
import { submitContactTeacher } from './contact-teacher';
import { toggleFocusMode } from './focus-mode';
import createSidebarInert from './sidebar-inert';

if ( ! window.sensei ) {
	window.sensei = {};
}

const sidebarOpenClass = 'sensei-course-theme--sidebar-open';
const mobile = window.matchMedia( 'screen and (max-width: 782px)' );
let setSidebarOpen;

const toggleSidebar = () => {
	setSidebarOpen?.(
		mobile.matches && ! document.body.classList.contains( sidebarOpenClass )
	);
};

/**
 * Wrap Tab at the edges of the open navigation, including the header controls.
 *
 * @param {KeyboardEvent} event  Key pressed in the open sidebar.
 * @param {Element}       toggle Outline toggle.
 * @param {Element}       exit   Optional exit control.
 */
const wrapSidebarFocus = ( event, toggle, exit ) => {
	const controls = focus.tabbable
		.find( document.body )
		.filter(
			( element ) =>
				element === toggle ||
				exit?.contains( element ) ||
				element.closest(
					'.sensei-course-theme__header, .sensei-course-theme__sidebar'
				)
		);
	const first = controls[ 0 ];
	const last = controls.at( -1 );
	if ( event.target === ( event.shiftKey ? first : last ) ) {
		event.preventDefault();
		( event.shiftKey ? last : first ).focus();
	}
};

domReady( () => {
	if ( ! document.body.classList.contains( 'single-lesson' ) ) {
		return;
	}

	const toggle = document.querySelector(
		'.sensei-course-theme__sidebar-toggle'
	);
	const sidebars = Array.from(
		document.querySelectorAll( '.sensei-course-theme__sidebar' )
	);
	const sidebar =
		sidebars.find( ( panel ) =>
			panel.querySelector( '.sensei-lms-course-navigation' )
		) ?? sidebars[ 0 ];
	if ( ! toggle || ! sidebar ) {
		return;
	}

	const exit = document.querySelector( '.wp-block-sensei-lms-exit-course' );
	const setSidebarInert = createSidebarInert(
		sidebar,
		sidebars,
		toggle,
		exit
	);

	setSidebarOpen = ( open ) => {
		const active = toggle.ownerDocument.activeElement;
		const wasOpen = document.body.classList.contains( sidebarOpenClass );
		const closed = mobile.matches && ! open;
		document.body.classList.toggle( sidebarOpenClass, open );
		toggle.setAttribute( 'aria-expanded', String( open ) );
		setSidebarInert( { open, closed } );

		// A breakpoint change can hide the control that currently has focus.
		if ( ! mobile.matches ) {
			// Chrome can clear focus before the media query listener runs.
			if (
				active === toggle ||
				( wasOpen && active === document.body )
			) {
				exit?.querySelector( 'a' )?.focus();
			}
		} else if (
			open ||
			wasOpen ||
			sidebars.some( ( panel ) => panel.contains( active ) ) ||
			exit?.contains( active )
		) {
			toggle.focus();
		}
	};

	if ( mobile.matches ) {
		setSidebarOpen( false );
	}
	mobile.addEventListener( 'change', () => setSidebarOpen( false ) );

	document.addEventListener( 'keydown', ( event ) => {
		if ( ! document.body.classList.contains( sidebarOpenClass ) ) {
			return;
		}

		if ( 'Escape' === event.key ) {
			event.preventDefault();
			setSidebarOpen( false );
		} else if ( 'Tab' === event.key ) {
			wrapSidebarFocus( event, toggle, exit );
		}
	} );
} );

window.sensei.courseTheme = { toggleFocusMode, toggleSidebar };
window.sensei.submitContactTeacher = submitContactTeacher;

initCompleteLessonTransition();
