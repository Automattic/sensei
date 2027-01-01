<?php

namespace SenseiTest\Internal\Course_Lessons\Repositories;

use Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository;

/**
 * Tests for Meta_Based_Course_Lessons_Repository.
 *
 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository
 */
class Meta_Based_Course_Lessons_Repository_Test extends \WP_UnitTestCase {
	/**
	 * Sensei factory.
	 *
	 * @var \Sensei_Factory
	 */
	protected $factory;

	/**
	 * Repository under test.
	 *
	 * @var Meta_Based_Course_Lessons_Repository
	 */
	private $repository;

	public function setUp(): void {
		global $wpdb;

		parent::setUp();
		$this->factory    = new \Sensei_Factory();
		$this->repository = new Meta_Based_Course_Lessons_Repository( $wpdb );
	}

	public function tearDown(): void {
		parent::tearDown();
		$this->factory->tearDown();
	}

	/**
	 * The course ID is returned as an integer.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_course_id
	 */
	public function testGetCourseId_LessonAttachedToCourse_ReturnsTheCourseId(): void {
		/* Arrange. */
		$course_id = $this->factory->course->create();
		$lesson_id = $this->factory->lesson->create( array( 'meta_input' => array( '_lesson_course' => $course_id ) ) );

		/* Act. */
		$actual = $this->repository->get_course_id( $lesson_id );

		/* Assert. */
		self::assertSame( $course_id, $actual );
	}

	/**
	 * An empty, zero or non-numeric course meta means no course.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_course_id
	 * @dataProvider noValueMetasProvider
	 *
	 * @param mixed $meta_value Value stored in the meta.
	 */
	public function testGetCourseId_NoCourseStored_ReturnsNull( $meta_value ): void {
		/* Arrange. */
		$lesson_id = $this->factory->lesson->create( array( 'meta_input' => array( '_lesson_course' => $meta_value ) ) );

		/* Act. */
		$actual = $this->repository->get_course_id( $lesson_id );

		/* Assert. */
		self::assertNull( $actual );
	}

	/**
	 * The prerequisite lesson ID is returned.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_prerequisite_id
	 */
	public function testGetLessonPrerequisiteId_PrerequisiteStored_ReturnsTheLessonId(): void {
		/* Arrange. */
		$prerequisite_id = $this->factory->lesson->create();
		$lesson_id       = $this->factory->lesson->create( array( 'meta_input' => array( '_lesson_prerequisite' => $prerequisite_id ) ) );

		/* Act. */
		$actual = $this->repository->get_lesson_prerequisite_id( $lesson_id );

		/* Assert. */
		self::assertSame( $prerequisite_id, $actual );
	}

	/**
	 * An empty, zero or non-numeric prerequisite meta means no prerequisite.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_prerequisite_id
	 * @dataProvider noValueMetasProvider
	 *
	 * @param mixed $meta_value Value stored in the meta.
	 */
	public function testGetLessonPrerequisiteId_NoPrerequisiteStored_ReturnsNull( $meta_value ): void {
		/* Arrange. */
		$lesson_id = $this->factory->lesson->create( array( 'meta_input' => array( '_lesson_prerequisite' => $meta_value ) ) );

		/* Act. */
		$actual = $this->repository->get_lesson_prerequisite_id( $lesson_id );

		/* Assert. */
		self::assertNull( $actual );
	}

	/**
	 * Each lesson gets its course ID as an integer, or false when it has no course.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_course_ids
	 */
	public function testGetCourseIds_LessonsWithAndWithoutCourseGiven_ReturnsIntCourseIdOrFalse(): void {
		/* Arrange. */
		$course_id        = $this->factory->course->create();
		$lesson_in_course = $this->factory->lesson->create( array( 'meta_input' => array( '_lesson_course' => $course_id ) ) );
		$lesson_no_course = $this->factory->lesson->create();

		/* Act. */
		$actual = $this->repository->get_course_ids( array( $lesson_in_course, $lesson_no_course ) );

		/* Assert. */
		self::assertSame(
			array(
				$lesson_in_course => $course_id,
				$lesson_no_course => false,
			),
			$actual
		);
	}

