const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const http = require( 'node:http' );
const origin = require( '../../scripts/env/origin.cjs' );

test( 'local browser origins isolate cookies while keeping the explicit CI localhost exception', () => {
	assert.equal( origin.localOrigin( 'http://sensei-fixture.localhost:9000', false ), 'http://sensei-fixture.localhost:9000' );
	assert.equal( origin.localOrigin( 'http://localhost:9000', true ), 'http://localhost:9000' );
	for ( const value of [ 'http://localhost:9000', 'http://127.0.0.1:9000', 'https://example.com', 'http://user:password@sensei-fixture.localhost:9000' ] ) {
		assert.throws( () => origin.localOrigin( value, false ), /isolated local origin/ );
	}
} );

test( 'preflight detects an old stored database URL even when WordPress constants mask it', () => {
	const expected = 'http://sensei-fixture.localhost:9000';
	const wordpress = { stored: { home: 'http://localhost:9000', siteurl: 'http://localhost:9000' }, effective: { home: expected, siteurl: expected } };

	const status = origin.urlStatus( expected, wordpress );

	assert.deepEqual( status.mismatches, [ 'stored.home', 'stored.siteurl' ] );
	assert.throws( () => origin.assertUrls( expected, wordpress ), /explicit URL migration/ );
	assert.equal( origin.assertUrls( expected, { ...wordpress, stored: wordpress.effective } ).migrationRequired, false );
} );

test( 'login preflight follows local redirects and refuses a redirect to the shared hostname before visiting it', async () => {
	let destination = '/login-ready';
	const hosts = [];
	const server = http.createServer( ( request, response ) => {
		hosts.push( request.headers.host );
		if ( request.url === '/wp-login.php' ) {
			response.writeHead( 302, { Location: destination } );
		} else {
			response.writeHead( 200 );
		}
		response.end();
	} );
	await new Promise( ( resolve ) => server.listen( 0, '127.0.0.1', resolve ) );
	const expected = `http://sensei-fixture.localhost:${ server.address().port }`;
	try {
		assert.deepEqual( await origin.checkRedirects( expected ), { origin: expected, status: 200 } );
		assert.deepEqual( hosts, [ new URL( expected ).host, new URL( expected ).host ] );
		destination = `http://localhost:${ server.address().port }/wp-login.php`;
		await assert.rejects( origin.checkRedirects( expected ), /redirects to another origin/ );
		assert.equal( hosts.length, 3 );
	} finally {
		await new Promise( ( resolve ) => server.close( resolve ) );
	}
} );

test( 'URL migration defaults to a preview and requires a private backup before an explicit apply', () => {
	const status = { expected: 'http://sensei-fixture.localhost:9000', stored: { home: 'http://localhost:9000', siteurl: 'http://localhost:9000' } };
	const options = { oldUrl: 'http://localhost:9000' };

	assert.deepEqual( origin.migrationPlan( status, options ), [ [ 'search-replace', options.oldUrl, status.expected, '--all-tables-with-prefix', '--precise', '--skip-columns=guid', '--dry-run' ] ] );
	assert.throws( () => origin.migrationPlan( status, { ...options, apply: true } ), /requires a new --backup/ );
	assert.throws( () => origin.migrationPlan( status, { ...options, oldUrl: 'http://another.localhost:9000' } ), /exactly match a stored/ );
	const commands = origin.migrationPlan( status, { ...options, apply: true, backup: '/sensei-private/before-hostname.sql' } );
	assert.deepEqual( commands[ 1 ], [ 'db', 'export', '/sensei-private/before-hostname.sql' ] );
	assert.equal( commands[ 2 ][ 0 ], 'search-replace' );
	assert.equal( commands[ 2 ].includes( '--dry-run' ), false );
} );
