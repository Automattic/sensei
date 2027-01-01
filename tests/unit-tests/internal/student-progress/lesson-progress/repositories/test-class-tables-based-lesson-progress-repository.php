<?php

namespace SenseiTest\Internal\Student_Progress\Lesson_Progress\Repositories;

use DateTimeImmutable;
use Sensei\Internal\Persistence_Exception;
use Sensei\Internal\Course_Lessons\Repositories\Course_Lessons_Repository_Interface;
use Sensei\Internal\Student_Progress\Lesson_Progress\Models\Lesson_Progress_Interface;
use Sensei\Internal\Student_Progress\Lesson_Progress\Models\Tables_Based_Lesson_Progress;
use Sensei\Internal\Student_Progress\Lesson_Progress\Repositories\Tables_Based_Lesson_Progress_Repository;
use Sensei\Internal\Student_Progress\Lesson_Progress\Repositories\Lesson_Progress_Repository_Interface;
use wpdb;

require_once __DIR__ . '/test-class-lesson-progress-repository.php';

/**
 * Tests for Tables_Based_Lesson_Progress_Repository.
 *
 * @covers \Sensei\Internal\Student_Progress\Lesson_Progress\Repositories\Tables_Based_Lesson_Progress_Repository
 */
class Tables_Based_Lesson_Progress_Repository_Test extends Lesson_Progress_Repository_Test {
	/**
	 * Sensei factory.
	 *
	 * @var \Sensei_Factory
	 */
	protected $factory;

	public function setUp(): void {
		parent::setUp();
		$this->factory = new \Sensei_Factory();
	}

	public function tearDown(): void {
		parent::tearDown();
		$this->factory->tearDown();
		\Sensei\Internal\Services\Progress_Storage_Settings::reset_cache_enabled();
		remove_filter( 'sensei_hpps_cache_enabled', '__return_true' );
		remove_filter( 'sensei_hpps_cache_enabled', '__return_false' );
		wp_cache_flush();
	}

	public function testCreate_ParamsGiven_InsertsToWpdb(): void {
		/* Arrange. */
		$wpdb            = $this->createMock( wpdb::class );
		$wpdb->insert_id = 1;
		$repository      = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Expect & Act. */
		$wpdb
			->expects( $this->once() )
			->method( 'insert' )
			->with(
				'sensei_lms_progress',
				$this->callback(
					function ( $data ) {
						return isset( $data['post_id'], $data['user_id'], $data['type'], $data['status'] )
							&& array_key_exists( 'parent_post_id', $data )
							&& 1 === $data['post_id']
							&& 2 === $data['user_id']
							&& 'lesson' === $data['type']
							&& 'in-progress' === $data['status']
							&& is_null( $data['parent_post_id'] );
					}
				),
				[
					'%d',
					'%d',
					null,
					'%s',
					'%s',
					'%s',
					null,
					'%s',
					'%s',
				]
			);
		$repository->create( 1, 2 );
	}

	public function testCreate_ParamsGiven_ReturnsMatchingCourseProgress(): void {
		/* Arrange. */
		$wpdb            = $this->createMock( wpdb::class );
		$wpdb->insert_id = 3;
		$repository      = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Act. */
		$progress = $repository->create( 1, 2 );

		/* Assert. */
		$expected = [
			'id'        => 3,
			'lesson_id' => 1,
			'user_id'   => 2,
			'status'    => 'in-progress',
		];
		self::assertSame( $expected, $this->export_progress( $progress ) );
	}

	/**
	 * An insert response without a positive ID must not create a model.
	 *
	 * @covers \Sensei\Internal\Student_Progress\Lesson_Progress\Repositories\Tables_Based_Lesson_Progress_Repository::create
	 */
	public function testCreate_InsertReturnedWithoutId_Throws(): void {
		$repository = $this->get_repository();
		$this->expectException( Persistence_Exception::class );

		// SELECT 1 succeeds without inserting a row, leaving no valid insert ID.
		$this->with_failed_cached_insert(
			$this->get_insert_table(),
			function () use ( $repository ): void {
				$repository->create( 123, 456 );
			},
			'SELECT 1'
		);
	}

