<?php

namespace SenseiTest\Internal\Migration\Migrations;

require_once SENSEI_TEST_FRAMEWORK_DIR . '/trait-sensei-progress-insert-failure-helpers.php';

use Sensei\Internal\Migration\Migrations\Quiz_Migration;
use Sensei\Internal\Quiz_Submission\Answer\Repositories\Tables_Based_Answer_Repository;
use Sensei\Internal\Quiz_Submission\Grade\Repositories\Tables_Based_Grade_Repository;
use Sensei\Internal\Quiz_Submission\Submission\Repositories\Tables_Based_Submission_Repository;
use Sensei\Internal\Migration\Migration_Job_Scheduler;
use Sensei\Internal\Migration\Validations\Quiz_Submission_Validation;
use Sensei\Internal\Migration\Validations\Validation_Records;
use Sensei\Internal\Quiz_Submission\Submission\Repositories\Comments_Based_Submission_Repository;
use Sensei_Factory;
use Sensei_Utils;

/**
 * Class Quiz_Migration_Test
 *
 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration
 */
class Quiz_Migration_Test extends \WP_UnitTestCase {
	use \Sensei_Progress_Insert_Failure_Helpers;

	/**
	 * Comment boundary before this test creates its source fixtures.
	 *
	 * @var int
	 */
	private $initial_comment_id;

	/**
	 * Migration instance.
	 *
	 * @var \Sensei\Internal\Migration\Migrations\Quiz_Migration
	 */
	private $migration;

	protected $factory;

	protected function setUp(): void {
		parent::setUp();

		$this->migration = new Quiz_Migration();
		$this->factory   = new Sensei_Factory();
		$this->cleanup_custom_tables();

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->initial_comment_id = (int) $wpdb->get_var( "SELECT MAX(comment_ID) FROM {$wpdb->comments}" );
		update_option( Quiz_Migration::LAST_COMMENT_ID_OPTION_NAME, $this->initial_comment_id );
	}

	protected function tearDown(): void {
		$this->restore_progress_storage_mode();

		parent::tearDown();
	}

	public function testGetErrors_MigrationDidntRun_ReturnsEmptyArray(): void {
		/* Act. */
		$actual = $this->migration->get_errors();

		/* Assert. */
		$this->assertEmpty( $actual );
	}

	public function testRun_NoQuizSubmission_ReturnsZero(): void {
		/* Arrange. */
		$expected = 0;

		/* Act. */
		$actual = $this->migration->run( $dry_run = false ); // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments.Found

		/* Assert. */
		$this->assertEquals( $expected, $actual );
	}

	/**
	 * Migrating one source quiz creates one submission.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 */
	public function testRun_HasQuizSubmission_ReturnsMatchingNumberOfInserts(): void {
		/* Arrange. */
		$this->create_quiz_data();

		/* Act. */
		$this->migration->run( $dry_run = false ); // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments.Found

		/* Assert. */
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$submission_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sensei_lms_quiz_submissions" );
		$this->assertSame( '1', $submission_count );
	}

	/**
	 * A migration batch processes only its configured number of submissions.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 */
	public function testRun_HasMoreQuizSubmissionsThanTheBatchSize_ReturnsNumberMatchingTheBatchSize(): void {
		/* Arrange. */
		$migration = new Quiz_Migration( 1 );

		$this->create_quiz_data();
		$this->create_quiz_data();

		/* Act. */
		$migration->run( $dry_run = false ); // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments.Found

		/* Assert. */
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$submission_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sensei_lms_quiz_submissions" );
		$this->assertSame( '1', $submission_count );
	}

