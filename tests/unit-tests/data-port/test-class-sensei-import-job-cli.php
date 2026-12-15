<?php
/**
 * Tests for the CSV import command.
 *
 * @package sensei-tests
 */

require_once dirname( __DIR__, 3 ) . '/vendor/wp-cli/wp-cli/php/utils.php';

/**
 * Exercise CSV path handling through the public import command.
 *
 * @group data-port
 * @covers Sensei_Import_Job_CLI
 */
class Sensei_Import_Job_CLI_Test extends WP_UnitTestCase {

	/**
	 * Import readable CSVs using absolute paths or paths relative to the working directory.
	 *
	 * @dataProvider course_file_paths
	 * @covers Sensei_Import_Job_CLI::__invoke
	 *
	 * @param bool $relative_path Whether to pass a path relative to the working directory.
	 */
	public function testInvoke_ReadableCourseFileGiven_ImportsCourse( bool $relative_path ): void {
		/* Arrange. */
		$working_directory = getcwd();
		$directory         = get_temp_dir() . uniqid( 'sensei-cli-import-', true );
		$previous_user     = get_current_user_id();
		wp_mkdir_p( $directory );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- The CLI reads a real local CSV fixture.
		file_put_contents( $directory . '/courses.csv', "Course,Slug\nImported CLI course,imported-cli-course\n" );
		chdir( $directory );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$file_path = $relative_path ? 'courses.csv' : $directory . '/courses.csv';
		$command   = new Sensei_Import_Job_CLI();

		try {
			/* Act. */
			$command->__invoke( array(), array( 'courses' => $file_path ) );

			/* Assert. */
			$course = get_page_by_path( 'imported-cli-course', OBJECT, 'course' );
			self::assertInstanceOf( WP_Post::class, $course, 'The command should persist the imported course.' );
			self::assertSame( 'Imported CLI course', $course->post_title, 'The imported title should match the CSV.' );
		} finally {
			chdir( $working_directory );
			wp_set_current_user( $previous_user );
			if ( file_exists( $directory . '/courses.csv' ) ) {
				wp_delete_file( $directory . '/courses.csv' );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove the local fixture directory after restoring the working directory.
			rmdir( $directory );
		}
	}

	/**
	 * Supported course CSV path forms.
	 *
	 * @return array
	 */
	public static function course_file_paths(): array {
		return array(
			'absolute path' => array( false ),
			'relative path' => array( true ),
		);
	}
}
