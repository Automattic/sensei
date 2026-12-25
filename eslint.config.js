/**
 * External dependencies
 */
const globals = require( 'globals' );
const jestPlugin = require( 'eslint-plugin-jest' );

/**
 * WordPress dependencies
 */
const wpPlugin = require( '@wordpress/eslint-plugin' );

module.exports = [
	// WordPress wraps import and React plugins for ESLint 10 compatibility.
	// Configure their rules without registering separate plugin copies.
	...wpPlugin.configs.recommended,
	{
		...jestPlugin.configs[ 'flat/recommended' ],
		files: [
			'**/@(test|__tests__)/**/*.{js,jsx,ts,tsx,mjs,cjs}',
			'**/*.@(test|spec).{js,jsx,ts,tsx,mjs,cjs}',
		],
	},
	{
		ignores: [ 'assets/dist/**', 'assets/vendor/**', 'assets/chosen/**' ],
	},
	{
		languageOptions: {
			globals: {
				...globals.browser,
				...globals.jquery,
				wp: 'readonly',
				ajaxurl: 'readonly',
				ajax_object: 'readonly',
				sensei_log_event: 'readonly',
				sensei_event_logging: 'readonly',
			},
		},
		settings: {
			'import/resolver': {
				typescript: true,
			},
		},
		rules: {
			'import/no-unresolved': 'off',
			'@wordpress/dependency-group': 'warn',
			'@wordpress/i18n-translator-comments': 'warn',
			'@wordpress/i18n-text-domain': [
				'error',
				{
					allowedTextDomain: 'sensei-lms',
				},
			],
			'import/no-extraneous-dependencies': [
				'error',
				{
					devDependencies: [
						'**/*.test.js',
						'.prettierrc.js',
						'scripts/**/*.js',
						'tests/**/*.js',
						'webpack.config.js',
						'postcss.config.js',
						'jest.setup.js',
						'jest.config.js',
						'**/eslint.config.js',
					],
					peerDependencies: false,
					optionalDependencies: false,
					bundledDependencies: false,
					packageDir: __dirname,
				},
			],
			'jsdoc/check-line-alignment': [
				'error',
				'always',
				{
					tags: [ 'param', 'arg', 'argument', 'property', 'prop' ],
					preserveMainDescriptionPostDelimiter: true,
				},
			],
			'jsdoc/no-undefined-types': [
				'error',
				{ definedTypes: [ 'JSX' ] },
			],
			'jsdoc/check-tag-names': [ 'error', { definedTags: [ 'hook' ] } ],
			'jsdoc/require-yields': 'off',
			'jsdoc/tag-lines': 'off',
			'react-hooks/exhaustive-deps': 'warn',
		},
	},
	{
		files: [ 'assets/js/**' ],
		rules: {
			camelcase: [
				'error',
				{
					properties: 'never',
					allow: [
						'ajax_object',
						'sensei_log_event',
						'sensei_event_logging',
					],
				},
			],
		},
	},
];
