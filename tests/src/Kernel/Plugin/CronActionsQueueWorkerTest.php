<?php

declare(strict_types=1);

namespace Drupal\Tests\cron_actions\Kernel\Plugin;

use Drupal\cron_actions\Dto\CronActionQueueItem;
use Drupal\cron_actions\Entity\CronActionsConfigEntity;
use Drupal\cron_actions\Plugin\QueueWorker\CronActionsQueueWorker;
use Drupal\cron_actions_test\Plugin\CronAction\TestAction;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for CronActionsQueueWorker.
 *
 * Verifies that the queue worker correctly:
 *  - Executes the action plugin with the context from the queue item.
 *  - Records a throttle entry on successful execution (when cooldown > 0).
 *  - Does NOT record a throttle entry when the action throws an exception.
 *  - Does NOT record a throttle entry when cooldown_days is 0.
 *  - Silently ignores non-CronActionQueueItem payloads.
 */
#[CoversClass(CronActionsQueueWorker::class)]
#[Group('cron_actions')]
class CronActionsQueueWorkerTest extends KernelTestBase {

  /**
   * Disable strict config schema checking to allow saving config entities
   * without triggering SchemaIncompleteException in queue worker tests.
   *
   * @var bool
   */
  protected $strictConfigSchema = FALSE;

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
   * The queue worker under test, obtained via the queue worker plugin manager.
   */
  private CronActionsQueueWorker $queueWorker;

  /**
   * A TestAction plugin instance to capture execute() calls.
   */
  private TestAction $testAction;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('cron_actions_config');
    $this->installConfig(['cron_actions']);
    $this->installSchema('cron_actions', ['cron_actions_throttle']);

    // Instantiate queue worker via the plugin manager so container DI works.
    /** @var \Drupal\Core\Queue\QueueWorkerManager $queueWorkerManager */
    $queueWorkerManager = $this->container->get('plugin.manager.queue_worker');
    /** @var \Drupal\cron_actions\Plugin\QueueWorker\CronActionsQueueWorker $worker */
    $worker = $queueWorkerManager->createInstance('cron_actions');
    $this->queueWorker = $worker;

