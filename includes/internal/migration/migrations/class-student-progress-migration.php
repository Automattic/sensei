<?php
/**
 * File containing the class Student_Progress_Migration.
 *
 * @package sensei
 */

namespace Sensei\Internal\Migration\Migrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use Sensei\Internal\Cache_Prefix;
use Sensei\Internal\Migration\Migration_Abstract;
use Sensei\Internal\Student_Progress\Comment_Progress;
use Sensei\Internal\Student_Progress\Lesson_Progress\Models\Lesson_Progress_Interface;
use Sensei\Internal\Student_Progress\Progress_Start_Date;
use Sensei\Internal\Student_Progress\Quiz_Progress\Models\Quiz_Progress_Interface;

/**
 * Class Student_Progress_Migration.
 *
 * @since 4.16.1
 */
class Student_Progress_Migration extends Migration_Abstract {
	use Cache_Prefix;

	/**
	 * The name of the option that stores the last comment ID that was migrated.
	 *
	 * @var string
	 */
	public const LAST_COMMENT_ID_OPTION_NAME = 'sensei_migrated_progress_last_comment_id';

	/**
	 * The number of comments to fetch in a single run.
	 *
	 * @var int
	 */
	private $read_batch_size;

	/**
	 * The number of rows to accumulate before flushing with a multi-row INSERT.
	 *
	 * @var int
	 */
	private $insert_batch_size;

	/**
	 * Constructs a new instance of the migration.
	 *
	 * @param int $read_batch_size The number of comments to fetch in a single run.
	 * @param int $insert_batch_size The number of rows to accumulate before flushing.
	 */
	public function __construct( int $read_batch_size = 250, int $insert_batch_size = 50 ) {
		/**
		 * Filter the read batch size for student progress migration.
		 *
		 * @since 4.26.0
		 *
		 * @param int $read_batch_size The read batch size.
		 */
		$this->read_batch_size = (int) apply_filters( 'sensei_migration_student_progress_read_batch_size', $read_batch_size );

		/**
		 * Filter the insert batch size for student progress migration.
		 *
		 * @since 4.26.0
		 *
		 * @param int $insert_batch_size The insert batch size.
		 */
		$this->insert_batch_size = (int) apply_filters( 'sensei_migration_student_progress_insert_batch_size', $insert_batch_size );
	}

	/**
	 * Run the migration.
	 *
	 * @since 4.16.1
	 *
	 * @param bool $dry_run Whether to run the migration in dry-run mode.
	 * @return int The number of comments processed.
	 */
	public function run( bool $dry_run = true ) {
		$since_comment_id                                      = (int) get_option( self::LAST_COMMENT_ID_OPTION_NAME, 0 );
		[ $progress_comments, $mapped_meta, $last_comment_id ] = $this->get_comments_and_meta( $since_comment_id, $dry_run );

		if ( empty( $progress_comments ) ) {
			return 0;
		}

		if ( false === $last_comment_id && ! empty( $progress_comments ) ) {
			$this->add_error( __( 'Could not find the last comment ID migrating data.', 'sensei-lms' ) );
			return 0;
		}

		$comments_processed = 0;
		$pending_rows       = array();
		$last_processed_id  = null;

		try {
			foreach ( $progress_comments as $progress_comment ) {
				if ( ! $progress_comment->has_earlier_progress ) {
					$meta         = $mapped_meta[ $progress_comment->comment_ID ] ?? array();
					$rows         = $this->prepare_comment_rows( $progress_comment, $meta );
					$pending_rows = array_merge( $pending_rows, $rows );
				}

				++$comments_processed;
				$last_processed_id = $progress_comment->comment_ID;

				// Flush when the buffer is full or time is running out.
				if ( count( $pending_rows ) >= $this->insert_batch_size || $this->is_time_exceeded() ) {
					$this->insert_comment_rows( $pending_rows, $dry_run );
					$pending_rows = array();

					if ( $this->is_time_exceeded() ) {
						break;
					}
				}
			}

			// Flush any remaining rows.
			if ( ! empty( $pending_rows ) ) {
				$this->insert_comment_rows( $pending_rows, $dry_run );
			}
		} finally {
			// Refresh once per run, including duplicate-only retries and partial writes.
			if ( ! $dry_run ) {
				self::invalidate_cache_group( 'sensei_course_progress' );
				self::invalidate_cache_group( 'sensei_lesson_progress' );
				self::invalidate_cache_group( 'sensei_quiz_progress' );
			}
		}

		// Always advance the cursor to the last fully processed comment.
		// INSERT IGNORE ensures safe re-runs if any overlap occurs.
		if ( $last_processed_id ) {
			update_option( self::LAST_COMMENT_ID_OPTION_NAME, $last_processed_id );
		}

		return $comments_processed;
	}

