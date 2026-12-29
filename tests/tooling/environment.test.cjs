const { test, beforeEach, afterEach } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const registry = require( '../../scripts/env/registry.cjs' );
const environment = require( '../../scripts/env/environment.cjs' );
const cloning = require( '../../scripts/env/clone.cjs' );
let temporary;
let originalHome;
let originalCI;
beforeEach( () => {
	temporary = fs.realpathSync(
		fs.mkdtempSync( path.join( os.tmpdir(), 'sensei-env-test-' ) )
	);
	originalHome = process.env.SENSEI_ENV_HOME;
	originalCI = process.env.CI;
	delete process.env.CI;
	process.env.SENSEI_ENV_HOME = path.join( temporary, 'private' );
} );
afterEach( () => {
	if ( originalHome === undefined ) {
		delete process.env.SENSEI_ENV_HOME;
	} else {
		process.env.SENSEI_ENV_HOME = originalHome;
	}
	if ( originalCI === undefined ) {
		delete process.env.CI;
	} else {
		process.env.CI = originalCI;
	}
	fs.rmSync( temporary, { recursive: true, force: true } );
} );
function record( worktree, port = 9000 ) {
	if ( ! fs.existsSync( path.join( worktree, '.git' ) ) ) {
		gitRepository( worktree );
	}
	const id = registry.identity( worktree );
	const state = {
		id,
		...registry.ownership( worktree ),
		worktree,
		project: `sensei-dev-${ id }`,
		...registry.gitMetadata( worktree ),
		port,
		testsPort: port + 1,
	};
	registry.writeJSON(
		path.join( registry.directory( id ), 'state.json' ),
		state
	);
	return state;
}

function legacyRecord( worktree ) {
	const metadata = registry.gitMetadata( worktree );
	const id = require( 'node:crypto' )
		.createHash( 'sha256' )
		.update( registry.home() + '\0' + metadata.gitDir )
		.digest( 'hex' )
		.slice( 0, 16 );
	const state = {
		id,
		worktree,
		...metadata,
		project: 'sensei-dev-' + id,
		initialized: true,
		createdAt: new Date().toISOString(),
	};
	registry.writeJSON(
		path.join( registry.directory( id ), 'state.json' ),
		state
	);
	return state;
}

test( 'identity does not reuse an environment after Git reuses its metadata directory', () => {
	const main = path.join( temporary, 'main' );
	gitRepository( main );
	const checkout = path.join( temporary, 'same-name' );
	execFileSync(
		'git',
		[ '-C', main, 'worktree', 'add', '--detach', checkout ],
		{ stdio: 'ignore' }
	);
	const previous = record( checkout );
	execFileSync( 'git', [ '-C', main, 'worktree', 'remove', checkout ], {
		stdio: 'ignore',
	} );
	execFileSync(
		'git',
		[ '-C', main, 'worktree', 'add', '--detach', checkout ],
		{ stdio: 'ignore' }
	);

	assert.equal( registry.gitMetadata( checkout ).gitDir, previous.gitDir );
	assert.notEqual( registry.identity( checkout ), previous.id );
	assert.equal( registry.orphaned( previous ), true );
	assert.equal( registry.records()[ 0 ].worktree, previous.worktree );
} );

test( 'records preserves legacy ownership when Git metadata points at another checkout', () => {
	const main = path.join( temporary, 'main' );
	gitRepository( main );
	const worktree = path.join( temporary, 'old', 'same' );
	const replacement = path.join( temporary, 'new', 'same' );
	execFileSync(
		'git',
		[ '-C', main, 'worktree', 'add', '--detach', worktree ],
		{ stdio: 'ignore' }
	);
	const state = legacyRecord( worktree );
	execFileSync( 'git', [ '-C', main, 'worktree', 'remove', worktree ], {
		stdio: 'ignore',
	} );
	execFileSync(
		'git',
		[ '-C', main, 'worktree', 'add', '--detach', replacement ],
		{ stdio: 'ignore' }
	);

	assert.equal( registry.gitMetadata( replacement ).gitDir, state.gitDir );
	assert.equal( registry.records()[ 0 ].worktree, worktree );
	assert.equal( registry.orphaned( state ), true );
	assert.notEqual( registry.identity( replacement ), state.id );
} );