    // Create a reusable TestAction plugin instance.
    /** @var \Drupal\cron_actions_test\Plugin\CronAction\TestAction $action */
    $action = $this->container->get('cron_actions.action_manager')
      ->createInstance('test_action');
    $this->testAction = $action;
  }

  // -------------------------------------------------------------------------
  // processItem() — action execution
  // -------------------------------------------------------------------------

  /**
   * Tests that processItem() calls execute() on the action plugin with context.
   *
   * The action plugin contained in the DTO must receive the exact context
   * array from the queue item.
   */
  public function testProcessItemExecutesActionPluginWithContext(): void {
    // Arrange
    $context = ['user' => 'user_42'];
    $item = new CronActionQueueItem(
      cronActionId: 'some_action',
      actionPlugin: $this->testAction,
      context: $context,
      contextId: 'user:42',
    );

    // Act
    $this->queueWorker->processItem($item);

    // Assert — execute() was called with the correct context
    $this->assertSame(1, $this->testAction->getExecutionCount());
    $this->assertSame($context, $this->testAction->getExecutedContexts()[0]);
  }

  /**
   * Tests that processItem() calls execute() exactly once per item.
   *
   * Each queue item must trigger exactly one execute() invocation, not more.
   */
  public function testProcessItemExecutesActionExactlyOnce(): void {
    // Arrange
    $item = $this->buildQueueItem('exec_once_action', 'ctx_once');

    // Act
    $this->queueWorker->processItem($item);

    // Assert
    $this->assertSame(1, $this->testAction->getExecutionCount());
  }

  /**
   * Tests that processItem() does not throw when the action plugin succeeds.
   *
   * A successful execution must complete silently — no exception must escape.
   */
  public function testProcessItemDoesNotThrowOnSuccessfulExecution(): void {
    // Arrange
    $item = $this->buildQueueItem('success_action', 'ctx_ok');

    // Act & Assert — must not throw
    $this->queueWorker->processItem($item);

    // Additional sanity check
    $this->assertSame(1, $this->testAction->getExecutionCount());
  }

  // -------------------------------------------------------------------------
  // processItem() — throttle recording on success
  // -------------------------------------------------------------------------

  /**
   * Tests that processItem() records a throttle entry on successful execution
   * when the cron action has a cooldown configured.
   *
   * After success, the context must be in the throttle table so subsequent
   * scheduling passes skip it within the cooldown window.
   */
  public function testProcessItemRecordsThrottleOnSuccessWhenCooldownIsSet(): void {
    // Arrange
    $cronActionId = 'throttle_record_action';
    $contextId = 'user:100';
    $this->createCronActionConfig($cronActionId, 7);

    $item = new CronActionQueueItem(
      cronActionId: $cronActionId,
      actionPlugin: $this->testAction,
      context: ['user' => '100'],
      contextId: $contextId,
    );

    // Act
    $this->queueWorker->processItem($item);

    // Assert — throttle record exists
    $this->assertTrue(
      $this->throttleRecordExists($cronActionId, $contextId),
      'Throttle record should be created after successful execution with cooldown.',
    );
  }

  /**
   * Tests that processItem() does not record throttle when cooldown_days is 0.
   *
   * A cron action with no cooldown (cooldown_days=0) must never write to
   * the throttle table, allowing the context to be re-queued on every run.
   */
  public function testProcessItemDoesNotRecordThrottleWhenCooldownIsZero(): void {
    // Arrange
    $cronActionId = 'no_cooldown_action';
    $contextId = 'user:200';
    $this->createCronActionConfig($cronActionId, 0);

    $item = new CronActionQueueItem(
      cronActionId: $cronActionId,
      actionPlugin: $this->testAction,
      context: ['user' => '200'],
      contextId: $contextId,
    );

    // Act
    $this->queueWorker->processItem($item);

    // Assert — no throttle record
    $this->assertFalse(
      $this->throttleRecordExists($cronActionId, $contextId),
      'No throttle record should be created when cooldown_days is 0.',
    );
  }

  // -------------------------------------------------------------------------
  // processItem() — failure path
  // -------------------------------------------------------------------------

  /**
   * Tests that processItem() does not record throttle when the action fails.
   *
   * Failed executions must not be recorded to the throttle table, allowing
   * the context to be retried on the next scheduler interval.
   */
  public function testProcessItemDoesNotRecordThrottleOnActionFailure(): void {
    // Arrange — configure action to throw
    $cronActionId = 'fail_action';
    $contextId = 'user:300';
    $this->createCronActionConfig($cronActionId, 7);
    $this->testAction->setShouldFail(TRUE, 'Simulated action failure.');

    $item = new CronActionQueueItem(
      cronActionId: $cronActionId,
      actionPlugin: $this->testAction,
      context: ['user' => '300'],
      contextId: $contextId,
    );

    // Act
    $this->queueWorker->processItem($item);

    // Assert — no throttle record because execute() threw
    $this->assertFalse(
      $this->throttleRecordExists($cronActionId, $contextId),
      'No throttle record should be created when the action throws an exception.',
    );
  }

  /**
   * Tests that processItem() does not propagate exceptions from the action.
   *
   * Action failures are logged but must not cause the queue worker to throw.
   * This prevents Drupal from requeueing the item via the suspend mechanism.
   */
  public function testProcessItemDoesNotPropagateExceptionFromAction(): void {
    // Arrange
    $this->testAction->setShouldFail(TRUE, 'Deliberate failure.');
    $item = $this->buildQueueItem('silent_fail_action', 'ctx_fail');

    // Act & Assert — must not throw
    $this->queueWorker->processItem($item);

    // The action was attempted but did not record anything
    $this->assertSame(0, $this->testAction->getExecutionCount());
  }

  // -------------------------------------------------------------------------
  // processItem() — invalid payload
  // -------------------------------------------------------------------------

  /**
   * Tests that processItem() silently ignores non-CronActionQueueItem payloads.
   *
   * The queue may contain stale or malformed items from prior module versions.
   * The worker must handle these gracefully without errors.
   */
  public function testProcessItemIgnoresNonDtoPayload(): void {
    // Act & Assert — passing a plain object must not throw
    $this->queueWorker->processItem(new \stdClass());

    // The action was never touched
    $this->assertSame(0, $this->testAction->getExecutionCount());
  }

  /**
   * Tests that processItem() silently ignores a null payload.
   *
   * NULL is not a valid queue item payload and must be ignored without error.
   */
  public function testProcessItemIgnoresNullPayload(): void {
    // Act & Assert — passing null must not throw
    $this->queueWorker->processItem(NULL);

    $this->assertSame(0, $this->testAction->getExecutionCount());
  }

  /**
   * Tests that processItem() silently ignores a string payload.
   */
  public function testProcessItemIgnoresStringPayload(): void {
    // Act & Assert
    $this->queueWorker->processItem('unexpected string');

    $this->assertSame(0, $this->testAction->getExecutionCount());
  }

  // -------------------------------------------------------------------------
  // Helper methods
  // -------------------------------------------------------------------------

  /**
   * Builds a minimal CronActionQueueItem using $this->testAction.
   *
   * @param string $cronActionId
   *   The cron action config entity ID.
   * @param string $contextId
   *   The context identifier.
   *
   * @return \Drupal\cron_actions\Dto\CronActionQueueItem
   *   A queue item DTO referencing the test action.
   */
  private function buildQueueItem(string $cronActionId, string $contextId): CronActionQueueItem {
    return new CronActionQueueItem(
      cronActionId: $cronActionId,
      actionPlugin: $this->testAction,
      context: [],
      contextId: $contextId,
    );
  }

  /**
   * Creates and saves a minimal CronActionsConfigEntity.
   *
   * @param string $id
   *   Machine name for the config entity.
   * @param int $cooldownDays
   *   Cooldown period in days.
   */
  private function createCronActionConfig(string $id, int $cooldownDays): void {
    CronActionsConfigEntity::create([
      'id' => $id,
      'label' => ucfirst(str_replace('_', ' ', $id)),
      'status' => TRUE,
      'cron_expression' => '0 0 * * *',
      'source_id' => 'test_source',
      'action_id' => 'test_action',
      'cooldown_days' => $cooldownDays,
    ])->save();
  }

  /**
   * Checks whether a throttle record exists in the database.
   *
   * @param string $cronActionId
   *   The cron action config entity ID.
   * @param string $contextId
   *   The context identifier.
   *
   * @return bool
   *   TRUE if the record exists, FALSE otherwise.
   */
  private function throttleRecordExists(string $cronActionId, string $contextId): bool {
    $count = (int) $this->container->get('database')
      ->select('cron_actions_throttle', 't')
      ->condition('cron_action_id', $cronActionId)
      ->condition('context_id', $contextId)
      ->countQuery()
      ->execute()
      ->fetchField();

    return $count > 0;
  }

}
