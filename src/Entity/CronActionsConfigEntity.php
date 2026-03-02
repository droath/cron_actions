<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Entity;

use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\cron_actions\Form\CronActionsDeleteForm;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\cron_actions\Form\CronActionsConfigEntityForm;
use Drupal\cron_actions\Controller\CronActionsListBuilder;
use Drupal\cron_actions\Plugin\CronAction\CronActionInterface;
use Drupal\cron_actions\Plugin\CronActionSource\CronActionSourceInterface;

/**
 * Defines the Cron Actions configuration entity.
 */
#[ConfigEntityType(
  id: 'cron_actions_config',
  label: new TranslatableMarkup('Cron Action'),
  label_collection: new TranslatableMarkup('Cron Actions'),
  label_singular: new TranslatableMarkup('cron action'),
  label_plural: new TranslatableMarkup('cron actions'),
  config_prefix: 'config',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'status' => 'status',
  ],
  handlers: [
    'list_builder' => CronActionsListBuilder::class,
    'form' => [
      'add' => CronActionsConfigEntityForm::class,
      'edit' => CronActionsConfigEntityForm::class,
      'delete' => CronActionsDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/system/cron-actions',
    'add-form' => '/admin/config/system/cron-actions/add',
    'edit-form' => '/admin/config/system/cron-actions/{cron_actions_config}/edit',
    'delete-form' => '/admin/config/system/cron-actions/{cron_actions_config}/delete',
  ],
  admin_permission: 'administer cron actions',
  label_count: [
    'singular' => '@count cron action',
    'plural' => '@count cron actions',
  ],
  config_export: [
    'id',
    'label',
    'status',
    'interval',
    'source_id',
    'source_configuration',
    'action_id',
    'action_configuration',
    'cooldown_days',
  ],
)]
class CronActionsConfigEntity extends ConfigEntityBase {
  /** The cron action ID. */
  protected string $id = '';

  /** The cron action label. */
  protected string $label = '';

  /**
   * The scheduling interval.
   *
   * One of: hourly, daily, weekly.
   */
  protected string $interval = 'daily';

  /** The source plugin ID. */
  protected string $source_id = '';

  /**
   * The source plugin configuration.
   *
   * @var array<string, mixed>
   */
  protected array $source_configuration = [];

  /** The action plugin ID. */
  protected string $action_id = '';

  /**
   * The action plugin configuration.
   *
   * @var array<string, mixed>
   */
  protected array $action_configuration = [];

  /**
   * The cooldown period in days.
   *
   * 0 means no throttling.
   */
  protected int $cooldown_days = 0;

  /**
   * Returns the scheduling interval identifier.
   */
  public function getInterval(): string {
    return $this->interval;
  }

  /**
   * Returns the interval duration in seconds.
   */
  public function getIntervalSeconds(): int {
    return match ($this->interval) {
      'hourly' => 3600,
      'weekly' => 604800,
      default => 86400,
    };
  }

  /**
   * Returns the source plugin ID.
   */
  public function getSourceId(): string {
    return $this->source_id;
  }

  /**
   * Returns the source plugin configuration.
   *
   * @return array<string, mixed>
   */
  public function getSourceConfiguration(): array {
    return $this->source_configuration;
  }

  /**
   * Returns the configured source plugin instance.
   *
   * @throws \Drupal\Component\Plugin\Exception\PluginException
   */
  public function getSourcePlugin(): CronActionSourceInterface {
    /** @var \Drupal\cron_actions\Plugin\CronActionSource\CronActionSourceManager $manager */
    $manager = \Drupal::service('cron_actions.source_manager');
    /** @var \Drupal\cron_actions\Plugin\CronActionSource\CronActionSourceInterface $plugin */
    $plugin = $manager->createInstance($this->source_id, $this->source_configuration);

    return $plugin;
  }

  /**
   * Returns the action plugin ID.
   */
  public function getActionId(): string {
    return $this->action_id;
  }

  /**
   * Returns the action plugin configuration.
   *
   * @return array<string, mixed>
   */
  public function getActionConfiguration(): array {
    return $this->action_configuration;
  }

  /**
   * Returns the configured action plugin instance.
   *
   * @throws \Drupal\Component\Plugin\Exception\PluginException
   */
  public function getActionPlugin(): CronActionInterface {
    /** @var \Drupal\cron_actions\Plugin\CronAction\CronActionManager $manager */
    $manager = \Drupal::service('cron_actions.action_manager');
    /** @var \Drupal\cron_actions\Plugin\CronAction\CronActionInterface $plugin */
    $plugin = $manager->createInstance($this->action_id, $this->action_configuration);

    return $plugin;
  }

  /**
   * Returns the cooldown period in days.
   *
   * A value of 0 means no throttling is applied.
   */
  public function getCooldownDays(): int {
    return $this->cooldown_days;
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);
    if ($this->cooldown_days < 0) {
      $this->cooldown_days = 0;
    }
  }
}