test( 'migrate refuses a replacement checkout without rebinding existing data', () => {
	const main = path.join( temporary, 'main' );
	gitRepository( main );
	const worktree = path.join( temporary, 'same' );
	execFileSync(
		'git',
		[ '-C', main, 'worktree', 'add', '--detach', worktree ],
		{ stdio: 'ignore' }
	);
	const state = legacyRecord( worktree );
	const stateFile = path.join( registry.directory( state.id ), 'state.json' );
	const original = fs.readFileSync( stateFile, 'utf8' );
	const data = path.join( registry.directory( state.id ), 'saved-data' );
	fs.writeFileSync( data, 'keep' );
	execFileSync( 'git', [ '-C', main, 'worktree', 'remove', worktree ], {
		stdio: 'ignore',
	} );
	execFileSync(
		'git',
		[ '-C', main, 'worktree', 'add', '--detach', worktree ],
		{ stdio: 'ignore' }
	);

	assert.throws( () => registry.migrate(), /Changed checkout ownership/ );
	assert.equal( fs.readFileSync( stateFile, 'utf8' ), original );
	assert.equal( fs.readFileSync( data, 'utf8' ), 'keep' );
} );

test( 'selectForDestroy selects a missing linked checkout without selecting the primary', () => {
	const main = path.join( temporary, 'main' );
	gitRepository( main );
	const primaryState = record( main );
	const checkout = path.join( temporary, 'linked' );
	execFileSync(
		'git',
		[ '-C', main, 'worktree', 'add', '--detach', checkout ],
		{ stdio: 'ignore' }
	);
	const state = record( checkout );
	execFileSync( 'git', [ '-C', main, 'worktree', 'remove', checkout ], {
		stdio: 'ignore',
	} );

	assert.equal(
		environment.selectForDestroy( state.id ).project,
		state.project
	);
	assert.throws(
		() => environment.selectForDestroy( primaryState.id ),
		/Primary environments/
	);
	assert.throws(
		() => environment.selectForDestroy( '0000000000000000' ),
		/Unknown environment/
	);
} );

test( 'records refuses altered ownership before cleanup can select resources', () => {
	const state = record( path.join( temporary, 'one' ) );
	registry.writeJSON(
		path.join( registry.directory( state.id ), 'state.json' ),
		{ ...state, project: 'sensei-lms' }
	);

	assert.throws( () => registry.records(), /Invalid ownership/ );
} );

test( 'orphaned preserves missing registered worktrees and detects retired worktrees', () => {
	const repo = path.join( temporary, 'repo' );
	fs.mkdirSync( repo );
	execFileSync( 'git', [ 'init', repo ], { stdio: 'ignore' } );
	execFileSync(
		'git',
		[
			'-C',
			repo,
			'-c',
			'user.name=Test',
			'-c',
			'user.email=test@example.test',
			'commit',
			'--allow-empty',
			'-m',
			'initial',
		],
		{ stdio: 'ignore' }
	);
	const worktree = path.join( temporary, 'worktree' );
	execFileSync(
		'git',
		[ '-C', repo, 'worktree', 'add', '--detach', worktree ],
		{ stdio: 'ignore' }
	);
	const state = { worktree, commonDir: path.join( repo, '.git' ) };
	fs.rmSync( worktree, { recursive: true } );

	assert.equal( registry.orphaned( state ), false );
	execFileSync( 'git', [ '-C', repo, 'worktree', 'prune', '--expire=now' ] );
	assert.equal( registry.orphaned( state ), true );
	assert.equal(
		registry.orphaned( { ...state, commonDir: '/missing/repository' } ),
		false
	);
} );

