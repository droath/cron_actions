<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Plugin\CronActionSource;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Manages CronActionSource plugins.
 *
 * Discovers source plugins using annotation-based discovery and provides
 * methods for plugin instantiation and compatibility checking.
 */
class CronActionSourceManager extends DefaultPluginManager {
  /**
   * Creates a new CronActionSourceManager instance.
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
      'Plugin/CronActionSource',
      $namespaces,
      $module_handler,
      CronActionSourceInterface::class,
      'Drupal\cron_actions\Annotation\CronActionSource',
    );

    $this->alterInfo('cron_action_source_info');
    $this->setCacheBackend($cache_backend, 'cron_action_source_plugins');
  }
}
