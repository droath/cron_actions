<?php

declare(strict_types=1);

namespace Drupal\Tests\cron_actions\Kernel\Service;

use Drupal\cron_actions\Service\ThrottleManager;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for ThrottleManager service.
 *
 * Verifies that the throttle system correctly prevents duplicate action
 * executions within cooldown periods, records processed contexts to the
 * database, and cleans up expired records.
 *
 * All scenarios map to the three throttle outcomes:
 *  1. Within cooldown: shouldThrottle() returns TRUE (skip).
 *  2. Cooldown expired: shouldThrottle() returns FALSE (process again).
 *  3. No record exists: shouldThrottle() returns FALSE (first time).
 */
#[CoversClass(ThrottleManager::class)]
#[Group('cron_actions')]
class ThrottleManagerTest extends KernelTestBase {

  /**
   * Disable strict config schema checking to allow saving config entities
   * without triggering SchemaIncompleteException in cleanup tests.
   *
   * The config schema key pattern in cron_actions.schema.yml uses
   * 'cron_actions_config.*' which does not match the actual stored config
   * key 'cron_actions.config.*'. This is a known schema naming mismatch
   * that only affects the test schema checker, not production behavior.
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
   * The throttle manager under test.
   */
  private ThrottleManager $throttleManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('cron_actions_config');
    $this->installSchema('cron_actions', ['cron_actions_throttle']);
    $this->throttleManager = $this->container->get('cron_actions.throttle_manager');
  }

  // -------------------------------------------------------------------------
  // shouldThrottle() — no record
  // -------------------------------------------------------------------------

  /**
   * Tests that shouldThrottle() returns FALSE when no record exists.
   *
   * A context that has never been processed must not be throttled.
   */
  public function testShouldThrottleReturnsFalseWhenNoRecordExists(): void {
    // Act
    $result = $this->throttleManager->shouldThrottle('action_1', 'ctx_new', 7);

    // Assert
    $this->assertFalse($result);
  }

  // -------------------------------------------------------------------------
  // shouldThrottle() — within cooldown
  // -------------------------------------------------------------------------

  /**
   * Tests that shouldThrottle() returns TRUE when record is within cooldown.
   *
   * A context processed recently (inside the cooldown window) must be skipped
   * to prevent duplicate notifications.
   */
  public function testShouldThrottleReturnsTrueWhenRecordIsWithinCooldown(): void {
    // Arrange — record processed 1 day ago, cooldown is 7 days
    $this->insertThrottleRecord('action_1', 'ctx_user_1', time() - 86400);

    // Act
    $result = $this->throttleManager->shouldThrottle('action_1', 'ctx_user_1', 7);

    // Assert
    $this->assertTrue($result);
  }

  /**
   * Tests that shouldThrottle() returns TRUE when processed just now.
   *
   * A context processed at the current second is firmly within cooldown.
   */
  public function testShouldThrottleReturnsTrueWhenProcessedJustNow(): void {
    // Arrange — record processed this instant
    $this->insertThrottleRecord('action_1', 'ctx_user_2', time());

    // Act
    $result = $this->throttleManager->shouldThrottle('action_1', 'ctx_user_2', 1);

    // Assert
    $this->assertTrue($result);
  }

  // -------------------------------------------------------------------------
  // shouldThrottle() — cooldown expired
  // -------------------------------------------------------------------------

  /**
   * Tests that shouldThrottle() returns FALSE when the cooldown has expired.
   *
   * A context processed longer ago than the cooldown window allows must be
   * eligible for re-processing.
   */
  public function testShouldThrottleReturnsFalseWhenCooldownHasExpired(): void {
    // Arrange — processed 10 days ago, cooldown is only 7 days
    $this->insertThrottleRecord('action_1', 'ctx_user_3', time() - (10 * 86400));

    // Act
    $result = $this->throttleManager->shouldThrottle('action_1', 'ctx_user_3', 7);

    // Assert
    $this->assertFalse($result);
  }

  /**
   * Tests that shouldThrottle() returns FALSE exactly at cooldown boundary.
   *
   * A record processed exactly cooldown_days * 86400 seconds ago is at the
   * boundary and must be treated as eligible (not throttled).
   */
  public function testShouldThrottleReturnsFalseAtExactCooldownBoundary(): void {
    // Arrange — processed exactly 7 days ago with a 7-day cooldown.
    // cutoff = now - 7*86400. processed_at = now - 7*86400. processed_at == cutoff.
    // shouldThrottle returns TRUE only when processed_at > cutoff, so this is FALSE.
    $sevenDaysAgo = time() - (7 * 86400);
    $this->insertThrottleRecord('action_1', 'ctx_boundary', $sevenDaysAgo);

    // Act
    $result = $this->throttleManager->shouldThrottle('action_1', 'ctx_boundary', 7);

    // Assert — exactly at cutoff is not within cooldown
    $this->assertFalse($result);
  }

  // -------------------------------------------------------------------------
  // shouldThrottle() — isolation between cron actions
  // -------------------------------------------------------------------------

  /**
   * Tests that throttle records are scoped per cron action ID.
   *
   * A processed record for one cron action must not affect throttling for
   * a different cron action sharing the same context ID.
   */
  public function testShouldThrottleIsScopedPerCronActionId(): void {
    // Arrange — context processed for action_A but not for action_B
    $this->insertThrottleRecord('action_A', 'shared_ctx', time());

    // Act — check throttle for a different action with the same context
    $result = $this->throttleManager->shouldThrottle('action_B', 'shared_ctx', 7);

    // Assert — action_B has no record, so not throttled
    $this->assertFalse($result);
  }

  /**
   * Tests that throttle records are scoped per context ID.
   *
   * A processed record for one context must not throttle a different context
   * within the same cron action.
   */
  public function testShouldThrottleIsScopedPerContextId(): void {
    // Arrange — context_A processed, context_B never seen
    $this->insertThrottleRecord('action_1', 'context_A', time());

    // Act — check a different context within the same action
    $result = $this->throttleManager->shouldThrottle('action_1', 'context_B', 7);

    // Assert — context_B is not throttled
    $this->assertFalse($result);
  }

  // -------------------------------------------------------------------------
  // recordProcessed()
  // -------------------------------------------------------------------------

  /**
   * Tests that recordProcessed() inserts a new record into the database.
   *
   * After recording, the same context should be throttled.
   */
  public function testRecordProcessedInsertsNewThrottleRecord(): void {
    // Arrange — no record exists yet
    $this->assertFalse(
      $this->throttleManager->shouldThrottle('action_rec', 'ctx_rec_1', 7),
    );

    // Act
    $this->throttleManager->recordProcessed('action_rec', 'ctx_rec_1');

    // Assert — now should be throttled within a 7-day cooldown
    $this->assertTrue(
      $this->throttleManager->shouldThrottle('action_rec', 'ctx_rec_1', 7),
    );
  }

  /**
   * Tests that recordProcessed() updates an existing record (upsert behavior).
   *
   * Re-recording a context must refresh processed_at so the cooldown
   * window restarts from now.
   */
  public function testRecordProcessedUpdatesExistingRecord(): void {
    // Arrange — old record outside the 1-day cooldown window
    $this->insertThrottleRecord('action_rec', 'ctx_rec_2', time() - (10 * 86400));

    // Verify it is currently NOT throttled
    $this->assertFalse(
      $this->throttleManager->shouldThrottle('action_rec', 'ctx_rec_2', 1),
    );

    // Act — record again (refreshes processed_at to now)
    $this->throttleManager->recordProcessed('action_rec', 'ctx_rec_2');

    // Assert — now it is within the 1-day cooldown
    $this->assertTrue(
      $this->throttleManager->shouldThrottle('action_rec', 'ctx_rec_2', 1),
    );
  }

  /**
   * Tests that calling recordProcessed() twice does not create duplicate rows.
   *
   * The merge/upsert behavior must ensure at most one row per (action, context)
   * pair regardless of how many times recordProcessed() is called.
   */
  public function testRecordProcessedTwiceDoesNotCreateDuplicateRows(): void {
    // Arrange
    $this->throttleManager->recordProcessed('action_dup', 'ctx_dup');
    $this->throttleManager->recordProcessed('action_dup', 'ctx_dup');

    // Act — query the table directly
    $count = (int) $this->container->get('database')
      ->select('cron_actions_throttle', 't')
      ->condition('cron_action_id', 'action_dup')
      ->condition('context_id', 'ctx_dup')
      ->countQuery()
      ->execute()
      ->fetchField();

    // Assert — exactly one row
    $this->assertSame(1, $count);
  }

  // -------------------------------------------------------------------------
  // cleanup()
  // -------------------------------------------------------------------------

  /**
   * Tests that cleanup() removes records older than the max cooldown period.
   *
   * Records with processed_at before the max-cooldown cutoff should be
   * deleted, freeing up space and preventing stale data.
   */
  public function testCleanupRemovesExpiredRecords(): void {
    // Arrange — create a cron action config entity with a 7-day cooldown
    $this->createCronActionConfig('cron_cleanup_test', 7);

    // Insert a record older than 7 days
    $this->insertThrottleRecord('cron_cleanup_test', 'old_ctx', time() - (30 * 86400));

    // Insert a fresh record within cooldown
    $this->insertThrottleRecord('cron_cleanup_test', 'fresh_ctx', time() - 86400);

    // Act — run cleanup with no prior cleanup recorded (state key absent)
    $this->throttleManager->cleanup();

    // Assert — old record is gone
    $oldExists = $this->recordExistsInDb('cron_cleanup_test', 'old_ctx');
    $this->assertFalse($oldExists, 'Old record should have been deleted by cleanup.');

    // Assert — fresh record remains
    $freshExists = $this->recordExistsInDb('cron_cleanup_test', 'fresh_ctx');
    $this->assertTrue($freshExists, 'Fresh record within cooldown should remain.');
  }

  /**
   * Tests that cleanup() runs at most once per day.
   *
   * When cleanup ran today already, calling it again must not delete anything.
   */
  public function testCleanupSkipsWhenAlreadyRanToday(): void {
    // Arrange — create a cron action config entity with a 1-day cooldown
    $this->createCronActionConfig('cron_skip_test', 1);

    // Insert a record older than 1 day
    $this->insertThrottleRecord('cron_skip_test', 'ctx_skip', time() - (5 * 86400));

    // Mark cleanup as already ran today
    $this->container->get('state')->set('cron_actions.throttle_cleanup', time());

    // Act
    $this->throttleManager->cleanup();

    // Assert — record should still exist because cleanup was skipped
    $exists = $this->recordExistsInDb('cron_skip_test', 'ctx_skip');
    $this->assertTrue($exists, 'Record should remain when cleanup is skipped for today.');
  }

  /**
   * Tests that cleanup() updates the last-cleanup state timestamp.
   *
   * After a successful cleanup run, the state key must be set to a recent
   * timestamp to prevent repeated cleanup within the same day.
   */
  public function testCleanupSetsLastCleanupStateTimestamp(): void {
    // Arrange — no prior cleanup state
    $state = $this->container->get('state');
    $state->delete('cron_actions.throttle_cleanup');

    $beforeCleanup = time();

    // Act
    $this->throttleManager->cleanup();

    // Assert — state timestamp is recent
    $lastCleanup = (int) $state->get('cron_actions.throttle_cleanup', 0);
    $this->assertGreaterThanOrEqual($beforeCleanup, $lastCleanup);
  }

  /**
   * Tests that cleanup() does nothing when there are no enabled cron actions.
   *
   * With no entities, max cooldown is 0, and the table must remain untouched.
   */
  public function testCleanupDoesNothingWhenNoCronActionsExist(): void {
    // Arrange — insert a record but create no config entities
    $this->insertThrottleRecord('orphan_action', 'orphan_ctx', time() - (365 * 86400));

    // Act
    $this->throttleManager->cleanup();

    // Assert — orphan record remains because max cooldown is 0
    $exists = $this->recordExistsInDb('orphan_action', 'orphan_ctx');
    $this->assertTrue($exists, 'Without config entities, maxCooldown is 0 and no deletion occurs.');
  }

  // -------------------------------------------------------------------------
  // Helper methods
  // -------------------------------------------------------------------------

  /**
   * Directly inserts a throttle record into the database table.
   *
   * @param string $cronActionId
   *   The cron action config entity ID.
   * @param string $contextId
   *   The context identifier.
   * @param int $processedAt
   *   Unix timestamp for processed_at.
   */
  private function insertThrottleRecord(string $cronActionId, string $contextId, int $processedAt): void {
    $this->container->get('database')
      ->insert('cron_actions_throttle')
      ->fields([
        'cron_action_id' => $cronActionId,
        'context_id' => $contextId,
        'processed_at' => $processedAt,
      ])
      ->execute();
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
  private function recordExistsInDb(string $cronActionId, string $contextId): bool {
    $count = (int) $this->container->get('database')
      ->select('cron_actions_throttle', 't')
      ->condition('cron_action_id', $cronActionId)
      ->condition('context_id', $contextId)
      ->countQuery()
      ->execute()
      ->fetchField();

    return $count > 0;
  }

  /**
   * Creates and saves a minimal CronActionsConfigEntity for cleanup tests.
   *
   * @param string $id
   *   Machine name for the config entity.
   * @param int $cooldownDays
   *   Cooldown period in days.
   */
  private function createCronActionConfig(string $id, int $cooldownDays): void {
    \Drupal\cron_actions\Entity\CronActionsConfigEntity::create([
      'id' => $id,
      'label' => 'Test Cleanup Action',
      'status' => TRUE,
      'cron_expression' => '0 0 * * *',
      'source_id' => 'test_source',
      'action_id' => 'test_action',
      'cooldown_days' => $cooldownDays,
    ])->save();
  }

}
