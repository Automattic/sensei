<?php

class Sensei_Renderer_Single_Post_Test extends WP_UnitTestCase {

	/**
	 * @var int $post_id The ID of the post created for the tests.
	 */
	private $post_id;

	public function setUp(): void {
		global $post, $page, $wp_query, $wp_the_query;

		parent::setUp();

		// Set up globals.
		$post         = $this->factory->post->create_and_get();
		$page         = 1;
		$wp_query     = new WP_Query( array( 'p' => $post->ID ) );
		$wp_the_query = $wp_query;

		// Set up Post.
		$this->post_id = $this->factory->post->create(
			array(
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Ensure renderer resets the global vars to what they were before.
	 *
	 * @since 1.12.0
	 */
	public function testShouldResetGlobalVars() {
		global $wp_query, $post, $pages;

		$old_query = $wp_query;
		$old_post  = $post;

		$query_clone = clone $wp_query;
		$post_clone  = clone $post;
		$pages_clone = $pages; // Arrays are assigned by value.

		$renderer = new Sensei_Renderer_Single_Post( $this->post_id, 'single.php' );
		$renderer->render();

		$this->assertSame( $old_query, $wp_query, '$wp_query should be reset' );
		$this->assertSame( $old_post, $post, '$post should be reset' );

		$this->assertEquals( $query_clone, $wp_query, '$wp_query should be unchanged' );
		$this->assertEquals( $post_clone, $post, '$post should be unchanged' );
		$this->assertEquals( $pages_clone, $pages, '$pages should be unchanged' );
	}

	/**
	 * Ensure renderer disables Sensei's footer.
	 *
	 * @since 1.12.0
	 */
	public function testShouldTemporarilyDisableFooter() {
		$renderer = new Sensei_Renderer_Single_Post( $this->post_id, 'single.php' );
		$renderer->render();

		/*
		 * sensei_get_footer fires the 'sensei_after_main_content' action.
		 * If this action was not called, we know that the footer was skipped.
		 */
		$this->assertEquals(
			0,
			did_action( 'sensei_after_main_content' ),
			'Should not have called sensei_after_main_content'
		);

		// When render is complete, header and footer should be re-enabled.
		$this->assertFalse(
			has_filter( 'sensei_show_main_header', '__return_false' ),
			'Header should be re-enabled'
		);
		$this->assertFalse(
			has_filter( 'sensei_show_main_footer', '__return_false' ),
			'Footer should be re-enabled'
		);
	}

	/**
	 * Ensure renderer disables the_title for the post being rendered.
	 *
	 * @since 1.12.0
	 */
	public function testShouldTemporarilyDisableThePostTitle() {
		// Set up a course post so we can use 'single-course.php'.
		$this->post_id = $this->factory->post->create(
			array(
				'post_status' => 'publish',
				'post_type'   => 'course',
				'post_title'  => $this->get_fake_title(),
			)
		);

		$renderer = new Sensei_Renderer_Single_Post( $this->post_id, 'single-course.php' );
		$output   = $renderer->render();

		$this->assertStringNotContainsString(
			$this->get_fake_title(),
			$output,
			'Post title should not be rendered'
		);

		$this->assertEquals(
			$this->get_fake_title(),
			get_the_title( $this->post_id ),
			'Post title filter should be removed after render'
		);
	}

	/**
	 * Ensure renderer loads the given template.
	 *
	 * @since 1.12.0
	 */
	public function testShouldUseGivenTemplate() {
		/*
		 * We'll test to ensure it uses the template by using single-course.php
		 * and checking if the sensei_single_course_content_inside_before
		 * action was run.
		 */
		$this->assertEquals(
			0,
			did_action( 'sensei_single_course_content_inside_before' ),
			'Should not have already done action sensei_single_course_content_inside_before'
		);

		// Set up a course post.
		$this->post_id = $this->factory->post->create(
			array(
				'post_status' => 'publish',
				'post_type'   => 'course',
			)
		);

		$renderer = new Sensei_Renderer_Single_Post( $this->post_id, 'single-course.php' );
		$output   = $renderer->render();

		$this->assertEquals(
			1,
			did_action( 'sensei_single_course_content_inside_before' ),
			'Should have done action sensei_single_course_content_inside_before'
		);
	}

	/**
	 * Ensure renderer shows pagination when required.
	 *
	 * @since 1.12.0
	 */
	public function testShouldShowPaginationWhenRequired() {
		$renderer = new Sensei_Renderer_Single_Post(
			$this->post_id,
			'single.php',
			array(
				'show_pagination' => false,
			)
		);
		$renderer->render();

		$this->assertEquals(
			0,
			did_action( 'sensei_pagination' ),
			'Should not show pagination when show_pagination is false'
		);

		$renderer = new Sensei_Renderer_Single_Post(
			$this->post_id,
			'single.php',
			array(
				'show_pagination' => true,
			)
		);
		$renderer->render();

		$this->assertEquals(
			1,
			did_action( 'sensei_pagination' ),
			'Should show pagination when show_pagination is true'
		);
	}

	/**
	 * Tests that a course or lesson split with page breaks links to its other pages.
	 *
	 * @covers Sensei_Renderer_Single_Post::render
	 *
	 * @dataProvider providerRender_PostWithPageBreaksGiven_OutputsPageLinks
	 *
	 * @param string $post_type Post type to render.
	 * @param string $template  Template that renders it.
	 */
	public function testRender_PostWithPageBreaksGiven_OutputsPageLinks( string $post_type, string $template ) {
		/* Arrange. */
		// The lesson template only prints the content for users who can view the lesson.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$post_id  = $this->factory->post->create(
			array(
				'post_status'  => 'publish',
				'post_type'    => $post_type,
				'post_content' => 'First page<!--nextpage-->Second page',
			)
		);
		$renderer = new Sensei_Renderer_Single_Post( $post_id, $template );

		/* Act. */
		$output = $renderer->render();

		/* Assert. */
		$this->assertMatchesRegularExpression( '/<a\b(?=[^>]*\bpost-page-numbers\b)[^>]*>2<\/a>/', $output );
	}

	/**
	 * Tests that no page links are added when the theme prints its own.
	 *
	 * @covers Sensei_Renderer_Single_Post::render
	 *
	 * @dataProvider providerRender_PostWithPageBreaksGiven_OutputsPageLinks
	 *
	 * @param string $post_type Post type to render.
	 * @param string $template  Template that renders it.
	 */
	public function testRender_ClassicThemeWithoutSenseiSupportGiven_DoesNotOutputPageLinks( string $post_type, string $template ) {
		global $post, $wp_query;

		/* Arrange. */
		// The lesson template only prints the content for users who can view the lesson.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$post_id = $this->factory->post->create(
			array(
				'post_status'  => 'publish',
				'post_type'    => $post_type,
				'post_content' => 'First page<!--nextpage-->Second page',
			)
		);

		// The test theme is classic and does not declare Sensei support, so Sensei
		// renders inside the theme's page template, which prints the page links.
		$wp_query = new WP_Query(
			array(
				'p'         => $post_id,
				'post_type' => $post_type,
			)
		);
		$post     = get_post( $post_id );
		Sensei_Unsupported_Themes::init();
		$renderer = new Sensei_Renderer_Single_Post( $post_id, $template );

		/* Act. */
		$output = $renderer->render();
		Sensei_Unsupported_Themes::reset();

		/* Assert. */
		$this->assertStringContainsString( 'First page', $output );
		$this->assertStringNotContainsString( 'post-page-numbers', $output );
	}

	/**
	 * Data provider for testRender_PostWithPageBreaksGiven_OutputsPageLinks.
	 *
	 * @return array[]
	 */
	public function providerRender_PostWithPageBreaksGiven_OutputsPageLinks(): array {
		return array(
			'lesson' => array( 'lesson', 'single-lesson.php' ),
			'course' => array( 'course', 'single-course.php' ),
		);
	}

	/**
	 * Get a fake title for our post.
	 *
	 * @since 1.12.0
	 *
	 * @return string The fake title.
	 */
	public function get_fake_title() {
		return 'FAKE POST TITLE';
	}
}
