<?php

require_once SENSEI_TEST_FRAMEWORK_DIR . '/trait-sensei-progress-insert-failure-helpers.php';

class Sensei_Class_Course_Test extends WP_UnitTestCase {
	use Sensei_Progress_Insert_Failure_Helpers;
	use Sensei_Course_Enrolment_Test_Helpers;
	use Sensei_Course_Enrolment_Manual_Test_Helpers;
	use Sensei_Test_Login_Helpers;
	use Sensei_Test_Redirect_Helpers;

	/**
	 * Helper class to create testing data.
	 *
	 * @var Sensei_Factory
	 */
	protected $factory;

	/**
	 * Keep initial state of Sensei()->notices.
	 *
	 * @var Sensei_Notices|null
	 */
	private $initial_notices;

	/**
	 * Setup function.
	 *
	 * This function sets up the lessons, quizes and their questions. This function runs before
	 * every single test in this class
	 */
	public function setUp(): void {
		parent::setUp();

		$this->factory = new Sensei_Factory();
		Sensei_Test_Events::reset();

		$this->initial_notices = Sensei()->notices;
	}

	public function tearDown(): void {
		parent::tearDown();
		$this->factory->tearDown();

		Sensei()->notices = $this->initial_notices;
	}

	/**
	 * Testing the quiz class to make sure it is loaded
	 *
	 * @since 1.8.0
	 */
	public function testClassInstance() {

		// test if the class exists
		$this->assertTrue( class_exists( 'WooThemes_Sensei_Course' ), 'Sensei course class does not exist' );

		// test if the global sensei quiz class is loaded
		$this->assertTrue( isset( Sensei()->course ), 'Sensei Course class is not loaded' );
	}

	/**
	 * This tests Sensei_Courses::get_all_courses
	 *
	 * @since 1.8.0
	 */
	public function testGetAllCourses() {
		// check if the function is there
		$this->assertTrue( method_exists( 'WooThemes_Sensei_Course', 'get_all_courses' ), 'The course class get_all_courses function does not exist.' );

		// setup the assertion
		$retrieved_courses = get_posts(
			array(
				'post_type'      => 'course',
				'posts_per_page' => 10000,
			)
		);

		// make sure the same course were retrieved as what we just created
		$this->assertEquals(
			count( $retrieved_courses ),
			count( WooThemes_Sensei_Course::get_all_courses() ),
			'The number of course returned is not equal to what is actually available'
		);
	}

	/**
	 *
	 * This tests Sensei_Courses::get_completed_lesson_ids
	 *
	 * @since 1.8.0
	 */
	public function testGetCompletedLessonIds() {
		$lesson_progress_repository = Sensei()->lesson_progress_repository;

		// does the function exist?
		$this->assertTrue( method_exists( 'WooThemes_Sensei_Course', 'get_completed_lesson_ids' ), 'The course class get_completed_lesson_ids function does not exist.' );

		// setup the test
		$test_user_id   = wp_create_user( 'getCompletedLessonIds', 'getCompletedLessonIds', 'getCompletedLessonIds@tes.co' );
		$test_lessons   = $this->factory->get_lessons();
		$test_course_id = $this->factory->get_random_course_id();
		remove_all_actions( 'sensei_user_course_start' );
		WooThemes_Sensei_Utils::user_start_course( $test_user_id, $test_course_id );

		// add lessons to the course
		foreach ( $test_lessons as $lesson_id ) {
			add_post_meta( $lesson_id, '_lesson_course', intval( $test_course_id ) );
		}

		// complete 3 lessons
		$i = 0;
		for ( $i = 0; $i < 3; $i++ ) {
			$progress = $lesson_progress_repository->get( $test_lessons[ $i ], $test_user_id );
			if ( ! $progress ) {
				$progress = $lesson_progress_repository->create( $test_lessons[ $i ], $test_user_id );
			}
			$progress->complete();
			$lesson_progress_repository->save( $progress );
		}

		$this->assertEquals( 3, count( Sensei()->course->get_completed_lesson_ids( $test_course_id, $test_user_id ) ), 'Course completed lesson count not accurate' );

		// complete all lessons
		foreach ( $test_lessons as $lesson_id ) {
			$progress = $lesson_progress_repository->get( $lesson_id, $test_user_id );
			if ( ! $progress ) {
				$progress = $lesson_progress_repository->create( $lesson_id, $test_user_id );
			}
			$progress->complete();
			$lesson_progress_repository->save( $progress );
		}

		// does it return all lessons
		$this->assertEquals( count( $test_lessons ), count( Sensei()->course->get_completed_lesson_ids( $test_course_id, $test_user_id ) ), 'Course completed lesson count not accurate' );
	}

	/**
	 * This tests Sensei_Courses::get_completion_percentage
	 *
	 * @since 1.8.0
	 */
	public function testGetCompletionPercentage() {
		$lesson_progress_repository = Sensei()->lesson_progress_repository;

		// does the function exist?
		$this->assertTrue( method_exists( 'WooThemes_Sensei_Course', 'get_completion_percentage' ), 'The course class get_completion_percentage function does not exist.' );

		// setup the test
		$test_user_id   = wp_create_user( 'testGetCompletionPercentage', 'testGetCompletionPercentage', 'testGetCompletionPercentage@tes.co' );
		$test_lessons   = $this->factory->get_lessons();
		$test_course_id = $this->factory->get_random_course_id();
		remove_all_actions( 'sensei_user_course_start' );
		WooThemes_Sensei_Utils::user_start_course( $test_user_id, $test_course_id );

		// add lessons to the course
		foreach ( $test_lessons as $lesson_id ) {
			add_post_meta( $lesson_id, '_lesson_course', intval( $test_course_id ) );
		}

		// complete 3 lessons and check if the correct percentage returns
		$i = 0;
		for ( $i = 0; $i < 3; $i++ ) {
			$progress = $lesson_progress_repository->get( $test_lessons[ $i ], $test_user_id );
			if ( ! $progress ) {
				$progress = $lesson_progress_repository->create( $test_lessons[ $i ], $test_user_id );
			}
			$progress->complete();
			$lesson_progress_repository->save( $progress );
		}
		$expected_percentage = round( 3 / count( $test_lessons ) * 100, 2 );
		$this->assertEquals( $expected_percentage, Sensei()->course->get_completion_percentage( $test_course_id, $test_user_id ), 'Course completed percentage is not accurate' );

		// complete all lessons
		foreach ( $test_lessons as $lesson_id ) {
			$progress = $lesson_progress_repository->get( $lesson_id, $test_user_id );
			if ( ! $progress ) {
				$progress = $lesson_progress_repository->create( $lesson_id, $test_user_id );
			}
			$progress->complete();
			$lesson_progress_repository->save( $progress );
		}
		// all lessons should no be completed
		$this->assertEquals( 100, Sensei()->course->get_completion_percentage( $test_course_id, $test_user_id ), 'Course completed percentage is not accurate' );
	}

