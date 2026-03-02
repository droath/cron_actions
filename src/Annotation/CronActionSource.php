<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Annotation;

use Drupal\Component\Annotation\Plugin;

/**
 * Defines the CronActionSource plugin annotation.
 *
 * CronActionSource plugins evaluate conditions and yield entity context
 * arrays for action execution. Each plugin defines what entity types it
 * provides via getContextTypes(), enabling Action plugin compatibility matching.
 *
 * Plugin namespace: Plugin\CronActionSource
 *
 * @see \Drupal\cron_actions\Plugin\CronActionSource\CronActionSourceInterface
 * @see \Drupal\cron_actions\Plugin\CronActionSource\CronActionSourceBase
 * @see \Drupal\cron_actions\Plugin\CronActionSource\CronActionSourceManager
 *
 * @Annotation
 */
class CronActionSource extends Plugin {

  /**
   * The plugin ID.
   *
   * @var string
   */
  public string $id;

  /**
   * The human-readable name of the source plugin.
   *
   * @var \Drupal\Core\Annotation\Translation
   *
   * @ingroup plugin_translatable
   */
  public $label;

  /**
   * An optional description of what conditions this source evaluates.
   *
   * @var \Drupal\Core\Annotation\Translation|null
   *
   * @ingroup plugin_translatable
   */
  public $description;

}
