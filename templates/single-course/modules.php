<?php
/**
 * List the Course Modules and Lesson in these modules
 *
 * Template is hooked into Single Course sensei_single_main_content. It will
 * only be shown if the course contains modules.
 *
 * All lessons shown here will not be included in the list of other lessons.
 *
 * @author      Automattic
 * @package     Sensei
 * @category    Templates
 * @version     $$next-version$$
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<?php

	/**
	 * Hook runs inside single-course/course-modules.php
	 *
	 * It runs before the modules are shown. This hook fires on the single course page. It will show
	 * irrespective of irrespective the course has any modules or not.
	 *
	 * @since 1.8.0
	 *
	 * @hook sensei_single_course_modules_before
	 */
	do_action( 'sensei_single_course_modules_before' );

?>

<?php if ( sensei_have_modules() ) : ?>

	<?php
	while ( sensei_have_modules() ) :
		sensei_setup_module();
		?>
		<?php if ( sensei_module_has_lessons() ) : ?>

			<article class="module">

				<?php

				/**
				 * Hook runs inside single-course/course-modules.php
				 *
				 * It runs inside the if statement after the article tag opens just before the modules are shown. This hook will NOT fire if there
				 * are no modules to show.
				 *
				 * @since 1.9.0
				 * @since 1.9.7 Added the module ID to the parameters.
				 *
				 * @hook sensei_single_course_modules_inside_before
				 *
				 * @param {int} $module_id Module ID.
				 *
				 * @hooked Sensei()->modules->course_modules_title - 20
				 */
				do_action( 'sensei_single_course_modules_inside_before', sensei_get_the_module_id() );

				?>

				<header>

					<h2>
						<?php
						$module = get_term( sensei_get_the_module_id(), Sensei()->modules->taxonomy );
						if ( $module && Sensei()->modules->do_link_to_module( $module, true ) ) {
							?>

						<a href="<?php sensei_the_module_permalink(); ?>" title="<?php sensei_the_module_title_attribute(); ?>">

							<?php sensei_the_module_title(); ?>

						</a>

						<?php } else { ?>

							<?php sensei_the_module_title(); ?>

						<?php } ?>

					</h2>

					<?php sensei_the_module_status(); ?>
				</header>

				<section class="entry">

					<p class="module-description"><?php sensei_the_module_description(); ?></p>

					<section class="module-lessons">

						<header>

							<h3>
								<?php
								if ( 1 === sensei_module_lesson_count() ) {
									esc_html_e( 'Lesson', 'sensei-lms' );
								} else {
									esc_html_e( 'Lessons', 'sensei-lms' );
								}
								?>
							</h3>

						</header>

						<ul class="lessons-list" >

							<?php
							while ( sensei_module_has_lessons() ) :
								the_post();

								// Lesson image, when "Course Lesson Images" is enabled in the settings.
								$sensei_lesson_thumbnail = Sensei()->lesson->lesson_image( get_the_ID() );

								// The image markup is wrapped in a link even when there is no image, so skip it in that case.
								if ( false === strpos( $sensei_lesson_thumbnail, '<img' ) ) {
									$sensei_lesson_thumbnail = '';
								}
								?>

								<li class="<?php sensei_the_lesson_status_class(); ?><?php echo $sensei_lesson_thumbnail ? ' has-lesson-thumbnail' : ''; ?>">

									<?php if ( $sensei_lesson_thumbnail ) : ?>
										<span class="lesson-thumbnail"><?php echo wp_kses_post( $sensei_lesson_thumbnail ); ?></span>
									<?php endif; ?>

									<a href="<?php the_permalink(); ?>" title="<?php the_title_attribute(); ?>" >

										<?php the_title(); ?>

										<?php
										$course_id = Sensei()->lesson->get_course_id( get_the_ID() );
										if ( Sensei_Utils::is_preview_lesson( get_the_ID() ) && ! Sensei_Course::is_user_enrolled( $course_id ) ) {

											echo wp_kses_post( Sensei()->frontend->sensei_lesson_preview_title_tag( $course_id ) );

										}
										?>

									</a>

								</li>

							<?php endwhile; ?>

						</ul>

					</section><!-- .module-lessons -->

				</section>

				<?php

				/**
				 * Hook runs inside single-course/course-modules.php
				 *
				 * It runs inside the if statement before the closing article tag directly after the modules were shown.
				 * This hook will not trigger if there are no modules to show.
				 *
				 * @since 1.9.0
				 * @since 1.9.7 Added the module ID to the parameters.
				 *
				 * @hook sensei_single_course_modules_inside_after
				 *
				 * @param {int} $module_id Module ID.
				 */
				do_action( 'sensei_single_course_modules_inside_after', sensei_get_the_module_id() );

				?>

			</article>

		<?php endif; // sensei_module_has_lessons ?>

	<?php endwhile; // sensei_have_modules ?>

<?php endif; // sensei_have_modules ?>

<?php

/**
 * Hook runs inside single-course/course-modules.php
 *
 * It runs after the modules are shown. This hook fires on the single course page,but only if the course has modules.
 *
 * @since 1.8.0
 *
 * @hook sensei_single_course_modules_after
 */
do_action( 'sensei_single_course_modules_after' );