test( 'configuration isolates uploads, private imports and login cookies', () => {
	const worktree = path.join( temporary, 'checkout' );
	fs.mkdirSync( worktree );
	registry.writeJSON( path.join( worktree, '.wp-env.json' ), {
		plugins: [ '.' ],
		themes: [ 'Automattic/themes/course#trunk' ],
	} );
	const normal = record( worktree );
	const other = record( path.join( temporary, 'other-checkout' ), 9002 );
	fs.copyFileSync(
		path.join( worktree, '.wp-env.json' ),
		path.join( other.worktree, '.wp-env.json' )
	);

	const first = environment.configuration( normal, {} ).config;
	const second = environment.configuration( other, {} ).config;

	assert.notEqual(
		new URL( first.env.development.config.WP_HOME ).hostname,
		new URL( second.env.development.config.WP_HOME ).hostname
	);
	assert.notEqual(
		new URL( first.env.development.config.WP_HOME ).hostname,
		new URL( first.env.tests.config.WP_HOME ).hostname
	);
	assert.notEqual(
		first.env.development.mappings[ 'wp-content/uploads' ],
		second.env.development.mappings[ 'wp-content/uploads' ]
	);
	assert.notEqual(
		first.env.development.mappings[ 'wp-content/uploads' ],
		first.env.tests.mappings[ 'wp-content/uploads' ]
	);
	assert.equal(
		first.env.tests.mappings[ '../../../sensei-private' ],
		undefined
	);
} );

test( 'childEnvironment replaces inherited Docker and wp-env targets', () => {
	const previous = {
		COMPOSE_PROJECT_NAME: process.env.COMPOSE_PROJECT_NAME,
		WP_ENV_PORT: process.env.WP_ENV_PORT,
	};
	process.env.COMPOSE_PROJECT_NAME = 'sensei-lms';
	process.env.WP_ENV_PORT = '8888';
	try {
		const state = record( path.join( temporary, 'one' ) );

		const result = environment.childEnvironment( state );

		assert.equal( result.COMPOSE_PROJECT_NAME, state.project );
		assert.equal( result.WP_ENV_PORT, undefined );
		assert.equal(
			result.WP_ENV_HOME,
			path.join( registry.directory( state.id ), 'runtime' )
		);
	} finally {
		for ( const [ key, value ] of Object.entries( previous ) ) {
			if ( value === undefined ) {
				delete process.env[ key ];
			} else {
				process.env[ key ] = value;
			}
		}
	}
} );

for ( const mismatch of [ false, true ] ) {
	test( `destroy ${
		mismatch
			? 'refuses mismatched resource ownership'
			: 'removes only verified resources and preserves unrelated private files'
	}`, async () => {
		const worktree = path.join( temporary, 'checkout' );
		const state = record( worktree );
		const privateFiles = path.join( registry.home(), 'private-files' );
		fs.mkdirSync( privateFiles, { recursive: true } );
		fs.writeFileSync(
			path.join( privateFiles, 'keep.txt' ),
			'unrelated private file'
		);
		const bin = path.join( temporary, 'bin' );
		fs.mkdirSync( bin );
		const log = path.join( temporary, 'docker.jsonl' );
		const script = `#!${ process.execPath }
const fs = require('node:fs');
const args = process.argv.slice(2);
fs.appendFileSync(${ JSON.stringify( log ) }, JSON.stringify(args)+'\\n');
if (args.includes('inspect')) {
 const labels = {'com.docker.compose.project': ${ JSON.stringify(
		mismatch ? 'sensei-lms' : state.project
 ) }};
 console.log(JSON.stringify([{Config:{Labels:labels},Labels:labels}]));
} else if (args.includes('-q') || args.includes('-aq')) {
 console.log(args[0] === 'ps' ? 'owned-container' : 'owned-'+args[0]);
}
`;
		fs.writeFileSync( path.join( bin, 'docker' ), script, { mode: 0o700 } );
		const previousPath = process.env.PATH;
		process.env.PATH = `${ bin }${ path.delimiter }${ previousPath }`;
		try {
			if ( mismatch ) {
				await assert.rejects(
					environment.destroy( state ),
					/Ownership mismatch/
				);
				assert.equal( registry.records().length, 1 );
			} else {
				await environment.destroy( state );
				assert.equal( registry.records().length, 0 );
				assert.equal( fs.existsSync( worktree ), true );
				assert.notEqual( registry.identity( worktree ), state.id );
			}
			const calls = fs
				.readFileSync( log, 'utf8' )
				.trim()
				.split( '\n' )
				.map( JSON.parse );
			const removals = calls.filter( ( args ) => args.includes( 'rm' ) );
			assert.equal( removals.length, mismatch ? 0 : 3 );
			assert.equal(
				calls.some(
					( args ) =>
						args.includes( 'prune' ) || args.includes( 'image' )
				),
				false
			);
			assert.equal(
				fs.readFileSync(
					path.join( privateFiles, 'keep.txt' ),
					'utf8'
				),
				'unrelated private file'
			);
		} finally {
			process.env.PATH = previousPath;
		}
	} );
}

