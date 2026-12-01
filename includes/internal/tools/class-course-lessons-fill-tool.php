<?php
/**
 * File containing the class Course_Lessons_Fill_Tool.
 *
 * @package sensei
 */

namespace Sensei\Internal\Tools;

use Sensei\Internal\Installer\Schema;
use Sensei\Internal\Migration\Migration_Job_Scheduler;
use Sensei\Internal\Migration\Migrations\Course_Lessons_Migration;
use Sensei\WPML\WPML_API;
use Sensei_Tool_Interactive_Interface;
use Sensei_Tool_Interface;
use Sensei_Tools;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the state of the fill of the course lessons table and runs it again.
 *
 * @internal
 *
 * @since $$next-version$$
 */
class Course_Lessons_Fill_Tool implements Sensei_Tool_Interface, Sensei_Tool_Interactive_Interface {
	use WPML_API;

	/**
	 * Nonce action.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'sensei-tools-course-lessons-fill';

	/**
	 * Scheduler of the fill.
	 *
	 * @var Migration_Job_Scheduler
	 */
	private $scheduler;

	/**
	 * Course_Lessons_Fill_Tool constructor.
	 *
	 * @param Migration_Job_Scheduler $scheduler Scheduler of the fill.
	 */
	public function __construct( Migration_Job_Scheduler $scheduler ) {
		$this->scheduler = $scheduler;
	}

	/**
	 * Initialize the tool.
	 */
	public function init(): void {
		add_filter( 'sensei_tools', array( $this, 'register_tool' ) );
	}

	/**
	 * Register the tool.
	 *
	 * @param array $tools List of tools.
	 * @return array
	 */
	public function register_tool( $tools ) {
		$tools[] = $this;
		return $tools;
	}

	/**
	 * Get the ID of the tool.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'course-lessons-fill';
	}

	/**
	 * Get the name of the tool.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Fill the course lessons table', 'sensei-lms' );
	}

	/**
	 * Get the description of the tool.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Check the state of the course lessons table and fill it again from the lessons.', 'sensei-lms' );
	}

	/**
	 * Run the fill again from the first lesson.
	 */
	public function process() {
		if ( empty( $_POST['run-again'] ) ) {
			return;
		}

		$wpnonce = isset( $_POST['_wpnonce'] ) ? sensei_request_text( $_POST['_wpnonce'] ) : '';
		if ( empty( $wpnonce ) || ! wp_verify_nonce( wp_unslash( $wpnonce ), self::NONCE_ACTION ) ) {
			Sensei_Tools::instance()->trigger_invalid_request( $this );
			return;
		}

		// Starting it while it runs would add a second chain of actions, filling the table twice at the same time.
		if ( ! $this->scheduler->has_scheduled_job() ) {
			// The installer creates the table on a version bump only.
			( new Schema( Sensei()->feature_flags ) )->create_tables();
			$this->scheduler->clear_state();
			$this->scheduler->schedule();
		}

		wp_safe_redirect( Sensei_Tools::instance()->get_tool_url( $this ) );
		exit;
	}

	/**
	 * Is the tool currently available?
	 *
	 * @return bool
	 */
	public function is_available() {
		return true;
	}

	/**
	 * Output the state of the fill and the form to run it again.
	 */
	public function output() {
		// phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Variables used in view.
		$running = $this->scheduler->has_scheduled_job();
		$status  = $this->get_status( $running );
		$started = $this->format_time( $this->scheduler->get_started_at() );
		$ended   = $this->format_time( $this->scheduler->get_completed_at() );
		$total   = $this->count_lessons();
		$checked = $this->count_lessons( (int) get_option( Course_Lessons_Migration::LAST_LESSON_ID_OPTION_NAME, 0 ) );
		$updated = (int) get_option( Course_Lessons_Migration::WRITTEN_OPTION_NAME, 0 );
		$failed  = (int) get_option( Course_Lessons_Migration::FAILED_OPTION_NAME, 0 );
		$errors  = $this->scheduler->get_errors();

		// Not checked while the fill runs: the table lags behind the lessons until it ends.
		$out_of_sync = ! $running && ! $this->table_matches_lessons();
		// phpcs:enable VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		include __DIR__ . '/views/html-course-lessons-fill-tool.php';
	}

	/**
	 * Get the state of the fill, for display.
	 *
	 * @param bool $running Whether a job of the fill is waiting or running.
	 * @return string
	 */
	private function get_status( bool $running ): string {
		if ( $running ) {
			return __( 'In progress', 'sensei-lms' );
		}

		// In progress with nothing scheduled: the request running it died, and nothing will resume it.
		if ( $this->scheduler->is_in_progress() ) {
			return __( 'Stopped before finishing', 'sensei-lms' );
		}

		if ( $this->scheduler->is_failed() ) {
			return __( 'Failed', 'sensei-lms' );
		}

		if ( $this->scheduler->is_complete() ) {
			return $this->scheduler->get_errors()
				? __( 'Complete with errors', 'sensei-lms' )
				: __( 'Complete', 'sensei-lms' );
		}

		return __( 'Not run yet', 'sensei-lms' );
	}

	/**
	 * Count the lessons the fill walks, up to a lesson ID when one is given.
	 *
	 * @param int $up_to_id Last lesson ID to count.
	 * @return int
	 */
	private function count_lessons( int $up_to_id = PHP_INT_MAX ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'lesson' AND ID <= %d", $up_to_id )
		);
	}

	/**
	 * Whether the table has as many rows as lessons need one. Rows with wrong values are not detected.
	 *
	 * @return bool
	 */
	private function table_matches_lessons(): bool {
		global $wpdb;

		$table = $wpdb->prefix . 'sensei_lms_course_lessons';

		// A translation has the course of its original in its meta, and no row.
		$translation_join  = '';
		$translation_where = '';
		if ( $this->is_wpml_active() ) {
			$translation_join  = "LEFT JOIN {$wpdb->prefix}icl_translations t ON t.element_id = l.ID AND t.element_type = 'post_lesson'";
			$translation_where = "AND ( t.source_language_code IS NULL OR t.source_language_code = '' )";
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names and fixed conditions only.
		$needed = (int) $wpdb->get_var(
			"SELECT COUNT( DISTINCT l.ID ) FROM {$wpdb->posts} l
			INNER JOIN {$wpdb->postmeta} m ON m.post_id = l.ID AND m.meta_key = '_lesson_course' AND m.meta_value > 0
			{$translation_join}
			WHERE l.post_type = 'lesson' {$translation_where}"
		);
		// Rows of lessons that no longer exist are left out: the fill does not remove them.
		$rows = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$table} r INNER JOIN {$wpdb->posts} l ON l.ID = r.lesson_id AND l.post_type = 'lesson'"
		);
		// phpcs:enable

		return $needed === $rows;
	}

	/**
	 * Format a timestamp with the site's date format and the time to the second, as a fill can take seconds.
	 *
	 * @param float|null $timestamp Unix timestamp.
	 * @return string
	 */
	private function format_time( ?float $timestamp ): string {
		if ( null === $timestamp ) {
			return '-';
		}

		return (string) wp_date( get_option( 'date_format' ) . ' H:i:s', (int) $timestamp );
	}
}
