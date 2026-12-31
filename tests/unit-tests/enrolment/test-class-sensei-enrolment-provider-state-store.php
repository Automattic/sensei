<?php

/**
 * Tests for Sensei_Enrolment_Provider_State_Store class.
 *
 * @group course-enrolment
 * @covers Sensei_Enrolment_Provider_State_Store
 */
class Sensei_Enrolment_Provider_State_Store_Test extends WP_UnitTestCase {
	use Sensei_Course_Enrolment_Test_Helpers;

	/**
	 * Setup function.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->factory = new Sensei_Factory();

		self::resetEnrolmentStateStores();
		self::resetEnrolmentProviders();
	}

	/**
	 * Clean up after all tests.
	 */
	public static function tearDownAfterClass(): void {
		parent::tearDownAfterClass();

		self::resetEnrolmentStateStores();
		self::resetEnrolmentProviders();
	}

	/**
	 * Tests to make sure instances are preserved.
	 */
	public function testGetCachesCorrectly() {
		$instance_a_1 = Sensei_Enrolment_Provider_State_Store::get( 1 );
		$instance_a_2 = Sensei_Enrolment_Provider_State_Store::get( 1 );
		$instance_b_1 = Sensei_Enrolment_Provider_State_Store::get( 2 );

		$this->assertEquals( $instance_a_1, $instance_a_2, 'Instances with same user should be exact match' );
		$this->assertNotEquals( $instance_a_1, $instance_b_1, 'Instances with different user IDs should be different' );
	}

	/**
	 * Tests to make sure valid json strings result in a valid state store.
	 */
	public function testFromJsonString() {
		$always_provides_provider = new Sensei_Test_Enrolment_Provider_Always_Provides();
		$never_provides_provider  = new Sensei_Test_Enrolment_Provider_Never_Provides();

		$data = [
			1 => [
				$always_provides_provider->get_id() => [
					'test' => true,
				],
				$never_provides_provider->get_id()  => [],
			],
		];

		$data_json   = \wp_json_encode( $data );
		$state_store = $this->getStateStoreFromJSON( $data_json );

		$this->assertTrue( $state_store instanceof Sensei_Enrolment_Provider_State_Store, 'JSON should have resulted in a valid state store' );

		$always_provides_state = $state_store->get_provider_state( $always_provides_provider, 1 );
		$this->assertTrue( $always_provides_state->get_stored_value( 'test' ), 'Provider state should have been initialized with a stored value test as true' );
	}

	/**
	 * Tests to make sure valid json strings result in a valid state store.
	 */
	public function testSerializedJsonValid() {
		$always_provides_provider = new Sensei_Test_Enrolment_Provider_Always_Provides();
		$never_provides_provider  = new Sensei_Test_Enrolment_Provider_Never_Provides();

		$data = [
			1 => [
				$always_provides_provider->get_id() => [
					'test' => true,
				],
				$never_provides_provider->get_id()  => [],
			],
		];

		$expected_data = [
			1 => [
				$always_provides_provider->get_id() => [
					'test' => true,
				],
			],
		];

		$data_json        = \wp_json_encode( $data );
		$state_store      = $this->getStateStoreFromJSON( $data_json );
		$state_store_json = \wp_json_encode( $state_store );

		$expected_data_json = \wp_json_encode( $expected_data );

		$this->assertEquals( $expected_data_json, $state_store_json, 'Serialized state store should equal the initial state' );
	}

	/**
	 * Tests that provider states containing only empty arrays are excluded from serialization.
	 *
	 * @covers Sensei_Enrolment_Provider_State_Store::jsonSerialize
	 */
	public function testJsonSerialize_EmptyArrayProviderStateValueGiven_ExcludesProviderState() {
		$data = array(
			1 => array(
				'student-groups' => array( 'enrolment_groups_status' => array() ),
			),
		);

		$state_store = $this->getStateStoreFromJSON( \wp_json_encode( $data ) );

		$this->assertSame( '[]', \wp_json_encode( $state_store ) );
	}