test( 'identity keeps separate private registries from sharing Docker data', () => {
	const worktree = path.join( temporary, 'checkout' );
	gitRepository( worktree );
	const first = registry.identity( worktree );

	process.env.SENSEI_ENV_HOME = path.join( temporary, 'another-registry' );
	const second = registry.identity( worktree );

	assert.notEqual( first, second );
} );

function gitRepository( root ) {
	fs.mkdirSync( root, { recursive: true } );
	execFileSync( 'git', [ 'init', root ], { stdio: 'ignore' } );
	execFileSync(
		'git',
		[
			'-C',
			root,
			'-c',
			'user.name=Test',
			'-c',
			'user.email=test@example.test',
			'commit',
			'--allow-empty',
			'-m',
			'initial',
		],
		{ stdio: 'ignore' }
	);
	return path.join( root, '.git' );
}

for ( const readable of [ false, true ] ) {
	test( `identity and stored data survive a Git worktree move (${
		readable ? 'readable' : 'legacy'
	} name) and cleanup detects its later removal`, () => {
		const main = path.join( temporary, 'main' );
		gitRepository( main );
		const checkout = path.join( temporary, 'original' );
		const moved = path.join( temporary, 'renamed' );
		execFileSync(
			'git',
			[ '-C', main, 'worktree', 'add', '--detach', checkout ],
			{ stdio: 'ignore' }
		);
		const state = record( checkout );
		if ( readable ) {
			state.name = 'fix-module-order';
			state.project = registry.projectName( state.id, state.name );
		}
		state.initialized = true;
		environment.save( state );
		const data = path.join( registry.directory( state.id ), 'saved-data' );
		fs.writeFileSync( data, 'keep me' );
		fs.cpSync(
			path.join( environment.toolRoot, 'scripts/env' ),
			path.join( checkout, 'scripts/env' ),
			{ recursive: true }
		);
		registry.writeJSON( path.join( checkout, '.wp-env.json' ), {
			plugins: [ '.' ],
		} );
		if ( readable ) {
			execFileSync(
				'git',
				[ '-C', checkout, 'switch', '-c', 'another-branch' ],
				{ stdio: 'ignore' }
			);
		}
		execFileSync( 'git', [
			'-C',
			main,
			'worktree',
			'move',
			checkout,
			moved,
		] );

		assert.equal( registry.identity( moved ), state.id );
		const movedEnvironment = require(
			path.join( moved, 'scripts/env/environment.cjs' )
		);
		const restored = movedEnvironment.current();
		assert.equal( restored.id, state.id );
		assert.equal( restored.name, state.name );
		assert.equal( restored.project, state.project );
		assert.equal(
			registry.configPath( restored ),
			registry.configPath( state )
		);
		assert.equal(
			movedEnvironment.configuration( restored, { plugins: [] } ).config
				.mappings[ 'wp-content/plugins/sensei' ],
			moved
		);
		assert.equal( restored.worktree, moved );
		assert.equal( restored.port, state.port );
		assert.equal( restored.initialized, true );
		assert.equal( fs.readFileSync( data, 'utf8' ), 'keep me' );
		assert.equal( registry.orphaned( restored ), false );
		fs.rmSync( moved, { recursive: true } );
		assert.equal( registry.orphaned( restored ), false );
		execFileSync( 'git', [
			'-C',
			main,
			'worktree',
			'prune',
			'--expire=now',
		] );
		assert.equal( registry.orphaned( restored ), true );
	} );
}

function sourceCommands( { config = {}, url = 'http://localhost:8888' } = {} ) {
	const calls = [];
	return {
		calls,
		run: async ( executable, args ) => {
			calls.push( [ executable, ...args ] );
			if ( args[ 0 ] === 'ps' ) return 'source-container';
			if ( args[ 0 ] === 'inspect' )
				return JSON.stringify( [
					{
						Id: 'source-container',
						State: { Running: true },
						Config: {
							Labels: {
								'com.docker.compose.project': 'sensei-lms',
								'com.docker.compose.service': 'cli',
							},
						},
					},
				] );
			if ( args.includes( 'config' ) )
				return JSON.stringify(
					Object.entries( {
						table_prefix: 'custom_',
						...config,
					} ).map( ( [ name, value ] ) => ( { name, value } ) )
				);
			if ( args.includes( 'query' ) ) return url;
			if ( args.includes( 'sh' ) ) return 'yes';
			if ( args[ 0 ] === 'cp' ) return '';
			throw new Error( 'Unexpected source command.' );
		},
	};
}

