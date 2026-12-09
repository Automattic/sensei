<?php

require_once SENSEI_TEST_FRAMEWORK_DIR . '/trait-sensei-progress-insert-failure-helpers.php';

class Sensei_Class_Grading_Test extends WP_UnitTestCase {
	use Sensei_Progress_Insert_Failure_Helpers;
	use Sensei_Test_Login_Helpers;
	use Sensei_Test_Redirect_Helpers;
	use Sensei_HPPS_Helpers;

	/**
	 * Setup function
	 *
	 * This function sets up the lessons, quizes and their questions. This function runs before
	 * every single test in this class
	 */
	public function setUp(): void {
		parent::setUp();

		$query_service_factory = new \Sensei\Internal\Services\Progress_Query_Service_Factory( Sensei()->progress_storage_configuration );

		Sensei()->grading = Sensei_Grading::create_with_dependencies(
			'',
			$query_service_factory->create_grading_listing_service(),
			$query_service_factory->create_aggregation_service(),
			$query_service_factory->create_grading_stats_service()
		);

		$this->factory = new Sensei_Factory();
	}

	public function tearDown(): void {
		$this->restore_progress_insert_failure();
		$this->restore_progress_storage_mode();

		parent::tearDown();
		$this->factory->tearDown();
	}

	/**
	 * Testing the quiz class to make sure it is loaded
	 */
	public function testClassInstance() {
		// setup the test
		// test if the global sensei quiz class is loaded
		$this->assertTrue( isset( Sensei()->grading ), 'Sensei Grading class is not loaded' );
	}

	/**
	 * Tests that the Grade link keeps the quiz ID even when quiz post queries
	 * are filtered to another language, as multilingual plugins do in a
	 * secondary admin language.
	 *
	 * @covers Sensei_Grading_Main::get_row_data
	 */
	public function testGetRowData_QuizQueryFilteredToAnotherLanguage_BuildsGradeLinkWithQuizId(): void {
		/* Arrange. */
		$user_id   = $this->factory->user->create();
		$lesson_id = $this->factory->lesson->create();
		$quiz_id   = $this->factory->quiz->create( array( 'post_parent' => $lesson_id ) );
		update_post_meta( $lesson_id, '_lesson_quiz', $quiz_id );

		// Simulate a multilingual plugin filtering quiz post queries to another language.
		$language_filter = function ( $where, $query ) {
			if ( 'quiz' === $query->get( 'post_type' ) ) {
				$where .= ' AND 1=0';
			}
			return $where;
		};
		add_filter( 'posts_where', $language_filter, 10, 2 );

		$grading_main = new Sensei_Grading_Main( array( 'view' => 'ungraded' ) );
		$item         = new \Sensei\Internal\Services\Grading_Item( 'ungraded', $user_id, $lesson_id, current_time( 'mysql' ), null );

		/* Act. */
		$method = new ReflectionMethod( Sensei_Grading_Main::class, 'get_row_data' );
		Sensei_Unit_Tests_Bootstrap::make_reflection_accessible( $method );
		$row = $method->invoke( $grading_main, $item );

		/* Clean up & Assert. */
		remove_filter( 'posts_where', $language_filter );
		$this->assertStringContainsString( 'quiz_id=' . $quiz_id, $row['action'], 'The Grade link should carry the quiz ID even when quiz queries are language filtered.' );
	}

	/**
	 * The Course column links to the grading list of the lesson's course.
	 *
	 * @covers Sensei_Grading_Main::get_row_data
	 */
	public function testGetRowData_WhenLessonHadCourse_LinksCourseColumnToCourse(): void {
		/* Arrange. */
		$course       = $this->factory->get_course_with_lessons( array( 'question_count' => 0 ) );
		$user_id      = $this->factory->user->create();
		$grading_main = new Sensei_Grading_Main( array( 'view' => 'ungraded' ) );
		$item         = new \Sensei\Internal\Services\Grading_Item( 'ungraded', $user_id, $course['lesson_ids'][0], current_time( 'mysql' ), null );
		$method       = new ReflectionMethod( Sensei_Grading_Main::class, 'get_row_data' );
		Sensei_Unit_Tests_Bootstrap::make_reflection_accessible( $method );

		/* Act. */
		$row = $method->invoke( $grading_main, $item );

		/* Assert. */
		$expected = '<a href="' . admin_url( 'admin.php' ) . '?page=sensei_grading&amp;course_id=' . $course['course_id'] . '">' . get_the_title( $course['course_id'] ) . '</a>';
		$this->assertEqualHTML( $expected, $row['course'] );
	}

	/**
	 * Tests that prepare_items() applies sensei_count_statuses_args
	 * restrictions to listing rows for tables-based storage.
	 *
	 * @covers Sensei_Grading_Main::prepare_items
	 */
	public function testPrepareItems_TablesBasedWithCountStatusesArgsRestriction_RestrictsListingRows(): void {
		/* Arrange. */
		global $wpdb;
		$user_id    = $this->factory->user->create();
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many(
			2,
			[ 'meta_input' => [ '_lesson_course' => $course_id ] ]
		);

		$table = $wpdb->prefix . 'sensei_lms_progress';
		$now   = current_time( 'mysql' );
		foreach ( $lesson_ids as $lid ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Test helper.
			$wpdb->insert(
				$table,
				[
					'post_id'    => $lid,
					'user_id'    => $user_id,
					'type'       => 'lesson',
					'status'     => 'in-progress',
					'started_at' => $now,
					'created_at' => $now,
					'updated_at' => $now,
				],
				[ '%d', '%d', '%s', '%s', '%s', '%s', '%s' ]
			);
		}

		// Simulate teacher restriction: only allow the first lesson.
		$restrict_filter = function ( $args ) use ( $lesson_ids ) {
			$args['post__in'] = [ $lesson_ids[0] ];
			return $args;
		};
		add_filter( 'sensei_count_statuses_args', $restrict_filter );

		try {
			$this->login_as_admin();
			$service      = new \Sensei\Internal\Services\Tables_Based_Grading_Listing_Service( $wpdb );
			$grading_main = new Sensei_Grading_Main( [ 'view' => 'all' ], $service );

			/* Act. */
			$grading_main->prepare_items();

			/* Assert. */
			$this->assertCount( 1, $grading_main->items, 'Listing should only show items for the allowed lesson.' );
			$this->assertSame( $lesson_ids[0], $grading_main->items[0]->lesson_id, 'Listing item should be for the restricted lesson.' );
		} finally {
			remove_filter( 'sensei_count_statuses_args', $restrict_filter );
		}
	}

