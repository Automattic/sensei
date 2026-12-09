/**
 * External dependencies
 */
import { render } from '@testing-library/react';

/**
 * Internal dependencies
 */
import { ExportPage } from './export-page';

// The content selection screen fetches totals on mount. Keep those requests
// pending so nothing is logged after the tests finish.
jest.mock( '@wordpress/api-fetch', () =>
	jest.fn( () => new Promise( () => {} ) )
);

describe( '<ExportPage />', () => {
	it( 'shows content selection screen if no job is in progress', () => {
		const { queryByText } = render( <ExportPage job={ null } /> );

		expect( queryByText( 'Choose what to export.' ) ).toBeTruthy();
	} );

	it( 'shows progress screen if there is a job', () => {
		const { getByRole } = render(
			<ExportPage job={ { status: 'pending', percent: 0 } } />
		);

		expect( getByRole( 'progressbar' ) ).toBeTruthy();
	} );
} );