	public function testGet_NotFound_ReturnsNull(): void {
		/* Arrange. */
		$wpdb = $this->createMock( wpdb::class );
		$wpdb
			->method( 'get_row' )
			->willReturn( null );
		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Act. */
		$progress = $repository->get( 1, 2 );

		/* Assert. */
		self::assertNull( $progress );
	}

	public function testGet_WithRealDbProgressFound_ReturnsMatchingProgress(): void {
		/* Arrange. */
		$date = ( new DateTimeImmutable() )->format( 'Y-m-d H:i:s' );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$wpdb->prefix . 'sensei_lms_progress',
			[
				'post_id'        => 1,
				'user_id'        => 2,
				'parent_post_id' => null,
				'type'           => 'lesson',
				'status'         => 'in-progress',
				'started_at'     => $date,
				'completed_at'   => null,
				'created_at'     => $date,
				'updated_at'     => $date,
			],
			[
				'%d',
				'%d',
				null,
				'%s',
				'%s',
				'%s',
				null,
				'%s',
				'%s',
			]
		);
		$lesson_progress_id = $wpdb->insert_id;

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Act. */
		$progress = $repository->get( 1, 2 );

		/* Assert. */
		$expected = [
			'id'        => $lesson_progress_id,
			'lesson_id' => 1,
			'user_id'   => 2,
			'status'    => 'in-progress',
		];
		self::assertSame( $expected, $this->export_progress( $progress ) );
	}

	public function testGet_ProgressFound_ReturnsMatchingProgress(): void {
		/* Arrange. */
		$wpdb = $this->createMock( wpdb::class );
		$wpdb
			->method( 'get_row' )
			->willReturn(
				(object) [
					'id'             => 3,
					'post_id'        => 1,
					'user_id'        => 2,
					'parent_post_id' => null,
					'type'           => 'lesson',
					'status'         => 'in-progress',
					'created_at'     => '2022-01-01 00:00:00',
					'updated_at'     => '2022-01-02 00:00:00',
					'started_at'     => '2022-01-03 00:00:00',
					'completed_at'   => '2022-01-04 00:00:00',
				]
			);
		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Act. */
		$progress = $repository->get( 1, 2 );

		/* Assert. */
		$expected = [
			'id'           => 3,
			'lesson_id'    => 1,
			'user_id'      => 2,
			'status'       => 'in-progress',
			'created_at'   => '2022-01-01 00:00:00',
			'updated_at'   => '2022-01-02 00:00:00',
			'started_at'   => '2022-01-03 00:00:00',
			'completed_at' => '2022-01-04 00:00:00',
		];
		self::assertSame( $expected, $this->export_progress_with_dates( $progress ) );
	}

	public function testGet_CacheEnabled_ReturnsCachedValueOnSecondCall(): void {
		/* Arrange. */
		$wpdb = $this->createMock( wpdb::class );
		wp_cache_flush();
		add_filter( 'sensei_hpps_cache_enabled', '__return_true' );
		\Sensei\Internal\Services\Progress_Storage_Settings::reset_cache_enabled();

		$wpdb
			->expects( $this->once() )
			->method( 'get_row' )
			->willReturn(
				(object) [
					'id'             => 1,
					'post_id'        => 1,
					'user_id'        => 2,
					'parent_post_id' => null,
					'type'           => 'lesson',
					'status'         => 'in-progress',
					'created_at'     => '2022-01-01 00:00:00',
					'updated_at'     => '2022-01-01 00:00:00',
					'started_at'     => '2022-01-01 00:00:00',
					'completed_at'   => null,
				]
			);

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Act - first call hits DB, second call should use cache. */
		$first  = $repository->get( 1, 2 );
		$second = $repository->get( 1, 2 );

		/* Assert. */
		self::assertSame( $first->get_id(), $second->get_id() );
	}

	public function testGet_CacheEnabled_CachesNullAsNotFound(): void {
		/* Arrange. */
		$wpdb = $this->createMock( wpdb::class );
		wp_cache_flush();
		add_filter( 'sensei_hpps_cache_enabled', '__return_true' );
		\Sensei\Internal\Services\Progress_Storage_Settings::reset_cache_enabled();

		$wpdb
			->expects( $this->once() )
			->method( 'get_row' )
			->willReturn( null );

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Act - first call caches __not_found__, second returns null from cache. */
		$result1 = $repository->get( 999, 999 );
		$result2 = $repository->get( 999, 999 );

		/* Assert. */
		self::assertNull( $result1, 'First call should return null.' );
		self::assertNull( $result2, 'Second call should return null from cache.' );
	}

	public function testGet_CacheDisabled_DoesNotCache(): void {
		/* Arrange. */
		global $wpdb;
		wp_cache_flush();
		add_filter( 'sensei_hpps_cache_enabled', '__return_false' );
		\Sensei\Internal\Services\Progress_Storage_Settings::reset_cache_enabled();

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );
		$repository->create( 1, 2 );
		$repository->get( 1, 2 );

		/* Assert. */
		/* Verify no cache prefix marker was created for this group. */
		$cache_prefix = wp_cache_get( 'sensei_lesson_progress_cache_prefix', 'sensei_lesson_progress' );
		self::assertFalse( $cache_prefix );
	}

	public function testGet_CacheEnabled_CreateOverwritesNotFoundSentinel(): void {
		/* Arrange. */
		$wpdb            = $this->createMock( wpdb::class );
		$wpdb->insert_id = 1;
		wp_cache_flush();
		add_filter( 'sensei_hpps_cache_enabled', '__return_true' );
		\Sensei\Internal\Services\Progress_Storage_Settings::reset_cache_enabled();

		$wpdb
			->expects( $this->once() )
			->method( 'get_row' )
			->willReturn( null );

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Cache __not_found__ sentinel. */
		$result = $repository->get( 1, 2 );
		self::assertNull( $result, 'Initial get should return null.' );

		/* Act — create overwrites the sentinel. */
		$created = $repository->create( 1, 2 );
		$fresh   = $repository->get( 1, 2 );

		/* Assert — get() should return the created object, not null. */
		self::assertNotNull( $fresh, 'Get after create should not be null.' );
		self::assertSame( $created->get_id(), $fresh->get_id(), 'Cached object should match created object.' );
	}

	public function testHas_NotFound_ReturnsFalse(): void {
		/* Arrange. */
		$wpdb = $this->createMock( wpdb::class );
		$wpdb
			->method( 'get_var' )
			->willReturn( '0' );
		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Act. */
		$has = $repository->has( 1, 2 );

		/* Assert. */
		self::assertFalse( $has );
	}

	public function testHas_ProgressFound_ReturnsTrue(): void {
		/* Arrange. */
		$wpdb = $this->createMock( wpdb::class );
		$wpdb
			->method( 'get_var' )
			->willReturn( '1' );
		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Act. */
		$has = $repository->has( 1, 2 );

		/* Assert. */
		self::assertTrue( $has );
	}

	public function testHas_WithRealDbAndProgressFound_ReturnsFalse(): void {
		/* Arrange. */
		$date = ( new DateTimeImmutable() )->format( 'Y-m-d H:i:s' );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$wpdb->prefix . 'sensei_lms_progress',
			[
				'post_id'        => 1,
				'user_id'        => 2,
				'parent_post_id' => null,
				'type'           => 'lesson',
				'status'         => 'in-progress',
				'started_at'     => $date,
				'completed_at'   => null,
				'created_at'     => $date,
				'updated_at'     => $date,
			],
			[
				'%d',
				'%d',
				null,
				'%s',
				'%s',
				'%s',
				null,
				'%s',
				'%s',
			]
		);

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Act. */
		$has = $repository->has( 1, 2 );

		/* Assert. */
		self::assertTrue( $has );
	}

	public function testSave_SiteTimezoneDatetimes_StoresColumnsInUtc(): void {
		/* Arrange. */
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', -4 );

		$wpdb       = $this->createMock( wpdb::class );
		$progress   = new Tables_Based_Lesson_Progress(
			1,
			2,
			3,
			'complete',
			new DateTimeImmutable( '2026-06-09 15:49:33', wp_timezone() ),
			new DateTimeImmutable( '2026-06-09 15:49:44', wp_timezone() ),
			new DateTimeImmutable( '2026-06-09 15:49:33', wp_timezone() ),
			new DateTimeImmutable( '2026-06-09 15:49:33', wp_timezone() )
		);
		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Expect & Act. */
		$wpdb
			->expects( self::once() )
			->method( 'update' )
			->with(
				'sensei_lms_progress',
				$this->callback(
					function ( $data ) {
						return '2026-06-09 19:49:33' === $data['started_at']
							&& '2026-06-09 19:49:44' === $data['completed_at'];
					}
				),
				self::anything(),
				self::anything(),
				self::anything()
			);
		$repository->save( $progress );
	}

	public function testSave_ProgressGiven_CallsWpdbUpdate(): void {
		/* Arrange. */
		$wpdb       = $this->createMock( wpdb::class );
		$progress   = new Tables_Based_Lesson_Progress(
			1,
			2,
			3,
			'complete',
			new DateTimeImmutable( '2022-01-01 00:00:01', wp_timezone() ),
			new DateTimeImmutable( '2022-01-02 00:00:01', wp_timezone() ),
			new DateTimeImmutable( '2022-01-03 00:00:01', wp_timezone() ),
			new DateTimeImmutable( '2022-01-04 00:00:01', wp_timezone() )
		);
		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Expect & Act. */
		$wpdb
			->expects( self::once() )
			->method( 'update' )
			->with(
				'sensei_lms_progress',
				$this->callback(
					function ( $data ) {
						return isset( $data['status'], $data['started_at'], $data['completed_at'] )
							&& 'complete' === $data['status']
							&& '2022-01-01 00:00:01' === $data['started_at']
							&& '2022-01-02 00:00:01' === $data['completed_at'];
					}
				),
				[
					'id' => 1,
				],
				[
					'%s',
					'%s',
					'%s',
					'%s',
				],
				[
					'%d',
				]
			);
		$repository->save( $progress );
	}

	public function testSave_NonTablesBasedProgressGiven_ThrowsException(): void {
		/* Arrange. */
		$progress   = $this->createMock( Lesson_Progress_Interface::class );
		$repository = new Tables_Based_Lesson_Progress_Repository( $this->createMock( wpdb::class ) );

		/* Expect & Act. */
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Expected Tables_Based_Lesson_Progress, got ' . get_class( $progress ) . '.' );
		$repository->save( $progress );
	}

	public function testSave_CacheEnabled_InvalidatesCache(): void {
		/* Arrange. */
		global $wpdb;
		wp_cache_flush();
		add_filter( 'sensei_hpps_cache_enabled', '__return_true' );
		\Sensei\Internal\Services\Progress_Storage_Settings::reset_cache_enabled();

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );
		$progress   = $repository->create( 1, 2 );

		/* Act. */
		$progress->complete();
		$repository->save( $progress );
		$fresh = $repository->get( 1, 2 );

		/* Assert. */
		self::assertSame( 'complete', $fresh->get_status() );
	}

	public function testDelete_ProgressGiven_CallsWpdbDelete(): void {
		/* Arrange. */
		$wpdb       = $this->createMock( wpdb::class );
		$progress   = new Tables_Based_Lesson_Progress(
			1,
			2,
			3,
			'complete',
			new DateTimeImmutable( '2022-01-01 00:00:01', wp_timezone() ),
			new DateTimeImmutable( '2022-01-02 00:00:01', wp_timezone() ),
			new DateTimeImmutable( '2022-01-03 00:00:01', wp_timezone() ),
			new DateTimeImmutable( '2022-01-04 00:00:01', wp_timezone() )
		);
		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Expect & Act. */
		$wpdb
			->expects( self::once() )
			->method( 'delete' )
			->with(
				'sensei_lms_progress',
				[
					'post_id' => 2,
					'user_id' => 3,
					'type'    => 'lesson',
				],
				[
					'%d',
					'%d',
					'%s',
				]
			);
		$repository->delete( $progress );
	}

	public function testDelete_CacheEnabled_InvalidatesCache(): void {
		/* Arrange. */
		global $wpdb;
		wp_cache_flush();
		add_filter( 'sensei_hpps_cache_enabled', '__return_true' );
		\Sensei\Internal\Services\Progress_Storage_Settings::reset_cache_enabled();

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );
		$progress   = $repository->create( 1, 2 );

		/* Act. */
		$repository->delete( $progress );
		$result = $repository->get( 1, 2 );

		/* Assert. */
		self::assertNull( $result );
	}

	public function testDeleteForLesson_LessonIdGiven_CallsWpdbDelete(): void {
		/* Arrange. */
		$wpdb       = $this->createMock( wpdb::class );
		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Expect & Act. */
		$wpdb
			->expects( self::once() )
			->method( 'delete' )
			->with(
				'sensei_lms_progress',
				[
					'post_id' => 2,
					'type'    => 'lesson',
				],
				[
					'%d',
					'%s',
				]
			);
		$repository->delete_for_lesson( 2 );
	}

	public function testDeleteForLesson_CacheEnabled_InvalidatesCacheGroup(): void {
		/* Arrange. */
		global $wpdb;
		wp_cache_flush();
		add_filter( 'sensei_hpps_cache_enabled', '__return_true' );
		\Sensei\Internal\Services\Progress_Storage_Settings::reset_cache_enabled();

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );
		$repository->create( 1, 2 );

		/* Act. */
		$repository->delete_for_lesson( 1 );
		$result = $repository->get( 1, 2 );

		/* Assert. */
		self::assertNull( $result );
	}

	public function testDeleteForUser_UserIdGiven_CallsWpdbDelete(): void {
		/* Arrange. */
		$wpdb       = $this->createMock( wpdb::class );
		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Expect & Act. */
		$wpdb
			->expects( self::once() )
			->method( 'delete' )
			->with(
				'sensei_lms_progress',
				[
					'user_id' => 2,
					'type'    => 'lesson',
				],
				[
					'%d',
					'%s',
				]
			);
		$repository->delete_for_user( 2 );
	}

	public function testDeleteForUser_CacheEnabled_InvalidatesCacheGroup(): void {
		/* Arrange. */
		global $wpdb;
		wp_cache_flush();
		add_filter( 'sensei_hpps_cache_enabled', '__return_true' );
		\Sensei\Internal\Services\Progress_Storage_Settings::reset_cache_enabled();

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );
		$repository->create( 1, 2 );

		/* Act. */
		$repository->delete_for_user( 2 );
		$result = $repository->get( 1, 2 );

		/* Assert. */
		self::assertNull( $result );
	}

	public function testCount_ParamsGiven_ReturnsMatchingValue(): void {
		/* Arrange. */
		$course_lessons_repository = $this->createMock( Course_Lessons_Repository_Interface::class );
		$course_lessons_repository->method( 'get_lesson_ids' )->with( 1 )->willReturn( array( 2, 3, 4 ) );

		$initial_course_lessons_repository  = Sensei()->course_lessons_repository;
		Sensei()->course_lessons_repository = $course_lessons_repository;

		$wpdb = $this->createMock( wpdb::class );
		$wpdb
			->method( 'prepare' )
			->with(
				'SELECT COUNT(*) FROM sensei_lms_progress WHERE post_id IN (2,3,4) AND user_id = %d AND type = %s',
				2,
				'lesson'
			)
			->willReturn( 'query' );
		$wpdb
			->method( 'get_var' )
			->with( 'query' )
			->willReturn( 5 );

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Act. */
		$actual = $repository->count( 1, 2 );

		/* Assert. */
		self::assertSame( 5, $actual );

		Sensei()->course_lessons_repository = $initial_course_lessons_repository;
	}

	public function testCount_LessonsHiddenByQueryFilters_CountsTheStartedLessons(): void {
		/* Arrange. */
		global $wpdb;
		$course_id  = $this->factory->course->create();
		$lesson_id  = $this->factory->lesson->create( array( 'meta_input' => array( '_lesson_course' => $course_id ) ) );
		$user_id    = $this->factory->user->create();
		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );
		$repository->create( $lesson_id, $user_id );

		add_filter(
			'posts_where',
			function ( $where, $query ) {
				if ( 'lesson' === $query->get( 'post_type' ) ) {
					$where .= ' AND 1=0';
				}
				return $where;
			},
			10,
			2
		);

		/* Act. */
		$count = $repository->count( $course_id, $user_id );

		/* Assert. */
		self::assertSame( 1, $count );
	}

	public function testIntegrationFind_ArgumentsGiven_ReturnsMatchingProgress(): void {
		/* Arrange. */
		global $wpdb;
		$lesson_ids = $this->factory->lesson->create_many( 5 );
		$user_id    = $this->factory->user->create();

		$repository       = new Tables_Based_Lesson_Progress_Repository( $wpdb );
		$created_progress = [];
		foreach ( $lesson_ids as $lesson_id ) {
			$created_progress[] = $repository->create( $lesson_id, $user_id );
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

	public function testFind_CacheEnabled_WarmsIndividualCaches(): void {
		/* Arrange. */
		$wpdb = $this->createMock( wpdb::class );
		wp_cache_flush();
		add_filter( 'sensei_hpps_cache_enabled', '__return_true' );
		\Sensei\Internal\Services\Progress_Storage_Settings::reset_cache_enabled();

		$wpdb
			->expects( $this->once() )
			->method( 'get_results' )
			->willReturn(
				[
					(object) [
						'id'             => 1,
						'post_id'        => 10,
						'user_id'        => 5,
						'parent_post_id' => null,
						'type'           => 'lesson',
						'status'         => 'in-progress',
						'created_at'     => '2022-01-01 00:00:00',
						'updated_at'     => '2022-01-01 00:00:00',
						'started_at'     => '2022-01-01 00:00:00',
						'completed_at'   => null,
					],
					(object) [
						'id'             => 2,
						'post_id'        => 11,
						'user_id'        => 5,
						'parent_post_id' => null,
						'type'           => 'lesson',
						'status'         => 'in-progress',
						'created_at'     => '2022-01-01 00:00:00',
						'updated_at'     => '2022-01-01 00:00:00',
						'started_at'     => '2022-01-01 00:00:00',
						'completed_at'   => null,
					],
				]
			);

		$wpdb
			->expects( $this->never() )
			->method( 'get_row' );

		$repository = new Tables_Based_Lesson_Progress_Repository( $wpdb );

		/* Act. */
		$repository->find( array( 'user_id' => 5 ) );

		/* Assert - individual caches should be warm; get() should not hit DB. */
		$result = $repository->get( 10, 5 );
		self::assertNotNull( $result, 'Individual cache should be warm after find.' );
		self::assertSame( 10, $result->get_lesson_id(), 'Cached lesson ID should match.' );
	}

	private function export_progress( Lesson_Progress_Interface $progress ): array {
		return [
			'id'        => $progress->get_id(),
			'lesson_id' => $progress->get_lesson_id(),
			'user_id'   => $progress->get_user_id(),
			'status'    => $progress->get_status(),
		];
	}

	private function export_progress_with_dates( ?Lesson_Progress_Interface $progress ): array {
		return [
			'id'           => $progress->get_id(),
			'lesson_id'    => $progress->get_lesson_id(),
			'user_id'      => $progress->get_user_id(),
			'status'       => $progress->get_status(),
			'created_at'   => $progress->get_created_at()->format( 'Y-m-d H:i:s' ),
			'updated_at'   => $progress->get_updated_at()->format( 'Y-m-d H:i:s' ),
			'started_at'   => $progress->get_started_at()->format( 'Y-m-d H:i:s' ),
			'completed_at' => $progress->get_completed_at()->format( 'Y-m-d H:i:s' ),
		];
	}

	/**
	 * Construct the tables-backed repository.
	 *
	 * @return Lesson_Progress_Repository_Interface The repository.
	 */
	protected function get_repository(): Lesson_Progress_Repository_Interface {
		return new Tables_Based_Lesson_Progress_Repository( $GLOBALS['wpdb'] );
	}

	/**
	 * Identify the progress insertion table.
	 *
	 * @return string Table name.
	 */
	protected function get_insert_table(): string {
		return $GLOBALS['wpdb']->prefix . 'sensei_lms_progress';
	}

	/**
	 * Set the timestamp used to sort table-backed progress.
	 *
	 * @param int    $progress_id Progress record ID.
	 * @param string $timestamp Update time.
	 */
	protected function set_progress_update_time( int $progress_id, string $timestamp ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Set a fixed timestamp because save() uses the current time.
		$wpdb->update(
			$this->get_insert_table(),
			array( 'updated_at' => $timestamp ),
			array( 'id' => $progress_id )
		);
	}
}
