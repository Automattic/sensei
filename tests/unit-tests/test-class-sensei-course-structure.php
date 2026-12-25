<?php

/**
 * Tests for Sensei_Course_Structure_Test class.
 *
 * @group course-structure
 */
class Sensei_Course_Structure_Test extends WP_UnitTestCase {
	use Sensei_Test_Login_Helpers;

	/**
	 * Set up the test.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! isset( Sensei()->admin ) ) {
			Sensei()->admin = new Sensei_Admin();
		}

		$this->factory = new Sensei_Factory();
		$this->resetInstances();
	}

	/**
	 * Test getting course structure when just lessons when one lesson is unpublished in view context.
	 */
	public function testGet_WithViewContextWhenStructureSavedWithLessonsOnly_ReturnSameStructureWithIdsAndTypes() {
		$course_id          = $this->factory->course->create();
		$course_lesson_args = [
			'meta_input' => [
				'_lesson_course' => $course_id,
			],
		];
		$lessons            = $this->factory->lesson->create_many( 3, $course_lesson_args );
		$lesson_unordered   = $this->factory->lesson->create( $course_lesson_args );

		$course_lesson_args_unpublished                = $course_lesson_args;
		$course_lesson_args_unpublished['post_status'] = 'draft';
		$this->factory->lesson->create( $course_lesson_args_unpublished );

		// Rogue lesson.
		$this->factory->lesson->create();

		$expected_structure = [];
		foreach ( [ $lessons[1], $lessons[0], $lessons[2] ] as $lesson_id ) {
			$expected_structure[] = [
				'type' => 'lesson',
				'id'   => $lesson_id,
			];
		}

		$this->saveStructure( $course_id, $expected_structure );

		$expected_structure[] = [
			'type' => 'lesson',
			'id'   => $lesson_unordered,
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$structure        = $course_structure->get( 'view' );

		$this->assertExpectedStructure( $expected_structure, $structure );
	}

	/**
	 * Test getting course structure when just lessons when one lesson is unpublished in edit context.
	 */
	public function testGet_WithEditContextWhenStructureSavedWithLessonsOnly_ReturnsSameStuctureWithIdsAndTypes() {
		$course_id          = $this->factory->course->create();
		$course_lesson_args = [
			'meta_input' => [
				'_lesson_course' => $course_id,
			],
		];
		$lessons            = $this->factory->lesson->create_many( 3, $course_lesson_args );
		$lesson_unordered   = $this->factory->lesson->create( $course_lesson_args );

		$course_lesson_args_unpublished                = $course_lesson_args;
		$course_lesson_args_unpublished['post_status'] = 'draft';
		$unpublished_lesson_id                         = $this->factory->lesson->create( $course_lesson_args_unpublished );

		// Rogue lesson.
		$this->factory->lesson->create();

		$expected_structure = [];
		foreach ( [ $lessons[1], $lessons[0], $lessons[2], $unpublished_lesson_id ] as $lesson_id ) {
			$expected_structure[] = [
				'type' => 'lesson',
				'id'   => $lesson_id,
			];
		}

		$this->saveStructure( $course_id, $expected_structure );

		$expected_structure[] = [
			'type' => 'lesson',
			'id'   => $lesson_unordered,
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$structure        = $course_structure->get( 'edit' );

		$this->assertExpectedStructure( $expected_structure, $structure );
	}

	/**
	 * Test getting course structure when just modules on the first level.
	 */
	public function testGet_WithViewContextWhenStructureSavedWithModulesOnly_ReturnsSameStructure() {
		$course_id = $this->factory->course->create();

		$lessons = $this->factory->lesson->create_many( 4 );
		$modules = $this->factory->module->create_many( 2 );

		$expected_structure = [
			[
				'type'    => 'module',
				'id'      => $modules[1],
				'lessons' => [
					[
						'type' => 'lesson',
						'id'   => $lessons[1],
					],
					[
						'type' => 'lesson',
						'id'   => $lessons[2],
					],
				],
			],
			[
				'type'    => 'module',
				'id'      => $modules[0],
				'lessons' => [
					[
						'type' => 'lesson',
						'id'   => $lessons[3],
					],
					[
						'type' => 'lesson',
						'id'   => $lessons[0],
					],
				],
			],
		];

		$this->saveStructure( $course_id, $expected_structure );

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$structure        = $course_structure->get( 'view' );

		$this->assertExpectedStructure( $expected_structure, $structure );
	}


	/**
	 * Test getting course structure when just modules with no lessons and one rogue lesson while in edit context.
	 */
	public function testGet_WithEditContextWhenStructureSavedWithModulesWithEmptyLessons_ReturnsSameStructure() {
		$this->login_as_admin();

		$course_id = $this->factory->course->create();

		$lessons = $this->factory->lesson->create_many( 1 );
		$modules = $this->factory->module->create_many( 2 );

		$expected_structure = [
			[
				'type'    => 'module',
				'id'      => $modules[1],
				'lessons' => [],
			],
			[
				'type'    => 'module',
				'id'      => $modules[0],
				'lessons' => [],
			],
			[
				'type' => 'lesson',
				'id'   => $lessons[0],
			],
		];

		$this->saveStructure( $course_id, $expected_structure );

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$structure        = $course_structure->get( 'edit' );

		$this->assertExpectedStructure( $expected_structure, $structure );
	}

	/**
	 * Test getting course structure when a module has no published lessons while in view context.
	 */
	public function testGetModulesWithEmptyLessonsView() {
		$course_id = $this->factory->course->create();

		$lessons            = $this->factory->lesson->create_many( 2 );
		$modules            = $this->factory->module->create_many( 2 );
		$unpublished_lesson = $this->factory->lesson->create( [ 'post_status' => 'draft' ] );

		$expected_structure = [
			[
				'type'    => 'module',
				'id'      => $modules[1],
				'lessons' => [
					[
						'type' => 'lesson',
						'id'   => $unpublished_lesson,
					],
				],
			],
			[
				'type'    => 'module',
				'id'      => $modules[0],
				'lessons' => [
					[
						'type' => 'lesson',
						'id'   => $lessons[1],
					],
				],
			],
			[
				'type' => 'lesson',
				'id'   => $lessons[0],
			],
		];

		$this->saveStructure( $course_id, $expected_structure );

		unset( $expected_structure[0] );

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$structure        = $course_structure->get( 'view' );

		$this->assertExpectedStructure( array_values( $expected_structure ), $structure );
	}

	/**
	 * Test getting course structure when there is a mix of modules and lessons on the first level.
	 */
	public function testGetModulesLessonsMix() {
		$this->login_as_admin();

		$course_id = $this->factory->course->create();

		$lessons = $this->factory->lesson->create_many( 5 );
		$modules = $this->factory->module->create_many( 2 );

		$expected_structure = [
			[
				'type'    => 'module',
				'id'      => $modules[1],
				'lessons' => [
					[
						'type' => 'lesson',
						'id'   => $lessons[1],
					],
					[
						'type' => 'lesson',
						'id'   => $lessons[2],
					],
				],
			],
			[
				'type'    => 'module',
				'id'      => $modules[0],
				'lessons' => [
					[
						'type' => 'lesson',
						'id'   => $lessons[0],
					],
				],
			],
			[
				'type' => 'lesson',
				'id'   => $lessons[4],
			],
			[
				'type' => 'lesson',
				'id'   => $lessons[3],
			],
		];

		$this->saveStructure( $course_id, $expected_structure );

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$structure        = $course_structure->get( 'view' );

		$this->assertExpectedStructure( $expected_structure, $structure );
	}

	/**
	 * Test getting course structure with preview lesson.
	 */
	public function testGetPreviewLesson() {
		$course_id = $this->factory->course->create();
		$lessons   = $this->factory->lesson->create_many( 2 );

		$expected_structure = [
			[
				'type'    => 'lesson',
				'id'      => $lessons[0],
				'preview' => false,
			],
			[
				'type'    => 'lesson',
				'id'      => $lessons[1],
				'preview' => true,
			],
		];

		$this->saveStructure( $course_id, $expected_structure );

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$structure        = $course_structure->get( 'view' );

		$this->assertExpectedStructure( $expected_structure, $structure );
	}

	/**
	 * Make sure new lessons are created when no ID is passed.
	 */
	public function testSaveNewLessons() {
		$this->login_as_teacher();

		$course_id = $this->factory->course->create();

		$new_structure = [
			[
				'type'  => 'lesson',
				'title' => 'New lesson',
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$structure = $course_structure->get( 'edit' );

		$this->assertEquals( 1, count( $structure ) );

		$first_item = $structure[0];
		$this->assertEquals( 'lesson', $first_item['type'], 'Course should have one lesson object' );
		$this->assertEquals( 'lesson', get_post_type( $first_item['id'] ), 'Created post should be a lesson' );
		$this->assertEquals( $new_structure[0]['title'], $first_item['title'], 'New title should match' );

		$quiz_id = Sensei()->lesson->lesson_quizzes( $first_item['id'] );
		$this->assertTrue( ! empty( $quiz_id ), 'A quiz should have been created for the lesson' );

		$quiz = get_post( $quiz_id );
		$this->assertEquals( $first_item['id'], $quiz->post_parent, 'Quiz post parent should be set to lesson' );
		$this->assertEquals( $first_item['title'], $quiz->post_title, 'Quiz post title should be set to be the same as the lesson' );
	}

	/**
	 * Tests to ensure lessons with empty titles are not created.
	 */
	public function testSaveInvalidLessonFail() {
		$this->login_as_teacher();

		$course_id = $this->factory->course->create();

		$new_structure = [
			[
				'type'  => 'lesson',
				'title' => '  ',
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$save_result = $course_structure->save( $new_structure );
		$this->assertWPError( $save_result );

		$this->assertEquals( 'sensei_course_structure_lessons_missing_title', $save_result->get_error_code() );

		$structure = $course_structure->get( 'edit' );
		$this->assertEquals( 0, count( $structure ) );
	}

	/**
	 * Tests to ensure modules with empty titles are not created.
	 */
	public function testSaveInvalidModuleFail() {
		$this->login_as_teacher();

		$course_id = $this->factory->course->create();

		$new_structure = [
			[
				'type'    => 'module',
				'title'   => '  ',
				'lessons' => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$save_result = $course_structure->save( $new_structure );
		$this->assertWPError( $save_result );

		$this->assertEquals( 'sensei_course_structure_modules_missing_title', $save_result->get_error_code() );

		$structure = $course_structure->get( 'edit' );
		$this->assertEquals( 0, count( $structure ) );
	}

	/**
	 * Tests to ensure invalid entries fail.
	 */
	public function testSaveInvalidItemFail() {
		$this->login_as_teacher();

		$course_id = $this->factory->course->create();

		$new_structure = [
			[
				'type'    => 'course',
				'title'   => 'Magical Course',
				'lessons' => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$save_result = $course_structure->save( $new_structure );
		$this->assertWPError( $save_result );

		$this->assertEquals( 'sensei_course_structure_invalid_item_type', $save_result->get_error_code() );

		$structure = $course_structure->get( 'edit' );
		$this->assertEquals( 0, count( $structure ) );
	}

	/**
	 * Tests to ensure items without types fail save.
	 */
	public function testSaveMissingItemTypeFail() {
		$this->login_as_teacher();

		$course_id = $this->factory->course->create();

		$new_structure = [
			[
				'title'   => 'Magical Course',
				'lessons' => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$save_result = $course_structure->save( $new_structure );
		$this->assertWPError( $save_result );

		$this->assertEquals( 'sensei_course_structure_invalid_item_type', $save_result->get_error_code() );

		$structure = $course_structure->get( 'edit' );
		$this->assertEquals( 0, count( $structure ) );
	}

	/**
	 * Make sure new modules (login as teacher) are created and existing lessons are recycled.
	 */
	public function testSaveNewModulesExistingLessons() {
		$this->login_as_teacher();

		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many( 3 );

		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'New Module A',
				'lessons' => [
					[
						'type'  => 'lesson',
						'id'    => $lesson_ids[2],
						'title' => get_the_title( $lesson_ids[2] ),
					],
					[
						'type'  => 'lesson',
						'id'    => $lesson_ids[0],
						'title' => get_the_title( $lesson_ids[0] ),
					],
				],
			],
			[
				'type'    => 'module',
				'title'   => 'New Module B',
				'lessons' => [
					[
						'type'  => 'lesson',
						'id'    => $lesson_ids[1],
						'title' => get_the_title( $lesson_ids[1] ),
					],
				],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$structure = $course_structure->get( 'edit' );

		$this->assertEquals( 2, count( $structure ) );

		$this->assertEquals( 'module', $structure[0]['type'], 'Course should have two module items' );
		$module = get_term( $structure[0]['id'], 'module' );
		$this->assertEquals( get_current_user_id() . '-' . sanitize_title( $new_structure[0]['title'] ), $module->slug, 'Slug should be prefixed with teacher ID' );
		$this->assertEquals( $new_structure[0]['title'], $module->name );
		$this->assertExpectedStructure( $new_structure[0]['lessons'], $structure[0]['lessons'] );

		$this->assertEquals( 'module', $structure[1]['type'], 'Course should have another module item' );
		$module = get_term( $structure[1]['id'], 'module' );
		$this->assertEquals( get_current_user_id() . '-' . sanitize_title( $new_structure[1]['title'] ), $module->slug, 'Slug should be prefixed with teacher ID' );
		$this->assertEquals( $new_structure[1]['title'], $module->name );
		$this->assertExpectedStructure( $new_structure[1]['lessons'], $structure[1]['lessons'] );
	}

	/**
	 * Make sure new modules (logged in as admin) with no lessons are saved.
	 */
	public function testSaveNewModulesNoLessons() {
		$this->login_as_admin();

		$course_id = $this->factory->course->create();

		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'New Module A',
				'lessons' => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$structure = $course_structure->get( 'edit' );

		$this->assertEquals( 1, count( $structure ) );

		$this->assertEquals( 'module', $structure[0]['type'], 'Course should have one module item' );
		$module = get_term( $structure[0]['id'], 'module' );
		$this->assertEquals( sanitize_title( $new_structure[0]['title'] ), $module->slug, 'Slug should NOT be prefixed with teacher ID when logged in as an admin' );
		$this->assertEquals( $new_structure[0]['title'], $module->name );
		$this->assertEmpty( $structure[0]['lessons'], 'No lessons were added' );
	}

	/**
	 * Make sure module details are updated properly.
	 */
	public function testSaveUpdateModuleDetails() {
		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'        => 'module',
				'title'       => 'New Module A',
				'description' => 'Very nice module',
				'lessons'     => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$modified_structure                   = $course_structure->get( 'edit' );
		$modified_structure[0]['description'] = 'Now improved!';

		$this->assertTrue( $course_structure->save( $modified_structure ) );

		$structure = $course_structure->get( 'edit' );
		$this->assertExpectedStructure( $modified_structure, $structure );
	}

	/**
	 * Make sure new term is created when changing the module title.
	 */
	public function testSaveUpdateModuleName() {
		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'        => 'module',
				'title'       => 'New Module A',
				'description' => 'Very nice module',
				'lessons'     => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$modified_structure             = $course_structure->get( 'edit' );
		$modified_structure[0]['title'] = 'Update Module Name';

		$this->assertTrue( $course_structure->save( $modified_structure ) );

		$structure = $course_structure->get( 'edit' );
		$this->assertNotEquals( $modified_structure[0]['id'], $structure[0]['id'] );
	}

	/**
	 * Make sure lesson titles are updated properly.
	 */
	public function testSaveUpdateLessonTitle() {
		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'  => 'lesson',
				'title' => 'New Lesson',
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$modified_structure             = $course_structure->get( 'edit' );
		$modified_structure[0]['title'] = 'Improved Lesson Title';

		$this->assertTrue( $course_structure->save( $modified_structure ) );

		$structure = $course_structure->get( 'edit' );
		$this->assertExpectedStructure( $modified_structure, $structure );
	}

	/**
	 * Make sure lessons coming from a previous course get moved over and removed from old course.
	 */
	public function testSaveMoveLessonToNewCourse() {
		$this->login_as_admin();

		$course_id_a   = $this->factory->course->create();
		$course_id_b   = $this->factory->course->create();
		$new_structure = [
			[
				'type'  => 'lesson',
				'title' => 'New Lesson',
			],
		];

		$course_structure_a = Sensei_Course_Structure::instance( $course_id_a );
		$course_structure_b = Sensei_Course_Structure::instance( $course_id_b );

		$save_result = $course_structure_a->save( $new_structure );
		$this->assertTrue( $save_result );

		$structure = $course_structure_a->get( 'edit' );

		// Give course A's structure to course B.
		$this->assertTrue( $course_structure_b->save( $structure ) );

		$this->assertExpectedStructure( $structure, $course_structure_b->get( 'edit' ) );
		$this->assertEquals( [], $course_structure_a->get( 'edit' ) );
	}

	/**
	 * Make sure we can properly reorder lessons.
	 */
	public function testSaveReorderLessons() {
		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'  => 'lesson',
				'title' => 'Lesson A',
			],
			[
				'type'  => 'lesson',
				'title' => 'Lesson B',
			],
			[
				'type'  => 'lesson',
				'title' => 'Lesson C',
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$structure = $course_structure->get( 'edit' );
		$this->assertEquals( $new_structure[0]['title'], $structure[0]['title'] );
		$this->assertEquals( $new_structure[1]['title'], $structure[1]['title'] );
		$this->assertEquals( $new_structure[2]['title'], $structure[2]['title'] );

		$updated_structure = [
			$structure[1],
			$structure[0],
			$structure[2],
		];

		$this->assertTrue( $course_structure->save( $updated_structure ) );
		$this->assertExpectedStructure( $updated_structure, $course_structure->get( 'edit' ) );
	}

	/**
	 * Test to make sure saving a duplicated module fails.
	 */
	public function testSaveDuplicatedModule() {
		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'id'      => 10,
				'type'    => 'module',
				'title'   => 'A',
				'lessons' => [],
			],
			[
				'id'      => 10,
				'type'    => 'module',
				'title'   => 'B',
				'lessons' => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$save_result      = $course_structure->save( $new_structure );

		$this->assertWPError( $save_result );
		$this->assertEquals( 'sensei_course_structure_duplicate_items', $save_result->get_error_code() );
	}

	/**
	 * Test to make sure saving a course with two identically named modules fails.
	 */
	public function testSaveIdenticalModules() {
		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'Introduction',
				'lessons' => [],
			],
			[
				'type'    => 'module',
				'title'   => 'Introduction',
				'lessons' => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$save_result      = $course_structure->save( $new_structure );

		$this->assertWPError( $save_result );
		$this->assertEquals( 'sensei_course_structure_duplicate_module_title', $save_result->get_error_code() );
	}


	/**
	 * Test to make sure saving a course with a module that already exists that we use the existing module.
	 */
	public function testSaveExistingModules() {
		$this->factory->term->create(
			[
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Introduction',
				'slug'     => 'introduction',
			]
		);

		$this->login_as_teacher();

		$module_id = $this->factory->term->create(
			[
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Introduction',
				'slug'     => get_current_user_id() . '-introduction',
			]
		);

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'Introduction',
				'lessons' => [],
			],
			[
				'type'    => 'module',
				'title'   => 'Mastery',
				'lessons' => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$structure = $course_structure->get( 'edit' );
		$this->assertEquals( $module_id, $structure[0]['id'] );
	}


	/**
	 * Test that admin creates a module with a different slug than the teacher module when using the same module name.
	 */
	public function testAdminTeacherSameModuleName() {
		$this->login_as_teacher();

		$teacher_module_id = $this->factory->term->create(
			[
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Introduction',
				'slug'     => get_current_user_id() . '-introduction',
			]
		);

		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'Introduction',
				'lessons' => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$structure = $course_structure->get( 'edit' );

		// Each one create its own module.
		$this->assertNotEquals( $teacher_module_id, $structure[0]['id'] );
	}

	/**
	 * Test to make sure existing modules owned by a different teacher aren't used when saving without a module ID.
	 */
	public function testSaveNotExistingNonUserModules() {
		$admin_module_id = $this->factory->term->create(
			[
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Introduction',
				'slug'     => 'introduction',
			]
		);

		$this->login_as_teacher();

		$module_id = $this->factory->term->create(
			[
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Introduction',
				'slug'     => get_current_user_id() . '-introduction',
			]
		);

		$this->login_as_teacher_b();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'Introduction',
				'lessons' => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$structure = $course_structure->get( 'edit' );
		$this->assertNotEquals( $module_id, $structure[0]['id'] );
		$this->assertNotEquals( $admin_module_id, $structure[0]['id'] );
	}

	/**
	 * A teacher must be able to save a course containing a module whose owner cannot
	 * be resolved, instead of being blocked with a false "belongs to another teacher"
	 * error.
	 */
	public function testSave_TeacherSavesModuleWithUnresolvableOwner_DoesNotReturnError() {
		$module_id = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Introduction',
				'slug'     => 'introduction',
			)
		);
		// Make the owner unresolvable: the meta points at a missing user and no admin
		// account can be found by email or super admin login.
		$previous_admin_email      = get_site_option( 'admin_email' );
		$previous_blog_admin_email = get_option( 'admin_email' );
		$previous_site_admins      = get_site_option( 'site_admins' );
		update_term_meta( $module_id, 'module_author', 999999 );
		update_site_option( 'admin_email', 'non-existent-user-mail@example.com' );
		update_option( 'admin_email', 'non-existent-user-mail@example.com' );
		update_site_option( 'site_admins', array( 'a-login-with-no-user' ) );

		try {
			$this->login_as_teacher();
			$course_id     = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );
			$new_structure = array(
				array(
					'type'      => 'module',
					'id'        => $module_id,
					'title'     => 'Introduction',
					'slug'      => 'introduction',
					'lastTitle' => 'Introduction',
					'teacherId' => 0,
					'lessons'   => array(),
				),
			);

			$save_result = Sensei_Course_Structure::instance( $course_id )->save( $new_structure );

			$this->assertNotWPError( $save_result );
		} finally {
			update_site_option( 'admin_email', $previous_admin_email );
			update_option( 'admin_email', $previous_blog_admin_email );
			update_site_option( 'site_admins', $previous_site_admins );
		}
	}

	/**
	 * A teacher must not be able to take over a module owned by another teacher by
	 * referencing it by id in their own course.
	 */
	public function testSave_TeacherReferencesModuleOwnedByAnotherTeacher_ReturnsError() {
		$this->login_as_teacher();
		$teacher_a_id = get_current_user_id();
		$module_id    = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'A Secret Module',
				'slug'     => 'a-secret-module',
			)
		);
		update_term_meta( $module_id, 'module_author', $teacher_a_id );

		$this->login_as_teacher_b();
		$course_id     = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );
		$new_structure = array(
			array(
				'type'      => 'module',
				'id'        => $module_id,
				'title'     => 'Hijacked',
				'slug'      => 'a-secret-module',
				'teacherId' => get_current_user_id(),
				'lessons'   => array(),
			),
		);

		$save_result = Sensei_Course_Structure::instance( $course_id )->save( $new_structure );

		$this->assertSame(
			'module_belongs_to_another_user',
			is_wp_error( $save_result ) ? $save_result->get_error_code() : null
		);
	}

	/**
	 * A teacher must not delete another teacher's unused module by referencing
	 * its term ID in their own course-structure save.
	 */
	public function testSave_ModuleIdOwnedByAnotherTeacherGiven_DoesNotDeleteThatModule() {
		$teacher_a_id     = $this->get_user_by_role( 'teacher' );
		$victim_module_id = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Victim Module',
				'slug'     => $teacher_a_id . '-victim-module',
			)
		);
		add_term_meta( $victim_module_id, 'module_author', $teacher_a_id, true );

		$this->login_as_teacher_b();
		$course_id     = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );
		$new_structure = array(
			array(
				'type'      => 'module',
				'id'        => $victim_module_id,
				'title'     => 'Fresh Module',
				'lastTitle' => 'Fresh Module',
				'slug'      => get_current_user_id() . '-fresh-module',
				'teacherId' => get_current_user_id(),
				'lessons'   => array(),
			),
		);

		$saved = Sensei_Course_Structure::instance( $course_id )->save( $new_structure );

		$this->assertTrue( $saved, 'The crafted structure should save successfully.' );
		$this->assertInstanceOf( WP_Term::class, get_term( $victim_module_id, 'module' ), "Teacher A's module should not be deleted." );
	}

	/**
	 * The cleanup of the module left behind by a teacher change must not delete a module
	 * the current user may not delete, even when the save itself succeeds.
	 *
	 * @covers Sensei_Course_Structure::save
	 */
	public function testSave_LastTitleNamingAnotherTeachersModuleGiven_DoesNotDeleteThatModule() {
		$this->login_as_teacher_b();
		$teacher_b_id = get_current_user_id();
		$this->login_as_teacher();
		$teacher_id = get_current_user_id();
		$course_id  = $this->factory->course->create( array( 'post_author' => $teacher_id ) );
		$module_id  = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Basics',
				'slug'     => 'custom-basics',
			)
		);
		add_term_meta( $module_id, 'module_author', $teacher_id, true );
		$leftover_id = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Basics',
				'slug'     => $teacher_id . '-basics',
			)
		);
		add_term_meta( $leftover_id, 'module_author', $teacher_b_id, true );
		$structure = array(
			array(
				'type'      => 'module',
				'id'        => $module_id,
				'title'     => 'Basics',
				'slug'      => 'custom-basics',
				'lastTitle' => 'Basics',
				'teacherId' => $teacher_id,
				'lessons'   => array(),
			),
		);