	/**
	 * Test initial publish logging default property values.
	 *
	 * @covers Sensei_Course::log_initial_publish_event
	 */
	public function testLogInitialPublishDefaultPropertyValues() {
		$course_id = $this->factory->course->create(
			[
				'post_status' => 'draft',
			]
		);

		// Set product meta to "-", which simulates actual behaviour.
		add_post_meta( $course_id, '_course_woocommerce_product', '-', true );

		// Publish course.
		wp_update_post(
			[
				'ID'          => $course_id,
				'post_status' => 'publish',
			]
		);

		Sensei()->post_types->fire_scheduled_initial_publish_actions();
		$events = Sensei_Test_Events::get_logged_events( 'sensei_course_publish' );
		$this->assertCount( 1, $events );

		// Ensure default values are correct.
		$event = $events[0];
		$this->assertEquals( 0, $event['url_args']['module_count'] );
		$this->assertEquals( 0, $event['url_args']['lesson_count'] );
		$this->assertEquals( 0, $event['url_args']['product_count'] );
	}

	/**
	 * Test initial publish logging module count.
	 *
	 * @covers Sensei_Course::log_initial_publish_event
	 */
	public function testLogInitialPublishModuleCount() {
		$course_id = $this->factory->course->create(
			[
				'post_status' => 'draft',
			]
		);

		// Add some modules.
		wp_set_object_terms( $course_id, [ 'module-a', 'module-b' ], 'module' );

		// Publish course.
		wp_update_post(
			[
				'ID'          => $course_id,
				'post_status' => 'publish',
			]
		);

		Sensei()->post_types->fire_scheduled_initial_publish_actions();
		$events = Sensei_Test_Events::get_logged_events( 'sensei_course_publish' );
		$this->assertCount( 1, $events );

		// Ensure module count is correct.
		$event = $events[0];
		$this->assertEquals( 2, $event['url_args']['module_count'] );
	}

	/**
	 * Test initial publish logging lesson count.
	 *
	 * @covers Sensei_Course::log_initial_publish_event
	 */
	public function testLogInitialPublishLessonCount() {
		$course_id = $this->factory->course->create(
			[
				'post_status' => 'draft',
			]
		);

		// Add some lessons to the course, and one to another (unpublished) course.
		$lesson_ids = $this->factory->lesson->create_many( 2 );
		foreach ( $lesson_ids as $lesson_id ) {
			add_post_meta( $lesson_id, '_lesson_course', $course_id );
		}
		$other_course_id = $this->factory->course->create( array( 'post_status' => 'draft' ) );
		Sensei()->course_lessons_repository->attach_lesson( $this->factory->lesson->create(), $other_course_id );

		// Publish course.
		wp_update_post(
			[
				'ID'          => $course_id,
				'post_status' => 'publish',
			]
		);

		Sensei()->post_types->fire_scheduled_initial_publish_actions();
		$events = Sensei_Test_Events::get_logged_events( 'sensei_course_publish' );
		$this->assertCount( 1, $events );

		// Ensure lesson count is correct.
		$event = $events[0];
		$this->assertEquals( 2, $event['url_args']['lesson_count'] );
	}

	/**
	 * Test initial publish logging product count.
	 *
	 * @covers Sensei_Course::log_initial_publish_event
	 */
	public function testLogInitialPublishProductCount() {
		$course_id = $this->factory->course->create(
			[
				'post_status' => 'draft',
			]
		);

		// Add product ID.
		add_post_meta( $course_id, '_course_woocommerce_product', 5 );

		// Publish without product ID.
		wp_update_post(
			[
				'ID'          => $course_id,
				'post_status' => 'publish',
			]
		);

		Sensei()->post_types->fire_scheduled_initial_publish_actions();
		$events = Sensei_Test_Events::get_logged_events( 'sensei_course_publish' );
		$this->assertCount( 1, $events );

		// Ensure product ID is correct.
		$event = $events[0];
		$this->assertEquals( 1, $event['url_args']['product_count'] );
	}

	/**
	 * Test initial publish logging without product ID.
	 *
	 * @covers Sensei_Course::log_initial_publish_event
	 */
	public function testLogNoEventProduct() {
		$course_id = $this->factory->course->create(
			[
				'post_status' => 'draft',
			]
		);

		// Publish without product ID.
		wp_update_post(
			[
				'ID'          => $course_id,
				'post_status' => 'publish',
			]
		);

		Sensei()->post_types->fire_scheduled_initial_publish_actions();
		$events = Sensei_Test_Events::get_logged_events( 'sensei_course_publish' );
		$this->assertCount( 1, $events );

		// Ensure product ID is correct.
		$event = $events[0];
		$this->assertEquals( 0, $event['url_args']['product_count'] );
	}

	/**
	 * Test initial publish logging product count with multiple product IDs.
	 *
	 * @covers Sensei_Course::log_initial_publish_event
	 */
	public function testLogEventProductCountMultiProduct() {
		$course_id = $this->factory->course->create(
			[
				'post_status' => 'draft',
			]
		);
		add_post_meta( $course_id, '_course_woocommerce_product', 5 );
		add_post_meta( $course_id, '_course_woocommerce_product', 6 );

		// Publish.
		wp_update_post(
			[
				'ID'          => $course_id,
				'post_status' => 'publish',
			]
		);

		Sensei()->post_types->fire_scheduled_initial_publish_actions();
		$events = Sensei_Test_Events::get_logged_events( 'sensei_course_publish' );
		$this->assertCount( 1, $events, 'One event for sensei_course_publish should be recorded' );

		// Ensure product count is correct.
		$event = $events[0];
		$this->assertEquals( 2, $event['url_args']['product_count'], 'Event should have 2 products attached to the course' );
	}

