<?php
/**
 * File containing the Answer_Interface.
 *
 * @package sensei
 */

namespace Sensei\Internal\Quiz_Submission\Answer\Models;

use DateTimeInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface for the answer models.
 *
 * @internal
 *
 * @since 4.18.0
 */
interface Answer_Interface {
	/**
	 * Get the answer ID.
	 *
	 * @internal
	 */
	public function get_id(): int;

	/**
	 * Get the submission ID.
	 *
	 * @internal
	 */
	public function get_submission_id(): int;

	/**
	 * Get the question ID.
	 *
	 * @internal
	 */
	public function get_question_id(): int;

	/**
	 * Get the answer value.
	 *
	 * @internal
	 */
	public function get_value(): string;

	/**
	 * Get the created date.
	 *
	 * @internal
	 */
	public function get_created_at(): DateTimeInterface;

	/**
	 * Get the updated date.
	 *
	 * @internal
	 */
	public function get_updated_at(): DateTimeInterface;
}
