<?php

class Sensei_Class_Modules_Test extends WP_UnitTestCase {
	use Sensei_Test_Login_Helpers;

	/**
	 * Constructor function
	 */
	public function __construct() {
		parent::__construct();
	}


	/**
	 * setup function
	 * This function sets up the lessons, quizes and their questions. This function runs before
	 * every single test in this class
	 */
	public function setUp(): void {
		parent::setUp();

		$this->factory = new Sensei_Factory();
	}

	/**
	 * tearDown function
	 */
	public function tearDown(): void {
		parent::tearDown();
		$this->factory->tearDown();
	}

	/**
	 * Testing the quiz class to make sure it is loaded
	 */
	public function testClassInstance() {

		// test if the global sensei quiz class is loaded
		$this->assertTrue( isset( Sensei()->modules ), 'Sensei Modules class is not loaded' );

	}

	/**
	 * The module meta box of a lesson lists its course modules with the lesson module selected.
	 *
	 * @covers Sensei_Core_Modules::lesson_module_metabox
	 */
	public function testLessonModuleMetabox_WhenLessonCourseHadModules_OutputsLessonModuleSelected() {
		/* Arrange. */
		$course_lessons = $this->factory->get_course_with_lessons(
			array(
				'question_count' => 0,
				'module_count'   => 1,
			)
		);
		$module         = get_term( $course_lessons['modules'][0], 'module' );

		/* Act. */
		ob_start();
		Sensei()->modules->lesson_module_metabox( get_post( $course_lessons['lesson_ids'][0] ) );
		$actual = ob_get_clean();

		/* Assert. */
		self::assertMatchesRegularExpression( '/<option\b(?=[^>]*\bvalue=["\']' . $module->term_id . '["\'])(?=[^>]*\bselected\b)[^>]*>' . preg_quote( $module->name, '/' ) . '<\/option>/', $actual );
	}

	/**
	 * The module assigned to a lesson is returned by its term ID.
	 *
	 * @covers Sensei_Core_Modules::get_lesson_module_if_exists
	 */
	public function testGetLessonModuleIfExists_LessonHasModule_ReturnsItsTermId() {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		$lesson    = $this->factory->lesson->create_and_get();
		wp_set_object_terms( $lesson->ID, array( $module_id ), 'module' );

		/* Act. */
		$actual = Sensei()->modules->get_lesson_module_if_exists( $lesson );

		/* Assert. */
		$this->assertSame( $module_id, $actual );
	}

	/**
	 * A lesson without a module has no module term ID.
	 *
	 * @covers Sensei_Core_Modules::get_lesson_module_if_exists
	 */
	public function testGetLessonModuleIfExists_LessonHasNoModule_ReturnsZero() {
		/* Arrange. */
		$lesson = $this->factory->lesson->create_and_get();

		/* Act. */
		$actual = Sensei()->modules->get_lesson_module_if_exists( $lesson );

		/* Assert. */
		$this->assertSame( 0, $actual );
	}

	/**
	 * A module with a lesson is in use.
	 *
	 * @covers Sensei_Core_Modules::is_term_used
	 */
	public function testIsTermUsed_ModuleWithLessonGiven_ReturnsTrue() {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		Sensei()->course_lessons_repository->set_lesson_module( $this->factory->lesson->create(), $module_id );

		/* Act. */
		$actual = Sensei()->modules->is_term_used( $module_id );

		/* Assert. */
		self::assertTrue( $actual );
	}

	/**
	 * A module of a course is in use, although it has no lessons.
	 *
	 * @covers Sensei_Core_Modules::is_term_used
	 */
	public function testIsTermUsed_ModuleOfCourseGiven_ReturnsTrue() {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		wp_set_object_terms( $this->factory->course->create(), array( $module_id ), 'module' );

		/* Act. */
		$actual = Sensei()->modules->is_term_used( $module_id );

		/* Assert. */
		self::assertTrue( $actual );
	}

	/**
	 * A module without lessons or courses is not in use, although other modules have them.
	 *
	 * @covers Sensei_Core_Modules::is_term_used
	 */
	public function testIsTermUsed_ModuleWithoutLessonsOrCoursesGiven_ReturnsFalse() {
		/* Arrange. */
		$module_id       = $this->factory->module->create();
		$other_module_id = $this->factory->module->create();
		Sensei()->course_lessons_repository->set_lesson_module( $this->factory->lesson->create(), $other_module_id );
		wp_set_object_terms( $this->factory->course->create(), array( $other_module_id ), 'module' );

		/* Act. */
		$actual = Sensei()->modules->is_term_used( $module_id );

		/* Assert. */
		self::assertFalse( $actual );
	}

