/**
 * External dependencies
 */
import { randomUUID } from 'crypto';
import { expect, test } from '@playwright/test';

/**
 * Internal dependencies
 */
import { cliAsync } from '@e2e/helpers/database';

for ( const [ kind, directory ] of [
	[ 'absolute', '/var/www/html/' ],
	[ 'relative', './' ],
] ) {
	test( `imports a course by ${ kind } CSV path`, async () => {
		const slug = `cli-import-${ randomUUID() }`;
		const title = `Course imported from ${ slug }`;
		const filename = `${ slug }.csv`;
		const csv = `'Course,Slug' . PHP_EOL . '${ title },${ slug }' . PHP_EOL`;

		await cliAsync(
			`wp eval "file_put_contents( '${ filename }', ${ csv } );"`
		);

		try {
			await cliAsync(
				`wp sensei-import --user=admin --courses=${ directory }${ filename }`
			);

			const output = await cliAsync(
				`wp eval "echo wp_json_encode( get_page_by_path( '${ slug }', OBJECT, 'course' )->post_title ) . PHP_EOL;"`
			);
			const actualTitle = output
				.split( '\n' )
				.find( ( line ) => line.startsWith( '"' ) );
			expect( JSON.parse( actualTitle ?? 'null' ) ).toBe( title );
		} finally {
			await cliAsync(
				`wp eval "\\$course = get_page_by_path( '${ slug }', OBJECT, 'course' ); if ( \\$course ) { wp_delete_post( \\$course->ID, true ); } wp_delete_file( '${ filename }' );"`
			);
		}
	} );
}
