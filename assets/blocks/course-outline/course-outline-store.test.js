/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { createBlock, registerBlockType } from '@wordpress/blocks';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { createReduxStore, dispatch, register, select } from '@wordpress/data';

/**
 * Internal dependencies
 */
import { COURSE_STORE } from './course-outline-store';
import { blockNames, extractStructure } from './data';
import {
	registerTestLessonBlock,
	registerTestModuleBlock,
} from './test-helpers';

jest.mock( '@wordpress/api-fetch' );
// The shared mock returns the same ID every time, but blocks need different ones.
jest.mock( 'uuid', () => {
	let count = 0;
	return { v4: () => `block-${ ++count }` };
} );

registerBlockType( 'sensei-lms/course-outline', {
	title: 'Course Outline Test',
	category: 'layout',
} );
registerTestLessonBlock();
registerTestModuleBlock();
register(
	createReduxStore( 'core/editor', {
		reducer: ( state = {} ) => state,
		selectors: { getCurrentPostId: () => 1 },
	} )
);

describe( 'Course outline store', () => {
	const { replaceInnerBlocks, resetBlocks, updateBlockAttributes } =
		dispatch( blockEditorStore );

	const lesson = ( attributes ) =>
		createBlock( blockNames.lesson, attributes );
	const module = ( attributes, lessons = [] ) =>
		createBlock( blockNames.module, attributes, lessons );

	const setOutline = ( blocks ) => {
		const outline = createBlock( 'sensei-lms/course-outline', {}, blocks );
		resetBlocks( [ outline ] );
		return outline.clientId;
	};

	const getOutline = () =>
		extractStructure(
			select( blockEditorStore ).getBlocks()[ 0 ].innerBlocks
		).map( ( { id, title, lessons } ) => ( {
			id,
			title,
			...( lessons && {
				lessons: lessons.map( ( item ) => ( {
					id: item.id,
					title: item.title,
				} ) ),
			} ),
		} ) );

	const saveWhile = async ( edit, response ) => {
		let respond;
		apiFetch.mockReturnValueOnce(
			new Promise( ( resolve ) => {
				respond = resolve;
			} )
		);
		const saved = dispatch( COURSE_STORE ).startPostSave();
		await Promise.resolve();
		edit();
		respond( response );
		await saved;
	};

	beforeEach( () => {
		apiFetch.mockReset();
	} );

	it( 'Keeps a lesson title edited during the save and sends it on the next one', async () => {
		const second = lesson( { id: 2, title: 'B' } );
		setOutline( [ lesson( { id: 1, title: 'A' } ), second ] );
		const response = [
			{ type: 'lesson', id: 1, title: 'A' },
			{ type: 'lesson', id: 2, title: 'B' },
		];

		await saveWhile(
			() =>
				updateBlockAttributes( second.clientId, { title: 'B typed' } ),
			response
		);
		await saveWhile( () => {}, response );

		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
		expect( apiFetch.mock.calls[ 1 ][ 0 ].data.structure ).toMatchObject( [
			{ id: 1, title: 'A' },
			{ id: 2, title: 'B typed' },
		] );
	} );

	it( 'Adds the server IDs to new lessons edited during the save', async () => {
		const first = lesson( { title: 'A' } );
		const second = lesson( { title: 'B' } );
		setOutline( [ first, lesson(), second ] );

		await saveWhile(
			() =>
				updateBlockAttributes( second.clientId, { title: 'B typed' } ),
			[
				{ type: 'lesson', id: 11, title: 'A' },
				{ type: 'lesson', id: 12, title: 'B' },
			]
		);

		expect( getOutline() ).toEqual( [
			{ id: 11, title: 'A' },
			{ id: 12, title: 'B typed' },
		] );
	} );

	it( 'Keeps lessons added and removed during the save', async () => {
		const kept = lesson( { id: 1, title: 'A' } );
		const outlineId = setOutline( [
			kept,
			lesson( { id: 2, title: 'B' } ),
		] );

		await saveWhile(
			() =>
				replaceInnerBlocks( outlineId, [
					kept,
					lesson( { title: 'C' } ),
				] ),
			[
				{ type: 'lesson', id: 1, title: 'A' },
				{ type: 'lesson', id: 2, title: 'B' },
			]
		);

		expect( getOutline() ).toEqual( [
			{ id: 1, title: 'A' },
			{ id: undefined, title: 'C' },
		] );
	} );

	it( 'Updates the ID of a renamed module whose lesson is edited during the save', async () => {
		const child = lesson( { id: 1, title: 'A' } );
		setOutline( [ module( { id: 5, title: 'Renamed' }, [ child ] ) ] );

		await saveWhile(
			() => updateBlockAttributes( child.clientId, { title: 'A typed' } ),
			[
				{
					type: 'module',
					id: 6,
					title: 'Renamed',
					lessons: [ { type: 'lesson', id: 1, title: 'A' } ],
				},
			]
		);

		expect( getOutline() ).toEqual( [
			{
				id: 6,
				title: 'Renamed',
				lessons: [ { id: 1, title: 'A typed' } ],
			},
		] );
	} );

	it( 'Keeps a module title edited during the save', async () => {
		const edited = module( { id: 5, title: 'M' } );
		setOutline( [ edited ] );

		await saveWhile(
			() =>
				updateBlockAttributes( edited.clientId, { title: 'M typed' } ),
			[ { type: 'module', id: 5, title: 'M', lessons: [] } ]
		);

		expect( getOutline() ).toEqual( [
			{ id: 5, title: 'M typed', lessons: [] },
		] );
	} );

	it( 'Applies the server structure when nothing changes during the save', async () => {
		setOutline( [ lesson( { title: ' A ' } ), lesson( { title: 'B' } ) ] );

		await saveWhile( () => {}, [
			{ type: 'lesson', id: 11, title: 'A' },
			{ type: 'lesson', id: 12, title: 'B' },
		] );

		expect( getOutline() ).toEqual( [
			{ id: 11, title: 'A' },
			{ id: 12, title: 'B' },
		] );
	} );
} );
