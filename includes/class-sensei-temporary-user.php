<?php
/**
 * Temporary User
 *
 * Handles operations related to allowing Temporary users take a course.
 *
 * @package Sensei\Frontend
 * @since   1.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Sensei Temporary User Class.
 *
 * @author  Automattic
 *
 * @since   4.11.0
 * @package Core
 */
class Sensei_Temporary_User {

	/**
	 * Initialize the hooks for hiding temporary users and roles.
	 *
	 * @since 4.11.0
	 */
	public static function init() {
		add_filter( 'editable_roles', [ static::class, 'filter_out_temporary_user_roles' ], 11 );
		add_filter( 'views_users', [ static::class, 'filter_out_temporary_user_role_tabs' ] );
		add_filter( 'pre_count_users', array( static::class, 'filter_out_temporary_users_from_count' ), 10, 3 );

		add_filter( 'pre_user_query', [ static::class, 'filter_out_temporary_users' ], 11 );
		add_filter( 'sensei_learners_query', [ static::class, 'filter_learners_query' ] );
		add_filter( 'sensei_count_statuses_args', [ static::class, 'filter_count_statuses' ] );
		add_filter( 'sensei_check_for_activity', [ static::class, 'filter_sensei_activity' ], 10, 2 );
		add_filter( 'pre_wp_mail', [ Sensei_Guest_User::class, 'skip_wp_mail' ], 10, 2 );
		add_filter( 'pre_wp_mail', [ Sensei_Preview_User::class, 'skip_wp_mail' ], 10, 2 );
	}

	/**
	 * Create a user without triggering user registration hooks.
	 *
	 * @param mixed $userdata wp_insert_user options.
	 *
	 * @return int|WP_Error
	 */
	public static function create_user( $userdata ) {

		remove_all_filters( 'user_register' );

		/*
		 * Workaround for MailPoet. If its default 'WordPress Users' list is active, all users will show up as subscribers,
		 * but at least with this the temporary users will start as 'Unsubscribed' instead of 'Unconfirmed', not counting
		 * towards the subscriber count of the plan. The subscribers will disappear when the temporary users are deleted.
		 *
		 */
		$_POST['mailpoet'] = [ 'subscribe_on_register_active' => true ];

		return wp_insert_user( $userdata );
	}

	/**
	 * Deletes a user.
	 *
	 * @param int $user_id User ID to delete.
	 *
	 * @return void
	 */
	public static function delete_user( int $user_id ): void {
		if ( is_multisite() ) {
			if ( ! function_exists( 'wpmu_delete_user' ) ) {
				require_once ABSPATH . '/wp-admin/includes/ms.php';
			}
			wpmu_delete_user( $user_id );
		} else {
			if ( ! function_exists( 'wp_delete_user' ) ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
			}
			wp_delete_user( $user_id );
		}
	}

	/**
	 * Remove guest users from user queries.
	 *
	 * @since 4.11.0
	 * @access private
	 *
	 * @param WP_User_Query $query The user query.
	 */
	public static function filter_out_temporary_users( WP_User_Query $query ) {
		global $wpdb;

		$query->query_where = str_replace(
			'WHERE 1=1',
			"WHERE 1=1 AND {$wpdb->users}.user_login NOT LIKE '" . Sensei_Guest_User::LOGIN_PREFIX . "%'
			AND {$wpdb->users}.user_login NOT LIKE '" . Sensei_Preview_User::LOGIN_PREFIX . "%'
			",
			$query->query_where
		);
	}

	/**
	 * Remove guest users from user queries.
	 *
	 * @since 4.11.0
	 * @access private
	 *
	 * @param string $query The user query.
	 */
	public static function filter_learners_query( $query ) {

		return str_replace(
			'WHERE 1=1',
			"WHERE 1=1 AND u.user_login NOT LIKE '" . Sensei_Guest_User::LOGIN_PREFIX . "%'
			AND u.user_login NOT LIKE '" . Sensei_Preview_User::LOGIN_PREFIX . "%'
			",
			$query
		);
	}