	/**
	 * Completing the only lesson of a module saves the full module progress of the student in the lesson course.
	 *
	 * @covers Sensei_Core_Modules::save_lesson_module_progress
	 */
	public function testSaveLessonModuleProgress_WhenLessonCourseHadModule_SavesModuleProgress() {
		/* Arrange. */
		$course_lessons = $this->factory->get_course_with_lessons(
			array(
				'question_count' => 0,
				'module_count'   => 1,
			)
		);
		// The same module in another course, with a lesson the student has not completed.
		$other_course = $this->factory->get_course_with_lessons( array( 'question_count' => 0 ) );
		Sensei()->course_lessons_repository->set_lesson_module( $other_course['lesson_ids'][0], $course_lessons['modules'][0] );
		// A lesson of the course outside the module, which the student has not completed either.
		Sensei()->course_lessons_repository->attach_lesson( $this->factory->lesson->create(), $course_lessons['course_id'] );

		$user_id  = $this->factory->user->create();
		$progress = Sensei()->lesson_progress_repository->create( $course_lessons['lesson_ids'][0], $user_id );
		$progress->complete();
		Sensei()->lesson_progress_repository->save( $progress );

		/* Act. */
		Sensei()->modules->save_lesson_module_progress( $user_id, $course_lessons['lesson_ids'][0] );

		/* Assert. */
		$module_progress_key = '_module_progress_' . $course_lessons['course_id'] . '_' . $course_lessons['modules'][0];
		self::assertSame( '100', get_user_meta( $user_id, $module_progress_key, true ) );
	}

	/**
	 * Ensure an Administrator-owned course with an Administrator-owned module is available to an Editor.
	 *
	 * @covers Sensei_Core_Modules::module_order_screen
	 */
	public function testModuleOrderScreen_EditorViewsAdminOwnedCourseWithAdminOwnedModule_DisplaysCourseInSelector() {
		/* Arrange. */
		$admin_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		$course_id = $this->factory->course->create( array( 'post_author' => $admin_id ) );
		$module    = wp_insert_term( 'Admin Module', 'module' );
		$module_id = $module['term_id'];

		wp_set_object_terms( $course_id, array( $module_id ), 'module' );
		update_term_meta( $module_id, 'module_author', $admin_id );
		wp_set_current_user( $editor_id );
		set_current_screen( 'admin_page_module-order' );
		wp_cache_set( $course_id, array(), 'module_relationships' );

		/* Act. */
		ob_start();
		Sensei()->modules->module_order_screen();
		$output = ob_get_clean();

		/* Assert. */
		self::assertStringContainsString( '<option value="' . $course_id . '"', $output );
	}

	/**
	 * Ensure the module order screen includes an Administrator-owned course's modules for an Editor.
	 *
	 * @covers Sensei_Core_Modules::module_order_screen
	 */
	public function testModuleOrderScreen_EditorViewsAdminOwnedCourseWithAdminOwnedModule_DisplaysModule() {
		/* Arrange. */
		$admin_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		$course_id = $this->factory->course->create( array( 'post_author' => $admin_id ) );
		$module    = wp_insert_term( 'Admin Module', 'module' );
		$module_id = $module['term_id'];

		wp_set_object_terms( $course_id, array( $module_id ), 'module' );
		update_term_meta( $module_id, 'module_author', $admin_id );
		wp_set_current_user( $editor_id );
		set_current_screen( 'admin_page_module-order' );
		$_GET['course_id'] = $course_id;

		/* Act. */
		ob_start();
		Sensei()->modules->module_order_screen();
		$output = ob_get_clean();
		unset( $_GET['course_id'] );

		/* Assert. */
		self::assertStringContainsString( 'Admin Module', $output );
	}

	/**
	 * Ensure an Editor can reorder an Administrator-owned course's modules.
	 *
	 * @covers Sensei_Core_Modules::save_course_module_order
	 */
	public function testSaveCourseModuleOrder_EditorReordersAdminOwnedCourseModules_SavesCompleteOrder() {
		/* Arrange. */
		$admin_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		$course_id = $this->factory->course->create( array( 'post_author' => $admin_id ) );
		$modules   = $this->factory->module->create_many( 2 );

		wp_set_object_terms( $course_id, $modules, 'module' );
		foreach ( $modules as $module_id ) {
			update_term_meta( $module_id, 'module_author', $admin_id );
		}
		update_post_meta( $course_id, '_module_order', array_map( 'strval', $modules ) );

		wp_set_current_user( $editor_id );
		set_current_screen( 'edit-course' );

		$expected = array_reverse( $modules );
		$method   = new ReflectionMethod( Sensei()->modules, 'save_course_module_order' );
		Sensei_Unit_Tests_Bootstrap::make_reflection_accessible( $method );

		/* Act. */
		$method->invoke( Sensei()->modules, implode( ',', $expected ), $course_id );

		/* Assert. */
		self::assertSame( array_map( 'strval', $expected ), get_post_meta( $course_id, '_module_order', true ) );
	}

	/**
	 * The module assigned to a lesson is returned as its term.
	 *
	 * @covers Sensei_Core_Modules::get_lesson_module
	 */
	public function testGetLessonModule_LessonHasModule_ReturnsTheModule() {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		$lesson_id = $this->factory->lesson->create();
		wp_set_object_terms( $lesson_id, array( $module_id ), 'module' );

		/* Act. */
		$actual = Sensei()->modules->get_lesson_module( $lesson_id );

		/* Assert. */
		$this->assertSame( $module_id, $actual->term_id );
	}

