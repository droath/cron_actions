<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Controller;

use Drupal\Core\Url;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides the list builder for CronActionsConfigEntity.
 *
 * Displays all cron actions with their interval, status, and operation links
 * including inline enable/disable toggles.
 */
class CronActionsListBuilder extends ConfigEntityListBuilder {
  /**
   * {@inheritdoc}
   */
  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
  ) {
    parent::__construct($entity_type, $storage);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['label'] = $this->t('Label');
    $header['interval'] = $this->t('Interval');
    $header['source'] = $this->t('Source');
    $header['action'] = $this->t('Action');
    $header['cooldown'] = $this->t('Cooldown');
    $header['status'] = $this->t('Status');

    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity */
    $row['label'] = $entity->label();
    $row['interval'] = $this->formatInterval($entity->getInterval());
    $row['source'] = $entity->getSourceId() ?: $this->t('Not configured');
    $row['action'] = $entity->getActionId() ?: $this->t('Not configured');
    $row['cooldown'] = $entity->getCooldownDays() > 0
      ? $this->t('@days day(s)', ['@days' => $entity->getCooldownDays()])
      : $this->t('None');
    $row['status'] = $entity->status() ? $this->t('Enabled') : $this->t('Disabled');

    return $row + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultOperations(EntityInterface $entity): array {
    $operations = parent::getDefaultOperations($entity);

    /** @var \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity */
    if ($entity->status()) {
      $operations['disable'] = [
        'title' => $this->t('Disable'),
        'weight' => 50,
        'url' => Url::fromRoute('cron_actions.disable', [
          'cron_actions_config' => $entity->id(),
        ]),
      ];
    } else {
      $operations['enable'] = [
        'title' => $this->t('Enable'),
        'weight' => 40,
        'url' => Url::fromRoute('cron_actions.enable', [
          'cron_actions_config' => $entity->id(),
        ]),
      ];
    }

    return $operations;
  }

  /**
   * Returns the human-readable label for an interval identifier.
   *
   * @param string $interval
   *   One of: hourly, daily, weekly.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|string
   *   The translated interval label.
   */
  private function formatInterval(string $interval): mixed {
    return match ($interval) {
      'hourly' => $this->t('Hourly'),
      'daily' => $this->t('Daily'),
      'weekly' => $this->t('Weekly'),
      default => $interval,
    };
  }
}
