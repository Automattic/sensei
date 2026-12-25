/**
 * Internal dependencies
 */
import { removeRichTextAttributes } from './remove-rich-text-attributes';

describe( 'removeRichTextAttributes', () => {
	it.each( [
		[
			'<img src="x" data-disable-rich-text-onerror="alert(1)">',
			'<img src="x">',
		],
		[
			'<span data-rich-text-comment="--&gt;&lt;img src=x onerror=alert(1)&gt;">a</span>',
			'<span>a</span>',
		],
		[
			'<a href="https://example.com/data-rich-text-guide">data-rich-text-guide</a>',
			'<a href="https://example.com/data-rich-text-guide">data-rich-text-guide</a>',
		],
	] )( 'removes only the internal attributes in %s', ( html, expected ) => {
		expect( removeRichTextAttributes( html ) ).toBe( expected );
	} );
} );
