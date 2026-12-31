<?php
/**
 * Tests for Sensei_Course_Manual_Enrolment_Provider class.
 *
 * @group course-enrolment
 */
require_once SENSEI_TEST_FRAMEWORK_DIR . '/trait-sensei-progress-insert-failure-helpers.php';

class Sensei_Course_Manual_Enrolment_Provider_Test extends WP_UnitTestCase {
	use Sensei_Course_Enrolment_Manual_Test_Helpers;
	use Sensei_Progress_Insert_Failure_Helpers;

	/**
	 * Setup function.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->factory = new Sensei_Factory();

		self::resetSiteWideLegacyEnrolmentFlag();
		self::resetCourseEnrolmentProviders();
		self::resetLegacyFilters();
		self::resetCourseEnrolmentManager();
	}

	/**
	 * Restore progress storage after each test.
	 */
	public function tearDown(): void {
		$this->restore_progress_storage_mode();

		parent::tearDown();
	}

	/**
	 * Clean up after all tests.
	 */
	public static function tearDownAfterClass(): void {
		parent::tearDownAfterClass();
		self::resetSiteWideLegacyEnrolmentFlag();
		self::resetCourseEnrolmentProviders();
		self::resetLegacyFilters();
		self::resetCourseEnrolmentManager();
	}

	/**
	 * Ensures the manual provider is registered.
	 */
	public function testProviderIsRegistered() {
		$providers = Sensei_Course_Enrolment_Manager::instance()->get_all_enrolment_providers();

		$this->assertTrue( isset( $providers[ Sensei_Course_Manual_Enrolment_Provider::instance()->get_id() ] ), '`manual` provider key should be set' );
		$this->assertTrue( $providers[ Sensei_Course_Manual_Enrolment_Provider::instance()->get_id() ] instanceof Sensei_Course_Manual_Enrolment_Provider, '`manual` provider should be of class Sensei_Course_Manual_Enrolment_Provider' );
	}

	/**
	 * This provider should handle every course.
	 */
	public function testHandlesEnrolmentAlways() {
		$course_id = $this->getSimpleCourseId();
		$provider  = $this->getManualEnrolmentProvider();

		$this->assertTrue( $provider->handles_enrolment( $course_id ), 'Manual provider should handle enrolment for all courses' );
	}

	/**
	 * Failed course progress must not report successful manual enrollment.
	 *
	 * @dataProvider progress_storage_modes
	 * @covers Sensei_Course_Manual_Enrolment_Provider::enrol_learner
	 */
	public function testEnrolLearner_CourseInsertFailed_ReturnsFalseAndCanRetry( string $mode ): void {
		$course_id = $this->getSimpleCourseId();
		$user_id   = $this->getStandardStudentUserId();
		$provider  = $this->getManualEnrolmentProvider();

		$this->with_failed_progress_insert(
			$mode,
			'course',
			function ( $fault_filter ) use ( $course_id, $user_id, $provider ) {
				$course_enrolment = Sensei_Course_Enrolment::get_course_instance( $course_id );
				$course_enrolment->is_enrolled( $user_id );
				$hook_count = did_action( 'sensei_manual_enrolment_learner_enrolled' );
				$result     = $provider->enrol_learner( $user_id, $course_id );

				self::assertFalse( $result, 'Failed course progress must not report enrollment success.' );
				self::assertNull( Sensei()->course_progress_repository->get( $course_id, $user_id ), 'No invalid course progress may be returned.' );
				remove_filter( 'query', $fault_filter );
				$result = $provider->enrol_learner( $user_id, $course_id );

				self::assertTrue( $result, 'A retry must recover already-saved provider enrollment.' );
				self::assertNotNull( Sensei()->course_progress_repository->get( $course_id, $user_id ), 'The recovered enrollment must have course progress.' );
				self::assertTrue( $course_enrolment->is_enrolled( $user_id ), 'Retry must replace a cached negative enrollment result.' );
				$term = Sensei_Learner::get_learner_term( $user_id );
				self::assertTrue( has_term( $term->term_id, Sensei_PostTypes::LEARNER_TAXONOMY_NAME, $course_id ), 'Retry must persist taxonomy access.' );
				self::assertSame( $hook_count + 1, did_action( 'sensei_manual_enrolment_learner_enrolled' ), 'Recovered enrollment must announce success once.' );
			}
		);
	}

