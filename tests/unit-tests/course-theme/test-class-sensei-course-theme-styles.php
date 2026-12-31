<?php
/**
 * This file contains the Sensei_Course_Theme_Styles_Test class.
 *
 * @package sensei
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tests for the Sensei_Course_Theme_Styles class.
 *
 * @group course-theme
 */
class Sensei_Course_Theme_Styles_Test extends WP_UnitTestCase {

	/**
	 * Reset the Course stylesheet between requests.
	 */
	public function tearDown(): void {
		wp_dequeue_style( 'course-learning-mode' );
		wp_deregister_style( 'course-learning-mode' );
		parent::tearDown();
	}

	/**
	 * A lesson at the top of the search results must not style the whole page as Learning Mode.
	 *
	 * @covers ::sensei_load_learning_mode_style_for_course_theme
	 */
	public function testLoadLearningModeStyleForCourseTheme_WhenSearchStartedWithLesson_SkipsStylesheet(): void {
		// Arrange.
		$this->create_learning_mode_lesson();
		$this->go_to( home_url( '/?s=contours' ) );

		// Act.
		sensei_load_learning_mode_style_for_course_theme();

		// Assert.
		self::assertFalse( wp_style_is( 'course-learning-mode' ) );
	}

	/**
	 * A direct request for a Learning Mode lesson needs the Course stylesheet.
	 *
	 * @covers ::sensei_load_learning_mode_style_for_course_theme
	 */
	public function testLoadLearningModeStyleForCourseTheme_WhenViewingLearningModeLesson_EnqueuesStylesheet(): void {
		// Arrange.
		$lesson_id = $this->create_learning_mode_lesson();
		$this->go_to( get_permalink( $lesson_id ) );

		// Act.
		sensei_load_learning_mode_style_for_course_theme();

		// Assert.
		self::assertTrue( wp_style_is( 'course-learning-mode' ) );
	}

	/**
	 * Set up a searchable Learning Mode lesson under the Course theme.
	 *
	 * @return int Lesson ID.
	 */
	private function create_learning_mode_lesson(): int {
		add_filter( 'stylesheet', static fn() => 'course' );
		$factory   = new Sensei_Factory();
		$course_id = $factory->course->create();
		update_post_meta( $course_id, Sensei_Course_Theme_Option::THEME_POST_META_NAME, Sensei_Course_Theme_Option::SENSEI_THEME );

		return $factory->lesson->create(
			array(
				'post_title' => 'Reading contours',
				'meta_input' => array( '_lesson_course' => $course_id ),
			)
		);
	}

	/**
	 * Tests that a colour value cannot introduce a second style attribute.
	 */
	public function testApplyBlockSupport_BackreferenceInColorGiven_KeepsASingleStyleAttribute() {
		$block         = array(
			'attrs' => array(
				'style' => array(
					'color' => array(
						'background' => '$0',
					),
				),
			),
		);
		$block_content = '<p class="has-background" style="padding-top:1px">x</p>';

		$content = Sensei_Course_Theme_Styles::apply_block_support( $block_content, $block );

		$this->assertSame( 1, substr_count( $content, 'style="' ), 'The rendered block should contain exactly one style attribute.' );
	}

	/**
	 * Tests that a colour is prepended to an existing style attribute.
	 */
	public function testApplyBlockSupport_ElementWithStyleGiven_PrependsTheColor() {
		$block         = array(
			'attrs' => array(
				'style' => array(
					'color' => array(
						'background' => '#ff0000',
					),
				),
			),
		);
		$block_content = '<p class="has-background" style="padding-top:1px">x</p>';

		$content = Sensei_Course_Theme_Styles::apply_block_support( $block_content, $block );

		$this->assertStringContainsString( 'style="--sensei-background-color: #ff0000;', $content );
	}

	/**
	 * Tests that a colour is added when the element has no style attribute.
	 */
	public function testApplyBlockSupport_ElementWithoutStyleGiven_AddsAStyleAttribute() {
		$block         = array(
			'attrs' => array(
				'style' => array(
					'color' => array(
						'background' => '#00ff00',
					),
				),
			),
		);
		$block_content = '<p class="has-background">x</p>';

		$content = Sensei_Course_Theme_Styles::apply_block_support( $block_content, $block );

		$this->assertStringContainsString( ' style="--sensei-background-color: #00ff00;', $content );
	}
}
