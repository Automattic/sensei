const { siteUrls } = require( './site-urls.cjs' );
const { current } = require( './environment.cjs' );
const state = current();
if ( ! state && ! process.env.CI ) {
	throw new Error( 'No environment for this worktree. Run make up first.' );
}
module.exports = {
	testURL: process.env.SENSEI_TEST_URL || siteUrls( state ).tests,
};
