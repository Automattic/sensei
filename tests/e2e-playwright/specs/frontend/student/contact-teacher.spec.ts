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

test.use( { courseMode: CourseMode.LEARNING_MODE } );
test.use( studentRole() );

test( 'Student contacts the teacher from the course page without a script error.', async ( {
	page,
	course,
} ) => {
	await page.goto( course.link );
	await new CoursePage( page ).takeCourse.click();
	await page.goto( course.link );

	const errors: string[] = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );

	await page.getByRole( 'link', { name: 'Contact Teacher' } ).click();
	const modal = page.locator( '[data-sensei-modal-is-open]' );
	await modal
		.getByPlaceholder( 'Enter your message' )
		.fill( 'I have a question about this course.' );
	await modal.getByRole( 'button', { name: 'Send Message' } ).click();

	await expect(
		page.getByText( 'Your private message has been sent.', { exact: true } )
	).toBeVisible();
	expect( errors ).toEqual( [] );
} );
