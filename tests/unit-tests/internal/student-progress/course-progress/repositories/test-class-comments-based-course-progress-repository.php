<?php

namespace SenseiTest\Internal\Student_Progress\Course_Progress\Repositories;

use Sensei\Internal\Persistence_Exception;
use Sensei\Internal\Student_Progress\Course_Progress\Models\Comments_Based_Course_Progress;
use Sensei\Internal\Student_Progress\Course_Progress\Models\Course_Progress_Interface;
use Sensei\Internal\Student_Progress\Course_Progress\Repositories\Comments_Based_Course_Progress_Repository;
use Sensei\Internal\Student_Progress\Course_Progress\Repositories\Course_Progress_Repository_Interface;

require_once __DIR__ . '/test-class-course-progress-repository.php';

/**
 * Tests for the Comments_Based_Course_Progress_Repository_Test class.
 *
 * @covers \Sensei\Internal\Student_Progress\Course_Progress\Repositories\Comments_Based_Course_Progress_Repository
 */
class Comments_Based_Course_Progress_Repository_Test extends Course_Progress_Repository_Test {
	protected $factory;

	public function setUp(): void {
		parent::setUp();
		$this->factory = new \Sensei_Factory();
	}

	public function tearDown(): void {
		$this->restore_progress_insert_failure();
		$this->restore_progress_storage_mode();

		parent::tearDown();
		$this->factory->tearDown();
	}

	/**
	 * Completion dates keep their recorded instant when the site timezone changes.
	 *
	 * @covers \Sensei\Internal\Student_Progress\Course_Progress\Repositories\Comments_Based_Course_Progress_Repository::get
	 */
	public function testGet_CompletedBeforeTimezoneChanged_ReturnsRecordedCompletionInstant(): void {
		update_option( 'timezone_string', 'Asia/Dhaka' );
		$post_id    = $this->factory->course->create();
		$user_id    = $this->factory->user->create();
		$repository = new Comments_Based_Course_Progress_Repository();
		wp_insert_comment(
			array(
				'comment_post_ID'  => $post_id,
				'user_id'          => $user_id,
				'comment_type'     => 'sensei_course_status',
				'comment_approved' => 'complete',
				'comment_date'     => '2022-05-17 01:36:12',
			)
		);

		update_option( 'timezone_string', 'America/Chicago' );
		$actual = $repository->get( $post_id, $user_id )->get_completed_at();

		self::assertSame( '2022-05-16 14:36:12 -05:00', $actual->format( 'Y-m-d H:i:s P' ) );
	}

	public function testGet_WhenStatusFound_ReturnsCourseProgress(): void {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$user_id    = $this->factory->user->create();
		$repository = new Comments_Based_Course_Progress_Repository();
		\Sensei_Utils::update_course_status( $user_id, $course_id, 'in-progress' );

		/* Act. */
		$progress = $repository->get( $course_id, $user_id );

		/* Assert. */
		$expected = [
			'user_id'   => $user_id,
			'course_id' => $course_id,
			'status'    => 'in-progress',
		];
		self::assertSame( $expected, $this->export_progress( $progress ) );
	}

	/**
	 * Reads the same course progress comment that duplicate cleanup keeps.
	 *
	 * @covers \Sensei\Internal\Student_Progress\Course_Progress\Repositories\Comments_Based_Course_Progress_Repository::get
	 */
	public function testGet_WhenDuplicateCommentsFound_ReturnsLowestIdProgress(): void {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$user_id    = $this->factory->user->create();
		$repository = new Comments_Based_Course_Progress_Repository();
		$comment_id = $this->create_status_comment( $user_id, $course_id, 'complete', '2020-01-12 14:30:00' );
		$this->create_status_comment( $user_id, $course_id, 'in-progress', '2020-01-15 10:00:00' );

		/* Act. */
		$progress = $repository->get( $course_id, $user_id );

		/* Assert. */
		$expected = [
			'user_id'   => $user_id,
			'course_id' => $course_id,
			'status'    => 'complete',
		];
		self::assertSame( $comment_id, $progress->get_id(), 'The reader should return the lowest comment ID.' );
		self::assertSame( $expected, $this->export_progress( $progress ), 'The reader should return the retained comment status.' );
	}

	private function create_status_comment( $user_id, $course_id, $status, $date ) {
		$comment_id = wp_insert_comment(
			[
				'comment_post_ID'  => $course_id,
				'user_id'          => $user_id,
				'comment_type'     => 'sensei_course_status',
				'comment_approved' => $status,
				'comment_date'     => $date,
			]
		);
		return $comment_id;
	}

	public function testGet_WhenStatusNotFound_ReturnsNull(): void {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$user_id    = $this->factory->user->create();
		$repository = new Comments_Based_Course_Progress_Repository();

		/* Act. */
		$progress = $repository->get( $course_id, $user_id );

		/* Assert. */
		self::assertNull( $progress );
	}

