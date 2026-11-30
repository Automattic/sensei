<?php
/**
 * File containing the Migration_Job_Scheduler class.
 *
 * @package sensei
 */

namespace Sensei\Internal\Migration;

use Sensei\Internal\Action_Scheduler\Action_Scheduler;
use Sensei\Internal\Migration\Migrations\Quiz_Migration;
use Sensei\Internal\Migration\Migrations\Student_Progress_Migration;
use Sensei\Internal\Services\Progress_Storage_Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Migration_Job_Scheduler
 *
 * @internal
 *
 * @since 4.17.0
 */
class Migration_Job_Scheduler {
	/**
	 * Sensei jobs namespace.
	 *
	 * @var string
	 */
	private const HOOK_NAMESPACE = 'sensei_lms_migration_job_';

	/**
	 * Current migration job status option name.
	 *
	 * @var string
	 */
	public const STATUS_OPTION_NAME = 'sensei_lms_migration_job_status';

	/**
	 * Migration errors option name.
	 *
	 * @var string
	 */
	public const ERRORS_OPTION_NAME = 'sensei_lms_migration_job_errors';

	/**
	 * Legacy omitted-error counter, read when importing an existing sample.
	 *
	 * @since $$next-version$$
	 * @var string
	 */
	public const OMITTED_ERRORS_OPTION_NAME = 'sensei_lms_migration_job_omitted_error_count';

	/**
	 * Maximum number of migration error details to retain.
	 *
	 * @var int
	 */
	private const MAX_STORED_ERRORS = 100;

	/**
	 * Migration job started option name.
	 *
	 * @var string
	 */
	public const STARTED_OPTION_NAME = 'sensei_lms_migration_job_started';

	/**
	 * Migration job completed option name.
	 *
	 * @var string
	 */
	public const COMPLETED_OPTION_NAME = 'sensei_lms_migration_job_completed';

	/**
	 * Migration retry count option name.
	 *
	 * @since 4.26.0
	 * @var string
	 */
	public const RETRY_COUNT_OPTION_NAME = 'sensei_lms_migration_retry_count';

	/**
	 * Migration status: not started.
	 *
	 * @since 4.17.0
	 * @var string
	 */
	public const STATUS_NOT_STARTED = 'not_started';

	/**
	 * Migration status: in progress.
	 *
	 * @since 4.17.0
	 * @var string
	 */
	public const STATUS_IN_PROGRESS = 'in_progress';

	/**
	 * Migration status: complete.
	 *
	 * @since 4.17.0
	 * @var string
	 */
	public const STATUS_COMPLETE = 'complete';

	/**
	 * Migration status: failed.
	 *
	 * @since 4.17.0
	 * @var string
	 */
	public const STATUS_FAILED = 'failed';

	/**
	 * Action_Scheduler instance.
	 *
	 * @var Action_Scheduler
	 */
	private $action_scheduler;

	/**
	 * Jobs to schedule.
	 *
	 * @var Migration_Job[]
	 */
	private $jobs = array();

	/**
	 * Number of errors already reported by each job in this request.
	 *
	 * @var array<string, int>
	 */
	private $reported_job_error_counts = array();

	/**
	 * Migration_Job_Scheduler constructor.
	 *
	 * @param Action_Scheduler $action_scheduler Action_Scheduler instance.
	 */
	public function __construct( Action_Scheduler $action_scheduler ) {
		$this->action_scheduler = $action_scheduler;
	}

	/**
	 * Initialize the migration job scheduler.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'action_scheduler_unexpected_shutdown', array( $this, 'collect_failed_job_errors' ), 10, 2 );
	}

	/**
	 * Register a job to be scheduled.
	 *
	 * @param Migration_Job $job The migration job.
	 */
	public function register_job( Migration_Job $job ): void {
		$this->jobs[ $job->get_name() ] = $job;

		add_action( $this->get_job_hook_name( $job ), array( $this, 'run_job' ) );
	}

	/**
	 * Schedule all jobs.
	 *
	 * @internal
	 *
	 * @since  4.17.0
	 * @throws \RuntimeException If no jobs to schedule.
	 */
	public function schedule(): void {
		if ( ! $this->jobs ) {
			throw new \RuntimeException( 'No jobs to schedule.' );
		}

		$first_job = reset( $this->jobs );

		$this->schedule_job( $first_job );
	}

	/**
	 * Check if the migration is complete.
	 *
	 * @internal
	 *
	 * @since 4.20.0
	 *
	 * @return bool
	 */
	public function is_complete(): bool {
		$status = get_option( self::STATUS_OPTION_NAME, self::STATUS_NOT_STARTED );

		return self::STATUS_COMPLETE === $status;
	}

	/**
	 * Check if the migration is failed.
	 *
	 * @internal
	 *
	 * @since 4.20.0
	 *
	 * @return bool
	 */
	public function is_failed(): bool {
		$status = get_option( self::STATUS_OPTION_NAME, self::STATUS_NOT_STARTED );

		return self::STATUS_FAILED === $status;
	}