	/**
	 * Checks to make sure standard users can view course content when the access permissions setting is disabled.
	 */
	public function testCanAccessCourseContentDisableAccessPermissionCan() {
		$course_instance = Sensei()->course;
		$user_id         = $this->factory->user->create();
		$course_id       = $this->factory->course->create();

		Sensei()->settings->set( 'access_permission', false );
		$result = $course_instance->can_access_course_content( $course_id, $user_id );
		Sensei()->settings->set( 'access_permission', true );

		$this->assertTrue( $result, 'Standard users should have access to course content when access permissions are disabled' );
	}

	/**
	 * Checks to make sure admins always have access to course content.
	 */
	public function testCanAccessCourseContentAdminCan() {
		$course_instance = Sensei()->course;
		$user_id         = $this->factory->user->create( [ 'role' => 'administrator' ] );
		$course_id       = $this->factory->course->create();

		$user = get_user_by( 'id', $user_id );
		$user->add_cap( 'manage_sensei' );

		$this->assertTrue( $course_instance->can_access_course_content( $course_id, $user_id ), 'Admins should have access to course content' );
	}

	/**
	 * Checks to make sure standard users who aren't enrolled can't view course content.
	 */
	public function testCanAccessCourseContentStandardUserCanNot() {
		$course_instance = Sensei()->course;
		$user_id         = $this->factory->user->create();
		$course_id       = $this->factory->course->create();

		$this->assertFalse( $course_instance->can_access_course_content( $course_id, $user_id ), 'Standard users who are not enrolled should not have access to course content' );
	}

	/**
	 * Checks to make sure standard users who are enrolled can view course content.
	 */
	public function testCanAccessCourseContentEnrolledStandardCan() {
		$this->prepareEnrolmentManager();

		$course_instance = Sensei()->course;
		$user_id         = $this->factory->user->create();
		$course_id       = $this->factory->course->create();

		$this->manuallyEnrolStudentInCourse( $user_id, $course_id );

		$this->assertTrue( $course_instance->can_access_course_content( $course_id, $user_id ), 'Standard users who are enrolled should have access to course content' );
	}

	/**
	 * Completing the last lesson of a course completes the course for the student.
	 *
	 * @covers Sensei_Course::update_status_after_lesson_change
	 */
	public function testUpdateStatusAfterLessonChange_WhenLessonHadCourse_CompletesCourse() {
		/* Arrange */
		$course_lessons = $this->factory->get_course_with_lessons( array( 'question_count' => 0 ) );
		$user_id        = $this->factory->user->create();
		$progress       = Sensei()->lesson_progress_repository->create( $course_lessons['lesson_ids'][0], $user_id );
		$progress->complete();
		Sensei()->lesson_progress_repository->save( $progress );

		/* Act */
		Sensei()->course->update_status_after_lesson_change( $user_id, $course_lessons['lesson_ids'][0] );

		/* Assert */
		self::assertTrue( Sensei_Utils::user_completed_course( $course_lessons['course_id'], $user_id ) );
	}

	/**
	 * Existing callers can continue after course progress creation fails.
	 *
	 * @dataProvider course_status_hooks
	 * @covers Sensei_Course::update_status_after_lesson_change
	 * @covers Sensei_Course::update_status_after_quiz_submission
	 */
	public function testUpdateStatusAfterLessonChange_InsertFailedWithoutGuard_DoesNotInterruptCaller( string $mode, string $hook ): void {
		$data     = $this->factory->get_course_with_lessons( array( 'question_count' => 1 ) );
		$user_id  = $this->factory->user->create();
		$quiz_id  = $data['quiz_ids'][0];
		$observed = false;
		$observer = static function () use ( &$observed ) {
			$observed = true;
		};
		update_post_meta( $quiz_id, '_quiz_lesson', $data['lesson_ids'][0] );
		add_action( $hook, $observer, 20 );

		try {
			$this->with_failed_progress_insert(
				$mode,
				'course',
				function () use ( $hook, $data, $user_id, $quiz_id ) {
					$id = false !== strpos( $hook, 'quiz' ) ? $quiz_id : $data['lesson_ids'][0];
					if ( 'sensei_user_quiz_grade' === $hook ) {
						do_action( $hook, $user_id, $id, 100, 50, 'auto' );
					} else {
						do_action( $hook, $user_id, $id );
					}

					self::assertNull( Sensei()->course_progress_repository->get( $data['course_id'], $user_id ), 'Failed creation must not leave course progress.' );
				}
			);
			self::assertTrue( $observed, 'Existing hook emitters must still reach later callbacks.' );
		} finally {
			remove_action( $hook, $observer, 20 );
		}
	}

	/**
	 * Guarded quiz actions receive failure results without changing hook arguments.
	 *
	 * @dataProvider progress_storage_modes
	 * @covers Sensei_Course::update_status_after_quiz_submission
	 */
	public function testUpdateStatusAfterQuizSubmission_InsertFailedWithinGuard_ReportsFailure( string $mode ): void {
		$data    = $this->factory->get_course_with_lessons( array( 'question_count' => 1 ) );
		$user_id = $this->factory->user->create();
		update_post_meta( $data['quiz_ids'][0], '_quiz_lesson', $data['lesson_ids'][0] );

		$result = $this->with_failed_progress_insert(
			$mode,
			'course',
			static function () use ( $data, $user_id ) {
				return \Sensei\Internal\Course_Status_Updates::run(
					static function () use ( $data, $user_id ) {
						do_action( 'sensei_user_quiz_grade', $user_id, $data['quiz_ids'][0], 100, 50, 'auto' );
					}
				);
			}
		);

		self::assertFalse( $result );
	}

