import { Browser } from '@playwright/test';
import { User } from './api';
import { saveBrowserState } from '../../../scripts/env/private-credentials.cjs';
import { login, getContextByRole } from './context';
import { TEST_URL } from './environment';

export type UserPreference = {
	path: string;
	key: string;
	initialState: {
		cookies: {
			name: string;
			value: string;
			domain: string;
			path: string;
			expires: number;
			httpOnly: boolean;
			secure: boolean;
			sameSite: 'Strict' | 'Lax' | 'None';
		}[];
		origins: {
			origin: string;
			localStorage: {
				name: string;
				value: string;
			}[];
		}[];
	};
};

export const createUserPreference = async ( browser: Browser, user: User ): Promise< UserPreference > => {
	const page = await browser.newPage();
	const userPage = await login( page, user );
	const path = getContextByRole( user.username );
	const initialState = saveBrowserState( path, await userPage.request.storageState() );

	return {
		path,
		key: `WP_PREFERENCES_USER_${ user.id }`,
		initialState,
	};
};

export const setDefaultPreferences = async ( userPreference: UserPreference ): Promise< void > => {
	const skipValues = {
		'core/edit-post': { welcomeGuide: false },
		'core/edit-page': { welcomeGuide: false },
		'core/edit-site': { welcomeGuide: false },
	};

	const updated = {
		...userPreference.initialState,
		origins: [
			{
				origin: TEST_URL,
				localStorage: [
					{
						name: userPreference.key,
						value: JSON.stringify( skipValues ),
					},
				],
			},
		],
	};

	saveBrowserState( userPreference.path, updated );
};