	/**
	 * Teacher course selections must have matching listing rows and status counters.
	 *
	 * @covers Sensei_Grading_Main::get_views
	 */
	public function testGetViews_TeacherCourseSelected_CountsOnlySelectedCourse(): void {
		$this->maybe_enable_hpps_tables_repository();
		$previous_grading = Sensei()->grading;
		$teacher          = $this->get_user_by_role( 'teacher' );
		$student          = $this->factory->user->create();
		$courses          = $this->factory->course->create_many( 2, array( 'post_author' => $teacher ) );
		foreach ( $courses as $course ) {
			$lesson   = $this->factory->lesson->create(
				array(
					'post_author' => $teacher,
					'meta_input'  => array( '_lesson_course' => $course ),
				)
			);
			$progress = Sensei()->lesson_progress_repository->create( $lesson, $student );
			$progress->complete();
			Sensei()->lesson_progress_repository->save( $progress );
		}
		// Exercise the fallback counters even when HPPS can reuse listing counts.
		add_filter(
			'sensei_grading_count_statuses',
			static function ( $args ) {
				return $args;
			}
		);
		set_current_screen( 'sensei-lms_page_sensei_grading' );
		$this->login_as( $teacher );
		$factory          = new \Sensei\Internal\Services\Progress_Query_Service_Factory( Sensei()->progress_storage_configuration );
		$listing          = $factory->create_grading_listing_service();
		Sensei()->grading = Sensei_Grading::create_with_dependencies( '', $listing, $factory->create_aggregation_service(), $factory->create_grading_stats_service() );
		$table            = new Sensei_Grading_Main(
			array(
				'course_id' => $courses[0],
				'view'      => 'all',
			),
			$listing
		);

		try {
			$table->prepare_items();
			$actual = $table->get_views();

			self::assertCount( 1, $table->items, 'Only the selected course should have a listing row.' );
			self::assertSame( 'All (1)', wp_strip_all_tags( $actual['all'] ), 'The counter must match the selected course rather than all teacher courses.' );
		} finally {
			Sensei()->grading = $previous_grading;
			$this->maybe_reset_hpps_repository();
		}
	}

	/**
	 * Tests that the ungraded quiz count is not displayed in the Grading menu.
	 *
	 * @covers Sensei_Grading::grading_admin_menu
	 */
	public function testGradingAdminMenuTitleWithoutIndicator() {
		if ( self::is_hpps_tables_mode() ) {
			$this->enable_hpps_tables_repository();
		}

		$user_id    = $this->factory->user->create();
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many( 5 );

		foreach ( $lesson_ids as $lesson_id ) {
			add_post_meta( $lesson_id, '_lesson_course', $course_id );
		}

		// Lessons with quizzes: passed, failed, graded (none ungraded).
		$lessons_with_quizzes = [
			$lesson_ids[0] => 'pass',
			$lesson_ids[2] => 'fail',
			$lesson_ids[4] => 'grade',
		];
		foreach ( $lessons_with_quizzes as $lesson_id => $status ) {
			$quiz_id = $this->factory->quiz->create( [ 'post_parent' => $lesson_id ] );
			update_post_meta( $lesson_id, '_lesson_quiz', $quiz_id );
			Sensei()->lesson_progress_repository->create( $lesson_id, $user_id );
			Sensei()->quiz_submission_repository->get_or_create( $quiz_id, $user_id );
			$qp = Sensei()->quiz_progress_repository->create( $quiz_id, $user_id );
			$qp->{$status}();
			Sensei()->quiz_progress_repository->save( $qp );
		}

		// Lessons without quizzes: in-progress, complete.
		Sensei()->lesson_progress_repository->create( $lesson_ids[1], $user_id );
		$lp = Sensei()->lesson_progress_repository->create( $lesson_ids[3], $user_id );
		$lp->complete();
		Sensei()->lesson_progress_repository->save( $lp );

		$this->login_as_admin();
		Sensei()->grading->grading_admin_menu();

		global $submenu;

		$this->assertEquals( 'Grading', end( $submenu['sensei'] )[0], 'Should not have indicator when there are no ungraded quizzes' );

		// Clean up the submenu.
		unset( $submenu['sensei'] );

		if ( self::is_hpps_tables_mode() ) {
			$this->reset_hpps_repository();
		}
	}

	/**
	 * Tests that the ungraded quiz count is displayed in the Grading menu.
	 *
	 * @covers Sensei_Grading::grading_admin_menu
	 */
	public function testGradingAdminMenuTitleWithIndicator() {
		if ( self::is_hpps_tables_mode() ) {
			$this->enable_hpps_tables_repository();
		}

		$user_id    = $this->factory->user->create();
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many( 5 );

		foreach ( $lesson_ids as $lesson_id ) {
			add_post_meta( $lesson_id, '_lesson_course', $course_id, true );
		}

		$statuses = [ 'pass', 'ungrade', 'fail', 'ungrade', 'grade' ];
		foreach ( $lesson_ids as $index => $lesson_id ) {
			$quiz_id = $this->factory->quiz->create( [ 'post_parent' => $lesson_id ] );
			update_post_meta( $lesson_id, '_lesson_quiz', $quiz_id );
			Sensei()->lesson_progress_repository->create( $lesson_id, $user_id );
			Sensei()->quiz_submission_repository->get_or_create( $quiz_id, $user_id );
			$qp = Sensei()->quiz_progress_repository->create( $quiz_id, $user_id );
			$qp->{$statuses[ $index ]}();
			Sensei()->quiz_progress_repository->save( $qp );
		}

		$this->login_as_admin();
		Sensei()->grading->grading_admin_menu();

		global $submenu;

		$this->assertEquals( 'Grading <span class="awaiting-mod">2</span>', end( $submenu['sensei'] )[0], 'Should display 2 ungraded quizzes' );

		// Clean up the submenu.
		unset( $submenu['sensei'] );

		if ( self::is_hpps_tables_mode() ) {
			$this->reset_hpps_repository();
		}
	}

	/**
	 * The quiz grading title links back to the grading list of the lesson's course.
	 *
	 * @covers Sensei_Grading::grading_user_quiz_nav
	 */
	public function testGradingUserQuizNav_WhenLessonHadCourse_LinksToCourseGrading(): void {
		/* Arrange. */
		$course  = $this->factory->get_course_with_lessons( array( 'question_count' => 0 ) );
		$quiz_id = $course['quiz_ids'][0];
		update_post_meta( $quiz_id, '_quiz_lesson', $course['lesson_ids'][0] );
		$_GET['quiz_id'] = $quiz_id;

		/* Act. */
		ob_start();
		Sensei()->grading->grading_user_quiz_nav();
		$actual = ob_get_clean();

		/* Assert. */
		$expected = '<h2>
			Grading&nbsp;&nbsp;<span class="course-title">&gt;&nbsp;&nbsp;<a href="' . admin_url( 'admin.php' ) . '?page=sensei_grading&amp;course_id=' . $course['course_id'] . '">' . get_the_title( $course['course_id'] ) . '</a></span>&nbsp;&nbsp;<span class="lesson-title">&gt;&nbsp;&nbsp;<a href="' . admin_url( 'admin.php' ) . '?page=sensei_grading&amp;lesson_id=' . $course['lesson_ids'][0] . '">' . get_the_title( $course['lesson_ids'][0] ) . '</a></span>			</h2>';
		$this->assertEqualHTML( $expected, trim( $actual ) );
	}

