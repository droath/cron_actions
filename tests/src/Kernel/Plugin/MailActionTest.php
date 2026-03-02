<?php

declare(strict_types=1);

namespace Drupal\Tests\cron_actions\Kernel\Plugin;

use Drupal\cron_actions\Plugin\CronAction\MailAction;
use Drupal\cron_actions\Plugin\CronAction\CronActionInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for the MailAction plugin.
 *
 * Verifies email sending via the mail collector, configuration storage,
 * and Token module fallback behavior.
 *
 * KernelTestBase automatically configures 'test_mail_collector' as the
 * default mail backend, storing sent messages in state under
 * 'system.test_mail_collector'.
 */
#[CoversClass(MailAction::class)]
#[Group('cron_actions')]
class MailActionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'cron_actions',
    'cron_actions_test',
    'user',
    'system',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
  }

  /**
   * Creates a MailAction plugin instance with the given configuration.
   *
   * @param array<string, string> $configuration
   *   Plugin configuration with 'to', 'subject', 'body' keys.
   *
   * @return \Drupal\cron_actions\Plugin\CronAction\MailAction
   */
  private function createMailAction(array $configuration = []): MailAction {
    /** @var \Drupal\cron_actions\Plugin\CronAction\CronActionManager $manager */
    $manager = $this->container->get('cron_actions.action_manager');

    /** @var \Drupal\cron_actions\Plugin\CronAction\MailAction $plugin */
    $plugin = $manager->createInstance('cron_actions_mail', $configuration);

    return $plugin;
  }

  /**
   * Returns all emails captured by the test mail collector.
   *
   * @return array<int, array<string, mixed>>
   */
  private function getCapturedEmails(): array {
    return $this->container->get('state')->get('system.test_mail_collector', []);
  }

  /**
   * Tests that the action manager creates a MailAction instance by plugin ID.
   *
   * Confirms end-to-end: discovery via attribute, instantiation via container
   * factory, and that the result satisfies the CronActionInterface contract.
   */
  public function testActionManagerCreatesMailActionByPluginId(): void {
    // Arrange
    /** @var \Drupal\cron_actions\Plugin\CronAction\CronActionManager $manager */
    $manager = $this->container->get('cron_actions.action_manager');

    // Act
    $plugin = $manager->createInstance('cron_actions_mail');

    // Assert — plugin returned from the manager satisfies CronActionInterface
    $this->assertInstanceOf(CronActionInterface::class, $plugin);
  }

  /**
   * Tests that MailAction requires no context types.
   *
   * MailAction works with any context (or no context), making it compatible
   * with every Source plugin.
   */
  public function testMailActionRequiresNoContextTypes(): void {
    // Act
    $plugin = $this->createMailAction();

    // Assert
    $this->assertSame([], $plugin->getRequiredContextTypes());
  }

  /**
   * Tests that MailAction provides default configuration values.
   */
  public function testMailActionProvidesDefaultConfiguration(): void {
    // Act
    $plugin = $this->createMailAction();
    $config = $plugin->getConfiguration();

    // Assert
    $this->assertArrayHasKey('to', $config);
    $this->assertArrayHasKey('subject', $config);
    $this->assertArrayHasKey('body', $config);
    $this->assertSame('', $config['to']);
    $this->assertSame('', $config['subject']);
    $this->assertSame('', $config['body']);
  }

  /**
   * Tests that configuration passed at instantiation is stored correctly.
   */
  public function testMailActionStoresConfigurationFromInstantiation(): void {
    // Arrange
    $configuration = [
      'to' => 'admin@example.com',
      'subject' => 'Scheduled notification',
      'body' => 'This is the body.',
    ];

    // Act
    $plugin = $this->createMailAction($configuration);
    $config = $plugin->getConfiguration();

    // Assert
    $this->assertSame('admin@example.com', $config['to']);
    $this->assertSame('Scheduled notification', $config['subject']);
    $this->assertSame('This is the body.', $config['body']);
  }

  /**
   * Tests that execute() sends an email captured by the mail collector.
   */
  public function testExecuteSendsEmailThatIsCapturedByMailCollector(): void {
    // Arrange
    $plugin = $this->createMailAction([
      'to' => 'recipient@example.com',
      'subject' => 'Test Subject',
      'body' => 'Test body content.',
    ]);

    // Act
    $plugin->execute([]);

    // Assert — at least one email was captured
    $emails = $this->getCapturedEmails();
    $this->assertNotEmpty($emails);
  }

  /**
   * Tests that execute() sends to the configured recipient address.
   */
  public function testExecuteSendsEmailToConfiguredRecipient(): void {
    // Arrange
    $recipientEmail = 'specific-recipient@example.com';
    $plugin = $this->createMailAction([
      'to' => $recipientEmail,
      'subject' => 'Subject',
      'body' => 'Body.',
    ]);

    // Act
    $plugin->execute([]);

    // Assert
    $emails = $this->getCapturedEmails();
    $this->assertNotEmpty($emails);
    $lastEmail = end($emails);
    $this->assertSame($recipientEmail, $lastEmail['to']);
  }

  /**
   * Tests that execute() passes the correct module and key to the mail manager.
   *
   * The mail manager is called with module='cron_actions', key='cron_actions_mail'.
   * This is reflected in the captured message id.
   */
  public function testExecuteUsesCorrectModuleAndMailKey(): void {
    // Arrange
    $plugin = $this->createMailAction([
      'to' => 'test@example.com',
      'subject' => 'Subject',
      'body' => 'Body.',
    ]);

    // Act
    $plugin->execute([]);

    // Assert
    $emails = $this->getCapturedEmails();
    $this->assertNotEmpty($emails);
    $lastEmail = end($emails);
    $this->assertSame('cron_actions', $lastEmail['module']);
    $this->assertSame('cron_actions_mail', $lastEmail['key']);
  }

  /**
   * Tests that execute() includes the configured subject in mail params.
   *
   * The subject is passed as a parameter and captured by the mail collector
   * in the 'params' array, since no hook_mail() sets message['subject'].
   */
  public function testExecutePassesSubjectInMailParams(): void {
    // Arrange
    $subject = 'Weekly digest notification';
    $plugin = $this->createMailAction([
      'to' => 'user@example.com',
      'subject' => $subject,
      'body' => 'Body.',
    ]);

    // Act
    $plugin->execute([]);

    // Assert
    $emails = $this->getCapturedEmails();
    $lastEmail = end($emails);
    $this->assertSame($subject, $lastEmail['params']['subject']);
  }

  /**
   * Tests that execute() includes the configured body in mail params.
   */
  public function testExecutePassesBodyInMailParams(): void {
    // Arrange
    $bodyText = 'Dear user, please take action.';
    $plugin = $this->createMailAction([
      'to' => 'user@example.com',
      'subject' => 'Notification',
      'body' => $bodyText,
    ]);

    // Act
    $plugin->execute([]);

    // Assert
    $emails = $this->getCapturedEmails();
    $lastEmail = end($emails);
    $this->assertContains($bodyText, $lastEmail['params']['body']);
  }

  /**
   * Tests that execute() can send to multiple recipients.
   */
  public function testExecuteSupportsMultipleRecipients(): void {
    // Arrange
    $recipients = 'admin@example.com, editor@example.com';
    $plugin = $this->createMailAction([
      'to' => $recipients,
      'subject' => 'Broadcast',
      'body' => 'Multi-recipient email.',
    ]);

    // Act
    $plugin->execute([]);

    // Assert
    $emails = $this->getCapturedEmails();
    $this->assertNotEmpty($emails);
    $lastEmail = end($emails);
    $this->assertSame($recipients, $lastEmail['to']);
  }

  /**
   * Tests that execute() with an empty context sends the email without errors.
   *
   * MailAction requires no context types, so an empty context is valid.
   */
  public function testExecuteWithEmptyContextSendsEmailSuccessfully(): void {
    // Arrange
    $plugin = $this->createMailAction([
      'to' => 'admin@example.com',
      'subject' => 'No-context notification',
      'body' => 'Sent without entity context.',
    ]);

    // Act — must not throw
    $plugin->execute([]);

    // Assert
    $emails = $this->getCapturedEmails();
    $this->assertNotEmpty($emails);
  }

  /**
   * Tests that execute() sends one email per invocation.
   */
  public function testExecuteSendsOneEmailPerInvocation(): void {
    // Arrange
    $plugin = $this->createMailAction([
      'to' => 'user@example.com',
      'subject' => 'Subject',
      'body' => 'Body.',
    ]);

    // Act — call execute() twice
    $plugin->execute([]);
    $plugin->execute([]);

    // Assert — two emails captured
    $emails = $this->getCapturedEmails();
    $this->assertCount(2, $emails);
  }

  /**
   * Tests that without Token module, static text is used as-is.
   *
   * When the Token module is not available, replaceTokens() falls back to
   * returning the original text unchanged.
   */
  public function testExecuteWithoutTokenModuleSendsStaticTextAsIs(): void {
    // Arrange — Token module is not in $modules, so tokens are unavailable
    $staticSubject = 'Static subject without tokens';
    $staticBody = 'Static body text.';
    $plugin = $this->createMailAction([
      'to' => 'user@example.com',
      'subject' => $staticSubject,
      'body' => $staticBody,
    ]);

    // Act
    $plugin->execute([]);

    // Assert — text is sent unchanged
    $emails = $this->getCapturedEmails();
    $lastEmail = end($emails);
    $this->assertSame($staticSubject, $lastEmail['params']['subject']);
    $this->assertContains($staticBody, $lastEmail['params']['body']);
  }

  /**
   * Tests that the MailAction plugin is discovered by the action manager.
   *
   * This confirms end-to-end discoverability: the attribute is read correctly
   * and the plugin can be retrieved by ID.
   */
  public function testMailActionPluginIsDiscoveredByActionManager(): void {
    // Act
    /** @var \Drupal\cron_actions\Plugin\CronAction\CronActionManager $manager */
    $manager = $this->container->get('cron_actions.action_manager');
    $definitions = $manager->getDefinitions();

    // Assert
    $this->assertArrayHasKey('cron_actions_mail', $definitions);
    $this->assertSame('cron_actions_mail', $definitions['cron_actions_mail']['id']);
    $this->assertSame('Send email', (string) $definitions['cron_actions_mail']['label']);
  }

}