	/**
	 * Get the comments and comment meta to migrate.
	 *
	 * @param int  $after_comment_id The last comment ID that was migrated.
	 * @param bool $dry_run Whether to run the migration in dry-run mode.
	 * @return array The comments and comment meta to migrate.
	 */
	private function get_comments_and_meta( int $after_comment_id, bool $dry_run ): array {
		global $wpdb;

		$limit = $this->read_batch_size;

		// Limit duplicate lookups to this batch, while allowing earlier matches before the cursor.
		$comments_query = $wpdb->prepare(
			"SELECT progress.*, EXISTS (
				SELECT 1 FROM {$wpdb->comments} AS earlier
				WHERE earlier.comment_type = progress.comment_type
				AND earlier.user_id = progress.user_id
				AND earlier.comment_post_ID = progress.comment_post_ID
				AND earlier.comment_ID < progress.comment_ID
			) AS has_earlier_progress
			FROM (
				SELECT comment_ID, comment_post_ID, comment_type, user_id, comment_approved, comment_date_gmt
				FROM {$wpdb->comments}
				WHERE comment_type IN (%s, %s) AND comment_ID > %d
				ORDER BY comment_ID ASC
				LIMIT %d
			) AS progress
			ORDER BY progress.comment_ID ASC",
			'sensei_course_status',
			'sensei_lesson_status',
			$after_comment_id,
			$limit
		);

		if ( $dry_run ) {
			echo esc_html( $comments_query . "\n" );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$progress_comments = $wpdb->get_results( $comments_query );

		$comment_ids     = array();
		$post_ids        = array();
		$last_comment_id = false;
		foreach ( $progress_comments as $progress_comment ) {
			$last_comment_id = $progress_comment->comment_ID;
			if ( $progress_comment->has_earlier_progress ) {
				continue;
			}
			$comment_ids[] = $progress_comment->comment_ID;

			// Both courses and lessons can have saved pre-trash comment statuses.
			$post_ids[ $progress_comment->comment_post_ID ][] = $progress_comment->comment_ID;
		}

		$progress_comment_meta = array();
		if ( ! empty( $comment_ids ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $comment_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$comment_meta_query = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$wpdb->commentmeta} WHERE meta_key IN ( %s ) AND comment_id IN ( {$placeholders} ) ORDER BY meta_id",
				'start',
				...$comment_ids
			);

			if ( $dry_run ) {
				echo esc_html( $comment_meta_query . "\n" );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$progress_comment_meta = $wpdb->get_results( $comment_meta_query );
		}

		$post_meta = array();
		if ( ! empty( $post_ids ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
			$ids          = array_keys( $post_ids );
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$post_meta_query = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$wpdb->postmeta} WHERE  meta_key IN ( %s, %s ) AND post_id IN ( {$placeholders} )",
				'_lesson_quiz',
				'_wp_trash_meta_comments_status',
				...$ids
			);
			if ( $dry_run ) {
				echo esc_html( $post_meta_query . "\n" );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$post_meta = $wpdb->get_results( $post_meta_query );
		}

		// Map different meta keys to the comment ID.
		$mapped_meta = array();

		// Map comment meta to the comment ID.
		foreach ( $progress_comment_meta as $meta ) {
			// Match WordPress single-value metadata reads by retaining the lowest meta_id.
			if ( ! array_key_exists( $meta->meta_key, $mapped_meta[ $meta->comment_id ] ?? array() ) ) {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$mapped_meta[ $meta->comment_id ][ $meta->meta_key ] = $meta->meta_value;
			}
		}

		$trash_meta = array();
		foreach ( $post_meta as $meta ) {
			if ( '_wp_trash_meta_comments_status' === $meta->meta_key ) {
				// Match single-value metadata reads even when the first value is invalid.
				$oldest = $trash_meta[ $meta->post_id ] ?? null;
				if ( null === $oldest || (int) $meta->meta_id < (int) $oldest->meta_id ) {
					$trash_meta[ $meta->post_id ] = $meta;
				}
				continue;
			}

			foreach ( $post_ids[ $meta->post_id ] as $comment_id ) {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$mapped_meta[ $comment_id ][ $meta->meta_key ] = $meta->meta_value;
			}
		}

		foreach ( $trash_meta as $post_id => $meta ) {
			$comment_statuses = maybe_unserialize( $meta->meta_value );
			if ( ! is_array( $comment_statuses ) ) {
				continue;
			}
			foreach ( $post_ids[ $post_id ] as $comment_id ) {
				if ( isset( $comment_statuses[ $comment_id ] ) ) {
					$mapped_meta[ $comment_id ]['status'] = $comment_statuses[ $comment_id ];
				}
			}
		}

		return array( $progress_comments, $mapped_meta, $last_comment_id );
	}


