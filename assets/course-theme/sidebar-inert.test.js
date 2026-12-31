/**
 * Internal dependencies
 */
import createSidebarInert from './sidebar-inert';

afterEach( () => {
	document.body.replaceChildren();
} );

it( 'keeps the nested outline available while blocking the lesson behind it', () => {
	document.body.innerHTML = `
		<div class="wp-site-blocks">
			<header class="sensei-course-theme__header"><button>Toggle</button></header>
			<main class="sensei-course-theme__main-content">
				<div>
					<div><button>Complete lesson</button></div>
					<div><aside class="sensei-course-theme__sidebar"><a href="/lesson">Lesson</a></aside></div>
				</div>
			</main>
		</div>
	`;
	const sidebar = document.querySelector( 'aside' );
	const toggle = document.querySelector( 'button' );
	const action = document.querySelector( 'main button' );
	const link = sidebar.querySelector( 'a' );
	const setSidebarInert = createSidebarInert( sidebar, [ sidebar ], toggle );

	setSidebarInert( { open: true, closed: false } );

	expect( toggle.closest( '[inert]' ) ).toBeNull();
	expect( link.closest( '[inert]' ) ).toBeNull();
	expect( action.closest( '[inert]' ) ).not.toBeNull();
} );

it( 'restores the lesson controls without enabling pre-existing inert content', () => {
	document.body.innerHTML = `
		<button>Toggle</button>
		<a class="wp-block-sensei-lms-exit-course" href="/course" inert>Exit</a>
		<main class="sensei-course-theme__main-content">
			<button>Complete lesson</button>
			<aside class="sensei-course-theme__sidebar"><a href="/lesson">Lesson</a></aside>
		</main>
	`;
	const sidebar = document.querySelector( 'aside' );
	const toggle = document.querySelector( 'button' );
	const action = document.querySelector( 'main button' );
	const exit = document.querySelector( 'a' );
	const setSidebarInert = createSidebarInert(
		sidebar,
		[ sidebar ],
		toggle,
		exit
	);
	setSidebarInert( { open: true, closed: false } );

	setSidebarInert( { open: false, closed: false } );

	expect( action.closest( '[inert]' ) ).toBeNull();
	expect( exit ).toHaveAttribute( 'inert' );
} );
