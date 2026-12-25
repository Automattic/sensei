/**
 * External dependencies
 */
const path = require( 'node:path' );
/**
 * Internal dependencies
 */
const registry = require( './registry.cjs' );
const privateCredentials = require( './private-credentials.cjs' );

function record( state, tests = false, create = false ) {
	const site = tests ? 'tests' : 'development';
	return privateCredentials.load(
		path.join( registry.directory( state.id ), 'credentials', site ),
		`${ state.id }:${ site }`,
		'admin',
		create
	);
}
function ensure( state, tests = false ) {
	const value = record( state, tests, true );
	const container = privateCredentials.containerFor(
		state.project,
		tests ? 'tests-cli' : 'cli',
		state.worktree
	);
	privateCredentials.apply( value, container );
	return privateCredentials.info( value );
}
function testPassword( username ) {
	const state = require( './environment.cjs' ).current();
	if ( ! state ) {
		throw new Error( 'Run make up before loading test credentials.' );
	}
	return privateCredentials.passwordFor(
		record( state, true, true ),
		username
	);
}
function setTestPassword( username ) {
	const state = require( './environment.cjs' ).current();
	const container = privateCredentials.containerFor(
		state.project,
		'tests-cli',
		state.worktree
	);
	return privateCredentials.apply(
		record( state, true, true ),
		container,
		username,
		true
	);
}
module.exports = { record, ensure, testPassword, setTestPassword };
