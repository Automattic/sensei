<?php
/**
 * File containing the Course_Lessons_Migration class.
 *
 * @package sensei
 */

namespace Sensei\Internal\Migration\Migrations;

use Sensei\Internal\Course_Lessons\Services\Course_Lessons_Sync_Service;
use Sensei\Internal\Migration\Migration_Abstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fills the course lessons table from the lesson metas, a batch of lessons per run.
 *
 * @internal
 *
 * @since $$next-version$$
 */
class Course_Lessons_Migration extends Migration_Abstract {
	/**
	 * Option holding the last lesson ID the fill processed.
	 *
	 * @var string
	 */
	public const LAST_LESSON_ID_OPTION_NAME = 'sensei_lms_course_lessons_last_lesson_id';

	/**
	 * Option holding how many lessons the fill wrote.
	 *
	 * @var string
	 */
	public const WRITTEN_OPTION_NAME = 'sensei_lms_course_lessons_written';

	/**
	 * Option holding how many lessons the fill could not write.
	 *
	 * @var string
	 */
	public const FAILED_OPTION_NAME = 'sensei_lms_course_lessons_failed';

	/**
	 * How many failed lessons get an error. The errors are stored in an option, and a table that rejects
	 * every write would add one per lesson of the site.
	 *
	 * @var int
	 */
	private const MAX_ERRORS = 100;

	/**
	 * Service that writes the rows.
	 *
	 * @var Course_Lessons_Sync_Service
	 */
	private $sync_service;

	/**
	 * How many lessons a batch has.
	 *
	 * @var int
	 */
	private $batch_size;

	/**
	 * Course_Lessons_Migration constructor.
	 *
	 * @param Course_Lessons_Sync_Service $sync_service Service that writes the rows.
	 * @param int                         $batch_size   How many lessons a batch has.
	 */
	public function __construct( Course_Lessons_Sync_Service $sync_service, int $batch_size = 50 ) {
		$this->sync_service = $sync_service;
		$this->batch_size   = $batch_size;
	}

	/**
	 * Sync the next batch of lessons above the cursor.
	 *
	 * @since $$next-version$$
	 *
	 * @param bool $dry_run Whether to leave the table and the cursor untouched.
	 * @return int How many lessons the batch had, 0 when none is left.
	 */
	public function run( bool $dry_run = true ) {
		$lesson_ids = $this->get_next_batch();
		if ( ! $lesson_ids || $dry_run ) {
			return count( $lesson_ids );
		}

		$result = $this->sync_service->sync_lessons( $lesson_ids );
		$failed = (int) get_option( self::FAILED_OPTION_NAME, 0 );
		foreach ( $result['failed'] as $lesson_id ) {
			++$failed;
			if ( $failed <= self::MAX_ERRORS ) {
				$this->add_error(
					sprintf(
						/* translators: %d: Lesson ID. */
						__( 'The row of lesson %d could not be written.', 'sensei-lms' ),
						$lesson_id
					)
				);
			}
		}

		update_option( self::WRITTEN_OPTION_NAME, (int) get_option( self::WRITTEN_OPTION_NAME, 0 ) + $result['written'] );
		update_option( self::FAILED_OPTION_NAME, $failed );
		update_option( self::LAST_LESSON_ID_OPTION_NAME, end( $lesson_ids ) );

		return count( $lesson_ids );
	}

	/**
	 * Get the next batch of lesson IDs above the cursor.
	 *
	 * @return int[]
	 */
	private function get_next_batch(): array {
		global $wpdb;

		return array_map(
			'intval',
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'lesson' AND ID > %d ORDER BY ID LIMIT %d",
					(int) get_option( self::LAST_LESSON_ID_OPTION_NAME, 0 ),
					$this->batch_size
				)
			)
		);
	}

	/**
	 * Clear the cursor and the counts, so the next run starts from the first lesson.
	 *
	 * @since $$next-version$$
	 */
	public function clear_state(): void {
		delete_option( self::LAST_LESSON_ID_OPTION_NAME );
		delete_option( self::WRITTEN_OPTION_NAME );
		delete_option( self::FAILED_OPTION_NAME );
	}
}