	/**
	 * An ordinary access check must recover saved manual enrollment after an insert fault.
	 *
	 * @dataProvider progress_storage_modes
	 * @covers Sensei_Course_Manual_Enrolment_Provider::enrol_learner
	 */
	public function testEnrolLearner_CourseInsertFailed_InvalidatesCachedAccessResult( string $mode ): void {
		$course_id = $this->getSimpleCourseId();
		$user_id   = $this->getStandardStudentUserId();
		$provider  = $this->getManualEnrolmentProvider();

		$this->with_failed_progress_insert(
			$mode,
			'course',
			function ( $fault_filter ) use ( $course_id, $user_id, $provider ) {
				$course_enrolment = Sensei_Course_Enrolment::get_course_instance( $course_id );
				$initial_access   = $course_enrolment->is_enrolled( $user_id );

				$result = $provider->enrol_learner( $user_id, $course_id );
				remove_filter( 'query', $fault_filter );
				$recovered_access = $course_enrolment->is_enrolled( $user_id );

				self::assertFalse( $initial_access, 'The initial ordinary check must cache denied access.' );
				self::assertFalse( $result, 'The failed insert must reject the manual enrollment operation.' );
				self::assertTrue( $provider->is_enrolled( $user_id, $course_id ), 'The separately saved manual provider status must remain available.' );
				self::assertTrue( $recovered_access, 'The next ordinary access check must recover without a second manual enrollment.' );
				self::assertNotNull( Sensei()->course_progress_repository->get( $course_id, $user_id ), 'Access recovery must create the required course progress.' );
			}
		);
	}

	/**
	 * Tests to make sure legacy isn't migrated because they might have installed on Sensei 3.0.0 and then are now upgrading to 3.1.0.
	 */
	public function testIsEnrolledLegacyNoMigrateVersion() {
		$provider   = $this->getManualEnrolmentProvider();
		$course_id  = $this->getSimpleCourseId();
		$student_id = $this->getStandardStudentUserId();

		// Start course progress for the student and simulate a legacy enrolment.
		$this->legacyEnrolStudentStartCourseProgress( $student_id, $course_id );

		$this->assertFalse( get_option( 'sensei_enrolment_legacy' ), 'The site-wide legacy enrolment flag should not have been set.' );

		$is_enrolled = $provider->is_enrolled( $student_id, $course_id );
		$this->assertFalse( $this->wasLegacyEnrolmentChecked( $student_id, $course_id ), 'Legacy enrolment status for user should not have been checked.' );
		$this->assertFalse( $is_enrolled, 'The user should have not been enrolled because they were not upgrading from a pre-3.0 version.' );
	}

	/**
	 * Tests to make sure enrolment isn't given when the `sensei_is_legacy_enrolled` filters to a false value.
	 */
	public function testIsEnrolledLegacyNoMigrateFilter() {
		$provider   = $this->getManualEnrolmentProvider();
		$course_id  = $this->getSimpleCourseId();
		$student_id = $this->getStandardStudentUserId();

		// Start course progress for the student and simulate a legacy enrolment.
		$this->legacyEnrolStudentStartCourseProgress( $student_id, $course_id );
		$this->simulateUpgradingFromSensei2ToSensei3();
		add_filter( 'sensei_is_legacy_enrolled', '__return_false' );

		$this->assertNotEmpty( get_option( 'sensei_enrolment_legacy' ), 'The site-wide legacy enrolment flag should have been set.' );

		$is_enrolled = $provider->is_enrolled( $student_id, $course_id );
		$this->assertTrue( $this->wasLegacyEnrolmentChecked( $student_id, $course_id ), 'Legacy enrolment status for user should have been checked.' );
		$this->assertFalse( $is_enrolled, 'The user should not have been enrolled due to legacy enrolment being blocked from the filter.' );
	}

