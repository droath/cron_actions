<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Dto;

use Drupal\cron_actions\Plugin\CronAction\CronActionInterface;

/**
 * Immutable data transfer object for cron action queue items.
 *
 * Carries the action plugin, context entities, and tracking identifiers
 * through Drupal's queue system. Drupal's Queue API handles native PHP
 * serialization automatically.
 */
final class CronActionQueueItem {
  /**
   * Creates a new CronActionQueueItem.
   *
   * @param string $cronActionId
   *   The cron action config entity ID, used for throttle recording.
   * @param \Drupal\cron_actions\Plugin\CronAction\CronActionInterface $actionPlugin
   *   The fully-configured action plugin instance to execute.
   * @param array<string, mixed> $context
   *   Context array from the source plugin, keyed by entity type ID.
   *   e.g. ['user' => $userEntity, 'node' => $nodeEntity]
   * @param string $contextId
   *   Unique identifier for this context, used for throttle tracking.
   */
  public function __construct(
    public readonly string $cronActionId,
    public readonly CronActionInterface $actionPlugin,
    public readonly array $context,
    public readonly string $contextId,
  ) {
  }

}
