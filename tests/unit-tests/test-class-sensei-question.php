<?php

/**
 * Tests for Sensei_Question class.
 */
class Sensei_Question_Test extends WP_UnitTestCase {
	use Sensei_Test_Login_Helpers;

	protected $factory;

	protected function setUp(): void {
		parent::setUp();

		$this->factory = new Sensei_Factory();
	}

	/**
	 * Tests that choosing a right multiple choice answer saved with HTML entities gets the question's grade.
	 *
	 * @covers Sensei_Question::load_question_template
	 * @covers Sensei_Grading::grade_question_auto
	 */
	public function testLoadQuestionTemplate_RightAnswerWithHtmlEntitiesChosen_GetsQuestionGrade() {
		global $sensei_question_loop;

		/* Arrange. */
		$question_id = $this->factory->question->create( array( 'question_type' => 'multiple-choice' ) );
		update_post_meta( $question_id, '_question_right_answer', array( 'Tom &amp; Jerry' ) );
		update_post_meta( $question_id, '_question_wrong_answers', array() );

		$previous_question_loop = $sensei_question_loop;
		$sensei_question_loop   = array( 'current_question' => get_post( $question_id ) );

		/* Act. */
		ob_start();
		try {
			Sensei_Question::load_question_template( 'multiple-choice' );
		} finally {
			$form                 = ob_get_clean();
			$sensei_question_loop = $previous_question_loop;
		}

		// The tag processor decodes the value like a browser does before submitting the form.
		$processor = new WP_HTML_Tag_Processor( $form );
		$processor->next_tag( 'input' );
		$grade = Sensei_Grading::grade_question_auto( $question_id, 'multiple-choice', array( $processor->get_attribute( 'value' ) ) );

		/* Assert. */
		$this->assertSame( 1, $grade );
	}

	/**
	 * This behavior comes from the UI because in the UI the settings related to answer feedback are hidden when pass is not required.
	 */
	public function testTheAnswerFeedback_WhenPassIsNotRequired_ReturnAnswerFeedbackRegardlessOtherSettings() {
		/* Arrange */
		$this->login_as_student();

		$question_id = $this->create_graded_quiz_with_metas_including_one_question_and_return_question_id(
			[
				'_pass_required'               => '',
				'_quiz_passmark'               => '80',
				'_failed_indicate_incorrect'   => 'no',
				'_failed_show_correct_answers' => 'no',
				'_failed_show_answer_feedback' => 'no',
			]
		);

		/* Act */
		ob_start();
		Sensei_Question::the_answer_feedback( $question_id );
		$output = ob_get_clean();

		/* Assert */
		$this->assertStringContainsString( '<div class="sensei-lms-question__answer-feedback__header">', $output );
	}

	public function testTheAnswerFeedback_WhenPassIsRequiredAndPassmarkIsAchieved_RespectAnswerFeedbackSettings() {
		/* Arrange */
		$this->login_as_student();

		$question_id = $this->create_graded_quiz_with_metas_including_one_question_and_return_question_id(
			[
				'_pass_required'               => 'on',
				'_quiz_passmark'               => '80',
				'_failed_indicate_incorrect'   => 'yes',
				'_failed_show_correct_answers' => 'no',
				'_failed_show_answer_feedback' => 'yes',
			]
		);

		/* Act */
		ob_start();
		Sensei_Question::the_answer_feedback( $question_id );
		$output = ob_get_clean();

		/* Assert */
		$this->assertStringContainsString( '<div class="sensei-lms-question__answer-feedback__header">', $output );
		$this->assertStringNotContainsString( '<div class="sensei-lms-question__answer-feedback__correct-answer">', $output );
		$this->assertStringContainsString( '<div class="sensei-lms-question__answer-feedback__answer-notes">', $output );
	}

	/**
	 * Tests that a correct answer to a zero-grade question shows correct feedback.
	 *
	 * @covers Sensei_Question::the_answer_feedback
	 * @covers Sensei_Grading::is_answer_correct
	 */
	public function testTheAnswerFeedback_ZeroGradeQuestionAnsweredCorrectly_ShowsCorrectFeedback() {
		/* Arrange. */
		$this->login_as_student();
		$question_id = $this->create_graded_quiz_with_metas_including_one_question_and_return_question_id(
			[],
			[ '_question_grade' => '0' ]
		);

		/* Act. */
		ob_start();
		Sensei_Question::the_answer_feedback( $question_id );
		$output = ob_get_clean();

		/* Assert. */
		$this->assertStringContainsString( 'Correct', $output );
		$this->assertStringNotContainsString( 'Incorrect', $output );
	}

	/**
	 * Tests that a wrong answer to a zero-grade question shows incorrect feedback.
	 *
	 * @covers Sensei_Question::the_answer_feedback
	 * @covers Sensei_Grading::is_answer_correct
	 */
	public function testTheAnswerFeedback_ZeroGradeQuestionAnsweredIncorrectly_ShowsIncorrectFeedback() {
		/* Arrange. */
		$this->login_as_student();
		$question_id = $this->create_graded_quiz_with_metas_including_one_question_and_return_question_id(
			[],
			[ '_question_grade' => '0' ],
			'wrong-answer'
		);

		/* Act. */
		ob_start();
		Sensei_Question::the_answer_feedback( $question_id );
		$output = ob_get_clean();

		/* Assert. */
		$this->assertStringContainsString( 'Incorrect', $output );
	}

	private function create_graded_quiz_with_metas_including_one_question_and_return_question_id( $metas, $question_metas = [], $answer = null ) {
		// Create a quiz with a question.
		$lesson_id   = $this->factory->lesson->create();
		$meta_input  = wp_parse_args(
			$metas,
			[
				'_quiz_lesson' => $lesson_id,
			]
		);
		$quiz_id     = $this->factory->quiz->create(
			[
				'post_parent' => $lesson_id,
				'meta_input'  => $meta_input,
			]
		);
		$question_id = $this->factory->question->create(
			[
				'quiz_id'    => $quiz_id,
				'meta_input' => $question_metas,
			]
		);
		$user_id     = wp_get_current_user()->ID;

		// Set current post as the quiz.
		$GLOBALS['post'] = get_post( $quiz_id );

		// Create quiz answers.
		$user_quiz_answers = $this->factory->generate_user_quiz_answers( $quiz_id );

		if ( null !== $answer ) {
			$user_quiz_answers = [ $question_id => $answer ];
		}
		Sensei()->quiz->save_user_answers( $user_quiz_answers, array(), $lesson_id, $user_id );

		// Grade the quiz.
		$quiz_progress = Sensei()->quiz_progress_repository->get( $quiz_id, $user_id );
		$quiz_progress->grade();
		Sensei()->quiz_progress_repository->save( $quiz_progress );

		return $question_id;
	}
}