test( 'captureSource reads without bootstrapping WordPress and streams into the target only', async () => {
	const target = record( path.join( temporary, 'target' ) );
	const commands = sourceCommands();
	const targetCalls = [];
	commands.wp = async ( state, args ) => {
		assert.equal( state.id, target.id );
		targetCalls.push( args );
	};
	commands.streamDatabase = async ( source, state ) => {
		assert.equal( source.container, 'source-container' );
		assert.equal( state.id, target.id );
	};

	const result = await cloning.captureSource( target, commands );

	assert.equal( result.metadata.sourceUrl, 'http://localhost:8888' );
	assert.equal( result.metadata.tablePrefix, 'custom_' );
	assert.equal(
		registry.readJSON(
			path.join( registry.directory( target.id ), 'state.json' )
		).tablePrefix,
		'custom_'
	);
	assert.deepEqual( targetCalls, [
		[ 'db', 'reset', '--yes' ],
		[ 'config', 'set', 'table_prefix', 'custom_', '--type=variable' ],
	] );
	const sourceWP = commands.calls.filter( ( call ) => call.includes( 'wp' ) );
	assert.equal( sourceWP.length, 2 );
	assert.ok( sourceWP[ 0 ].includes( 'config' ) );
	assert.ok(
		sourceWP[ 1 ].some( ( arg ) => arg.startsWith( 'SELECT option_value' ) )
	);
	assert.ok(
		commands.calls.some(
			( call ) =>
				call[ 1 ] === 'cp' &&
				call.includes(
					'source-container:/var/www/html/wp-content/uploads/.'
				)
		)
	);
	assert.equal(
		fs.existsSync(
			path.join(
				registry.directory( target.id ),
				'exchange/clone/database.sql'
			)
		),
		false
	);
} );

for ( const [ options, error ] of [
	[ { config: { MULTISITE: true } }, /single-site/ ],
	[ { config: { table_prefix: 'unsafe-prefix;' } }, /valid table prefix/ ],
	[ { url: 'invalid-url' }, /valid site URL/ ],
] ) {
	test( `captureSource rejects invalid source metadata: ${ error.source }`, async () => {
		const commands = sourceCommands( options );
		commands.wp = async () =>
			assert.fail(
				'Target must stay unchanged when source metadata is invalid.'
			);

		await assert.rejects( cloning.captureSource( {}, commands ), error );
	} );
}

test( 'start preserves initialized data when clone-from names an unavailable source', async () => {
	const checkout = path.join( temporary, 'checkout' );
	const state = record( checkout );
	state.initialized = true;
	state.storagePrepared = true;
	state.cloneSource = { project: 'sensei-lms', container: 'original-source' };
	environment.save( state );
	fs.cpSync(
		path.join( environment.toolRoot, 'scripts/env' ),
		path.join( checkout, 'scripts/env' ),
		{ recursive: true }
	);
	registry.writeJSON( path.join( checkout, '.wp-env.json' ), {
		plugins: [ '.' ],
	} );
	const wpEnv = path.join(
		checkout,
		'node_modules/@wordpress/env/bin/wp-env'
	);
	fs.mkdirSync( path.dirname( wpEnv ), { recursive: true } );
	fs.writeFileSync(
		wpEnv,
		`if (process.argv.some(arg=>arg.startsWith('--clone-from')||arg==='--no-clone')) process.exit(19);`
	);
	fs.mkdirSync( path.join( checkout, 'vendor' ) );
	fs.writeFileSync( path.join( checkout, 'vendor/autoload.php' ), '<?php' );
	registry.writeJSON(
		path.join(
			registry.directory( state.id ),
			'runtime/check/docker-compose.yml'
		),
		{}
	);
	const bin = path.join( temporary, 'bin' );
	fs.mkdirSync( bin );
	fs.writeFileSync(
		path.join( bin, 'docker' ),
		`#!${ process.execPath }
const args=process.argv.slice(2);
if (args.includes('db') || args[0]==='inspect' || args.includes('label=com.docker.compose.project=sensei-lms')) process.exit(20);
if (args[0]==='ps') console.log('wordpress\\ntests-wordpress');
`,
		{ mode: 0o700 }
	);
	const previous = process.env.PATH;
	process.env.PATH = `${ bin }${ path.delimiter }${ previous }`;
	try {
		const local = require(
			path.join( checkout, 'scripts/env/environment.cjs' )
		);

		await local.start( [ '--clone-from', 'unavailable', '--update' ] );

		assert.equal( local.current().initialized, true );
		assert.deepEqual( local.current().cloneSource, state.cloneSource );
	} finally {
		process.env.PATH = previous;
	}
} );

