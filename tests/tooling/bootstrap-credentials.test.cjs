/**
 * External dependencies
 */
const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const crypto = require( 'node:crypto' );
const { execFileSync } = require( 'node:child_process' );

// The scratch database shares an existing CLI container without touching its site.
test(
	'interrupted installation never leaves a shared admin password',
	{
		skip: ! process.env.SENSEI_CREDENTIAL_TEST_CONTAINER,
	},
	() => {
		/* Arrange. */
		const container = process.env.SENSEI_CREDENTIAL_TEST_CONTAINER;
		const id = crypto.randomBytes( 8 ).toString( 'hex' );
		const directory = `/tmp/sensei-credential-${ id }`;
		const database = `sensei_credential_${ id }`;
		const docker = ( args, input ) =>
			execFileSync( 'docker', [ 'exec', '-i', container, ...args ], {
				input,
				encoding: 'utf8',
				stdio: [ 'pipe', 'pipe', 'pipe' ],
			} );
		const wp = ( ...args ) =>
			docker( [
				'wp',
				'--allow-root',
				`--path=${ directory }`,
				'--skip-plugins',
				'--skip-themes',
				...args,
			] );
		const bootstrap = path.resolve(
			__dirname,
			'../../scripts/env/private-admin.php'
		);
		docker( [ 'mkdir', '-p', `${ directory }/wp-content/mu-plugins` ] );
		const config = `<?php
 define('DB_NAME', '${ database }');
 define('DB_USER', getenv('WORDPRESS_DB_USER') ?: 'root');
 define('DB_PASSWORD', getenv('WORDPRESS_DB_PASSWORD') ?: 'password');
 define('DB_HOST', getenv('WORDPRESS_DB_HOST') ?: 'mysql');
 define('DB_CHARSET', 'utf8');
 define('DB_COLLATE', '');
 define('WP_ENVIRONMENT_TYPE', 'development');
 define('ABSPATH', '${ directory }/');
 $table_prefix = 'wp_';
 require_once ABSPATH . 'wp-settings.php';
`;
		docker( [ 'sh', '-c', `cat > ${ directory }/wp-config.php` ], config );
		for ( const entry of [
			'wp-admin',
			'wp-includes',
			'wp-load.php',
			'wp-settings.php',
			'index.php',
		] ) {
			docker( [
				'ln',
				'-s',
				`/var/www/html/${ entry }`,
				`${ directory }/${ entry }`,
			] );
		}
		if ( fs.existsSync( bootstrap ) ) {
			docker(
				[
					'sh',
					'-c',
					`cat > ${ directory }/wp-content/mu-plugins/sensei-private-admin.php`,
				],
				fs.readFileSync( bootstrap )
			);
		}
		try {
			wp( 'db', 'create' );

			/* Act. */
			wp(
				'core',
				'install',
				'--url=http://credential-fixture.invalid',
				'--title=Credential fixture',
				'--admin_user=admin',
				'--admin_password=password',
				'--admin_email=admin@example.invalid',
				'--skip-email'
			);
			const result = JSON.parse(
				wp(
					'eval',
					`$u=get_user_by('login','admin'); echo json_encode(['defaultAccepted'=>wp_check_password('password',$u->user_pass,$u->ID),'pending'=>get_user_meta($u->ID,'_sensei_env_bootstrap_password',true)===$u->user_pass,'administrator'=>in_array('administrator',$u->roles,true)]);`
				)
			);

			const imported = wp(
				'eval',
				`wp_set_password('wordpress',get_user_by('login','admin')->ID); $result=wp_authenticate('admin','wordpress'); echo is_wp_error($result) ? $result->get_error_code() : 'authenticated';`
			);

			/* Assert. */
			assert.deepEqual( result, {
				defaultAccepted: false,
				pending: true,
				administrator: true,
			} );
			assert.equal( imported, 'sensei_private_password_required' );
		} finally {
			try {
				wp( 'db', 'drop', '--yes' );
			} finally {
				docker( [ 'rm', '-rf', directory ] );
			}
		}
	}
);