	/**
	 * Detect if the e-mail attributes relate to an e-mail from a temporary user.
	 *
	 * @access private
	 * @since  4.14.0
	 *
	 * @param array  $atts   Email attributes.
	 * @param string $email_domain The email domain to search for.
	 * @return boolean Whether to block the email or not.
	 */
	public static function should_block_email( $atts, $email_domain ) {
		$emails = $atts['to'];
		if ( ! is_array( $emails ) ) {
			$emails = explode( ',', $emails );
		}
		if ( ! empty( $atts['headers'] ) ) {
			$headers = $atts['headers'];
			if ( ! is_array( $headers ) ) {
				// Explode the headers out, so this function can take
				// both string headers and an array of headers.
				$temp_headers = explode( "\n", str_replace( "\r\n", "\n", $headers ) );
			} else {
				$temp_headers = $headers;
			}
			// If it's actually got contents.
			if ( ! empty( $temp_headers ) ) {
				foreach ( $temp_headers as $name => $content ) {
					if ( is_int( $name ) && str_contains( $content, ':' ) ) {
						list ( $name, $content) = explode( ':', trim( $content ), 2 );
					}

					// Cleanup crew.
					$name    = trim( $name );
					$content = trim( $content );

					if ( in_array( strtolower( $name ), [ 'from', 'cc', 'bcc', 'reply-to' ], true ) ) {
						$emails = array_merge( (array) $emails, explode( ',', $content ) );
					}
				}
			}
		}
		foreach ( $emails as $address ) {
			if ( preg_match( '/(.*)<(.+)>/', $address, $matches ) && count( $matches ) === 3 ) {
				$address = $matches[2];
			}
			if ( str_ends_with( $address, '@' . $email_domain ) ) {
				// If this is an e-mail address for a temporary user, don't send it.
				return true;
			}
		}
		return false;
	}

	/**
	 * Make sure temporary users are not counted.
	 * When the user has an ungraded quiz, they are still counted, since they will show up in the grading list, as per self::filter_sensei_activity.
	 *
	 * @since 4.11.0
	 * @access private
	 *
	 * @param array $args Original sensei_count_statuses arguments.
	 *
	 * @return array
	 */
	public static function filter_count_statuses( array $args ) {
		$args['exclude_user_login_prefixes'] = array_merge(
			$args['exclude_user_login_prefixes'] ?? array(),
			array(
				Sensei_Guest_User::LOGIN_PREFIX,
				Sensei_Preview_User::LOGIN_PREFIX,
			)
		);

		$args['include_statuses_override'] = array_merge(
			$args['include_statuses_override'] ?? array(),
			array( 'ungraded' )
		);

		return $args;
	}

	/**
	 * Filter out temporary users from grading lists, except when the lesson needs grading.
	 *
	 * @since 4.11.0
	 * @access private
	 *
	 * @param array $comments Sensei activity comments.
	 * @param array $args Original arguments for sensei_check_for_activity.
	 *
	 * @return array
	 */
	public static function filter_sensei_activity( $comments, $args ) {

		// Only filter when listing multiple users.
		if ( isset( $args['user_id'] ) || ! is_array( $comments ) ) {
			return $comments;
		}

		// Collect the user IDs that could be filtered out. Ungraded activity is always kept
		// (the user shows up in the grading list), so those users don't need to be checked.
		$user_ids = [];
		foreach ( $comments as $comment ) {
			if ( ! in_array( $comment->comment_approved, [ 'ungraded' ], true ) ) {
				$user_ids[] = (int) $comment->user_id;
			}
		}

		$temporary_user_ids = self::get_temporary_user_ids( array_unique( $user_ids ) );

		// Nothing to filter out.
		if ( empty( $temporary_user_ids ) ) {
			return $comments;
		}

		// Flip to a lookup set so membership checks are O(1) per comment.
		$temporary_user_id_set = array_flip( $temporary_user_ids );

		// Keep a comment when it is ungraded (the user needs to appear in the grading
		// list) or when it does not belong to a temporary user.
		return array_filter(
			$comments,
			function ( $comment ) use ( $temporary_user_id_set ) {
				return in_array( $comment->comment_approved, [ 'ungraded' ], true ) || ! isset( $temporary_user_id_set[ (int) $comment->user_id ] );
			}
		);
	}

