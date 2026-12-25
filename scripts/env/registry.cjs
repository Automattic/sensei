const fs = require( 'node:fs' );
const path = require( 'node:path' );
const os = require( 'node:os' );
const crypto = require( 'node:crypto' );
const net = require( 'node:net' );
const { execFileSync } = require( 'node:child_process' );

function canonicalPath( input ) {
	let ancestor = path.resolve( input );
	const tail = [];
	while ( ! fs.existsSync( ancestor ) ) {
		tail.unshift( path.basename( ancestor ) );
		ancestor = path.dirname( ancestor );
	}
	return path.join( fs.realpathSync( ancestor ), ...tail );
}
function home() {
	const selected =
		process.env.SENSEI_ENV_HOME ||
		path.join( os.homedir(), '.local/share/sensei-dev' );
	if ( ! path.isAbsolute( selected ) ) {
		throw new Error( 'SENSEI_ENV_HOME must be absolute.' );
	}
	const resolved = canonicalPath( selected );
	const checkout = fs.realpathSync( path.resolve( __dirname, '../..' ) );
	if ( resolved === checkout || resolved.startsWith( checkout + path.sep ) ) {
		throw new Error(
			'Private environment storage must be outside the checkout.'
		);
	}
	return resolved;
}
const readJSON = ( file, fallback ) =>
	fs.existsSync( file )
		? JSON.parse( fs.readFileSync( file, 'utf8' ) )
		: fallback;