	/**
	 * Check if the migration is in progress.
	 *
	 * @internal
	 *
	 * @since 4.20.0
	 *
	 * @return bool
	 */
	public function is_in_progress(): bool {
		$status = get_option( self::STATUS_OPTION_NAME, self::STATUS_NOT_STARTED );

		return self::STATUS_IN_PROGRESS === $status;
	}

	/**
	 * Get the retained unique migration errors.
	 *
	 * @internal
	 *
	 * @since 4.20.0
	 *
	 * @return array
	 */
	public function get_errors(): array {
		return $this->get_error_summary()['errors'];
	}

	/**
	 * Get the number of omitted migration error reports.
	 *
	 * @internal
	 * @since $$next-version$$
	 *
	 * @return int Omitted reports, which can include repeated errors across retries.
	 */
	public function get_omitted_error_count(): int {
		return $this->get_error_summary()['omitted'];
	}

	/**
	 * Read a bounded view of the stored summary without changing migration state.
	 *
	 * @internal
	 * @since $$next-version$$
	 *
	 * @return array{errors: array, omitted: int} Error details and omitted report count.
	 */
	public function get_error_summary(): array {
		return $this->prepare_error_summary( array() );
	}

	/**
	 * Combine stored and new reports into a bounded summary.
	 *
	 * @param array $new_errors Error reports from the current migration callback.
	 * @return array{errors: array, omitted: int} Error details and omitted report count.
	 */
	private function prepare_error_summary( array $new_errors ): array {
		$stored  = (array) get_option( self::ERRORS_OPTION_NAME, array() );
		$errors  = array_values( array_unique( array_merge( (array) ( $stored['errors'] ?? $stored ), $new_errors ) ) );
		$omitted = max( 0, (int) ( $stored['omitted'] ?? get_option( self::OMITTED_ERRORS_OPTION_NAME, 0 ) ) );

		return array(
			'errors'  => array_slice( $errors, 0, self::MAX_STORED_ERRORS ),
			'omitted' => $omitted + max( 0, count( $errors ) - self::MAX_STORED_ERRORS ),
		);
	}

	/**
	 * Schedule a job.
	 *
	 * @param Migration_Job $job The migration job.
	 */
	private function schedule_job( Migration_Job $job ): void {
		$this->action_scheduler->schedule_single_action(
			$this->get_job_hook_name( $job ),
			array( 'job_name' => $job->get_name() ),
			false
		);
	}

	/**
	 * Handle unexpected job error and add it to migration errors.
	 *
	 * @internal
	 *
	 * @access private
	 *
	 * @since 4.20.0
	 * @param string $action_id The action ID.
	 * @param array  $error     The error.
	 */
	public function collect_failed_job_errors( $action_id, $error ) {
		if ( ! $this->is_migration_action( $action_id ) ) {
			return;
		}

		$this->add_error( array( $error['message'] ) );

		// Don't retry if retries were already exhausted and migration was marked failed.
		$current_status = get_option( self::STATUS_OPTION_NAME, self::STATUS_NOT_STARTED );
		if ( self::STATUS_FAILED === $current_status ) {
			return;
		}

		$retry_count = (int) get_option( self::RETRY_COUNT_OPTION_NAME, 0 );

		/**
		 * Filter the maximum number of retry attempts for failed migrations.
		 *
		 * @since 4.26.0
		 *
		 * @param int $max_retries Maximum retry attempts. Default 3.
		 */
		$max_retries = (int) apply_filters( 'sensei_migration_max_retries', 3 );

		if ( $retry_count < $max_retries ) {
			update_option( self::RETRY_COUNT_OPTION_NAME, $retry_count + 1 );

			// Find the failed job and reschedule it.
			$job = $this->find_failed_job( $action_id );
			if ( $job ) {
				$this->schedule_job( $job );
			}
		} else {
			$this->complete( self::STATUS_FAILED );
		}
	}

	/**
	 * Check if the action is a migration action.
	 *
	 * @param string $action_id The action ID.
	 * @return bool
	 */
	private function is_migration_action( $action_id ): bool {
		return null !== $this->find_failed_job( $action_id );
	}

	/**
	 * Find the migration job associated with a failed action.
	 *
	 * @since 4.26.0
	 *
	 * @param string $action_id The action ID.
	 * @return Migration_Job|null
	 */
	private function find_failed_job( $action_id ): ?Migration_Job {
		$action_id = (string) $action_id;

		foreach ( $this->jobs as $job ) {
			$hook = $this->get_job_hook_name( $job );
			$args = array(
				'status' => 'failed',
				'hook'   => $hook,
			);

			$action_ids = $this->action_scheduler->get_scheduled_actions( $args, 'ids' );
			$action_ids = array_map( 'strval', $action_ids );

			if ( in_array( $action_id, $action_ids, true ) ) {
				return $job;
			}
		}

		return null;
	}