	/**
	 * Tests that a false legacy migration marker persists and is not checked again after reload.
	 */
	public function testIsEnrolled_LegacyFilterReturnsFalse_MigrationMarkerPersistsAcrossReload() {
		$provider   = $this->getManualEnrolmentProvider();
		$course_id  = $this->getSimpleCourseId();
		$student_id = $this->getStandardStudentUserId();

		$this->legacyEnrolStudentStartCourseProgress( $student_id, $course_id );
		$this->simulateUpgradingFromSensei2ToSensei3();

		$filter_calls  = 0;
		$legacy_filter = static function () use ( &$filter_calls ) {
			++$filter_calls;

			return false;
		};

		add_filter( 'sensei_is_legacy_enrolled', $legacy_filter );

		try {
			Sensei_Enrolment_Provider_State_Store::reset();
			$first_result = $provider->is_enrolled( $student_id, $course_id );

			Sensei_Enrolment_Provider_State_Store::reset();
			$second_result    = $provider->is_enrolled( $student_id, $course_id );
			$provider_state   = Sensei_Course_Enrolment::get_course_instance( $course_id )->get_provider_state( $provider, $student_id );
			$migration_marker = $provider_state->get_stored_value( Sensei_Course_Manual_Enrolment_Provider::DATA_KEY_LEGACY_MIGRATION );
		} finally {
			remove_filter( 'sensei_is_legacy_enrolled', $legacy_filter );
			Sensei_Enrolment_Provider_State_Store::reset();
		}

		self::assertFalse( $first_result, 'The user should not be enrolled when the legacy filter returns false' );
		self::assertFalse( $second_result, 'The user should not be enrolled after reloading the migration marker' );
		self::assertSame( 1, $filter_calls, 'Legacy migration should run only once per user and course' );
		self::assertFalse( $migration_marker, 'The false legacy migration marker should persist' );
	}

	/**
	 * Tests to make sure enrolment isn't provided on migration when the user doesn't have course progress.
	 */
	public function testIsEnrolledLegacyNoMigrateNoProgress() {
		$provider   = $this->getManualEnrolmentProvider();
		$course_id  = $this->getSimpleCourseId();
		$student_id = $this->getStandardStudentUserId();

		$this->simulateUpgradingFromSensei2ToSensei3();

		$this->assertNotEmpty( get_option( 'sensei_enrolment_legacy' ), 'The site-wide legacy enrolment flag should have been set.' );

		$is_enrolled = $provider->is_enrolled( $student_id, $course_id );
		$this->assertFalse( $this->wasLegacyEnrolmentChecked( $student_id, $course_id ), 'Legacy enrolment status for user should not have been checked.' );
		$this->assertFalse( $is_enrolled, 'The user should not have been enrolled because they were not enrolled previously.' );
	}

	/**
	 * Tests to make sure enrolment is migrated when user is coming from a pre-3.0 version of Sensei and has course progress.
	 */
	public function testIsEnrolledLegacyMigrateWithCourseProgress() {
		$provider   = $this->getManualEnrolmentProvider();
		$course_id  = $this->getSimpleCourseId();
		$student_id = $this->getStandardStudentUserId();

		// Start course progress for the student and simulate a legacy enrolment.
		$this->legacyEnrolStudentStartCourseProgress( $student_id, $course_id );
		$this->simulateUpgradingFromSensei2ToSensei3();

		$this->assertNotEmpty( get_option( 'sensei_enrolment_legacy' ), 'The site-wide legacy enrolment flag should have been set.' );

		$is_enrolled = $provider->is_enrolled( $student_id, $course_id );
		$this->assertTrue( $this->wasLegacyEnrolmentChecked( $student_id, $course_id ), 'Legacy enrolment status for user should have been checked.' );
		$this->assertTrue( $is_enrolled, 'The user should have been enrolled due to legacy enrolment from course progress.' );
	}

