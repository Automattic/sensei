<?php

namespace SenseiTest\Internal\Migration;

use Sensei\Internal\Action_Scheduler\Action_Scheduler;
use Sensei\Internal\Migration\Migration_Job;
use Sensei\Internal\Migration\Migration_Job_Scheduler;
use Sensei\Internal\Migration\Migrations\Student_Progress_Migration;

/**
 * Class Migration_Job_Scheduler_Test
 *
 * @covers \Sensei\Internal\Migration\Migration_Job_Scheduler
 */
class Migration_Job_Scheduler_Test extends \WP_UnitTestCase {
	public function testRegisterJob_Always_AddsMigrationJobHook() {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job    = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$migration_job->method( 'get_name' )
			->willReturn( 'foo' );

		/* Act. */
		$job_scheduler->register_job( $migration_job );

		/* Assert. */
		$this->assertSame(
			10,
			has_action( 'sensei_lms_migration_job_foo', [ $job_scheduler, 'run_job' ] )
		);
	}

	public function testSchedule_WhenMultipleJobs_SchedulesFirstJob() {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job_1  = $this->createMock( Migration_Job::class );
		$migration_job_2  = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$migration_job_1->method( 'get_name' )
			->willReturn( 'foo' );
		$migration_job_2->method( 'get_name' )
			->willReturn( 'bar' );

		$job_scheduler->register_job( $migration_job_1 );
		$job_scheduler->register_job( $migration_job_2 );

		/* Assert. */
		$action_scheduler
			->expects( $this->once() )
			->method( 'schedule_single_action' )
			->with( 'sensei_lms_migration_job_foo', [ 'job_name' => 'foo' ], false );

		/* Act. */
		$job_scheduler->schedule();
	}

	public function testSchedule_WhenNoJobs_ThrowsException() {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		/* Assert. */
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'No jobs to schedule.' );

