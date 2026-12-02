/**
 * External dependencies
 */
const { TestEnvironment } = require( 'jest-environment-jsdom' );

class SenseiJSDOMEnvironment extends TestEnvironment {
	async setup() {
		await super.setup();

		// Nock uses Node's Fetch API, including its matching AbortSignal class.
		for ( const name of [
			'AbortController',
			'AbortSignal',
			'fetch',
			'Request',
			'Response',
			'Headers',
			'ReadableStream',
			'TransformStream',
			'TextEncoder',
			'TextDecoder',
		] ) {
			this.global[ name ] = globalThis[ name ];
		}
	}
}

module.exports = SenseiJSDOMEnvironment;