function writeJSON( file, value ) {
	fs.mkdirSync( path.dirname( file ), { recursive: true, mode: 0o700 } );
	const temporary = `${ file }.${ process.pid }.tmp`;
	fs.writeFileSync( temporary, JSON.stringify( value, null, 2 ) + '\n', {
		mode: 0o600,
	} );
	fs.renameSync( temporary, file );
}
function gitMetadata( worktree ) {
	const output = execFileSync(
		'git',
		[
			'rev-parse',
			'--path-format=absolute',
			'--git-dir',
			'--git-common-dir',
		],
		{ cwd: worktree, encoding: 'utf8' }
	)
		.trim()
		.split( '\n' );
	return {
		gitDir: canonicalPath( output[ 0 ] ),
		commonDir: canonicalPath( output[ 1 ] ),
	};
}
function createExclusive( file, content ) {
	fs.mkdirSync( path.dirname( file ), { recursive: true, mode: 0o700 } );
	const temporary = `${ file }.${ process.pid }.${ crypto
		.randomBytes( 8 )
		.toString( 'hex' ) }.tmp`;
	fs.writeFileSync( temporary, content, { flag: 'wx', mode: 0o600 } );
	try {
		// Linking publishes a complete file without replacing another process's identity.
		fs.linkSync( temporary, file );
		return true;
	} catch ( error ) {
		if ( error.code !== 'EEXIST' ) {
			throw error;
		}
		return false;
	} finally {
		fs.unlinkSync( temporary );
	}
}
function persistentId( file ) {
	if ( ! fs.existsSync( file ) ) {
		createExclusive( file, crypto.randomBytes( 16 ).toString( 'hex' ) );
	}
	const id = fs.readFileSync( file, 'utf8' ).trim();
	if ( ! /^[a-f0-9]{32}$/.test( id ) ) {
		throw new Error( `Invalid environment identity: ${ file }` );
	}
	return id;
}
function registryId() {
	return persistentId( path.join( home(), 'registry-id' ) );
}
function worktreeId( metadata ) {
	return persistentId( path.join( metadata.gitDir, 'sensei-worktree-id' ) );
}
function bindingPath( metadata, namespace ) {
	return path.join(
		metadata.gitDir,
		'sensei-environments',
		namespace + '.json'
	);
}
function ownership( worktree, metadata = gitMetadata( worktree ) ) {
	return {
		identityVersion: 2,
		registryId: registryId(),
		worktreeId: worktreeId( metadata ),
	};
}
function legacyIdentity( metadata, originalHome ) {
	return crypto
		.createHash( 'sha256' )
		.update( `${ originalHome }\0${ metadata.gitDir }` )
		.digest( 'hex' )
		.slice( 0, 16 );
}
function matchesCheckout( state, worktree, metadata ) {
	return (
		state.worktree === canonicalPath( worktree ) &&
		state.gitDir === metadata.gitDir &&
		state.commonDir === metadata.commonDir
	);
}
function identity( worktree, metadata = gitMetadata( worktree ) ) {
	const owner = ownership( worktree, metadata );
	const file = bindingPath( metadata, owner.registryId );
	const binding = readJSON( file );
	if ( binding ) {
		if (
			binding.worktreeId !== owner.worktreeId ||
			! /^(?:[a-f0-9]{16}|[a-f0-9]{32})$/.test( binding.id )
		) {
			throw new Error(
				'Environment binding does not match this worktree.'
			);
		}
		return binding.id;
	}
	const candidates = records().filter( ( state ) => {
		if ( state.identityVersion === 2 ) {
			return state.worktreeId === owner.worktreeId;
		}
		// Legacy records cannot follow a reused Git metadata pointer to a new checkout.
		if ( ! matchesCheckout( state, worktree, metadata ) ) {
			return false;
		}
		const born = fs.statSync( metadata.gitDir ).birthtimeMs;
		if (
			! state.createdAt ||
			! born ||
			! Number.isFinite( Date.parse( state.createdAt ) )
		) {
			throw new Error(
				`Legacy environment ${ state.id } requires explicit migrate.`
			);
		}
		return born <= Date.parse( state.createdAt );
	} );
	if ( candidates.length > 1 ) {
		throw new Error( 'Ambiguous environment ownership.' );
	}
	const state = candidates[ 0 ];
	// Older helpers only enumerate 16-character IDs; keep new records out of their parser.
	const id = state ? state.id : crypto.randomBytes( 16 ).toString( 'hex' );
	if (
		! createExclusive(
			file,
			JSON.stringify( { id, worktreeId: owner.worktreeId } )
		)
	) {
		return identity( worktree, metadata );
	}
	if ( state && state.identityVersion !== 2 ) {
		writeJSON( path.join( directory( id ), 'state.json' ), {
			...state,
			...owner,
		} );
	}
	return id;
}
function releaseBinding( state ) {
	if ( ! state.registryId || ! state.worktreeId ) {
		return;
	}
	const marker = path.join( state.gitDir, 'sensei-worktree-id' );
	if (
		! fs.existsSync( marker ) ||
		fs.readFileSync( marker, 'utf8' ).trim() !== state.worktreeId
	) {
		return;
	}
	const file = bindingPath( state, state.registryId );
	const binding = readJSON( file );
	if ( binding?.id === state.id ) {
		fs.unlinkSync( file );
	}
}
function migrate( originalHome = home() ) {
	if ( ! path.isAbsolute( originalHome ) ) {
		throw new Error( 'Original registry home must be absolute.' );
	}
	const states = records( originalHome );
	const namespace = registryId();
	const updates = states
		.filter( ( state ) => state.identityVersion !== 2 )
		.map( ( state ) => {
			let owner = {
				identityVersion: 2,
				registryId: namespace,
				worktreeId: null,
			};
			let binding;
			if ( fs.existsSync( path.join( state.worktree, '.git' ) ) ) {
				const metadata = gitMetadata( state.worktree );
				const born = fs.statSync( metadata.gitDir ).birthtimeMs;
				if (
					! matchesCheckout( state, state.worktree, metadata ) ||
					( state.createdAt && born > Date.parse( state.createdAt ) )
				) {
					throw new Error(
						`Changed checkout ownership: ${ state.id }`
					);
				}
				owner = ownership( state.worktree, metadata );
				binding = bindingPath( metadata, namespace );
				const previous = readJSON( binding );
				if (
					previous &&
					( previous.id !== state.id ||
						previous.worktreeId !== owner.worktreeId )
				) {
					throw new Error(
						`Changed environment binding: ${ state.id }`
					);
				}
			}
			return { state, owner, binding };
		} );
	for ( const { state, owner, binding } of updates ) {
		if ( binding ) {
			writeJSON( binding, {
				id: state.id,
				worktreeId: owner.worktreeId,
			} );
		}
		writeJSON( path.join( directory( state.id ), 'state.json' ), {
			...state,
			...owner,
		} );
	}
	return records();
}
function nameSlug( value ) {
	const slug = value
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, '-' )
		.replace( /^-+|-+$/g, '' )
		.slice( 0, 32 )
		.replace( /-+$/, '' );
	if ( ! slug )
		throw new Error( 'Environment names must contain letters or digits.' );
	return slug;
}
function environmentName( worktree, metadata, requested ) {
	if ( requested ) return nameSlug( requested );
	if ( metadata.gitDir === metadata.commonDir ) return 'primary';
	const branch = execFileSync( 'git', [ 'branch', '--show-current' ], {
		cwd: worktree,
		encoding: 'utf8',
	} ).trim();
	let folder = path.basename( worktree );
	if ( /^(sensei|sensei-lms)$/i.test( folder ) )
		folder = path.basename( path.dirname( worktree ) );
	if ( /^[a-f0-9]{4,}$/i.test( folder ) ) folder = 'worktree';
	const label = branch || folder;
	return /[a-z0-9]/i.test( label ) ? nameSlug( label ) : 'worktree';
}
const directory = ( id ) => path.join( home(), 'environments', id );
const projectName = ( id, name ) => `sensei-dev-${ name }-${ id }`;
const configPath = ( state ) =>
	state.name
		? path.join(
				directory( state.id ),
				'config',
				state.name,
				'.wp-env.json'
		  )
		: path.join( directory( state.id ), '.wp-env.json' );
