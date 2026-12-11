<?php
/**
 * File with class for testing Sensei MailPoet integration.
 *
 * @package sensei-tests
 */

/**
 * Class for testing Sensei\Emails\MailPoet\Repository class.
 *
 * @group Sensei MailPoet
 */
class Repository_Test extends WP_UnitTestCase {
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
	}

	/**
	 * Tests adding and removing subscribers to/from MailPoet.
	 */
	public function testGetStudents_Enrolled_IsArray() {
		$provider  = $this->getManualEnrolmentProvider();
		$course_id = $this->factory->course->create();
		$user_id   = $this->factory->user->create();

		$provider->enrol_learner( $user_id, $course_id );
		$students = Sensei\Emails\MailPoet\Repository::get_students( $course_id, 'course' );

		foreach ( $students as $student ) {
			$this->assertIsArray( $student );
		}
	}

	/**
	 * Tests generating a prefixed list name from a course title that fits the length MailPoet can store.
	 *
	 * @covers \Sensei\Emails\MailPoet\Repository::get_list_name
	 * @dataProvider providerGetListName_CourseTitleGiven_ReturnsListName
	 *
	 * @param string $course_title  The course title.
	 * @param string $expected_name The expected list name.
	 */
	public function testGetListName_CourseTitleGiven_ReturnsListName( $course_title, $expected_name ) {
		$list_name = Sensei\Emails\MailPoet\Repository::get_list_name( $course_title, 'course', 123 );

		self::assertSame( $expected_name, $list_name );
	}

	/**
	 * Data provider for testGetListName_CourseTitleGiven_ReturnsListName.
	 *
	 * The "Sensei LMS Course: " prefix is 19 characters, leaving 71 for the title. A shortened
	 * name ends with the 7-character " (#123)" ID suffix, leaving 64 for the title.
	 *
	 * @return array
	 */
	public function providerGetListName_CourseTitleGiven_ReturnsListName(): array {
		return array(
			'short title'          => array(
				'Life 101',
				'Sensei LMS Course: Life 101',
			),
			'exact limit'          => array(
				str_repeat( 'a', 71 ),
				'Sensei LMS Course: ' . str_repeat( 'a', 71 ),
			),
			'over limit'           => array(
				str_repeat( 'a', 72 ),
				'Sensei LMS Course: ' . str_repeat( 'a', 64 ) . ' (#123)',
			),
			'trailing space'       => array(
				str_repeat( 'a', 63 ) . ' bbbbbbbbbb',
				'Sensei LMS Course: ' . str_repeat( 'a', 63 ) . ' (#123)',
			),
			'multibyte characters' => array(
				str_repeat( 'é', 72 ),
				'Sensei LMS Course: ' . str_repeat( 'é', 64 ) . ' (#123)',
			),
		);
	}

	/**
	 * Tests getting the names a list may have been saved under before list names were shortened.
	 *
	 * @covers \Sensei\Emails\MailPoet\Repository::get_legacy_list_names
	 * @dataProvider providerGetLegacyListNames_CourseTitleGiven_ReturnsLegacyNames
	 *
	 * @param string   $course_title   The course title.
	 * @param string[] $expected_names The expected legacy names.
	 */
	public function testGetLegacyListNames_CourseTitleGiven_ReturnsLegacyNames( $course_title, $expected_names ) {
		$legacy_names = Sensei\Emails\MailPoet\Repository::get_legacy_list_names( $course_title, 'course' );

		self::assertSame( $expected_names, $legacy_names );
	}

	/**
	 * Data provider for testGetLegacyListNames_CourseTitleGiven_ReturnsLegacyNames.
	 *
	 * @return array
	 */
	public function providerGetLegacyListNames_CourseTitleGiven_ReturnsLegacyNames(): array {
		return array(
			'exact limit'    => array(
				str_repeat( 'a', 71 ),
				array(),
			),
			'over limit'     => array(
				str_repeat( 'a', 72 ),
				array( 'Sensei LMS Course: ' . str_repeat( 'a', 71 ) ),
			),
			'trailing space' => array(
				str_repeat( 'a', 70 ) . ' bbbbbbbbbb',
				array(
					'Sensei LMS Course: ' . str_repeat( 'a', 70 ) . ' ',
					'Sensei LMS Course: ' . str_repeat( 'a', 70 ),
				),
			),
		);
	}

	/**
	 * Tests fetching all Sensei lists which are courses (and groups).
	 */
	public function testFetchSenseiLists_Courses() {
		$this->factory->course->create_many( 4 );

		$lists = Sensei\Emails\MailPoet\Repository::fetch_sensei_lists();

		$this->assertCount( 4, $lists );
		foreach ( $lists as $item ) {
			$this->assertIsArray( $item );
		}
	}

	/**
	 * Tests fetching all Sensei lists which are courses (and groups).
	 */
	public function testUserObjectsToArray_Success() {
		$user_ids = $this->factory->user->create_many( 3 );
		$users    = get_users( array( 'userIds' => $user_ids ) );

		$array_of_user_arrays = Sensei\Emails\MailPoet\Repository::user_objects_to_array( $users );

		foreach ( $array_of_user_arrays as $item ) {
			$this->assertIsArray( $item );
		}
	}
}
