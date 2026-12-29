<?php
/**
 * Prevent wp-env's shared password from being saved during installation.
 *
 * @package sensei
 */

// PHPUnit owns its fixture accounts independently of local browser credentials.
if ( defined( 'WP_TESTS_DOMAIN' ) ) {
	return;
}

// Imported fixture databases can contain defaults before the host finishes setup.
add_filter(
	'wp_authenticate_user',
	static function ( $user, $password ) {
		if ( ! is_wp_error( $user ) && in_array( 'administrator', $user->roles, true ) && in_array( $password, array( 'password', 'wordpress' ), true ) ) {
			return new WP_Error( 'sensei_private_password_required', 'Apply private local admin credentials before signing in.' );
		}
		return $user;
	},
	10,
	2
);

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

( static function (): void {
	$pending = array();
	add_filter(
		'wp_pre_insert_user_data',
		static function ( $data, $update ) use ( &$pending ) {
			if ( ! $update && wp_installing() && 'admin' === $data['user_login'] ) {
				// An interrupted install stays inaccessible until private credentials are applied.
				$data['user_pass'] = wp_hash_password( bin2hex( random_bytes( 32 ) ) );
				$pending['admin']  = $data['user_pass'];
			}
			return $data;
		},
		10,
		2
	);
	add_action(
		'user_register',
		static function ( $user_id ) use ( &$pending ): void {
			$user = get_user_by( 'id', $user_id );
			if ( isset( $pending[ $user->user_login ] ) && hash_equals( $pending[ $user->user_login ], $user->user_pass ) ) {
				// Retain the hash so recovery cannot overwrite a later custom password.
				update_user_meta( $user_id, '_sensei_env_bootstrap_password', $user->user_pass );
				unset( $pending[ $user->user_login ] );
			}
		}
	);
} )();