function readRegistryId() {
	const file = path.join( home(), 'registry-id' );
	return fs.existsSync( file )
		? fs.readFileSync( file, 'utf8' ).trim()
		: null;
}
function records( originalHome = home() ) {
	const root = path.join( home(), 'environments' );
	return fs.existsSync( root )
		? fs
				.readdirSync( root )
				.filter( ( id ) =>
					/^(?:[a-f0-9]{16}|[a-f0-9]{32})$/.test( id )
				)
				.map( ( id ) => {
					const state = readJSON(
						path.join( root, id, 'state.json' ),
						null
					);
					if (
						! state ||
						state.id !== id ||
						( state.identityVersion === 2
							? ! /^[a-f0-9]{32}$/.test(
									state.registryId || ''
							  ) ||
							  state.registryId !== readRegistryId() ||
							  ( state.worktreeId !== null &&
									! /^[a-f0-9]{32}$/.test(
										state.worktreeId || ''
									) )
							: state.identityVersion !== undefined ||
							  legacyIdentity( state, originalHome ) !== id ) ||
						! path.isAbsolute( state.gitDir || '' ) ||
						( state.name !== undefined &&
							( typeof state.name !== 'string' ||
								! /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(
									state.name
								) ||
								state.name.length > 32 ) ) ||
						( state.primary !== undefined &&
							state.primary !== true ) ||
						( state.primary && state.gitDir !== state.commonDir ) ||
						state.project !==
							( state.primary
								? 'sensei-lms'
								: state.name
								? projectName( id, state.name )
								: `sensei-dev-${ id }` )
					) {
						throw new Error( `Invalid ownership record: ${ id }` );
					}
					if ( state.gitDir !== state.commonDir ) {
						const pointer = path.join( state.gitDir, 'gitdir' );
						if (
							fs.existsSync( pointer ) &&
							state.identityVersion === 2 &&
							state.worktreeId &&
							fs.existsSync(
								path.join( state.gitDir, 'sensei-worktree-id' )
							) &&
							fs
								.readFileSync(
									path.join(
										state.gitDir,
										'sensei-worktree-id'
									),
									'utf8'
								)
								.trim() === state.worktreeId
						) {
							state.worktree = canonicalPath(
								path.dirname(
									fs.readFileSync( pointer, 'utf8' ).trim()
								)
							);
						}
					}
					return state;
				} )
		: [];
}
async function lock( name, callback ) {
	fs.mkdirSync( home(), { recursive: true, mode: 0o700 } );
	const file = path.join( home(), `${ name }.lock` );
	const deadline = Date.now() + 30000;
	while ( true ) {
		try {
			fs.writeFileSync( file, String( process.pid ), {
				flag: 'wx',
				mode: 0o600,
			} );
			break;
		} catch ( error ) {
			if ( error.code !== 'EEXIST' ) {
				throw error;
			}
			if ( Date.now() >= deadline ) {
				throw new Error(
					`Another operation holds ${ file }. If interrupted, verify its PID before removing the lock.`
				);
			}
			await new Promise( ( resolve ) => setTimeout( resolve, 100 ) );
		}
	}
	try {
		return await callback();
	} finally {
		fs.unlinkSync( file );
	}
}
function portAvailable( port ) {
	return new Promise( ( resolve ) => {
		const server = net.createServer();
		server.once( 'error', () => resolve( false ) );
		server.listen( { port, host: '::', ipv6Only: false }, () =>
			server.close( () => resolve( true ) )
		);
	} );
}
async function allocatePorts() {
	const used = new Set(
		records().flatMap( ( state ) => [ state.port, state.testsPort ] )
	);
	const ports = [];
	for (
		let port = process.env.CI ? 8888 : 9000;
		port < 65000 && ports.length < 2;
		port++
	) {
		if ( ! used.has( port ) && ( await portAvailable( port ) ) ) {
			ports.push( port );
		}
	}
	if ( ports.length !== 2 ) {
		throw new Error( 'Could not allocate two available ports.' );
	}
	return { port: ports[ 0 ], testsPort: ports[ 1 ] };
}
function orphaned( state ) {
	if ( state.gitDir && fs.existsSync( state.commonDir ) ) {
		if ( ! fs.existsSync( state.gitDir ) ) {
			return true;
		}
		if ( state.identityVersion === 2 && state.worktreeId ) {
			const file = path.join( state.gitDir, 'sensei-worktree-id' );
			return (
				fs.existsSync( file ) &&
				fs.readFileSync( file, 'utf8' ).trim() !== state.worktreeId
			);
		}
		const pointer = path.join( state.gitDir, 'gitdir' );
		return (
			fs.existsSync( pointer ) &&
			canonicalPath(
				path.dirname( fs.readFileSync( pointer, 'utf8' ).trim() )
			) !== state.worktree
		);
	}
	if ( fs.existsSync( state.worktree ) ) {
		return false;
	}
	// Missing directories can still be registered worktrees on unavailable disks.
	if ( ! fs.existsSync( state.commonDir ) ) {
		return false;
	}
	const listing = execFileSync(
		'git',
		[
			`--git-dir=${ state.commonDir }`,
			'worktree',
			'list',
			'--porcelain',
			'-z',
		],
		{ encoding: 'utf8' }
	);
	return ! listing.split( '\0' ).includes( `worktree ${ state.worktree }` );
}
module.exports = {
	canonicalPath,
	gitMetadata,
	home,
	readJSON,
	writeJSON,
	identity,
	ownership,
	migrate,
	releaseBinding,
	nameSlug,
	environmentName,
	projectName,
	configPath,
	directory,
	records,
	lock,
	portAvailable,
	allocatePorts,
	orphaned,
};