	/**
	 * Run the job.
	 *
	 * @internal
	 *
	 * @since 4.17.0
	 *
	 * @param string $job_name The job name.
	 */
	public function run_job( string $job_name ): void {
		if ( $this->is_first_run() ) {
			$this->start();
		}

		$job = $this->jobs[ $job_name ];

		/**
		 * Filter the time budget (in seconds) for each migration run.
		 *
		 * @since 4.26.0
		 *
		 * @param float $time_budget Time budget in seconds. Default 20.
		 */
		$time_budget = (float) apply_filters( 'sensei_migration_time_budget', 20.0 );
		$job->set_time_budget( $time_budget );

		$job->run();

		$job_errors = $job->get_errors();
		$errors     = array_slice( $job_errors, $this->reported_job_error_counts[ $job_name ] ?? 0 );
		// A CLI runner can reuse the job across callbacks, retaining errors from earlier batches.
		$this->reported_job_error_counts[ $job_name ] = count( $job_errors );
		if ( $errors ) {
			$this->add_error( $errors );
		}

		if ( $job->is_complete() ) {
			delete_option( self::RETRY_COUNT_OPTION_NAME );
			$next_job = $this->get_next_job( $job );
			if ( $next_job && Progress_Storage_Settings::is_sync_enabled() ) {
				$this->schedule_job( $next_job );
			} else {
				$this->complete( self::STATUS_COMPLETE );
				$this->log_migration_complete_event();
			}
		} else {
			$this->schedule_job( $job );
		}
	}

	/**
	 * Clear migration state.
	 *
	 * @internal
	 *
	 * @since 4.20.0
	 */
	public function clear_state(): void {
		delete_option( self::STATUS_OPTION_NAME );
		delete_option( self::STARTED_OPTION_NAME );
		delete_option( self::COMPLETED_OPTION_NAME );
		delete_option( self::ERRORS_OPTION_NAME );
		delete_option( self::OMITTED_ERRORS_OPTION_NAME );
		delete_option( Quiz_Migration::LAST_COMMENT_ID_OPTION_NAME );
		delete_option( Student_Progress_Migration::LAST_COMMENT_ID_OPTION_NAME );
		delete_option( self::RETRY_COUNT_OPTION_NAME );
		$this->reported_job_error_counts = array();
	}

	/**
	 * Get the next job.
	 *
	 * @param Migration_Job $job The migration job.
	 *
	 * @return Migration_Job|null
	 */
	private function get_next_job( Migration_Job $job ): ?Migration_Job {
		$job_names    = array_keys( $this->jobs );
		$position     = array_search( $job->get_name(), $job_names, true );
		$has_next_job = false !== $position && isset( $job_names[ $position + 1 ] );

		if ( ! $has_next_job ) {
			return null;
		}

		return $this->jobs[ $job_names[ $position + 1 ] ];
	}

	/**
	 * Get the hook name for the job.
	 *
	 * @param Migration_Job $job The migration job.
	 *
	 * @return string
	 */
	private function get_job_hook_name( Migration_Job $job ): string {
		return self::HOOK_NAMESPACE . $job->get_name();
	}

	/**
	 * Add errors to the migration errors.
	 *
	 * @param array $errors The errors to add.
	 */
	private function add_error( array $errors ) {
		// Store the sample and its count together.
		update_option( self::ERRORS_OPTION_NAME, $this->prepare_error_summary( $errors ), false );
	}

	/**
	 * Check if this is the first run of the job.
	 *
	 * @return bool
	 */
	private function is_first_run(): bool {
		$current = get_option( self::STATUS_OPTION_NAME, self::STATUS_NOT_STARTED );

		return self::STATUS_NOT_STARTED === $current;
	}

	/**
	 * Set start time.
	 */
	private function start(): void {
		update_option( self::STATUS_OPTION_NAME, self::STATUS_IN_PROGRESS );
		update_option( self::STARTED_OPTION_NAME, microtime( true ) );
		delete_option( self::COMPLETED_OPTION_NAME );
	}

	/**
	 * Set completion status and time.
	 *
	 * @param string $status The migration status.
	 */
	private function complete( string $status ): void {
		update_option( self::STATUS_OPTION_NAME, $status );
		update_option( self::COMPLETED_OPTION_NAME, microtime( true ) );
	}

	/**
	 * Log migration complete event.
	 */
	private function log_migration_complete_event() {
		$started   = get_option( self::STARTED_OPTION_NAME, 0 );
		$completed = get_option( self::COMPLETED_OPTION_NAME, 0 );
		$duration  = $completed - $started;
		$summary   = $this->get_error_summary();
		sensei_log_event(
			'hpps_migration_complete',
			array(
				'duration' => $duration,
				'errors'   => count( $summary['errors'] ) + $summary['omitted'],
			)
		);
	}
}
