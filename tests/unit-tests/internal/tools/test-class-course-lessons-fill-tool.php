<?php
namespace SenseiTest\Internal\Tools;

use Sensei\Internal\Migration\Migration_Job_Scheduler;
use Sensei\Internal\Migration\Migrations\Course_Lessons_Migration;
use Sensei\Internal\Tools\Course_Lessons_Fill_Tool;
use Sensei_Factory;

/**
 * Class Course_Lessons_Fill_Tool_Test
 *
 * @covers \Sensei\Internal\Tools\Course_Lessons_Fill_Tool
 */
class Course_Lessons_Fill_Tool_Test extends \WP_UnitTestCase {
	/**
	 * Factory for creating test data.
	 *
	 * @var Sensei_Factory
	 */
	protected $factory;

	/**
	 * Scheduler of the fill.
	 *
	 * @var Migration_Job_Scheduler
	 */
	private $scheduler;

	/**
	 * Tool under test.
	 *
	 * @var Course_Lessons_Fill_Tool
	 */
	private $tool;

	protected function setUp(): void {
		parent::setUp();

		_as_reset();
		$this->factory   = new Sensei_Factory();
		$this->scheduler = Sensei()->course_lessons_migration_scheduler;
		$this->tool      = new Course_Lessons_Fill_Tool( $this->scheduler );

		// The tool redirects and exits after processing.
		add_filter( 'wp_redirect', array( $this, 'stop_at_redirect' ) );
	}

	protected function tearDown(): void {
		remove_filter( 'wp_redirect', array( $this, 'stop_at_redirect' ) );
		$_POST = array();
		_as_reset();
		$this->factory->tearDown();

		parent::tearDown();
	}