	/**
	 * Existing hook emitters across progress storage modes.
	 *
	 * @return array
	 */
	public static function course_status_hooks(): array {
		$cases = array();
		foreach ( self::progress_storage_modes() as $name => $arguments ) {
			foreach ( array( 'sensei_user_lesson_end', 'sensei_user_lesson_reset', 'sensei_user_quiz_grade' ) as $hook ) {
				$cases[ $name . ' ' . $hook ] = array( $arguments[0], $hook );
			}
		}
		return $cases;
	}

	/**
	 * Test that the course completed page URL is returned.
	 *
	 * @covers Sensei_Course::get_view_results_link
	 * @covers Sensei_Course::get_course_completed_page_url
	 */
	public function testGetViewResultsLinkCourseCompletedPage() {
		$course_id = $this->factory->course->create();
		$page_id   = $this->factory->post->create(
			[
				'post_type'  => 'page',
				'post_title' => 'Course Completed',
			]
		);
		Sensei()->settings->set( 'course_completed_page', $page_id );

		$expected = home_url( "/?page_id={$page_id}&course_id={$course_id}" );
		$actual   = Sensei_Course::get_view_results_link( $course_id );

		$this->assertEquals( $expected, $actual );
	}

	/**
	 * Test that the course results page URL is returned.
	 *
	 * @covers Sensei_Course::get_view_results_link
	 * @covers Sensei_Course::get_course_completed_page_url
	 */
	public function testGetViewResultsLinkCourseResultsPage() {
		$course_id = $this->factory->course->create(
			[
				'post_name' => 'a-course',
			]
		);

		$expected = home_url( '/?course_results=a-course' );
		$actual   = Sensei_Course::get_view_results_link( $course_id );

		$this->assertEquals( $expected, $actual );
	}

	/**
	 * Test that the parameters are not added when hook function called out of the course archive page.
	 *
	 * @param bool $is_post_type_archive Returns true if the WP_Query is from an archive page.
	 * @param bool $is_main_query Returns true if the WP_Query is the main query.
	 * @param int $is_main_query_call_count Indicates the expectation for how many times $is_main_query will be called.
	 * @param bool $set_current_screen_to_admin_panel Setting this to true will make the is_admin check return true, and otherwise it will return false.
	 *
	 * @dataProvider data_testCourseArchiveOrderSetOrderByDoesNotAddParametersOutsideOfArchivePage
	 */
	public function testCourseArchiveOrderSetOrderByDoesNotAddParametersOutsideOfArchivePage( $is_post_type_archive, $is_main_query, $is_main_query_call_count, $set_current_screen_to_admin_panel ) {
		global $current_screen;
		$initial_current_screen = $current_screen;

		$wp_query = $this->createMock( 'WP_Query' );
		// Returns true for the course archive page, but also returns true when the query is from 'wp-admin -> Sensei LMS -> Courses' or 'shortcode'
		$wp_query->expects( $this->once() )
			->method( 'is_post_type_archive' )
			->with( 'course' )
			->willReturn( $is_post_type_archive );
		// We dont expect any parameter to be set the query.
		$wp_query->expects( $this->never() )
			->method( 'set' );
		// Returns 'true' for actual course archive page query, returns 'false' for queries generated by other sources, like shortcodes
		$wp_query->expects( $this->exactly( $is_main_query_call_count ) )
			->method( 'is_main_query' )
			->willReturn( $is_main_query );

		if ( $set_current_screen_to_admin_panel ) {
			// This will make the is_admin method return true.
			set_current_screen( 'edit-post' );
		}
		Sensei_Course::course_archive_set_order_by( $wp_query );

		// Reset $current_screen. This is needed for WordPress <= 5.8.
		// @see https://core.trac.wordpress.org/ticket/53431
		$current_screen = $initial_current_screen;
	}

	/**
	 * Data source for ::testCourseArchiveOrderSetOrderByDoesNotAddParametersOutsideOfArchivePage
	 *
	 * @return array
	 */
	public function data_testCourseArchiveOrderSetOrderByDoesNotAddParametersOutsideOfArchivePage() {
		return array(
			'Not an archive page query'              => array( false, true, 0, false ),
			'In case of shortcode'                   => array( true, false, 1, false ),
			'In case of admin dashboard for courses' => array( true, true, 1, true ),
		);
	}

	/**
	 * Test that the correct order parameter values are set for the WP_Query used in the course archive page.
	 *
	 * @param array  $request_parameters  $_REQUEST contents for the test. After the test the original values are restored.
	 * @param string $course_order_option Value for the `sensei_course_order` option. Empty means it is not specified and any other value is understood as enabled.
	 * @param string $expected_order_by   Expected ORDER BY value.
	 * @param string $expected_order      Expected ORDER value (ASC or DESC).
	 *
	 * @dataProvider data_testCourseArchiveOrderSetOrderBy
	 */
	public function testCourseArchiveOrderSetOrderBy( $request_parameters, $course_order_option, $expected_order_by, $expected_order ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$original_request_object = $_REQUEST;
		$_REQUEST                = $request_parameters;
		$wp_query                = $this->createMock( 'WP_Query' );

		// Mock request is for the course archive page.
		$wp_query->expects( $this->once() )
			->method( 'is_post_type_archive' )
			->with( 'course' )
			->willReturn( true );

		$wp_query->expects( $this->once() )
			->method( 'is_main_query' )
			->willReturn( true );

		// Set whether custom course order has been set or not.
		update_option( 'sensei_course_order', $course_order_option );
		// Create expectations for the correct 'orderby' and 'order' attributes.
		$wp_query->expects( $this->exactly( 2 ) )
			->method( 'set' )
			->withConsecutive(
				array( $this->equalTo( 'orderby' ), $this->equalTo( $expected_order_by ) ),
				array( $this->equalTo( 'order' ), $this->equalTo( $expected_order ) )
			);

		Sensei_Course::course_archive_set_order_by( $wp_query );

		// Restore original requests.
		$_REQUEST = $original_request_object;
	}