		$saved = Sensei_Course_Structure::instance( $course_id )->save( $structure );

		$this->assertTrue( $saved, 'The save should succeed.' );
		$this->assertInstanceOf( WP_Term::class, get_term( $leftover_id, 'module' ), "Teacher B's module should not be deleted." );
	}

	/**
	 * A teacher may save their own course with items that do not exist yet.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_OwnCourseWithNewItemsGiven_ReturnsTrue() {
		$this->login_as_teacher();
		$course_id = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );
		$structure = array(
			array(
				'type'    => 'module',
				'title'   => 'Module',
				'lessons' => array(
					array(
						'type'  => 'lesson',
						'title' => 'Lesson',
					),
				),
			),
			array(
				'type'  => 'lesson',
				'title' => 'Top level lesson',
			),
		);

		$this->assertTrue( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ) );
	}

	/**
	 * A teacher may not save another teacher's course.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_AnotherTeachersCourseGiven_ReturnsFalse() {
		$this->login_as_teacher();
		$course_id = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );

		$this->login_as_teacher_b();

		$this->assertFalse( Sensei_Course_Structure::can_current_user_save( $course_id, array() ) );
	}

	/**
	 * An administrator may save a teacher's course.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_AdminOnTeachersCourseGiven_ReturnsTrue() {
		$this->login_as_teacher();
		$course_id = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );

		$this->login_as_admin();

		$this->assertTrue( Sensei_Course_Structure::can_current_user_save( $course_id, array() ) );
	}

	/**
	 * Logged-out users may not save.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_LoggedOut_ReturnsFalse() {
		$course_id = $this->factory->course->create();
		$this->logout();

		$this->assertFalse( Sensei_Course_Structure::can_current_user_save( $course_id, array() ) );
	}

	/**
	 * Only course posts can have a structure.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_PageIdGiven_ReturnsFalse() {
		$this->login_as_admin();
		$page_id = $this->factory->post->create( array( 'post_type' => 'page' ) );

		$this->assertFalse( Sensei_Course_Structure::can_current_user_save( $page_id, array() ) );
		$this->assertFalse( Sensei_Course_Structure::can_current_user_save( 0, array() ) );
	}

	/**
	 * A lesson id the user cannot edit blocks the save, at the top level and inside a module.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_AnotherTeachersLessonIdGiven_ReturnsFalse() {
		$this->login_as_teacher();
		$lesson_id = $this->factory->lesson->create( array( 'post_author' => get_current_user_id() ) );

		$this->login_as_teacher_b();
		$course_id = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );

		$top_level = array(
			array(
				'type'  => 'lesson',
				'id'    => $lesson_id,
				'title' => 'Stolen',
			),
		);
		$in_module = array(
			array(
				'type'    => 'module',
				'title'   => 'Module',
				'lessons' => $top_level,
			),
		);

		$this->assertFalse( Sensei_Course_Structure::can_current_user_save( $course_id, $top_level ), 'A top-level lesson of another teacher should be refused.' );
		$this->assertFalse( Sensei_Course_Structure::can_current_user_save( $course_id, $in_module ), 'A module lesson of another teacher should be refused.' );
	}

	/**
	 * A module id owned by another teacher blocks the save; the owner and administrators pass.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_ModuleIdGiven_RequiresModuleOwnership() {
		$teacher_a_id = $this->get_user_by_role( 'teacher' );
		$this->login_as_teacher_b();
		$teacher_b_id = get_current_user_id();
		$course_id    = $this->factory->course->create( array( 'post_author' => $teacher_b_id ) );
		// The slug is teacher B's, as after a teacher change, while the term meta still names teacher A.
		$module_id = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Basics',
				'slug'     => $teacher_b_id . '-basics',
			)
		);
		add_term_meta( $module_id, 'module_author', $teacher_a_id, true );
		$structure = array(
			array(
				'type'        => 'module',
				'id'          => $module_id,
				'title'       => 'Basics',
				'description' => 'Overwritten',
				'lessons'     => array(),
			),
		);

		$this->assertFalse( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ), "Another teacher's module should be refused." );

		update_term_meta( $module_id, 'module_author', $teacher_b_id );
		$this->assertTrue( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ), 'The owner should be allowed.' );

		update_term_meta( $module_id, 'module_author', $teacher_a_id );
		$this->login_as_admin();
		$this->assertTrue( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ), 'An administrator should be allowed.' );
	}

	/**
	 * A module already in the course is covered by the course edit permission, so a user who can edit
	 * the course without owning its modules, like a Sensei Pro co-teacher, can still save the structure.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_CourseModuleOwnedByAnotherTeacherGiven_ReturnsTrue() {
		$teacher_a_id = $this->get_user_by_role( 'teacher' );
		$course_id    = $this->factory->course->create( array( 'post_author' => $teacher_a_id ) );
		$module_id    = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Basics',
				'slug'     => $teacher_a_id . '-basics',
			)
		);
		wp_set_object_terms( $course_id, array( $module_id ), Sensei()->modules->taxonomy );

		// Teacher B can edit this course without owning its module, as a co-teacher can.
		$this->login_as_teacher_b();
		add_filter(
			'user_has_cap',
			function ( $allcaps, $caps, $args ) use ( $course_id ) {
				if ( isset( $args[2] ) && (int) $args[2] === $course_id ) {
					$allcaps['edit_others_courses']    = true;
					$allcaps['edit_published_courses'] = true;
				}
				return $allcaps;
			},
			10,
			3
		);

		$structure = array(
			array(
				'type'        => 'module',
				'id'          => $module_id,
				'title'       => 'Basics',
				'description' => '',
				'lessons'     => array(),
			),
		);

		$this->assertTrue( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ) );
	}

	/**
	 * A module the save would delete needs `delete_term`, even when the save only updates a module the user owns.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_LastTitleNamingAnotherTeachersModuleGiven_ReturnsFalse() {
		$this->login_as_teacher_b();
		$teacher_b_id = get_current_user_id();
		$this->login_as_teacher();
		$teacher_id = get_current_user_id();
		$course_id  = $this->factory->course->create( array( 'post_author' => $teacher_id ) );
		$module_id  = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Basics',
				'slug'     => 'custom-basics',
			)
		);
		add_term_meta( $module_id, 'module_author', $teacher_id, true );
		$leftover_id = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Basics',
				'slug'     => $teacher_id . '-basics',
			)
		);
		add_term_meta( $leftover_id, 'module_author', $teacher_b_id, true );
		$structure = array(
			array(
				'type'      => 'module',
				'id'        => $module_id,
				'title'     => 'Basics',
				'slug'      => 'custom-basics',
				'lastTitle' => 'Basics',
				'teacherId' => $teacher_id,
				'lessons'   => array(),
			),
		);

		$this->assertFalse( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ), "Deleting another teacher's leftover module should be refused." );

		update_term_meta( $leftover_id, 'module_author', $teacher_id );
		$this->assertTrue( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ), 'The owner of the leftover module should be allowed.' );
	}

	/**
	 * A module named by id is authorized as itself; the module its title would derive is not consulted.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_CustomSlugModuleIdGivenWhileAnotherTeacherOwnsDefaultSlugModule_ReturnsTrue() {
		$this->login_as_teacher_b();
		$teacher_b_id = get_current_user_id();
		$this->login_as_teacher();
		$teacher_id = get_current_user_id();
		$course_id  = $this->factory->course->create( array( 'post_author' => $teacher_id ) );
		$module_id  = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Basics',
				'slug'     => 'custom-basics',
			)
		);
		add_term_meta( $module_id, 'module_author', $teacher_id, true );
		$default_slug_module_id = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Basics',
				'slug'     => $teacher_id . '-basics',
			)
		);
		add_term_meta( $default_slug_module_id, 'module_author', $teacher_b_id, true );
		$structure = array(
			array(
				'type'    => 'module',
				'id'      => $module_id,
				'title'   => 'Basics',
				'lessons' => array(),
			),
		);

		$this->assertTrue( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ) );
	}

	/**
	 * A module id that no longer exists is reported, without the editor's `lastTitle` key.
	 *
	 * @covers Sensei_Course_Structure::save
	 */
	public function testSave_UnknownModuleIdWithoutLastTitleGiven_ReturnsMissingModuleError() {
		$this->login_as_admin();
		$course_id = $this->factory->course->create();
		$structure = array(
			array(
				'type'    => 'module',
				'id'      => 999999,
				'title'   => 'Gone',
				'lessons' => array(),
			),
		);

		$result = Sensei_Course_Structure::instance( $course_id )->save( $structure );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'sensei_course_structure_missing_module', $result->get_error_code() );
	}

	/**
	 * A custom module slug saves without the editor's `teacherId` key.
	 *
	 * @covers Sensei_Course_Structure::save
	 */
	public function testSave_ModuleSlugWithoutTeacherIdGiven_Saves() {
		$this->login_as_teacher();
		$course_id = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );
		$structure = array(
			array(
				'type'    => 'module',
				'title'   => 'Custom',
				'slug'    => get_current_user_id() . '-custom-slug',
				'lessons' => array(),
			),
		);

		$result = Sensei_Course_Structure::instance( $course_id )->save( $structure );

		$this->assertTrue( $result );
		$this->assertSame( get_current_user_id() . '-custom-slug', Sensei_Course_Structure::instance( $course_id )->get( 'edit' )[0]['slug'] );
	}

	/**
	 * Backslashes in titles and descriptions survive the save: WordPress unslashes what it stores.
	 *
	 * @covers Sensei_Course_Structure::save
	 */
	public function testSave_BackslashesGiven_KeepsBackslashes() {
		$this->login_as_admin();
		$course_id = $this->factory->course->create();
		$structure = array(
			array(
				'type'        => 'module',
				'title'       => 'Regex \\d+',
				'description' => 'Paths like C:\\temp',
				'lessons'     => array(
					array(
						'type'  => 'lesson',
						'title' => 'Escaping \\n',
					),
				),
			),
		);

		$this->assertTrue( Sensei_Course_Structure::instance( $course_id )->save( $structure ) );

		$saved = Sensei_Course_Structure::instance( $course_id )->get( 'edit' );
		$this->assertSame( 'Regex \\d+', $saved[0]['title'], 'The module title should keep its backslash.' );
		$this->assertSame( 'Paths like C:\\temp', $saved[0]['description'], 'The module description should keep its backslash.' );
		$this->assertSame( 'Escaping \\n', $saved[0]['lessons'][0]['title'], 'The lesson title should keep its backslash.' );

		// Updating the lesson title keeps the backslash too.
		$saved[0]['lessons'][0]['title'] = 'Escaping \\t';
		$this->assertTrue( Sensei_Course_Structure::instance( $course_id )->save( $saved ) );
		$this->assertSame( 'Escaping \\t', get_post( $saved[0]['lessons'][0]['id'] )->post_title );
	}
	/**
	 * Make sure we can properly reorder modules.
	 */
	public function testSaveReorderModules() {
		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'Module A',
				'lessons' => [
					[
						'type'  => 'lesson',
						'title' => 'Lesson A',
					],
				],
			],
			[
				'type'    => 'module',
				'title'   => 'Module B',
				'lessons' => [
					[
						'type'  => 'lesson',
						'title' => 'Lesson B',
					],
					[
						'type'  => 'lesson',
						'title' => 'Lesson C',
					],
				],
			],
			[
				'type'    => 'module',
				'title'   => 'Module C',
				'lessons' => [],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$structure = $course_structure->get( 'edit' );
		$this->assertEquals( $new_structure[0]['title'], $structure[0]['title'] );
		$this->assertEquals( $new_structure[1]['title'], $structure[1]['title'] );
		$this->assertEquals( $new_structure[2]['title'], $structure[2]['title'] );

		$updated_structure = [
			$structure[1],
			$structure[0],
			$structure[2],
		];

		$this->assertTrue( $course_structure->save( $updated_structure ) );
		$this->assertExpectedStructure( $updated_structure, $course_structure->get( 'edit' ) );
	}

	/**
	 * Make sure old meta is removed when we remove a lesson from a course.
	 */
	public function testCleanupRemoveLesson() {
		$this->login_as_teacher();

		$course_id  = $this->factory->course->create();
		$lesson_ids = $this->factory->lesson->create_many( 2 );

		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'New Module A',
				'lessons' => [
					[
						'type'  => 'lesson',
						'id'    => $lesson_ids[0],
						'title' => get_the_title( $lesson_ids[0] ),
					],
				],
			],
			[
				'type'  => 'lesson',
				'id'    => $lesson_ids[1],
				'title' => get_the_title( $lesson_ids[1] ),
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$modified_structure = $course_structure->get( 'edit' );

		$this->assertEquals( 2, count( $modified_structure ) );

		$modified_structure[0]['lessons'] = [];
		unset( $modified_structure[1] );

		$this->assertTrue( $course_structure->save( $modified_structure ) );
		$this->assertExpectedStructure( $modified_structure, $course_structure->get( 'edit' ) );

		$this->assertEquals( null, get_post_meta( $lesson_ids[0], '_lesson_course', true ), 'Course lesson meta should have been cleared' );
		$this->assertEquals( null, get_post_meta( $lesson_ids[1], '_lesson_course', true ), 'Course lesson meta should have been cleared' );
		$this->assertEquals( null, get_post_meta( $lesson_ids[0], '_order_' . $course_id, true ), 'Course lesson order meta should have been cleared' );
		$this->assertEquals( null, get_post_meta( $lesson_ids[0], '_order_module_' . $modified_structure[0]['id'], true ), 'Course lesson order meta should have been cleared' );
		$this->assertNull( Sensei()->course_lessons_repository->get_lesson_module( $lesson_ids[0] ), 'The lesson should have been removed from its module' );
	}

	/**
	 * Make sure no changes are made when we save an identical course structure.
	 */
	public function testSaveIdenticalStructureNoChange() {
		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'Module A',
				'lessons' => [
					[
						'type'  => 'lesson',
						'title' => 'Lesson A',
					],
				],
			],
			[
				'type'    => 'module',
				'title'   => 'Module B',
				'lessons' => [
					[
						'type'  => 'lesson',
						'title' => 'Lesson B',
					],
				],
			],
			[
				'type'    => 'module',
				'title'   => 'Module C',
				'lessons' => [],
			],
			[
				'type'  => 'lesson',
				'title' => 'Lesson C',
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$structure = $course_structure->get( 'edit' );

		$this->assertTrue( $course_structure->save( $structure ) );
		$this->assertExpectedStructure( $structure, $course_structure->get( 'edit' ) );
	}

	/**
	 * Make sure saving an empty array clears the structure.
	 */
	public function testSaveEmptyArrayClearsStructure() {
		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'Module A',
				'lessons' => [
					[
						'type'  => 'lesson',
						'title' => 'Lesson A',
					],
				],
			],
			[
				'type'    => 'module',
				'title'   => 'Module C',
				'lessons' => [],
			],
			[
				'type'  => 'lesson',
				'title' => 'Lesson C',
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$this->assertTrue( $course_structure->save( [] ) );
		$this->assertExpectedStructure( [], $course_structure->get( 'edit' ) );
	}

	/**
	 * Make sure we can move a lesson to a module.
	 */
	public function testSaveMoveLessonToModule() {
		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'Module A',
				'lessons' => [],
			],
			[
				'type'    => 'module',
				'title'   => 'Module B',
				'lessons' => [
					[
						'type'  => 'lesson',
						'title' => 'Lesson B',
					],
				],
			],
			[
				'type'  => 'lesson',
				'title' => 'Lesson C',
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$modified_structure = $course_structure->get( 'edit' );

		$modified_structure[0]['lessons'][] = $modified_structure[2];
		unset( $modified_structure[2] );

		$this->assertTrue( $course_structure->save( $modified_structure ) );
		$this->assertExpectedStructure( $modified_structure, $course_structure->get( 'edit' ) );
		$this->assertNull( Sensei()->course_lessons_repository->get_lesson_order( $modified_structure[0]['lessons'][0]['id'], $course_id ), 'A lesson moved into a module should lose its course lesson order' );
	}

	/**
	 * Make sure we can move a lesson from a module.
	 */
	public function testSaveMoveLessonFromModule() {
		$this->login_as_admin();

		$course_id     = $this->factory->course->create();
		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'Module A',
				'lessons' => [
					[
						'type'  => 'lesson',
						'title' => 'Lesson A',
					],
				],
			],
			[
				'type'    => 'module',
				'title'   => 'Module B',
				'lessons' => [
					[
						'type'  => 'lesson',
						'title' => 'Lesson B',
					],
				],
			],
		];

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$this->assertTrue( $course_structure->save( $new_structure ) );

		$modified_structure = $course_structure->get( 'edit' );

		$modified_structure[]             = $modified_structure[0]['lessons'][0];
		$modified_structure[0]['lessons'] = [];

		$this->assertTrue( $course_structure->save( $modified_structure ) );
		$this->assertExpectedStructure( $modified_structure, $course_structure->get( 'edit' ) );
	}

	/**
	 * Make sure structure is properly sorted.
	 *
	 * @dataProvider sortStructureData
	 */
	public function testSortStructure( $expected, $structure, $order, $type ) {
		$this->assertEquals(
			$expected,
			Sensei_Course_Structure::sort_structure( $structure, $order, $type )
		);
	}

	/**
	 * Data source for sort structure tests.
	 *
	 * @return array[]
	 */
	public function sortStructureData() {
		return [
			// Sort lessons.
			[
				// Expected.
				[
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
					[
						'type' => 'lesson',
						'id'   => 2,
					],
				],
				// Structure.
				[
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'lesson',
						'id'   => 2,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
				],
				[ 1, 2 ],
				'lesson',
			],
			// Sort modules.
			[
				// Expected.
				[
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'module',
						'id'   => 12,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
				],
				// Structure.
				[
					[
						'type' => 'module',
						'id'   => 12,
					],
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
				],
				// Order.
				[ 11, 12 ],
				// Type.
				'module',
			],
			// Sort lessons with unordered lessons.
			[
				// Expected.
				[
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
					[
						'type' => 'lesson',
						'id'   => 2,
					],
					[
						'type' => 'lesson',
						'id'   => 3,
					],
					[
						'type' => 'lesson',
						'id'   => 4,
					],
				],
				// Structure.
				[
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'lesson',
						'id'   => 3,
					],
					[
						'type' => 'lesson',
						'id'   => 4,
					],
					[
						'type' => 'lesson',
						'id'   => 2,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
				],
				// Order.
				[ 1, 2 ],
				// Type.
				'lesson',
			],
			// Sort lessons with unexising IDs.
			[
				// Expected.
				[
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
					[
						'type' => 'lesson',
						'id'   => 2,
					],
				],
				// Structure.
				[
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'lesson',
						'id'   => 2,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
				],
				// Order.
				[ 1, 2, 3, 4 ],
				// Type.
				'lesson',
			],
			// Sort lessons with mixed lessons and modules.
			[
				// Expected.
				[
					[
						'type' => 'module',
						'id'   => 12,
					],
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'module',
						'id'   => 13,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
					[
						'type' => 'lesson',
						'id'   => 2,
					],
					[
						'type' => 'lesson',
						'id'   => 3,
					],
				],
				// Structure.
				[
					[
						'type' => 'module',
						'id'   => 12,
					],
					[
						'type' => 'lesson',
						'id'   => 3,
					],
					[
						'type' => 'lesson',
						'id'   => 2,
					],
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
					[
						'type' => 'module',
						'id'   => 13,
					],
				],
				// Order.
				[ 1, 2, 3 ],
				// Type.
				'lesson',
			],
			// Sort modules with mixed lessons and modules.
			[
				// Expected.
				[
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'module',
						'id'   => 12,
					],
					[
						'type' => 'module',
						'id'   => 13,
					],
					[
						'type' => 'lesson',
						'id'   => 3,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
					[
						'type' => 'lesson',
						'id'   => 2,
					],
				],
				// Structure.
				[
					[
						'type' => 'module',
						'id'   => 12,
					],
					[
						'type' => 'lesson',
						'id'   => 3,
					],
					[
						'type' => 'lesson',
						'id'   => 1,
					],
					[
						'type' => 'module',
						'id'   => 11,
					],
					[
						'type' => 'lesson',
						'id'   => 2,
					],
					[
						'type' => 'module',
						'id'   => 13,
					],
				],
				// Order.
				[ 11, 12, 13 ],
				// Type.
				'module',
			],
		];
	}

	public function testGetFirstIncompleteLessonIdReturnsFalseIfNoLessonsAvailable() {
		$course_id     = $this->factory->course->create();
		$new_structure = [];
		$this->saveStructure( $course_id, $new_structure );

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$this->assertFalse( $course_structure->get_first_incomplete_lesson_id() );
	}

	public function testGetFirstIncompleteLessonIdReturnsFirstLessonAvailable() {
		$course_id     = $this->factory->course->create();
		$lesson_ids    = $this->factory->lesson->create_many( 2 );
		$new_structure = [
			[
				'type'  => 'lesson',
				'title' => 'Lesson 1',
				'id'    => $lesson_ids[0],
			],
			[
				'type'  => 'lesson',
				'title' => 'Lesson 1',
				'id'    => $lesson_ids[1],
			],
		];
		$this->saveStructure( $course_id, $new_structure );

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$this->assertEquals( $lesson_ids[0], $course_structure->get_first_incomplete_lesson_id() );
	}

	public function testGetFirstIncompleteLessonIdReturnsFirstIncompleteLessonAvailable() {
		$course_id     = $this->factory->course->create();
		$lessons       = $this->factory->lesson->create_many( 2 );
		$new_structure = [
			[
				'type'  => 'lesson',
				'title' => 'Lesson 1',
				'id'    => $lessons[0],
			],
			[
				'type'  => 'lesson',
				'title' => 'Lesson 1',
				'id'    => $lessons[1],
			],
		];
		$this->saveStructure( $course_id, $new_structure );

		$this->login_as_student();
		$student_user_id = wp_get_current_user()->ID;
		Sensei_Utils::update_lesson_status( $student_user_id, $lessons[0], 'complete' );

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$this->assertEquals( $lessons[1], $course_structure->get_first_incomplete_lesson_id() );
	}

	public function testGetFirstIncompleteLessonIdReturnsFirstLessonAvailableAfterChangingModulesOrder() {
		$course_id     = $this->factory->course->create();
		$module_ids    = $this->factory->module->create_many( 2 );
		$lesson_ids    = $this->factory->lesson->create_many( 2 );
		$new_structure = [
			[
				'type'    => 'module',
				'title'   => 'Module A',
				'id'      => $module_ids[0],
				'lessons' => [
					[
						'type'  => 'lesson',
						'title' => 'Lesson A',
						'id'    => $lesson_ids[0],
					],
				],
			],
			[
				'type'    => 'module',
				'title'   => 'Module B',
				'id'      => $module_ids[1],
				'lessons' => [
					[
						'type'  => 'lesson',
						'title' => 'Lesson B',
						'id'    => $lesson_ids[1],
					],
				],
			],
		];
		$this->saveStructure( $course_id, $new_structure );

		$course_structure = Sensei_Course_Structure::instance( $course_id );
		$this->assertEquals( $lesson_ids[0], $course_structure->get_first_incomplete_lesson_id() );

		$updated_structure = [
			$new_structure[1],
			$new_structure[0],
		];
		$this->saveStructure( $course_id, $updated_structure );

		$this->assertEquals( $lesson_ids[1], $course_structure->get_first_incomplete_lesson_id() );
	}

	/**
	 * Reset the course structure instances array.
	 */
	private function resetInstances() {
		$instances_property = new ReflectionProperty( 'Sensei_Course_Structure', 'instances' );
		Sensei_Unit_Tests_Bootstrap::make_reflection_accessible( $instances_property );
		$instances_property->setValue( null, [] );
	}

	/**
	 * Assert that a given structure matches the expected structure.
	 *
	 * @param array $expected_structure  Expected structure.
	 * @param array $structure           Structure result.
	 * @param string $level              Level description.
	 */
	private function assertExpectedStructure( array $expected_structure, array $structure, $level = 'the top-level' ) {
		$this->assertEquals( count( $expected_structure ), count( $structure ), sprintf( 'Structure should have the same number of items in %s', $level ) );

		foreach ( $expected_structure as $index => $expected_item ) {
			$item = $structure[ $index ];
			$this->assertEquals( $expected_item['id'], $item['id'], sprintf( 'Expected the same `id` for the items with index %s in %s', $index, $level ) );
			$this->assertEquals( $expected_item['type'], $item['type'], sprintf( 'Expected the same `type` for the items with index %s in %s', $index, $level ) );

			if ( 'lesson' === $expected_item['type'] ) {
				$this->assertFalse( array_key_exists( 'lessons', $item ), sprintf( 'Expected no `lessons` key for item with index %s in %s', $index, $level ) );
				$this->assertFalse( array_key_exists( 'description', $item ), sprintf( 'Expected no `description` key for item with index %s in %s', $index, $level ) );
				$this->assertEquals( get_the_title( $expected_item['id'] ), $item['title'], sprintf( 'Expected the same `title` for the items with index %s in %s', $index, $level ) );
			} else {
				$this->assertTrue( array_key_exists( 'lessons', $item ), sprintf( 'Expected a `lessons` key for item with index %s in %s', $index, $level ) );
				$this->assertTrue( array_key_exists( 'description', $item ), sprintf( 'Expected a `description` key for item with index %s in %s', $index, $level ) );
				$term = get_term( $expected_item['id'] );
				$this->assertEquals( $term->name, $item['title'], sprintf( 'Expected the same `title` for the items with index %s in %s', $index, $level ) );
			}

			if ( isset( $expected_item['lessons'] ) ) {
				$this->assertExpectedStructure( $expected_item['lessons'], $structure[ $index ]['lessons'], 'module id:' . $expected_item['id'] );
			}
		}
	}

	/**
	 * Save a structure.
	 *
	 * @param int   $course_id     Course ID.
	 * @param array $structure     Structure to save.
	 * @param int   $module_parent Module ID.
	 */
	private function saveStructure( int $course_id, array $structure, $module_parent = null ) {
		$order_lesson_adjust = $module_parent ? 0 : 1;
		$order_meta_key      = $module_parent ? '_order_module_' . $module_parent : '_order_' . $course_id;
		$module_order        = [];
		$lesson_order        = [];

		foreach ( $structure as $item ) {
			if ( 'lesson' === $item['type'] ) {
				add_post_meta( $item['id'], $order_meta_key, count( $lesson_order ) + $order_lesson_adjust );
				add_post_meta( $item['id'], '_lesson_course', $course_id );
				$lesson_order[] = $item['id'];

				if ( isset( $item['preview'] ) && true === $item['preview'] ) {
					add_post_meta( $item['id'], '_lesson_preview', 'preview' );
				}

				if ( $module_parent ) {
					wp_set_object_terms( $item['id'], $module_parent, 'module' );
				}
			} else {
				$this->saveStructure( $course_id, $item['lessons'], $item['id'] );

				$module_order[] = $item['id'];
			}
		}

		if ( ! empty( $module_order ) ) {
			wp_set_object_terms( $course_id, $module_order, 'module' );
			update_post_meta( $course_id, '_module_order', array_map( 'strval', $module_order ) );
		}

		if ( ! empty( $lesson_order ) ) {
			if ( ! $module_parent ) {
				Sensei()->admin->save_lesson_order( implode( ',', $lesson_order ), $course_id );
			}
		}
	}

	public function testGet_CalledAsAdminWithEditContextAndTeacherAssignedToModule_ReturnsTeacherNameWithModulesProperly() {
		/* Arrange */
		global $current_screen;
		$initial_current_screen = $current_screen;

		$this->login_as_admin();

		$user_id   = wp_create_user( 'teacher1', 'teacher1', 'teacher1@test.com' );
		$course_id = $this->factory->course->create();
		$lesson_id = $this->factory->lesson->create();
		$module_id = $this->factory->module->create();

		$structure = [
			[
				'type'    => 'module',
				'title'   => 'Module A',
				'id'      => $module_id,
				'lessons' => [
					[
						'type'  => 'lesson',
						'title' => 'Lesson A',
						'id'    => $lesson_id,
					],
				],
			],
		];
		$this->saveStructure( $course_id, $structure );

		//Adding a non admin teacher to the module.
		wp_update_term(
			$module_id,
			'module',
			array(
				'slug' => $user_id . '-testmodule',
			)
		);

		//Because teacher's name is appended to the module only in the admin panel.
		set_current_screen( 'edit-post' );
		$course_structure = Sensei_Course_Structure::instance( $course_id );

		/* Act */
		$view_output = $course_structure->get();
		remove_filter( 'get_terms', array( Sensei()->modules, 'append_teacher_name_to_module' ), 70 );
		$edit_output = $course_structure->get( 'edit' );

		/* Assert */
		//Added multiple assertions to cut db setup time for tests.

		//For edit mode.
		$this->assertEquals( 'teacher1', $edit_output[0]['teacher'] );
		$this->assertStringNotContainsString( 'teacher1', $edit_output[0]['title'] );

		//For view mode.
		$this->assertEquals( 'teacher1', $view_output[0]['teacher'] );
		$this->assertStringContainsString( 'teacher1', $view_output[0]['title'] );

		// Reset $current_screen. This is needed for WordPress <= 5.8.
		// @see https://core.trac.wordpress.org/ticket/53431
		$current_screen = $initial_current_screen;
	}

	public function testSave_WithNewLesson_FiresLessonCreatedAction() {
		/* Arrange. */
		$this->login_as_teacher();

		$course_id = $this->factory->course->create();

		$new_structure = array(
			array(
				'type'  => 'lesson',
				'title' => 'New lesson',
			),
		);

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$lesson_created_action_fired = false;
		$action                      = function( $lesson_id, $course_id ) use ( &$lesson_created_action_fired ) {
			$lesson_created_action_fired = true;
		};
		add_action( 'sensei_course_structure_lesson_created', $action, 10, 2 );

		/* Act. */
		$course_structure->save( $new_structure );

		/* Assert. */
		$this->assertTrue( $lesson_created_action_fired );
	}

	public function testSave_WithNewLesson_FiresQuizCreatedAction() {
		/* Arrange. */
		$this->login_as_teacher();

		$course_id = $this->factory->course->create();

		$new_structure = array(
			array(
				'type'  => 'lesson',
				'title' => 'New lesson',
			),
		);

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		$quiz_created_action_fired = false;
		$action                    = function( $quiz, $lesson ) use ( &$quiz_created_action_fired ) {
			$quiz_created_action_fired = true;
		};
		add_action( 'sensei_quiz_create', $action, 10, 2 );

		/* Act. */
		$course_structure->save( $new_structure );

		/* Assert. */
		$this->assertTrue( $quiz_created_action_fired );
	}

	/**
	 * A module id deleted by a teacher change is authorized against the module `lastTitle` resolves to.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_DeletedModuleIdWithLastTitleGiven_ChecksReplacementModule() {
		$this->login_as_teacher_b();
		$teacher_b_id = get_current_user_id();
		$this->login_as_teacher();
		$teacher_id = get_current_user_id();
		$course_id  = $this->factory->course->create( array( 'post_author' => $teacher_id ) );
		$deleted_id = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Old module',
				'slug'     => $teacher_id . '-old-module',
			)
		);
		wp_delete_term( $deleted_id, 'module' );
		$replacement_id = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Basics',
				'slug'     => $teacher_id . '-basics',
			)
		);
		add_term_meta( $replacement_id, 'module_author', $teacher_id, true );
		$structure = array(
			array(
				'type'      => 'module',
				'id'        => $deleted_id,
				'title'     => 'Basics',
				'lastTitle' => 'Basics',
				'lessons'   => array(),
			),
		);

		$this->assertTrue( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ), 'The owner of the replacement module should be allowed.' );

		update_term_meta( $replacement_id, 'module_author', $teacher_b_id );
		$this->assertFalse( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ), "Another teacher's replacement module should be refused." );
	}

	/**
	 * A module id that resolves to nothing is left for save() to report, not refused as a permission error.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_DeletedModuleIdWithoutReplacementGiven_LeavesItToSave() {
		$this->login_as_teacher();
		$course_id = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );
		$structure = array(
			array(
				'type'    => 'module',
				'id'      => 999999,
				'title'   => 'Gone',
				'lessons' => array(),
			),
		);

		$this->assertTrue( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ) );
		$this->assertSame( 'sensei_course_structure_missing_module', Sensei_Course_Structure::instance( $course_id )->save( $structure )->get_error_code() );
	}

	/**
	 * Module titles an id-less module may resolve to.
	 *
	 * @return array
	 */
	public function idLessModuleTitles(): array {
		return array(
			'word title' => array( 'Basics' ),
			'title "0"'  => array( '0' ),
		);
	}

	/**
	 * An id-less module is authorized against the existing module its title resolves to.
	 *
	 * @dataProvider idLessModuleTitles
	 * @covers Sensei_Course_Structure::can_current_user_save
	 *
	 * @param string $title Module title.
	 */
	public function testCanCurrentUserSave_IdLessModuleMatchingExistingModuleGiven_ChecksThatModule( string $title ) {
		$this->login_as_teacher_b();
		$teacher_b_id = get_current_user_id();
		$this->login_as_teacher();
		$teacher_id = get_current_user_id();
		$course_id  = $this->factory->course->create( array( 'post_author' => $teacher_id ) );
		$module_id  = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => $title,
				'slug'     => $teacher_id . '-' . sanitize_title( $title ),
			)
		);
		add_term_meta( $module_id, 'module_author', $teacher_b_id, true );
		$structure = array(
			array(
				'type'        => 'module',
				'title'       => $title,
				'description' => 'Overwritten',
				'lessons'     => array(),
			),
		);

		$this->assertFalse( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ), 'A module the title resolves to but another teacher owns should be refused.' );

		update_term_meta( $module_id, 'module_author', $teacher_id );
		$this->assertTrue( Sensei_Course_Structure::can_current_user_save( $course_id, $structure ), 'The owner of that module should be allowed.' );
	}

	/**
	 * A course id of 0 is refused instead of resolving to the global post.
	 *
	 * @covers Sensei_Course_Structure::can_current_user_save
	 */
	public function testCanCurrentUserSave_CourseIdZeroGiven_ReturnsFalse() {
		$this->login_as_teacher();
		$course_id = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );

		$GLOBALS['post'] = get_post( $course_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reproduces the get_post( 0 ) fallback.

		$this->assertTrue( Sensei_Course_Structure::can_current_user_save( $course_id, array() ), 'The course itself should be editable.' );
		$this->assertFalse( Sensei_Course_Structure::can_current_user_save( 0, array() ), 'Course 0 must not resolve to the global post.' );
	}

	/**
	 * A module named by id keeps its custom slug and lessons when the caller sends no slug.
	 *
	 * @covers Sensei_Course_Structure::save
	 */
	public function testSave_CustomSlugModuleIdGivenWithoutSlug_UpdatesThatModule() {
		$this->login_as_admin();
		$course_id = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );
		$module_id = $this->factory->term->create(
			array(
				'taxonomy' => Sensei()->modules->taxonomy,
				'name'     => 'Basics',
				'slug'     => 'custom-basics',
			)
		);
		$structure = array(
			array(
				'type'    => 'module',
				'id'      => $module_id,
				'title'   => 'Basics',
				'lessons' => array(
					array(
						'type'  => 'lesson',
						'title' => 'Welcome',
					),
				),
			),
		);

		$this->assertTrue( Sensei_Course_Structure::instance( $course_id )->save( $structure ) );

		$saved = Sensei_Course_Structure::instance( $course_id )->get( 'edit' );
		$this->assertSame( $module_id, $saved[0]['id'], 'The lessons should stay on the module the id names.' );
		$this->assertSame( 'custom-basics', $saved[0]['slug'], 'The custom slug should be kept.' );
		$this->assertFalse( get_term_by( 'slug', 'basics', 'module' ), 'No module with the default slug should be created.' );
		$this->assertSame( array( $module_id ), wp_get_object_terms( $saved[0]['lessons'][0]['id'], 'module', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * A lesson whose quiz cannot be created is removed again and the save fails, so a retry recreates both.
	 *
	 * @covers Sensei_Course_Structure::save
	 */
	public function testSave_QuizInsertFails_RemovesLessonAndReturnsFalse() {
		$this->login_as_teacher();
		$course_id    = $this->factory->course->create( array( 'post_author' => get_current_user_id() ) );
		$fail_quizzes = function ( $maybe_empty, $postarr ) {
			return 'quiz' === ( $postarr['post_type'] ?? '' ) ? true : $maybe_empty;
		};
		add_filter( 'wp_insert_post_empty_content', $fail_quizzes, 10, 2 );

		try {
			$result = Sensei_Course_Structure::instance( $course_id )->save(
				array(
					array(
						'type'  => 'lesson',
						'title' => 'Welcome',
					),
				)
			);
		} finally {
			remove_filter( 'wp_insert_post_empty_content', $fail_quizzes, 10 );
		}

		$this->assertFalse( $result );
		$this->assertEmpty(
			get_posts(
				array(
					'post_type'   => 'lesson',
					'post_status' => 'any',
					'fields'      => 'ids',
					'meta_key'    => '_lesson_course', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'  => $course_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			),
			'The lesson without a quiz should be removed again.'
		);
	}

	public function testSave_WithDeletedLesson_SkipsLessonAndSavesOtherItems() {
		/* Arrange. */
		$this->login_as_teacher();

		$course_id       = $this->factory->course->create();
		$deleted_lesson  = $this->factory->lesson->create();
		$existing_lesson = $this->factory->lesson->create();
		wp_delete_post( $deleted_lesson, true );

		$new_structure = array(
			array(
				'type'  => 'lesson',
				'id'    => $deleted_lesson,
				'title' => 'Deleted lesson',
			),
			array(
				'type'  => 'lesson',
				'id'    => $existing_lesson,
				'title' => get_the_title( $existing_lesson ),
			),
		);

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		/* Act. */
		$result = $course_structure->save( $new_structure );

		/* Assert. */
		$this->assertTrue( $result );
	}

	public function testSave_WithDeletedLesson_SavesTheRemainingLesson() {
		/* Arrange. */
		$this->login_as_teacher();

		$course_id       = $this->factory->course->create();
		$deleted_lesson  = $this->factory->lesson->create();
		$existing_lesson = $this->factory->lesson->create();
		wp_delete_post( $deleted_lesson, true );

		$new_structure = array(
			array(
				'type'  => 'lesson',
				'id'    => $deleted_lesson,
				'title' => 'Deleted lesson',
			),
			array(
				'type'  => 'lesson',
				'id'    => $existing_lesson,
				'title' => get_the_title( $existing_lesson ),
			),
		);

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		/* Act. */
		$course_structure->save( $new_structure );

		/* Assert. */
		$this->assertEquals( $course_id, get_post_meta( $existing_lesson, '_lesson_course', true ) );
	}

	public function testSave_WithDeletedLessonInModule_SkipsLessonAndSavesModule() {
		/* Arrange. */
		$this->login_as_teacher();

		$course_id      = $this->factory->course->create();
		$deleted_lesson = $this->factory->lesson->create();
		wp_delete_post( $deleted_lesson, true );

		$new_structure = array(
			array(
				'type'    => 'module',
				'title'   => 'Module A',
				'lessons' => array(
					array(
						'type'  => 'lesson',
						'id'    => $deleted_lesson,
						'title' => 'Deleted lesson',
					),
				),
			),
		);

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		/* Act. */
		$result = $course_structure->save( $new_structure );

		/* Assert. */
		$this->assertTrue( $result );
	}

	public function testSave_WithTrashedLesson_SkipsLesson() {
		/* Arrange. */
		$this->login_as_teacher();

		$course_id      = $this->factory->course->create();
		$trashed_lesson = $this->factory->lesson->create();
		wp_trash_post( $trashed_lesson );

		$new_structure = array(
			array(
				'type'  => 'lesson',
				'id'    => $trashed_lesson,
				'title' => 'Trashed lesson',
			),
		);

		$course_structure = Sensei_Course_Structure::instance( $course_id );

		/* Act. */
		$result = $course_structure->save( $new_structure );

		/* Assert. */
		$this->assertTrue( $result );
	}
}
