<?php

namespace SenseiTest\Internal\Migration\Migrations;

use Sensei\Internal\Course_Lessons\Repositories\Tables_Based_Course_Lessons_Repository;
use Sensei\Internal\Course_Lessons\Services\Course_Lessons_Sync_Service;
use Sensei\Internal\Migration\Migrations\Course_Lessons_Migration;
use Sensei_Factory;

/**
 * Class Course_Lessons_Migration_Test
 *
 * @covers \Sensei\Internal\Migration\Migrations\Course_Lessons_Migration
 */
class Course_Lessons_Migration_Test extends \WP_UnitTestCase {
	/**
	 * Factory for test data.
	 *
	 * @var Sensei_Factory
	 */
	protected $factory;

	public function setUp(): void {
		parent::setUp();
		$this->factory = new Sensei_Factory();
	}

	public function tearDown(): void {
		parent::tearDown();
		$this->factory->tearDown();
	}

	/**
	 * Each run takes the next batch of lessons above the cursor, writes the ones out of sync, counts them,
	 * and moves the cursor; a run with no lesson left returns 0.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Course_Lessons_Migration::run
	 */
	public function testRun_LessonsAboveTheCursor_SyncsThemInBatchesUntilNoneIsLeft(): void {
		/* Arrange. */
		global $wpdb;
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many( 3, array( 'meta_input' => array( '_lesson_course' => $course_id ) ) );
		// The hooks wrote the three rows; remove the two above the cursor behind their back.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sensei_lms_course_lessons WHERE lesson_id IN ( %d, %d )", $lesson_ids[1], $lesson_ids[2] ) );
		update_option( Course_Lessons_Migration::LAST_LESSON_ID_OPTION_NAME, $lesson_ids[0] );
		$migration = $this->create_migration( 1 );

		/* Act. */
		$processed = array( $migration->run( false ), $migration->run( false ), $migration->run( false ) );

		/* Assert. */
		self::assertSame( array( 1, 1, 0 ), $processed, 'One lesson per run above the cursor, then none.' );
		self::assertSame( $lesson_ids[2], (int) get_option( Course_Lessons_Migration::LAST_LESSON_ID_OPTION_NAME ), 'The cursor should point at the last lesson processed.' );
		self::assertSame( 2, (int) get_option( Course_Lessons_Migration::WRITTEN_OPTION_NAME ), 'The two lessons whose row was missing should add up as written.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		self::assertSame( '3', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sensei_lms_course_lessons WHERE course_id = %d", $course_id ) ), 'The missing rows should be back.' );
	}

	/**
	 * A lesson whose row cannot be written is counted and the fill goes on, also when the rest of the batch
	 * was already in sync. Its error is recorded only while the fill has few of them.
	 *
	 * @covers \Sensei\Internal\Migration\Migrations\Course_Lessons_Migration::run
	 *
	 * @dataProvider providerFailedBefore
	 *
	 * @param int $failed_before   Lessons the fill had failed to write before this run.
	 * @param int $expected_failed Lessons the fill has failed to write after it.
	 * @param int $expected_errors Errors this run records.
	 */
	public function testRun_OneLessonCannotBeWritten_CountsItAndMovesOn( int $failed_before, int $expected_failed, int $expected_errors ): void {
		/* Arrange. */
		global $wpdb;
		update_option( Course_Lessons_Migration::FAILED_OPTION_NAME, $failed_before );
		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many( 2, array( 'meta_input' => array( '_lesson_course' => $course_id ) ) );
		// The first lesson keeps its row; the second loses it and its write fails.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $wpdb->prefix . 'sensei_lms_course_lessons', array( 'lesson_id' => $lesson_ids[1] ) );
		update_option( Course_Lessons_Migration::LAST_LESSON_ID_OPTION_NAME, $lesson_ids[0] - 1 );
		$fail_second = function ( string $query ) use ( $wpdb, $course_id, $lesson_ids ): string {
			return false !== strpos( $query, "VALUES ( {$course_id}, {$lesson_ids[1]}," ) ? str_replace( "INSERT INTO {$wpdb->prefix}sensei_lms_course_lessons", "INSERT INTO {$wpdb->prefix}no_such_table", $query ) : $query;
		};
		$migration   = $this->create_migration();
		add_filter( 'query', $fail_second );
		$suppressed = $wpdb->suppress_errors( true );

		/* Act. */
		try {
			$processed = $migration->run( false );
		} finally {
			$wpdb->suppress_errors( $suppressed );
		}

		/* Assert. */
		self::assertSame( 2, $processed, 'The whole batch should be processed.' );
		self::assertSame( 0, (int) get_option( Course_Lessons_Migration::WRITTEN_OPTION_NAME ), 'Nothing should count as written.' );
		self::assertSame( $lesson_ids[1], (int) get_option( Course_Lessons_Migration::LAST_LESSON_ID_OPTION_NAME ), 'The cursor should move past the failed lesson.' );
		self::assertSame( $expected_failed, (int) get_option( Course_Lessons_Migration::FAILED_OPTION_NAME ), 'The failed lesson should be counted.' );
		self::assertSame( $expected_errors, substr_count( implode( ' ', $migration->get_errors() ), (string) $lesson_ids[1] ), 'The errors should name the failed lesson, up to the limit.' );
	}

	/**
	 * Lessons failed before the run, and the errors a new failed lesson adds.
	 *
	 * @return array
	 */
	public function providerFailedBefore(): array {
		return array(
			'hundredth failure is recorded'           => array( 99, 100, 1 ),
			'failure after the limit is not recorded' => array( 100, 101, 0 ),
		);
	}

	/**
	 * A migration over the real repositories, without registering the sync hooks again.
	 *
	 * @param int $batch_size How many lessons a batch has.
	 * @return Course_Lessons_Migration
	 */
	private function create_migration( int $batch_size = 50 ): Course_Lessons_Migration {
		global $wpdb;

		return new Course_Lessons_Migration( new Course_Lessons_Sync_Service( Sensei()->course_lessons_repository, new Tables_Based_Course_Lessons_Repository( $wpdb ) ), $batch_size );
	}
}