test( 'configuration preserves the database prefix and installed plugins when core and PHP versions change', () => {
	const checkout = path.join( temporary, 'checkout' );
	const state = record( checkout );
	registry.writeJSON( path.join( checkout, '.wp-env.json' ), {
		plugins: [ '.' ],
	} );
	state.tablePrefix = 'custom_';
	state.wp = '6.8.3';
	const first = environment.configuration( state, {} ).config;
	const development = first.env.development.mappings;
	const tests = first.env.tests.mappings;
	assert.ok(
		development[ 'wp-content/plugins' ],
		'Installed plugins need storage outside the core directory.'
	);
	assert.ok(
		development[ '../../../usr/src/wordpress/wp-config-docker.php' ],
		'Database configuration needs persistent storage.'
	);
	fs.writeFileSync(
		path.join( development[ 'wp-content/plugins' ], 'example.php' ),
		'<?php /* Plugin Name: Example */'
	);
	fs.writeFileSync(
		path.join( tests[ 'wp-content/plugins' ], 'test-only.php' ),
		'<?php /* Plugin Name: Test only */'
	);

	state.wp = '6.8.4';
	state.php = '8.3';
	const updated = environment.configuration( state, {} ).config;

	assert.match(
		fs.readFileSync(
			updated.env.development.mappings[
				'../../../usr/src/wordpress/wp-config-docker.php'
			],
			'utf8'
		),
		/\$table_prefix = 'custom_';/
	);
	assert.equal(
		fs.readFileSync(
			path.join(
				updated.env.development.mappings[ 'wp-content/plugins' ],
				'example.php'
			),
			'utf8'
		),
		'<?php /* Plugin Name: Example */'
	);
	assert.equal(
		fs.existsSync(
			path.join(
				updated.env.development.mappings[ 'wp-content/plugins' ],
				'test-only.php'
			)
		),
		false
	);
	assert.notEqual(
		development[ 'wp-content/plugins' ],
		tests[ 'wp-content/plugins' ]
	);
} );

test( 'storage migration refuses another project before copying files', async () => {
	const state = record( path.join( temporary, 'checkout' ) );
	fs.mkdirSync( path.join( registry.directory( state.id ), 'runtime' ) );
	const calls = [];
	const commands = {
		run: async ( executable, args ) => {
			calls.push( args );
			if ( args[ 0 ] === 'ps' ) return 'foreign-container';
			if ( args[ 0 ] === 'inspect' )
				return JSON.stringify( [
					{
						Config: {
							Labels: {
								'com.docker.compose.project': 'sensei-lms',
							},
						},
					},
				] );
			assert.fail( "Migration must not copy another project's files." );
		},
	};
	const storage = require( '../../scripts/env/storage.cjs' );

	await assert.rejects(
		storage.prepare( state, commands ),
		/ownership mismatch/
	);

	assert.equal( state.storagePrepared, undefined );
	assert.equal( calls.length, 2 );
} );

