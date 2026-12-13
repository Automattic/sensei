/**
 * External dependencies
 */
const http = require( 'node:http' );

function localOrigin( value, ci = Boolean( process.env.CI ) ) {
	const url = new URL( value );
	if (
		url.protocol !== 'http:' ||
		url.username ||
		url.password ||
		url.pathname !== '/' ||
		url.search ||
		url.hash ||
		! (
			url.hostname.endsWith( '.localhost' ) ||
			( ci && url.hostname === 'localhost' )
		)
	) {
		throw new Error(
			'Use the isolated local origin reported by env-status; plain localhost is reserved for CI.'
		);
	}
	return url.origin;
}

function urlStatus( expected, wordpress ) {
	const origin = localOrigin( expected );
	const mismatches = [];
	for ( const source of [ 'stored', 'effective' ] ) {
		for ( const option of [ 'home', 'siteurl' ] ) {
			if (
				wordpress[ source ]?.[ option ]?.replace( /\/$/, '' ) !== origin
			) {
				mismatches.push( `${ source }.${ option }` );
			}
		}
	}
	return {
		expected: origin,
		...wordpress,
		mismatches,
		migrationRequired: mismatches.length > 0,
	};
}

function assertUrls( expected, wordpress ) {
	const status = urlStatus( expected, wordpress );
	if ( status.migrationRequired ) {
		throw new Error(
			`WordPress URL mismatch (${ status.mismatches.join(
				', '
			) }). Preview an explicit URL migration and back up the selected database before applying it.`
		);
	}
	return status;
}

async function checkRedirects( expected ) {
	const origin = localOrigin( expected );
	let url = new URL( '/wp-login.php', origin );
	for ( let hop = 0; hop < 6; hop++ ) {
		const response = await new Promise( ( resolve, reject ) => {
			// Connect to loopback directly: .localhost browser resolution need not exist in host DNS.
			const request = http.get(
				{
					hostname: '127.0.0.1',
					port: url.port || 80,
					path: url.pathname + url.search,
					headers: { Host: url.host },
					timeout: 5000,
				},
				( result ) => {
					result.resume();
					resolve( {
						status: result.statusCode,
						location: result.headers.location,
					} );
				}
			);
			request.on( 'timeout', () =>
				request.destroy( new Error( 'Local origin check timed out.' ) )
			);
			request.on( 'error', reject );
		} );
		if (
			response.status >= 300 &&
			response.status < 400 &&
			response.location
		) {
			url = new URL( response.location, url );
			if ( url.origin !== origin || url.username || url.password ) {
				throw new Error(
					'The local login redirects to another origin. Resolve the WordPress URL mismatch before browser login.'
				);
			}
			continue;
		}
		if ( response.status !== 200 ) {
			throw new Error(
				`Local login returned HTTP ${ response.status }; resolve it before browser login.`
			);
		}
		return { origin, status: response.status };
	}
	throw new Error( 'Local login has too many redirects.' );
}

const wordpressUrls =
	'$keys = array("home", "siteurl"); $result = array("stored" => array(), "effective" => array()); global $wpdb; foreach ($keys as $key) { $result["stored"][$key] = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key)); $result["effective"][$key] = get_option($key); } echo wp_json_encode($result);';

function migrationPlan( status, options ) {
	if (
		! options.oldUrl ||
		! Object.values( status.stored ).includes( options.oldUrl ) ||
		new URL( options.oldUrl ).origin !== options.oldUrl
	) {
		throw new Error(
			'--old-url must exactly match a stored home or siteurl origin for the selected database.'
		);
	}
	const commands = [];
	if ( options.apply ) {
		const prefix = options.tests
			? '/sensei-tests-private/'
			: '/sensei-private/';
		if (
			! ( options.backup || '' ).startsWith( prefix ) ||
			! /^[a-zA-Z0-9_-]+\.sql$/.test(
				( options.backup || '' ).slice( prefix.length )
			)
		) {
			throw new Error(
				`--apply requires a new --backup ${ prefix }NAME.sql outside the web root.`
			);
		}
		commands.push(
			[
				'eval',
				`if (file_exists(${ JSON.stringify(
					options.backup
				) })) { WP_CLI::error("Backup already exists; choose a new path."); }`,
			],
			[ 'db', 'export', options.backup ]
		);
	}
	commands.push( [
		'search-replace',
		options.oldUrl,
		status.expected,
		'--all-tables-with-prefix',
		'--precise',
		'--skip-columns=guid',
		...( options.apply ? [] : [ '--dry-run' ] ),
	] );
	return commands;
}

module.exports = {
	localOrigin,
	urlStatus,
	assertUrls,
	checkRedirects,
	wordpressUrls,
	migrationPlan,
};