	public function testGet_WhenProgressCreated_ReturnsSameProgress(): void {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$user_id    = $this->factory->user->create();
		$repository = new Comments_Based_Course_Progress_Repository();
		\Sensei_Utils::update_course_status( $user_id, $course_id, 'in-progress' );
		$created = $repository->create( $course_id, $user_id );

		/* Act. */
		$actual = $repository->get( $course_id, $user_id );

		/* Assert. */
		self::assertSame( $this->export_progress( $created ), $this->export_progress( $actual ) );
	}

	public function testHas_WhenStatusFound_ReturnsTrue(): void {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$user_id    = $this->factory->user->create();
		$repository = new Comments_Based_Course_Progress_Repository();
		\Sensei_Utils::update_course_status( $user_id, $course_id, 'in-progress' );
		$repository->create( $course_id, $user_id );

		/* Act. */
		$actual = $repository->has( $course_id, $user_id );

		/* Assert. */
		self::assertTrue( $actual );
	}

	public function testHas_WhenStatusNotFound_ReturnsFalse(): void {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$user_id    = $this->factory->user->create();
		$repository = new Comments_Based_Course_Progress_Repository();

		/* Act. */
		$actual = $repository->has( $course_id, $user_id );

		/* Assert. */
		self::assertFalse( $actual );
	}

	public function testGet_WhenProgressChangedAndSaved_ReturnsUpdatedProgress(): void {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$user_id    = $this->factory->user->create();
		$repository = new Comments_Based_Course_Progress_Repository();

		$created = $repository->create( $course_id, $user_id );
		$created->complete();
		$repository->save( $created );

		/* Act. */
		$actual = $repository->get( $course_id, $user_id );

		/* Assert. */
		self::assertSame( $this->export_progress( $created ), $this->export_progress( $actual ) );
	}

	public function testDelete_WhenProgressGiven_DeletesProgress(): void {
		/* Arrange. */
		$course_id  = $this->factory->course->create();
		$user_id    = $this->factory->user->create();
		$repository = new Comments_Based_Course_Progress_Repository();

		$created = $repository->create( $course_id, $user_id );
		$repository->save( $created );

		/* Act. */
		$repository->delete( $created );

		/* Assert. */
		self::assertFalse( $repository->has( $course_id, $user_id ) );
	}

	public function testDeleteForCourse_WhenCourseGiven_DeletesProgressForCourse(): void {
		/* Arrange. */
		$course_id              = $this->factory->course->create();
		$second_course_id       = $this->factory->course->create();
		$user_id                = $this->factory->user->create();
		$repository             = new Comments_Based_Course_Progress_Repository();
		$progress_to_be_deleted = $repository->create( $course_id, $user_id );
		$progress_to_be_kept    = $repository->create( $second_course_id, $user_id );

		/* Act. */
		$repository->delete_for_course( $course_id );

		/* Assert. */
		self::assertFalse( $repository->has( $course_id, $user_id ) );
		self::assertTrue( $repository->has( $second_course_id, $user_id ) );
	}

	public function testDeleteForUser_WhenUserGiven_DeletesProgressForUser(): void {
		/* Arrange. */
		$course_id              = $this->factory->course->create();
		$user_id                = $this->factory->user->create();
		$deleted_user_id        = $this->factory->user->create();
		$repository             = new Comments_Based_Course_Progress_Repository();
		$progress_to_be_deleted = $repository->create( $course_id, $user_id );
		$progress_to_be_kept    = $repository->create( $course_id, $deleted_user_id );

		/* Act. */
		$repository->delete_for_user( $deleted_user_id );

		/* Assert. */
		self::assertFalse( $repository->has( $course_id, $deleted_user_id ) );
		self::assertTrue( $repository->has( $course_id, $user_id ) );
	}

	/**
	 * A missing status comment must be persisted before save can succeed.
	 *
	 * @dataProvider missing_comment_save_modes
	 * @covers \Sensei\Internal\Student_Progress\Course_Progress\Repositories\Comments_Based_Course_Progress_Repository::save
	 */
	public function testSave_MissingCommentInsertFailed_ThrowsAndRetries( string $mode, ?string $table_status ): void {
		$course_id = $this->factory->course->create();
		$user_id   = $this->factory->user->create();

		$this->set_progress_storage_mode( $mode );

		$repository = \Sensei()->course_progress_repository;
		$progress   = $repository->create( $course_id, $user_id );
		$progress->complete();
		$events_before = did_action( 'sensei_course_status_updated' );
		$failure       = null;

		$this->fail_progress_comment_insert( 'course', $course_id, $user_id );

		try {
			$repository->save( $progress );
		} catch ( Persistence_Exception $exception ) {
			$failure = $exception;
		}

		self::assertInstanceOf( Persistence_Exception::class, $failure, 'A missing comment insert must report failure.' );
		self::assertSame(
			$events_before,
			did_action( 'sensei_course_status_updated' ),
			'Failed status inserts must not notify observers.'
		);

		$wpdb = $GLOBALS['wpdb'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Inspect persisted rows after an injected insert failure.
		$saved_status = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT status FROM {$wpdb->prefix}sensei_lms_progress WHERE post_id = %d AND user_id = %d AND type = %s",
				$course_id,
				$user_id,
				'course'
			)
		);
		self::assertSame( $table_status, $saved_status, 'Writes before the failure must be retained; dependent writes must stop.' );

