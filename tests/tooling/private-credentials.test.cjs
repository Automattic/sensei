/**
 * External dependencies
 */
const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { spawn } = require( 'node:child_process' );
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
		assert.equal( report.username, 'admin' );
		assert.equal( report.ready, false );
		assert.notEqual(
			credentials.passwordFor( record, 'teacher' ),
			record.password
		);
		assert.equal(
			credentials.passwordFor( record, 'teacher' ),
			credentials.passwordFor( record, 'teacher' )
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
test( 'concurrent processes retain one complete credential record', async () => {
	/* Arrange. */
	const directory = fs.mkdtempSync(
		path.join( os.tmpdir(), 'private-login-race-' )
	);
	const modulePath = require.resolve(
		'../../scripts/env/private-credentials.cjs'
	);
	const run = () =>
		new Promise( ( resolve, reject ) => {
			const code = `const c = require(${ JSON.stringify(
				modulePath
			) }); const r = c.load(${ JSON.stringify(
				directory
			) }, 'fixture', 'admin', true); process.stdout.write(require('node:crypto').createHash('sha256').update(r.password).digest('hex'));`;
			const child = spawn( process.execPath, [ '-e', code ] );
			let output = '';
			child.stdout.on( 'data', ( data ) => {
				output += data;
			} );
			child.on( 'error', reject );
			child.on( 'close', ( status ) =>
				status === 0
					? resolve( output )
					: reject( new Error( 'Credential process failed' ) )
			);
		} );
	try {
		/* Act. */
		const results = await Promise.all( [ run(), run(), run(), run() ] );
		/* Assert. */
		assert.equal( new Set( results ).size, 1 );
		assert.equal(
			fs.statSync( path.join( directory, 'credentials.json' ) ).mode %
				0o1000,
			0o600
		);
	} finally {
		fs.rmSync( directory, { recursive: true, force: true } );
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
