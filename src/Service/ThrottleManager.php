<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Service;

use Drupal\Core\Database\Connection;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Manages throttle tracking to prevent duplicate action executions.
 *
 * Uses the cron_actions_throttle database table to track processed contexts
 * and enforce cooldown periods between executions.
 */
class ThrottleManager {
  public function __construct(
    protected readonly Connection $database,
    protected readonly StateInterface $state,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly LoggerChannelInterface $logger,
  ) {
  }

  /**
   * Checks if a context should be throttled (skipped).
   *
   * @param string $cronActionId
   *   The cron action config entity ID.
   * @param string $contextId
   *   The context identifier from Source::getContextId().
   * @param int $cooldownDays
   *   Days to wait before re-processing. Must be greater than 0.
   *
   * @return bool
   *   TRUE if the context should be skipped, FALSE to process.
   */
  public function shouldThrottle(string $cronActionId, string $contextId, int $cooldownDays): bool {
    $cutoff = time() - ($cooldownDays * 86400);

    try {
      $processedAt = $this->database->select('cron_actions_throttle', 't')
        ->fields('t', ['processed_at'])
        ->condition('cron_action_id', $cronActionId)
        ->condition('context_id', $contextId)
        ->execute()
        ->fetchField();

      return $processedAt !== FALSE && (int) $processedAt > $cutoff;
    } catch (\Exception $e) {
      $this->logger->warning('Throttle check failed, processing anyway: @message', [
        '@message' => $e->getMessage(),
      ]);

      return FALSE;
    }
  }

  /**
   * Records that a context was successfully processed.
   *
   * @param string $cronActionId
   *   The cron action config entity ID.
   * @param string $contextId
   *   The context identifier from Source::getContextId().
   */
  public function recordProcessed(string $cronActionId, string $contextId): void {
    $this->database->merge('cron_actions_throttle')
      ->keys([
        'cron_action_id' => $cronActionId,
        'context_id' => $contextId,
      ])
      ->fields([
        'processed_at' => time(),
      ])
      ->execute();
  }

  /**
   * Cleans up expired throttle records.
   *
   * Runs at most once per day. Removes records older than the maximum cooldown
   * period across all enabled cron actions.
   */
  public function cleanup(): void {
    $lastCleanup = (int) $this->state->get('cron_actions.throttle_cleanup', 0);

    if ($lastCleanup > strtotime('today')) {
      return;
    }

    $maxCooldown = $this->getMaxCooldownDays();

    if ($maxCooldown > 0) {
      $cutoff = time() - ($maxCooldown * 86400);

      $this->database->delete('cron_actions_throttle')
        ->condition('processed_at', $cutoff, '<')
        ->execute();
    }

    $this->state->set('cron_actions.throttle_cleanup', time());
  }

  /**
   * Returns the maximum cooldown days across all enabled cron actions.
   */
  private function getMaxCooldownDays(): int {
    $storage = $this->entityTypeManager->getStorage('cron_actions_config');
    $cronActions = $storage->loadByProperties(['status' => TRUE]);

    $max = 0;
    foreach ($cronActions as $cronAction) {
      /** @var \Drupal\cron_actions\Entity\CronActionsConfigEntity $cronAction */
      $max = max($max, $cronAction->getCooldownDays());
    }

    return $max;
  }
}
