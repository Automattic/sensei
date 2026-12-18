/**
 * External dependencies
 */
const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
/**
 * Internal dependencies
 */
const environment = require( '../../scripts/env/environment.cjs' );

test( 'new environment admin passwords are strong, private, stable and isolated', () => {
	/* Arrange. */
	const directory = fs.mkdtempSync(
		path.join( os.tmpdir(), 'sensei-credentials-' )
	);
	const previousHome = process.env.SENSEI_ENV_HOME;
	const previousCI = process.env.CI;
	process.env.SENSEI_ENV_HOME = directory;
	delete process.env.CI;
	try {
		/* Act. */
		const first = environment.settingsFor( { id: 'a'.repeat( 32 ) } );
		const repeated = environment.settingsFor( { id: 'a'.repeat( 32 ) } );
		const other = environment.settingsFor( { id: 'b'.repeat( 32 ) } );

		/* Assert. */
		assert.match( first.adminPassword, /^[a-f0-9]{64}$/ );
		assert.equal( first.adminPassword, repeated.adminPassword );
		assert.notEqual( first.adminPassword, other.adminPassword );
		const file = path.join(
			directory,
			'environments',
			'a'.repeat( 32 ),
			'credentials',
			'development',
			'credentials.json'
		);
		assert.equal( fs.statSync( file ).mode % 0o1000, 0o600 );
		assert.equal( fs.statSync( path.dirname( file ) ).mode % 0o1000, 0o700 );
	} finally {
		if ( previousHome === undefined ) {delete process.env.SENSEI_ENV_HOME;}
		else {process.env.SENSEI_ENV_HOME = previousHome;}
		if ( previousCI === undefined ) {delete process.env.CI;}
		else {process.env.CI = previousCI;}
		fs.rmSync( directory, { recursive: true, force: true } );
	}
} );
