<?php

namespace SenseiTest\Internal\Emails;

use Sensei\Internal\Emails\Email_Patterns;
use Sensei\Internal\Emails\Email_Post_Type;
use Sensei\Internal\Emails\Email_Repository;
use Sensei\Internal\Emails\Email_Seeder;
use Sensei\Internal\Emails\Email_Seeder_Data;
use Sensei\Internal\Emails\Email_Sender;
use Sensei_Factory;
use Sensei_Settings;
use WP_Post;

/**
 * Tests for Sensei\Internal\Emails\Email_Sender class.
 *
 * @covers \Sensei\Internal\Emails\Email_Sender
 */
class Email_Sender_Test extends \WP_UnitTestCase {

	/**
	 * Identifier used in usage tracking.
	 *
	 * @var string
	 */
	private const USAGE_TRACKING_TYPE = 'teacher-started-course';

	/**
	 * Factory for creating test data.
	 *
	 * @var Sensei_Factory
	 */
	protected $factory;

	/**
	 * The mail data.
	 *
	 * @var array
	 */
	protected $email_data;

	/**
	 * The sensei settings.
	 *
	 * @var Sensei_Settings
	 */
	protected $settings;

	/**
	 * The email sender.
	 *
	 * @var Email_Sender
	 */
	protected $email_sender;

	/**
	 * Skip did_filter check.
	 *
	 * @var bool
	 */
	protected $skip_did_filter = false;

	public function setUp(): void {
		parent::setUp();
		reset_phpmailer_instance();

		$this->settings = new Sensei_Settings();
		$this->factory  = new Sensei_Factory();

		$this->create_test_email_template();

		$this->skip_did_filter = ! version_compare( get_bloginfo( 'version' ), '6.1.0', '>=' );

		add_action( 'wp_mail_succeeded', [ $this, 'wp_mail_succeeded' ] );
		add_action( 'get_header', [ $this, 'get_header' ] );
		add_filter( 'pre_get_block_template', [ $this, 'get_fake_template' ], 10, 3 );

		$this->email_sender = new Email_Sender( new Email_Repository(), $this->settings, new Email_Patterns() );
		$this->email_sender->init();

	}

	public function get_fake_template( $block_template, $id, $template_type ) {

		$template          = new \WP_Block_Template();
		$template->content = '
			Some Content from page template
			<!-- wp:post-content /-->
		';

		return $template;
	}

	public function wp_mail_succeeded( $result ) {
		$this->email_data = $result;
	}

	public function get_header() {
		echo 'Header';
	}

	public function testInit_WhenCalled_AddsFilter() {
		/* Assert. */
		$priority = has_action( 'sensei_email_send', [ $this->email_sender, 'send_email' ] );
		self::assertSame( 10, $priority );
	}

	private function create_test_email_template() {
		$repository = new Email_Repository();

		$seeder = new Email_Seeder( new Email_Seeder_Data(), $repository );
		$seeder->init();
		$seeder->create_email( 'student_starts_course' );

		return $repository->get( 'student_starts_course' );
	}

	public function testSendEmail_WhenCalledWithoutExistingTemplate_DoesNotProceed() {
		if ( $this->skip_did_filter ) {
			$this->markTestSkipped( 'Requires `did_filter()` which was introduced in WordPress 6.1.0.' );
		}

		/* Act. */
		$this->email_sender->send_email( 'non-existing-template', [], '' );

		/* Assert. */
		self::assertEquals( 0, did_filter( 'sensei_email_replacements' ) );
	}

	public function testSendEmail_WhenCalledWithExistingTemplate_ProceedsFarther() {
		if ( $this->skip_did_filter ) {
			$this->markTestSkipped( 'Requires `did_filter()` which was introduced in WordPress 6.1.0.' );
		}

		/* Act. */
		$this->email_sender->send_email( 'student_starts_course', [], self::USAGE_TRACKING_TYPE );

		/* Assert. */
		self::assertEquals( 1, did_filter( 'sensei_email_replacements' ) );
	}

