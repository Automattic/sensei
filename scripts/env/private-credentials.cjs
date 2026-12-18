/**
 * External dependencies
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const crypto = require( 'node:crypto' );
const { execFileSync } = require( 'node:child_process' );

function write( file, value, exclusive = false ) {
	const directory = path.dirname( file );
	fs.mkdirSync( directory, { recursive: true, mode: 0o700 } );
	if ( fs.lstatSync( directory ).isSymbolicLink() ) {
		throw new Error( 'Refusing symlinked credential storage.' );
	}
	fs.chmodSync( directory, 0o700 );
	const temporary = `${ file }.${ crypto
		.randomBytes( 12 )
		.toString( 'hex' ) }.tmp`;
	const fd = fs.openSync( temporary, 'wx', 0o600 );
	try {
		fs.writeFileSync( fd, JSON.stringify( value ) + '\n' );
		fs.fsyncSync( fd );
	} finally {
		fs.closeSync( fd );
	}
	try {
		if ( exclusive ) {
			fs.linkSync( temporary, file );
		} else {
			fs.renameSync( temporary, file );
		}
	} catch ( error ) {
		if ( ! exclusive || error.code !== 'EEXIST' ) {
			throw error;
		}
	} finally {
		if ( fs.existsSync( temporary ) ) {
			fs.unlinkSync( temporary );
		}
	}
	const directoryFd = fs.openSync( directory, 'r' );
	try {
		fs.fsyncSync( directoryFd );
	} finally {
		fs.closeSync( directoryFd );
	}
}
function saveBrowserState( file, state ) {
	write( file, state );
	return state;
}
function load( directory, identity, username = 'admin', create = false ) {
	const file = path.join( directory, 'credentials.json' );
	if ( create ) {
		write(
			file,
			{
				schema: 1,
				identity,
				username,
				password: crypto.randomBytes( 32 ).toString( 'hex' ),
				ready: false,
			},
			true
		);
	}
	const stat = fs.lstatSync( file );
	if (
		! stat.isFile() ||
		stat.isSymbolicLink() ||
		stat.mode % 0o100 ||
		stat.uid !== process.getuid()
	) {
		throw new Error(
			'Credential file must be a private, owned regular file.'
		);
	}
	const value = JSON.parse( fs.readFileSync( file, 'utf8' ) );
	if (
		value.schema !== 1 ||
		value.identity !== identity ||
		value.username !== username ||
		! /^[a-f0-9]{64}$/.test( value.password ) ||
		typeof value.ready !== 'boolean'
	) {
		throw new Error( 'Credentials do not match this environment/account.' );
	}
	return { ...value, file };
}
function passwordFor( record, username ) {
	return username === record.username
		? record.password
		: crypto
				.createHmac( 'sha256', record.password )
				.update( username )
				.digest( 'hex' );
}
function info( record ) {
	return {
		username: record.username,
		file: record.file,
		ready: record.ready,
	};
}
function verifyMount( container, checkout ) {
	const mounts = JSON.parse(
		execFileSync(
			'docker',
			[ 'inspect', '--format', '{{json .Mounts}}', container ],
			{ encoding: 'utf8' }
		)
	);
	const actual = fs.realpathSync( checkout );
	if (
		! mounts.some(
			( mount ) =>
				mount.Type === 'bind' &&
				mount.Destination.startsWith(
					'/var/www/html/wp-content/plugins/'
				) &&
				( mount.Source === actual ||
					( process.platform === 'darwin' &&
						mount.Source === '/host_mnt' + actual ) )
		)
	) {
		throw new Error(
			'Container does not mount the selected checkout; credentials were not changed.'
		);
	}
}
function containerFor( project, service, checkout ) {
	const ids = execFileSync(
		'docker',
		[
			'ps',
			'--filter',
			`label=com.docker.compose.project=${ project }`,
			'--filter',
			`label=com.docker.compose.service=${ service }`,
			'--format',
			'{{.ID}}',
		],
		{ encoding: 'utf8' }
	)
		.trim()
		.split( '\n' )
		.filter( Boolean );
	if ( ids.length !== 1 ) {
		throw new Error(
			'Expected one running CLI container; no environment was started.'
		);
	}
	verifyMount( ids[ 0 ], checkout );
	return ids[ 0 ];
}
const updatePassword = `
$c = json_decode(stream_get_contents(STDIN), true);
if (!is_array($c) || !preg_match('/^[a-f0-9]{64}$/', $c['password'] ?? '')) WP_CLI::error('Invalid private credential input.');
$u = get_user_by('login', $c['username']);
if (!$u) WP_CLI::error('Requested local account does not exist.');
$bootstrap = get_user_meta($u->ID, '_sensei_env_bootstrap_password', true);
$pending = is_string($bootstrap) && $bootstrap !== '' && hash_equals($bootstrap, $u->user_pass);
if (wp_check_password($c['password'], $u->user_pass, $u->ID)) { delete_user_meta($u->ID, '_sensei_env_bootstrap_password'); echo 'credential-ready'; return; }
if (empty($c['fixture']) && !$pending && !wp_check_password('password', $u->user_pass, $u->ID) && !wp_check_password('wordpress', $u->user_pass, $u->ID)) { delete_user_meta($u->ID, '_sensei_env_bootstrap_password'); echo 'credential-custom'; return; }
wp_set_password($c['password'], $u->ID);
$updated = get_user_by('id', $u->ID);
if (!$updated || !wp_check_password($c['password'], $updated->user_pass, $updated->ID)) WP_CLI::error('Local password update could not be verified.');
delete_user_meta($u->ID, '_sensei_env_bootstrap_password');
echo 'credential-ready';
`;
function apply(
	record,
	container,
	username = record.username,
	fixture = false
) {
	let result;
	try {
		result = execFileSync(
			'docker',
			[
				'exec',
				'-i',
				container,
				'wp',
				'--allow-root',
				'--skip-plugins',
				'--skip-themes',
				'eval',
				updatePassword,
			],
			{
				input: JSON.stringify( {
					username,
					password: passwordFor( record, username ),
					fixture,
				} ),
				encoding: 'utf8',
				timeout: 120000,
				stdio: [ 'pipe', 'pipe', 'pipe' ],
			}
		);
	} catch {
		throw new Error(
			'Local credential update failed; no credentials were logged.'
		);
	}
	const ready = result.trim().endsWith( 'credential-ready' );
	if ( ! ready && ! result.trim().endsWith( 'credential-custom' ) ) {
		throw new Error( 'Unrecognized credential update result.' );
	}
	if ( username === record.username ) {
		const { file, ...value } = record;
		value.ready = ready;
		write( file, value );
		record.ready = ready;
	}
	return ready;
}
module.exports = {
	load,
	passwordFor,
	info,
	containerFor,
	verifyMount,
	apply,
	saveBrowserState,
};