for ( const [ definition, value, expected ] of [
	[ "$table_prefix = 'custom_';", 'wp_', 'custom_' ],
	[
		"$table_prefix = getenv_docker('WORDPRESS_TABLE_PREFIX', 'wp_');",
		'configured_',
		'configured_',
	],
] ) {
	test( `storage migration retains the effective ${ expected } prefix`, async () => {
		const state = record( path.join( temporary, 'checkout' ) );
		registry.writeJSON( path.join( state.worktree, '.wp-env.json' ), {
			plugins: [ '.' ],
		} );
		fs.mkdirSync( path.join( registry.directory( state.id ), 'runtime' ) );
		const commands = {
			run: async ( executable, args ) => {
				if ( args[ 0 ] === 'ps' ) return 'old-cli';
				if ( args[ 0 ] === 'inspect' )
					return JSON.stringify( [
						{
							Id: 'old-cli',
							Config: {
								User: '0:0',
								Image: 'fixture',
								Env: [ `WORDPRESS_TABLE_PREFIX=${ value }` ],
								Labels: {
									'com.docker.compose.project': state.project,
									'com.docker.compose.service': 'cli',
								},
							},
						},
					] );
				if ( args[ 0 ] === 'cp' )
					fs.writeFileSync( args[ 2 ], `<?php\n${ definition }\n` );
				return '';
			},
		};
		const storage = require( '../../scripts/env/storage.cjs' );

		await storage.prepare( state, commands );
		environment.configuration( state, {} );

		assert.equal( state.tablePrefix, expected );
		assert.ok(
			fs
				.readFileSync(
					path.join(
						registry.directory( state.id ),
						'wp-config.php'
					),
					'utf8'
				)
				.includes( `$table_prefix = '${ expected }';` )
		);
	} );
}

test( 'readable project names remain unique across checkouts and reject forged ownership', () => {
	const states = [
		record( path.join( temporary, 'one' ) ),
		record( path.join( temporary, 'two' ), 9002 ),
	];
	for ( const state of states ) {
		state.name = 'same-label';
		state.project = registry.projectName( state.id, state.name );
		environment.save( state );
	}

	assert.equal(
		new Set( registry.records().map( ( state ) => state.project ) ).size,
		2
	);
	const state = states[ 0 ];
	state.project = registry.projectName( state.id, 'another-label' );
	environment.save( state );
	assert.throws( () => registry.records(), /Invalid ownership/ );
} );

function existingPrimaryFixture( checkout ) {
	const core = path.join( temporary, 'existing/WordPress' );
	const testCore = path.join( temporary, 'existing/tests-WordPress' );
	const theme = path.join( temporary, 'existing/course' );
	const compose = path.join( temporary, 'existing/docker-compose.yml' );
	fs.mkdirSync( path.join( core, 'wp-content/uploads' ), {
		recursive: true,
	} );
	fs.mkdirSync( path.join( testCore, 'wp-content/uploads' ), {
		recursive: true,
	} );
	fs.mkdirSync( theme );
	fs.writeFileSync( compose, 'services: {}\n' );
	fs.writeFileSync(
		path.join( core, 'wp-content/uploads/image.txt' ),
		'original media'
	);
	fs.writeFileSync(
		path.join( testCore, 'wp-content/uploads/test.txt' ),
		'original test media'
	);
	const bind = ( Source, Destination ) => ( {
		Type: 'bind',
		Source,
		Destination,
	} );
	const containers = [
		'cli',
		'wordpress',
		'tests-wordpress',
		'mysql',
		'tests-mysql',
	].map( ( name ) => ( {
		Id: name,
		State: { Running: false },
		Config: {
			Labels: {
				'com.docker.compose.project': 'sensei-lms',
				'com.docker.compose.service': name,
				'com.docker.compose.project.config_files': compose,
			},
			Env: [ 'PHP_VERSION=8.3.36' ],
		},
		HostConfig: {
			PortBindings: {
				'80/tcp': [
					{ HostPort: name === 'tests-wordpress' ? '8889' : '8888' },
				],
			},
		},
		Mounts: name.includes( 'mysql' )
			? [
					{
						Type: 'volume',
						Name:
							name === 'mysql'
								? 'sensei-lms_mysql'
								: 'sensei-lms_mysql-test',
						Destination: '/var/lib/mysql',
					},
			  ]
			: [
					bind(
						name === 'tests-wordpress' ? testCore : core,
						'/var/www/html'
					),
					bind( checkout, '/var/www/html/wp-content/plugins/sensei' ),
					bind( theme, '/var/www/html/wp-content/themes/course' ),
			  ],
	} ) );
	return {
		containers,
		core,
		testCore,
		commands: {
			run: async ( executable, args ) => {
				if ( args[ 0 ] === 'ps' )
					return containers.map( ( item ) => item.Id ).join( '\n' );
				if ( args[ 0 ] === 'inspect' )
					return JSON.stringify( containers );
				assert.fail(
					'Adoption inspection must not start, import, or reset a site.'
				);
			},
		},
	};
}

