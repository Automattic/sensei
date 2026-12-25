/**
 * External dependencies
 */
import type { Locator, Page } from '@playwright/test';

export default class QueryLoop {
	choosePatternButton: Locator;
	choosePatternModal: Locator;

	constructor(
		private base: Locator,
		page: Page
	) {
		this.choosePatternButton = this.base.locator(
			'button:has-text("Choose")'
		);
		this.choosePatternModal = page.getByRole( 'dialog' );
	}

	async isPatternActive( patternName: string ): Promise< boolean > {
		return (
			await this.choosePatternModal
				.locator( `[aria-label="${ patternName }"]` )
				.getAttribute( 'class' )
		)?.includes( 'active-slide' );
	}

	async choosePattern( patternName: string ): Promise< void > {
		await this.choosePatternButton.click();

		await this.choosePatternModal
			.getByRole( 'option', { name: patternName, exact: true } )
			.click();
	}
}
