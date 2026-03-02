<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Plugin\CronActionSource;

use Drupal\Core\Plugin\PluginFormInterface;
use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Component\Plugin\PluginInspectionInterface;

/**
 * Defines the interface for CronActionSource plugins.
 *
 * Source plugins evaluate conditions and yield entity context arrays for
 * action execution. They serve as the "trigger" in the cron action pipeline,
 * determining both whether and with what context an action should execute.
 */
interface CronActionSourceInterface extends ConfigurableInterface, PluginFormInterface, PluginInspectionInterface {
  /**
   * Returns entity type IDs this source provides in context.
   *
   * Used for action plugin compatibility matching, Token module integration,
   * and admin UI token browser filtering.
   *
   * @return string[]
   *   Array of entity type IDs (e.g. ['user', 'node']).
   */
  public function getContextTypes(): array;

  /**
   * Returns a unique identifier for the given context.
   *
   * Used by the throttle system to track which contexts have been processed,
   * preventing duplicate notifications within the cooldown period.
   *
   * @param array<string, mixed> $context
   *   The context array as yielded by evaluate().
   *
   * @return string
   *   A unique identifier for this context within this source.
   *   Examples:
   *   - For ['user' => $user]: return (string) $user->id()
   *   - For ['user' => $user, 'node' => $node]: return $user->id() . ':' . $node->id()
   */
  public function getContextId(array $context): string;

  /**
   * Evaluates conditions and yields context objects.
   *
   * Each yielded array becomes a separate queue item containing fully-loaded
   * entity objects. Drupal's Queue API handles serialization automatically.
   * Yield nothing if no actions should be executed.
   *
   * @return \Generator<array<string, mixed>>
   *   Generator yielding context arrays keyed by entity type ID.
   *   e.g. ['user' => $userEntity, 'node' => $nodeEntity]
   */
  public function evaluate(): \Generator;
}