	/**
	 * Filter out Guest Student role tab from Users page in Settings.
	 *
	 * @since 4.11.0
	 * @access private
	 *
	 * @param array $views List of tabs.
	 */
	public static function filter_out_temporary_user_role_tabs( $views ) {
		unset( $views[ Sensei_Guest_User::ROLE ] );
		unset( $views[ Sensei_Preview_User::ROLE ] );
		return $views;
	}

	/**
	 * Leave temporary users out of the user totals on the Users screen.
	 *
	 * @since $$next-version$$
	 * @access private
	 *
	 * @psalm-suppress ArgumentTypeCoercion -- WordPress passes one of the strategies count_users() accepts.
	 *
	 * @param array|null $result   User counts set by an earlier filter, or null.
	 * @param string     $strategy Strategy used to count the users.
	 * @param int|null   $site_id  Site ID to count users for.
	 *
	 * @return array|null
	 */
	public static function filter_out_temporary_users_from_count( $result, $strategy, $site_id ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( null !== $result || ! $screen || 'users' !== $screen->id ) {
			return $result;
		}

		// Unhooked while counting so count_users() runs its own queries instead of calling back here.
		remove_filter( 'pre_count_users', array( static::class, 'filter_out_temporary_users_from_count' ), 10 );
		$counts = count_users( $strategy, $site_id );
		add_filter( 'pre_count_users', array( static::class, 'filter_out_temporary_users_from_count' ), 10, 3 );

		foreach ( array( Sensei_Guest_User::ROLE, Sensei_Preview_User::ROLE ) as $role ) {
			$counts['total_users'] -= $counts['avail_roles'][ $role ] ?? 0;
			unset( $counts['avail_roles'][ $role ] );
		}

		return $counts;
	}

	/**
	 * Remove Guest Student role from showing up Settings.
	 *
	 * @since 4.11.0
	 * @access private
	 *
	 * @param array $roles List of roles.
	 */
	public static function filter_out_temporary_user_roles( $roles ) {
		unset( $roles[ Sensei_Guest_User::ROLE ] );
		unset( $roles[ Sensei_Preview_User::ROLE ] );
		return $roles;
	}

	/**
	 * Retrieve list of users without filtering out temporary users.
	 *
	 * @see get_users
	 *
	 * @param array $args Get users parameters.
	 *
	 * @return array List of users.
	 */
	public static function get_all_users( $args = array() ) {
		remove_filter( 'pre_user_query', [ static::class, 'filter_out_temporary_users' ], 11 );
		$users = get_users( $args );
		add_filter( 'pre_user_query', [ static::class, 'filter_out_temporary_users' ], 11 );

		return $users;
	}

	/**
	 * Get the subset of the given user IDs that belong to temporary (guest or preview) users.
	 *
	 * Temporary users are identified by their login prefix in a single query. This avoids
	 * loading a full user object (and all of its meta) for every activity comment, which can
	 * exhaust memory on courses with many students.
	 *
	 * @param int[] $user_ids User IDs to check.
	 *
	 * @return int[] The temporary user IDs among the given user IDs.
	 */
	private static function get_temporary_user_ids( array $user_ids ) {
		global $wpdb;

		if ( empty( $user_ids ) ) {
			return [];
		}

		$user_ids     = array_map( 'intval', $user_ids );
		$placeholders = implode( ',', array_fill( 0, count( $user_ids ), '%d' ) );

		$guest_prefix   = $wpdb->esc_like( Sensei_Guest_User::LOGIN_PREFIX ) . '%';
		$preview_prefix = $wpdb->esc_like( Sensei_Preview_User::LOGIN_PREFIX ) . '%';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Lightweight lookup; $placeholders is a list of %d placeholders created dynamically.
		$temporary_user_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->users} WHERE ID IN ( {$placeholders} ) AND ( user_login LIKE %s OR user_login LIKE %s )",
				array_merge( $user_ids, [ $guest_prefix, $preview_prefix ] )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		return array_map( 'intval', $temporary_user_ids );
	}
}
