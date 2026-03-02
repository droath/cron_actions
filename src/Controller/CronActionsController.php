<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Drupal\cron_actions\Entity\CronActionsConfigEntity;

/**
 * Provides route controller actions for CronActionsConfigEntity.
 *
 * Handles enable and disable operations that toggle the entity status
 * and redirect back to the list page.
 */
class CronActionsController extends ControllerBase {
  /**
   * Enables a cron action and redirects to the list page.
   *
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $cron_actions_config
   *   The cron action config entity to enable.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   A redirect response to the cron actions list page.
   */
  public function enable(CronActionsConfigEntity $cron_actions_config): RedirectResponse {
    $cron_actions_config->setStatus(TRUE);
    $cron_actions_config->save();

    $this->messenger()->addStatus(
      $this->t('Cron action %label has been enabled.', ['%label' => $cron_actions_config->label()]),
    );

    return $this->redirect('entity.cron_actions_config.collection');
  }

  /**
   * Disables a cron action and redirects to the list page.
   *
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $cron_actions_config
   *   The cron action config entity to disable.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   A redirect response to the cron actions list page.
   */
  public function disable(CronActionsConfigEntity $cron_actions_config): RedirectResponse {
    $cron_actions_config->setStatus(FALSE);
    $cron_actions_config->save();

    $this->messenger()->addStatus(
      $this->t('Cron action %label has been disabled.', ['%label' => $cron_actions_config->label()]),
    );

    return $this->redirect('entity.cron_actions_config.collection');
  }
}