	/**
	 * Prepare the insert rows for a single comment.
	 *
	 * @param object $progress_comment The comment to migrate.
	 * @param array  $meta The comment meta.
	 * @return array The rows to insert.
	 */
	private function prepare_comment_rows( $progress_comment, $meta ): array {
		$type   = 'sensei_course_status' === $progress_comment->comment_type ? 'course' : 'lesson';
		$status = Comment_Progress::resolve_status( $type, $progress_comment->comment_approved, $meta['status'] ?? null );
		if ( null === $status ) {
			$this->add_error(
				sprintf(
					/* translators: %1$d: progress comment ID, %2$d: post ID. */
					__( 'Skipped progress for trashed comment ID %1$d because its original status could not be determined. Review the saved pre-trash status for post ID %2$d.', 'sensei-lms' ),
					$progress_comment->comment_ID,
					$progress_comment->comment_post_ID
				)
			);
			return array();
		}

		$progress_comment->comment_approved = $status;

		switch ( $progress_comment->comment_type ) {
			case 'sensei_course_status':
				return $this->prepare_course_progress_row( $progress_comment, $meta );
			case 'sensei_lesson_status':
				return $this->prepare_lesson_progress_rows( $progress_comment, $meta );
			default:
				$this->add_error(
					sprintf(
					/* translators: %s: comment type */
						__( 'Unknown comment (id %1$d) type: %2$s', 'sensei-lms' ),
						$progress_comment->comment_ID,
						$progress_comment->comment_type
					)
				);
				return array();
		}
	}

	/**
	 * Prepare the course progress row for a single comment.
	 *
	 * @param object $comment The comment to migrate.
	 * @param array  $meta The comment meta.
	 * @return array The rows to insert.
	 */
	private function prepare_course_progress_row( $comment, $meta ): array {
		$completed_at  = Comment_Progress::get_completed_at( 'course', $comment->comment_approved, $comment->comment_date_gmt );
		$course_status = null !== $completed_at ? 'complete' : 'in-progress';

		$started_at = null;
		$meta_start = $meta['start'] ?? null;
		if ( Progress_Start_Date::is_recorded( $meta_start ) ) {
			try {
				$started_at = $this->convert_to_utc( $meta_start );
			} catch ( \Exception $e ) {
				$this->add_error(
					sprintf(
					/* translators: %s: comment id */
						__( 'Unable to convert course progress start date (comment id %s) to UTC.', 'sensei-lms' ),
						$comment->comment_ID
					)
				);
			}
		}

		return array(
			array(
				'post_id'        => (int) $comment->comment_post_ID,
				'user_id'        => (int) $comment->user_id,
				'parent_post_id' => null,
				'type'           => 'course',
				'status'         => $course_status,
				'started_at'     => $started_at,
				'completed_at'   => $completed_at,
				'created_at'     => $comment->comment_date_gmt,
				'updated_at'     => $comment->comment_date_gmt,
			),
		);
	}

	/**
	 * Prepare the lesson progress rows for a single comment.
	 *
	 * @param object $comment The comment to migrate.
	 * @param array  $meta The comment meta.
	 * @return array The rows to insert.
	 */
	private function prepare_lesson_progress_rows( $comment, $meta ): array {
		$pass_required = true;
		if ( 'failed' === $comment->comment_approved ) {
			$quiz_id       = Sensei()->lesson->lesson_quizzes( $comment->comment_post_ID );
			$pass_required = (bool) get_post_meta( $quiz_id, '_pass_required', true );
		}
		$completed_at  = Comment_Progress::get_completed_at( 'lesson', $comment->comment_approved, $comment->comment_date_gmt, $pass_required );
		$lesson_status = null !== $completed_at ? 'complete' : 'in-progress';

		$started_at = null;
		$meta_start = $meta['start'] ?? null;
		if ( Progress_Start_Date::is_recorded( $meta_start ) ) {
			try {
				$started_at = $this->convert_to_utc( $meta_start );
			} catch ( \Exception $e ) {
				$this->add_error(
					sprintf(
					/* translators: %s: comment id */
						__( 'Unable to convert lesson progress start date (comment id %s) to UTC.', 'sensei-lms' ),
						$comment->comment_ID
					)
				);
			}
		}

		$rows = array(
			array(
				'post_id'        => (int) $comment->comment_post_ID,
				'user_id'        => (int) $comment->user_id,
				'parent_post_id' => null,
				'type'           => 'lesson',
				'status'         => $lesson_status,
				'started_at'     => $started_at,
				'completed_at'   => $completed_at,
				'created_at'     => $comment->comment_date_gmt,
				'updated_at'     => $comment->comment_date_gmt,
			),
		);

		// In case there is a quiz associated with the lesson,
		// we create a quiz progress entry as well.
		// We are able to determine a few non-initial statuses for the quiz.
		// Because of that, by default we set the status to in-progress.
		if ( isset( $meta['_lesson_quiz'] ) ) {
			$quiz_id            = $meta['_lesson_quiz'];
			$supported_statuses = array(
				Quiz_Progress_Interface::STATUS_IN_PROGRESS,
				Quiz_Progress_Interface::STATUS_FAILED,
				Quiz_Progress_Interface::STATUS_GRADED,
				Quiz_Progress_Interface::STATUS_PASSED,
				Quiz_Progress_Interface::STATUS_UNGRADED,
				// We need to map lesson statuses to quiz' passed status.
				Lesson_Progress_Interface::STATUS_COMPLETE,
			);
			$quiz_status        = in_array( $comment->comment_approved, $supported_statuses, true )
				? $comment->comment_approved
				: Quiz_Progress_Interface::STATUS_IN_PROGRESS;
			$quiz_completed_at  = Comment_Progress::get_completed_at( 'quiz', $comment->comment_approved, $comment->comment_date_gmt );

			if ( Lesson_Progress_Interface::STATUS_COMPLETE === $quiz_status ) {
				$quiz_status = Quiz_Progress_Interface::STATUS_PASSED;
			}

			$rows[] = array(
				'post_id'        => (int) $quiz_id,
				'user_id'        => (int) $comment->user_id,
				'parent_post_id' => null,
				'type'           => 'quiz',
				'status'         => $quiz_status,
				'started_at'     => $started_at,
				'completed_at'   => $quiz_completed_at,
				'created_at'     => $comment->comment_date_gmt,
				'updated_at'     => $comment->comment_date_gmt,
			);
		}

		return $rows;
	}