	/**
	 * A lesson whose course meta points to a deleted course or to a post that is not a course gets false.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_course_ids
	 */
	public function testGetCourseIds_LessonsAttachedToMissingOrNonCoursePostsGiven_ReturnsFalseForThem(): void {
		/* Arrange. */
		$deleted_course_id = $this->factory->course->create();
		wp_delete_post( $deleted_course_id, true );
		$page_id                  = $this->factory->post->create( array( 'post_type' => 'page' ) );
		$lesson_in_deleted_course = $this->factory->lesson->create( array( 'meta_input' => array( '_lesson_course' => $deleted_course_id ) ) );
		$lesson_in_page           = $this->factory->lesson->create( array( 'meta_input' => array( '_lesson_course' => $page_id ) ) );

		/* Act. */
		$actual = $this->repository->get_course_ids( array( $lesson_in_deleted_course, $lesson_in_page ) );

		/* Assert. */
		self::assertSame(
			array(
				$lesson_in_deleted_course => false,
				$lesson_in_page           => false,
			),
			$actual
		);
	}

	/**
	 * The lessons of the course are found even when query filters would hide them, and only published ones by default.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_ids
	 */
	public function testGetLessonIds_QueryFiltersHidingLessonsGiven_ReturnsThePublishedLessonIds(): void {
		/* Arrange. */
		$course_id = $this->factory->course->create();
		$lesson_id = $this->factory->lesson->create( array( 'meta_input' => array( '_lesson_course' => $course_id ) ) );
		$this->factory->lesson->create(
			array(
				'post_status' => 'draft',
				'meta_input'  => array( '_lesson_course' => $course_id ),
			)
		);
		$this->factory->lesson->create( array( 'meta_input' => array( '_lesson_course' => $this->factory->course->create() ) ) );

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
		$actual = $this->repository->get_lesson_ids( $course_id );

		/* Assert. */
		self::assertSame( array( $lesson_id ), $actual );
	}

	/**
	 * Lessons of any status are returned when asked for.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_ids
	 */
	public function testGetLessonIds_AnyPostStatusGiven_ReturnsTheDraftLessonIds(): void {
		/* Arrange. */
		$course_id = $this->factory->course->create();
		$lesson_id = $this->factory->lesson->create(
			array(
				'post_status' => 'draft',
				'meta_input'  => array( '_lesson_course' => $course_id ),
			)
		);

		/* Act. */
		$actual = $this->repository->get_lesson_ids( $course_id, 'any' );

		/* Assert. */
		self::assertSame( array( $lesson_id ), $actual );
	}

	/**
	 * Provides meta values that mean "no value": empty, zero, not numeric and not a scalar.
	 *
	 * @return array
	 */
	public function noValueMetasProvider(): array {
		return array(
			'empty string'       => array( '' ),
			'zero string'        => array( '0' ),
			'non-numeric string' => array( '1abc' ),
			'array'              => array( array( 1 ) ),
		);
	}

	/**
	 * A stored order is cast to an integer like `intval()`, including zero and non-canonical numbers.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_order
	 * @dataProvider storedOrdersProvider
	 *
	 * @param string $meta_value Value stored in the meta.
	 * @param int    $expected   Expected order.
	 */
	public function testGetLessonOrder_OrderStored_ReturnsItAsInteger( string $meta_value, int $expected ): void {
		/* Arrange. */
		$course_id = $this->factory->course->create();
		$lesson_id = $this->factory->lesson->create( array( 'meta_input' => array( '_order_' . $course_id => $meta_value ) ) );

		/* Act. */
		$actual = $this->repository->get_lesson_order( $lesson_id, $course_id );

		/* Assert. */
		self::assertSame( $expected, $actual );
	}

	/**
	 * Provides stored orders and the order they are read as.
	 *
	 * @return array
	 */
	public function storedOrdersProvider(): array {
		return array(
			'positive integer'     => array( '3', 3 ),
			'zero'                 => array( '0', 0 ),
			'non-canonical number' => array( '3abc', 3 ),
		);
	}

	/**
	 * A lesson without an order meta for the course has no order.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_order
	 */
	public function testGetLessonOrder_NoOrderStored_ReturnsNull(): void {
		/* Arrange. */
		$course_id = $this->factory->course->create();
		$lesson_id = $this->factory->lesson->create();

		/* Act. */
		$actual = $this->repository->get_lesson_order( $lesson_id, $course_id );

		/* Assert. */
		self::assertNull( $actual );
	}