	/**
	 * The quiz grading title of a lesson without a course links to the grading list with an empty course ID.
	 *
	 * @covers Sensei_Grading::grading_user_quiz_nav
	 */
	public function testGradingUserQuizNav_WhenLessonHadNoCourse_LinksWithEmptyCourseId(): void {
		/* Arrange. */
		$lesson_id = $this->factory->lesson->create();
		$quiz_id   = $this->factory->maybe_create_quiz_for_lesson( $lesson_id );
		update_post_meta( $quiz_id, '_quiz_lesson', $lesson_id );
		$_GET['quiz_id'] = $quiz_id;

		/* Act. */
		ob_start();
		Sensei()->grading->grading_user_quiz_nav();
		$actual = ob_get_clean();

		/* Assert. */
		$expected = '<h2>
			Grading&nbsp;&nbsp;<span class="course-title">&gt;&nbsp;&nbsp;<a href="' . admin_url( 'admin.php' ) . '?page=sensei_grading&amp;course_id"></a></span>&nbsp;&nbsp;<span class="lesson-title">&gt;&nbsp;&nbsp;<a href="' . admin_url( 'admin.php' ) . '?page=sensei_grading&amp;lesson_id=' . $lesson_id . '">' . get_the_title( $lesson_id ) . '</a></span>			</h2>';
		$this->assertEqualHTML( $expected, trim( $actual ) );
	}

	/**
	 * Multiple choice answers checked against right answers `a` and `b`.
	 *
	 * @return array
	 */
	public function providerGradeQuestionAuto_MultipleChoiceAnswerGiven_ReturnsExpectedGrade(): array {
		return array(
			'all right answers'               => array( array( 'a', 'b' ), 1 ),
			'all right answers in reverse'    => array( array( 'b', 'a' ), 1 ),
			'one right answer repeated'       => array( array( 'a', 'a' ), 0 ),
			'one right answer only'           => array( array( 'a' ), 0 ),
			'one right and one wrong answer'  => array( array( 'a', 'c' ), 0 ),
			'all right answers plus a repeat' => array( array( 'a', 'b', 'b' ), 0 ),
		);
	}

	/**
	 * Test that a multiple choice question scores only when every right answer is given.
	 *
	 * @dataProvider providerGradeQuestionAuto_MultipleChoiceAnswerGiven_ReturnsExpectedGrade
	 * @covers Sensei_Grading::grade_question_auto
	 */
	public function testGradeQuestionAuto_MultipleChoiceAnswerGiven_ReturnsExpectedGrade( array $answer, $expected ): void {
		$question_id = $this->getTestQuestion( 'multiple-choice' );
		update_post_meta( $question_id, '_question_right_answer', array( 'a', 'b' ) );

		$actual = Sensei_Grading::grade_question_auto( $question_id, 'multiple-choice', $answer );

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Data source for ::testGradeGapFillQuestionRegEx
	 *
	 * @return array
	 */
	public function gradeGapFillQuestions() {
		return array(
			'simple-partial-word-case-insensitive' => array(
				'correct|Answer|simple',
				array( 'correct|Answer|simple', 'Correct', 'answer', 'correct', 'answer|simple' ),
				array( 'r|s', '|', 'bad' ),
				false,
			),
			'complete-word-only'                   => array(
				'^correct|Answer|simple$',
				array( 'Correct', 'answer', 'correct' ),
				array( 'incorrect' ),
				false,
			),
			'simple-case-sensitive'                => array(
				'correct|Answer|simple',
				array( 'simple', 'Answer', 'correct' ),
				array( 'r|s', '|', 'Correct', 'answer' ),
				true,
			),
			// See: https://github.com/Automattic/sensei/issues/1721
			'with-forward-slash'                   => array(
				'some|text|1.4|13/4',
				array( 'some|text|1.4|13/4', 'some', 'text', '1.4', '13/4' ),
				array( 'Some', 'Text', '4|13', '4' ),
				true,
			),
			'with-several-forward-slash'           => array(
				'some|text|1.4|13/4|13//3',
				array( 'some', 'text', '1.4', '13/4', '13//3' ),
				array( 'Some', 'Text', '4|13', '4', '13' ),
				true,
			),
			'all-valid'                            => array(
				'.+',
				array( 'some', 'text', 'dinosaur', '1', '0' ),
				array(),
				false,
			),
			'all-words-ending-in-s'                => array(
				'^[a-z]+s$',
				array( 'chickens', 'precious', 'dinosaurs' ),
				array( 'pie', 'beer', 'bread', 'spacepeople', '20' ),
				false,
			),
			'all-basic-integers'                   => array(
				'^[0-9]+$',
				array( '1', 1, '200', '34' ),
				array( '2e10', '2.2', 4.4, 'monkey', '' ),
				false,
			),
			'invalid-regex'                        => array(
				'[some|text|1.4|13/4',
				array( '[some|text|1.4|13/4' ),
				array( 'Some', 'Text', '4|13', '4', 'some', 'text', '1.4', '13/4' ),
				false,
			),
		);
	}

	/**
	 * Test grade_gap_fill_question with regex patterns.
	 *
	 * @dataProvider gradeGapFillQuestions
	 * @covers Sensei_Grading::grade_gap_fill_question
	 * @since 1.9.18
	 */
	public function testGradeGapFillQuestionRegEx( $answer, $found, $not_found, $case_sensitive ) {
		// Set up question
		$question_id = $this->getTestQuestion( 'gap-fill' );
		$this->assertNotFalse( $question_id );
		update_post_meta( $question_id, '_question_right_answer', 'pre||' . $answer . '||post' );
		if ( $case_sensitive ) {
			remove_filter( 'sensei_gap_fill_case_sensitive_grading', '__return_false' );
			add_filter( 'sensei_gap_fill_case_sensitive_grading', '__return_true' );
		} else {
			remove_filter( 'sensei_gap_fill_case_sensitive_grading', '__return_true' );
			add_filter( 'sensei_gap_fill_case_sensitive_grading', '__return_false' );
		}
		foreach ( $found as $found_item ) {
			$response = Sensei_Grading::grade_gap_fill_question( $question_id, $found_item );
			$this->assertEquals( 1, $response, "Expecting {$found_item} to match {$answer}" );
		}
		foreach ( $not_found as $not_found_item ) {
			$response = Sensei_Grading::grade_gap_fill_question( $question_id, $not_found_item );
			$this->assertFalse( $response, "Expecting {$not_found_item} to not match {$answer}" );
		}
	}

	/**
	 * Test that graded lessons average grade is calculated correctly when there are no grades.
	 *
	 * @covers Sensei_Grading::get_graded_lessons_average_grade
	 */
	public function testGetGradedLessonsAverageGradeNoGrades() {
		$this->assertEquals( 0, Sensei()->grading->get_graded_lessons_average_grade() );
	}

	/**
	 *
	 * This tests generated graded lessons and makes sure that the function
	 * get graded lessons average is returning expected value for average lesson.
	 *
	 * @covers Sensei_Grading::get_graded_lessons_average_grade
	 * @since 4.2.0
	 */
	public function testGetGradedLessonsAverage() {

		$grades = [ 10, 20, 30, 40, 50 ];
		$this->factory->generate_graded_lessons( $grades );
		$graded_lessons_average_grade = Sensei()->grading->get_graded_lessons_average_grade();

		$this->assertEquals( 30, $graded_lessons_average_grade );
	}

	/**
	 * Test that courses average grade returns zero when there are no courses with graded quizzes.
	 *
	 * @covers Sensei_Grading::get_courses_average_grade
	 */
	public function testGetCoursesAverageGrade_WhenNoCourses_ReturnsZero() {
		$this->assertSame( 0.0, Sensei()->grading->get_courses_average_grade(), 'Average grade should be zero when there are no courses with graded quizzes.' );
	}

	/**
	 * Test that courses average grade is calculated correctly when some lessons are ungraded or in-progress.
	 *
	 * @covers Sensei_Grading::get_courses_average_grade
	 */
	public function testGetCoursesAverageGradeLessonStatus() {
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many(
			3,
			[
				'meta_input' => [
					'_lesson_course'      => $course_id,
					'_quiz_has_questions' => 1,
				],
			]
		);
		$user_ids   = $this->factory->user->create_many( 2 );

		// Start each student in each lesson.
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[0], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[1], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[0], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[1], 'passed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[0], 'ungraded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[1], 'in-progress' );

		// Assign a grade to each lesson for each student.
		$this->assignGrade( $comment_ids[0], '10' );
		$this->assignGrade( $comment_ids[1], '50' );
		$this->assignGrade( $comment_ids[2], '100' );
		$this->assignGrade( $comment_ids[3], '95' );
		$this->assignGrade( $comment_ids[4], '40' );
		$this->assignGrade( $comment_ids[5], '' );

		$this->assertEquals( ( 10 + 50 + 100 + 95 ) / 4, Sensei()->grading->get_courses_average_grade() );
	}