	/**
	 * Convert original date to UTC.
	 *
	 * @param string $date The date to convert.
	 */
	private function convert_to_utc( string $date ): string {
		$dt  = new \DateTime( $date, wp_timezone() );
		$utc = new \DateTimeZone( 'UTC' );
		$dt->setTimezone( $utc );
		return $dt->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Insert the rows for a single comment.
	 *
	 * @param array $rows The rows to insert.
	 * @param bool  $dry_run Whether to run the migration in dry-run mode.
	 * @return int The number of rows inserted.
	 */
	private function insert_comment_rows( array $rows, bool $dry_run ): int {
		if ( empty( $rows ) ) {
			return 0;
		}

		$insert_query = $this->generate_insert_sql_for_batch( $rows );

		if ( $dry_run ) {
			echo esc_html( $insert_query . "\n" );
			return 0;
		}

		return $this->db_query( $insert_query );
	}

	/**
	 * Execute a database query.
	 *
	 * @param string $query The query to execute.
	 * @return int Number of rows affected.
	 */
	private function db_query( string $query ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query( $query );

		if ( '' !== $wpdb->last_error ) {
			$this->add_error( $wpdb->last_error );
		}

		return $result;
	}

	/**
	 * Generate SQL for data insertion.
	 *
	 * @param array $batch Row data to generate queries for.
	 *
	 * @return string Generated query for insertion for this batch, of the form:
	 * INSERT IGNORE INTO $table_name ($columns) values
	 *  ($value for row 1)
	 *  ($value for row 2)
	 * ...
	 */
	private function generate_insert_sql_for_batch( array $batch ): string {
		global $wpdb;
		$table      = $wpdb->prefix . 'sensei_lms_progress';
		$column_sql = '`post_id`,`user_id`,`parent_post_id`,`type`,`status`,`started_at`,`completed_at`,`created_at`,`updated_at`';
		$value_sql  = $this->generate_column_clauses( $batch );
		return "INSERT IGNORE INTO $table ($column_sql) VALUES $value_sql;"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, -- $insert_query is hardcoded, $value_sql is already escaped.
	}

	/**
	 * Generate values clauses to be used in INSERT statements.
	 *
	 * @param array $batch Actual data to migrate.
	 * @return string SQL clause for values.
	 */
	private function generate_column_clauses( array $batch ): string {
		global $wpdb;

		$column_placeholders = array(
			'post_id'        => '%d',
			'user_id'        => '%d',
			'parent_post_id' => '%d',
			'type'           => '%s',
			'status'         => '%s',
			'started_at'     => '%s',
			'completed_at'   => '%s',
			'created_at'     => '%s',
			'updated_at'     => '%s',
		);

		$values = array();
		foreach ( array_values( $batch ) as $row ) {
			$row_values = array();
			foreach ( $column_placeholders as $column => $placeholder ) {
				if ( ! isset( $row[ $column ] ) || is_null( $row[ $column ] ) ) {
					$row_values[] = 'NULL';
				} else {
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $placeholder is a placeholder.
					$row_values[] = $wpdb->prepare( $placeholder, $row[ $column ] );
				}
			}

			$value_string = '(' . implode( ',', $row_values ) . ')';
			$values[]     = $value_string;
		}

		return implode( ',', $values );
	}
}
