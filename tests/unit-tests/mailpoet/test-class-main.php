<?php
/**
 * File with class for testing Sensei MailPoet.
 *
 * @package sensei-tests
 */

/**
 * Class for testing Sensei\Emails\MailPoet\Main class.
 *
 * @group Sensei MailPoet
 */
class Main_Test extends WP_UnitTestCase {
	use Sensei_Course_Enrolment_Manual_Test_Helpers;
	/**
	 * Factory object.
	 *
	 * @var Sensei_Factory
	 */
	protected $factory;

	/**
	 * Set up the test.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->factory = new Sensei_Factory();
		$mailpoet_api  = Sensei_MailPoet_API_Factory::MP();
		new Sensei\Emails\MailPoet\Main( $mailpoet_api );

		self::resetSiteWideLegacyEnrolmentFlag();
		self::resetCourseEnrolmentProviders();
		self::resetLegacyFilters();
		self::resetCourseEnrolmentManager();
	}

	/**
	 * Tests manual enrolment, we are not testing anything specific to the MailPoet API.
	 * This general test ensures the hook 'sensei_manual_enrolment_learner_enrolled' throws no error in the MailPoet class.
	 */
	public function testAddStudentSubscriber_StudentEnrolled_Success() {
		$provider   = $this->getManualEnrolmentProvider();
		$course_id  = $this->factory->course->create();
		$student_id = $this->factory->user->create();

		$this->assertFalse( $provider->is_enrolled( $student_id, $course_id ), 'Student should not be enrolled before we enrol them.' );

		$provider->enrol_learner( $student_id, $course_id );

		$this->assertTrue( $provider->is_enrolled( $student_id, $course_id ), 'Student should now be enrolled without any errors from the MailPoet class.' );

		$post      = get_post( $course_id );
		$list_name = Sensei\Emails\MailPoet\Repository::get_list_name( $post->post_title, $post->post_type );

		$mailpoet_api = Sensei_MailPoet_API_Factory::MP();
		$lists        = $mailpoet_api->getLists();
		$updated_list = array_column( $lists, null, 'name' );
		$this->assertArrayHasKey( $list_name, $updated_list );
		// Check that subscriber has been added.
		$list_id     = $updated_list[ $list_name ]['id'];
		$subscribers = $mailpoet_api->getSubscribers( array( 'listId' => $list_id ) );
		$this->assertCount( 1, $subscribers );
	}

	/**
	 * Tests manual unenrolment, we are not testing anything specific to the MailPoet API.
	 * This general test ensures the hook 'sensei_manual_enrolment_learner_withdrawn' throws no error in the MailPoet class.
	 */
	public function testRemoveStudentSubscribers_StudentUnenrolled_Success() {
		$provider   = $this->getManualEnrolmentProvider();
		$course_id  = $this->factory->course->create();
		$student_id = $this->factory->user->create();

		$this->directlyEnrolStudent( $student_id, $course_id );
		$this->assertTrue( $provider->is_enrolled( $student_id, $course_id ), 'Student should be enrolled after directly enrolling them.' );

		$provider->withdraw_learner( $student_id, $course_id );

		$this->assertFalse( $provider->is_enrolled( $student_id, $course_id ), 'Student should not be enrolled after withdrawing them from the course.' );
	}

	/**
	 * Tests adding and removing subscribers to/from MailPoet.
	 */
	public function testAddRemoveSubscribers_Success() {
		$course_id   = $this->factory->course->create();
		$student_id1 = $this->factory->user->create();
		$student_id2 = $this->factory->user->create();
		$post        = get_post( $course_id );
		$list_name   = Sensei\Emails\MailPoet\Repository::get_list_name( $post->post_title, $post->post_type );

		$mailpoet_api       = Sensei_MailPoet_API_Factory::MP();
		$sensei_mp_instance = Sensei\Emails\MailPoet\Main::get_instance( $mailpoet_api );
		$sensei_mp_instance->add_student_subscriber( $course_id, $student_id1 );

		// First check that the new course: course_id has been added as a list.
		$lists        = $mailpoet_api->getLists();
		$updated_list = array_column( $lists, null, 'name' );
		$this->assertArrayHasKey( $list_name, $updated_list );
		//Then check that subscriber has been added.
		$list_id     = $updated_list[ $list_name ]['id'];
		$subscribers = $mailpoet_api->getSubscribers( array( 'listId' => $list_id ) );
		$this->assertCount( 1, $subscribers );

		$sensei_mp_instance->add_student_subscriber( $course_id, $student_id2 );

		$subscribers = $mailpoet_api->getSubscribers( array( 'listId' => $list_id ) );
		$this->assertCount( 2, $subscribers );

		// Lastly check that a subscriber can be removed.
		$sensei_mp_instance->remove_student_subscribers( $course_id, array( $student_id1 ) );
		$subscribers = $mailpoet_api->getSubscribers( array( 'listId' => $list_id ) );
		$this->assertCount( 1, $subscribers );

		$sensei_mp_instance->remove_student_subscribers( $course_id, array( $student_id2 ) );
		$subscribers = $mailpoet_api->getSubscribers( array( 'listId' => $list_id ) );
		$this->assertCount( 0, $subscribers );
	}