	/**
	 * Legacy enrolment filters receive a comment ID even when tables supply progress.
	 *
	 * @covers Sensei_Course_Manual_Enrolment_Provider::get_initial_enrolment_status
	 */
	public function testIsEnrolled_TableProgressSelected_PassesCommentIdToLegacyFilter(): void {
		$this->set_progress_storage_mode( 'tables' );
		$provider            = $this->getManualEnrolmentProvider();
		$course_id           = $this->getSimpleCourseId();
		$student_id          = $this->getStandardStudentUserId();
		$table_progress      = Sensei()->course_progress_repository->create( $course_id, $student_id );
		$comments_repository = Sensei()->course_progress_repository_factory->create_comments_based_repository();
		$comment_progress    = $comments_repository->get( $course_id, $student_id );

		if ( $table_progress->get_id() === $comment_progress->get_id() ) {
			$comments_repository->delete( $comment_progress );
			$comment_progress = $comments_repository->create( $course_id, $student_id );
		}

		self::assertNotSame(
			$table_progress->get_id(),
			$comment_progress->get_id(),
			'The fixture must use distinct table and comment IDs.'
		);

		$started_at = '2020-01-02 03:04:05';
		update_comment_meta( $comment_progress->get_id(), 'start', $started_at );
		$this->simulateUpgradingFromSensei2ToSensei3();

		$filtered_start = null;
		$observer       = static function (
			$is_enrolled,
			$user_id,
			$filtered_course_id,
			$progress_comment_id
		) use ( &$filtered_start ) {
			$filtered_start = get_comment_meta( $progress_comment_id, 'start', true );

			return $is_enrolled;
		};
		add_filter( 'sensei_is_legacy_enrolled', $observer, 10, 4 );

		try {
			$provider->is_enrolled( $student_id, $course_id );

			self::assertSame( $started_at, $filtered_start );
		} finally {
			remove_filter( 'sensei_is_legacy_enrolled', $observer, 10 );
		}
	}

	/**
	 * Tests to make sure student is enrolled only when the user meta is set directly in provider state.
	 */
	public function testIsEnrolledWithDirectEnrolment() {
		$provider   = $this->getManualEnrolmentProvider();
		$course_id  = $this->getSimpleCourseId();
		$student_id = $this->getStandardStudentUserId();

		$this->directlyEnrolStudent( $student_id, $course_id );

		$is_enrolled = $provider->is_enrolled( $student_id, $course_id );
		$this->assertFalse( $this->wasLegacyEnrolmentChecked( $student_id, $course_id ), 'Legacy enrolment status for user should not have been checked.' );
		$this->assertTrue( $is_enrolled, 'The user should have been enrolled when directly enrolled in provider state.' );

		$this->directlyWithdrawStudent( $student_id, $course_id );
		$is_enrolled_post_withdrawal = $provider->is_enrolled( $student_id, $course_id );
		$this->assertFalse( $is_enrolled_post_withdrawal, 'The user should have been withdrawn when the user was directly withdrawn from provider state storage.' );
	}

	/**
	 * Tests the simple functionality of enrolling a student manually.
	 */
	public function testEnrolStudent() {
		$provider     = $this->getManualEnrolmentProvider();
		$course_id    = $this->getSimpleCourseId();
		$student_id   = $this->getStandardStudentUserId();
		$student_term = Sensei_Learner::get_learner_term( $student_id );

		$this->assertFalse( $provider->is_enrolled( $student_id, $course_id ), 'Student should not be enrolled before we enrol them.' );

		$provider->enrol_learner( $student_id, $course_id );

		$this->assertTrue( $provider->is_enrolled( $student_id, $course_id ), 'Student should now be enrolled.' );
	}

