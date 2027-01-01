/**
 * External dependencies
 */
import { isEqual } from 'lodash';

/**
 * WordPress dependencies
 */
import { dispatch, select } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { registerStructureStore } from '../../shared/structure/structure-store';

import {
	syncStructureToBlocks,
	extractStructure,
	getFirstBlockByName,
	getSavedAttributes,
} from './data';

const getEditorOutlineBlock = () =>
	getFirstBlockByName(
		'sensei-lms/course-outline',
		select( 'core/block-editor' ).getBlocks()
	);

// Outline blocks as they were when the structure was last read for saving.
let sentBlocks = [];

const getEditorOutlineStructure = () => {
	const outlineBlock = getEditorOutlineBlock();

	if ( ! outlineBlock ) {
		return null;
	}

	sentBlocks = outlineBlock.innerBlocks;

	return { structure: extractStructure( outlineBlock.innerBlocks ) };
};

export const COURSE_STORE = 'sensei/course-structure';

registerStructureStore( {
	storeName: COURSE_STORE,
	*getEndpoint() {
		const courseId = yield select( 'core/editor' ).getCurrentPostId();
		return `course-structure/${ courseId }?context=edit`;
	},
	*updateBlock( structure ) {
		const { clientId = null } = getEditorOutlineBlock();

		if ( ! clientId || ! structure || 0 === structure.length ) {
			return;
		}

		const blocks =
			yield select( 'core/block-editor' ).getBlocks( clientId );

		// Replacing the blocks would discard edits made during the save.
		if (
			select( COURSE_STORE ).getIsSavingStructure() &&
			! isEqual( blocks, sentBlocks )
		) {
			const savedAttributes = getSavedAttributes(
				structure,
				sentBlocks,
				select( 'core/block-editor' ).getBlockAttributes
			);
			yield dispatch( 'core/block-editor' ).updateBlockAttributes(
				Object.keys( savedAttributes ),
				savedAttributes,
				{ uniqueByBlock: true }
			);
			return;
		}

		yield dispatch( 'core/block-editor' ).replaceInnerBlocks(
			clientId,
			syncStructureToBlocks( structure, blocks ),
			false
		);
	},
	blockExists() {
		return !! getEditorOutlineBlock();
	},
	readBlock: getEditorOutlineStructure,
	*saveError( error ) {
		const errorMessage = sprintf(
			/* translators: Error message. */
			__(
				'Course modules and lessons could not be updated. %s',
				'sensei-lms'
			),
			error.message
		);
		yield dispatch( 'core/notices' ).createErrorNotice( errorMessage, {
			id: 'course-outline-save-error',
		} );
	},
	clearError() {
		// Clear error notices.
		dispatch( 'core/notices' ).removeNotice( 'course-outline-save-error' );
	},

	/**
	 * Prepend structure in server's response.
	 *
	 * @param {Object} structure The structure response.
	 *
	 * @return {Object} The modified response.
	 */
	setServerStructure( structure ) {
		if ( ! structure ) {
			return {};
		}

		return { structure };
	},
} );
