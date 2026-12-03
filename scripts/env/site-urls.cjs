function isolatedUrls( state ) {
	const developmentHost = process.env.CI
		? 'localhost'
		: `sensei-${ state.id }.localhost`;
	const testsHost = process.env.CI
		? 'localhost'
		: `sensei-tests-${ state.id }.localhost`;
	return {
		development: `http://${ developmentHost }:${ state.port }`,
		tests: `http://${ testsHost }:${ state.testsPort }`,
	};
}
function siteUrls( state ) {
	return state
		? isolatedUrls( state )
		: {
				development: 'http://localhost:8888',
				tests: 'http://localhost:8889',
		  };
}
function wordpressConfig( url ) {
	return {
		WP_HOME: url,
		WP_SITEURL: url,
		WP_TESTS_DOMAIN: new URL( url ).host,
	};
}
module.exports = { isolatedUrls, siteUrls, wordpressConfig };