	/**
	 * Tests the simple functionality of withdrawing a student's manual enrolment.
	 */
	public function testWithdrawStudent() {
		$provider     = $this->getManualEnrolmentProvider();
		$course_id    = $this->getSimpleCourseId();
		$student_id   = $this->getStandardStudentUserId();
		$student_term = Sensei_Learner::get_learner_term( $student_id );

		$this->directlyEnrolStudent( $student_id, $course_id );
		$this->assertTrue( $provider->is_enrolled( $student_id, $course_id ), 'Student should be enrolled after directly enrolling them.' );

		$provider->withdraw_learner( $student_id, $course_id );

		$this->assertFalse( $provider->is_enrolled( $student_id, $course_id ), 'Student should not be enrolled after withdrawing them from the course.' );
	}

	/**
	 * Test debug messages are generated correctly for learner without legacy migration.
	 */
	public function testDebugEnrolledNoLegacy() {
		$provider   = $this->getManualEnrolmentProvider();
		$course_id  = $this->getSimpleCourseId();
		$student_id = $this->getStandardStudentUserId();

		$debug          = $provider->debug( $student_id, $course_id );
		$expected_debug = [
			__( 'Student manual enrollment <strong>was not migrated</strong> from a legacy version of Sensei LMS.', 'sensei-lms' ),
		];

		$this->assertEquals( $expected_debug, $debug );
	}

	/**
	 * Test debug messages are generated correctly for a learner with legacy migration who wasn't enrolled from legacy.
	 */
	public function testDebugEnrolledLegacyNotEnrolled() {
		$provider   = $this->getManualEnrolmentProvider();
		$course_id  = $this->getSimpleCourseId();
		$student_id = $this->getStandardStudentUserId();

		// Set the legacy enrolment status.
		$course_enrolment = Sensei_Course_Enrolment::get_course_instance( $course_id );
		$provider_state   = $course_enrolment->get_provider_state( $provider, $student_id );
		$provider_state->set_stored_value( Sensei_Course_Manual_Enrolment_Provider::DATA_KEY_LEGACY_MIGRATION, false );
		$provider_state->save();

		$debug          = $provider->debug( $student_id, $course_id );
		$expected_debug = [
			__( 'Student <strong>did have</strong> course progress at the time of manual enrollment migration.', 'sensei-lms' ),
			__( 'Manual enrollment <strong>was not provided</strong> to the student on legacy migration.', 'sensei-lms' ),
		];

		$this->assertEquals( $expected_debug, $debug );
	}

	/**
	 * Test debug messages are generated correctly for a learner with legacy migration who was enrolled from legacy.
	 */
	public function testDebugEnrolledLegacyEnrolled() {
		$provider   = $this->getManualEnrolmentProvider();
		$course_id  = $this->getSimpleCourseId();
		$student_id = $this->getStandardStudentUserId();

		// Set the legacy migration status.
		$course_enrolment = Sensei_Course_Enrolment::get_course_instance( $course_id );
		$provider_state   = $course_enrolment->get_provider_state( $provider, $student_id );
		$provider_state->set_stored_value( Sensei_Course_Manual_Enrolment_Provider::DATA_KEY_LEGACY_MIGRATION, true );
		$provider_state->save();

		$debug          = $provider->debug( $student_id, $course_id );
		$expected_debug = [
			__( 'Student <strong>did have</strong> course progress at the time of manual enrollment migration.', 'sensei-lms' ),
			__( 'Manual enrollment <strong>was provided</strong> to the student on legacy migration.', 'sensei-lms' ),
		];

		$this->assertEquals( $expected_debug, $debug );
	}

	/**
	 * Creates a standard student user account.
	 *
	 * @return int
	 */
	private function getStandardStudentUserId() {
		return $this->factory->user->create();
	}

	/**
	 * Gets a simple course ID.
	 *
	 * @return int
	 */
	private function getSimpleCourseId() {
		return $this->factory->course->create();
	}

}