	/**
	 * Test that courses average grade is calculated correctly when there are no grades.
	 *
	 * @covers Sensei_Grading::get_courses_average_grade
	 */
	public function testGetCoursesAverageGradeNoGrades() {
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many(
			3,
			[
				'meta_input' => [
					'_lesson_course'      => $course_id,
					'_quiz_has_questions' => 1,
				],
			]
		);
		$user_ids   = $this->factory->user->create_many( 2 );

		// Start each student in each lesson.
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[0], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[1], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[0], 'passed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[1], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[0], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[1], 'passed' );

		$this->assertEquals( 0, Sensei()->grading->get_courses_average_grade() );
	}

	/**
	 * Test that courses average grade is calculated correctly when some lessons have no course.
	 *
	 * @covers Sensei_Grading::get_courses_average_grade
	 */
	public function testGetCoursesAverageGradeNoCourse() {
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many(
			3,
			[
				'meta_input' => [
					'_quiz_has_questions' => 1,
				],
			]
		);
		$user_ids   = $this->factory->user->create_many( 2 );

		// Assign course to some lessons.
		add_post_meta( $lesson_ids[0], '_lesson_course', '' );
		add_post_meta( $lesson_ids[2], '_lesson_course', $course_id );

		// Start each student in each lesson.
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[0], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[1], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[0], 'passed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[1], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[0], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[1], 'passed' );

		// Assign a grade to each lesson for each student.
		$this->assignGrade( $comment_ids[0], '10' );
		$this->assignGrade( $comment_ids[1], '50' );
		$this->assignGrade( $comment_ids[2], '100' );
		$this->assignGrade( $comment_ids[3], '35' );
		$this->assignGrade( $comment_ids[4], '70' );
		$this->assignGrade( $comment_ids[5], '85' );

		$this->assertEquals( ( 70 + 85 ) / 2, Sensei()->grading->get_courses_average_grade() );
	}

	/**
	 * Test that courses average grade is calculated correctly when some lessons have no quiz.
	 *
	 * @covers Sensei_Grading::get_courses_average_grade
	 */
	public function testGetCoursesAverageGradeNoQuiz() {
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many(
			3,
			[
				'meta_input' => [
					'_lesson_course' => $course_id,
				],
			]
		);
		$user_ids   = $this->factory->user->create_many( 2 );

		// Set some lessons to have a quiz.
		add_post_meta( $lesson_ids[1], '_quiz_has_questions', 1 );
		add_post_meta( $lesson_ids[2], '_quiz_has_questions', 1 );

		// Start each student in each lesson.
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[0], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[1], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[0], 'passed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[1], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[0], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[1], 'passed' );

		// Assign a grade to each lesson for each student.
		// Lesson 0 has no quiz, so no quiz_answers.
		$this->assignGrade( $comment_ids[0], '10', false );
		$this->assignGrade( $comment_ids[1], '50', false );
		$this->assignGrade( $comment_ids[2], '100' );
		$this->assignGrade( $comment_ids[3], '35' );
		$this->assignGrade( $comment_ids[4], '70' );
		$this->assignGrade( $comment_ids[5], '85' );

		$this->assertEquals( ( 100 + 35 + 70 + 85 ) / 4, Sensei()->grading->get_courses_average_grade() );
	}

	/**
	 * Test that courses average grade is calculated correctly when there are multiple courses.
	 *
	 * @covers Sensei_Grading::get_courses_average_grade
	 */
	public function testGetCoursesAverageGradeMultipleCourses() {
		$course_ids = $this->factory->course->create_many( 2 );
		$lesson_ids = $this->factory->lesson->create_many(
			3,
			[
				'meta_input' => [
					'_quiz_has_questions' => 1,
				],
			]
		);
		$user_ids   = $this->factory->user->create_many( 2 );

		// Assign different courses to lessons.
		add_post_meta( $lesson_ids[0], '_lesson_course', $course_ids[0] );
		add_post_meta( $lesson_ids[1], '_lesson_course', $course_ids[0] );
		add_post_meta( $lesson_ids[2], '_lesson_course', $course_ids[1] );

		// Start each student in each lesson.
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[0], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[1], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[0], 'passed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[1], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[0], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[1], 'passed' );

		// Assign a grade to each lesson for each student.
		$this->assignGrade( $comment_ids[0], '10' );
		$this->assignGrade( $comment_ids[1], '50' );
		$this->assignGrade( $comment_ids[2], '100' );
		$this->assignGrade( $comment_ids[3], '35' );
		$this->assignGrade( $comment_ids[4], '70' );
		$this->assignGrade( $comment_ids[5], '85' );

		$first_course_average  = ( 10 + 50 + 100 + 35 ) / 4;
		$second_course_average = ( 70 + 85 ) / 2;

		$this->assertEquals( ( $first_course_average + $second_course_average ) / count( $course_ids ), Sensei()->grading->get_courses_average_grade() );
	}

	/**
	 * Test that courses average grade is calculated correctly when all conditions are met.
	 *
	 * @covers Sensei_Grading::get_courses_average_grade
	 */
	public function testGetCoursesAverageGrade() {
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many(
			3,
			[
				'meta_input' => [
					'_lesson_course'      => $course_id,
					'_quiz_has_questions' => 1,
				],
			]
		);
		$user_ids   = $this->factory->user->create_many( 2 );

		// Start each student in each lesson.
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[0], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[1], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[0], 'passed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[1], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[0], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[1], 'passed' );

		// Assign a grade to each lesson for each student.
		$this->assignGrade( $comment_ids[0], '10' );
		$this->assignGrade( $comment_ids[1], '50' );
		$this->assignGrade( $comment_ids[2], '100' );
		$this->assignGrade( $comment_ids[3], '35' );
		$this->assignGrade( $comment_ids[4], '70' );
		$this->assignGrade( $comment_ids[5], '85' );

		$this->assertEquals( ( 10 + 50 + 100 + 35 + 70 + 85 ) / 6, Sensei()->grading->get_courses_average_grade() );
	}