test( 'primary adoption preserves the existing database and independent uploads', async () => {
	const state = record( path.join( temporary, 'primary' ) );
	state.primary = true;
	state.project = 'sensei-lms';
	const fixture = existingPrimaryFixture( state.worktree );
	const primary = require( '../../scripts/env/primary.cjs' );

	Object.assign( state, await primary.existing( state, fixture.commands ) );
	primary.preserveUploads( state );

	assert.equal( state.initialized, true );
	assert.equal( state.cloneSource, null );
	assert.equal( state.adoptedFrom.core, fixture.core );
	environment.save( state );
	assert.equal( registry.records()[ 0 ].project, 'sensei-lms' );
	const copied = path.join(
		registry.directory( state.id ),
		'uploads/image.txt'
	);
	assert.equal( fs.readFileSync( copied, 'utf8' ), 'original media' );
	fs.writeFileSync( copied, 'independent media' );
	assert.equal(
		fs.readFileSync(
			path.join( fixture.core, 'wp-content/uploads/image.txt' ),
			'utf8'
		),
		'original media'
	);
	assert.equal(
		fs.readFileSync(
			path.join(
				registry.directory( state.id ),
				'tests-uploads/test.txt'
			),
			'utf8'
		),
		'original test media'
	);
	fs.writeFileSync( path.join( state.worktree, '.wp-env.json' ), '{}' );
	const { config } = environment.configuration( state, {} );
	assert.equal( config.core, fixture.core );
	assert.equal( config.env.tests.core, fixture.testCore );
} );

for ( const scenario of [ 'foreign checkout', 'unexpected database volume' ] ) {
	test( `primary adoption refuses ${ scenario } before changing resources`, async () => {
		const state = record( path.join( temporary, 'primary' ) );
		const fixture = existingPrimaryFixture( state.worktree );
		if ( scenario === 'foreign checkout' )
			fixture.containers[ 0 ].Mounts[ 1 ].Source = path.join(
				temporary,
				'another-project'
			);
		else
			fixture.containers.find(
				( item ) => item.Id === 'mysql'
			).Mounts[ 0 ].Name = 'another-project_mysql';
		const primary = require( '../../scripts/env/primary.cjs' );

		await assert.rejects(
			primary.existing( state, fixture.commands ),
			/different checkout|database storage/
		);
	} );
}

test( 'a linked worktree cannot claim ownership of the canonical primary project', () => {
	const primary = record( path.join( temporary, 'primary' ) );
	const checkout = path.join( temporary, 'linked' );
	execFileSync(
		'git',
		[ '-C', primary.worktree, 'worktree', 'add', '--detach', checkout ],
		{ stdio: 'ignore' }
	);
	const linked = record( checkout, 9002 );
	linked.primary = true;
	linked.project = 'sensei-lms';
	environment.save( linked );

	assert.throws( () => registry.records(), /Invalid ownership/ );
} );

test( 'the primary environment cannot clone itself', async () => {
	assert.equal(
		await cloning.selectSource( {}, { targetProject: 'sensei-lms' } ),
		null
	);
	await assert.rejects(
		cloning.selectSource(
			{},
			{ cloneFrom: 'sensei-lms', targetProject: 'sensei-lms' }
		),
		/cannot clone itself/
	);
} );

test( 'primary adoption refuses database volumes without their original containers', async () => {
	const state = record( path.join( temporary, 'primary' ) );
	const commands = {
		run: async ( executable, args ) => {
			if ( args[ 0 ] === 'ps' ) return '';
			if ( args[ 0 ] === 'volume' && args[ 1 ] === 'ls' )
				return 'sensei-lms_mysql';
			assert.fail(
				'Orphaned database inspection must not change resources.'
			);
		},
	};
	const primary = require( '../../scripts/env/primary.cjs' );

	await assert.rejects(
		primary.existing( state, commands ),
		/original Compose/
	);
} );
