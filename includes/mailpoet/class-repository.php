<?php
/**
 * File containing the class Sensei_MailPoet_Repository.
 *
 * @package sensei
 */

namespace Sensei\Emails\MailPoet;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Some Helper methods to fetch Sensei data: courses, groups and students.
 *
 * @since 4.13.0
 */
class Repository {
	/**
	 * Maximum length of a MailPoet list name.
	 *
	 * Matches the length of the `name` column in MailPoet's segments table.
	 *
	 * @since $$next-version$$
	 *
	 * @var int
	 */
	const LIST_NAME_MAX_LENGTH = 90;

	/**
	 * Get all enrolled students in a course or group.
	 *
	 * @since 4.13.0
	 * @param int    $id The post ID.
	 * @param string $post_type The post type.
	 *
	 * @return array
	 */
	public static function get_students( $id, $post_type ) {
		global $wpdb;
		if ( 'group' === $post_type ) {
			if ( class_exists( 'Sensei_Pro_Student_Groups\Repositories\Group_Student_Repository', true ) ) {
				$group_student_repo = new \Sensei_Pro_Student_Groups\Repositories\Group_Student_Repository( $wpdb );
				$student_ids        = $group_student_repo->find_group_students( $id );
			}
		}
		if ( 'course' === $post_type ) {
			$students    = get_comments(
				array(
					'post_id' => $id,
					'type'    => 'sensei_course_status',
					'status'  => 'any',
				)
			);
			$student_ids = array_map(
				static function ( $student ) {
					return $student->user_id;
				},
				$students
			);
		}
		if ( ! $student_ids ) {
			return array();
		}

		$args  = array(
			'include' => $student_ids,
			'fields'  => array( 'ID', 'user_email', 'display_name', 'user_nicename' ),
		);
		$users = get_users( $args );
		return self::user_objects_to_array( $users );
	}

	/**
	 * Generates a Sensei LMS prefixed name for a MailPoet list.
	 *
	 * @since 4.13.0
	 * @since $$next-version$$ Shortens the name to fit MailPoet's list name length, and added the `$post_id` parameter.
	 * @param string $name The name of the course or group.
	 * @param string $post_type The post type: course or group.
	 * @param int    $post_id Optional. The ID of the course or group, added to shortened names to keep them unique.
	 *
	 * @return string
	 */
	public static function get_list_name( $name, $post_type, $post_id = 0 ) {
		$list_name = self::get_full_list_name( $name, $post_type );

		if ( mb_strlen( $list_name, 'UTF-8' ) <= self::LIST_NAME_MAX_LENGTH ) {
			return $list_name;
		}

		/*
		 * The database cuts longer names when MailPoet saves the list, so the full name would never
		 * match the saved list and the sync would try to create it again. Shortened names can be the
		 * same for different courses or groups, so the ID is added to keep their lists separate.
		 */
		$suffix = $post_id ? sprintf( ' (#%d)', $post_id ) : '';

		// MailPoet trims list names, so trim too in case the cut ends on a space.
		return rtrim( mb_substr( $list_name, 0, self::LIST_NAME_MAX_LENGTH - mb_strlen( $suffix, 'UTF-8' ), 'UTF-8' ) ) . $suffix;
	}

	/**
	 * Gets the names a list may have been saved under before list names were shortened.
	 *
	 * Before that, the database cut names longer than the limit when MailPoet saved the list.
	 * The cut can end on a space, so the name is returned both as cut and trimmed.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $name The name of the course or group.
	 * @param string $post_type The post type: course or group.
	 *
	 * @return string[] The old names, or an empty array if the name fits within the limit.
	 */
	public static function get_legacy_list_names( $name, $post_type ) {
		$list_name = self::get_full_list_name( $name, $post_type );

		if ( mb_strlen( $list_name, 'UTF-8' ) <= self::LIST_NAME_MAX_LENGTH ) {
			return array();
		}

		$cut_name = mb_substr( $list_name, 0, self::LIST_NAME_MAX_LENGTH, 'UTF-8' );

		return array_values( array_unique( array( $cut_name, rtrim( $cut_name ) ) ) );
	}

	/**
	 * Generates the full Sensei LMS prefixed name for a MailPoet list, without shortening it.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $name The name of the course or group.
	 * @param string $post_type The post type: course or group.
	 *
	 * @return string
	 */
	private static function get_full_list_name( $name, $post_type ) {
		$singular_name = get_post_type_object( $post_type )->labels->singular_name ?? ucfirst( $post_type );

		// translators: Placeholder is the post type singular name: Course or Group. The second placeholder is the Course or Group name.
		return sprintf( __( 'Sensei LMS %1$s: %2$s', 'sensei-lms' ), $singular_name, $name );
	}

	/**
	 * Get all groups and courses in Sensei.
	 *
	 * @since 4.13.0
	 *
	 * @return array
	 */
	public static function fetch_sensei_lists() {
		$args = array(
			'post_type'        => array( 'group', 'course' ),
			'posts_per_page'   => -1,
			'orderby'          => 'title',
			'order'            => 'ASC',
			'post_status'      => 'any',
			'suppress_filters' => 0,
		);

		$wp_query_obj = new \WP_Query( $args );
		return array_map(
			static function ( $post ) {
				return array(
					'id'          => $post->ID,
					'post_type'   => $post->post_type,
					'name'        => $post->post_title,
					'description' => $post->post_excerpt,
				);
			},
			$wp_query_obj->posts ?? array()
		);
	}

	/**
	 * Convert array of user objects to array of arrays.
	 *
	 * @since 4.13.0
	 * @param array $users Array of user objects.
	 *
	 * @return array Array of user arrays.
	 */
	public static function user_objects_to_array( $users ) {
		return array_map(
			static function ( $user ) {
				return array(
					'id'            => $user->ID,
					'email'         => strtolower( $user->user_email ),
					'display_name'  => $user->display_name,
					'wp_user_login' => $user->user_nicename,
				);
			},
			$users
		);
	}
}
