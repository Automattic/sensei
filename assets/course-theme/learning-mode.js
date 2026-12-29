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

if ( ! window.sensei ) {
	window.sensei = {};
}

const sidebarOpenClass = 'sensei-course-theme--sidebar-open';
const mobile = window.matchMedia( 'screen and (max-width: 782px)' );

/**
 * Keep the visible navigation and lesson controls in sync with the sidebar.
 *
 * @param {boolean} open Whether to open the mobile sidebar.
 */
const setSidebarOpen = ( open ) => {
	const toggle = document.querySelector(
		'.sensei-course-theme__sidebar-toggle'
	);
	const sidebar = document.querySelector( '.sensei-course-theme__sidebar' );
	if (
		! toggle ||
		! sidebar ||
		! document.body.classList.contains( 'single-lesson' )
	) {
		return;
	}

	const lesson = document.querySelector(
		'.sensei-course-theme__main-content'
	);
	const exit = document.querySelector( '.wp-block-sensei-lms-exit-course' );
	const active = toggle.ownerDocument.activeElement;
	const wasOpen = document.body.classList.contains( sidebarOpenClass );
	const closed = mobile.matches && ! open;

	document.body.classList.toggle( sidebarOpenClass, open );
	toggle.setAttribute( 'aria-expanded', String( open ) );
	sidebar.toggleAttribute( 'inert', closed );
	exit?.toggleAttribute( 'inert', closed );
	lesson?.toggleAttribute( 'inert', open );

	// A breakpoint change can hide the control that currently has focus.
	if ( ! mobile.matches ) {
		if ( active === toggle ) {
			exit?.querySelector( 'a' )?.focus();
		}
	} else if (
		open ||
		wasOpen ||
		sidebar.contains( active ) ||
		exit?.contains( active )
	) {
		toggle.focus();
	}
};

const toggleSidebar = () => {
	setSidebarOpen(
		mobile.matches && ! document.body.classList.contains( sidebarOpenClass )
	);
};

/**
 * Wrap Tab at the edges of the open navigation, including the header controls.
 *
 * @param {KeyboardEvent} event Key pressed in the open sidebar.
 */
const wrapSidebarFocus = ( event ) => {
	const controls = focus.tabbable
		.find( document.body )
		.filter( ( element ) =>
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
			wrapSidebarFocus( event );
		}
	} );
} );

window.sensei.courseTheme = { toggleFocusMode, toggleSidebar };
window.sensei.submitContactTeacher = submitContactTeacher;

initCompleteLessonTransition();
