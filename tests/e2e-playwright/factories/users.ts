import { User } from '@e2e/helpers/api';
import { testPassword } from '../../../scripts/env/credentials.cjs';

export const SYSTEM_ADMIN: User = {
	username: 'admin',
	password: testPassword( 'admin' ),
};

export const API: User = {
	username: 'api',
	email: 'api@api.com',
	password: testPassword( 'api' ),
	roles: [ 'administrator' ],
};

export const ADMIN: User = {
	username: 'lms-administrator',
	email: 'lms@lms.com',
	password: testPassword( 'lms-administrator' ),
	roles: [ 'administrator' ],
};

export const TEACHER: User = {
	username: 'teacher',
	email: 'teacher@teacher.com',
	password: testPassword( 'teacher' ),
	roles: [ 'teacher' ],
};

export const STUDENT: User = {
	username: 'student',
	email: 'student@student.com',
	password: testPassword( 'student' ),
};

export const EDITOR: User = {
	username: 'editor',
	email: 'editor@student.com',
	password: testPassword( 'editor' ),
	roles: [ 'editor' ],
};

export const GLOBAL_USERS: User[] = [ ADMIN, TEACHER, STUDENT, EDITOR, API ];