	/**
	 * The module assigned to a lesson is returned as its term.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_module
	 */
	public function testGetLessonModule_LessonHasModule_ReturnsTheTerm(): void {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		$lesson_id = $this->factory->lesson->create();
		wp_set_object_terms( $lesson_id, array( $module_id ), 'module' );

		/* Act. */
		$actual = $this->repository->get_lesson_module( $lesson_id );

		/* Assert. */
		self::assertSame( $module_id, $actual->term_id );
	}

	/**
	 * A lesson without a module has no module term.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_module
	 */
	public function testGetLessonModule_LessonHasNoModule_ReturnsNull(): void {
		/* Arrange. */
		$lesson_id = $this->factory->lesson->create();

		/* Act. */
		$actual = $this->repository->get_lesson_module( $lesson_id );

		/* Assert. */
		self::assertNull( $actual );
	}

	/**
	 * A filter that returns something other than terms leaves the lesson without a module.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_module
	 */
	public function testGetLessonModule_FilterReturnsNonTerms_ReturnsNull(): void {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		$lesson_id = $this->factory->lesson->create();
		wp_set_object_terms( $lesson_id, array( $module_id ), 'module' );
		add_filter( 'get_object_terms', fn( $terms ) => wp_list_pluck( $terms, 'term_id' ) );

		/* Act. */
		$actual = $this->repository->get_lesson_module( $lesson_id );

		/* Assert. */
		self::assertNull( $actual );
	}

	/**
	 * Setting a prerequisite replaces the one the lesson had.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::set_lesson_prerequisite
	 */
	public function testSetLessonPrerequisite_LessonHadPrerequisite_ReplacesIt(): void {
		/* Arrange. */
		$old_prerequisite_id = $this->factory->lesson->create();
		$new_prerequisite_id = $this->factory->lesson->create();
		$lesson_id           = $this->factory->lesson->create();
		$this->repository->set_lesson_prerequisite( $lesson_id, $old_prerequisite_id );

		/* Act. */
		$this->repository->set_lesson_prerequisite( $lesson_id, $new_prerequisite_id );

		/* Assert. */
		self::assertSame( array( (string) $new_prerequisite_id ), get_post_meta( $lesson_id, '_lesson_prerequisite', false ) );
	}

	/**
	 * Deleting a prerequisite removes the stored value instead of storing an empty one.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::delete_lesson_prerequisite
	 */
	public function testDeleteLessonPrerequisite_LessonHadPrerequisite_DeletesIt(): void {
		/* Arrange. */
		$prerequisite_id = $this->factory->lesson->create();
		$lesson_id       = $this->factory->lesson->create();
		$this->repository->set_lesson_prerequisite( $lesson_id, $prerequisite_id );

		/* Act. */
		$this->repository->delete_lesson_prerequisite( $lesson_id );

		/* Assert. */
		self::assertFalse( metadata_exists( 'post', $lesson_id, '_lesson_prerequisite' ) );
	}

	/**
	 * Only the lessons that require the given lesson are returned, and trashed ones are left out.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_ids_with_prerequisite
	 */
	public function testGetLessonIdsWithPrerequisite_LessonsRequiringItGiven_ReturnsTheirIds(): void {
		/* Arrange. */
		$prerequisite_id       = $this->factory->lesson->create();
		$other_prerequisite_id = $this->factory->lesson->create();
		$dependent_id          = $this->factory->lesson->create( array( 'post_status' => 'draft' ) );
		$trashed_id            = $this->factory->lesson->create();
		$other_id              = $this->factory->lesson->create();
		$this->repository->set_lesson_prerequisite( $dependent_id, $prerequisite_id );
		$this->repository->set_lesson_prerequisite( $trashed_id, $prerequisite_id );
		$this->repository->set_lesson_prerequisite( $other_id, $other_prerequisite_id );
		wp_trash_post( $trashed_id );

		/* Act. */
		$actual = $this->repository->get_lesson_ids_with_prerequisite( $prerequisite_id );

		/* Assert. */
		self::assertSame( array( $dependent_id ), $actual );
	}