	/**
	 * Data source for ::testCourseArchiveOrderSetOrderBy
	 *
	 * @return array
	 */
	public function data_testCourseArchiveOrderSetOrderBy() {
		return array(
			'Default when no order set'                  => array( array(), '', 'date', 'DESC' ),
			'No order set and newness option selected'   => array( array( 'course-orderby' => 'newness' ), '', 'date', 'DESC' ),
			'No order set and title option selected'     => array( array( 'course-orderby' => 'title' ), '', 'title', 'ASC' ),
			'No order set and default option selected'   => array( array( 'course-orderby' => 'default' ), '', 'date', 'DESC' ),
			'Default when courses order is set'          => array( array(), 'anything', 'menu_order', 'ASC' ),
			'Order set and newness option selected'      => array( array( 'course-orderby' => 'newness' ), 'anything', 'date', 'DESC' ),
			'Order set and alphabetical option selected' => array( array( 'course-orderby' => 'title' ), 'anything', 'title', 'ASC' ),
			'Order set and default option selected'      => array( array( 'course-orderby' => 'default' ), 'anything', 'menu_order', 'ASC' ),
		);
	}

	public function testCourseClass_WhenInitialized_AddsHookToCompletionRedirect() {
		/* Assert. */
		$priority = has_action( 'template_redirect', [ Sensei()->course, 'maybe_redirect_to_login_from_course_completion' ] );
		$this->assertSame( 10, $priority );
	}

	public function testCompletionRedirect_WhenCalled_DoesNotRedirectIfLoggedIn() {
		/* Arrange. */
		$this->login_as_student();
		$this->prevent_wp_redirect();

		$page_id = $this->factory->post->create(
			[
				'post_type'  => 'page',
				'post_title' => 'Course Completed',
			]
		);
		Sensei()->settings->set( 'course_completed_page', $page_id );

		$this->go_to( get_permalink( Sensei()->settings->get( 'course_completed_page' ) ) );

		/* Act. */
		try {
			Sensei()->course->maybe_redirect_to_login_from_course_completion();
		} catch ( \Sensei_WP_Redirect_Exception $e ) {
			$redirect_status = $e->getCode();
		}

		/* Assert. */
		$this->assertFalse( isset( $redirect_status ) );
	}

