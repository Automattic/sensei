<?php
/**
 * File containing the \Sensei\WPML\Lesson_Translation class.
 *
 * @package sensei
 */

namespace Sensei\WPML;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lesson_Translation
 *
 * Compatibility code with WPML.
 *
 * @since 4.22.0
 *
 * @internal
 */
class Lesson_Translation {
	use Lesson_Translation_Helper;
	use Quiz_Translation_Helper;
	use Question_Translation_Helper;
	use WPML_API;

	/**
	 * Init hooks.
	 */
	public function init() {
		// Update lesson properties on lesson translation created in UI.
		add_action( 'wpml_pro_translation_completed', array( $this, 'update_lesson_translations_on_lesson_translation_created' ) );
		// Link a quiz or a question whose translation completes after its lesson's.
		add_action( 'wpml_pro_translation_completed', array( $this, 'update_quiz_translations_on_quiz_or_question_translation_created' ) );
		// Run the deferred question sync when WPML writes the translated lesson content.
		add_action( 'wp_after_insert_post', array( $this, 'update_question_translations_on_lesson_content_written' ), 10, 2 );
		// Attach lesson duplicates to the translated course.
		// "icl_make_duplicate" is WPML-internal but the WPML team confirmed it's safe to rely on.
		// It also fires on duplicate refresh, so the handler must stay idempotent.
		add_action( 'icl_make_duplicate', array( $this, 'update_lesson_properties_on_lesson_duplicated' ), 10, 4 );
		// Give the duplicate its own quiz, or writes from it would land on the master's.
		add_action( 'icl_make_duplicate', array( $this, 'update_quiz_on_lesson_duplicated' ), 10, 4 );
	}

	/**
	 * Copy the master lesson's quiz for a duplicated lesson.
	 *
	 * A duplicate copies the `_lesson_quiz` meta but not the quiz itself, so it
	 * would point at the master lesson's quiz and any edit made from the duplicate
	 * would land on the master's quiz and questions.
	 *
	 * @since 4.26.4
	 *
	 * @internal
	 *
	 * @param int    $master_post_id Master lesson ID.
	 * @param string $lang           Language of the duplicate.
	 * @param array  $post_array     Post data of the duplicate.
	 * @param int    $new_lesson_id  Duplicated lesson ID.
	 */
	public function update_quiz_on_lesson_duplicated( $master_post_id, $lang, $post_array, $new_lesson_id ) {
		if ( 'lesson' !== get_post_type( $new_lesson_id ) || empty( $lang ) ) {
			return;
		}

		$this->update_quiz_translations( (int) $master_post_id, $lang );
	}

	/**
	 * Update lesson properties on lesson translation created.
	 *
	 * @since 4.22.0
	 *
	 * @internal
	 *
	 * @param int $new_lesson_id New lesson ID.
	 */
	public function update_lesson_translations_on_lesson_translation_created( $new_lesson_id ) {
		if ( 'lesson' !== get_post_type( $new_lesson_id ) ) {
			return;
		}

		$details = $this->get_element_language_details( $new_lesson_id, 'lesson' );
		if ( empty( $details ) ) {
			return;
		}

		if ( empty( $details['source_language_code'] ) ) {
			return;
		}

		$master_lesson_id = $this->get_object_id( $new_lesson_id, 'lesson', false, $details['source_language_code'] );
		if ( empty( $master_lesson_id ) || $master_lesson_id === $new_lesson_id ) {
			return;
		}

		$this->update_translated_lesson_properties( $new_lesson_id, $master_lesson_id );
		$this->update_quiz_translations( $master_lesson_id, $details['language_code'] );
		$this->defer_question_translations_update( $new_lesson_id );
	}

	/**
	 * Link a translated quiz or question to the translated lesson's quiz.
	 *
	 * A quiz or a question sent to translation together with its lesson can
	 * complete after the lesson does. The lesson's completion could not link
	 * a post that did not exist yet, so the links are updated again here.
	 *
	 * @since $$next-version$$
	 *
	 * @internal
	 *
	 * @param int $new_post_id Translated quiz or question ID.
	 */
	public function update_quiz_translations_on_quiz_or_question_translation_created( $new_post_id ) {
		$post_type = get_post_type( $new_post_id );
		if ( ! in_array( $post_type, array( 'quiz', 'question', 'multiple_question' ), true ) ) {
			return;
		}

		$details = $this->get_element_language_details( $new_post_id, $post_type );
		if ( empty( $details['language_code'] ) || empty( $details['source_language_code'] ) ) {
			return;
		}

		$original_id = $this->get_object_id( $new_post_id, $post_type, false, $details['source_language_code'] );
		if ( empty( $original_id ) || $original_id === (int) $new_post_id ) {
			return;
		}

		$original_quiz_ids = 'quiz' === $post_type
			? array( $original_id )
			: get_post_meta( $original_id, '_quiz_id', false );

		foreach ( $original_quiz_ids as $original_quiz_id ) {
			$original_quiz = get_post( (int) $original_quiz_id );
			if ( ! $original_quiz || ! $original_quiz->post_parent ) {
				continue;
			}

			$this->update_quiz_translations( $original_quiz->post_parent, $details['language_code'] );
		}
	}

	/**
	 * Attach a duplicated lesson to the translated course.
	 *
	 * WPML's duplicate flow copies custom fields verbatim, which leaves the
	 * duplicate attached to the master course and carrying the master course's
	 * order meta key, so it never shows up in the translated course.
	 *
	 * @since 4.26.3
	 *
	 * @internal
	 *
	 * @param int    $master_post_id Master lesson ID.
	 * @param string $lang           Language code of the duplicate.
	 * @param array  $post_array     Data of the duplicated post (unused).
	 * @param int    $new_lesson_id  Duplicated lesson ID.
	 */
	public function update_lesson_properties_on_lesson_duplicated( $master_post_id, $lang, $post_array, $new_lesson_id ) {
		if ( 'lesson' !== get_post_type( $new_lesson_id ) ) {
			return;
		}

		$master_course_id = Sensei()->course_lessons_repository->get_course_id( (int) $master_post_id );
		if ( ! $master_course_id ) {
			return;
		}

		$new_course_id = $this->get_object_id( $master_course_id, 'course', false, $lang );
		if ( ! $new_course_id || $new_course_id === $master_course_id ) {
			return;
		}

		// The order meta copied from the master belongs to the master course.
		Sensei()->course_lessons_repository->delete_lesson_order( (int) $new_lesson_id, $master_course_id );

		$this->update_lesson_course( $new_lesson_id, $new_course_id );
		$this->update_translated_lesson_properties( $new_lesson_id, $master_post_id );
	}
}
