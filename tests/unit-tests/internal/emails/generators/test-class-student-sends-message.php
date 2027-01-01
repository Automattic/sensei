<?php

namespace SenseiTest\Internal\Emails\Generators;

use Sensei\Internal\Emails\Email_Customization;
use Sensei\Internal\Emails\Email_Repository;
use Sensei\Internal\Emails\Email_Seeder;
use Sensei\Internal\Emails\Email_Seeder_Data;
use Sensei\Internal\Emails\Generators\Student_Sends_Message;
use Sensei_Factory;

/**
 * Tests for Sensei\Internal\Emails\Student_Sends_Message class.
 *
 * @covers \Sensei\Internal\Emails\Generators\Student_Sends_Message
 */
class Student_Sends_Message_Test extends \WP_UnitTestCase {
	use \Sensei_Test_Redirect_Helpers;

	/**
	 * Factory for creating test data.
	 *
	 * @var Sensei_Factory
	 */
	protected $factory;

	/**
	 * Email repository instance.
	 *
	 * @var Email_Repository
	 */
	protected $email_repository;

	public function setUp(): void {
		parent::setUp();

		$this->factory          = new Sensei_Factory();
		$this->email_repository = new Email_Repository();
		Email_Customization::instance()->disable_legacy_emails();
		$this->prevent_wp_redirect();
	}

	/**
	 * The teacher notification shows the saved title as text in the subject and body.
	 *
	 * @covers \Sensei\Internal\Emails\Generators\Student_Sends_Message::new_message_mail_to_teacher
	 */
	public function testNewMessageMailToTeacher_StudentMessageWasSaved_SendsTitleAsText() {
		/* Arrange. */
		$student_id = $this->factory->user->create( array( 'display_name' => 'Test Student' ) );
		$teacher_id = $this->factory->user->create( array( 'user_email' => 'teacher@example.com' ) );
		$course_id  = $this->factory->course->create( array( 'post_author' => $teacher_id ) );
		$seeder     = new Email_Seeder( new Email_Seeder_Data(), $this->email_repository );
		$seeder->init();
		$seeder->create_email( Student_Sends_Message::IDENTIFIER_NAME );

		remove_action( 'sensei_new_private_message', array( Sensei()->messages, 'show_success_notice' ), 999 );
		reset_phpmailer_instance();
		$email_data = array();
		add_action(
			'wp_mail_succeeded',
			function ( $mail ) use ( &$email_data ): void {
				$email_data = $mail;
			}
		);

		/* Act. */
		Sensei()->messages->save_new_message_post( $student_id, $teacher_id, '“Sketch” &amp; &lt;em&gt;Share&lt;/em&gt;', $course_id );

		/* Assert. */
		self::assertSame( array( 'teacher@example.com' ), $email_data['to'] ?? null, 'The teacher should receive the notification.' );
		self::assertSame( 'Test Student - “Sketch” & <em>Share</em>', $email_data['subject'], 'The subject should display the title as plain text.' );

		$document = new \DOMDocument();
		$document->loadHTML( $email_data['message'], LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath = new \DOMXPath( $document );
		self::assertSame( 'Test Student – “Sketch” & <em>Share</em>', $xpath->evaluate( 'string(//h2[contains(@class, "email-notification__title")])' ), 'The email heading should display the literal title text.' );
	}

	public function testStudentSendsNewMessage_WhenCalled_DoesNotSendMailIfAnyOfTheUsersDoesNotExist() {
		/* Arrange. */
		$student_id = $this->factory->user->create(
			[
				'display_name' => 'Test Student',
				'user_login'   => 'test_student',
			]
		);
		$teacher_id = $this->factory->user->create(
			[
				'user_email' => 'test@a.com',
				'user_login' => 'test_teacher_test',
			]
		);

		$course  = $this->factory->course->create_and_get( [ 'post_author' => $teacher_id ] );
		$message = $this->factory->post->create_and_get(
			[
				'post_type'   => 'sensei_message',
				'post_title'  => '“Message with Special Characters…?”',
				'post_status' => 'publish',
				'post_author' => $student_id,
				'meta_input'  => [
					'_post'     => $course->ID,
					'_sender'   => 'test_student',
					'_receiver' => 'test_teacher',
				],
			]
		);

		( new Student_Sends_Message( $this->email_repository ) )->init();

		$email_data = [
			'name' => '',
			'data' => null,
		];

		add_action(
			'sensei_email_send',
			function ( $email_name, $replacements ) use ( &$email_data ): void {
				$email_data['name'] = $email_name;
				$email_data['data'] = $replacements;
			},
			10,
			2
		);

		/* Act. */
		$this->expectException( \Sensei_WP_Redirect_Exception::class );
		do_action( 'sensei_new_private_message', $message->ID );

		/* Assert. */
		self::assertEquals( '', $email_data['name'] );
	}
}