	/**
	 * Tests that false provider state values are preserved during serialization.
	 *
	 * @covers Sensei_Enrolment_Provider_State_Store::jsonSerialize
	 */
	public function testJsonSerialize_FalseProviderStateValueGiven_PreservesProviderState() {
		$data = array(
			1 => array(
				'manual' => array( 'legacy_manual' => false ),
			),
		);

		$state_store = $this->getStateStoreFromJSON( \wp_json_encode( $data ) );

		$this->assertSame( \wp_json_encode( $data ), \wp_json_encode( $state_store ) );
	}

	/**
	 * Tests that saving provider state with only empty values does not create user meta.
	 *
	 * @covers Sensei_Enrolment_Provider_State_Store::save
	 */
	public function testSave_OnlyEmptyProviderStateValuesGiven_DoesNotCreateUserMeta() {
		$course_id   = $this->getSimpleCourse();
		$student_id  = $this->createStandardStudent();
		$provider    = new Sensei_Test_Enrolment_Provider_Stateful_Initially_False();
		$state_store = Sensei_Enrolment_Provider_State_Store::get( $student_id );

		$provider_state = $state_store->get_provider_state( $provider, $course_id );
		$provider_state->set_stored_value( 'enrolment_groups_status', array() );
		$provider_state->save();

		$persisted_set = get_user_meta( $student_id, Sensei_Enrolment_Provider_State_Store::get_provider_state_store_meta_key(), true );
		$this->assertSame( '', $persisted_set, 'Empty provider state should not create user meta' );
	}

	/**
	 * Tests that saving cleared provider state removes existing user meta.
	 *
	 * @covers Sensei_Enrolment_Provider_State_Store::save
	 */
	public function testSave_ProviderStateCleared_DeletesUserMeta() {
		$course_id   = $this->getSimpleCourse();
		$student_id  = $this->createStandardStudent();
		$provider    = new Sensei_Test_Enrolment_Provider_Stateful_Initially_False();
		$state_store = Sensei_Enrolment_Provider_State_Store::get( $student_id );

		$provider_state = $state_store->get_provider_state( $provider, $course_id );
		$provider_state->set_stored_value( Sensei_Course_Enrolment_Stored_Status_Provider::DATA_KEY_ENROLMENT_STATUS, true );
		$provider_state->save();
		$provider_state->set_stored_value( Sensei_Course_Enrolment_Stored_Status_Provider::DATA_KEY_ENROLMENT_STATUS, null );
		$provider_state->save();

		$persisted_set = get_user_meta( $student_id, Sensei_Enrolment_Provider_State_Store::get_provider_state_store_meta_key(), true );
		$this->assertSame( '', $persisted_set, 'Clearing the only provider state should remove user meta' );
	}

	/**
	 * Tests that persisted provider state with only empty values is removed when the store is saved.
	 *
	 * @covers Sensei_Enrolment_Provider_State_Store::restore_from_json
	 */
	public function testRestoreFromJson_OnlyEmptyProviderStateValuesGiven_ClearsUserMetaOnPersist() {
		$student_id = $this->createStandardStudent();
		$meta_key   = Sensei_Enrolment_Provider_State_Store::get_provider_state_store_meta_key();
		update_user_meta( $student_id, $meta_key, '{"1":{"student-groups":{"enrolment_groups_status":[]}}}' );

		Sensei_Enrolment_Provider_State_Store::get( $student_id );
		Sensei_Enrolment_Provider_State_Store::persist_all();

		$persisted_set = get_user_meta( $student_id, $meta_key, true );
		$this->assertSame( '', $persisted_set, 'Empty provider state should be removed from user meta on persist' );
	}

	/**
	 * Test setting the has changed state when making changes to the provider states within the set.
	 */
	public function testHasChangedStates() {
		$always_provides_provider = new Sensei_Test_Enrolment_Provider_Always_Provides();
		$state_store              = Sensei_Enrolment_Provider_State_Store::get( 0 );
		$provider_state           = $state_store->get_provider_state( $always_provides_provider, 0 );

		// Note that we only count new providers as a change after something changes within them.
		$this->assertFalse( $state_store->get_has_changed(), 'Nothing has changed in the provider state store yet' );

		$provider_state->set_stored_value( 'test', true );
		$this->assertTrue( $state_store->get_has_changed(), 'State store should be marked as having had changed after setting data value' );
		$state_store->set_has_changed( false );
	}