	/**
	 * Tests syncing subscribers to/from MailPoet.
	 */
	public function testSyncSubscribers_StudentsAdded_Synced() {
		$course_id          = $this->factory->course->create();
		$post               = get_post( $course_id );
		$list_name          = Sensei\Emails\MailPoet\Repository::get_list_name( $post->post_title, $post->post_type );
		$mailpoet_api       = Sensei_MailPoet_API_Factory::MP();
		$sensei_mp_instance = Sensei\Emails\MailPoet\Main::get_instance( $mailpoet_api );

		// First add some subscribers(2) to the list for the course.
		$user_ids = $this->factory->user->create_many( 2 );
		$students = Sensei\Emails\MailPoet\Repository::user_objects_to_array( get_users( array( 'include' => $user_ids ) ) );
		foreach ( $students as $student ) {
			$sensei_mp_instance->add_student_subscriber( $course_id, $student['id'] );
		}
		// Check that we now have subscribers.
		$lists        = $mailpoet_api->getLists();
		$updated_list = array_column( $lists, null, 'name' );
		$list_id      = $updated_list[ $list_name ]['id'];
		$subscribers  = $mailpoet_api->getSubscribers( array( 'listId' => $list_id ) );
		$this->assertGreaterThan( 0, $subscribers );
		// now attempt to sync with 3 new students as subscribers.
		$other_user_ids = $this->factory->user->create_many( 3 );
		$other_students = Sensei\Emails\MailPoet\Repository::user_objects_to_array( get_users( array( 'include' => $other_user_ids ) ) );
		$sensei_mp_instance->sync_subscribers( $other_students, array(), $list_id );
		// Check that we now have 5 subscribers after sync.
		$subscribers = $mailpoet_api->getSubscribers( array( 'listId' => $list_id ) );
		$this->assertGreaterThan( 2, $subscribers );
	}

	public function testGetListId_ListSavedUnderCutName_RenamesAndReusesList() {
		/* Arrange. */
		$course_id          = $this->factory->course->create( array( 'post_title' => 'Renamed ' . str_repeat( 'a', 80 ) ) );
		$course             = get_post( $course_id );
		$legacy_name        = Sensei\Emails\MailPoet\Repository::get_legacy_list_names( $course->post_title, 'course' )[0];
		$mailpoet_api       = Sensei_MailPoet_API_Factory::MP();
		$legacy_list_id     = $this->addMailPoetList( $mailpoet_api, $legacy_name );
		$list_count         = count( $mailpoet_api->getLists() );
		$sensei_mp_instance = Sensei\Emails\MailPoet\Main::get_instance( $mailpoet_api );
		$mailpoet_lists     = $sensei_mp_instance->get_mailpoet_lists();

		/* Act. */
		$list_id = $sensei_mp_instance->get_list_id( $this->getSenseiList( $course ), $mailpoet_lists );

		/* Assert. */
		$lists     = array_column( $mailpoet_api->getLists(), null, 'name' );
		$list_name = Sensei\Emails\MailPoet\Repository::get_list_name( $course->post_title, 'course', $course_id );
		$this->assertSame( $legacy_list_id, $list_id, 'The list saved under the cut name should be reused.' );
		$this->assertSame( $legacy_list_id, $lists[ $list_name ]['id'], 'The list should be renamed to the new name.' );
		$this->assertArrayNotHasKey( $legacy_name, $lists, 'No list should be left under the cut name.' );
		$this->assertCount( $list_count, $mailpoet_api->getLists(), 'No new list should be created.' );
	}

