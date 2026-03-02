<?php

declare(strict_types=1);

namespace Drupal\cron_actions_test\Plugin\CronActionSource;

use Drupal\cron_actions\Plugin\CronActionSource\CronActionSourceBase;

/**
 * A configurable mock source plugin for testing.
 *
 * Allows tests to inject context data and context type declarations without
 * needing real database queries or entity loading.
 *
 * Usage in tests:
 * @code
 * $plugin = $this->container->get('plugin.manager.cron_action_source')
 *   ->createInstance('test_source');
 * $plugin->setContextsToYield([['user' => $user]]);
 * @endcode
 *
 * @CronActionSource(
 *   id = "test_source",
 *   label = @Translation("Test Source")
 * )
 */
class TestSource extends CronActionSourceBase {

  /**
   * Context arrays to yield when evaluate() is called.
   *
   * @var array<int, array<string, mixed>>
   */
  protected array $contextsToYield = [];

  /**
   * Entity type IDs this source declares it provides.
   *
   * @var string[]
   */
  protected array $contextTypes = ['user'];

  /**
   * Sets the context arrays that evaluate() will yield.
   *
   * @param array<int, array<string, mixed>> $contexts
   *   Each element is a context array keyed by entity type ID.
   */
  public function setContextsToYield(array $contexts): void {
    $this->contextsToYield = $contexts;
  }

  /**
   * Sets the context types this source declares.
   *
   * @param string[] $contextTypes
   *   Array of entity type IDs.
   */
  public function setContextTypes(array $contextTypes): void {
    $this->contextTypes = $contextTypes;
  }

  /**
   * {@inheritdoc}
   */
  public function getContextTypes(): array {
    return $this->contextTypes;
  }

  /**
   * {@inheritdoc}
   */
  public function getContextId(array $context): string {
    // Build a deterministic ID from the keys and any entity IDs present.
    $parts = [];
    foreach ($context as $type => $entity) {
      if (is_object($entity) && method_exists($entity, 'id')) {
        $parts[] = $type . ':' . $entity->id();
      }
      else {
        $parts[] = $type . ':' . (string) $entity;
      }
    }
    return implode('|', $parts);
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['contexts_to_yield' => []];
  }

  /**
   * {@inheritdoc}
   */
  public function evaluate(): \Generator {
    $contexts = !empty($this->contextsToYield)
      ? $this->contextsToYield
      : ($this->configuration['contexts_to_yield'] ?? []);

    foreach ($contexts as $context) {
      yield $context;
    }
  }

}