		/* Act. */
		$job_scheduler->schedule();
	}

	public function testRunJob_WhenFirstRun_UpdatesStartedOption() {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job    = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$job_scheduler->register_job( $migration_job );

		/* Act. */
		$job_scheduler->run_job( $migration_job->get_name() );

		/* Assert. */
		$this->assertIsFloat(
			get_option( Migration_Job_Scheduler::STARTED_OPTION_NAME )
		);
	}

	public function testRunJob_Always_RunsJob() {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job    = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$job_scheduler->register_job( $migration_job );

		/* Assert. */
		$migration_job
			->expects( $this->once() )
			->method( 'run' );

		/* Act. */
		$job_scheduler->run_job( $migration_job->get_name() );
	}

	public function testRunJob_WhenJobHasErrors_UpdatesErrorsOption() {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job    = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$migration_job->method( 'get_errors' )
			->willReturn( [ 'error 1', 'error 2' ] );

		$job_scheduler->register_job( $migration_job );

		/* Act. */
		$job_scheduler->run_job( $migration_job->get_name() );

		/* Assert. */
		$this->assertSame(
			array( 'error 1', 'error 2' ),
			$job_scheduler->get_errors()
		);
	}

	/**
	 * A worker that reuses a job keeps only the current batch's errors in memory.
	 *
	 * @covers \Sensei\Internal\Migration\Migration_Job_Scheduler::run_job
	 */
	public function testRunJob_JobWasReused_KeepsOnlyCurrentBatchErrors(): void {
		$student_id = $this->factory->user->create();
		$this->create_unverifiable_course_progress( $student_id );
		$second_error  = $this->create_unverifiable_course_progress( $student_id );
		$job           = new Migration_Job( 'current_batch_errors', new Student_Progress_Migration( 1 ) );
		$job_scheduler = new Migration_Job_Scheduler( new Action_Scheduler() );
		$job_scheduler->clear_state();
		$job_scheduler->register_job( $job );

		$job_scheduler->run_job( 'current_batch_errors' );
		$job_scheduler->run_job( 'current_batch_errors' );
		$actual = $job->get_errors();

		self::assertSame( array( $second_error ), $actual );
	}

	/**
	 * Migration keeps a bounded sample and counts new omitted reports once per callback.
	 *
	 * @covers \Sensei\Internal\Migration\Migration_Job_Scheduler::run_job
	 */
	public function testRunJob_ErrorLimitWasExceeded_CapsStoredReportsAndCountsOmissions(): void {
		$student_id = $this->factory->user->create();
		$errors     = array();
		for ( $index = 0; $index < 3; ++$index ) {
			$errors[] = $this->create_unverifiable_course_progress( $student_id );
		}
		$stored_errors   = array_map(
			static function ( int $index ): string {
				return 'Previous migration error ' . $index;
			},
			range( 1, 98 )
		);
		$stored_errors[] = $errors[0];
		update_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME, $stored_errors );
		delete_option( Migration_Job_Scheduler::OMITTED_ERRORS_OPTION_NAME );
		delete_option( Student_Progress_Migration::LAST_COMMENT_ID_OPTION_NAME );
		$job_scheduler = new Migration_Job_Scheduler( new Action_Scheduler() );
		$job_scheduler->register_job( new Migration_Job( 'limited_error_reporting', new Student_Progress_Migration( 2 ) ) );

		$job_scheduler->run_job( 'limited_error_reporting' );
		$job_scheduler->run_job( 'limited_error_reporting' );
		$job_scheduler->run_job( 'limited_error_reporting' );

		self::assertSame(
			array(
				'errors'  => array_merge( $stored_errors, array( $errors[1] ) ),
				'omitted' => 1,
			),
			get_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME ),
			'Store the first 100 details and omitted count together, without recounting earlier callbacks.'
		);
		self::assertTrue( $job_scheduler->is_complete(), 'Continue migration despite omitted error details.' );
	}

	/**
	 * Recording a new error imports the bounded legacy sample and its omitted count once.
	 *
	 * @covers \Sensei\Internal\Migration\Migration_Job_Scheduler::run_job
	 */
	public function testRunJob_LegacyErrorSampleWasOversized_StoresBoundedSummary(): void {
		$legacy_errors   = array_map(
			static function ( int $index ): string {
				return 'Previous migration error ' . $index;
			},
			range( 1, 104 )
		);
		$student_id      = $this->factory->user->create();
		$legacy_errors[] = $this->create_unverifiable_course_progress( $student_id );
		$this->create_unverifiable_course_progress( $student_id );
		$this->create_unverifiable_course_progress( $student_id );
		update_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME, $legacy_errors );
		update_option( Migration_Job_Scheduler::OMITTED_ERRORS_OPTION_NAME, 2 );
		delete_option( Student_Progress_Migration::LAST_COMMENT_ID_OPTION_NAME );
		$job_scheduler = new Migration_Job_Scheduler( new Action_Scheduler() );
		$job_scheduler->register_job( new Migration_Job( 'legacy_error_reporting', new Student_Progress_Migration( 2 ) ) );

		$job_scheduler->run_job( 'legacy_error_reporting' );
		$first_summary = get_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME );
		$job_scheduler->run_job( 'legacy_error_reporting' );
		$job_scheduler->run_job( 'legacy_error_reporting' );
		$final_summary = get_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME );

		self::assertSame(
			array(
				'errors'  => array_map(
					static function ( int $index ): string {
						return 'Previous migration error ' . $index;
					},
					range( 1, 100 )
				),
				'omitted' => 8,
			),
			$first_summary,
			'Count the five legacy overflow reports, two earlier omissions, and the new report without recounting the repeated report.'
		);
		self::assertSame( 9, $final_summary['omitted'], 'Only add the new omitted report from the next batch.' );
	}

	public function testRunJob_WhenJobIsComplete_UpdatesCompletedOption() {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job    = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$migration_job->method( 'is_complete' )
			->willReturn( true );

		$job_scheduler->register_job( $migration_job );

		/* Act. */
		$job_scheduler->run_job( $migration_job->get_name() );

		/* Assert. */
		$this->assertIsFloat(
			get_option( Migration_Job_Scheduler::COMPLETED_OPTION_NAME )
		);
	}

	public function testRunJob_WhenJobIsComplete_DoesntScheduleAction() {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job    = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$migration_job->method( 'is_complete' )
			->willReturn( true );
		$migration_job->method( 'get_name' )
			->willReturn( 'foo' );

		$job_scheduler->register_job( $migration_job );

		/* Assert. */
		$action_scheduler
			->expects( $this->never() )
			->method( 'schedule_single_action' )
			->with( 'sensei_lms_migration_job_foo', [], false );

		/* Act. */
		$job_scheduler->run_job( $migration_job->get_name() );
	}

	public function testRunJob_WhenJobIsComplete_LogsEvent() {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job    = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$migration_job->method( 'is_complete' )
			->willReturn( true );
		$migration_job->method( 'get_name' )
			->willReturn( 'foo' );

		$job_scheduler->register_job( $migration_job );

		$has_logged_event = false;
		$sensei_log_event = function ( $log_event, $event_name ) use ( &$has_logged_event ) {
			if ( 'hpps_migration_complete' === $event_name ) {
				$has_logged_event = true;
			}
		};
		add_action( 'sensei_log_event', $sensei_log_event, 10, 3 );

		/* Act. */
		$job_scheduler->run_job( $migration_job->get_name() );

		/* Assert. */
		$this->assertTrue( $has_logged_event );
	}

	public function testRunJob_WhenJobIsNotComplete_SchedulesAction() {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job    = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$migration_job->method( 'get_name' )
			->willReturn( 'foo' );

		$job_scheduler->register_job( $migration_job );

		/* Assert. */
		$action_scheduler
			->expects( $this->once() )
			->method( 'schedule_single_action' )
			->with( 'sensei_lms_migration_job_foo', [ 'job_name' => 'foo' ], false );

		/* Act. */
		$job_scheduler->run_job( $migration_job->get_name() );
	}

	public function testRunJob_WhenMultipleJobs_SchedulesNextJob() {
		/* Arrange. */
		Sensei()->settings->set( 'experimental_progress_storage_synchronization', true );
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job_1  = $this->createMock( Migration_Job::class );
		$migration_job_2  = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$migration_job_1->method( 'get_name' )
			->willReturn( 'foo' );
		$migration_job_1->method( 'is_complete' )
			->willReturn( true );
		$migration_job_2->method( 'get_name' )
			->willReturn( 'bar' );

		$job_scheduler->register_job( $migration_job_1 );
		$job_scheduler->register_job( $migration_job_2 );

		/* Assert. */
		$action_scheduler
			->expects( $this->once() )
			->method( 'schedule_single_action' )
			->with( 'sensei_lms_migration_job_bar', [ 'job_name' => 'bar' ], false );

		/* Act. */
		$job_scheduler->run_job( $migration_job_1->get_name() );
	}

	public function testIsInProgress_WasInProgress_ReturnsTrue(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME, Migration_Job_Scheduler::STATUS_IN_PROGRESS );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		/* Act. */
		$actual = $job_scheduler->is_in_progress();

		/* Assert. */
		$this->assertTrue( $actual );
	}

	public function testIsInProgress_WasNotStarted_ReturnsFalse(): void {
		/* Arrange. */
		delete_option( Migration_Job_Scheduler::STARTED_OPTION_NAME );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		/* Act. */
		$actual = $job_scheduler->is_in_progress();

		/* Assert. */
		$this->assertFalse( $actual );
	}

	public function testIsInProgress_HasFinished_ReturnsFalse(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME, Migration_Job_Scheduler::STATUS_COMPLETE );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		/* Act. */
		$actual = $job_scheduler->is_in_progress();

		/* Assert. */
		$this->assertFalse( $actual );
	}

	public function testIsInProgress_HasFailed_ReturnsFalse(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME, Migration_Job_Scheduler::STATUS_FAILED );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		/* Act. */
		$actual = $job_scheduler->is_in_progress();

		/* Assert. */
		$this->assertFalse( $actual );
	}

	public function testIsComplete_WasComplete_ReturnsTrue(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME, Migration_Job_Scheduler::STATUS_COMPLETE );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		/* Act. */
		$actual = $job_scheduler->is_complete();

		/* Assert. */
		$this->assertTrue( $actual );
	}

	/**
	 * Check if the migration job is not complete.
	 *
	 * @dataProvider providerIsComplete_WasNotComplete_ReturnsFalse
	 */
	public function testIsComplete_WasNotComplete_ReturnsFalse( $status ): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME, $status );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		/* Act. */
		$actual = $job_scheduler->is_complete();

		/* Assert. */
		$this->assertFalse( $actual );
	}

	public function providerIsComplete_WasNotComplete_ReturnsFalse(): array {
		return array(
			'not started' => array( Migration_Job_Scheduler::STATUS_NOT_STARTED ),
			'in progress' => array( Migration_Job_Scheduler::STATUS_IN_PROGRESS ),
			'failed'      => array( Migration_Job_Scheduler::STATUS_FAILED ),
		);
	}

	public function testIsFailed_WasFailed_ReturnsTrue(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME, Migration_Job_Scheduler::STATUS_FAILED );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		/* Act. */
		$actual = $job_scheduler->is_failed();

		/* Assert. */
		$this->assertTrue( $actual );
	}

	/**
	 * Check if the migration job is not failed.
	 *
	 * @dataProvider providerIsFailed_WasNotFailed_ReturnsFalse
	 */
	public function testIsFailed_WasNotFailed_ReturnsFalse( $status ): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME, $status );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		/* Act. */
		$actual = $job_scheduler->is_failed();

		/* Assert. */
		$this->assertFalse( $actual );
	}

	public function providerIsFailed_WasNotFailed_ReturnsFalse(): array {
		return array(
			'not started' => array( Migration_Job_Scheduler::STATUS_NOT_STARTED ),
			'in progress' => array( Migration_Job_Scheduler::STATUS_IN_PROGRESS ),
			'complete'    => array( Migration_Job_Scheduler::STATUS_COMPLETE ),
		);
	}

	public function testClearState_DataExists_DeletesData(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STARTED_OPTION_NAME, 1 );
		update_option(
			Migration_Job_Scheduler::ERRORS_OPTION_NAME,
			array(
				'errors'  => array( 'Previous error' ),
				'omitted' => 7,
			)
		);
		update_option( Migration_Job_Scheduler::OMITTED_ERRORS_OPTION_NAME, 7 );

		$job_scheduler = new Migration_Job_Scheduler( new Action_Scheduler() );

		/* Act. */
		$job_scheduler->clear_state();

		/* Assert. */
		$actual = get_option( Migration_Job_Scheduler::STARTED_OPTION_NAME );
		$this->assertFalse( $actual, 'Reset the migration start time.' );
		self::assertFalse( get_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME ), 'Discard the previous error sample.' );
		self::assertFalse( get_option( Migration_Job_Scheduler::OMITTED_ERRORS_OPTION_NAME ), 'Discard the legacy omitted count.' );
	}

	public function testGetErrors_WhenNoErrors_ReturnsEmptyArray(): void {
		/* Arrange. */
		delete_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );
		$expected         = [];

		/* Act. */
		$actual = $job_scheduler->get_errors();

		/* Assert. */
		$this->assertSame( $expected, $actual );
	}

	public function testGetErrors_WhenErrorsExist_ReturnsErrors(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME, [ 'error 1', 'error 2' ] );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );
		$expected         = [ 'error 1', 'error 2' ];

		/* Act. */
		$actual = $job_scheduler->get_errors();

		/* Assert. */
		$this->assertSame( $expected, $actual );
	}

	/**
	 * Reading legacy reports gives the bounded sample without updating the stored options.
	 *
	 * @covers \Sensei\Internal\Migration\Migration_Job_Scheduler::get_errors
	 * @covers \Sensei\Internal\Migration\Migration_Job_Scheduler::get_omitted_error_count
	 */
	public function testGetErrors_LegacySampleExceededLimit_LeavesOptionsIntact(): void {
		$legacy_errors = array_map( 'strval', range( 1, 105 ) );
		update_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME, $legacy_errors );
		update_option( Migration_Job_Scheduler::OMITTED_ERRORS_OPTION_NAME, 2 );
		$job_scheduler = new Migration_Job_Scheduler( new Action_Scheduler() );

		$errors  = $job_scheduler->get_errors();
		$omitted = $job_scheduler->get_omitted_error_count();

		self::assertSame( array_map( 'strval', range( 1, 100 ) ), $errors, 'Return the first 100 stored details.' );
		self::assertSame( 7, $omitted, 'Include legacy overflow in the omitted total.' );
		self::assertSame( $legacy_errors, get_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME ), 'Keep all legacy details in storage until a writer runs.' );
		self::assertSame( 2, (int) get_option( Migration_Job_Scheduler::OMITTED_ERRORS_OPTION_NAME ), 'Leave the persisted legacy count unchanged.' );
	}

	public function testInit_Always_AddsUnexpectedShutdownHook(): void {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		/* Act. */
		$job_scheduler->init();

		/* Assert. */
		$actual   = has_action( 'action_scheduler_unexpected_shutdown', [ $job_scheduler, 'collect_failed_job_errors' ] );
		$expected = 10;
		$this->assertSame( $expected, $actual );
	}

	public function testCollectFailedJobErrors_Always_UpdatesErrorsOption(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME, array( 'a' ) );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$action_scheduler->method( 'get_scheduled_actions' )->willReturn( array( 'b' ) );

		$job = $this->createMock( Migration_Job::class );
		$job->method( 'get_name' )->willReturn( 'x' );

		$job_scheduler = new Migration_Job_Scheduler( $action_scheduler );
		$job_scheduler->register_job( $job );

		/* Act. */
		$job_scheduler->collect_failed_job_errors( 'b', array( 'message' => 'c' ) );

		/* Assert. */
		$actual   = $job_scheduler->get_errors();
		$expected = array( 'a', 'c' );
		$this->assertSame( $expected, $actual );
	}

	public function testCollectFailedJobErrors_Always_UpdatesErrorsOptionWithEmptyArray(): void {
		/* Arrange. */
		delete_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$action_scheduler->method( 'get_scheduled_actions' )->willReturn( array( 'b' ) );

		$job = $this->createMock( Migration_Job::class );
		$job->method( 'get_name' )->willReturn( 'x' );

		$job_scheduler = new Migration_Job_Scheduler( $action_scheduler );
		$job_scheduler->register_job( $job );

		/* Act. */
		$job_scheduler->collect_failed_job_errors( 'b', array( 'message' => 'c' ) );
		$actual = $job_scheduler->get_errors();

		/* Assert. */
		$expected = array( 'c' );
		$this->assertSame( $expected, $actual );
	}

	public function testRunJob_Always_SetsTimeBudgetOnJob(): void {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job    = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$job_scheduler->register_job( $migration_job );

		/* Assert. */
		$migration_job
			->expects( $this->once() )
			->method( 'set_time_budget' )
			->with( 20.0 );

		/* Act. */
		$job_scheduler->run_job( $migration_job->get_name() );
	}

	public function testRunJob_WithFilteredBudget_UsesFilteredValue(): void {
		/* Arrange. */
		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job    = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$job_scheduler->register_job( $migration_job );

		$filter = function () {
			return 45.0;
		};
		add_filter( 'sensei_migration_time_budget', $filter );

		/* Assert. */
		$migration_job
			->expects( $this->once() )
			->method( 'set_time_budget' )
			->with( 45.0 );

		/* Act. */
		$job_scheduler->run_job( $migration_job->get_name() );

		/* Cleanup. */
		remove_filter( 'sensei_migration_time_budget', $filter );
	}

	public function testCollectFailedJobErrors_FirstFailure_ReschedulesInsteadOfFailing(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME, Migration_Job_Scheduler::STATUS_IN_PROGRESS );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$action_scheduler->method( 'get_scheduled_actions' )->willReturn( array( 'action_1' ) );

		$job = $this->createMock( Migration_Job::class );
		$job->method( 'get_name' )->willReturn( 'test_job' );

		$job_scheduler = new Migration_Job_Scheduler( $action_scheduler );
		$job_scheduler->register_job( $job );

		/* Assert. */
		$action_scheduler
			->expects( $this->once() )
			->method( 'schedule_single_action' )
			->with( 'sensei_lms_migration_job_test_job', [ 'job_name' => 'test_job' ], false );

		/* Act. */
		$job_scheduler->collect_failed_job_errors( 'action_1', array( 'message' => 'Timeout' ) );

		/* Assert - status should still be in_progress, not failed. */
		$this->assertSame(
			Migration_Job_Scheduler::STATUS_IN_PROGRESS,
			get_option( Migration_Job_Scheduler::STATUS_OPTION_NAME )
		);
	}

	public function testCollectFailedJobErrors_AfterMaxRetries_MarksAsFailed(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME, Migration_Job_Scheduler::STATUS_IN_PROGRESS );
		update_option( Migration_Job_Scheduler::RETRY_COUNT_OPTION_NAME, 3 );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$action_scheduler->method( 'get_scheduled_actions' )->willReturn( array( 'action_1' ) );

		$job = $this->createMock( Migration_Job::class );
		$job->method( 'get_name' )->willReturn( 'test_job' );

		$job_scheduler = new Migration_Job_Scheduler( $action_scheduler );
		$job_scheduler->register_job( $job );

		/* Act. */
		$job_scheduler->collect_failed_job_errors( 'action_1', array( 'message' => 'Timeout' ) );

		/* Assert. */
		$this->assertSame(
			Migration_Job_Scheduler::STATUS_FAILED,
			get_option( Migration_Job_Scheduler::STATUS_OPTION_NAME )
		);
	}

	public function testCollectFailedJobErrors_MaxRetriesFilterable_RespectsFilter(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME, Migration_Job_Scheduler::STATUS_IN_PROGRESS );
		update_option( Migration_Job_Scheduler::RETRY_COUNT_OPTION_NAME, 1 );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$action_scheduler->method( 'get_scheduled_actions' )->willReturn( array( 'action_1' ) );

		$job = $this->createMock( Migration_Job::class );
		$job->method( 'get_name' )->willReturn( 'test_job' );

		$job_scheduler = new Migration_Job_Scheduler( $action_scheduler );
		$job_scheduler->register_job( $job );

		// Set max retries to 1, so retry count of 1 means we've exhausted retries.
		$filter = function () {
			return 1;
		};
		add_filter( 'sensei_migration_max_retries', $filter );

		/* Act. */
		$job_scheduler->collect_failed_job_errors( 'action_1', array( 'message' => 'Timeout' ) );

		/* Assert. */
		$this->assertSame(
			Migration_Job_Scheduler::STATUS_FAILED,
			get_option( Migration_Job_Scheduler::STATUS_OPTION_NAME )
		);

		/* Cleanup. */
		remove_filter( 'sensei_migration_max_retries', $filter );
	}

	public function testRunJob_SuccessfulCompletion_ResetsRetryCount(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::RETRY_COUNT_OPTION_NAME, 2 );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$migration_job    = $this->createMock( Migration_Job::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		$migration_job->method( 'is_complete' )->willReturn( true );
		$migration_job->method( 'get_name' )->willReturn( 'foo' );

		$job_scheduler->register_job( $migration_job );

		/* Act. */
		$job_scheduler->run_job( $migration_job->get_name() );

		/* Assert. */
		$this->assertFalse( get_option( Migration_Job_Scheduler::RETRY_COUNT_OPTION_NAME ) );
	}

	public function testClearState_Always_DeletesRetryCount(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::RETRY_COUNT_OPTION_NAME, 2 );

		$action_scheduler = $this->createMock( Action_Scheduler::class );
		$job_scheduler    = new Migration_Job_Scheduler( $action_scheduler );

		/* Act. */
		$job_scheduler->clear_state();

		/* Assert. */
		$this->assertFalse( get_option( Migration_Job_Scheduler::RETRY_COUNT_OPTION_NAME ) );
	}

	/**
	 * Create trashed progress with missing history and return its expected diagnostic.
	 *
	 * @param int $student_id Student ID.
	 * @return string Expected diagnostic.
	 */
	private function create_unverifiable_course_progress( int $student_id ): string {
		$post_id    = $this->factory->post->create( array( 'post_type' => 'course' ) );
		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'  => $post_id,
				'user_id'          => $student_id,
				'comment_type'     => 'sensei_course_status',
				'comment_approved' => 'post-trashed',
			)
		);
		return "Skipped progress for trashed comment ID {$comment_id} because its original status could not be determined. Review the saved pre-trash status for post ID {$post_id}.";
	}
}