	public function testGetGradedLessonsCount_WhenCalled_ReturnsCorrectCount() {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many(
			3,
			[
				'meta_input' => [
					'_lesson_course'      => $course_id,
					'_quiz_has_questions' => 1,
				],
			]
		);
		$user_ids   = $this->factory->user->create_many( 2 );

		// Start students in each lesson.
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[0], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[1], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[1], 'passed' );

		// Assign grades.
		$this->assignGrade( $comment_ids[0], '10' );
		$this->assignGrade( $comment_ids[1], '50' );
		$this->assignGrade( $comment_ids[2], '100' );

		/* Act. */
		$count = Sensei()->grading::get_graded_lessons_count();

		/* Assert. */
		$this->assertEquals( 3, $count );
	}

	public function testGetGradedLessonsSum_WhenCalled_ReturnsCorrectSum() {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many(
			3,
			[
				'meta_input' => [
					'_lesson_course'      => $course_id,
					'_quiz_has_questions' => 1,
				],
			]
		);
		$user_ids   = $this->factory->user->create_many( 2 );

		// Start students in each lesson.
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[0], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[1], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[1], 'passed' );

		// Assign grades.
		$this->assignGrade( $comment_ids[0], '10' );
		$this->assignGrade( $comment_ids[1], '50' );
		$this->assignGrade( $comment_ids[2], '100' );

		/* Act. */
		$sum = Sensei()->grading::get_graded_lessons_sum();

		/* Assert. */
		$this->assertEquals( 160, $sum );
	}

	public function testGetUserGradedLessonsSum_WhenCalled_ReturnsCorrectSum() {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many(
			3,
			[
				'meta_input' => [
					'_lesson_course'      => $course_id,
					'_quiz_has_questions' => 1,
				],
			]
		);
		$user_ids   = $this->factory->user->create_many( 2 );

		// Start students in each lesson.
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[0], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[0], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[2], $user_ids[1], 'passed' );

		// Assign grades.
		$this->assignGrade( $comment_ids[0], '10' );
		$this->assignGrade( $comment_ids[1], '50' );
		$this->assignGrade( $comment_ids[2], '100' );

		/* Act. */
		$sum = Sensei()->grading::get_user_graded_lessons_sum( $user_ids[0] );

		/* Assert. */
		$this->assertEquals( 60, $sum );
	}

	public function testGetLessonsUsersGradesSum_WhenCalled_ReturnsCorrectSum() {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many(
			2,
			[
				'meta_input' => [
					'_lesson_course'      => $course_id,
					'_quiz_has_questions' => 1,
				],
			]
		);
		$user_ids   = $this->factory->user->create_many( 2 );

		// Start students in each lesson.
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[0], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[0], $user_ids[1], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $lesson_ids[1], $user_ids[1], 'passed' );

		// Assign grades.
		$this->assignGrade( $comment_ids[0], '10' );
		$this->assignGrade( $comment_ids[1], '50' );
		$this->assignGrade( $comment_ids[2], '100' );

		/* Act. */
		$sum = Sensei()->grading::get_lessons_users_grades_sum( $lesson_ids[0] );

		/* Assert. */
		$this->assertEquals( 60, $sum );
	}

	public function testGetCourseUsersGradesSum_WhenCalled_ReturnsCorrectSum() {
		/* Arrange. */
		$course_1            = $this->factory->course->create();
		$course_2            = $this->factory->course->create();
		$course_1_lesson_ids = $this->factory->lesson->create_many(
			3,
			[
				'meta_input' => [
					'_lesson_course'      => $course_1,
					'_quiz_has_questions' => 1,
				],
			]
		);
		$course_2_lesson_ids = $this->factory->lesson->create_many(
			3,
			[
				'meta_input' => [
					'_lesson_course'      => $course_2,
					'_quiz_has_questions' => 1,
				],
			]
		);
		$user_ids            = $this->factory->user->create_many( 2 );

		// Start students in each lesson.
		$comment_ids[] = $this->startStudentInLesson( $course_1_lesson_ids[0], $user_ids[0], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $course_1_lesson_ids[1], $user_ids[1], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $course_1_lesson_ids[2], $user_ids[0], 'passed' );
		$comment_ids[] = $this->startStudentInLesson( $course_2_lesson_ids[0], $user_ids[1], 'failed' );
		$comment_ids[] = $this->startStudentInLesson( $course_2_lesson_ids[1], $user_ids[0], 'graded' );
		$comment_ids[] = $this->startStudentInLesson( $course_2_lesson_ids[2], $user_ids[1], 'passed' );

		// Assign grades.
		$this->assignGrade( $comment_ids[0], '10' );
		$this->assignGrade( $comment_ids[1], '50' );
		$this->assignGrade( $comment_ids[2], '100' );
		$this->assignGrade( $comment_ids[3], '10' );
		$this->assignGrade( $comment_ids[4], '50' );
		$this->assignGrade( $comment_ids[5], '100' );

		/* Act. */
		$sum = Sensei()->grading::get_course_users_grades_sum( $course_1 );

		/* Assert. */
		$this->assertEquals( 160, $sum );
	}

	/**
	 * A teacher who cannot edit a lesson should not be able to grade its quiz; the
	 * submission handler should bail out and leave the student's existing quiz
	 * status untouched.
	 *
	 * @covers Sensei_Grading::admin_process_grading_submission
	 */
	public function testAdminProcessGradingSubmission_WhenTeacherLacksLessonAccess_DoesNotGrade(): void {
		$owner         = $this->get_user_by_role( 'teacher' );
		$other_teacher = $this->get_user_by_role( 'teacher', '_b' );
		$student       = $this->factory->user->create();

		list( $quiz_id, $lesson_id ) = $this->createOwnedPassRequiredQuiz( $owner );

		// Student has passed the owner's quiz.
		Sensei_Utils::sensei_start_lesson( $lesson_id, $student );
		Sensei_Utils::update_lesson_status( $student, $lesson_id, 'passed' );

		// A different teacher submits a grade for the quiz.
		$this->login_as( $other_teacher );
		$this->setGradingSubmissionGlobals( $quiz_id, $student );

		// A blocked submission returns false without redirecting; a processed one
		// redirects. Intercept redirects so a processed submission surfaces as a
		// clean assertion failure.
		$this->prevent_wp_redirect();
		$result     = null;
		$redirected = false;
		try {
			$result = Sensei()->grading->admin_process_grading_submission();
		} catch ( Sensei_WP_Redirect_Exception $e ) {
			$redirected = true;
		}

		$this->assertFalse( $redirected, 'A teacher without lesson access should not reach the redirect.' );
		$this->assertFalse( $result, 'A teacher without access to the lesson should not be able to grade it.' );
		$this->assertEquals(
			'passed',
			Sensei()->quiz_progress_repository->get( $quiz_id, $student )->get_status(),
			"The student's quiz status should be unchanged."
		);
	}

	/**
	 * The teacher who owns the course must still be able to grade the quiz.
	 *
	 * @covers Sensei_Grading::admin_process_grading_submission
	 */
	public function testAdminProcessGradingSubmission_WhenOwningTeacher_GradesQuiz(): void {
		$owner   = $this->get_user_by_role( 'teacher' );
		$student = $this->factory->user->create();

		// The quiz has a pass mark of 50 and requires a passing grade.
		list( $quiz_id, $lesson_id ) = $this->createOwnedPassRequiredQuiz( $owner );

		// The student starts out passing.
		Sensei_Utils::sensei_start_lesson( $lesson_id, $student );
		Sensei_Utils::update_lesson_status( $student, $lesson_id, 'passed' );

		$this->login_as( $owner );

		// Submit the grading with no per-question grades, so the quiz is graded 0
		// against the pass mark of 50 and the student should end up failed.
		$this->setGradingSubmissionGlobals( $quiz_id, $student );

		// The handler redirects on success; intercept it so we can assert on the result.
		$this->prevent_wp_redirect();
		$redirected = false;
		try {
			Sensei()->grading->admin_process_grading_submission();
		} catch ( Sensei_WP_Redirect_Exception $e ) {
			$redirected = true;
		}

		$this->assertTrue( $redirected, 'A successful grading submission should redirect.' );
		$this->assertEquals(
			'failed',
			Sensei()->quiz_progress_repository->get( $quiz_id, $student )->get_status(),
			'The owning teacher should be able to change the quiz status from passed to failed.'
		);
	}

	/**
	 * Required question-grade failures must stop admin grading before a success redirect.
	 *
	 * @dataProvider quiz_grade_write_failures
	 * @covers Sensei_Grading::admin_process_grading_submission
	 */
	public function testAdminProcessGradingSubmission_QuestionGradeWriteFailed_ShowsFailureWithoutRedirect( string $mode, string $table, ?string $metadata_key ): void {
		/* Arrange. */
		$this->set_progress_storage_mode( $mode );
		$owner                       = $this->get_user_by_role( 'teacher' );
		$user_id                     = $this->factory->user->create();
		list( $quiz_id, $lesson_id ) = $this->createOwnedPassRequiredQuiz( $owner );
		$question_id                 = $this->factory->question->create( array( 'quiz_id' => $quiz_id ) );
		update_post_meta( $quiz_id, '_quiz_lesson', $lesson_id );
		Sensei_Quiz::save_user_answers( array( $question_id => 'Saved answer' ), array(), $lesson_id, $user_id );
		$this->login_as( $owner );
		$this->setGradingSubmissionGlobals( $quiz_id, $user_id );
		$_POST[ 'question_' . $question_id . '_grade' ] = 1;
		$_POST['questions_feedback'][ $question_id ]    = 'Unsaved feedback';
		$this->prevent_wp_redirect();

		/* Act. */
		$this->with_failed_insert(
			$GLOBALS['wpdb']->prefix . $table,
			function () use ( $quiz_id, $user_id, $question_id ) {
				$result = Sensei()->grading->admin_process_grading_submission();
				ob_start();
				Sensei()->grading->add_grading_notices();
				$notice = ob_get_clean();
				ob_start();
				Sensei()->grading->grading_user_quiz_view();
				$form = ob_get_clean();

				/* Assert. */
				self::assertFalse( $result, 'A failed grade write must stop the success redirect.' );
				self::assertStringContainsString( 'name="question_' . $question_id . '_grade" id="question_' . $question_id . '_grade" value="1"', $form, 'The entered grade must remain in the form.' );
				self::assertStringContainsString( '>Unsaved feedback</textarea>', $form, 'The entered feedback must remain in the form.' );
				self::assertStringContainsString( 'We couldn\'t save all grading changes.', $notice, 'The admin must see the grading failure notice.' );
				self::assertNull( Sensei()->quiz_submission_repository->get( $quiz_id, $user_id )->get_final_grade(), 'No final grade may be saved after the question grade failed.' );
			},
			null,
			$metadata_key
		);
	}

	/**
	 * An autograding write failure must not publish a final grade or its success event.
	 *
	 * @dataProvider autograde_write_failures
	 * @covers Sensei_Grading::grade_quiz_auto
	 */
	public function testGradeQuizAuto_QuestionGradeWriteFailed_ReturnsErrorWithoutFinalGrade( string $mode, string $table, ?string $metadata_key ): void {
		/* Arrange. */
		$this->set_progress_storage_mode( $mode );
		$lesson_id   = $this->factory->lesson->create();
		$quiz_id     = $this->factory->maybe_create_quiz_for_lesson( $lesson_id );
		$question_id = $this->factory->question->create(
			array(
				'quiz_id'       => $quiz_id,
				'question_type' => 'boolean',
			)
		);
		$user_id     = $this->factory->user->create();
		$this->login_as( $user_id );
		$answers = array( $question_id => 'true' );
		Sensei_Quiz::save_user_answers( $answers, array(), $lesson_id, $user_id );
		$graded_events = did_action( 'sensei_user_quiz_grade' );

		/* Act. */
		$this->with_failed_insert(
			$GLOBALS['wpdb']->prefix . $table,
			function () use ( $quiz_id, $user_id, $answers, $graded_events ) {
				$result = Sensei_Grading::grade_quiz_auto( $quiz_id, $answers );

				/* Assert. */
				self::assertWPError( $result, 'A failed question-grade write must report a grading error.' );
				self::assertSame( 'sensei_progress_save_failed', $result->get_error_code(), 'The caller must receive the existing persistence failure result.' );
				self::assertSame( $graded_events, did_action( 'sensei_user_quiz_grade' ), 'No grade success event may fire after a required write fails.' );
				self::assertNull( Sensei()->quiz_submission_repository->get( $quiz_id, $user_id )->get_final_grade(), 'A final grade must not be saved before question grades succeed.' );
			},
			null,
			$metadata_key
		);
	}

	/**
	 * Autograding creates points without feedback.
	 *
	 * @return array
	 */
	public static function autograde_write_failures(): array {
		$cases = array();
		foreach ( self::progress_storage_modes() as $name => $arguments ) {
			$mode                       = $arguments[0];
			$cases[ $name . ' points' ] = array( $mode, 'commentmeta', 'quiz_grades' );
			if ( 'comments-only' !== $mode ) {
				$cases[ $name . ' table grade' ] = array( $mode, 'sensei_lms_quiz_grades', null );
			}
		}
		return $cases;
	}

	/**
	 * Required question-grade writes across supported storage modes.
	 *
	 * @return array
	 */
	public static function quiz_grade_write_failures(): array {
		$cases = array();
		foreach ( self::progress_storage_modes() as $name => $arguments ) {
			$mode                         = $arguments[0];
			$cases[ $name . ' points' ]   = array( $mode, 'commentmeta', 'quiz_grades' );
			$cases[ $name . ' feedback' ] = array( $mode, 'commentmeta', 'quiz_answers_feedback' );
			if ( 'comments-only' !== $mode ) {
				$cases[ $name . ' table grade' ] = array( $mode, 'sensei_lms_quiz_grades', null );
			}
		}
		return $cases;
	}

	/**
	 * Failed lesson creation must stop grading before changing submission data.
	 *
	 * @dataProvider progress_storage_modes
	 * @covers Sensei_Grading::admin_process_grading_submission
	 */
	public function testAdminProcessGradingSubmission_PrimaryLessonInsertFailed_DoesNotGrade( string $mode ): void {
		$owner                       = $this->get_user_by_role( 'teacher' );
		$user_id                     = $this->factory->user->create();
		list( $quiz_id, $lesson_id ) = $this->createOwnedPassRequiredQuiz( $owner );
		$this->login_as( $owner );
		$this->setGradingSubmissionGlobals( $quiz_id, $user_id );

		$this->with_failed_progress_insert(
			$mode,
			'lesson',
			function () use ( $quiz_id, $user_id ) {
				$result = Sensei()->grading->admin_process_grading_submission();

				self::assertFalse( $result, 'Grading must report the failed progress creation.' );
				ob_start();
				Sensei()->grading->add_grading_notices();
				$notice = ob_get_clean();
				self::assertStringContainsString( 'We couldn\'t save all grading changes.', $notice, 'The grading page must explain the failure.' );
				self::assertNull( Sensei()->quiz_submission_repository->get( $quiz_id, $user_id ), 'No grade submission may be created after progress failure.' );
			}
		);
	}

	/**
	 * Partial quiz data must not permit grading when required course progress cannot be created.
	 *
	 * @dataProvider progress_storage_modes
	 * @covers Sensei_Grading::admin_process_grading_submission
	 */
	public function testAdminProcessGradingSubmission_CourseInsertFailed_PreservesExistingSubmission( string $mode ): void {
		$owner        = $this->get_user_by_role( 'teacher' );
		$user_id      = $this->factory->user->create();
		$data         = $this->factory->get_course_with_lessons(
			array(
				'question_count' => 1,
				'course_args'    => array( 'post_author' => $owner ),
				'lesson_args'    => array( 'post_author' => $owner ),
			)
		);
		$lesson_id    = $data['lesson_ids'][0];
		$quiz_id      = $data['quiz_ids'][0];
		$question_ids = wp_list_pluck( Sensei()->lesson->lesson_quiz_questions( $quiz_id ), 'ID' );
		$this->login_as( $owner );
		$this->setGradingSubmissionGlobals( $quiz_id, $user_id );
		$this->prevent_wp_redirect();

		$this->with_failed_progress_insert(
			$mode,
			'course',
			function () use ( $lesson_id, $quiz_id, $user_id, $question_ids ) {
				Sensei()->lesson_progress_repository->create( $lesson_id, $user_id );
				$comments = Sensei()->lesson_progress_repository_factory->create_comments_based_repository()->get( $lesson_id, $user_id );
				update_comment_meta( $comments->get_id(), 'questions_asked', implode( ',', $question_ids ) );
				if ( ! Sensei()->quiz_progress_repository->get( $quiz_id, $user_id ) ) {
					Sensei()->quiz_progress_repository->create( $quiz_id, $user_id );
				}
				$submission = Sensei()->quiz_submission_repository->get_or_create( $quiz_id, $user_id );
				$submission->set_final_grade( 75 );
				Sensei()->quiz_submission_repository->save( $submission );
				$redirected = false;
				$result     = null;

				try {
					$result = Sensei()->grading->admin_process_grading_submission();
				} catch ( Sensei_WP_Redirect_Exception $exception ) {
					$redirected = true;
				}

				self::assertFalse( $redirected, 'Failed required course progress must prevent grading success redirect.' );
				self::assertFalse( $result, 'Grading must report required course creation failure.' );
				self::assertEquals( 75, Sensei()->quiz_submission_repository->get( $quiz_id, $user_id )->get_final_grade(), 'Existing submission grade must not change.' );
			}
		);
	}

	/**
	 * A failed quiz save must stop grading before completion or a success redirect.
	 *
	 * @dataProvider progress_storage_modes
	 * @covers Sensei_Grading::admin_process_grading_submission
	 * @covers Sensei_Grading::add_grading_notices
	 */
	public function testAdminProcessGradingSubmission_CommentInsertFailedDuringSave_ShowsErrorWithoutCompletion( string $mode ): void {
		$owner                       = $this->get_user_by_role( 'teacher' );
		$user_id                     = $this->factory->user->create();
		list( $quiz_id, $lesson_id ) = $this->createOwnedPassRequiredQuiz( $owner );
		update_post_meta( $quiz_id, '_pass_required', '' );
		$this->login_as( $owner );
		$this->setGradingSubmissionGlobals( $quiz_id, $user_id );
		$this->prevent_wp_redirect();
		$this->set_progress_storage_mode( $mode );
		Sensei_Utils::sensei_start_lesson( $lesson_id, $user_id );
		Sensei()->quiz_progress_repository->create( $quiz_id, $user_id );
		$completed = did_action( 'sensei_user_lesson_end' );
		$this->fail_progress_comment_insert( 'lesson', $lesson_id, $user_id, 'graded' );

		$result = Sensei()->grading->admin_process_grading_submission();
		ob_start();
		Sensei()->grading->add_grading_notices();
		$notice = ob_get_clean();

		self::assertFalse( $result, 'A failed quiz save must report grading failure.' );
		self::assertStringContainsString( 'We couldn\'t save all grading changes.', $notice, 'The grader must see the save failure.' );
		self::assertSame( $completed, did_action( 'sensei_user_lesson_end' ), 'A failed quiz save must not announce lesson completion.' );
	}

	/**
	 * Course-status failures during completion must still produce the grading error notice.
	 *
	 * @dataProvider progress_storage_modes
	 * @covers Sensei_Grading::admin_process_grading_submission
	 * @covers Sensei_Grading::add_grading_notices
	 */
	public function testAdminProcessGradingSubmission_CourseInsertFailedDuringCompletion_ShowsError( string $mode ): void {
		$owner   = $this->get_user_by_role( 'teacher' );
		$user_id = $this->factory->user->create();
		$data    = $this->factory->get_course_with_lessons(
			array(
				'question_count' => 1,
				'course_args'    => array( 'post_author' => $owner ),
				'lesson_args'    => array( 'post_author' => $owner ),
			)
		);
		update_post_meta( $data['quiz_ids'][0], '_pass_required', '' );
		$this->login_as( $owner );
		$this->setGradingSubmissionGlobals( $data['quiz_ids'][0], $user_id );
		$this->prevent_wp_redirect();

		$this->with_failed_progress_insert(
			$mode,
			'course',
			function ( $fault ) use ( $data, $user_id ) {
				remove_filter( 'query', $fault );
				Sensei_Utils::user_start_course( $user_id, $data['course_id'] );
				Sensei_Utils::sensei_start_lesson( $data['lesson_ids'][0], $user_id );
				if ( ! Sensei()->quiz_progress_repository->get( $data['quiz_ids'][0], $user_id ) ) {
					Sensei()->quiz_progress_repository->create( $data['quiz_ids'][0], $user_id );
				}
				add_filter( 'query', $fault );
				$remove_progress = static function () use ( $data, $user_id ) {
					$repository = Sensei()->course_progress_repository;
					$repository->delete( $repository->get( $data['course_id'], $user_id ) );
				};
				add_action( 'sensei_user_lesson_end', $remove_progress, 9 );

				try {
					$result = Sensei()->grading->admin_process_grading_submission();
					ob_start();
					Sensei()->grading->add_grading_notices();
					$notice = ob_get_clean();

					self::assertFalse( $result, 'The failed course-status update must prevent grading success.' );
					self::assertStringContainsString( 'We couldn\'t save all grading changes.', $notice, 'The failure must be visible to the grader.' );
				} finally {
					remove_action( 'sensei_user_lesson_end', $remove_progress, 9 );
				}
			}
		);
	}

	/**
	 * Creates a manual, pass-required quiz authored by (and whose lesson is authored by)
	 * the given teacher.
	 *
	 * @param int $teacher_id Teacher user ID who owns the lesson and quiz.
	 * @return array{0:int,1:int} [ $quiz_id, $lesson_id ].
	 */
	private function createOwnedPassRequiredQuiz( $teacher_id ): array {
		$lesson_id = $this->factory->lesson->create( array( 'post_author' => $teacher_id ) );
		$quiz_id   = $this->factory->quiz->create(
			array(
				'post_parent' => $lesson_id,
				'post_author' => $teacher_id,
				'meta_input'  => array(
					'_quiz_grade_type' => 'manual',
					'_pass_required'   => 'on',
					'_quiz_passmark'   => 50,
				),
			)
		);

		return array( $quiz_id, $lesson_id );
	}

	/**
	 * Populates the request globals the grading submission handler reads from.
	 *
	 * @param int $quiz_id Quiz being graded.
	 * @param int $user_id Student whose submission is graded.
	 */
	private function setGradingSubmissionGlobals( $quiz_id, $user_id ): void {
		$_GET['quiz_id']  = (string) $quiz_id;
		$_GET['user']     = (string) $user_id;
		$_REQUEST['user'] = (string) $user_id;

		$_POST['sensei_manual_grade']             = (string) $quiz_id;
		$_POST['_wp_sensei_manual_grading_nonce'] = wp_create_nonce( 'sensei_manual_grading' );
		$_POST['quiz_grade_total']                = '100';
		$_POST['all_questions_graded']            = 'yes';
	}

	/**
	 * Get a test question.
	 *
	 * @param string $question_type
	 * @return bool|int
	 */
	private function getTestQuestion( $question_type ) {
		$lesson_id = $this->factory->get_random_lesson_id();
		$quiz_id   = Sensei()->lesson->lesson_quizzes( $lesson_id );

		$question                = $this->factory->question->get_sample_question_data( $question_type );
		$question['quiz_id']     = $quiz_id;
		$question['post_author'] = get_post( $quiz_id )->post_author;
		return Sensei()->lesson->lesson_save_question( $question );
	}

	/**
	 * Tests that grade_quiz_auto() ignores question IDs whose post type is not
	 * 'question' (e.g. deleted posts or multiple_question containers) instead of
	 * silently treating them as zero-grade via PHP's loose 0 == false comparison.
	 *
	 * Before the fix, get_question_grade() returns false for a non-'question' post type,
	 * but `0 == false` evaluated to true in PHP, so the ID fell through to the zero-grade
	 * branch and was stored with grade false via set_user_grades(). After the fix the
	 * strict false === $achievable_grade guard skips the ID entirely (continue), so it
	 * does not appear in the stored per-question grades and the percentage reflects only
	 * valid questions.
	 *
	 * @covers Sensei_Grading::grade_quiz_auto
	 */
	public function testGradeQuizAuto_InvalidQuestionIdInSubmitted_IsSkippedAndNotStoredInGrades(): void {
		/* Arrange. */
		$user_id   = wp_create_user( 'grading_invalid_q', 'pass', 'grading_invalid_q@example.com' );
		$lesson_id = $this->factory->lesson->create();
		$quiz_id   = $this->factory->quiz->create( array( 'post_parent' => $lesson_id ) );
		update_post_meta( $lesson_id, '_lesson_quiz', $quiz_id );
		update_post_meta( $quiz_id, '_quiz_grade_type', 'auto' );

		// One valid boolean question where 'true' is the correct answer (grade = 1 by default).
		$question_args                                  = $this->factory->question->get_sample_question_data( 'boolean' );
		$question_args['quiz_id']                       = $quiz_id;
		$question_args['post_author']                   = get_post( $quiz_id )->post_author;
		$question_args['question_right_answer_boolean'] = 'true';
		$valid_question_id                              = Sensei()->lesson->lesson_save_question( $question_args );

		// Precondition: the valid question must exist as a 'question' post type.
		$this->assertSame( 'question', get_post_type( $valid_question_id ), 'Precondition: valid question must be of post type "question".' );

		// A regular post (not a 'question' post type): get_question_grade() returns false for it.
		$invalid_question_id = $this->factory->post->create();
		$this->assertNotSame( 'question', get_post_type( $invalid_question_id ), 'Precondition: invalid question must NOT be of post type "question".' );
		$this->assertFalse( Sensei()->question->get_question_grade( $invalid_question_id ), 'Precondition: get_question_grade() must return false for the invalid ID.' );

		wp_set_current_user( $user_id );
		Sensei_Utils::user_start_lesson( $user_id, $lesson_id );

		// Both IDs are submitted — the valid one answered correctly, the invalid one with anything.
		$submitted = array(
			$valid_question_id   => 'true',
			$invalid_question_id => 'true',
		);
		Sensei_Quiz::save_user_answers( $submitted, array(), $lesson_id, $user_id );

		/* Act. */
		$grade = Sensei_Grading::grade_quiz_auto( $quiz_id, $submitted, 0, 'auto' );

		/* Assert. */

		// The returned grade must be 100 — the valid question was answered correctly and the
		// invalid ID must not inflate the denominator or corrupt the numerator.
		$this->assertSame( 100, (int) $grade, 'grade_quiz_auto() should return 100 when the only valid question is answered correctly.' );

		// The valid question must appear in stored grades with a passing mark.
		$stored_grades = Sensei()->quiz->get_user_grades( $lesson_id, $user_id );
		$this->assertIsArray( $stored_grades, 'get_user_grades() should return an array.' );
		$this->assertArrayHasKey(
			$valid_question_id,
			$stored_grades,
			'The valid question ID must be stored in per-question grades.'
		);

		// The invalid ID must not appear in stored grades at all.
		$this->assertArrayNotHasKey(
			$invalid_question_id,
			$stored_grades,
			'An invalid question ID (non-\'question\' post type) must not be stored in per-question grades.'
		);
	}

	/**
	 * Add lesson status for a given student.
	 *
	 * @param int    $lesson_id Lesson ID.
	 * @param int    $user_id   User ID.
	 * @param string $status    Lesson status.
	 * @return int Comment ID.
	 */
	private function startStudentInLesson( $lesson_id, $user_id, $status ) {
		return $this->factory->comment->create(
			[
				'comment_type'     => 'sensei_lesson_status',
				'comment_approved' => $status,
				'comment_post_ID'  => $lesson_id,
				'user_id'          => $user_id,
			]
		);
	}

	/**
	 * Assign a grade.
	 *
	 * @param int    $comment_id Comment ID.
	 * @param string $grade      Grade.
	 */
	private function assignGrade( $comment_id, $grade, $has_quiz_answers = true ) {
		add_comment_meta( $comment_id, 'grade', $grade );
		if ( '' !== $grade && $has_quiz_answers ) {
			add_comment_meta( $comment_id, 'quiz_answers', 'a:1:{i:0;s:1:"1";}' );
		}
	}
}