	public function testSendEmail_WhenCalled_RendersMessageWithTemplate() {
		/* Act. */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		self::assertStringContainsString( 'Some Content from page template', $this->email_data['message'] );
	}


	public function testSendEmail_WhenCalledWithReplacements_ReplacesPlaceholders() {
		/* Act. */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		self::assertStringContainsString( 'Test Student', $this->email_data['message'] );
	}

	public function testSendEmail_WhenCalled_ReplacesPlaceholdersAddedByHook() {
		/* Arrange. */
		add_filter(
			'sensei_email_replacements',
			function () {
				return [
					'a@a.test' => [
						'student:displayname' => 'Test Student',
					],
				];
			}
		);

		/* Act. */
		$this->email_sender->send_email(
			'student_starts_course',
			[],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		self::assertStringContainsString( 'Test Student', $this->email_data['message'] );
	}

	public function testSendEmail_WhenSubjectHasPlaceholders_ReplacesThePlaceholder() {
		/* Act. */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
					'course:name'         => 'Test Course',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		self::assertStringContainsString( 'Test Course', $this->email_data['subject'] );
	}

	public function testGetEmailSubject_WhenCalled_ReturnsTheEmailSubjectWithReplacedPlaceholders() {
		/* Arrange. */
		$post = new WP_Post( (object) [ 'post_title' => 'Welcome - [name]' ] );

		/* Act. */
		$email_body = $this->email_sender->get_email_subject( $post, [ 'name' => 'John' ] );

		/* Assert. */
		self::assertStringContainsString( 'Welcome - John', $email_body );
	}

	/**
	 * Email subjects display the text of stored titles without HTML entities.
	 *
	 * @covers \Sensei\Internal\Emails\Email_Sender::get_email_subject
	 */
	public function testGetEmailSubject_TitlePlaceholdersContainedEntities_ReturnsPlainTitles() {
		$post   = new WP_Post( (object) array( 'post_title' => '[subject:displaysubject] | [course:name] | [lesson:name]' ) );
		$titles = array(
			'subject:displaysubject' => '“Hello” &amp; welcome',
			'course:name'            => 'Arts &amp; Crafts',
			'lesson:name'            => '&quot;Clay&quot; &#8211; today',
		);

		$subject = $this->email_sender->get_email_subject( $post, $titles );

		self::assertSame( '“Hello” & welcome | Arts & Crafts | "Clay" – today', $subject );
	}

	/**
	 * Placeholder values retain dollar signs, backslashes and placeholder-like text.
	 *
	 * @covers \Sensei\Internal\Emails\Email_Sender::get_email_subject
	 */
	public function testGetEmailSubject_ValueContainedReplacementSyntax_InsertsLiteralValue() {
		$post = new WP_Post( (object) array( 'post_title' => '[course:name] | [lesson:name]' ) );

		$subject = $this->email_sender->get_email_subject(
			$post,
			array(
				'course:name' => 'Price $1 and path \1 [lesson:name]',
				'lesson:name' => 'Lesson One',
			)
		);

		self::assertSame( 'Price $1 and path \1 [lesson:name] | Lesson One', $subject );
	}

	public function testGetEmailBody_WhenCalled_ReturnsTheEmailBodyWithReplacedPlaceholders() {
		$post = $this->factory->post->create_and_get(
			[
				'post_type'    => Email_Post_Type::POST_TYPE,
				'post_title'   => 'My template',
				'post_name'    => 'Welcome - [name]',
				'post_content' => 'Welcome - [name]',
			]
		);

		/* Act. */
		$email_body = $this->email_sender->get_email_body( $post, [ 'name' => 'John' ] );

		/* Assert. */
		self::assertStringContainsString( 'Welcome – John', $email_body );
	}

	/**
	 * Email editor formatting is preserved around title placeholders rendered as text.
	 *
	 * @covers \Sensei\Internal\Emails\Email_Sender::get_email_body
	 * @dataProvider providerTitlePlaceholders
	 * @param string $placeholder Title placeholder name.
	 * @param string $title       Title as provided to the email sender.
	 */
	public function testGetEmailBody_TitlePlaceholderContainedMarkup_RendersLiteralText( string $placeholder, string $title ) {
		remove_filter( 'pre_get_block_template', array( $this, 'get_fake_template' ), 10 );
		$post = $this->factory->email->create_and_get(
			array( 'post_content' => '<!-- wp:heading --><h2 class="wp-block-heading" id="email-title"><strong><em>[' . $placeholder . ']</em></strong></h2><!-- /wp:heading -->' )
		);

		$email_body = $this->email_sender->get_email_body( $post, array( $placeholder => $title ) );

		$document = new \DOMDocument();
		$document->loadHTML( $email_body, LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath = new \DOMXPath( $document );
		self::assertSame( '“Sketch” & <em>Share</em>', $xpath->evaluate( 'string(//h2[@id="email-title"]/strong/em)' ), 'The heading, bold and italic formatting should wrap the literal title text.' );
	}

	/**
	 * Title placeholders and their stored representations.
	 *
	 * @return array
	 */
	public static function providerTitlePlaceholders(): array {
		return array(
			'message title'        => array( 'subject:displaysubject', '“Sketch” & <em>Share</em>' ),
			'course title'         => array( 'course:name', '“Sketch” & <em>Share</em>' ),
			'lesson title'         => array( 'lesson:name', '“Sketch” & <em>Share</em>' ),
			'entity-encoded title' => array( 'subject:displaysubject', '“Sketch” &amp; &lt;em&gt;Share&lt;/em&gt;' ),
			'encoded course title' => array( 'course:name', '“Sketch” &amp; &lt;em&gt;Share&lt;/em&gt;' ),
			'encoded lesson title' => array( 'lesson:name', '“Sketch” &amp; &lt;em&gt;Share&lt;/em&gt;' ),
		);
	}

	/**
	 * Formatted email links replace an editor-prefixed placeholder with the full URL.
	 *
	 * @covers \Sensei\Internal\Emails\Email_Sender::get_email_body
	 */
	public function testGetEmailBody_UrlPlaceholderHadProtocol_ReplacesFullUrl() {
		remove_filter( 'pre_get_block_template', array( $this, 'get_fake_template' ), 10 );
		$post = $this->factory->email->create_and_get(
			array( 'post_content' => '<!-- wp:paragraph --><p><a id="course-link" href="https://[course:url]"><strong><em>Start Course</em></strong></a></p><!-- /wp:paragraph -->' )
		);

		$email_body = $this->email_sender->get_email_body( $post, array( 'course:url' => 'http://example.test/course?a=1&amp;b=2' ) );

		$document = new \DOMDocument();
		$document->loadHTML( $email_body, LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath = new \DOMXPath( $document );
		self::assertSame( 'http://example.test/course?a=1&b=2', $document->getElementById( 'course-link' )->getAttribute( 'href' ), 'The link should resolve to the course URL.' );
		self::assertSame( 'Start Course', $xpath->evaluate( 'string(//a[@id="course-link"]/strong/em)' ), 'The linked text should retain bold and italic formatting.' );
	}

	public function testGetEmailBody_WhenCalled_ResetsTheGlobalWpQuery() {
		$post = $this->factory->post->create_and_get(
			[
				'post_type'    => Email_Post_Type::POST_TYPE,
				'post_title'   => 'My template',
				'post_name'    => 'Welcome - [name]',
				'post_content' => 'Welcome - [name]',
			]
		);

		/* Act. */
		$this->email_sender->get_email_body( $post, [ 'name' => 'John' ] );
		global $wp_query, $wp_the_query;

		/* Assert. */
		self::assertEquals( $wp_query, $wp_the_query );
	}

	public function testSendEmail_WhenTheReplyToIsSet_SetReplyTo() {
		/* Arrange. */
		$this->settings->set( 'email_reply_to_address', 'address_to_be_replied@gmail.com' );
		$this->settings->set( 'email_reply_to_name', 'John Reply' );
		$mailer = tests_retrieve_phpmailer_instance();

		/* Act */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		$last_email = $mailer->get_sent( 0 );
		self::assertStringContainsString( 'Reply-To: John Reply <address_to_be_replied@gmail.com>', $last_email->header );
	}

	public function testSendEmail_WhenTheReplyToIsNotSet_SetReplyTo() {
		/* Arrange. */
		$this->settings->set( 'email_reply_to_address', null );

		/* Act */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		$email_sent = tests_retrieve_phpmailer_instance()->get_sent( 0 );
		self::assertStringNotContainsString( 'Reply-To', $email_sent->header );
	}

	public function testSendEmail_WhenTheReplyToNameIsNotSet_SetReplyTo() {
		/* Arrange. */
		$this->settings->set( 'email_reply_to_address', 'address_to_be_replied@gmail.com' );
		$this->settings->set( 'email_reply_to_name', null );
		$mailer = tests_retrieve_phpmailer_instance();

		/* Act */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		$last_email = $mailer->get_sent( 0 );
		self::assertStringContainsString( 'Reply-To: address_to_be_replied@gmail.com', $last_email->header );
	}

	public function testSendEmail_WhenEmailCcWasSet_SetsEmailCcHeader() {
		/* Arrange. */
		$this->settings->set( 'email_cc', 'cc@example.com' );
		$mailer = tests_retrieve_phpmailer_instance();

		/* Act */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		$last_email = $mailer->get_sent( 0 );
		self::assertStringContainsString( 'Cc: cc@example.com', $last_email->header );
	}

	public function testSendEmail_WhenEmailCcWasNotSet_DoesntSetEmailCcHeader() {
		/* Arrange. */
		$this->settings->set( 'email_cc', '' );
		$mailer = tests_retrieve_phpmailer_instance();

		/* Act */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		$last_email = $mailer->get_sent( 0 );
		self::assertStringNotContainsString( 'Cc: cc@example.com', $last_email->header );
	}

	public function testSendEmail_WhenEmailBccWasSet_SetsEmailBccHeader() {
		/* Arrange. */
		$this->settings->set( 'email_bcc', 'bcc@example.com' );
		$mailer = tests_retrieve_phpmailer_instance();

		/* Act */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		$last_email = $mailer->get_sent( 0 );
		self::assertStringContainsString( 'Bcc: bcc@example.com', $last_email->header );
	}

	public function testSendEmail_WhenEmailBccWasNotSet_DoesntSetEmailBccHeader() {
		/* Arrange. */
		$this->settings->set( 'email_cc', '' );
		$mailer = tests_retrieve_phpmailer_instance();

		/* Act */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		$last_email = $mailer->get_sent( 0 );
		self::assertStringNotContainsString( 'Bcc: bcc@example.com', $last_email->header );
	}

	public function testSendEmail_SetFromEmailName_RendersFromNameInHeader() {
		$this->settings->set( 'email_from_name', 'Sensei From Name' );
		$mailer = tests_retrieve_phpmailer_instance();

		/* Act */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		$last_email = $mailer->get_sent( 0 );
		self::assertStringContainsString( 'From: Sensei From Name <admin@example.org>', $last_email->header );
	}

	public function testSendEmail_SetFromEmailAddress_RendersFromEmailInHeader() {
		$this->settings->set( 'email_from_name', 'Sensei From Name' );
		$this->settings->set( 'email_from_address', 'from_email@example.com' );
		$mailer = tests_retrieve_phpmailer_instance();

		/* Act */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		$last_email = $mailer->get_sent( 0 );
		self::assertStringContainsString( 'From: Sensei From Name <from_email@example.com>', $last_email->header );
	}


	public function testSendEmail_WhenThereIsNoFromInfo_SetFromWithDefaultValues() {
		$this->settings->set( 'email_from_name', '' );
		$this->settings->set( 'email_from_address', '' );

		$mailer = tests_retrieve_phpmailer_instance();

		/* Act */
		$this->email_sender->send_email(
			'student_starts_course',
			[
				'a@a.test' => [
					'student:displayname' => 'Test Student',
				],
			],
			self::USAGE_TRACKING_TYPE
		);

		/* Assert. */
		$last_email = $mailer->get_sent( 0 );
		self::assertStringContainsString( 'From: Test Blog <admin@example.org>', $last_email->header );
	}

	public function testSendEmail_WhenEmailIsSent_FiresSenseiEmailSentAction() {
		/* Arrange. */
		$fired    = array();
		$callback = function ( $email_name, $recipient, $replacement ) use ( &$fired ): void {
			$fired[] = array(
				'email_name'  => $email_name,
				'recipient'   => $recipient,
				'replacement' => $replacement,
			);
		};
		add_action( 'sensei_email_sent', $callback, 10, 3 );

		/* Act. */
		$this->email_sender->send_email(
			'student_starts_course',
			array(
				'a@a.test' => array(
					'student:displayname' => 'Test Student',
				),
			),
			self::USAGE_TRACKING_TYPE
		);

		/* Cleanup. */
		remove_action( 'sensei_email_sent', $callback, 10 );

		/* Assert. */
		self::assertCount( 1, $fired, 'The sensei_email_sent action should fire once per dispatched recipient.' );
		self::assertSame( 'student_starts_course', $fired[0]['email_name'], 'The action should receive the email identifier.' );
		self::assertSame( 'a@a.test', $fired[0]['recipient'], 'The action should receive the recipient address.' );
		self::assertSame( array( 'student:displayname' => 'Test Student' ), $fired[0]['replacement'], 'The action should receive the recipient replacements.' );
	}

	public function testSendEmail_WhenWpMailReturnsFalse_DoesNotFireSenseiEmailSentAction() {
		/* Arrange. */
		add_filter( 'pre_wp_mail', '__return_false' );

		$fired    = 0;
		$callback = function () use ( &$fired ): void {
			++$fired;
		};
		add_action( 'sensei_email_sent', $callback );

		/* Act. */
		$this->email_sender->send_email(
			'student_starts_course',
			array(
				'a@a.test' => array(
					'student:displayname' => 'Test Student',
				),
			),
			self::USAGE_TRACKING_TYPE
		);

		/* Cleanup. */
		remove_filter( 'pre_wp_mail', '__return_false' );
		remove_action( 'sensei_email_sent', $callback );

		/* Assert. */
		self::assertSame( 0, $fired, 'The sensei_email_sent action must not fire when wp_mail() fails.' );
	}

	public function testSendEmail_WhenSendIsSuppressed_DoesNotFireSenseiEmailSentAction() {
		/* Arrange. */
		add_filter( 'sensei_send_emails', '__return_false' );

		$fired    = 0;
		$callback = function () use ( &$fired ): void {
			++$fired;
		};
		add_action( 'sensei_email_sent', $callback );

		/* Act. */
		$this->email_sender->send_email(
			'student_starts_course',
			array(
				'a@a.test' => array(
					'student:displayname' => 'Test Student',
				),
			),
			self::USAGE_TRACKING_TYPE
		);

		/* Cleanup. */
		remove_filter( 'sensei_send_emails', '__return_false' );
		remove_action( 'sensei_email_sent', $callback );

		/* Assert. */
		self::assertSame( 0, $fired, 'The sensei_email_sent action must not fire when the send is suppressed.' );
	}
}
