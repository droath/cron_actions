<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Annotation;

use Drupal\Component\Annotation\Plugin;

/**
 * Defines the CronAction plugin annotation.
 *
 * CronAction plugins execute operations with context provided by a
 * CronActionSource plugin. Plugins declare required context types via
 * getRequiredContextTypes(), which the system uses to filter compatible
 * actions for a given source.
 *
 * Plugin namespace: Plugin\CronAction
 *
 * @see \Drupal\cron_actions\Plugin\CronAction\CronActionInterface
 * @see \Drupal\cron_actions\Plugin\CronAction\CronActionBase
 * @see \Drupal\cron_actions\Plugin\CronAction\CronActionManager
 *
 * @Annotation
 */
class CronAction extends Plugin {

  /**
   * The plugin ID.
   *
   * @var string
   */
  public string $id;

  /**
   * The human-readable name of the action plugin.
   *
   * @var \Drupal\Core\Annotation\Translation
   *
   * @ingroup plugin_translatable
   */
  public $label;

  /**
   * An optional description of what this action does.
   *
   * @var \Drupal\Core\Annotation\Translation|null
   *
   * @ingroup plugin_translatable
   */
  public $description;

  /**
   * Entity type IDs this action requires in context.
   *
   * Used for compatibility matching during plugin discovery without needing
   * to instantiate plugins. Action is compatible when required types ⊆ source
   * provided types. Defaults to [] meaning the action works with any context.
   *
   * @var string[]
   */
  public array $required_context_types = [];

}