	/**
	 * A lesson without a module has no module.
	 *
	 * @covers Sensei_Core_Modules::get_lesson_module
	 */
	public function testGetLessonModule_LessonHasNoModule_ReturnsFalse() {
		/* Arrange. */
		$lesson_id = $this->factory->lesson->create();

		/* Act. */
		$actual = Sensei()->modules->get_lesson_module( $lesson_id );

		/* Assert. */
		$this->assertFalse( $actual );
	}

	/**
	 * The module of a lesson in a course with that module links to the module page for that course.
	 *
	 * @covers Sensei_Core_Modules::get_lesson_module
	 */
	public function testGetLessonModule_WhenLessonCourseHadModule_ReturnsModuleUrlWithCourse() {
		/* Arrange. */
		$course_lessons = $this->factory->get_course_with_lessons(
			array(
				'question_count' => 0,
				'module_count'   => 1,
			)
		);

		/* Act. */
		$actual = Sensei()->modules->get_lesson_module( $course_lessons['lesson_ids'][0] );

		/* Assert. */
		self::assertStringEndsWith( 'course_id=' . $course_lessons['course_id'], $actual->url );
	}

	/**
	 * The lessons query of a module is flagged as a query of that module, as with a `tax_query` argument.
	 *
	 * @covers Sensei_Core_Modules::get_lessons_query
	 */
	public function testGetLessonsQuery_ModuleGiven_FlagsTheQueryAsAModuleTaxonomyQuery() {
		/* Arrange. */
		$module_id = $this->factory->module->create();
		$course_id = $this->factory->course->create();

		/* Act. */
		$actual = Sensei()->modules->get_lessons_query( $course_id, $module_id );

		/* Assert. */
		self::assertTrue( $actual->is_tax( 'module', $module_id ) );
	}

	/**
	 * The lessons of a module are only those of the given course, ordered by their module position.
	 *
	 * @covers Sensei_Core_Modules::get_lessons_query
	 */
	public function testGetLessonsQuery_ModulePositionsStored_ReturnsTheCourseLessonsInModuleOrder() {
		/* Arrange. */
		$module_id           = $this->factory->module->create();
		$course_id           = $this->factory->course->create();
		$older_lesson        = $this->factory->lesson->create(
			array(
				'post_date'  => '2020-01-01 00:00:00',
				'meta_input' => array(
					'_lesson_course'              => $course_id,
					'_order_module_' . $module_id => 2,
				),
			)
		);
		$recent_lesson       = $this->factory->lesson->create(
			array(
				'post_date'  => '2020-01-02 00:00:00',
				'meta_input' => array(
					'_lesson_course'              => $course_id,
					'_order_module_' . $module_id => 1,
				),
			)
		);
		$other_course_lesson = $this->factory->lesson->create(
			array(
				'meta_input' => array(
					'_lesson_course'              => $this->factory->course->create(),
					'_order_module_' . $module_id => 0,
				),
			)
		);
		wp_set_object_terms( $older_lesson, array( $module_id ), 'module' );
		wp_set_object_terms( $recent_lesson, array( $module_id ), 'module' );
		wp_set_object_terms( $other_course_lesson, array( $module_id ), 'module' );

		/* Act. */
		$actual = Sensei()->modules->get_lessons_query( $course_id, $module_id );

		/* Assert. */
		$this->assertSame( array( $recent_lesson, $older_lesson ), wp_list_pluck( $actual->posts, 'ID' ) );
	}

