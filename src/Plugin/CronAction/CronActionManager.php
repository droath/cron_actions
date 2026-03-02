<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Plugin\CronAction;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Manages CronAction plugins.
 *
 * Discovers action plugins using annotation-based discovery and provides
 * methods for plugin instantiation and source compatibility filtering.
 */
class CronActionManager extends DefaultPluginManager {
  /**
   * Creates a new CronActionManager instance.
   *
   * @param \Traversable<string, string> $namespaces
   *   An object that implements \Traversable which contains the root paths
   *   keyed by the corresponding namespace to look for plugin implementations.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   Cache backend instance to use.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler to invoke the alter hook with.
   */
  public function __construct(
    \Traversable $namespaces,
    CacheBackendInterface $cache_backend,
    ModuleHandlerInterface $module_handler,
  ) {
    parent::__construct(
      'Plugin/CronAction',
      $namespaces,
      $module_handler,
      CronActionInterface::class,
      'Drupal\cron_actions\Annotation\CronAction',
    );

    $this->alterInfo('cron_action_info');
    $this->setCacheBackend($cache_backend, 'cron_action_plugins');
  }

  /**
   * Returns action plugin definitions compatible with the given source types.
   *
   * An action is compatible when its required context types are a subset of
   * the types provided by the source (required ⊆ provided).
   *
   * @param string[] $sourceContextTypes
   *   Entity type IDs provided by the source plugin.
   *
   * @return array<string, mixed>
   *   Plugin definitions keyed by plugin ID.
   */
  public function getCompatibleDefinitions(array $sourceContextTypes): array {
    return array_filter(
      $this->getDefinitions(),
      fn (array $definition) => $this->isCompatible($definition, $sourceContextTypes),
    );
  }

  /**
   * Checks if a plugin definition is compatible with the given source types.
   *
   * @param array<string, mixed> $definition
   *   The action plugin definition.
   * @param string[] $sourceContextTypes
   *   Entity type IDs provided by the source plugin.
   */
  private function isCompatible(array $definition, array $sourceContextTypes): bool {
    $requiredTypes = $definition['required_context_types'] ?? [];

    return empty(array_diff($requiredTypes, $sourceContextTypes));
  }
}
