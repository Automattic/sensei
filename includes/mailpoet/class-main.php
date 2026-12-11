<?php
/**
 * File containing the class Sensei_MailPoet.
 *
 * @package sensei
 */

namespace Sensei\Emails\MailPoet;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( \MailPoet\API\API::class ) ) {
	return;
}

/**
 * MailPoet integration class.
 *
 * Handles the integration with the MailPoet plugin,
 * creates a list for each course and group, adds enrolled students.
 *
 * @since 4.13.0
 */
class Main {

	/**
	 * MailPoet API handle.
	 *
	 * @var object
	 */
	private $mailpoet_api;

	/**
	 * Instance of the current handler.
	 *
	 * @var Sensei_MailPoet
	 */
	private static $instance;

	/**
	 * A list of Sensei Courses and Groups.
	 *
	 * @var array
	 */
	private $sensei_lists;

	/**
	 * All lists on MailPoet.
	 *
	 * @var array
	 */
	private $mail_poet_lists;

	/**
	 * Constructor
	 *
	 * @since 4.13.0
	 * @param object $mailpoet_api MailPoet API handle.
	 */
	public function __construct( $mailpoet_api ) {
		$this->mailpoet_api = $mailpoet_api;
		if ( $this->mailpoet_api->isSetupComplete() ) {
			add_action( 'wp_loaded', array( $this, 'maybe_schedule_sync_job' ) );
			/**
			 * Schedule job to synchronise students in courses and groups with MailPoet subscribers list.
			 *
			 * @hook  sensei_email_mailpoet_sync_subscribers
			 * @since 4.13.0
			 */
			add_action( 'sensei_email_mailpoet_sync_subscribers', array( $this, 'schedule_sync_job' ) );
			register_deactivation_hook( SENSEI_LMS_PLUGIN_FILE, array( $this, 'deactivate_sync_job' ) );
			register_deactivation_hook( WP_PLUGIN_DIR . '/mailpoet/mailpoet.php', array( $this, 'deactivate_sync_job' ) );

			add_action( 'sensei_pro_student_groups_group_student_added', array( $this, 'add_student_subscriber' ), 10, 2 );
			add_action( 'sensei_pro_student_groups_group_students_removed', array( $this, 'remove_student_subscribers' ), 10, 2 );

			add_action( 'sensei_course_enrolment_status_changed', array( $this, 'maybe_add_student_course_subscriber' ), 10, 3 );
			add_action( 'sensei_admin_enrol_user', array( $this, 'add_student_subscriber' ), 10, 2 );
			add_action( 'sensei_manual_enrolment_learner_enrolled', array( $this, 'add_student_course_subscriber' ), 10, 2 );
			add_action( 'sensei_manual_enrolment_learner_withdrawn', array( $this, 'remove_student_course_subscriber' ), 10, 2 );
		}
	}

	/**
	 * Get the instance of the class.
	 *
	 * @param object $mailpoet_api MailPoet API handle.
	 *
	 * @return Sensei_MailPoet
	 */
	public static function get_instance( $mailpoet_api = null ) {
		if ( is_null( $mailpoet_api ) && class_exists( \MailPoet\API\API::class ) ) {
			$mailpoet_api = \MailPoet\API\API::MP( 'v1' );
		}
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self( $mailpoet_api );
		}