	/**
	 * The module archive filtered by course lists the lessons of that course only, in module order, although the module is shared.
	 *
	 * @covers Sensei_Core_Modules::module_archive_filter
	 */
	public function testModuleArchiveFilter_CourseIdRequested_ListsTheCourseLessonsInModuleOrder() {
		/* Arrange. */
		$course_lessons = $this->factory->get_course_with_lessons(
			array(
				'lesson_count'   => 2,
				'question_count' => 0,
				'module_count'   => 1,
			)
		);
		$other_course   = $this->factory->get_course_with_lessons( array( 'question_count' => 0 ) );
		$module_id      = $course_lessons['modules'][0];
		Sensei()->course_lessons_repository->set_lesson_module( $other_course['lesson_ids'][0], $module_id );
		Sensei()->course_lessons_repository->set_lesson_module_order( $other_course['lesson_ids'][0], $module_id, 0 );
		Sensei()->course_lessons_repository->set_lesson_module_order( $course_lessons['lesson_ids'][0], $module_id, 2 );
		Sensei()->course_lessons_repository->set_lesson_module_order( $course_lessons['lesson_ids'][1], $module_id, 1 );

		/* Act. */
		$this->go_to( add_query_arg( 'course_id', $course_lessons['course_id'], get_term_link( $module_id, 'module' ) ) );

		/* Assert. */
		self::assertSame( array( $course_lessons['lesson_ids'][1], $course_lessons['lesson_ids'][0] ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	/**
	 * The breadcrumb of a lesson in a module ends with the module.
	 *
	 * @covers Sensei_Core_Modules::module_breadcrumb_link
	 */
	public function testModuleBreadcrumbLink_LessonHadModule_AppendsTheModule() {
		/* Arrange. */
		$course_lessons = $this->factory->get_course_with_lessons(
			array(
				'question_count' => 0,
				'module_count'   => 1,
			)
		);
		$module         = get_term( $course_lessons['modules'][0], 'module' );
		$this->go_to( get_permalink( $course_lessons['lesson_ids'][0] ) );
		$GLOBALS['post'] = get_post( $course_lessons['lesson_ids'][0] );

		/* Act. */
		$actual = Sensei()->modules->module_breadcrumb_link( 'Course', '&gt;' );

		/* Assert. */
		self::assertSame( 'Course &gt; ' . $module->name, wp_strip_all_tags( $actual ) );
	}

	/**
	 * @covers Sensei_Core_Modules::do_link_to_module
	 */
	public function testDoLinkToModuleEmptyDescription() {
		$course_id   = $this->factory->get_course_with_modules();
		$modules     = wp_get_post_terms( $course_id, 'module' );
		$test_module = $modules[0];

		wp_update_term( $test_module->term_id, $test_module->taxonomy, array( 'description' => '' ) );
		$test_module = get_term( $test_module->term_id, 'module' );

		// Module doesn't have description.
		$this->assertFalse( Sensei()->modules->do_link_to_module( $test_module ) );
	}

	/**
	 * @covers Sensei_Core_Modules::do_link_to_module
	 */
	public function testDoLinkToModuleWithDescription() {
		$course_id   = $this->factory->get_course_with_modules();
		$modules     = wp_get_post_terms( $course_id, 'module' );
		$test_module = $modules[0];

		// Module now has description.
		$this->assertTrue( Sensei()->modules->do_link_to_module( $test_module ) );
	}


	/**
	 * @covers Sensei_Core_Modules::do_link_to_module
	 */
	public function testDoLinkToModuleCurrentTax() {
		global $wp_query;

		$course_id   = $this->factory->get_course_with_modules();
		$modules     = wp_get_post_terms( $course_id, 'module' );
		$test_module = $modules[0];

		wp_update_term( $test_module->term_id, $test_module->taxonomy, array( 'description' => 'A test description' ) );
		$wp_query->is_tax         = true;
		$wp_query->queried_object = $test_module;

		$test_module = get_term( $test_module->term_id, 'module' );

		$this->assertTrue( Sensei()->modules->do_link_to_module( $test_module, true ) );
		$this->assertFalse( Sensei()->modules->do_link_to_module( $test_module, false ) );
	}

	public function testGetTermAuthor_WhenNoAuthorAndSiteAdminEmailDoesNotMatchAnyUser_AddsTheFirstAdminUserInFallback() {
		/* Arrange */
		wp_insert_term( 'Get Started', 'module' );

		$term = wp_insert_term(
			'A test term',
			'module',
			array(
				'description' => 'A yummy apple.',
				'slug'        => 'a-test-term',
			)
		);
		update_site_option( 'admin_email', 'non-existant-user-mail@abc.com' );

		$admins       = get_super_admins();
		$admin        = get_user_by( 'login', $admins[0] );
		$test_user_id = $this->factory->user->create(
			[
				'display_name' => 'Test User',
				'user_email'   => 'test@a.com',
			]
		);

		/* Act */
		$term_author_admin = Sensei_Core_Modules::get_term_author( 'a-test-term' );
		update_term_meta( $term['term_id'], 'module_author', $test_user_id );
		$term_author_teacher = Sensei_Core_Modules::get_term_author( 'a-test-term' );

		/* Assert */
		$this->assertTrue( $admin->ID === $term_author_admin->ID, 'The function should return the first admin user in fallback.' );
		$this->assertFalse( 'non-existant-user-mail@abc.com' === $admin->user_email );
		$this->assertTrue( $test_user_id === $term_author_teacher->ID, 'The function should return the teacher user if exists using term meta.' );
	}

	public function testGetTermAuthor_WhenAuthorDoesNotExists_ReturnsFirstAdminUserAsFallback() {
		/* Arrange */
		wp_insert_term( 'Get Started', 'module' );

		$term = wp_insert_term(
			'A test term',
			'module',
			array(
				'description' => 'A yummy apple.',
				'slug'        => 'a-test-term',
			)
		);

		$admin                = get_user_by( 'email', get_bloginfo( 'admin_email' ) );
		$not_existing_user_id = 2000;

		update_term_meta( $term['term_id'], 'module_author', $not_existing_user_id );

		/* Act */
		$term_author_admin = Sensei_Core_Modules::get_term_author( 'a-test-term' );

		/* Assert */
		$this->assertSame( $admin->ID, $term_author_admin->ID );
	}

	/**
	 * Ensure the course modules column "more" link is shown
	 * only if the course has more than 3 modules.
	 *
	 * @covers Sensei_Core_Modules::course_column_content
	 * @covers Sensei_Core_Modules::output_course_modules_column
	 */
	public function testCourseModulesColumnShouldShowMoreLinkIfMoreThan3Modules() {
		$course_id = $this->factory->course->create();
		$modules   = [
			$this->factory->module->create_and_get(),
			$this->factory->module->create_and_get(),
			$this->factory->module->create_and_get(),
			$this->factory->module->create_and_get(),
		];

		wp_set_object_terms( $course_id, wp_list_pluck( $modules, 'term_id' ), Sensei()->modules->taxonomy );

		ob_start();
		Sensei()->modules->course_column_content( 'modules', $course_id );
		$column_output = ob_get_clean();

		foreach ( $modules as $module ) {
			$this->assertStringContainsString( $module->name, $column_output, 'The module link should be present.' );
		}

		$this->assertStringContainsString( '+1 more', $column_output, 'The "+1 more" link should be present.' );
	}

	/**
	 * Ensure the course modules column "more" link is not shown
	 * if the course has less than 4 modules.
	 *
	 * @covers Sensei_Core_Modules::course_column_content
	 * @covers Sensei_Core_Modules::output_course_modules_column
	 */
	public function testCourseModulesColumnShouldNotShowMoreLinkIfLessThan4Modules() {
		$course_id = $this->factory->course->create();
		$modules   = [
			$this->factory->module->create_and_get(),
			$this->factory->module->create_and_get(),
			$this->factory->module->create_and_get(),
		];

		wp_set_object_terms( $course_id, wp_list_pluck( $modules, 'term_id' ), Sensei()->modules->taxonomy );

		ob_start();
		Sensei()->modules->course_column_content( 'modules', $course_id );
		$column_output = ob_get_clean();

		foreach ( $modules as $module ) {
			$this->assertStringContainsString( $module->name, $column_output, 'The module link should be present.' );
		}

		$this->assertStringNotContainsString( 'more', $column_output, 'The "more" link shouldn\'t be present.' );
	}

	/**
	 * The Module column of the lessons list links to the lesson's module.
	 *
	 * @covers Sensei_Core_Modules::add_lesson_column_content
	 */
	public function testAddLessonColumnContent_LessonHadModule_PrintsTheModuleLink() {
		/* Arrange. */
		$course_lessons = $this->factory->get_course_with_lessons(
			array(
				'question_count' => 0,
				'module_count'   => 1,
			)
		);
		$module         = get_term( $course_lessons['modules'][0], 'module' );

		/* Act. */
		ob_start();
		Sensei()->modules->add_lesson_column_content( 'modules', $course_lessons['lesson_ids'][0] );
		$actual = ob_get_clean();

		/* Assert. */
		self::assertMatchesRegularExpression( '/^<a\b[^>]*>' . preg_quote( $module->name, '/' ) . '<\/a>$/', $actual );
	}

	/**
	 * The Module column of the course report links to the lesson's module.
	 *
	 * @covers Sensei_Core_Modules::analysis_course_column_data
	 */
	public function testAnalysisCourseColumnData_LessonHadModule_ReturnsTheModuleLink() {
		/* Arrange. */
		$course_lessons    = $this->factory->get_course_with_lessons(
			array(
				'question_count' => 0,
				'module_count'   => 1,
			)
		);
		$module            = get_term( $course_lessons['modules'][0], 'module' );
		$_GET['course_id'] = $course_lessons['course_id'];

		/* Act. */
		$actual = Sensei()->modules->analysis_course_column_data( array(), get_post( $course_lessons['lesson_ids'][0] ) );
		unset( $_GET['course_id'] );

		/* Assert. */
		self::assertMatchesRegularExpression( '/^<a\b[^>]*tag_ID=' . $module->term_id . '\b[^>]*>' . preg_quote( $module->name, '/' ) . '<\/a>$/', $actual['lesson_module'] );
	}

	/**
	 * Ensure the courses column lists all courses a module is assigned to.
	 *
	 * @covers Sensei_Core_Modules::taxonomy_column_content
	 */
	public function testTaxonomyColumnContent_CoursesColumnGiven_ReturnsLinkedCourseNames() {
		$this->login_as_admin();

		$module_id = $this->factory->module->create();
		$course_1  = $this->factory->course->create_and_get();
		$course_2  = $this->factory->course->create_and_get();

		wp_set_object_terms( $course_1->ID, $module_id, Sensei()->modules->taxonomy );
		wp_set_object_terms( $course_2->ID, $module_id, Sensei()->modules->taxonomy );

		$column_output = Sensei()->modules->taxonomy_column_content( '', 'courses', $module_id );

		foreach ( array( $course_1, $course_2 ) as $course ) {
			$this->assertStringContainsString( $course->post_title, $column_output, 'The course link should be present.' );
		}
	}

	/**
	 * Ensure the courses column is empty when a module has no assigned courses.
	 *
	 * @covers Sensei_Core_Modules::taxonomy_column_content
	 */
	public function testTaxonomyColumnContent_CoursesColumnGivenModuleWithNoCourses_ReturnsEmptyString() {
		$module_id = $this->factory->module->create();

		$column_output = Sensei()->modules->taxonomy_column_content( '', 'courses', $module_id );

		$this->assertSame( '', $column_output, 'A module with no assigned courses should render an empty column.' );
	}

	public function testModuleTeacherMeta_WhenAddedToACourse_TeacherIdGetsAddedToMeta() {
		/* Arrange */
		$this->login_as_teacher();

		$course = $this->factory->get_course_with_lessons(
			[
				'module_count'   => 0,
				'lesson_count'   => 1,
				'question_count' => 0,
			]
		);

		$module = wp_insert_term(
			'Get Started',
			'module',
			array(
				'description' => 'A yummy apple.',
				'slug'        => 'get-started',
			)
		);

		/* Act */
		wp_set_object_terms( $course['course_id'], [ $module['term_id'] ], 'module' );

		/* Assert */
		$this->assertSame( absint( get_term_meta( $module['term_id'], 'module_author', true ) ), wp_get_current_user()->ID );
	}

	public function testModuleTeacherMeta_WhenRemovedFromACourse_TeacherIdGetsRemovedFromMeta() {
		/* Arrange */
		$this->login_as_teacher();

		$course = $this->factory->get_course_with_lessons(
			[
				'module_count'   => 0,
				'lesson_count'   => 1,
				'question_count' => 0,
			]
		);

		$module = wp_insert_term(
			'Get Started',
			'module',
			array(
				'description' => 'A yummy apple.',
				'slug'        => 'get-started',
			)
		);

		wp_set_object_terms( $course['course_id'], [ $module['term_id'] ], 'module' );

		/* Act */
		wp_remove_object_terms( $course['course_id'], $module['term_id'], 'module' );

		/* Assert */
		$this->assertSame( '', get_term_meta( $module['term_id'], 'module_author', true ) );
	}

	public function testModuleTeacherMeta_WhenCourseTeacherChanged_TeacherIdMetaChangesAccordingly() {
		/* Arrange */
		$this->login_as_teacher();

		$course = $this->factory->get_course_with_lessons(
			[
				'module_count'   => 0,
				'lesson_count'   => 1,
				'question_count' => 0,
			]
		);

		$module = wp_insert_term(
			'Get Started',
			'module',
			array(
				'description' => 'A yummy apple.',
				'slug'        => 'get-started',
			)
		);

		wp_set_object_terms( $course['course_id'], [ $module['term_id'] ], 'module' );

		$this->login_as_teacher_b();

		/* Act */
		$args = [
			'ID'          => $course['course_id'],
			'post_author' => wp_get_current_user()->ID,
		];
		wp_update_post( $args );

		/* Assert */
		$this->assertSame( absint( get_term_meta( $module['term_id'], 'module_author', true ) ), wp_get_current_user()->ID, 'Module teacher ID meta not set to the updated Author ID' );
	}

	public function testFilterModuleTerms_WhenViewedByTeacher_ExcludesOtherUsersModules() {
		/* Arrange */
		set_current_screen( 'edit-module' );

		$teacher_a  = $this->get_user_by_role( 'teacher' );
		$admin_id   = $this->get_user_by_role( 'administrator' );
		$own_module = wp_insert_term( 'Teacher A Module', 'module', array( 'slug' => 'teacher-a-module' ) );
		update_term_meta( $own_module['term_id'], 'module_author', $teacher_a );
		$admin_module = wp_insert_term( 'Admin Module', 'module', array( 'slug' => 'admin-module' ) );
		update_term_meta( $admin_module['term_id'], 'module_author', $admin_id );

		$this->login_as( $teacher_a );

		/* Act */
		$names = wp_list_pluck(
			get_terms(
				array(
					'taxonomy'   => 'module',
					'hide_empty' => false,
				)
			),
			'name'
		);

		/* Assert */
		self::assertContains( 'Teacher A Module', $names, 'The teacher should see their own module.' );
		self::assertNotContains( 'Admin Module', $names, 'The teacher should not see another user\'s module in the admin list.' );

		set_current_screen( 'front' );
	}

	public function testRestrictModuleTermManagement_WhenTeacherDoesNotOwnModule_DeniesEditAndDelete() {
		/* Arrange */
		$teacher_a = $this->get_user_by_role( 'teacher' );
		$module    = wp_insert_term( 'Owned by A', 'module', array( 'slug' => 'owned-by-a' ) );
		update_term_meta( $module['term_id'], 'module_author', $teacher_a );

		$this->login_as_teacher_b();

		/* Act & Assert */
		self::assertFalse(
			current_user_can( 'edit_term', $module['term_id'] ),
			'A teacher should not be able to edit a module owned by another user.'
		);
		self::assertFalse(
			current_user_can( 'delete_term', $module['term_id'] ),
			'A teacher should not be able to delete a module owned by another user.'
		);
	}

	public function testRestrictModuleTermManagement_WhenTeacherOwnsModule_AllowsEditAndDelete() {
		/* Arrange */
		$teacher_a = $this->get_user_by_role( 'teacher' );
		$module    = wp_insert_term( 'Owned by A', 'module', array( 'slug' => 'owned-by-a' ) );
		update_term_meta( $module['term_id'], 'module_author', $teacher_a );

		$this->login_as_teacher();

		/* Act & Assert */
		self::assertTrue(
			current_user_can( 'edit_term', $module['term_id'] ),
			'A teacher should be able to edit a module they own.'
		);
		self::assertTrue(
			current_user_can( 'delete_term', $module['term_id'] ),
			'A teacher should be able to delete a module they own.'
		);
	}

	public function testRestrictModuleTermManagement_WhenAdminDoesNotOwnModule_AllowsEditAndDelete() {
		/* Arrange */
		$teacher_a = $this->get_user_by_role( 'teacher' );
		$module    = wp_insert_term( 'Owned by A', 'module', array( 'slug' => 'owned-by-a' ) );
		update_term_meta( $module['term_id'], 'module_author', $teacher_a );

		$this->login_as_admin();

		/* Act & Assert */
		self::assertTrue(
			current_user_can( 'edit_term', $module['term_id'] ),
			'An administrator should be able to edit any module.'
		);
		self::assertTrue(
			current_user_can( 'delete_term', $module['term_id'] ),
			'An administrator should be able to delete any module.'
		);
	}

	public function testRestrictModuleTermManagement_WhenEditorDoesNotOwnModule_AllowsEditAndDelete() {
		/* Arrange */
		$teacher_a = $this->get_user_by_role( 'teacher' );
		$module    = wp_insert_term( 'Owned by A', 'module', array( 'slug' => 'owned-by-a' ) );
		update_term_meta( $module['term_id'], 'module_author', $teacher_a );

		$this->login_as_editor();

		/* Act & Assert */
		self::assertTrue(
			current_user_can( 'edit_term', $module['term_id'] ),
			'An editor should be able to edit any module.'
		);
		self::assertTrue(
			current_user_can( 'delete_term', $module['term_id'] ),
			'An editor should be able to delete any module.'
		);
	}

	public function testSaveModuleCourse_WhenTeacherAssignsModuleToCourseTheyCannotEdit_DoesNotAttach() {
		/* Arrange */
		$admin_id     = $this->get_user_by_role( 'administrator' );
		$admin_course = $this->factory->course->create( array( 'post_author' => $admin_id ) );

		$this->login_as_teacher();
		$module = wp_insert_term( 'Teacher Module', 'module', array( 'slug' => 'teacher-module' ) );

		/* Act */
		$_POST['module_courses'] = array( $admin_course );
		Sensei()->modules->save_module_course( $module['term_id'] );
		unset( $_POST['module_courses'] );

		/* Assert */
		$module_terms = wp_get_object_terms( $admin_course, 'module', array( 'fields' => 'ids' ) );
		self::assertNotContains(
			$module['term_id'],
			$module_terms,
			'A teacher should not be able to attach a module to a course they cannot edit.'
		);
	}

	public function testSaveModuleCourse_WhenTeacherRemovesModuleFromCourseTheyCannotEdit_DoesNotDetach() {
		/* Arrange */
		$admin_id     = $this->get_user_by_role( 'administrator' );
		$admin_course = $this->factory->course->create( array( 'post_author' => $admin_id ) );

		$module = wp_insert_term( 'Teacher Module', 'module', array( 'slug' => 'teacher-module' ) );

		$this->login_as_admin();
		wp_set_object_terms( $admin_course, array( $module['term_id'] ), 'module' );

		/* Act */
		$this->login_as_teacher();
		$_POST['module_courses'] = array();
		Sensei()->modules->save_module_course( $module['term_id'] );
		unset( $_POST['module_courses'] );

		/* Assert */
		$module_terms = wp_get_object_terms( $admin_course, 'module', array( 'fields' => 'ids' ) );
		self::assertContains(
			$module['term_id'],
			$module_terms,
			'A teacher should not be able to detach a module from a course they cannot edit.'
		);
	}

	public function testSaveModuleCourse_WhenTeacherAssignsModuleToCourseTheyOwn_Attaches() {
		/* Arrange */
		$this->login_as_teacher();
		$own_course = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );
		$module     = wp_insert_term( 'Teacher Module', 'module', array( 'slug' => 'teacher-module' ) );

		/* Act */
		$_POST['module_courses'] = array( $own_course );
		Sensei()->modules->save_module_course( $module['term_id'] );
		unset( $_POST['module_courses'] );

		/* Assert */
		$module_terms = wp_get_object_terms( $own_course, 'module', array( 'fields' => 'ids' ) );
		self::assertContains(
			$module['term_id'],
			$module_terms,
			'A teacher should be able to attach a module to a course they own.'
		);
	}

	public function testSaveModuleCourse_WhenTeacherRemovesModuleFromCourseTheyOwn_Detaches() {
		/* Arrange */
		$this->login_as_teacher();
		$own_course = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );
		$module     = wp_insert_term( 'Teacher Module', 'module', array( 'slug' => 'teacher-module' ) );
		wp_set_object_terms( $own_course, array( $module['term_id'] ), 'module' );

		/* Act */
		$_POST['module_courses'] = array();
		Sensei()->modules->save_module_course( $module['term_id'] );
		unset( $_POST['module_courses'] );

		/* Assert */
		$module_terms = wp_get_object_terms( $own_course, 'module', array( 'fields' => 'ids' ) );
		self::assertNotContains(
			$module['term_id'],
			$module_terms,
			'A teacher should be able to detach a module from a course they own.'
		);
	}

	public function testFilterModuleTerms_TeacherOwnedModuleHierarchyRebuilt_ReturnsTheFullChildrenMap() {
		/* Arrange: build the terms before entering the teacher/admin context, so the filter only runs in Act. */
		$teacher   = $this->get_user_by_role( 'teacher' );
		$teacher_b = $this->get_user_by_role( 'teacher', '_b' );

		$parent = wp_insert_term( 'Parent Module', 'module' );
		$child  = wp_insert_term( 'Child Module', 'module', array( 'parent' => $parent['term_id'] ) );
		$owned  = wp_insert_term( 'Owned Module', 'module' );
		update_term_meta( $parent['term_id'], 'module_author', $teacher_b );
		update_term_meta( $child['term_id'], 'module_author', $teacher_b );
		update_term_meta( $owned['term_id'], 'module_author', $teacher );

		$this->login_as_teacher();
		set_current_screen( 'edit-course' );
		delete_option( 'module_children' );

		/* Act */
		$hierarchy = _get_term_hierarchy( 'module' );

		/* Assert: the whole hierarchy, not only the teacher's terms — core caches this map site-wide. */
		self::assertSame( array( $parent['term_id'] => array( $child['term_id'] ) ), $hierarchy );
	}

	public function testModuleOrderScreen_CourseOfAnotherTeacherGiven_DiesWithInsufficientPermissions() {
		/* Arrange. */
		$course_id = $this->factory->course->create( array( 'post_author' => $this->get_user_by_role( 'teacher', '_b' ) ) );
		$this->login_as_teacher();
		set_current_screen( 'admin_page_module-order' );
		$_GET['course_id'] = $course_id;

		/* Act. */
		$exception = null;
		ob_start();
		try {
			Sensei()->modules->module_order_screen();
		} catch ( WPDieException $e ) {
			$exception = $e;
		} finally {
			ob_end_clean();
		}

		/* Assert. */
		$this->assertSame( 'Insufficient permissions', $exception ? $exception->getMessage() : null );
	}

	public function testModuleOrderScreen_OwnCourseGiven_RendersItsModules() {
		/* Arrange. */
		$teacher_id = $this->get_user_by_role( 'teacher' );
		$course_id  = $this->factory->course->create( array( 'post_author' => $teacher_id ) );
		$term       = wp_insert_term( 'Own module', 'module' );
		update_term_meta( $term['term_id'], 'module_author', $teacher_id );
		wp_set_object_terms( $course_id, array( $term['term_id'] ), 'module' );
		$this->login_as_teacher();
		set_current_screen( 'admin_page_module-order' );
		$_GET['course_id'] = $course_id;

		/* Act. */
		ob_start();
		Sensei()->modules->module_order_screen();
		$output = ob_get_clean();

		/* Assert. */
		$this->assertStringContainsString( 'Own module', $output );
	}

	public function testModuleBreadcrumbLink_WhenModuleIsLinked_EscapesTheModuleName() {
		/* Arrange. */
		global $wpdb;

		$lesson_id = $this->factory->lesson->create();
		$module    = wp_insert_term( 'Module', 'module', array( 'description' => 'Description' ) );
		wp_set_object_terms( $lesson_id, $module['term_id'], 'module' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bypasses the sanitization of term names on save.
		$wpdb->update( $wpdb->terms, array( 'name' => '<b>Module</b>' ), array( 'term_id' => $module['term_id'] ) );
		$this->go_to( get_permalink( $lesson_id ) );

		/* Act. */
		$html = Sensei()->modules->module_breadcrumb_link( '', '>' );

		/* Assert. */
		$this->assertStringContainsString( '&lt;b&gt;Module&lt;/b&gt;</a>', $html );
	}

	public function testModuleBreadcrumbLink_WhenModuleIsNotLinked_EscapesTheModuleName() {
		/* Arrange. */
		global $wpdb;

		$lesson_id = $this->factory->lesson->create();
		$module    = wp_insert_term( 'Module', 'module', array( 'description' => '' ) );
		wp_set_object_terms( $lesson_id, $module['term_id'], 'module' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bypasses the sanitization of term names on save.
		$wpdb->update( $wpdb->terms, array( 'name' => '<b>Module</b>' ), array( 'term_id' => $module['term_id'] ) );
		$this->go_to( get_permalink( $lesson_id ) );

		/* Act. */
		$html = Sensei()->modules->module_breadcrumb_link( '', '>' );

		/* Assert. */
		$this->assertSame( ' > &lt;b&gt;Module&lt;/b&gt;', $html );
	}
}