	/**
	 * Get state store from JSON.
	 *
	 * @param string $json_str
	 * @param int    $user_id
	 * @param int    $course_id
	 *
	 * @return Sensei_Enrolment_Provider_State_Store
	 */
	private function getStateStoreFromJSON( $json_str, $user_id = 0, $course_id = 0 ) {
		$store  = Sensei_Enrolment_Provider_State_Store::get( $user_id, $course_id );
		$method = new ReflectionMethod( Sensei_Enrolment_Provider_State_Store::class, 'restore_from_json' );
		Sensei_Unit_Tests_Bootstrap::make_reflection_accessible( $method );
		$method->invoke( $store, $json_str );

		return $store;
	}

	/**
	 * Tests persisting of state stores when there is a change.
	 */
	public function testPersistStateSetsWhenChange() {
		$course_id     = $this->getSimpleCourse();
		$student_id    = $this->createStandardStudent();
		$persisted_set = '{"' . $course_id . '":{"always-provides":{"test":1234}}}';
		update_user_meta( $student_id, Sensei_Enrolment_Provider_State_Store::get_provider_state_store_meta_key(), $persisted_set );

		$provider_class = Sensei_Test_Enrolment_Provider_Always_Provides::class;
		$this->addEnrolmentProvider( $provider_class );
		$this->prepareEnrolmentManager();

		$enrolment_manager = Sensei_Course_Enrolment_Manager::instance();
		$provider          = $enrolment_manager->get_enrolment_provider_by_id( $provider_class::ID );
		$course_enrolment  = Sensei_Course_Enrolment::get_course_instance( $course_id );
		$provider_state    = $course_enrolment->get_provider_state( $provider, $student_id );

		$this->assertEquals( 1234, $provider_state->get_stored_value( 'test' ) );
		$provider_state->set_stored_value( 'test', 54321 );
		$provider_state->save();

		$expected_persisted_set = '{"' . $course_id . '":{"always-provides":{"test":54321}}}';
		$persisted_set          = get_user_meta( $student_id, Sensei_Enrolment_Provider_State_Store::get_provider_state_store_meta_key(), true );
		$this->assertEquals( $expected_persisted_set, $persisted_set, 'The changed stored value should have been persisted' );
	}

	/**
	 * Tests not persisting of state stores when there isn't a change.
	 */
	public function testMpPersistStateSetsWhenMpChange() {
		$course_id     = $this->getSimpleCourse();
		$student_id    = $this->createStandardStudent();
		$persisted_set = '{"' . $course_id . '":{"always-provides":{"test":1234}}}';
		update_user_meta( $student_id, Sensei_Enrolment_Provider_State_Store::get_provider_state_store_meta_key(), $persisted_set );

		$provider_class = Sensei_Test_Enrolment_Provider_Always_Provides::class;
		$this->addEnrolmentProvider( $provider_class );
		$this->prepareEnrolmentManager();

		$enrolment_manager = Sensei_Course_Enrolment_Manager::instance();
		$provider          = $enrolment_manager->get_enrolment_provider_by_id( $provider_class::ID );
		$course_enrolment  = Sensei_Course_Enrolment::get_course_instance( $course_id );
		$provider_state    = $course_enrolment->get_provider_state( $provider, $student_id );

		// Background remove user meta.
		delete_user_meta( $student_id, Sensei_Enrolment_Provider_State_Store::get_provider_state_store_meta_key() );

		// This isn't a change in the stored value.
		$provider_state->set_stored_value( 'test', 1234 );
		$provider_state->get_stored_value( 'new-key' );
		$provider_state->save();

		$expected_persisted_set = null;
		$persisted_set          = get_user_meta( $student_id, Sensei_Enrolment_Provider_State_Store::get_provider_state_store_meta_key(), true );
		$this->assertEquals( $expected_persisted_set, $persisted_set, 'The state stores should NOT have been persisted without a change' );
	}

	public function testReset_WhenHasInstances_ResetsInstances() {
		/* Arrange */
		$state_store_instances = new ReflectionProperty( Sensei_Enrolment_Provider_State_Store::class, 'instances' );
		Sensei_Unit_Tests_Bootstrap::make_reflection_accessible( $state_store_instances );
		$state_store_instances->setValue( null, [ 'something' ] );

		/* Act */
		Sensei_Enrolment_Provider_State_Store::reset();

		/* Assert */
		$this->assertEmpty( $state_store_instances->getValue() );
	}
}
