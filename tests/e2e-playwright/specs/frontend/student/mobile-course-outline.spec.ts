/**
 * External dependencies
 */
import { expect } from '@playwright/test';

/**
 * Internal dependencies
 */
import { CourseMode } from '@e2e/factories/courses';
import { studentRole } from '@e2e/helpers/context';
import { CoursePage } from '@e2e/pages/frontend/course';
import { test } from '../course-fixtures';

test.use( studentRole() );
test.use( {
	courseMode: CourseMode.LEARNING_MODE,
	viewport: { width: 390, height: 844 },
} );

test.beforeEach( async ( { page, course } ) => {
	await page.goto( course.link );
	await new CoursePage( page ).takeCourse.click();
	await page.goto( course.lessons[ 0 ].link );
} );

test( 'Tab skips the closed outline in both directions', async ( { page } ) => {
	const toggle = page.getByRole( 'button', { name: 'Toggle course navigation' } );
	const next = page.getByRole( 'link', { name: 'Next Lesson' } );

	await toggle.press( 'Tab' );
	await expect( next ).toBeFocused();
	await page.keyboard.press( 'Shift+Tab' );
	await expect( toggle ).toBeFocused();

	await page.keyboard.press( 'Enter' );
	await expect( toggle ).toHaveAttribute( 'aria-expanded', 'true' );
	await page.keyboard.press( 'Enter' );
	await expect( toggle ).toBeFocused();
	await expect( toggle ).toHaveAttribute( 'aria-expanded', 'false' );

	await page.keyboard.press( 'Tab' );
	await expect( next ).toBeFocused();
	await page.keyboard.press( 'Shift+Tab' );
	await expect( toggle ).toBeFocused();
} );

test( 'The open outline wraps focus and Escape returns it to the toggle', async ( {
	page,
	course,
} ) => {
	const toggle = page.getByRole( 'button', { name: 'Toggle course navigation' } );
	const exit = page.getByRole( 'link', { name: 'Exit Course' } );
	const lastLesson = page.getByRole( 'link', { name: course.lessons[ 1 ].title.raw } );

	await toggle.press( 'Space' );
	await page.keyboard.press( 'Tab' );
	await page.keyboard.press( 'Tab' );
	await expect( lastLesson ).toBeFocused();
	await page.keyboard.press( 'Tab' );
	await expect( exit ).toBeFocused();
	await page.keyboard.press( 'Shift+Tab' );
	await expect( lastLesson ).toBeFocused();

	await page.keyboard.press( 'Escape' );
	await expect( toggle ).toBeFocused();
	await expect( toggle ).toHaveAttribute( 'aria-expanded', 'false' );
} );

test( 'Crossing the mobile breakpoint restores desktop navigation and closes the mobile outline', async ( {
	page,
	course,
} ) => {
	const toggle = page.getByRole( 'button', { name: 'Toggle course navigation' } );
	const firstLesson = page.getByRole( 'link', { name: course.lessons[ 0 ].title.raw } );

	await page.setViewportSize( { width: 782, height: 844 } );
	await toggle.press( 'Enter' );
	await page.keyboard.press( 'Tab' );
	await expect( firstLesson ).toBeFocused();

	await page.setViewportSize( { width: 783, height: 844 } );
	await expect( toggle ).toBeHidden();
	await expect( firstLesson ).toBeFocused();
	await page.keyboard.press( 'Tab' );
	await page.keyboard.press( 'Tab' );
	await expect( page.getByRole( 'link', { name: 'Next Lesson' } ) ).toBeFocused();

	await page.keyboard.press( 'Shift+Tab' );
	await page.setViewportSize( { width: 782, height: 844 } );
	await expect( toggle ).toBeFocused();
	await expect( toggle ).toHaveAttribute( 'aria-expanded', 'false' );
} );