	/**
	 * Run again starts the fill from the first lesson, with the previous run's state gone.
	 *
	 * @covers \Sensei\Internal\Tools\Course_Lessons_Fill_Tool::process
	 */
	public function testProcess_NothingScheduled_StartsTheFillFromTheFirstLesson(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME . '_course_lessons', Migration_Job_Scheduler::STATUS_COMPLETE );
		update_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME . '_course_lessons', array( 'The row of lesson 1 could not be written.' ) );
		update_option( Course_Lessons_Migration::LAST_LESSON_ID_OPTION_NAME, 123 );
		update_option( Course_Lessons_Migration::WRITTEN_OPTION_NAME, 5 );
		update_option( Course_Lessons_Migration::FAILED_OPTION_NAME, 7 );
		$this->post_run_again( wp_create_nonce( Course_Lessons_Fill_Tool::NONCE_ACTION ) );

		/* Act. */
		$this->process();

		/* Assert. */
		$this->assertTrue( $this->scheduler->has_scheduled_job(), 'The fill should be scheduled.' );
		$this->assertFalse( get_option( Course_Lessons_Migration::LAST_LESSON_ID_OPTION_NAME ), 'The cursor should be back at the first lesson.' );
		$this->assertFalse( get_option( Course_Lessons_Migration::WRITTEN_OPTION_NAME ), 'The count of lessons written should start again.' );
		$this->assertFalse( get_option( Course_Lessons_Migration::FAILED_OPTION_NAME ), 'The count of lessons failed should start again.' );
		$this->assertFalse( $this->scheduler->is_complete(), 'The previous status should be cleared.' );
		$this->assertSame( array(), $this->scheduler->get_errors(), 'The previous errors should be cleared.' );
	}

	/**
	 * Run again leaves a fill that is still scheduled alone, so two runs never overlap.
	 *
	 * @covers \Sensei\Internal\Tools\Course_Lessons_Fill_Tool::process
	 */
	public function testProcess_FillAlreadyScheduled_LeavesItRunning(): void {
		/* Arrange. */
		$this->scheduler->schedule();
		update_option( Course_Lessons_Migration::LAST_LESSON_ID_OPTION_NAME, 123 );
		$this->post_run_again( wp_create_nonce( Course_Lessons_Fill_Tool::NONCE_ACTION ) );

		/* Act. */
		$this->process();

		/* Assert. */
		$this->assertSame( 123, (int) get_option( Course_Lessons_Migration::LAST_LESSON_ID_OPTION_NAME ), 'The cursor of the running fill should be kept.' );
		$this->assertCount( 1, _as_get_scheduled_actions( 'sensei_lms_migration_job_course_lessons_fill_course_lessons' ), 'No second job should be scheduled.' );
	}

	/**
	 * Run again needs a valid nonce.
	 *
	 * @covers \Sensei\Internal\Tools\Course_Lessons_Fill_Tool::process
	 */
	public function testProcess_InvalidNonce_DoesNotStartTheFill(): void {
		/* Arrange. */
		$this->post_run_again( 'invalid' );

		/* Act. */
		$this->process();

		/* Assert. */
		$this->assertFalse( $this->scheduler->has_scheduled_job() );
	}

	/**
	 * A fill with a job scheduled is in progress.
	 *
	 * @covers \Sensei\Internal\Tools\Course_Lessons_Fill_Tool::output
	 */
	public function testOutput_JobScheduled_ShowsTheFillInProgress(): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME . '_course_lessons', Migration_Job_Scheduler::STATUS_IN_PROGRESS );
		$this->scheduler->schedule();

		/* Act. */
		$output = $this->render_output();

		/* Assert. */
		$this->assertStringContainsString( '<td>In progress</td>', $output );
	}

	/**
	 * Without a job scheduled, the status shown follows the scheduler's state: a fill left in progress has stopped,
	 * and a complete one says whether it had errors.
	 *
	 * @dataProvider providerOutput
	 *
	 * @param string   $status   Status option of the fill.
	 * @param string[] $errors   Errors of the fill.
	 * @param string   $expected Status shown.
	 *
	 * @covers \Sensei\Internal\Tools\Course_Lessons_Fill_Tool::output
	 */
	public function testOutput_NoJobScheduled_ShowsTheStatusOfTheLastRun( string $status, array $errors, string $expected ): void {
		/* Arrange. */
		update_option( Migration_Job_Scheduler::STATUS_OPTION_NAME . '_course_lessons', $status );
		update_option( Migration_Job_Scheduler::ERRORS_OPTION_NAME . '_course_lessons', $errors );

		/* Act. */
		$output = $this->render_output();

		/* Assert. */
		$this->assertStringContainsString( '<td>' . $expected . '</td>', $output );
	}

	/**
	 * States of the fill and the status each shows.
	 *
	 * @return array
	 */
	public function providerOutput(): array {
		return array(
			'left in progress'     => array( Migration_Job_Scheduler::STATUS_IN_PROGRESS, array(), 'Stopped before finishing' ),
			'complete with errors' => array( Migration_Job_Scheduler::STATUS_COMPLETE, array( 'The row of lesson 1 could not be written.' ), 'Complete with errors' ),
			'complete'             => array( Migration_Job_Scheduler::STATUS_COMPLETE, array(), 'Complete' ),
		);
	}

	/**
	 * The lessons checked are those up to the fill's cursor, out of every lesson.
	 *
	 * @covers \Sensei\Internal\Tools\Course_Lessons_Fill_Tool::output
	 */
	public function testOutput_FillHalfway_ShowsTheLessonsCheckedUpToTheCursor(): void {
		/* Arrange. */
		$lesson_ids = $this->factory->lesson->create_many( 3 );
		update_option( Course_Lessons_Migration::LAST_LESSON_ID_OPTION_NAME, $lesson_ids[1] );
		update_option( Course_Lessons_Migration::WRITTEN_OPTION_NAME, 1 );
		update_option( Course_Lessons_Migration::FAILED_OPTION_NAME, 4 );

		/* Act. */
		$output = $this->render_output();

		/* Assert. */
		$this->assertStringContainsString( '2 of 3 checked, 1 updated, 4 failed', $output );
	}

	/**
	 * A lesson of a course without its row means the table no longer matches the lessons.
	 *
	 * @covers \Sensei\Internal\Tools\Course_Lessons_Fill_Tool::output
	 */
	public function testOutput_RowOfALessonMissing_WarnsThatTheTableDoesNotMatch(): void {
		/* Arrange. */
		global $wpdb;
		$lesson_id = $this->create_lesson_in_a_course();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $wpdb->prefix . 'sensei_lms_course_lessons', array( 'lesson_id' => $lesson_id ) );

		/* Act. */
		$output = $this->render_output();

		/* Assert. */
		$this->assertStringContainsString( 'The table does not match the lessons.', $output );
	}

	/**
	 * A table with the row of every lesson of a course gets no warning.
	 *
	 * @covers \Sensei\Internal\Tools\Course_Lessons_Fill_Tool::output
	 */
	public function testOutput_EveryLessonHasItsRow_DoesNotWarn(): void {
		/* Arrange. */
		$this->create_lesson_in_a_course();
		// A lesson taken out of its course keeps the meta, with no course in it, and needs no row.
		update_post_meta( $this->factory->lesson->create(), '_lesson_course', 0 );

		/* Act. */
		$output = $this->render_output();

		/* Assert. */
		$this->assertStringNotContainsString( 'The table does not match the lessons.', $output );
	}

	/**
	 * Stop the request at the tool's redirect.
	 *
	 * @param string $location Redirect location.
	 * @throws \RuntimeException Always.
	 */
	public function stop_at_redirect( $location ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test only.
		throw new \RuntimeException( $location );
	}

	/**
	 * Create a lesson that belongs to a course, with its row written by the sync hooks.
	 *
	 * @return int Lesson ID.
	 */
	private function create_lesson_in_a_course(): int {
		$course = $this->factory->get_course_with_lessons(
			array(
				'lesson_count'   => 1,
				'question_count' => 0,
			)
		);

		return $course['lesson_ids'][0];
	}

	/**
	 * Get what the tool outputs.
	 *
	 * @return string
	 */
	private function render_output(): string {
		ob_start();
		$this->tool->output();

		return ob_get_clean();
	}

	/**
	 * Fill the request with the Run again form.
	 *
	 * @param string $nonce Nonce sent with the form.
	 */
	private function post_run_again( string $nonce ): void {
		$_POST['run-again'] = 'yes';
		$_POST['_wpnonce']  = $nonce;
	}

	/**
	 * Process the request up to the redirect that ends it.
	 */
	private function process(): void {
		try {
			$this->tool->process();
		} catch ( \RuntimeException $e ) {
			return;
		}

		$this->fail( 'The tool should redirect after processing.' );
	}
}