	public function testGetListId_TwoCoursesShareListSavedUnderCutName_OnlyFirstReusesList() {
		/* Arrange. */
		$title              = 'Shared ' . str_repeat( 'b', 80 );
		$first_course       = get_post( $this->factory->course->create( array( 'post_title' => $title . ' one' ) ) );
		$second_course      = get_post( $this->factory->course->create( array( 'post_title' => $title . ' two' ) ) );
		$legacy_name        = Sensei\Emails\MailPoet\Repository::get_legacy_list_names( $first_course->post_title, 'course' )[0];
		$mailpoet_api       = Sensei_MailPoet_API_Factory::MP();
		$legacy_list_id     = $this->addMailPoetList( $mailpoet_api, $legacy_name );
		$sensei_mp_instance = Sensei\Emails\MailPoet\Main::get_instance( $mailpoet_api );
		$mailpoet_lists     = $sensei_mp_instance->get_mailpoet_lists();

		/* Act. */
		$first_list_id  = $sensei_mp_instance->get_list_id( $this->getSenseiList( $first_course ), $mailpoet_lists );
		$second_list_id = $sensei_mp_instance->get_list_id( $this->getSenseiList( $second_course ), $mailpoet_lists );

		/* Assert. */
		$this->assertSame( $legacy_list_id, $first_list_id, 'The first course should reuse the list saved under the cut name.' );
		$this->assertNotNull( $second_list_id, 'The second course should get a list.' );
		$this->assertNotEquals( $legacy_list_id, $second_list_id, 'The second course should get its own list.' );
	}

	public function testGetListId_CutNameUsedByCourseWithShortTitle_CreatesNewList() {
		/* Arrange. */
		$long_title         = 'Taken ' . str_repeat( 'c', 80 );
		$long_course        = get_post( $this->factory->course->create( array( 'post_title' => $long_title ) ) );
		$short_course       = get_post( $this->factory->course->create( array( 'post_title' => mb_substr( $long_title, 0, 71 ) ) ) );
		$short_list_name    = Sensei\Emails\MailPoet\Repository::get_list_name( $short_course->post_title, 'course', $short_course->ID );
		$mailpoet_api       = Sensei_MailPoet_API_Factory::MP();
		$short_list_id      = $this->addMailPoetList( $mailpoet_api, $short_list_name );
		$sensei_mp_instance = Sensei\Emails\MailPoet\Main::get_instance( $mailpoet_api );
		$mailpoet_lists     = $sensei_mp_instance->get_mailpoet_lists();

		/* Act. */
		$list_id = $sensei_mp_instance->get_list_id( $this->getSenseiList( $long_course ), $mailpoet_lists );

		/* Assert. */
		$lists = array_column( $mailpoet_api->getLists(), null, 'name' );
		$this->assertNotNull( $list_id, 'The long-titled course should get a list.' );
		$this->assertNotEquals( $short_list_id, $list_id, 'The long-titled course should not take the other course\'s list.' );
		$this->assertSame( $short_list_id, $lists[ $short_list_name ]['id'], 'The other course\'s list should keep its name.' );
	}

	/**
	 * Adds a list to the mocked MailPoet API.
	 *
	 * @param Sensei_MailPoetMockAPI_Test $mailpoet_api The mocked MailPoet API.
	 * @param string                      $name         The list name.
	 *
	 * @return string The list ID.
	 */
	private function addMailPoetList( $mailpoet_api, $name ) {
		$list_id               = wp_unique_id( 'list-' );
		$mailpoet_api->lists[] = array(
			'id'          => $list_id,
			'name'        => $name,
			'type'        => 'default',
			'description' => '',
			'subscribers' => array(),
		);

		return $list_id;
	}

	/**
	 * Gets a course in the format used for Sensei lists.
	 *
	 * @param WP_Post $course The course.
	 *
	 * @return array
	 */
	private function getSenseiList( $course ) {
		return array(
			'id'          => $course->ID,
			'post_type'   => $course->post_type,
			'name'        => $course->post_title,
			'description' => $course->post_excerpt,
		);
	}
}
