<?php

declare(strict_types=1);

namespace Drupal\Tests\cron_actions\Kernel\Dto;

use Drupal\cron_actions\Dto\CronActionQueueItem;
use Drupal\cron_actions\Plugin\CronAction\MailAction;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for CronActionQueueItem serialization with MailAction.
 *
 * Verifies that a queue item carrying a MailAction plugin can survive a
 * PHP serialize()/unserialize() round-trip and remain fully executable.
 *
 * This is the critical regression test for the readonly property bug:
 * DependencySerializationTrait::__wakeup() re-assigns service properties,
 * which fails when those properties are declared readonly.
 */
#[CoversClass(CronActionQueueItem::class)]
#[CoversClass(MailAction::class)]
#[Group('cron_actions')]
class CronActionQueueItemSerializationTest extends KernelTestBase {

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
   * Tests that a CronActionQueueItem with MailAction survives serialization.
   *
   * Drupal's Queue API serializes queue items via PHP's native serialize()
   * before storing them in the database. On retrieval, unserialize() is called,
   * which triggers DependencySerializationTrait::__wakeup() to re-inject
   * container services. This test confirms the full round-trip succeeds and
   * that execute() remains callable after deserialization.
   */
  public function testQueueItemWithMailActionSurvivesSerializationRoundTrip(): void {
    // Arrange — create a fully-configured MailAction via the plugin manager
    /** @var \Drupal\cron_actions\Plugin\CronAction\MailAction $mailAction */
    $mailAction = $this->container
      ->get('cron_actions.action_manager')
      ->createInstance('cron_actions_mail', [
        'to' => 'test@example.com',
        'subject' => 'Serialization test',
        'body' => 'Body after deserialization.',
      ]);

    $item = new CronActionQueueItem(
      cronActionId: 'serialization_test_action',
      actionPlugin: $mailAction,
      context: [],
      contextId: 'global',
    );

    // Act — serialize and unserialize the queue item
    $serialized = serialize($item);
    /** @var \Drupal\cron_actions\Dto\CronActionQueueItem $restored */
    $restored = unserialize($serialized);

    // Assert — the plugin can still execute without errors after deserialization
    $restored->actionPlugin->execute([]);

    $emails = $this->container->get('state')->get('system.test_mail_collector', []);
    $this->assertNotEmpty($emails, 'MailAction must send an email after deserialization.');

    $lastEmail = end($emails);
    $this->assertSame('test@example.com', $lastEmail['to']);
  }

}
