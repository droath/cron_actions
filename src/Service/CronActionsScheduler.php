<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Service;

use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\cron_actions\Dto\CronActionQueueItem;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\cron_actions\Entity\CronActionsConfigEntity;

/**
 * Handles cron hook logic, schedule checking, and queue item creation.
 *
 * Evaluates all enabled cron actions on each cron run, determines which are
 * due for execution based on cron expression evaluation, and creates queue
 * items for each eligible context yielded by the source plugin.
 */
class CronActionsScheduler {
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly QueueFactory $queue,
    protected readonly StateInterface $state,
    protected readonly ThrottleManager $throttleManager,
    protected readonly LoggerChannelInterface $logger,
  ) {
  }

  /**
   * Evaluates all enabled cron actions and queues items for due actions.
   */
  public function run(): void {
    /** @var \Drupal\cron_actions\Entity\CronActionsConfigEntity[] $cronActions */
    $cronActions = $this->entityTypeManager
      ->getStorage('cron_actions_config')
      ->loadByProperties(['status' => TRUE]);

    $queue = $this->queue->get('cron_actions');

    foreach ($cronActions as $cronAction) {
      $this->processAction($cronAction, $queue);
    }

    $this->throttleManager->cleanup();
  }

  /**
   * Processes a single cron action, queuing items for each eligible context.
   *
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $cronAction
   *   The cron action configuration entity.
   * @param \Drupal\Core\Queue\QueueInterface $queue
   *   The queue to add items to.
   */
  private function processAction(CronActionsConfigEntity $cronAction, \Drupal\Core\Queue\QueueInterface $queue): void {
    if (!$this->isActionDue($cronAction)) {
      return;
    }

    try {
      $sourcePlugin = $cronAction->getSourcePlugin();
      $actionPlugin = $cronAction->getActionPlugin();
      $cooldownDays = $cronAction->getCooldownDays();

      foreach ($sourcePlugin->evaluate() as $context) {
        $contextId = $sourcePlugin->getContextId($context);

        if ($this->shouldSkipContext($cronAction->id(), $contextId, $cooldownDays)) {
          continue;
        }

        $queue->createItem(new CronActionQueueItem(
          cronActionId: $cronAction->id(),
          actionPlugin: $actionPlugin,
          context: $context,
          contextId: $contextId,
        ));
      }
    } catch (\Exception $e) {
      $this->logger->error('CronAction @id failed during evaluation: @message', [
        '@id' => $cronAction->id(),
        '@message' => $e->getMessage(),
      ]);
    }

    $this->state->set('cron_actions.last_run.' . $cronAction->id(), time());
  }

  /**
   * Checks if a cron action's cron expression is due for execution.
   *
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $cronAction
   *   The cron action configuration entity.
   */
  private function isActionDue(CronActionsConfigEntity $cronAction): bool {
    $lastRun = (int) $this->state->get('cron_actions.last_run.' . $cronAction->id(), 0);

    if ($lastRun === 0) {
      return TRUE;
    }

    $cron = new \Cron\CronExpression($cronAction->getCronExpression());
    $nextRun = $cron->getNextRunDate(\DateTimeImmutable::createFromFormat('U', (string) $lastRun));

    return $nextRun->getTimestamp() <= time();
  }

  /**
   * Checks if a context should be skipped due to throttling.
   *
   * @param string $cronActionId
   *   The cron action config entity ID.
   * @param string $contextId
   *   The context identifier.
   * @param int $cooldownDays
   *   The configured cooldown period in days.
   */
  private function shouldSkipContext(string $cronActionId, string $contextId, int $cooldownDays): bool {
    if ($cooldownDays <= 0) {
      return FALSE;
    }

    return $this->throttleManager->shouldThrottle($cronActionId, $contextId, $cooldownDays);
  }
}
