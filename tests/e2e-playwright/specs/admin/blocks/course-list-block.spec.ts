/**
 * External dependencies
 */
import { test, expect } from '@playwright/test';

/**
 * Internal dependencies
 */
import { asAdmin, createCourse, createCourseCategory } from '@e2e/helpers/api';
import PostType from '@e2e/pages/admin/post-type';
import { editorRole } from '@e2e/helpers/context';
import { cliAsync } from '@e2e/helpers/database';

const { describe, use } = test;

describe( 'Courses List Block', () => {
	use( editorRole() );

	const courses = [
		{
			title: 'Intro to Astronomy',
			excerpt: 'Learn the basics of stargazing.',
			category: 'Science',
		},
		{
			title: 'Creative Writing Workshop',
			excerpt: 'Craft compelling short stories.',
			category: 'Arts',
		},
		{
			title: 'Home Gardening Essentials',
			excerpt: 'Grow vegetables year round.',
			category: 'Lifestyle',
		},
	];
	const courseIds: number[] = [];
	const categoryIds: number[] = [];

	test.beforeAll( async () => {
		await asAdmin( async ( api ) => {
			for ( const course of courses ) {
				const category = await createCourseCategory( api, {
					name: course.category,
					description: '',
					slug: '',
				} );
				categoryIds.push( category.id );

				const createdCourse = await createCourse( api, {
					...course,
					categoryIds: [ category.id ],
					lessons: [],
				} );
				courseIds.push( createdCourse.id );
			}
		} );
	} );

	test.afterAll( async () => {
		if ( courseIds.length ) {
			await cliAsync(
				`wp post delete ${ courseIds.join( ' ' ) } --force`
			);
		}
		if ( categoryIds.length ) {
			await cliAsync(
				`wp term delete course-category ${ categoryIds.join( ' ' ) }`
			);
		}
	} );

	test( 'it should render a list of courses', async ( { page } ) => {
		const postTypePage = new PostType( page, 'page' );

		await postTypePage.goToPostTypeCreationPage();
		const courseList = await postTypePage.addQueryLoop( 'Course List' );
		await courseList.choosePattern( 'Courses displayed in a grid' );

		await postTypePage.publish();
		const published = await postTypePage.viewPage();

		for ( const course of courses ) {
			await expect(
				published.getByRole( 'heading', { name: course.title } )
			).toBeVisible();

			await expect(
				published.getByRole( 'link', { name: course.category } )
			).toBeVisible();
		}

		// It is possible to have more courses created by other test.
		const buttonsCount = await published
			.locator( `text='Start Course'` )
			.count();

		expect( buttonsCount, 'renders a start button by course' )
			.toBeGreaterThanOrEqual( courses.length );
	} );
} );
