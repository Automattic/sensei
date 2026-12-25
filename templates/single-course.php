<?php
/**
 * The Template for displaying all single courses.
 *
 * Override this template by copying it to yourtheme/sensei/single-course.php
 *
 * @author      Automattic
 * @package     Sensei
 * @category    Templates
 * @version     3.6.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_sensei_header();
?>

<?php

/**
 * Hook inside the single course post above the content
 *
 * @since  1.9.0
 *
 * @hook sensei_single_course_content_inside_before
 *
 * @param {int} $course_id The course ID.
 *
 * @hooked Sensei()->frontend->sensei_course_start     -  10
 * @hooked Sensei_Course::the_title                    -  10
 * @hooked Sensei()->course->course_image              -  20
 * @hooked Sensei_Course::the_course_enrolment_actions -  30
 * @hooked Sensei()->message->send_message_link        -  35
 * @hooked Sensei_Course::the_course_video             -  40
 */
do_action( 'sensei_single_course_content_inside_before', get_the_ID() );

?>

<?php
while ( have_posts() ) {
	the_post();
	the_content();

	$sensei_theme_prints_page_links = ! wp_is_block_theme() && Sensei_Unsupported_Themes::get_instance()->is_handling_request();

	if ( ! $sensei_theme_prints_page_links ) {
		wp_link_pages();
	}
}
?>

<?php

/**
 * Hook inside the single course post above the content
 *
 * @since 1.9.0
 *
 * @hook sensei_single_course_content_inside_after
 *
 * @param {int} $course_id The course ID.
 */
do_action( 'sensei_single_course_content_inside_after', get_the_ID() );

get_sensei_footer();
