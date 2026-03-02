<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Plugin\QueueWorker;

use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\cron_actions\Dto\CronActionQueueItem;
use Drupal\cron_actions\Service\ThrottleManager;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Processes cron action queue items.
 *
 * Executes the action plugin contained in each queue item and records
 * successful executions to the throttle table. Failed actions are logged
 * but not recorded, allowing retry on the next interval.
 *
 * @QueueWorker(
 *   id = "cron_actions",
 *   title = @Translation("Cron Actions"),
 *   cron = {"time" = 30}
 * )
 */
class CronActionsQueueWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface {
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected readonly ThrottleManager $throttleManager,
    protected readonly LoggerChannelInterface $logger,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('cron_actions.throttle_manager'),
      $container->get('logger.channel.cron_actions'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function processItem(mixed $data): void {
    if (!($data instanceof CronActionQueueItem)) {
      return;
    }

    try {
      $data->actionPlugin->execute($data->context);
      $this->recordThrottleIfEnabled($data->cronActionId, $data->contextId);

      $this->logger->info('Executed cron action @id for context @context.', [
        '@id' => $data->cronActionId,
        '@context' => $data->contextId,
      ]);
    } catch (\Exception $e) {
      $this->logger->error('Cron action @id failed for context @context: @message', [
        '@id' => $data->cronActionId,
        '@context' => $data->contextId,
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Records a throttle entry if the cron action has a cooldown configured.
   *
   * @param string $cronActionId
   *   The cron action config entity ID.
   * @param string $contextId
   *   The context identifier.
   */
  private function recordThrottleIfEnabled(string $cronActionId, string $contextId): void {
    /** @var \Drupal\cron_actions\Entity\CronActionsConfigEntity|null $cronAction */
    $cronAction = $this->entityTypeManager
      ->getStorage('cron_actions_config')
      ->load($cronActionId);

    if ($cronAction && $cronAction->getCooldownDays() > 0) {
      $this->throttleManager->recordProcessed($cronActionId, $contextId);
    }
  }
}