	/**
	 * Deleting a lesson order removes the stored value instead of storing an empty one.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::delete_lesson_order
	 */
	public function testDeleteLessonOrder_LessonHadOrder_DeletesIt(): void {
		/* Arrange. */
		$course_id = $this->factory->course->create();
		$lesson_id = $this->factory->lesson->create();
		$this->repository->set_lesson_order( $lesson_id, $course_id, 2 );

		/* Act. */
		$this->repository->delete_lesson_order( $lesson_id, $course_id );

		/* Assert. */
		self::assertFalse( metadata_exists( 'post', $lesson_id, '_order_' . $course_id ) );
	}

	/**
	 * A course without a stored root lesson order has no order, not an order with an empty item.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_root_lesson_order
	 */
	public function testGetRootLessonOrder_NoOrderStored_ReturnsNoLessons(): void {
		/* Arrange. */
		$course_id = $this->factory->course->create();

		/* Act. */
		$actual = $this->repository->get_root_lesson_order( $course_id );

		/* Assert. */
		self::assertSame( array(), $actual );
	}

	/**
	 * A lesson is in the module it was assigned to.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::has_lesson_module
	 */
	public function testHasLessonModule_LessonHadTheModule_ReturnsTrue(): void {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		$lesson_id = $this->factory->lesson->create();
		$this->repository->set_lesson_module( $lesson_id, $module_id );

		/* Act. */
		$actual = $this->repository->has_lesson_module( $lesson_id, $module_id );

		/* Assert. */
		self::assertTrue( $actual );
	}

	/**
	 * A lesson is not in a module it was not assigned to.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::has_lesson_module
	 */
	public function testHasLessonModule_LessonHadAnotherModule_ReturnsFalse(): void {
		/* Arrange. */
		$module_id       = $this->factory->module->create();
		$other_module_id = $this->factory->module->create();
		$lesson_id       = $this->factory->lesson->create();
		$this->repository->set_lesson_module( $lesson_id, $other_module_id );

		/* Act. */
		$actual = $this->repository->has_lesson_module( $lesson_id, $module_id );

		/* Assert. */
		self::assertFalse( $actual );
	}

	/**
	 * A module shared by several of the lessons is returned once.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_module_ids
	 */
	public function testGetLessonModuleIds_TwoLessonsSharedAModule_ReturnsEachModuleOnce(): void {
		/* Arrange. */
		list( $shared_module_id, $other_module_id, $unused_module_id ) = $this->factory->module->create_many( 3 );
		list( $first_lesson_id, $second_lesson_id, $third_lesson_id )  = $this->factory->lesson->create_many( 3 );
		wp_set_object_terms( $first_lesson_id, array( $shared_module_id ), 'module' );
		wp_set_object_terms( $second_lesson_id, array( $shared_module_id ), 'module' );
		wp_set_object_terms( $third_lesson_id, array( $other_module_id ), 'module' );
		wp_set_object_terms( $this->factory->lesson->create(), array( $unused_module_id ), 'module' );

		/* Act. */
		$actual = $this->repository->get_lesson_module_ids( array( $first_lesson_id, $second_lesson_id, $third_lesson_id ) );

		/* Assert. */
		sort( $actual );
		self::assertSame( array( $shared_module_id, $other_module_id ), $actual );
	}

