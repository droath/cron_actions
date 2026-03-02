<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Plugin\CronAction;

use Drupal\Core\Plugin\PluginFormInterface;
use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Component\Plugin\PluginInspectionInterface;

/**
 * Defines the interface for CronAction plugins.
 *
 * Action plugins execute operations using context provided by a CronActionSource
 * plugin. They declare required context types so the system can match them with
 * compatible source plugins.
 */
interface CronActionInterface extends ConfigurableInterface, PluginFormInterface, PluginInspectionInterface {
  /**
   * Returns entity type IDs this action requires in context.
   *
   * Used for compatibility matching with Source plugins. An action is
   * compatible when the source provides at least the types required here
   * (required types ⊆ source provided types).
   *
   * @return string[]
   *   Array of required entity type IDs. Return empty array if the action
   *   works with any context.
   */
  public function getRequiredContextTypes(): array;

  /**
   * Executes the action with the provided context.
   *
   * @param array<string, mixed> $context
   *   Context array from the source plugin, keyed by entity type ID.
   *   e.g. ['user' => $userEntity, 'node' => $nodeEntity]
   *
   * @throws \Exception
   *   If action execution fails. Failures are logged and the context is not
   *   recorded to the throttle table, allowing retry on the next interval.
   */
  public function execute(array $context): void;
}