	/**
	 * A lesson with multiple child quizzes uses the highest title among the eligible quizzes.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 */
	public function testRun_MoreThanOneChildQuizWasStored_UsesHighestEligibleTitle(): void {
		$student_id = self::factory()->user->create();
		$lesson_id  = $this->factory->lesson->create();
		$lower_quiz = $this->factory->quiz->create(
			array(
				'post_parent' => $lesson_id,
				'post_title'  => 'A lower quiz',
			)
		);
		$quiz_id    = $this->factory->quiz->create(
			array(
				'post_parent' => $lesson_id,
				'post_title'  => 'B selected quiz',
			)
		);
		$trash_quiz = $this->factory->quiz->create(
			array(
				'post_parent' => $lesson_id,
				'post_title'  => 'Z excluded quiz',
				'post_status' => 'trash',
			)
		);
		update_post_meta( $lesson_id, '_lesson_quiz', $lower_quiz );
		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'  => $lesson_id,
				'user_id'          => $student_id,
				'comment_type'     => 'sensei_lesson_status',
				'comment_approved' => 'graded',
			)
		);
		add_comment_meta( $comment_id, 'grade', '62.75' );

		$this->migration->run( false );

		$submission = Validation_Records::get_tables_submission( $quiz_id, $student_id );
		self::assertSame( 62.75, $submission ? $submission->get_final_grade() : null, 'The highest eligible title must receive the stored grade.' );
		self::assertNull( Validation_Records::get_tables_submission( $lower_quiz, $student_id ), 'The fallback must not override an eligible child quiz.' );
		self::assertNull( Validation_Records::get_tables_submission( $trash_quiz, $student_id ), 'The higher titled trashed quiz must be excluded.' );
	}

	/**
	 * Legacy fallback metadata may reference a quiz whose saved parent is another lesson.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 */
	public function testRun_FallbackQuizBelongedToAnotherLesson_CopiesItsParentHistoryForTheSameStudent(): void {
		$student_id       = self::factory()->user->create();
		$other_student_id = self::factory()->user->create();
		$parent_lesson_id = $this->factory->lesson->create();
		$source_lesson_id = $this->factory->lesson->create();
		$quiz_id          = $this->factory->quiz->create( array( 'post_parent' => $parent_lesson_id ) );
		$unused_quiz_id   = $this->factory->quiz->create( array( 'post_parent' => $parent_lesson_id ) );
		add_post_meta( $source_lesson_id, '_lesson_quiz', $quiz_id );
		add_post_meta( $source_lesson_id, '_lesson_quiz', $unused_quiz_id );

		$parent_comment_id = wp_insert_comment(
			array(
				'comment_post_ID'  => $parent_lesson_id,
				'user_id'          => $student_id,
				'comment_type'     => 'sensei_lesson_status',
				'comment_approved' => 'graded',
			)
		);
		add_comment_meta( $parent_comment_id, 'grade', '72.25' );
		update_option( Quiz_Migration::LAST_COMMENT_ID_OPTION_NAME, $parent_comment_id );
		foreach ( array( $student_id, $other_student_id ) as $user_id ) {
			$comment_id = wp_insert_comment(
				array(
					'comment_post_ID'  => $source_lesson_id,
					'user_id'          => $user_id,
					'comment_type'     => 'sensei_lesson_status',
					'comment_approved' => 'graded',
				)
			);
			add_comment_meta( $comment_id, 'grade', '36.50' );
		}

		$this->migration->run( false );

		$submission = Validation_Records::get_tables_submission( $quiz_id, $student_id );
		self::assertSame( 72.25, $submission ? $submission->get_final_grade() : null, 'The first fallback quiz must receive the matching student grade from its actual parent.' );
		self::assertNull( Validation_Records::get_tables_submission( $quiz_id, $other_student_id ), 'A missing parent comment must never borrow another student grade.' );
	}

	/**
	 * Migration copies one coherent source submission, answers, grades and feedback.
	 *
	 * @dataProvider quiz_source_cases
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 */
	public function testRun_HasQuizSubmission_CreatesQuizDataInCustomTables( bool $duplicate_metadata, bool $duplicate_comment, int $batch_size ): void {
		/* Arrange. */
		[ $user_id, $lesson_id, $quiz_id, $question_id, $answers, $grades, $feedback ] = $this->create_quiz_data();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$comment_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = %d AND user_id = %d ORDER BY comment_ID LIMIT 1", $lesson_id, $user_id ) );
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- Match the legacy quiz metadata encoding.
		$later_answer   = base64_encode( serialize( array( 'later answer' ) ) );
		$later_feedback = base64_encode( serialize( 'later feedback' ) );
		// phpcs:enable
		if ( $duplicate_metadata ) {
			add_comment_meta( $comment_id, 'grade', 98.76 );
			add_comment_meta( $comment_id, 'quiz_answers', array( $question_id => $later_answer ) );
			add_comment_meta( $comment_id, 'quiz_grades', array( $question_id => 999 ) );
			add_comment_meta( $comment_id, 'quiz_answers_feedback', array( $question_id => $later_feedback ) );
		}
		if ( $duplicate_comment ) {
			$extra_question_id = $this->factory->question->create( array( 'quiz_id' => $quiz_id ) );
			$later_comment_id  = wp_insert_comment(
				array(
					'comment_post_ID'  => $lesson_id,
					'user_id'          => $user_id,
					'comment_type'     => 'sensei_lesson_status',
					'comment_approved' => 'graded',
				)
			);
			add_comment_meta( $later_comment_id, 'grade', 98.76 );
			add_comment_meta( $later_comment_id, 'quiz_answers', get_comment_meta( $comment_id, 'quiz_answers', true ) + array( $extra_question_id => $later_answer ) );
			add_comment_meta( $later_comment_id, 'quiz_grades', get_comment_meta( $comment_id, 'quiz_grades', true ) + array( $extra_question_id => 999 ) );
			add_comment_meta( $later_comment_id, 'quiz_answers_feedback', get_comment_meta( $comment_id, 'quiz_answers_feedback', true ) + array( $extra_question_id => $later_feedback ) );
		}
		$this->migration = new Quiz_Migration( $batch_size );
		$this->set_progress_storage_mode( 'tables' );
		$repository = new Tables_Based_Submission_Repository( $GLOBALS['wpdb'] );
		$repository->get( $quiz_id, $user_id );

		/* Act. */
		do {
			$processed = $this->migration->run( false );
		} while ( $processed );

		/* Assert. */
		$expected = array(
			'submission' => array(
				'quiz_id'     => $quiz_id,
				'user_id'     => $user_id,
				'final_grade' => 12.34,
			),
			'answers'    => array(
				array(
					'question_id' => $question_id,
					'value'       => $answers[ $question_id ],
				),
			),
			'grades'     => array(
				array(
					'question_id' => $question_id,
					'points'      => $grades[ $question_id ],
					'feedback'    => $feedback[ $question_id ],
				),
			),
		);
		$this->assertSame( $expected, $this->get_quiz_data( $quiz_id, $user_id ) );
	}

	/**
	 * Source duplication must not change the copied quiz bundle.
	 *
	 * @return array
	 */
	public static function quiz_source_cases(): array {
		return array(
			'one source comment'                  => array( false, false, 50 ),
			'repeated metadata on source comment' => array( true, false, 50 ),
			'duplicate comments in one batch'     => array( false, true, 50 ),
			'duplicate comments across batches'   => array( false, true, 1 ),
		);
	}

	/**
	 * Historical overall grades retain their meaning without discarding supported question data.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 * @dataProvider historical_final_grades
	 * @param string|null $source_grade Stored source grade, or null when its metadata is absent.
	 * @param float|null  $expected_grade Expected destination grade.
	 * @param string[]    $expected_errors Expected migration diagnostics.
	 */
	public function testRun_HistoricalGradeWasStored_PreservesSupportedQuizData(
		?string $source_grade,
		?float $expected_grade,
		array $expected_errors
	): void {
		[ $student_id, $quiz_id, $question_id, $comment_id ] = $this->create_quiz_with_historical_grade( $source_grade );
		$source_before                                       = get_comment_meta( $comment_id );

		$this->migration->run( false );

		$this->assert_supported_quiz_data( $quiz_id, $student_id, $question_id, $expected_grade );
		self::assertCount( count( $expected_errors ), $this->migration->get_errors(), 'Migration must report each invalid source value.' );
		foreach ( $expected_errors as $message ) {
			self::assertStringContainsString( $message, implode( ' ', $this->migration->get_errors() ), 'The migration diagnostic must identify the unresolved grade.' );
		}
		wp_cache_delete( $comment_id, 'comment_meta' );
		self::assertSame( $source_before, get_comment_meta( $comment_id ), 'Migration must preserve every source field, including absent or blank grades.' );
	}

	/**
	 * Historical grades with distinct normalization and rejection outcomes.
	 *
	 * @return array
	 */
	public static function historical_final_grades(): array {
		$invalid_grade = 'Unsupported historical data: the overall quiz grade is invalid. This cannot be repaired automatically.';
		$out_of_range  = 'Unsupported historical data: the overall quiz grade is outside the supported decimal range. This cannot be repaired automatically.';

		return array(
			'numeric zero'                      => array( '0', 0.0, array() ),
			'missing grade'                     => array( null, null, array() ),
			'blank grade'                       => array( '', null, array() ),
			'NAN grade'                         => array( 'NAN', 0.0, array() ),
			'invalid grade'                     => array( 'invalid', null, array( $invalid_grade ) ),
			'outside decimal range'             => array( '1000', null, array( $out_of_range ) ),
			'grade rounds beyond decimal range' => array( '999.995', null, array( $out_of_range ) ),
			'rounded grade fits decimal range'  => array( '999.9949996', 999.99, array() ),
			'extra precision retains meaning'   => array( '12.3449996', 12.34, array() ),
			'nonfinite numeric grade'           => array( '1e309', null, array( $out_of_range ) ),
		);
	}

	/**
	 * Saved answers establish a submission without a redundant question-list marker.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 * @dataProvider missing_question_markers
	 * @param string|null $question_marker Stored marker, or null when absent.
	 * @param string|null $source_grade Stored source grade, or null when absent.
	 * @param float|null  $expected_grade Expected destination grade.
	 */
	public function testRun_QuestionMarkerWasAbsentOrBlank_CopiesSupportedQuizData( ?string $question_marker, ?string $source_grade, ?float $expected_grade ): void {
		[ $student_id, $quiz_id, $question_id, $comment_id ] = $this->create_quiz_with_historical_grade( $source_grade );
		delete_comment_meta( $comment_id, 'questions_asked' );
		if ( null !== $question_marker ) {
			add_comment_meta( $comment_id, 'questions_asked', $question_marker );
		}
		$source_before = get_comment_meta( $comment_id );

		$this->migration->run( false );

		$this->assert_supported_quiz_data( $quiz_id, $student_id, $question_id, $expected_grade );
		self::assertSame( array(), $this->migration->get_errors(), 'The redundant marker must not make supported history invalid.' );
		wp_cache_delete( $comment_id, 'comment_meta' );
		self::assertSame( $source_before, get_comment_meta( $comment_id ), 'Migration must preserve absent or blank source markers.' );
	}

	/**
	 * Missing and blank markers must work with and without an overall grade.
	 *
	 * @return array
	 */
	public static function missing_question_markers(): array {
		return array(
			'missing marker with grade' => array( null, '100', 100.0 ),
			'blank marker with grade'   => array( '', '100', 100.0 ),
			'missing marker and grade'  => array( null, null, null ),
			'blank marker and grade'    => array( '', '', null ),
		);
	}

	/**
	 * Migration, validation and preview must agree on supported and unsupported history.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 * @dataProvider historical_submission_consistency
	 * @param string      $source_grade Stored source grade.
	 * @param string|null $question_marker Stored marker, null when absent, or 'preserved' to keep the fixture value.
	 * @param string[]    $expected_errors Expected diagnostic messages.
	 * @param string      $before_status Expected preview status before migration.
	 * @param string      $after_status Expected preview status after migration.
	 * @param string[]    $copy_fields Expected conditional-copy fields before migration.
	 */
	public function testRun_HistoricalSubmissionWasStored_AgreesWithValidationAndPreview(
		string $source_grade,
		?string $question_marker,
		array $expected_errors,
		string $before_status,
		string $after_status,
		array $copy_fields
	): void {
		[ $student_id, $quiz_id, , $comment_id ] = $this->create_quiz_with_historical_grade( $source_grade );
		if ( 'preserved' !== $question_marker ) {
			delete_comment_meta( $comment_id, 'questions_asked' );
			if ( null !== $question_marker ) {
				add_comment_meta( $comment_id, 'questions_asked', $question_marker );
			}
		}
		update_option( Migration_Job_Scheduler::COMPLETED_OPTION_NAME, true );
		$validation = new Quiz_Submission_Validation();

		$before_preview = ( new \Sensei_Progress_Recovery_Preview() )->inspect( 'quiz', $quiz_id, $student_id, 'comments' );
		$this->migration->run( false );
		$validation->run();
		$run_errors = $validation->get_errors();
		$inspection = $validation->inspect( $quiz_id, $student_id );
		$preview    = ( new \Sensei_Progress_Recovery_Preview() )->inspect( 'quiz', $quiz_id, $student_id, 'comments' );

		self::assertSame( $before_status, $before_preview['records'][0]['submission']['status'], 'Preview must identify supported or unresolved source data before migration.' );
		self::assertSame( $copy_fields, array_column( $before_preview['records'][0]['submission']['changes'], 'field' ), 'Preview must propose copying only supported history.' );
		self::assertSame(
			$expected_errors,
			array_map(
				static function ( $error ): string {
					return $error->get_message();
				},
				$run_errors
			),
			'Full validation must keep invalid source values unresolved.'
		);
		foreach ( $run_errors as $error ) {
			self::assertSame( $source_grade, $error->get_data()['stored_grade'], 'The unresolved diagnostic must retain the original invalid value.' );
		}
		self::assertSame(
			$expected_errors,
			array_map(
				static function ( $error ): string {
					return $error->get_message();
				},
				$inspection['errors']
			),
			'Targeted inspection must report the same invalid source values.'
		);
		self::assertSame( $after_status, $preview['records'][0]['submission']['status'], 'Preview must agree with validation after migration.' );
		self::assertSame( array(), $preview['records'][0]['submission']['changes'], 'Matching or unresolved grades must not produce a repair proposal.' );
	}

	/**
	 * Representative source states exercise agreement without repeating every numeric boundary.
	 *
	 * @return array
	 */
	public static function historical_submission_consistency(): array {
		$copy_fields   = array( 'final_grade', 'answers', 'grades' );
		$invalid_grade = 'Unsupported historical data: the overall quiz grade is invalid. This cannot be repaired automatically.';
		$out_of_range  = 'Unsupported historical data: the overall quiz grade is outside the supported decimal range. This cannot be repaired automatically.';

		return array(
			'missing marker with grade'     => array( '100', null, array(), 'ambiguous_missing', 'equivalent', $copy_fields ),
			'blank marker without grade'    => array( '', '', array(), 'ambiguous_missing', 'equivalent', $copy_fields ),
			'legacy NAN maps to zero'       => array( 'NAN', 'preserved', array(), 'ambiguous_missing', 'equivalent', $copy_fields ),
			'invalid grade stays flagged'   => array( 'invalid', 'preserved', array( $invalid_grade ), 'unresolved', 'unresolved', array() ),
			'excessive grade stays flagged' => array( '999.995', 'preserved', array( $out_of_range ), 'unresolved', 'unresolved', array() ),
		);
	}

	/**
	 * A complete retry must retain destination values and IDs, including zero and unset grades.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 * @dataProvider retry_final_grades
	 * @param string|null $source_grade Stored source grade, or null when absent.
	 */
	public function testRun_CompleteSubmissionWasAlreadyMigrated_PreservesEveryDestinationRow( ?string $source_grade ): void {
		global $wpdb;
		$this->create_quiz_with_historical_grade( $source_grade );
		$this->migration->run( false );
		$before_retry = array();
		foreach ( array( 'sensei_lms_quiz_submissions', 'sensei_lms_quiz_answers', 'sensei_lms_quiz_grades' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Compare persisted IDs and values across an insert-only retry.
			$before_retry[ $table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $wpdb->prefix . $table ), ARRAY_A );
		}
		update_option( Quiz_Migration::LAST_COMMENT_ID_OPTION_NAME, $this->initial_comment_id );

		$this->migration->run( false );

		$after_retry = array();
		foreach ( array_keys( $before_retry ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read each destination again instead of using repository caches.
			$after_retry[ $table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $wpdb->prefix . $table ), ARRAY_A );
		}
		foreach ( $before_retry as $rows ) {
			self::assertCount( 1, $rows, 'The first migration must populate each table before retry preservation can be verified.' );
		}
		self::assertSame( $before_retry, $after_retry, 'Retry must preserve every destination row, value and ID.' );
	}

	/**
	 * Zero and unset destination grades must both survive a complete retry.
	 *
	 * @return array
	 */
	public static function retry_final_grades(): array {
		return array(
			'zero grade'  => array( '0' ),
			'unset grade' => array( null ),
		);
	}

	/**
	 * Lesson start metadata must not block copying otherwise valid quiz submissions.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 */
	public function testRun_MalformedStartWasStored_MigratesBatchAndAdvancesCursor(): void {
		[ $student_id, , $quiz_id ]             = $this->create_quiz_data();
		$comments_repository                    = new Comments_Based_Submission_Repository();
		$comment_id                             = $comments_repository->get( $quiz_id, $student_id )->get_id();
		[ $later_student_id, , $later_quiz_id ] = $this->create_quiz_data();
		$later_comment_id                       = $comments_repository->get( $later_quiz_id, $later_student_id )->get_id();
		update_comment_meta( $comment_id, 'start', 'not-a-date' );
		update_option( Migration_Job_Scheduler::COMPLETED_OPTION_NAME, true );
		$validation = new Quiz_Submission_Validation();
		$repository = new Tables_Based_Submission_Repository( $GLOBALS['wpdb'] );

		$processed = $this->migration->run( false );
		$validation->run();

		self::assertSame( 2, $processed, 'Both source submissions must be processed.' );
		self::assertSame( 12.34, $repository->get( $quiz_id, $student_id )->get_final_grade(), 'The malformed lesson start must not prevent copying the quiz grade.' );
		self::assertSame( 12.34, $repository->get( $later_quiz_id, $later_student_id )->get_final_grade(), 'The later valid submission must also migrate.' );
		self::assertSame( $later_comment_id, (int) get_option( Quiz_Migration::LAST_COMMENT_ID_OPTION_NAME ), 'The cursor must advance past the whole batch.' );
		self::assertSame( 'not-a-date', get_comment_meta( $comment_id, 'start', true ), 'Migration must preserve the original start metadata.' );
		self::assertSame( array(), $validation->get_errors(), 'Quiz submission validation must not depend on the lesson start date.' );
	}

	/**
	 * Overall grades survive missing answers while progress-only records stay absent.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 * @dataProvider progress_without_answers
	 * @param string     $status Stored lesson status.
	 * @param int|string $grade Stored overall grade.
	 * @param string[]   $expected_errors Expected incomplete-history messages.
	 * @param array      $extra_metadata Other retained quiz metadata.
	 * @param float|null $expected_grade Expected HPPS overall grade, or null without a submission.
	 * @param float|null $existing_grade An existing HPPS submission grade, or null when absent.
	 */
	public function testRun_ProgressWithoutAnswersWasStored_PreservesSupportedHistory( string $status, $grade, array $expected_errors, array $extra_metadata, ?float $expected_grade = null, ?float $existing_grade = null ): void {
		$this->set_progress_storage_mode( 'comments-only' );
		try {
			$student_id = $this->factory->user->create();
			$course     = $this->factory->get_course_with_lessons( array( 'question_count' => 1 ) );
			Sensei_Utils::force_complete_user_course( $student_id, $course['course_id'] );
			$comment_id = (int) Sensei_Utils::user_lesson_status( $course['lesson_ids'][0], $student_id )->comment_ID;
		} finally {
			$this->restore_progress_storage_mode();
		}
		wp_update_comment(
			array(
				'comment_ID'       => $comment_id,
				'comment_approved' => $status,
			)
		);
		update_comment_meta( $comment_id, 'grade', $grade );
		foreach ( $extra_metadata as $key => $value ) {
			update_comment_meta( $comment_id, $key, $value );
		}
		$before = get_comment_meta( $comment_id );
		update_option( Migration_Job_Scheduler::COMPLETED_OPTION_NAME, true );
		$validation = new Quiz_Submission_Validation();
		$repository = new Tables_Based_Submission_Repository( $GLOBALS['wpdb'] );
		if ( null !== $existing_grade ) {
			$repository->create( $course['quiz_ids'][0], $student_id, $existing_grade );
		}

		$this->migration->run( false );
		$validation->run();
		$messages   = array_map(
			static function ( $error ): string {
				return $error->get_message();
			},
			$validation->get_errors()
		);
		$preview    = ( new \Sensei_Progress_Recovery_Preview() )->inspect( 'quiz', $course['quiz_ids'][0], $student_id, 'comments' );
		$submission = $repository->get( $course['quiz_ids'][0], $student_id );

		self::assertSame( $expected_errors, $messages, 'Progress-only records should avoid errors while substantive quiz history remains unresolved.' );
		self::assertCount( count( $expected_errors ), $this->migration->get_errors(), 'Migration and validation must agree about progress without saved answers.' );
		self::assertSame( null !== $expected_grade, null !== $submission, 'An overall grade can establish a submission without saved answers.' );
		self::assertSame( $expected_grade, $submission ? $submission->get_final_grade() : null, 'The overall grade must survive independently of answers.' );
		self::assertSame( $expected_errors ? 'unresolved' : ( null !== $expected_grade ? 'equivalent' : 'absent' ), $preview['records'][0]['submission']['status'], 'Preview must distinguish graded, cleared and incomplete history.' );
		self::assertSame( array(), $preview['records'][0]['submission']['changes'], 'Migrated overall grades and incomplete history must not propose further changes.' );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Check that no answers or grades were fabricated for the overall grade.
		self::assertSame( '0', $wpdb->get_var( "SELECT (SELECT COUNT(*) FROM {$wpdb->prefix}sensei_lms_quiz_answers) + (SELECT COUNT(*) FROM {$wpdb->prefix}sensei_lms_quiz_grades)" ), 'An overall grade must not create answer or question-grade rows.' );
		wp_cache_delete( $comment_id, 'comment_meta' );
		self::assertSame( $before, get_comment_meta( $comment_id ), 'The original progress metadata must remain unchanged.' );
	}

	/**
	 * Graded history and progress-only metadata can both lack saved answers.
	 *
	 * @return array
	 */
	public static function progress_without_answers(): array {
		$missing_answers = array( 'Unsupported historical data: saved answers are missing or malformed. This cannot be repaired automatically.' );
		return array(
			'course marked complete'        => array( 'passed', 0, array(), array() ),
			'nonzero grade without history' => array( 'passed', 50, array(), array(), 50.0 ),
			'unfinished quiz with a grade'  => array( 'in-progress', 0, array(), array(), 0.0 ),
			'empty question marker exists'  => array( 'passed', 0, array(), array( 'questions_asked' => '' ), 0.0 ),
			'empty answer map with a grade' => array(
				'graded',
				100,
				array(),
				array(
					'questions_asked' => '123',
					'quiz_answers'    => array(),
				),
				100.0,
			),
			'NAN grade without answers'     => array( 'graded', 'NAN', array(), array(), 0.0 ),
			'invalid grade without answers' => array(
				'graded',
				'invalid',
				array(
					'Unsupported historical data: saved answers are missing or malformed. This cannot be repaired automatically.',
					'Unsupported historical data: the overall quiz grade is invalid. This cannot be repaired automatically.',
				),
				array(),
			),
			'legacy quiz reset'             => array( 'in-progress', '', array(), array( 'questions_asked' => '' ) ),
			'reset quiz marked complete'    => array( 'passed', '', array(), array( 'questions_asked' => '' ) ),
			'completed lesson after reset'  => array( 'complete', '', array(), array( 'questions_asked' => '' ) ),
			'completed reset with HPPS'     => array( 'passed', '', $missing_answers, array( 'questions_asked' => '' ), 75.0, 75.0 ),
			'completed reset with grades'   => array(
				'passed',
				'',
				$missing_answers,
				array(
					'questions_asked' => '',
					'quiz_grades'     => array(),
				),
			),
			'legacy reset with grades'      => array(
				'in-progress',
				'',
				$missing_answers,
				array(
					'questions_asked' => '',
					'quiz_grades'     => array(),
				),
			),
			'quiz viewed without answers'   => array( 'in-progress', '', array(), array( 'questions_asked' => '123' ) ),
			'completed quiz later viewed'   => array( 'passed', 0, array(), array( 'questions_asked' => '123' ) ),
			'graded quiz without answers'   => array( 'graded', '', $missing_answers, array( 'questions_asked' => '123' ) ),
			'question list with a score'    => array( 'passed', 50, array(), array( 'questions_asked' => '123' ), 50.0 ),
			'question list with points'     => array(
				'in-progress',
				'',
				array(
					'Unsupported historical data: saved answers are missing or malformed. This cannot be repaired automatically.',
					'Unsupported historical data: a question grade has no saved answer. This cannot be repaired automatically.',
				),
				array(
					'questions_asked' => '123',
					'quiz_grades'     => array( 123 => 0 ),
				),
			),
		);
	}

	/**
	 * Missing answers do not prevent copying an overall grade; unsupported children stay unresolved.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 * @dataProvider incomplete_submissions
	 * @param mixed  $answers Stored answer metadata, or null when absent.
	 * @param bool   $questions_asked Whether the discoverability key survives.
	 * @param string $message Expected unresolved source diagnostic.
	 * @param float|null $expected_grade Expected copied grade, or null for malformed history.
	 * @param bool   $later_answers Whether a later duplicate retains saved answers.
	 * @param string $source_grade The recorded overall grade.
	 */
	public function testRun_IncompleteSubmissionWasStored_PreservesSupportedGrade(
		$answers,
		bool $questions_asked,
		string $message,
		?float $expected_grade,
		bool $later_answers = false,
		string $source_grade = '100'
	): void {
		[ $student_id, $lesson_id, $quiz_id, $question_id ] = $this->create_quiz_data();
		$comment_id    = ( new Comments_Based_Submission_Repository() )->get( $quiz_id, $student_id )->get_id();
		$comment_ids   = array( $comment_id );
		$saved_answers = get_comment_meta( $comment_id, 'quiz_answers', true );
		update_comment_meta( $comment_id, 'grade', $source_grade );
		update_comment_meta( $comment_id, 'quiz_grades', array( $question_id => 2 ) );
		update_comment_meta( $comment_id, 'quiz_answers_feedback', array( $question_id => 'retained feedback' ) );
		if ( null === $answers ) {
			delete_comment_meta( $comment_id, 'quiz_answers' );
		} else {
			update_comment_meta( $comment_id, 'quiz_answers', $answers );
		}
		if ( ! $questions_asked ) {
			delete_comment_meta( $comment_id, 'questions_asked' );
		}
		if ( $later_answers ) {
			$later_id = wp_insert_comment(
				array(
					'comment_post_ID'  => $lesson_id,
					'user_id'          => $student_id,
					'comment_type'     => 'sensei_lesson_status',
					'comment_approved' => 'passed',
				)
			);
			update_comment_meta( $later_id, 'questions_asked', (string) $question_id );
			update_comment_meta( $later_id, 'quiz_answers', $saved_answers );
			update_comment_meta( $later_id, 'grade', '100' );
			$comment_ids[] = $later_id;
		}
		$before = array_map( 'get_comment_meta', $comment_ids );
		update_option( Migration_Job_Scheduler::COMPLETED_OPTION_NAME, true );
		$validation = new Quiz_Submission_Validation();

		$this->migration->run( false );
		$validation->run();
		$messages = array_map(
			static function ( $error ): string {
				return $error->get_message();
			},
			$validation->get_errors()
		);
		$preview  = ( new \Sensei_Progress_Recovery_Preview() )->inspect( 'quiz', $quiz_id, $student_id, 'comments' );
		foreach ( $comment_ids as $source_id ) {
			wp_cache_delete( $source_id, 'comment_meta' );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Check all destination children, including any unreachable rows.
		$child_count = $wpdb->get_var( "SELECT (SELECT COUNT(*) FROM {$wpdb->prefix}sensei_lms_quiz_answers) + (SELECT COUNT(*) FROM {$wpdb->prefix}sensei_lms_quiz_grades)" );

		$submission = ( new Tables_Based_Submission_Repository( $GLOBALS['wpdb'] ) )->get( $quiz_id, $student_id );
		self::assertSame( null !== $expected_grade, null !== $submission, 'Only supported submission data should be copied.' );
		self::assertSame( $expected_grade, $submission ? $submission->get_final_grade() : null, 'The overall grade must survive missing answers.' );
		self::assertSame( '0', $child_count, 'Incomplete history must not create answers or orphaned grades.' );
		self::assertSame( $before, array_map( 'get_comment_meta', $comment_ids ), 'All historical fields must remain in comments.' );
		self::assertContains( $message, $messages, 'Validation must identify why the source remains unresolved.' );
		self::assertNotEmpty( $this->migration->get_errors(), 'Migration must report the incomplete copy.' );
		self::assertSame( 'unresolved', $preview['records'][0]['submission']['status'], 'The preview must not describe incomplete history as equivalent or absent.' );
		self::assertSame( array(), $preview['records'][0]['submission']['changes'], 'The preview must not propose copying an incomplete submission.' );
	}

	/**
	 * Source metadata presence does not establish retained answer history.
	 *
	 * @return array
	 */
	public static function incomplete_submissions(): array {
		return array(
			'missing answers'                          => array( null, true, 'Unsupported historical data: a question grade has no saved answer. This cannot be repaired automatically.', 100.0 ),
			'empty answers'                            => array( array(), true, 'Unsupported historical data: a question grade has no saved answer. This cannot be repaired automatically.', 100.0 ),
			'missing answers and questions'            => array( null, false, 'Unsupported historical data: a question grade has no saved answer. This cannot be repaired automatically.', 100.0 ),
			'malformed answers'                        => array( 'broken answer map', true, 'Unsupported historical data: saved answers are missing or malformed. This cannot be repaired automatically.', 100.0 ),
			'unreadable answers and unsupported grade' => array(
				'broken answer map',
				true,
				'Unsupported historical data: the overall quiz grade is outside the supported decimal range. This cannot be repaired automatically.',
				null,
				false,
				'1000',
			),
			'answers only on later duplicate'          => array(
				null,
				true,
				'Unsupported historical data: a question grade has no saved answer. This cannot be repaired automatically.',
				100.0,
				true,
			),
		);
	}

	/**
	 * Malformed siblings must not hide a recorded grade or supported linked answers.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 * @dataProvider mixed_answer_entries
	 * @param int|string|null $invalid_key Malformed question key, or null to use a real question with a malformed value.
	 * @param mixed           $invalid_value Malformed answer value or scalar belonging to an invalid key.
	 * @param string          $message Expected unsupported-answer diagnostic.
	 * @param array           $additional_points Points for other valid answers.
	 * @param array           $expected_additional_points Supported integer points, keyed by their fixture position.
	 */
	public function testRun_MixedAnswerEntriesWereStored_PreservesSupportedHistory(
		$invalid_key,
		$invalid_value,
		string $message,
		array $additional_points = array(),
		array $expected_additional_points = array()
	): void {
		global $wpdb;
		[ $student_id, , $quiz_id ] = $this->create_quiz_data( 2 + count( $additional_points ) );
		$comment_id                 = ( new Comments_Based_Submission_Repository() )->get( $quiz_id, $student_id )->get_id();
		$question_ids               = array_keys( get_comment_meta( $comment_id, 'quiz_answers', true ) );
		sort( $question_ids, SORT_NUMERIC );
		$question_id      = $question_ids[0];
		$invalid_key      = $invalid_key ?? $question_ids[1];
		$answers          = array(
			$question_id => 'supported answer',
			$invalid_key => $invalid_value,
		);
		$grades           = array(
			$question_id => 7,
			$invalid_key => 3,
		);
		$feedback         = array(
			$question_id => 'supported feedback',
			$invalid_key => 'retained unsupported feedback',
		);
		$expected_answers = array(
			array(
				'question_id' => $question_id,
				'value'       => 'supported answer',
			),
		);
		$expected_grades  = array(
			array(
				'question_id' => $question_id,
				'points'      => 7,
				'feedback'    => 'supported feedback',
			),
		);
		foreach ( $additional_points as $index => $points ) {
			$additional_id              = $question_ids[ $index + 2 ];
			$answers[ $additional_id ]  = 'range answer';
			$grades[ $additional_id ]   = $points;
			$feedback[ $additional_id ] = 'range feedback';
			$expected_answers[]         = array(
				'question_id' => $additional_id,
				'value'       => 'range answer',
			);
		}
		foreach ( $expected_additional_points as $index => $points ) {
			$expected_grades[] = array(
				'question_id' => $question_ids[ $index + 2 ],
				'points'      => $points,
				'feedback'    => 'range feedback',
			);
		}
		update_comment_meta( $comment_id, 'grade', '100' );
		update_comment_meta( $comment_id, 'quiz_answers', $answers );
		update_comment_meta( $comment_id, 'quiz_grades', $grades );
		update_comment_meta( $comment_id, 'quiz_answers_feedback', $feedback );
		$before = get_comment_meta( $comment_id );
		update_option( Migration_Job_Scheduler::COMPLETED_OPTION_NAME, true );
		$validation = new Quiz_Submission_Validation();

		$this->migration->run( false );
		$validation->run();
		$errors       = $validation->get_errors();
		$inspection   = $validation->inspect( $quiz_id, $student_id );
		$preview      = ( new \Sensei_Progress_Recovery_Preview() )->inspect( 'quiz', $quiz_id, $student_id, 'comments' );
		$before_retry = array();
		foreach ( array( 'sensei_lms_quiz_submissions', 'sensei_lms_quiz_answers', 'sensei_lms_quiz_grades' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Compare persisted IDs and values across an insert-only retry.
			$before_retry[ $table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $wpdb->prefix . $table ), ARRAY_A );
		}

		update_option( Quiz_Migration::LAST_COMMENT_ID_OPTION_NAME, $this->initial_comment_id );
		$this->migration->run( false );

		$after_retry = array();
		foreach ( array_keys( $before_retry ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read each destination again instead of using repository caches.
			$after_retry[ $table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $wpdb->prefix . $table ), ARRAY_A );
		}
		wp_cache_delete( $comment_id, 'comment_meta' );

		foreach ( array( 'tables', 'comments' ) as $store ) {
			self::assertSame( 100.0, $inspection[ $store ]['final_grade'] ?? null, 'The recorded overall grade must survive malformed answer history.' );
			self::assertSame( $expected_answers, $inspection[ $store ]['answers'] ?? array(), 'Only the valid saved answer should remain in the normalized copy.' );
			self::assertSame( $expected_grades, $inspection[ $store ]['grades'] ?? array(), 'Only supported points and feedback may be copied.' );
		}
		self::assertContains(
			$message,
			array_map(
				static function ( $error ): string {
					return $error->get_message();
				},
				$errors
			),
			'Full validation must report the skipped answer entry.'
		);
		self::assertContains(
			$message,
			array_map(
				static function ( $error ): string {
					return $error->get_message();
				},
				$inspection['errors']
			),
			'Targeted inspection must report the same unsupported entry.'
		);
		self::assertStringContainsString( $message, implode( ' ', $this->migration->get_errors() ), 'Migration must report what remains only in comments.' );
		self::assertTrue( $inspection['unresolved'], 'A partial supported copy must remain unresolved.' );
		self::assertSame( 'unresolved', $preview['records'][0]['submission']['status'], 'Preview must retain the unsupported-history guard.' );
		self::assertSame( array(), $preview['records'][0]['submission']['changes'], 'Preview must not propose an automatic repair.' );
		self::assertSame( $before, get_comment_meta( $comment_id ), 'Every original answer, grade and feedback value must remain unchanged.' );
		self::assertSame( $before_retry, $after_retry, 'Retry must preserve every destination row, value and ID.' );
		self::assertSame( array(), iterator_to_array( Validation_Records::get_answers_without_submissions() ), 'Copied answers must retain real submission links.' );
		self::assertSame( array(), iterator_to_array( Validation_Records::get_grades_without_answers() ), 'Skipped answers must not create dependent grade rows.' );
	}

	/**
	 * Invalid answer values and identities need independent entry classification.
	 *
	 * @return array
	 */
	public static function mixed_answer_entries(): array {
		return array(
			'malformed value'       => array( null, array( 'nested' ), 'Unsupported historical data: saved answers are missing or malformed. This cannot be repaired automatically.' ),
			'nonnumeric key'        => array( 'broken', 'scalar answer', 'Unsupported historical data: a saved answer has an invalid question ID. This cannot be repaired automatically.' ),
			'zero key'              => array( 0, 'scalar answer', 'Unsupported historical data: a saved answer has an invalid question ID. This cannot be repaired automatically.' ),
			'question points range' => array(
				null,
				array( 'nested' ),
				'Unsupported historical data: question points are outside the supported integer range. This cannot be repaired automatically.',
				array( '2147483648', '2147483647.75', '-2147483648.75', '1e309' ),
				array(
					1 => 2147483647,
					2 => -2147483648,
				),
			),
		);
	}

	/**
	 * Question data needs real answer links and points; other valid children still migrate.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 * @dataProvider unsupported_question_data
	 * @param bool        $has_answer Whether the second answer survives.
	 * @param string|false|null $points Stored second-question points, or null when absent.
	 * @param mixed       $feedback Stored second-question feedback.
	 * @param string[]    $expected_messages Expected unresolved source diagnostics.
	 * @param array       $expected_grades Expected copied points and feedback.
	 */
	public function testRun_QuestionDataWasStored_PreservesSupportedFieldsAndReportsIncompleteCopies(
		bool $has_answer,
		$points,
		$feedback,
		array $expected_messages,
		array $expected_grades
	): void {
		[ $student_id, , $quiz_id ] = $this->create_quiz_data( 2 );
		$comment_id                 = ( new Comments_Based_Submission_Repository() )->get( $quiz_id, $student_id )->get_id();
		$answers                    = get_comment_meta( $comment_id, 'quiz_answers', true );
		$question_ids               = array_keys( $answers );
		$question_id                = $question_ids[0];
		$second_id                  = $question_ids[1];
		$comment_id                 = ( new Comments_Based_Submission_Repository() )->get( $quiz_id, $student_id )->get_id();
		$grades                     = array( $question_id => 7 );
		if ( ! $has_answer ) {
			unset( $answers[ $second_id ] );
		}
		if ( null !== $points ) {
			$grades[ $second_id ] = $points;
		}
		$expected_copies = array();
		foreach ( $expected_grades as $index => $expected_grade ) {
			$expected_copies[] = array_merge( array( 'question_id' => $question_ids[ $index ] ), $expected_grade );
		}
		update_comment_meta( $comment_id, 'quiz_answers', $answers );
		update_comment_meta( $comment_id, 'quiz_grades', $grades );
		update_comment_meta( $comment_id, 'quiz_answers_feedback', array( $second_id => $feedback ) );
		$before = get_comment_meta( $comment_id );
		update_option( Migration_Job_Scheduler::COMPLETED_OPTION_NAME, true );
		$validation = new Quiz_Submission_Validation();

		$this->migration->run( false );
		$validation->run();
		$messages   = array_map(
			static function ( $error ): string {
				return $error->get_message();
			},
			$validation->get_errors()
		);
		$inspection = $validation->inspect( $quiz_id, $student_id );
		$preview    = ( new \Sensei_Progress_Recovery_Preview() )->inspect( 'quiz', $quiz_id, $student_id, 'comments' );
		$submission = ( new Tables_Based_Submission_Repository( $GLOBALS['wpdb'] ) )->get( $quiz_id, $student_id );
		$copied     = array_map(
			static function ( $grade ): array {
				return array(
					'question_id' => $grade->get_question_id(),
					'points'      => $grade->get_points(),
					'feedback'    => $grade->get_feedback(),
				);
			},
			( new Tables_Based_Grade_Repository( $GLOBALS['wpdb'] ) )->get_all( $submission->get_id() )
		);
		wp_cache_delete( $comment_id, 'comment_meta' );

		self::assertSame( $expected_copies, $copied, 'Supported points and feedback must survive without coercing unrepresentable feedback.' );
		self::assertSame( $before, get_comment_meta( $comment_id ), 'Unsupported source data must survive intact.' );
		self::assertSame( $expected_messages, $messages, 'Full validation must report incomplete copies without warning about empty feedback.' );
		self::assertSame( empty( $expected_messages ), empty( $this->migration->get_errors() ), 'Migration must report unrepresentable fields without rejecting supported scalar feedback.' );
		self::assertSame( ! empty( $expected_messages ), $inspection['unresolved'], 'Targeted inspection must retain the incomplete-copy diagnostic.' );
		self::assertSame( $expected_messages ? 'unresolved' : 'equivalent', $preview['records'][0]['submission']['status'], 'Preview must expose incomplete copies without crashing.' );
		self::assertSame( array(), $preview['records'][0]['submission']['changes'], 'Neither unresolved feedback nor matching scalar feedback should produce a copy proposal.' );
		self::assertSame( array(), iterator_to_array( Validation_Records::get_grades_without_answers() ), 'No copied grade may lose its real answer link.' );
	}

	/**
	 * Question data that is supported or needs an incomplete-copy diagnostic.
	 *
	 * @return array
	 */
	public static function unsupported_question_data(): array {
		$grade_without_feedback = array(
			'points'   => 7,
			'feedback' => null,
		);

		return array(
			'legacy false points'           => array(
				true,
				false,
				null,
				array(),
				array(
					$grade_without_feedback,
					array(
						'points'   => 0,
						'feedback' => null,
					),
				),
			),
			'grade without answer'          => array(
				false,
				'2',
				'retained feedback',
				array(
					'Unsupported historical data: a question grade has no saved answer. This cannot be repaired automatically.',
					'Unsupported historical data: question feedback requires numeric points and a saved answer. This cannot be repaired automatically.',
					'Number of gradings does not match.',
					'Grades missing in tables based grades.',
				),
				array( $grade_without_feedback ),
			),
			'empty feedback without answer' => array(
				false,
				'2',
				'',
				array(
					'Unsupported historical data: a question grade has no saved answer. This cannot be repaired automatically.',
					'Number of gradings does not match.',
					'Grades missing in tables based grades.',
				),
				array( $grade_without_feedback ),
			),
			'empty feedback without points' => array(
				true,
				null,
				'',
				array(),
				array( $grade_without_feedback ),
			),
			'null feedback without points'  => array(
				true,
				null,
				null,
				array(),
				array( $grade_without_feedback ),
			),
			'feedback without points'       => array(
				true,
				null,
				'retained feedback',
				array( 'Unsupported historical data: question feedback requires numeric points and a saved answer. This cannot be repaired automatically.' ),
				array( $grade_without_feedback ),
			),
			'invalid question points'       => array(
				true,
				'NAN',
				'retained feedback',
				array(
					'Unsupported historical data: question points are invalid. This cannot be repaired automatically.',
					'Unsupported historical data: question feedback requires numeric points and a saved answer. This cannot be repaired automatically.',
				),
				array( $grade_without_feedback ),
			),
			'nested feedback value'         => array(
				true,
				'7',
				array( 'historical' => 'nested feedback' ),
				array( 'Unsupported historical data: question feedback is malformed. This cannot be repaired automatically.' ),
				array( $grade_without_feedback, $grade_without_feedback ),
			),
			'numeric scalar feedback'       => array(
				true,
				'7',
				25,
				array(),
				array(
					$grade_without_feedback,
					array(
						'points'   => 7,
						'feedback' => '25',
					),
				),
			),
		);
	}

	/**
	 * Validation and preview use the selected comment and metadata despite later duplicates.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 */
	public function testRun_DuplicateSourceRowsWereStored_ValidatesLowestIdSubmission(): void {
		[ $student_id, $lesson_id, $quiz_id ] = $this->create_quiz_data();
		$comment_id                           = ( new Comments_Based_Submission_Repository() )->get( $quiz_id, $student_id )->get_id();
		add_comment_meta( $comment_id, 'grade', '98.76' );
		add_comment_meta( $comment_id, 'quiz_answers', 'malformed later metadata' );
		$duplicate_id = wp_insert_comment(
			array(
				'comment_post_ID'  => $lesson_id,
				'user_id'          => $student_id,
				'comment_type'     => 'sensei_lesson_status',
				'comment_approved' => 'passed',
			)
		);
		update_comment_meta( $duplicate_id, 'grade', 'NAN' );
		update_comment_meta( $duplicate_id, 'quiz_answers', 'malformed later comment' );
		$comment_ids = array( $comment_id, $duplicate_id );
		$before      = array_map( 'get_comment_meta', $comment_ids );
		update_option( Migration_Job_Scheduler::COMPLETED_OPTION_NAME, true );
		$validation = new Quiz_Submission_Validation();

		$this->migration->run( false );
		$validation->run();
		$errors     = $validation->get_errors();
		$inspection = $validation->inspect( $quiz_id, $student_id );
		$preview    = ( new \Sensei_Progress_Recovery_Preview() )->inspect( 'quiz', $quiz_id, $student_id, 'comments' );
		foreach ( $comment_ids as $source_id ) {
			wp_cache_delete( $source_id, 'comment_meta' );
		}

		self::assertSame( array(), $this->migration->get_errors(), 'Later source rows must not invalidate the selected quiz history.' );
		self::assertSame( array(), $errors, 'Full validation must compare the lowest-ID source without duplicate errors.' );
		self::assertSame( $comment_id, $inspection['comments']['id'], 'Targeted inspection must use the selected progress comment.' );
		self::assertSame( 12.34, $inspection['tables']['final_grade'], 'Later metadata must not replace the selected final grade.' );
		self::assertFalse( $inspection['unresolved'], 'Later source data must not make the selected submission unresolved.' );
		self::assertSame( 'equivalent', $preview['records'][0]['submission']['status'], 'Preview must compare the selected submission instead of treating source duplicates as ambiguous.' );
		self::assertSame( $before, array_map( 'get_comment_meta', $comment_ids ), 'Every source comment and metadata value must remain unchanged.' );
	}

	/**
	 * Migration refreshes cached quiz data when filling missing answers or grades.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 * @dataProvider partial_quizzes
	 */
	public function testRun_PartialQuizCached_InsertsMissingData( array $missing_tables, string $retained_table ): void {
		/* Arrange. */
		global $wpdb;
		list( $user_id, $lesson_id, $quiz_id, , $answers, $grades, $feedback ) = $this->create_migrated_quiz_data( 2 );

		// phpcs:disable WordPress.DB -- Model saved parents with missing quiz data and verify persisted IDs.
		$wpdb->update( $wpdb->prefix . 'sensei_lms_quiz_submissions', array( 'final_grade' => 98.76 ), array( 'quiz_id' => $quiz_id ) );

		$retained_ids = $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}{$retained_table} ORDER BY id" );
		foreach ( $missing_tables as $table ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}{$table} WHERE question_id = %d", array_key_last( $answers ) ) );
		}

		// Replace fixture caches with the partial data before migration.
		$this->set_progress_storage_mode( 'tables' );
		foreach ( array( 'sensei_answers_', 'quiz_grades_', 'sensei_answers_feedback_' ) as $prefix ) {
			delete_transient( $prefix . $user_id . '_' . $lesson_id );
		}
		Sensei()->quiz->get_user_answers( $lesson_id, $user_id );
		Sensei()->quiz->get_user_grades( $lesson_id, $user_id );
		Sensei()->quiz->get_user_answers_feedback( $lesson_id, $user_id );

		// Restore the existing row without refreshing its cached miss.
		$submission = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}sensei_lms_quiz_submissions", ARRAY_A );
		$repository = new Tables_Based_Submission_Repository( $wpdb );
		$repository->delete( $repository->get( $quiz_id, $user_id ) );
		$repository->get( $quiz_id, $user_id );
		$wpdb->insert( $wpdb->prefix . 'sensei_lms_quiz_submissions', $submission );

		/* Act. */
		$this->migration->run( false );

		/* Assert. */
		$this->assertSame( $answers, Sensei()->quiz->get_user_answers( $lesson_id, $user_id ), 'Public reads should include the restored answers.' );
		$this->assertSame( $grades, Sensei()->quiz->get_user_grades( $lesson_id, $user_id ), 'Public reads should include the restored grades.' );
		$this->assertSame( $feedback, Sensei()->quiz->get_user_answers_feedback( $lesson_id, $user_id ), 'Public reads should include the restored feedback.' );
		$final_grade = $wpdb->get_var( $wpdb->prepare( "SELECT final_grade FROM {$wpdb->prefix}sensei_lms_quiz_submissions WHERE quiz_id = %d", $quiz_id ) );
		$this->assertSame( '98.76', $final_grade, 'Missing quiz data should migrate without overwriting the existing final grade.' );
		$this->assertSame( $retained_ids, $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}{$retained_table} ORDER BY id" ), 'Previously saved records should retain their IDs.' );
		// phpcs:enable WordPress.DB
	}

	/**
	 * Writes can stop after the submission or after an answer.
	 *
	 * @return array Missing data and the parent table whose IDs must survive.
	 */
	public static function partial_quizzes(): array {
		return array(
			'answer and grade missing' => array( array( 'sensei_lms_quiz_grades', 'sensei_lms_quiz_answers' ), 'sensei_lms_quiz_submissions' ),
			'grade missing'            => array( array( 'sensei_lms_quiz_grades' ), 'sensei_lms_quiz_answers' ),
		);
	}

	/**
	 * A source grade must not be attached to a different preserved answer.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 */
	public function testRun_ExistingAnswerMismatched_SkipsGradeAndReportsConflict(): void {
		/* Arrange. */
		global $wpdb;
		list( $user_id, $lesson_id, , $question_id ) = $this->create_migrated_quiz_data();
		$this->set_progress_storage_mode( 'comments-only' );
		Sensei()->quiz->save_user_answers( array( $question_id => 'Source answer B' ), array(), $lesson_id, $user_id );
		Sensei()->quiz->set_user_grades( array( $question_id => 7 ), $lesson_id, $user_id );
		$this->restore_progress_storage_mode();

		// phpcs:disable WordPress.DB -- Model a preserved answer that differs from the migration source.
		$wpdb->query( "DELETE FROM {$wpdb->prefix}sensei_lms_quiz_grades" );
		$expected_answer = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}sensei_lms_quiz_answers", ARRAY_A );

		/* Act. */
		$this->migration->run( false );

		/* Assert. */
		$this->assertSame( $expected_answer, $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}sensei_lms_quiz_answers", ARRAY_A ), 'The preserved answer and its ID must remain unchanged.' );
		$this->assertSame( array(), $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}sensei_lms_quiz_grades", ARRAY_A ), 'A grade for a different source answer must not be inserted.' );
		// phpcs:enable WordPress.DB
		$this->assertSame(
			array( sprintf( 'Quiz answer conflict for submission ID %1$d and question ID %2$d: the saved answer differs from the source answer.', $expected_answer['submission_id'], $expected_answer['question_id'] ) ),
			$this->migration->get_errors(),
			'The mismatched answer must be reported as a migration conflict.'
		);
	}

	/**
	 * Failed parent inserts must not attach grades through existing or stale IDs.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 * @dataProvider failing_quiz_inserts
	 */
	public function testRun_QuizInsertFailed_DoesNotInsertGradesUsingExistingIds( string $table ): void {
		global $wpdb;
		$this->create_migrated_quiz_data();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "DELETE FROM {$wpdb->prefix}sensei_lms_quiz_grades" );

		$this->with_failed_insert(
			$wpdb->prefix . $table,
			function () {
				$this->migration->run( false );
			}
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( array(), $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}sensei_lms_quiz_grades", ARRAY_A ), 'A failed insert must not attach grades to an existing parent.' );
		$this->assertStringContainsString( 'sensei_missing_progress_table', implode( ' ', $this->migration->get_errors() ), 'The insert failure should be reported.' );
	}

	/**
	 * Submission and answer failures must each stop dependent grade writes.
	 *
	 * @return array Parent tables whose inserts must fail.
	 */
	public static function failing_quiz_inserts(): array {
		return array(
			'submission insert failed' => array( 'sensei_lms_quiz_submissions' ),
			'answer insert failed'     => array( 'sensei_lms_quiz_answers' ),
		);
	}

	/**
	 * Reaching the time budget preserves forward progress for the next batch.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Quiz_Migration::run
	 */
	public function testRun_TimeExceeded_AdvancesCursorToLastProcessedComment(): void {
		/* Arrange. */
		$this->create_quiz_data();
		$this->create_quiz_data();
		$this->create_quiz_data();

		update_option( Quiz_Migration::LAST_COMMENT_ID_OPTION_NAME, 0 );

		$migration = new Quiz_Migration( 100 );
		// Set a zero time budget so it stops after the first comment.
		$migration->set_time_budget( 0.0 );

		/* Act. */
		$migration->run( false );

		/* Assert. */
		// Cursor should have advanced to the first processed comment,
		// guaranteeing forward progress even when time is exceeded.
		$cursor = (int) get_option( Quiz_Migration::LAST_COMMENT_ID_OPTION_NAME );
		$this->assertGreaterThan( 0, $cursor );
	}

	/**
	 * Create source comments without also populating the migration destination.
	 *
	 * @param int $question_count Number of questions to create.
	 * @return array Quiz fixture IDs and source values.
	 */
	private function create_quiz_data( int $question_count = 1 ) {
		$user_id      = 1;
		$lesson_id    = $this->factory->lesson->create();
		$quiz_id      = $this->factory->quiz->create(
			array(
				'post_parent' => $lesson_id,
				'meta_input'  => array(
					'_quiz_lesson' => $lesson_id,
				),
			)
		);
		$question_ids = $this->factory->question->create_many( $question_count, array( 'quiz_id' => $quiz_id ) );
		$question_id  = $question_ids[0];
		$answers      = $this->factory->generate_user_quiz_answers( $quiz_id );
		$grades       = $this->factory->generate_user_quiz_grades( $answers );
		$feedback     = $this->factory->generate_user_answers_feedback( $quiz_id );

		$this->set_progress_storage_mode( 'comments-only' );
		try {
			Sensei()->quiz->save_user_answers( $answers, array(), $lesson_id, $user_id );
			Sensei()->quiz->set_user_grades( $grades, $lesson_id, $user_id );
			Sensei()->quiz->save_user_answers_feedback( $feedback, $lesson_id, $user_id );
			Sensei_Utils::sensei_grade_quiz( $quiz_id, 12.34, $user_id );
		} finally {
			$this->restore_progress_storage_mode();
		}

		return array( $user_id, $lesson_id, $quiz_id, $question_id, $answers, $grades, $feedback );
	}

	/**
	 * Store fixed question data and a historical overall grade in comments.
	 *
	 * @param string|null $source_grade Stored grade, or null to omit its metadata.
	 * @return array Student, quiz, question and source comment IDs.
	 */
	private function create_quiz_with_historical_grade( ?string $source_grade ): array {
		[ $student_id, , $quiz_id, $question_id ] = $this->create_quiz_data();
		$comment_id                               = ( new Comments_Based_Submission_Repository() )->get( $quiz_id, $student_id )->get_id();
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- Match the legacy quiz metadata encoding.
		update_comment_meta( $comment_id, 'quiz_answers', array( $question_id => base64_encode( serialize( 'supported answer' ) ) ) );
		update_comment_meta( $comment_id, 'quiz_grades', array( $question_id => 7 ) );
		update_comment_meta( $comment_id, 'quiz_answers_feedback', array( $question_id => base64_encode( serialize( 'supported feedback' ) ) ) );
		// phpcs:enable
		if ( null === $source_grade ) {
			delete_comment_meta( $comment_id, 'grade' );
		} else {
			update_comment_meta( $comment_id, 'grade', $source_grade );
		}

		return array( $student_id, $quiz_id, $question_id, $comment_id );
	}

	/**
	 * Check the persisted bundle independently of the validator's interpretation.
	 *
	 * @param int        $quiz_id Quiz ID.
	 * @param int        $student_id Student ID.
	 * @param int        $question_id Question ID.
	 * @param float|null $final_grade Expected overall grade.
	 */
	private function assert_supported_quiz_data( int $quiz_id, int $student_id, int $question_id, ?float $final_grade ): void {
		self::assertSame(
			array(
				'submission' => array(
					'quiz_id'     => $quiz_id,
					'user_id'     => $student_id,
					'final_grade' => $final_grade,
				),
				'answers'    => array(
					array(
						'question_id' => $question_id,
						'value'       => 'supported answer',
					),
				),
				'grades'     => array(
					array(
						'question_id' => $question_id,
						'points'      => 7,
						'feedback'    => 'supported feedback',
					),
				),
			),
			$this->get_quiz_data( $quiz_id, $student_id ),
			'The copied overall grade, answer, question points and feedback must retain their supported values.'
		);
	}

	/**
	 * Populate both stores, then rewind the migration for another pass.
	 *
	 * @param int $question_count Number of questions to create.
	 * @return array Quiz fixture IDs and source values.
	 */
	private function create_migrated_quiz_data( int $question_count = 1 ): array {
		$fixture = $this->create_quiz_data( $question_count );
		$this->migration->run( false );
		update_option( Quiz_Migration::LAST_COMMENT_ID_OPTION_NAME, $this->initial_comment_id );

		return $fixture;
	}

	private function get_quiz_data( int $quiz_id, int $user_id ) {
		global $wpdb;

		$submission_repository = new Tables_Based_Submission_Repository( $wpdb );
		$answer_repository     = new Tables_Based_Answer_Repository( $wpdb );
		$grade_repository      = new Tables_Based_Grade_Repository( $wpdb );

		$submission = $submission_repository->get( $quiz_id, $user_id );
		if ( ! $submission ) {
			return array();
		}

		$quiz_data = array(
			'submission' => array(
				'quiz_id'     => $submission->get_quiz_id(),
				'user_id'     => $submission->get_user_id(),
				'final_grade' => $submission->get_final_grade(),
			),
		);

		$answers = $answer_repository->get_all( $submission->get_id() );
		foreach ( $answers as $answer ) {
			$quiz_data['answers'][] = array(
				'question_id' => $answer->get_question_id(),
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
				'value'       => maybe_unserialize( base64_decode( $answer->get_value() ) ),
			);
		}

		$grades = $grade_repository->get_all( $submission->get_id() );
		foreach ( $grades as $grade ) {
			$quiz_data['grades'][] = array(
				'question_id' => $grade->get_question_id(),
				'points'      => $grade->get_points(),
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
				'feedback'    => maybe_unserialize( base64_decode( $grade->get_feedback() ) ),
			);
		}

		return $quiz_data;
	}

	private function cleanup_custom_tables() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "DELETE FROM {$wpdb->prefix}sensei_lms_progress" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}sensei_lms_quiz_grades" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}sensei_lms_quiz_answers" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}sensei_lms_quiz_submissions" );
		// phpcs:enable
	}
}