	/**
	 * Setting the module of a lesson replaces the module it had instead of adding a second one.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::set_lesson_module
	 */
	public function testSetLessonModule_LessonHadModule_ReplacesIt(): void {
		/* Arrange. */
		$old_module_id = $this->factory->module->create();
		$new_module_id = $this->factory->module->create();
		$lesson_id     = $this->factory->lesson->create();
		$this->repository->set_lesson_module( $lesson_id, $old_module_id );

		/* Act. */
		$this->repository->set_lesson_module( $lesson_id, $new_module_id );

		/* Assert. */
		self::assertSame( array( $new_module_id ), wp_get_object_terms( $lesson_id, 'module', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * Deleting the lesson module leaves the lesson with no module.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::delete_lesson_module
	 */
	public function testDeleteLessonModule_LessonHadModule_RemovesIt(): void {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		$lesson_id = $this->factory->lesson->create();
		$this->repository->set_lesson_module( $lesson_id, $module_id );

		/* Act. */
		$this->repository->delete_lesson_module( $lesson_id );

		/* Assert. */
		self::assertSame( array(), wp_get_object_terms( $lesson_id, 'module', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * Unsetting the lesson module leaves the lesson with no module and fires `set_object_terms`.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::unset_lesson_module
	 */
	public function testUnsetLessonModule_LessonHadModule_RemovesItThroughSetObjectTerms(): void {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		$lesson_id = $this->factory->lesson->create();
		$this->repository->set_lesson_module( $lesson_id, $module_id );
		$set_object_terms_calls = array();
		add_action(
			'set_object_terms',
			function ( $object_id ) use ( &$set_object_terms_calls ): void {
				$set_object_terms_calls[] = $object_id;
			}
		);

		/* Act. */
		$this->repository->unset_lesson_module( $lesson_id );

		/* Assert. */
		self::assertSame( array(), wp_get_object_terms( $lesson_id, 'module', array( 'fields' => 'ids' ) ), 'The lesson should have no module.' );
		self::assertSame( array( $lesson_id ), $set_object_terms_calls, 'set_object_terms should fire once, for the lesson.' );
	}

	/**
	 * A stored module order is cast to an integer like `intval()`, including zero and non-canonical numbers.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_module_order
	 * @dataProvider storedOrdersProvider
	 *
	 * @param string $meta_value Value stored in the meta.
	 * @param int    $expected   Expected order.
	 */
	public function testGetLessonModuleOrder_OrderStored_ReturnsItAsInteger( string $meta_value, int $expected ): void {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		$lesson_id = $this->factory->lesson->create( array( 'meta_input' => array( '_order_module_' . $module_id => $meta_value ) ) );

		/* Act. */
		$actual = $this->repository->get_lesson_module_order( $lesson_id, $module_id );

		/* Assert. */
		self::assertSame( $expected, $actual );
	}

	/**
	 * A lesson without a stored order in a module has no order, not an order of zero.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::get_lesson_module_order
	 */
	public function testGetLessonModuleOrder_NoOrderStored_ReturnsNull(): void {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		$lesson_id = $this->factory->lesson->create();

		/* Act. */
		$actual = $this->repository->get_lesson_module_order( $lesson_id, $module_id );

		/* Assert. */
		self::assertNull( $actual );
	}

	/**
	 * Deleting a lesson module order removes the stored value instead of storing an empty one.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::delete_lesson_module_order
	 */
	public function testDeleteLessonModuleOrder_LessonHadOrder_DeletesIt(): void {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		$lesson_id = $this->factory->lesson->create();
		$this->repository->set_lesson_module_order( $lesson_id, $module_id, 2 );

		/* Act. */
		$this->repository->delete_lesson_module_order( $lesson_id, $module_id );

		/* Assert. */
		self::assertFalse( metadata_exists( 'post', $lesson_id, '_order_module_' . $module_id ) );
	}

	/**
	 * Deleting all the module orders of a lesson deletes the order stored for each of its modules.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::delete_all_lesson_module_orders
	 */
	public function testDeleteAllLessonModuleOrders_LessonHadTwoModules_DeletesBoth(): void {
		/* Arrange. */
		$module_ids = array( $this->factory->module->create(), $this->factory->module->create() );
		$lesson_id  = $this->factory->lesson->create();
		wp_set_object_terms( $lesson_id, $module_ids, 'module' );
		$this->repository->set_lesson_module_order( $lesson_id, $module_ids[0], 1 );
		$this->repository->set_lesson_module_order( $lesson_id, $module_ids[1], 2 );

		/* Act. */
		$this->repository->delete_all_lesson_module_orders( $lesson_id );

		/* Assert. */
		self::assertFalse( metadata_exists( 'post', $lesson_id, '_order_module_' . $module_ids[0] ), 'The order in the first module should be deleted.' );
		self::assertFalse( metadata_exists( 'post', $lesson_id, '_order_module_' . $module_ids[1] ), 'The order in the second module should be deleted.' );
	}

	/**
	 * Attaching a lesson to a course replaces the course it had.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::attach_lesson
	 */
	public function testAttachLesson_LessonHadCourse_ReplacesIt(): void {
		/* Arrange. */
		$old_course_id = $this->factory->course->create();
		$new_course_id = $this->factory->course->create();
		$lesson_id     = $this->factory->lesson->create();
		$this->repository->attach_lesson( $lesson_id, $old_course_id );

		/* Act. */
		$this->repository->attach_lesson( $lesson_id, $new_course_id );

		/* Assert. */
		self::assertSame( $new_course_id, $this->repository->get_course_id( $lesson_id ) );
	}

	/**
	 * Detaching a lesson removes its course instead of storing an empty one.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::detach_lesson
	 */
	public function testDetachLesson_LessonHadCourse_DeletesIt(): void {
		/* Arrange. */
		$course_id = $this->factory->course->create();
		$lesson_id = $this->factory->lesson->create();
		$this->repository->attach_lesson( $lesson_id, $course_id );

		/* Act. */
		$this->repository->detach_lesson( $lesson_id );

		/* Assert. */
		self::assertFalse( metadata_exists( 'post', $lesson_id, '_lesson_course' ) );
	}

	/**
	 * Copying the structure copies every structure row as stored, leaves the other metas alone and
	 * returns the keys it copied.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::copy_structure
	 */
	public function testCopyStructure_LessonWithStructureAndOtherMetasGiven_CopiesTheStructureRowsAndReturnsTheirKeys(): void {
		/* Arrange. */
		$course_id       = $this->factory->course->create();
		$module_id       = $this->factory->module->create();
		$prerequisite_id = $this->factory->lesson->create();
		$lesson_id       = $this->factory->lesson->create();
		$copy_id         = $this->factory->lesson->create();
		$this->repository->attach_lesson( $lesson_id, $course_id );
		// Values the repository never writes, seeded directly: every row is copied as stored.
		add_post_meta( $lesson_id, '_order_' . $course_id, '' );
		add_post_meta( $lesson_id, '_order_' . $course_id, '4' );
		$this->repository->set_lesson_module_order( $lesson_id, $module_id, 2 );
		$this->repository->set_lesson_prerequisite( $lesson_id, $prerequisite_id );
		add_post_meta( $lesson_id, '_lesson_length', '15' );

		/* Act. */
		$copied_keys = $this->repository->copy_structure( $lesson_id, $copy_id );

		/* Assert. */
		self::assertEqualsCanonicalizing( array( '_lesson_course', '_order_' . $course_id, '_order_module_' . $module_id, '_lesson_prerequisite' ), $copied_keys, 'The copied keys should be returned.' );
		self::assertSame( array( (string) $course_id ), get_post_meta( $copy_id, '_lesson_course', false ), 'The course should be copied.' );
		self::assertSame( array( '', '4' ), get_post_meta( $copy_id, '_order_' . $course_id, false ), 'Every row of the order should be copied as stored.' );
		self::assertSame( array( '2' ), get_post_meta( $copy_id, '_order_module_' . $module_id, false ), 'The module order should be copied.' );
		self::assertSame( array( (string) $prerequisite_id ), get_post_meta( $copy_id, '_lesson_prerequisite', false ), 'The prerequisite should be copied.' );
		self::assertFalse( metadata_exists( 'post', $copy_id, '_lesson_length' ), 'A meta that is not structure should not be copied.' );
	}

	/**
	 * The structure of a course is the order of its root lessons.
	 *
	 * @covers \Sensei\Internal\Course_Lessons\Repositories\Meta_Based_Course_Lessons_Repository::copy_structure
	 */
	public function testCopyStructure_CourseWithALessonOrderGiven_CopiesTheLessonOrderAndReturnsItsKey(): void {
		/* Arrange. */
		$course_id = $this->factory->course->create();
		$copy_id   = $this->factory->course->create();
		$this->repository->set_root_lesson_order( $course_id, array( 11, 12 ) );
		add_post_meta( $course_id, '_course_featured', 'featured' );

		/* Act. */
		$copied_keys = $this->repository->copy_structure( $course_id, $copy_id );

		/* Assert. */
		self::assertSame( array( '_lesson_order' ), $copied_keys, 'The copied key should be returned.' );
		self::assertSame( array( 11, 12 ), $this->repository->get_root_lesson_order( $copy_id ), 'The lesson order should be copied.' );
	}
}
