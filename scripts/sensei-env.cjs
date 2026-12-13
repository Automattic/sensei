#!/usr/bin/env node
const { siteUrls } = require( './env/site-urls.cjs' );
const registry = require( './env/registry.cjs' );
const environment = require( './env/environment.cjs' );
const cloning = require( './env/clone.cjs' );

async function main( args ) {
	const command = args.shift();
	if ( ! command || [ 'help', '--help' ].includes( command ) ) {
		console.log(
			'Usage: node scripts/sensei-env.cjs prepare|start|stop|status|url-status|url-check|url-migrate|list|destroy|prune|migrate|retry|exec|run|logs|reset tests\nstart options: --name NAME, --clone-from ID|sensei-lms, --no-clone\ndestroy --id ID: remove an exact non-primary environment without its checkout\nmigrate [--from ORIGINAL_HOME]: preserve existing IDs when upgrading a registry\nSee docs/development/worktree-environments.md.'
		);
		return;
	}
	if ( command === 'migrate' ) {
		if ( args.length && ( args.length !== 2 || args[ 0 ] !== '--from' ) ) {
			throw new Error( 'Usage: migrate [--from ORIGINAL_HOME]' );
		}
		return registry.lock( 'ports', () => registry.migrate( args[ 1 ] ) );
	}
	if ( command === 'destroy' && args.length ) {
		if ( args.length !== 2 || args[ 0 ] !== '--id' ) {
			throw new Error( 'Usage: destroy [--id ID]' );
		}
		return environment.destroy( environment.selectForDestroy( args[ 1 ] ) );
	}
	if ( [ 'list', 'prune' ].includes( command ) ) {
		const states = registry
			.records()
			.filter(
				( state ) => command !== 'prune' || registry.orphaned( state )
			);
		await environment.list( states );
		if ( command === 'prune' && process.env.APPLY === '1' ) {
			const selected = ( process.env.IDS || '' )
				.split( ',' )
				.filter( Boolean );
			if (
				! selected.length ||
				selected.some(
					( id ) => ! states.some( ( state ) => state.id === id )
				)
			) {
				throw new Error(
					'Set IDS to comma-separated orphan IDs from the preview.'
				);
			}
			for ( const state of states.filter( ( item ) =>
				selected.includes( item.id )
			) ) {
				await environment.destroy( state, true );
			}
		}
		return;
	}
	if (
		command !== 'exec' &&
		args.some(
			( arg ) =>
				arg === '--config' ||
				arg.startsWith( '--config=' ) ||
				arg.startsWith( '--runtime' ) ||
				arg.startsWith( '--auto-port' )
		)
	) {
		throw new Error(
			'Configuration, runtime, and ports are managed by this tool.'
		);
	}
	if ( command === 'prepare' ) {
		const options = cloning.parseStartOptions( args );
		if ( options.args.length ) {
			throw new Error(
				'prepare accepts only --name, --clone-from and --no-clone; it never starts wp-env.'
			);
		}
		const state = await environment.create( options );
		if (
			options.name &&
			state.name !== registry.nameSlug( options.name )
		) {
			throw new Error(
				'The saved environment name is fixed; prepare will not replace an existing assignment.'
			);
		}
		process.stdout.write(
			JSON.stringify(
				{
					id: state.id,
					project: state.project,
					worktree: state.worktree,
					environment_home: registry.directory( state.id ),
					config: registry.configPath( state ),
					port: state.port,
					testsPort: state.testsPort,
					urls: siteUrls( state ),
					initialized: state.initialized,
				},
				null,
				2
			) + '\n'
		);
		return;
	}
	if ( command === 'start' ) {
		return environment.start( args );
	}
	const state = environment.current();
	if ( ! state ) {
		throw new Error(
			'No environment for this worktree. Run make up first.'
		);
	}
	if ( command === 'destroy' || command === 'cleanup' ) {
		return environment.destroy( state );
	}
	if ( command === 'status' ) {
		return environment.list( [ state ] );
	}
	if ( command === 'retry' ) {
		return environment.retryInitialization( state );
	}
	if ( [ 'url-status', 'url-check', 'url-migrate' ].includes( command ) ) {
		const options = {};
		while ( args.length ) {
			const arg = args.shift();
			if ( arg === '--tests' || arg === '--apply' ) {
				options[ arg.slice( 2 ) ] = true;
			} else if (
				[ '--old-url', '--backup' ].includes( arg ) &&
				args.length
			) {
				options[ arg === '--old-url' ? 'oldUrl' : 'backup' ] =
					args.shift();
			} else {
				throw new Error(
					'Usage: url-status|url-check [--tests]; url-migrate --old-url URL [--tests] [--apply --backup /sensei-private/NAME.sql]'
				);
			}
		}
		if ( command === 'url-migrate' ) {
			if ( ! options.oldUrl ) {
				throw new Error(
					'url-migrate requires --old-url; defaults to a dry run. Apply requires --apply and --backup.'
				);
			}
			process.stdout.write(
				( await environment.migrateUrls( state, options ) ) + '\n'
			);
		} else {
			process.stdout.write(
				JSON.stringify(
					await environment[
						command === 'url-check' ? 'checkUrls' : 'urlStatus'
					]( state, options.tests ),
					null,
					2
				) + '\n'
			);
		}
		return;
	}

	if ( command === 'exec' && ! state.initialized ) {
		throw new Error(
			'Initialization is incomplete. Run make up or make env-retry.'
		);
	}
	if ( command === 'exec' ) {
		const executable = args.shift();
		if ( ! executable ) {
			throw new Error( 'exec requires a command.' );
		}
		return environment.run( executable, args, {
			env: {
				...environment.childEnvironment( state ),
				SENSEI_TEST_URL: siteUrls( state ).tests,
			},
			cwd: state.worktree,
		} );
	}
	if ( command === 'stop' ) {
		return registry.lock( state.id, () =>
			environment.wpEnv( state, [ 'stop' ] )
		);
	}
	// Development resets must use destroy/recreate so initialization cannot be skipped.
	if ( command === 'clean' || command === 'reset' ) {
		if ( args.length !== 1 || args[ 0 ] !== 'tests' ) {
			throw new Error(
				'Only test database resets are allowed here. Use make destroy to recreate development data.'
			);
		}
	}
	if ( ! [ 'run', 'logs', 'clean', 'reset' ].includes( command ) ) {
		throw new Error(
			'Commands: start, stop, status, list, destroy, prune, retry, exec, run, logs, clean tests.'
		);
	}
	if ( command !== 'logs' && ! state.initialized ) {
		throw new Error(
			'Initialization is incomplete. Run make up or make env-retry.'
		);
	}
	if (
		args.some(
			( arg ) => arg === '--config' || arg.startsWith( '--config=' )
		)
	) {
		throw new Error(
			'Custom wp-env config paths are managed by this tool.'
		);
	}
	await environment.wpEnv( state, [ command, ...args ] );
	if ( command === 'clean' || command === 'reset' ) {
		await environment.compose(
			state,
			[ 'exec', '-T', 'tests-cli', 'wp', 'plugin', 'activate', 'sensei' ],
			true
		);
	}
}
if ( require.main === module ) {
	main( process.argv.slice( 2 ) ).catch( ( error ) => {
		console.error( error.message );
		process.exitCode = 1;
	} );
}
module.exports = { main };