	public function testCompletionRedirect_WhenCalled_DoesNotRedirectIfCompletionPageIsNotThere() {
		/* Arrange. */
		$this->prevent_wp_redirect();

		Sensei()->settings->set( 'course_completed_page', null );

		$normal_page_id = $this->factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Random Page',
			)
		);

		$this->go_to( get_permalink( $normal_page_id ) );

		/* Act. */
		try {
			Sensei()->course->maybe_redirect_to_login_from_course_completion();
		} catch ( \Sensei_WP_Redirect_Exception $e ) {
			$redirect_status = $e->getCode();
		}

		/* Assert. */
		$this->assertFalse( isset( $redirect_status ) );
	}

	public function testCompletionRedirect_WhenCalledForAnotherPage_DoesNotRedirectEvenIfCompletionPageExists() {
		/* Arrange. */
		$this->prevent_wp_redirect();

		$page_id = $this->factory->post->create(
			[
				'post_type'  => 'page',
				'post_title' => 'Course Completed',
			]
		);
		Sensei()->settings->set( 'course_completed_page', $page_id );

		$normal_page_id = $this->factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Random Page',
			)
		);

		$this->go_to( get_permalink( $normal_page_id ) );

		/* Act. */
		try {
			Sensei()->course->maybe_redirect_to_login_from_course_completion();
		} catch ( \Sensei_WP_Redirect_Exception $e ) {
			$redirect_status = $e->getCode();
		}

		/* Assert. */
		$this->assertFalse( isset( $redirect_status ) );
	}

	public function testCompletionRedirect_WhenCompletionPageExistsLoggedOut_PerformsRedirection() {
		/* Arrange. */
		$this->prevent_wp_redirect();
		$page_id = $this->factory->post->create(
			[
				'post_type'  => 'page',
				'post_title' => 'Course Completed',
			]
		);
		Sensei()->settings->set( 'course_completed_page', $page_id );

		$this->go_to( get_permalink( Sensei()->settings->get( 'course_completed_page' ) ) );

		/* Act. */
		try {
			Sensei()->course->maybe_redirect_to_login_from_course_completion();
		} catch ( \Sensei_WP_Redirect_Exception $e ) {
			$redirect_status = $e->getCode();
		}

		/* Assert. */
		$this->assertTrue( isset( $redirect_status ) );
	}

	public function testCompletionRedirect_WhenMyCoursesIsThere_PerformsRedirectionToMyCoursesPage() {
		/* Arrange. */
		$this->prevent_wp_redirect();
		$completion_page_id = $this->factory->post->create(
			[
				'post_type'  => 'page',
				'post_title' => 'Course Completed',
			]
		);

		$my_courses_page_id = $this->factory->post->create(
			[
				'post_type'  => 'page',
				'post_title' => 'My Courses',
			]
		);
		Sensei()->settings->set( 'course_completed_page', $completion_page_id );
		Sensei()->settings->set( 'my_course_page', $my_courses_page_id );

		$this->go_to( get_permalink( Sensei()->settings->get( 'course_completed_page' ) ) );

		/* Act. */
		try {
			Sensei()->course->maybe_redirect_to_login_from_course_completion();
		} catch ( \Sensei_WP_Redirect_Exception $e ) {
			$redirect_status   = $e->getCode();
			$redirect_location = $e->getMessage();
		}

		/* Assert. */
		$this->assertTrue( isset( $redirect_status ) );
		$this->assertStringContainsString( get_permalink( $my_courses_page_id ), $redirect_location );
	}

	/**
	 * A shared completion and My Courses page sends guests to WordPress login and preserves the completion URL.
	 *
	 * @covers Sensei_Course::maybe_redirect_to_login_from_course_completion
	 */
	public function testMaybeRedirectToLoginFromCourseCompletion_SamePageWasSetForMyCourses_RedirectsGuestToWordPressLogin(): void {
		/* Arrange. */
		wp_set_current_user( 0 );
		$this->prevent_wp_redirect();

		$original_settings = Sensei()->settings->settings;
		$page_id           = $this->factory->post->create( array( 'post_type' => 'page' ) );
		$course_id         = $this->factory->course->create();
		$completion_url    = add_query_arg(
			array(
				'course_id'  => $course_id,
				'utm_source' => 'course-email',
			),
			get_permalink( $page_id )
		);
		Sensei()->settings->set( 'course_completed_page', $page_id );
		Sensei()->settings->set( 'my_course_page', $page_id );
		$this->go_to( $completion_url );

		/* Act. */
		$redirect = null;
		try {
			Sensei()->course->maybe_redirect_to_login_from_course_completion();
		} catch ( Sensei_WP_Redirect_Exception $e ) {
			$redirect = $e;
		} finally {
			Sensei()->settings->settings = $original_settings;
		}

		/* Assert. */
		$this->assertNotNull( $redirect, 'A guest should be redirected to log in.' );
		$this->assertSame( 303, $redirect->getCode(), 'The completion redirect should use HTTP 303.' );
		$this->assertSame( '/wp-login.php', wp_parse_url( $redirect->getMessage(), PHP_URL_PATH ), 'Guests should be sent to WordPress login.' );

		wp_parse_str( wp_parse_url( $redirect->getMessage(), PHP_URL_QUERY ), $redirect_query );
		$this->assertSame(
			wp_make_link_relative( $completion_url ),
			$redirect_query['redirect_to'] ?? null,
			'WordPress login should return the learner to the requested course completion URL.'
		);
	}

	public function testCompletionRedirect_WhenMyCoursesPageNotThere_PerformsRedirectionToWpLoginPage() {
		/* Arrange. */
		$this->prevent_wp_redirect();
		$page_id = $this->factory->post->create(
			[
				'post_type'  => 'page',
				'post_title' => 'Course Completed',
			]
		);
		Sensei()->settings->set( 'course_completed_page', $page_id );
		Sensei()->settings->set( 'my_course_page', null );

		$this->go_to( get_permalink( Sensei()->settings->get( 'course_completed_page' ) ) );

		/* Act. */
		try {
			Sensei()->course->maybe_redirect_to_login_from_course_completion();
		} catch ( \Sensei_WP_Redirect_Exception $e ) {
			$redirect_status   = $e->getCode();
			$redirect_location = $e->getMessage();
		}

		/* Assert. */
		$this->assertTrue( isset( $redirect_status ) );
		$this->assertStringContainsString( home_url( '/wp-login.php' ), $redirect_location );
	}

	public function testSelfEnrollmentNotAllowedMessage_WhenCourseDoesntAllowSelfEnrollment_AddsNotice(): void {
		/* Arrange */
		global $post;

		$course_id        = $this->factory->course->create();
		$post             = get_post( $course_id );
		$notices          = $this->createMock( Sensei_Notices::class );
		Sensei()->notices = $notices;

		update_post_meta( $course_id, '_sensei_self_enrollment_not_allowed', true );

		/* Expect & Act */
		$notices->expects( self::once() )
			->method( 'add_notice' )
			->with( $this->stringContains( 'Please contact the course administrator to sign up for this course.' ) );
		Sensei_Course::self_enrollment_not_allowed_message();
	}

	public function testSelfEnrollmentNotAllowedMessage_WhenCourseAllowsSelfEnrollment_DoesNotAddNotice(): void {
		/* Arrange */
		global $post;

		$course_id        = $this->factory->course->create();
		$post             = get_post( $course_id );
		$notices          = $this->createMock( Sensei_Notices::class );
		Sensei()->notices = $notices;

		/* Expect & Act */
		$notices->expects( self::never() )
			->method( 'add_notice' );
		Sensei_Course::self_enrollment_not_allowed_message();
	}

	public function testSelfEnrollmentNotAllowedMessage_WhenCourseDoesntAllowSelfEnrollmentAndUserIsEnrolled_DoesNotAddNotice(): void {
		/* Arrange */
		$this->login_as_student();
		global $post;

		$course_id        = $this->factory->course->create();
		$post             = get_post( $course_id );
		$notices          = $this->createMock( Sensei_Notices::class );
		Sensei()->notices = $notices;

		update_post_meta( $course_id, '_sensei_self_enrollment_not_allowed', true );

		$this->manuallyEnrolStudentInCourse( get_current_user_id(), $course_id );

		/* Expect & Act */
		$notices->expects( self::never() )
			->method( 'add_notice' );
		Sensei_Course::self_enrollment_not_allowed_message();
	}

	/**
	 * Test archive header is not output when not on course archive.
	 *
	 * @covers Sensei_Course::archive_header
	 */
	public function testArchiveHeader_WhenNotCourseArchive_DoesNotOutput() {
		// Arrange.
		$this->go_to( '/' ); // Go to home page.

		// Act.
		ob_start();
		Sensei_Course::archive_header();
		$output = ob_get_clean();

		// Assert.
		$this->assertEmpty( $output );
	}

	/**
	 * Test archive header with default wrappers.
	 *
	 * @covers Sensei_Course::archive_header
	 */
	public function testArchiveHeader_OnCourseArchive_OutputsDefaultHeader() {
		// Arrange.
		$this->go_to( '/?post_type=course' );

		// Mock is_post_type_archive to return true.
		global $wp_query;
		$wp_query->is_post_type_archive = true;

		// Act.
		ob_start();
		Sensei_Course::archive_header();
		$output = ob_get_clean();

		// Assert.
		$this->assertStringContainsString( '<header class="archive-header"><h1>', $output );
		$this->assertStringContainsString( '</h1></header>', $output );
	}

	/**
	 * Test archive header with custom wrappers.
	 *
	 * @covers Sensei_Course::archive_header
	 */
	public function testArchiveHeader_WithCustomWrappers_OutputsCustomHeader() {
		// Arrange.
		$this->go_to( '/?post_type=course' );

		// Mock is_post_type_archive to return true.
		global $wp_query;
		$wp_query->is_post_type_archive = true;

		// Act.
		ob_start();
		Sensei_Course::archive_header( '', '<div class="custom">', '</div>' );
		$output = ob_get_clean();

		// Assert.
		$this->assertStringContainsString( '<div class="custom">', $output );
		$this->assertStringContainsString( '</div>', $output );
	}

	/**
	 * Test archive header for course category.
	 *
	 * @covers Sensei_Course::archive_header
	 */
	public function testArchiveHeader_OnCourseCategoryArchive_OutputsCategoryHeader() {
		// Arrange.
		// Register the taxonomy with proper labels.
		register_taxonomy(
			'course-category',
			'course',
			array(
				'labels' => array(
					'name' => 'Course Categories',
				),
			)
		);

		// Create a test category.
		$term = wp_insert_term( 'Test Category', 'course-category' );
		if ( is_wp_error( $term ) ) {
			$this->fail( 'Failed to create test category: ' . $term->get_error_message() );
		}

		$term_obj = get_term( $term['term_id'], 'course-category' );

		// Set up the WordPress query environment.
		global $wp_query;
		$wp_query                       = new WP_Query();
		$wp_query->is_tax               = true;
		$wp_query->is_archive           = true;
		$wp_query->is_post_type_archive = true;
		$wp_query->set( 'post_type', 'course' );
		$wp_query->queried_object    = $term_obj;
		$wp_query->queried_object_id = $term_obj->term_id;

		// Mock is_tax() to return true for course-category.
		add_filter(
			'is_tax',
			function ( $is_tax, $taxonomy = '' ) {
				if ( 'course-category' === $taxonomy ) {
					return true;
				}
				return $is_tax;
			},
			10,
			2
		);

		// Act.
		ob_start();
		Sensei_Course::archive_header();
		$output = ob_get_clean();

		// Assert.
		$this->assertStringContainsString( 'Course Categories Archives: Test Category', $output );

		// Cleanup.
		remove_all_filters( 'is_tax' );
	}

	/**
	 * A secondary query that returns courses — whether `post_type` is `course` (e.g. the Course List
	 * block / Query Loop) or an array that includes `course` (e.g. teacher author archives, which merge
	 * `course` into the existing post types) or `any` (e.g. Jetpack Search, which loads its results with
	 * `post_type => any`) — must skip object term cache priming so the large
	 * `sensei_learner` taxonomy is not loaded into memory.
	 *
	 * @dataProvider data_postTypesIncludingCourse
	 *
	 * @param string|array $post_type The post type query var to run the secondary query with.
	 */
	public function testDisableTermCacheOnCourseQueries_PostTypeIncludesCourse_SkipsLearnerTermPriming( $post_type ) {
		// Arrange: a course with a learner term attached, with its relationship cache cleared.
		$relationships_group = Sensei_PostTypes::LEARNER_TAXONOMY_NAME . '_relationships';
		$course_id           = $this->factory->course->create();
		wp_set_object_terms( $course_id, 'user-1', Sensei_PostTypes::LEARNER_TAXONOMY_NAME );
		wp_cache_delete( $course_id, $relationships_group );

		// Act: run a secondary (non-main) query that returns courses.
		$query = new WP_Query( array( 'post_type' => $post_type ) );

		// Assert.
		self::assertFalse( $query->is_main_query(), 'The query should be a secondary query, not the main query.' );
		self::assertFalse( $query->get( 'update_post_term_cache' ), 'Course queries should disable term cache priming.' );
		self::assertFalse( wp_cache_get( $course_id, $relationships_group ), 'Learner term relationships should not be primed into the object cache.' );
	}

	/**
	 * Data source for ::testDisableTermCacheOnCourseQueries_PostTypeIncludesCourse_SkipsLearnerTermPriming
	 *
	 * @return array
	 */
	public function data_postTypesIncludingCourse() {
		return array(
			'course post type'                => array( 'course' ),
			'array of post types with course' => array( array( 'post', 'course' ) ),
			'any post type'                   => array( 'any' ),
		);
	}

	/**
	 * Non-course queries must be left untouched so their term cache is still primed as usual.
	 */
	public function testDisableTermCacheOnCourseQueries_NonCourseQuery_LeavesTermPrimingEnabled() {
		// Arrange: a post with a category, with its relationship cache cleared.
		$post_id = $this->factory->post->create();
		wp_set_object_terms( $post_id, 'Test Category', 'category' );
		wp_cache_delete( $post_id, 'category_relationships' );

		// Act.
		$query = new WP_Query( array( 'post_type' => 'post' ) );

		// Assert.
		self::assertNotFalse( $query->get( 'update_post_term_cache' ), 'Non-course queries should keep term cache priming enabled.' );
		self::assertNotFalse( wp_cache_get( $post_id, 'category_relationships' ), 'Non-course queries should still prime the term cache.' );
	}

	/**
	 * The lessons of a course come back in the order of their course positions, whatever their dates.
	 *
	 * @covers Sensei_Course::course_lessons
	 */
	public function testCourseLessons_PositionsStored_ReturnsTheLessonsInPositionOrder() {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$lesson_ids = array();
		foreach ( array( 3, 1, 2 ) as $index => $position ) {
			$lesson_ids[ $position ] = $this->factory->lesson->create(
				array(
					'post_date'  => '2020-01-0' . ( $index + 1 ) . ' 00:00:00',
					'meta_input' => array(
						'_lesson_course'       => $course_id,
						'_order_' . $course_id => $position,
					),
				)
			);
		}

		/* Act. */
		$actual = Sensei()->course->course_lessons( $course_id, 'publish', 'ids' );

		/* Assert. */
		self::assertSame( array( $lesson_ids[1], $lesson_ids[2], $lesson_ids[3] ), $actual );
	}

	/**
	 * A lesson whose course position is zero or empty sorts after the lessons with a position.
	 *
	 * @covers Sensei_Course::course_lessons
	 * @dataProvider data_unpositionedCoursePositions
	 *
	 * @param string|null $position Value stored as the course position, or null for no meta.
	 */
	public function testCourseLessons_UnpositionedValueStored_SortsTheLessonLast( $position ) {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$meta_input = array( '_lesson_course' => $course_id );
		if ( null !== $position ) {
			$meta_input[ '_order_' . $course_id ] = $position;
		}
		$unpositioned_lesson = $this->factory->lesson->create(
			array(
				'post_date'  => '2020-01-01 00:00:00',
				'meta_input' => $meta_input,
			)
		);
		$positioned_lesson   = $this->factory->lesson->create(
			array(
				'post_date'  => '2020-01-02 00:00:00',
				'meta_input' => array(
					'_lesson_course'       => $course_id,
					'_order_' . $course_id => 1,
				),
			)
		);

		/* Act. */
		$actual = Sensei()->course->course_lessons( $course_id, 'publish', 'ids' );

		/* Assert. */
		self::assertSame( array( $positioned_lesson, $unpositioned_lesson ), $actual );
	}

	/**
	 * Course position values that count as no position.
	 *
	 * @return array
	 */
	public function data_unpositionedCoursePositions() {
		return array(
			'no meta'      => array( null ),
			'zero'         => array( '0' ),
			'empty string' => array( '' ),
		);
	}

	/**
	 * The legacy single course page lists the lessons in the stored root lesson order.
	 *
	 * @covers Sensei_Course::load_single_course_lessons_query
	 */
	public function testLoadSingleCourseLessonsQuery_RootLessonOrderStored_QueriesTheLessonsInThatOrder() {
		/* Arrange. */
		global $post, $wp_query;
		$course       = $this->factory->get_course_with_lessons(
			array(
				'lesson_count'   => 3,
				'question_count' => 0,
			)
		);
		$lesson_order = array_reverse( $course['lesson_ids'] );
		Sensei()->course_lessons_repository->set_root_lesson_order( $course['course_id'], $lesson_order );
		$post = get_post( $course['course_id'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		/* Act. */
		Sensei_Course::load_single_course_lessons_query();
		$actual = wp_list_pluck( $wp_query->posts, 'ID' );

		/* Assert. */
		self::assertSame( $lesson_order, $actual );
	}

	/**
	 * Without a stored root lesson order, the legacy single course page lists the lessons of that course only.
	 *
	 * @covers Sensei_Course::load_single_course_lessons_query
	 */
	public function testLoadSingleCourseLessonsQuery_NoRootLessonOrderStored_QueriesTheCourseLessonsOnly() {
		/* Arrange. */
		global $post, $wp_query;
		$course = $this->factory->get_course_with_lessons(
			array(
				'lesson_count'   => 2,
				'question_count' => 0,
			)
		);
		$this->factory->get_course_with_lessons( array( 'question_count' => 0 ) );
		Sensei()->course_lessons_repository->set_root_lesson_order( $course['course_id'], array() );
		$post = get_post( $course['course_id'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		/* Act. */
		Sensei_Course::load_single_course_lessons_query();

		/* Assert. */
		self::assertEqualsCanonicalizing( $course['lesson_ids'], wp_list_pluck( $wp_query->posts, 'ID' ) );
	}

	/**
	 * The legacy single course page lists the course lessons outside its modules only.
	 *
	 * @covers Sensei_Course::load_single_course_lessons_query
	 */
	public function testLoadSingleCourseLessonsQuery_CourseWithModuleGiven_QueriesTheLessonsOutsideModulesOnly() {
		/* Arrange. */
		global $post, $wp_query;
		$course                = $this->factory->get_course_with_lessons(
			array(
				'question_count' => 0,
				'module_count'   => 1,
			)
		);
		$lesson_outside_module = $this->factory->lesson->create();
		Sensei()->course_lessons_repository->attach_lesson( $lesson_outside_module, $course['course_id'] );
		$post = get_post( $course['course_id'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		/* Act. */
		Sensei_Course::load_single_course_lessons_query();

		/* Assert. */
		self::assertSame( array( $lesson_outside_module ), wp_list_pluck( $wp_query->posts, 'ID' ) );
	}

	/**
	 * The preview lesson count of a course ignores the preview lessons of other courses.
	 *
	 * @covers Sensei_Course::course_lesson_preview_count
	 */
	public function testCourseLessonPreviewCount_PreviewLessonsInTwoCoursesGiven_CountsTheCourseOnes() {
		/* Arrange. */
		$course       = $this->factory->get_course_with_lessons(
			array(
				'lesson_count'   => 2,
				'question_count' => 0,
			)
		);
		$other_course = $this->factory->get_course_with_lessons( array( 'question_count' => 0 ) );
		update_post_meta( $course['lesson_ids'][0], '_lesson_preview', 'preview' );
		update_post_meta( $other_course['lesson_ids'][0], '_lesson_preview', 'preview' );

		/* Act. */
		$actual = Sensei()->course->course_lesson_preview_count( $course['course_id'] );

		/* Assert. */
		self::assertSame( 1, $actual );
	}

	public function testSaveCourseNotificationMetaBox_UserWhoCannotEditTheCourseGiven_DoesNotSaveTheSetting() {
		/* Arrange. */
		$course_id = $this->factory->course->create( array( 'post_author' => $this->get_user_by_role( 'teacher' ) ) );
		$this->login_as_teacher_b();
		$_POST['_sensei_course_notification']        = wp_create_nonce( 'update-course-notification-setting' );
		$_POST['disable_sensei_course_notification'] = 'on';

		/* Act. */
		Sensei()->course->save_course_notification_meta_box( $course_id );

		/* Assert. */
		$this->assertSame( '', get_post_meta( $course_id, 'disable_notification', true ) );
	}

	public function testSaveCourseNotificationMetaBox_CourseAuthorGiven_SavesTheSetting() {
		/* Arrange. */
		$course_id = $this->factory->course->create( array( 'post_author' => $this->get_user_by_role( 'teacher' ) ) );
		$this->login_as_teacher();
		$_POST['_sensei_course_notification']        = wp_create_nonce( 'update-course-notification-setting' );
		$_POST['disable_sensei_course_notification'] = 'on';

		/* Act. */
		Sensei()->course->save_course_notification_meta_box( $course_id );

		/* Assert. */
		$this->assertSame( '1', get_post_meta( $course_id, 'disable_notification', true ) );
	}
}