		$this->restore_progress_insert_failure();
		$repository->save( $progress );
		self::assertSame(
			'complete',
			$repository->get( $course_id, $user_id )->get_status(),
			'Retry should persist the requested status.'
		);
	}

	/**
	 * Storage modes and the table state retained after a failed comment insert.
	 *
	 * @return array
	 */
	public static function missing_comment_save_modes(): array {
		if ( self::is_hpps_tables_mode() ) {
			return array( 'tables primary' => array( 'tables', 'complete' ) );
		}

		return array(
			'comments only'    => array( 'comments-only', null ),
			'comments primary' => array( 'comments', 'complete' ),
		);
	}

	public function testSave_CommentsBasedProgressGiven_ThrowsException(): void {
		/* Arrange. */
		$progress   = $this->createMock( Course_Progress_Interface::class );
		$repository = new Comments_Based_Course_Progress_Repository();

		/* Expect & Act. */
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Expected Comments_Based_Course_Progress, got ' . get_class( $progress ) . '.' );
		$repository->save( $progress );
	}

	public function testSave_StartedAtInDifferentTimezone_StoresStartMetaInSiteTimezone(): void {
		/* Arrange. */
		update_option( 'timezone_string', 'America/New_York' );
		$course_id  = $this->factory->course->create();
		$user_id    = $this->factory->user->create();
		$repository = new Comments_Based_Course_Progress_Repository();
		$created    = $repository->create( $course_id, $user_id );

		// A started_at instant expressed in UTC (as a cached table read would produce).
		$started_at = new \DateTimeImmutable( '2026-06-09 19:49:33', new \DateTimeZone( 'UTC' ) );
		$progress   = new Comments_Based_Course_Progress(
			$created->get_id(),
			$course_id,
			$user_id,
			$created->get_status(),
			$started_at,
			null,
			$created->get_created_at(),
			$created->get_updated_at()
		);

		/* Act. */
		$repository->save( $progress );

		/* Assert. */
		self::assertSame(
			'2026-06-09 15:49:33',
			get_comment_meta( $created->get_id(), 'start', true ),
			'Start meta should be stored in the site timezone, not UTC.'
		);
	}

	/**
	 * Course comments store the recorded completion time in the site timezone and UTC.
	 *
	 * @covers \Sensei\Internal\Student_Progress\Course_Progress\Repositories\Comments_Based_Course_Progress_Repository::save
	 */
	public function testSave_RecordedCompletionGiven_StoresLocalAndUtcDates(): void {
		/* Arrange. */
		update_option( 'timezone_string', 'America/Toronto' );
		$course_id  = $this->factory->course->create();
		$user_id    = $this->factory->user->create();
		$repository = new Comments_Based_Course_Progress_Repository();
		$progress   = $repository->create( $course_id, $user_id );
		$progress->start( new \DateTimeImmutable( '2025-01-01T00:00:00Z' ) );
		$progress->complete( new \DateTimeImmutable( '2025-01-02T03:04:05Z' ) );

		/* Act. */
		$repository->save( $progress );

		/* Assert. */
		$comment = get_comment( $progress->get_id() );
		self::assertSame( '2025-01-01 22:04:05', $comment->comment_date, 'The comment should retain the recorded completion time in the site timezone.' );
		self::assertSame( '2025-01-02 03:04:05', $comment->comment_date_gmt, 'The comment should retain the recorded completion time in UTC.' );
	}

	public function testFind_ArgumentsGiven_ReturnsMatchingProgress(): void {
		/* Arrange. */
		$course_ids = $this->factory->course->create_many( 5 );
		$user_id    = $this->factory->user->create();

		$repository       = new Comments_Based_Course_Progress_Repository();
		$created_progress = [];
		foreach ( $course_ids as $course_id ) {
			$created_progress[] = $repository->create( $course_id, $user_id );
		}

		$expected = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$progress = $created_progress[ $i ];
			$progress->complete();
			$repository->save( $progress );
			$expected[] = $this->export_progress( $progress );
		}

		/* Act. */
		$found_progress = $repository->find(
			array(
				'user_id' => $user_id,
				'status'  => 'complete',
			)
		);
		$actual         = array_map( array( $this, 'export_progress' ), $found_progress );

		/* Assert. */
		self::assertSame( $expected, $actual );
	}

	private function export_progress( Course_Progress_Interface $progress ): array {
		return [
			'user_id'   => $progress->get_user_id(),
			'course_id' => $progress->get_course_id(),
			'status'    => $progress->get_status(),
		];
	}

	/**
	 * Construct the comments-backed repository.
	 *
	 * @return Course_Progress_Repository_Interface The repository.
	 */
	protected function get_repository(): Course_Progress_Repository_Interface {
		return new Comments_Based_Course_Progress_Repository();
	}

	/**
	 * Identify the progress insertion table.
	 *
	 * @return string Table name.
	 */
	protected function get_insert_table(): string {
		return $GLOBALS['wpdb']->comments;
	}
}
