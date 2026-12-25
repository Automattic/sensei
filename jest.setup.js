/* global beforeAll, afterAll */

/**
 * External dependencies
 */
import nock from 'nock';
import 'whatwg-fetch';
import { TextDecoder, TextEncoder } from 'util';

import '@testing-library/jest-dom';

if ( ! global.TextDecoder ) {
	global.TextDecoder = TextDecoder;
}
if ( ! global.TextEncoder ) {
	global.TextEncoder = TextEncoder;
}

beforeAll( () => {
	if ( ! nock.isActive() ) {
		nock.activate();
	}
	nock.cleanAll();
} );

afterAll( () => nock.restore() );
