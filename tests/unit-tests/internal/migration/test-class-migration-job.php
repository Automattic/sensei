<?php

namespace SenseiTest\Internal\Migration;

use Sensei\Internal\Migration\Migrations\Student_Progress_Migration;
use Sensei\Internal\Migration\Migration_Abstract;
use Sensei\Internal\Migration\Migration_Job;

/**
 * Class Migration_Job_Test
 *
 * @covers \Sensei\Internal\Migration\Migration_Job
*/
class Migration_Job_Test extends \WP_UnitTestCase {
	public function testRun_Always_RunsMigration() {
		/* Arrange. */
		$migration = $this->createMock( Student_Progress_Migration::class );
		$job       = new Migration_Job( 'student_progress_migration', $migration );

		/* Expect & Act. */
		$migration
			->expects( $this->once() )
			->method( 'run' )
			->with( false )
			->willReturn( 1 );
		$job->run();
	}

	/**
	 * A repeated job run reports only errors from its current run.
	 *
	 * @covers \Sensei\Internal\Migration\Migration_Job::run
	 */
	public function testRun_PreviousRunReportedErrors_ReportsOnlyCurrentRunErrors(): void {
		/* Arrange. */
		$student_id  = $this->factory->user->create();
		$course_ids  = $this->factory->post->create_many( 2, array( 'post_type' => 'course' ) );
		$comment_ids = array();
		foreach ( $course_ids as $course_id ) {
			$comment_ids[] = wp_insert_comment(
				array(
					'comment_post_ID'  => $course_id,
					'user_id'          => $student_id,
					'comment_type'     => 'sensei_course_status',
					'comment_approved' => 'post-trashed',
				)
			);
		}
		$expected = array( "Skipped progress for trashed comment ID {$comment_ids[1]} because its original status could not be determined. Review the saved pre-trash status for post ID {$course_ids[1]}." );
		$job      = new Migration_Job( 'current_run_errors', new Student_Progress_Migration( 1 ) );
		delete_option( Student_Progress_Migration::LAST_COMMENT_ID_OPTION_NAME );
		$job->run();

		/* Act. */
		$job->run();
		$actual = $job->get_errors();

		/* Assert. */
		self::assertSame( $expected, $actual );
	}

	public function testIsComplete_MigrationRanWithoutInsertions_ReturnsTrue() {
		/* Arrange. */
		$migration = $this->createMock( Student_Progress_Migration::class );
		$migration->method( 'run' )->willReturn( 0 );

		$job = new Migration_Job( 'student_progress_migration', $migration );
		$job->run();

		/* Act. */
		$actual = $job->is_complete();

		/* Assert. */
		$this->assertTrue( $actual );
	}

	public function testIsComplete_MigrationRanWithInsertions_ReturnsFalse() {
		/* Arrange. */
		$migration = $this->createMock( Student_Progress_Migration::class );
		$migration->method( 'run' )->willReturn( 1 );

		$job = new Migration_Job( 'student_progress_migration', $migration );
		$job->run();

		/* Act. */
		$actual = $job->is_complete();

		/* Assert. */
		$this->assertFalse( $actual );
	}

	/**
	 * Test get_errors returns the errors from the migration.
	 *
	 * @dataProvider providerGetErrors_Always_ReturnsMigrationErrors
	 */
	public function testGetErrors_Always_ReturnsMigrationErrors( $errors ) {
		/* Arrange. */
		$migration = $this->createMock( Student_Progress_Migration::class );
		$migration->method( 'get_errors' )->willReturn( $errors );

		$job = new Migration_Job( 'student_progress_migration', $migration );

		/* Act. */
		$actual = $job->get_errors();

		/* Assert. */
		$this->assertEquals( $errors, $actual );
	}

	public function providerGetErrors_Always_ReturnsMigrationErrors(): array {
		return array(
			'no errors'  => array(
				array(),
			),
			'has errors' => array(
				array( 'error' ),
			),
		);
	}

	public function testGetName_Always_ReturnsMatchingValue() {
		/* Arrange. */
		$migration = new Student_Progress_Migration();
		$job       = new Migration_Job( 'student_progress_migration', $migration );

		/* Act. */
		$actual = $job->get_name();

		/* Assert. */
		$this->assertSame( 'student_progress_migration', $actual );
	}

	public function testSetTimeBudget_Always_DelegatesToMigration(): void {
		/* Arrange. */
		$migration = $this->createMock( Migration_Abstract::class );
		$job       = new Migration_Job( 'test_job', $migration );

		/* Assert. */
		$migration
			->expects( $this->once() )
			->method( 'set_time_budget' )
			->with( 25.0 );

		/* Act. */
		$job->set_time_budget( 25.0 );
	}
}