		return self::$instance;
	}

	/**
	 * Determines whether to attach job to cron.
	 *
	 * @since 4.13.0
	 *
	 * @access private
	 * @return void
	 */
	public function maybe_schedule_sync_job() {
		if ( ! wp_next_scheduled( 'sensei_email_mailpoet_sync_subscribers' ) ) {
			wp_schedule_event( time(), 'daily', 'sensei_email_mailpoet_sync_subscribers' );
		}
	}

	/**
	 * Attach job to cron.
	 *
	 * @since 4.13.0
	 *
	 * @access private
	 * @return void
	 */
	public function schedule_sync_job() {
		\Sensei_Scheduler::instance()->schedule_job( new Sync_Job() );
	}

	/**
	 * Remove MailPoet sync cron job when MailPoet plugin is uninstalled.
	 *
	 * @since 4.13.0
	 *
	 * @return void
	 */
	public function deactivate_sync_job() {
		$timestamp = wp_next_scheduled( 'sensei_email_mailpoet_sync_subscribers' );
		wp_unschedule_event( $timestamp, 'sensei_email_mailpoet_sync_subscribers' );
	}

	/**
	 * Get all groups and courses in Sensei.
	 *
	 * @since 4.13.0
	 *
	 * @return array
	 */
	public function get_sensei_lists() {
		if ( empty( $this->sensei_lists ) ) {
			$this->sensei_lists = Repository::fetch_sensei_lists();
		}

		return $this->sensei_lists;
	}

	/**
	 * Get all lists in MailPoet and use list name as index for easy local searching.
	 *
	 * @since 4.13.0
	 *
	 * @return array
	 */
	public function get_mailpoet_lists() {
		$lists                 = $this->mailpoet_api->getLists();
		$this->mail_poet_lists = array_column( $lists, null, 'name' );
		return $this->mail_poet_lists;
	}

	/**
	 * Add students as subscribers to lists on MailPoet for courses/groups.
	 *
	 * @since 4.13.0
	 * @param array      $students A list of students belonging to this group/course.
	 * @param string|int $list_id ID of the list on MailPoet.
	 *
	 * @return void
	 */
	public function add_subscribers( $students, $list_id ) {
		$options = array(
			'send_confirmation_email'      => false,
			'schedule_welcome_email'       => false,
			'skip_subscriber_notification' => true,
		);
		foreach ( $students as $student ) {
			$subscriber_data = array(
				'email'      => $student['email'],
				'first_name' => $student['display_name'],
			);

			try {
				// All WordPress users are already on a list 'WordPress Users' on MailPoet.
				$mp_subscriber = $this->mailpoet_api->getSubscriber( $student['email'] );
				$this->mailpoet_api->subscribeToList( $mp_subscriber['id'], $list_id, $options );
			} catch ( \MailPoet\API\MP\v1\APIException $exception ) {
				if ( 4 === $exception->getCode() ) {
					// subscriber does not exist.
					$this->mailpoet_api->addSubscriber( $subscriber_data, array( $list_id ), $options );
				}
			}
		}
	}

	/**
	 * Remove students as subscribers from lists on MailPoet for courses/groups.
	 *
	 * @since 4.13.0
	 * @param array      $subscribers A list of students to remove.
	 * @param string|int $list_id ID of the list on MailPoet.
	 *
	 * @return void
	 */
	public function remove_subscribers( $subscribers, $list_id ) {
		foreach ( $subscribers as $subscriber ) {
			try {
				$mp_subscriber = $this->mailpoet_api->getSubscriber( $subscriber['email'] );
				$this->mailpoet_api->unsubscribeFromList( $mp_subscriber['id'], $list_id );
			} catch ( \MailPoet\API\MP\v1\APIException $exception ) {
				continue;
			}
		}
	}

	/**
	 * Creates a Sensei LMS MailPoet list with name and description.
	 *
	 * @since 4.13.0
	 * @param string $list_name The name of the list.
	 * @param string $list_description The description of the list.
	 *
	 * @return int|string|null
	 */
	public function create_list( $list_name, $list_description ) {
		$new_list = array(
			'name'        => $list_name,
			'description' => $list_description,
		);
		try {
			$new_list = $this->mailpoet_api->addList( $new_list );
			return $new_list['id'];
		} catch ( \MailPoet\API\MP\v1\APIException $exception ) {
			// see https://github.com/mailpoet/mailpoet/blob/trunk/doc/api_methods/AddList.md#error-handling.
			return null;
		}
	}

	/**
	 * Gets the ID of the MailPoet list for a course or group, creating the list if it doesn't exist.
	 *
	 * A list saved under a name the database cut, before list names were shortened, is renamed
	 * and reused, so it keeps its ID and the campaigns and forms that use it.
	 *
	 * @since $$next-version$$
	 *
	 * @param array $sensei_list    The course or group, with `id`, `name`, `post_type` and `description` keys.
	 * @param array $mailpoet_lists MailPoet lists indexed by name, as returned by get_mailpoet_lists().
	 *                              Updated when a list is renamed or created.
	 * @param bool  $create         Optional. Whether to create the list if it doesn't exist. Default true.
	 *
	 * @return int|string|null The list ID, or null if there is no list.
	 */
	public function get_list_id( $sensei_list, &$mailpoet_lists, $create = true ) {
		$list_name = Repository::get_list_name( $sensei_list['name'], $sensei_list['post_type'], $sensei_list['id'] );

		if ( array_key_exists( $list_name, $mailpoet_lists ) ) {
			return $mailpoet_lists[ $list_name ]['id'];
		}

		$legacy_list = $this->find_legacy_list( $sensei_list, $mailpoet_lists );

		if ( $legacy_list && $this->rename_list( $legacy_list, $list_name ) ) {
			unset( $mailpoet_lists[ $legacy_list['name'] ] );
			$legacy_list['name']          = $list_name;
			$mailpoet_lists[ $list_name ] = $legacy_list;

			return $legacy_list['id'];
		}

		if ( ! $create ) {
			return $legacy_list ? $legacy_list['id'] : null;
		}

		$mp_list_id = $this->create_list( $list_name, $sensei_list['description'] );

		if ( null !== $mp_list_id ) {
			$mailpoet_lists[ $list_name ] = array(
				'id'   => $mp_list_id,
				'name' => $list_name,
			);
		}

		return $mp_list_id;
	}

	/**
	 * Finds a list saved under a name the database cut, before list names were shortened.
	 *
	 * @since $$next-version$$
	 *
	 * @param array $sensei_list    The course or group.
	 * @param array $mailpoet_lists MailPoet lists indexed by name.
	 *
	 * @return array|null The MailPoet list, or null if there isn't one.
	 */
	private function find_legacy_list( $sensei_list, $mailpoet_lists ) {
		foreach ( Repository::get_legacy_list_names( $sensei_list['name'], $sensei_list['post_type'] ) as $legacy_name ) {
			if ( ! array_key_exists( $legacy_name, $mailpoet_lists ) ) {
				continue;
			}

			// A course or group whose list name fits can have the same name, so don't take its list.
			if ( in_array( $legacy_name, $this->get_sensei_list_names(), true ) ) {
				continue;
			}

			return $mailpoet_lists[ $legacy_name ];
		}

		return null;
	}

	/**
	 * Gets the current list names of all courses and groups.
	 *
	 * @since $$next-version$$
	 *
	 * @return string[]
	 */
	private function get_sensei_list_names() {
		return array_map(
			static function ( $sensei_list ) {
				return Repository::get_list_name( $sensei_list['name'], $sensei_list['post_type'], $sensei_list['id'] );
			},
			Repository::fetch_sensei_lists()
		);
	}

	/**
	 * Renames a MailPoet list, keeping its ID and description.
	 *
	 * @since $$next-version$$
	 *
	 * @param array  $mailpoet_list The MailPoet list.
	 * @param string $list_name     The new name.
	 *
	 * @return bool Whether the list was renamed.
	 */
	private function rename_list( $mailpoet_list, $list_name ) {
		// MailPoet versions before updateList() was added can't rename lists.
		if ( ! method_exists( $this->mailpoet_api, 'updateList' ) ) {
			return false;
		}

		try {
			$this->mailpoet_api->updateList(
				array(
					'id'          => $mailpoet_list['id'],
					'name'        => $list_name,
					'description' => $mailpoet_list['description'] ?? '',
				)
			);
		} catch ( \Exception $exception ) {
			return false;
		}

		return true;
	}

	/**
	 * Gets a course or group in the format used for Sensei lists.
	 *
	 * @since $$next-version$$
	 *
	 * @param \WP_Post $post The course or group.
	 *
	 * @return array
	 */
	private function get_sensei_list( $post ) {
		return array(
			'id'          => $post->ID,
			'post_type'   => $post->post_type,
			'name'        => $post->post_title,
			'description' => $post->post_excerpt,
		);
	}

	/**
	 * Add a student as a subscriber to a list on MailPoet for a course or group.
	 * If the list does not exist, it will be created.
	 *
	 * @param int $post_id Post ID.
	 * @param int $user_id User ID.
	 *
	 * @access private
	 * @return void
	 */
	public function add_student_subscriber( $post_id, $user_id ) {
		$student = get_user_by( 'id', $user_id );
		$post    = get_post( $post_id );
		if ( ! $student || ! $post ) {
			return;
		}

		$mailpoet_lists = $this->get_mailpoet_lists();
		$mp_list_id     = $this->get_list_id( $this->get_sensei_list( $post ), $mailpoet_lists );
		if ( null !== $mp_list_id ) {
			$students = array(
				array(
					'id'            => $student->ID,
					'email'         => strtolower( $student->user_email ),
					'display_name'  => $student->display_name,
					'wp_user_login' => $student->user_nicename,
				),
			);
			$this->add_subscribers( $students, $mp_list_id );
		}
	}

	/**
	 * Remove students as subscribers from lists on MailPoet for courses/groups.
	 * This function is used when a student is removed from a group or course.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $user_ids Array of User IDs.
	 *
	 * @access private
	 * @return void
	 */
	public function remove_student_subscribers( $post_id, $user_ids ) {
		$students = get_users( array( 'include' => $user_ids ) );
		$post     = get_post( $post_id );
		if ( ! $students || ! $post ) {
			return;
		}

		$mailpoet_lists = $this->get_mailpoet_lists();
		$mp_list_id     = $this->get_list_id( $this->get_sensei_list( $post ), $mailpoet_lists, false );
		if ( null !== $mp_list_id ) {
			$students = Repository::user_objects_to_array( $students );
			$this->remove_subscribers( $students, $mp_list_id );
		}
	}

	/**
	 * Decides whether to add or remove a student as subscriber to a course list on MailPoet. A proxy to SenseiMailPoet::add_student_subscriber and SenseiMailPoet::remove_student_subscribers.
	 *
	 * @param int  $user_id User ID.
	 * @param int  $course_id Post ID.
	 * @param bool $is_enrolled Enrollment status.
	 *
	 * @access private
	 * @return void
	 */
	public function maybe_add_student_course_subscriber( $user_id, $course_id, $is_enrolled ) {
		if ( $is_enrolled ) {
			$this->add_student_subscriber( $course_id, $user_id );
		} else {
			$this->remove_student_subscribers( $course_id, array( $user_id ) );
		}
	}

	/**
	 * Remove student as subscriber to a course list on MailPoet. A proxy to SenseiMailPoet::remove_student_subscribers.
	 *
	 * @param int $user_id User ID.
	 * @param int $course_id Post ID.
	 *
	 * @access private
	 * @return void
	 */
	public function remove_student_course_subscriber( $user_id, $course_id ) {
		$this->remove_student_subscribers( $course_id, array( $user_id ) );
	}

	/**
	 * Add student as subscriber to a course list on MailPoet. A proxy to SenseiMailPoet::add_student_subscriber.
	 *
	 * @param int $user_id User ID.
	 * @param int $course_id Post ID.
	 *
	 * @access private
	 * @return void
	 */
	public function add_student_course_subscriber( $user_id, $course_id ) {
		$this->add_student_subscriber( $course_id, $user_id );
	}

	/**
	 * Get subscribers of a MailPoet list.
	 * Returns null if the list does not exist.
	 *
	 * @since 4.13.0
	 * @param int $mp_list_id MailPoet list ID.
	 *
	 * @return array
	 */
	public function get_mailpoet_subscribers( $mp_list_id ) {
		try {
			return $this->mailpoet_api->getSubscribers( array( 'listId' => (int) $mp_list_id ) );
		} catch ( \MailPoet\API\MP\v1\APIException $exception ) {
			return array();
		}
	}

	/**
	 * Figure out which subscribers to add and remove from lists on MailPoet for courses/groups.
	 *
	 * @since 4.13.0
	 * @param array      $students A list of students belonging to this group/course list.
	 * @param array      $subscribers A list of subscribers already on MailPoet.
	 * @param string|int $list_id ID of the list on MailPoet.
	 *
	 * @return void
	 */
	public function sync_subscribers( $students, $subscribers, $list_id ) {
		$options = array(
			'send_confirmation_email'      => false,
			'schedule_welcome_email'       => false,
			'skip_subscriber_notification' => true,
		);
		foreach ( $students as $student ) {
			if ( ! array_key_exists( $student['email'], $subscribers ) ) {
				$mp_subscriber = $this->mailpoet_api->getSubscriber( $student['email'] );
				if ( ! empty( $mp_subscriber['id'] ) ) {
					$this->mailpoet_api->subscribeToList( $mp_subscriber['id'], $list_id, $options );
				}
			}
		}
		foreach ( $subscribers as $subscriber ) {
			if ( ! array_key_exists( $subscriber['email'], $students ) ) {
				$mp_subscriber = $this->mailpoet_api->getSubscriber( $subscriber['email'] );
				if ( ! empty( $mp_subscriber['id'] ) ) {
					$this->mailpoet_api->unsubscribeFromList( $mp_subscriber['id'], $list_id );
				}
			}
		}
	}
}
