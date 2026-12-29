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
const credentials = require( '../../scripts/env/private-credentials.cjs' );

function temporary( action ) {
	const directory = fs.mkdtempSync(
		path.join( os.tmpdir(), 'private-login-' )
	);
	try {
		return action( directory );
	} finally {
		fs.rmSync( directory, { recursive: true, force: true } );
	}
}
test( 'credential status never exposes the generated password', () => {
	/* Arrange. */
	temporary( ( directory ) => {
		const record = credentials.load( directory, 'fixture', 'admin', true );
		/* Act. */
		const report = credentials.info( record );
		/* Assert. */
		assert.equal(
			JSON.stringify( report ).includes( record.password ),
			false
		);
		assert.notEqual(
			credentials.passwordFor( record, 'teacher' ),
			record.password
		);
	} );
} );
test( 'unsafe file permissions, symlinks and foreign identities are refused', () => {
	for ( const scenario of [ 'permissions', 'symlink', 'identity' ] ) {
		/* Arrange. */
		temporary( ( directory ) => {
			const record = credentials.load(
				directory,
				'fixture',
				'admin',
				true
			);
			let identity = 'fixture';
			if ( scenario === 'permissions' )
				{fs.chmodSync( record.file, 0o644 );}
			if ( scenario === 'symlink' ) {
				fs.renameSync( record.file, record.file + '.original' );
				fs.symlinkSync( record.file + '.original', record.file );
			}
			if ( scenario === 'identity' ) {identity = 'another-environment';}
			/* Act. */
			const attempt = () => credentials.load( directory, identity );
			/* Assert. */
			assert.throws(
				attempt,
				/private|match/
			);
		} );
	}
} );
test( 'saved browser sessions keep private permissions when created and replaced', () => {
	/* Arrange. */
	temporary( ( directory ) => {
		const file = path.join( directory, 'auth', 'admin.json' );
		const state = {
			cookies: [ { name: 'fixture', value: 'dummy-session' } ],
			origins: [],
		};
		for ( const existing of [ false, true ] ) {
			if ( existing ) {
				fs.chmodSync( path.dirname( file ), 0o755 );
				fs.chmodSync( file, 0o644 );
			}

			/* Act. */
			credentials.saveBrowserState( file, state );

			/* Assert. */
			assert.deepEqual(
				JSON.parse( fs.readFileSync( file, 'utf8' ) ),
				state
			);
			assert.equal( fs.statSync( file ).mode % 0o1000, 0o600 );
			assert.equal(
				fs.statSync( path.dirname( file ) ).mode % 0o1000,
				0o700
			);
		}
	} );
} );
