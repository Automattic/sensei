<?php
/**
 * File with class for testing Sensei MailPoet integration.
 *
 * @package sensei-tests
 */

/**
 * Class for testing Sensei\Emails\MailPoet\Sync_Job class.
 *
 * @group Sensei MailPoet
 */
class Sync_Job_Test extends WP_UnitTestCase {
	use Sensei_Course_Enrolment_Manual_Test_Helpers;

	/**
	 * Factory object.
	 *
	 * @var Sensei_Factory
	 */
	protected $factory;

	/**
	 * MailPoet lists before the test, restored after it.
	 *
	 * @var array
	 */
	private $original_mailpoet_lists;

	/**
	 * Set up the test.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->factory = new Sensei_Factory();
		$mailpoet_api  = Sensei_MailPoet_API_Factory::MP();
		new Sensei\Emails\MailPoet\Main( $mailpoet_api );

		$this->original_mailpoet_lists = $mailpoet_api->lists;
	}

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		Sensei_MailPoet_API_Factory::MP()->lists = $this->original_mailpoet_lists;

		parent::tearDown();
	}

	/**
	 * Tests to make sure offset is incremented by batch size.
	 */
	public function testRun() {
		$instance = $this->getInstanceMock( array( 'run_batch' ), 10 );

		$instance->expects( $this->exactly( 3 ) )->method( 'run_batch' )->withConsecutive( array( 0 ), array( 10 ), array( 20 ) )->willReturnOnConsecutiveCalls( true, true, false );

		$instance->run();
		$this->assertFalse( $instance->is_complete() );

		$instance->run();
		$this->assertFalse( $instance->is_complete() );

		$instance->run();
		$this->assertTrue( $instance->is_complete() );

		$this->assertEquals( 20, $instance->get_state( Sensei_Background_Job_Batch::STATE_OFFSET ) );
	}

	/**
	 * Tests that a course whose list name is longer than MailPoet can store keeps using its existing list.
	 *
	 * @covers \Sensei\Emails\MailPoet\Sync_Job::run_batch
	 */
	public function testRunBatch_CourseListNameLongerThanMailPoetLimit_ReusesExistingList() {
		$this->factory->course->create( array( 'post_title' => str_repeat( 'a', 80 ) ) );

		// MailPoet stores list names cut to 90 characters.
		$stored_name             = 'Sensei LMS Course: ' . str_repeat( 'a', 71 );
		$mailpoet_api            = Sensei_MailPoet_API_Factory::MP();
		$mailpoet_api->lists[]   = array(
			'id'          => '900',
			'name'        => $stored_name,
			'description' => '',
			'subscribers' => array(),
		);
		$lists_before_sync_count = count( $mailpoet_api->lists );
		$this->resetMainInstance( $mailpoet_api );

		( new Sensei\Emails\MailPoet\Sync_Job() )->run_batch( 0 );

		self::assertCount( $lists_before_sync_count, $mailpoet_api->lists, 'The sync should not create another list for the course.' );
	}

	/**
	 * Replace the MailPoet integration instance, so it does not reuse course lists cached by other tests.
	 *
	 * @param object $mailpoet_api MailPoet API.
	 */
	private function resetMainInstance( $mailpoet_api ) {
		$instance = new ReflectionProperty( Sensei\Emails\MailPoet\Main::class, 'instance' );
		Sensei_Unit_Tests_Bootstrap::make_reflection_accessible( $instance );
		$instance->setValue( null, null );

		Sensei\Emails\MailPoet\Main::get_instance( $mailpoet_api );
	}

	/**
	 * Get mock for class.
	 *
	 * @param array $methods    Methods for mocking.
	 * @param int   $batch_size Batch size.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject|Sensei_Background_Job_Batch
	 */
	private function getInstanceMock( $methods = array(), $batch_size = 10 ) {
		$methods[] = 'get_batch_size';
		$mock      = $this->getMockBuilder( Sensei\Emails\MailPoet\Sync_Job::class )->setMethods( $methods )->getMockForAbstractClass();

		$mock->expects( $this->any() )->method( 'get_batch_size' )->willReturn( $batch_size );

		return $mock;
	}
}
