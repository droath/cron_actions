<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Form;

use Drupal\Core\Form\FormState;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\cron_actions\Entity\CronActionsConfigEntity;
use Drupal\cron_actions\Plugin\CronAction\CronActionManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\cron_actions\Plugin\CronActionSource\CronActionSourceManager;

/**
 * Provides the add/edit form for CronActionsConfigEntity.
 *
 * Renders a single-page form with AJAX-driven source and action plugin
 * configuration subforms. The action dropdown is filtered to only show
 * plugins whose required context types are satisfied by the selected source.
 */
class CronActionsConfigEntityForm extends EntityForm {
  /**
   * Constructs a new CronActionsConfigEntityForm.
   *
   * @param \Drupal\cron_actions\Plugin\CronActionSource\CronActionSourceManager $sourceManager
   *   The source plugin manager.
   * @param \Drupal\cron_actions\Plugin\CronAction\CronActionManager $actionManager
   *   The action plugin manager.
   */
  public function __construct(
    protected CronActionSourceManager $sourceManager,
    protected CronActionManager $actionManager,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('cron_actions.source_manager'),
      $container->get('cron_actions.action_manager'),
    );
  }

  /**
   * AJAX callback to rebuild the whole form when source or action changes.
   *
   * @param array<string, mixed> $form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   *
   * @return array<string, mixed>
   *   The rebuilt form wrapper element.
   */
  public static function ajaxRebuildForm(array &$form, FormStateInterface $form_state): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    /** @var \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity */
    $entity = $this->entity;

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#maxlength' => 255,
      '#default_value' => $entity->label(),
      '#required' => TRUE,
    ];

    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $entity->id(),
      '#machine_name' => [
        'exists' => [CronActionsConfigEntity::class, 'load'],
      ],
      '#disabled' => !$entity->isNew(),
    ];

    $form['status'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enabled'),
      '#default_value' => $entity->status(),
    ];

    $form['cron_expression'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Cron expression'),
      '#description' => $this->t('Standard 5-field cron expression. Use the <a href="https://uptimerobot.com/free-tools/cron-expression-generator" target="_blank">cron expression generator</a> to build your schedule.'),
      '#default_value' => $entity->getCronExpression(),
      '#required' => TRUE,
      '#maxlength' => 255,
    ];

    $form['source_section'] = $this->buildSourceSection($form_state, $entity);
    $form['action_section'] = $this->buildActionSection($form_state, $entity);
    $form['throttle_section'] = $this->buildThrottleSection($entity);

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildForm($form, $form_state);

    $form['#prefix'] = '<div id="cron-actions-form-wrapper">';
    $form['#suffix'] = '</div>';

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    $this->validateSourceConfiguration($form, $form_state);
    $this->validateActionConfiguration($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity */
    $entity = $this->entity;

    $this->applySourceConfiguration($form, $form_state, $entity);
    $this->applyActionConfiguration($form, $form_state, $entity);
    $this->applyBasicValues($form_state, $entity);

    $result = parent::save($form, $form_state);

    $args = ['%label' => $entity->label()];

    if ($result === SAVED_NEW) {
      $this->messenger()->addStatus($this->t('Created cron action %label.', $args));
    } else {
      $this->messenger()->addStatus($this->t('Saved cron action %label.', $args));
    }

    $form_state->setRedirect('entity.cron_actions_config.collection');

    return $result;
  }

  /**
   * Builds the source plugin section with AJAX-driven config subform.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity
   *   The config entity being edited.
   *
   * @return array<string, mixed>
   *   The source section render array.
   */
  private function buildSourceSection(FormStateInterface $form_state, CronActionsConfigEntity $entity): array {
    $sourceOptions = $this->buildSourceOptions();
    $selectedSourceId = $this->resolveSelectedSourceId($form_state, $entity);

    $section = [
      '#type' => 'fieldset',
      '#title' => $this->t('Source'),
      '#prefix' => '<div id="source-section-wrapper">',
      '#suffix' => '</div>',
      '#tree' => TRUE,
    ];

    $section['source_id'] = [
      '#type' => 'select',
      '#title' => $this->t('Source plugin'),
      '#options' => ['' => $this->t('- Select source -')] + $sourceOptions,
      '#default_value' => $selectedSourceId,
      '#required' => TRUE,
      '#ajax' => [
        'callback' => [static::class, 'ajaxRebuildForm'],
        'wrapper' => 'cron-actions-form-wrapper',
        'event' => 'change',
      ],
    ];

    $section['source_configuration'] = $this->buildSourceConfigSubform(
      $form_state,
      $entity,
      $selectedSourceId,
    );

    return $section;
  }

  /**
   * Builds the source plugin configuration subform for the selected plugin.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity
   *   The config entity being edited.
   * @param string $sourceId
   *   The currently selected source plugin ID.
   *
   * @return array<string, mixed>
   *   The configuration subform render array.
   */
  private function buildSourceConfigSubform(
    FormStateInterface $form_state,
    CronActionsConfigEntity $entity,
    string $sourceId,
  ): array {
    if ($sourceId === '') {
      return ['#type' => 'container'];
    }

    try {
      $configuration = $entity->getSourceId() === $sourceId
        ? $entity->getSourceConfiguration()
        : [];

      $plugin = $this->sourceManager->createInstance($sourceId, $configuration);
      $pluginFormState = new FormState();
      $subform = $plugin->buildConfigurationForm([], $pluginFormState);
    } catch (\Exception $e) {
      return ['#type' => 'container'];
    }

    return $subform + ['#type' => 'container'];
  }

  /**
   * Builds the action plugin section with AJAX-driven config subform.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity
   *   The config entity being edited.
   *
   * @return array<string, mixed>
   *   The action section render array.
   */
  private function buildActionSection(FormStateInterface $form_state, CronActionsConfigEntity $entity): array {
    $selectedSourceId = $this->resolveSelectedSourceId($form_state, $entity);
    $actionOptions = $this->buildActionOptions($selectedSourceId);
    $selectedActionId = $this->resolveSelectedActionId($form_state, $entity);

    $section = [
      '#type' => 'fieldset',
      '#title' => $this->t('Action'),
      '#prefix' => '<div id="action-section-wrapper">',
      '#suffix' => '</div>',
      '#tree' => TRUE,
    ];

    $section['action_id'] = [
      '#type' => 'select',
      '#title' => $this->t('Action plugin'),
      '#options' => ['' => $this->t('- Select action -')] + $actionOptions,
      '#default_value' => $selectedActionId,
      '#required' => TRUE,
      '#ajax' => [
        'callback' => [static::class, 'ajaxRebuildForm'],
        'wrapper' => 'cron-actions-form-wrapper',
        'event' => 'change',
      ],
    ];

    $section['action_configuration'] = $this->buildActionConfigSubform(
      $form_state,
      $entity,
      $selectedActionId,
    );

    return $section;
  }

  /**
   * Builds the action plugin configuration subform for the selected plugin.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity
   *   The config entity being edited.
   * @param string $actionId
   *   The currently selected action plugin ID.
   *
   * @return array<string, mixed>
   *   The configuration subform render array.
   */
  private function buildActionConfigSubform(
    FormStateInterface $form_state,
    CronActionsConfigEntity $entity,
    string $actionId,
  ): array {
    if ($actionId === '') {
      return ['#type' => 'container'];
    }

    try {
      $configuration = $entity->getActionId() === $actionId
        ? $entity->getActionConfiguration()
        : [];

      $plugin = $this->actionManager->createInstance($actionId, $configuration);
      $pluginFormState = new FormState();
      $this->passSourceContextTypesToPluginFormState($form_state, $entity, $pluginFormState);
      $subform = $plugin->buildConfigurationForm([], $pluginFormState);
    } catch (\Exception $e) {
      return ['#type' => 'container'];
    }

    return $subform + ['#type' => 'container'];
  }

  /**
   * Resolves the selected source's context types and stores them in the action
   * plugin's form state for use by token browsers and other form elements.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The parent form state.
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity
   *   The config entity being edited.
   * @param \Drupal\Core\Form\FormState $pluginFormState
   *   The plugin sub-form state to populate.
   */
  private function passSourceContextTypesToPluginFormState(
    FormStateInterface $form_state,
    CronActionsConfigEntity $entity,
    FormState $pluginFormState,
  ): void {
    $selectedSourceId = $this->resolveSelectedSourceId($form_state, $entity);

    if ($selectedSourceId === '') {
      return;
    }

    try {
      $sourcePlugin = $this->sourceManager->createInstance($selectedSourceId);
      $pluginFormState->set('cron_actions_context_types', $sourcePlugin->getContextTypes());
    } catch (\Exception $e) {
      // Gracefully degrade: leave context types unset so token browser shows
      // only global tokens.
    }
  }

  /**
   * Builds the throttle settings fieldset.
   *
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity
   *   The config entity being edited.
   *
   * @return array<string, mixed>
   *   The throttle section render array.
   */
  private function buildThrottleSection(CronActionsConfigEntity $entity): array {
    return [
      '#type' => 'fieldset',
      '#title' => $this->t('Throttle settings'),
      '#tree' => TRUE,
      'cooldown_days' => [
        '#type' => 'number',
        '#title' => $this->t('Cooldown days'),
        '#description' => $this->t('Days to wait before re-processing the same context. Set to 0 to disable throttling.'),
        '#default_value' => $entity->getCooldownDays(),
        '#min' => 0,
        '#required' => TRUE,
      ],
    ];
  }

  /**
   * Validates the source plugin configuration subform.
   *
   * @param array<mixed> $form
   *   The full form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  private function validateSourceConfiguration(array &$form, FormStateInterface $form_state): void {
    $sourceId = $form_state->getValue(['source_section', 'source_id']);

    if (empty($sourceId)) {
      return;
    }

    try {
      $plugin = $this->sourceManager->createInstance($sourceId);
      if (isset($form['source_section']['source_configuration'])) {
        $subform = &$form['source_section']['source_configuration'];
        $subformState = SubformState::createForSubform($subform, $form, $form_state);
        $plugin->validateConfigurationForm($subform, $subformState);
      }
    } catch (\Exception $e) {
      $form_state->setError($form['source_section']['source_id'], $this->t('Invalid source plugin.'));
    }
  }

  /**
   * Validates the action plugin configuration subform.
   *
   * @param array<mixed> $form
   *   The full form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  private function validateActionConfiguration(array &$form, FormStateInterface $form_state): void {
    $actionId = $form_state->getValue(['action_section', 'action_id']);

    if (empty($actionId)) {
      return;
    }

    try {
      $plugin = $this->actionManager->createInstance($actionId);
      if (isset($form['action_section']['action_configuration'])) {
        $subform = &$form['action_section']['action_configuration'];
        $subformState = SubformState::createForSubform($subform, $form, $form_state);
        $plugin->validateConfigurationForm($subform, $subformState);
      }
    } catch (\Exception $e) {
      $form_state->setError($form['action_section']['action_id'], $this->t('Invalid action plugin.'));
    }
  }

  /**
   * Applies source plugin configuration from form state to the entity.
   *
   * @param array<string, mixed> $form
   *   The full form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity
   *   The entity to update.
   */
  private function applySourceConfiguration(
    array $form,
    FormStateInterface $form_state,
    CronActionsConfigEntity $entity,
  ): void {
    $sourceId = $form_state->getValue(['source_section', 'source_id'], '');
    $entity->set('source_id', $sourceId);

    if (empty($sourceId)) {
      $entity->set('source_configuration', []);

      return;
    }

    try {
      $configuration = $entity->getSourceId() === $sourceId
        ? $entity->getSourceConfiguration()
        : [];
      $plugin = $this->sourceManager->createInstance($sourceId, $configuration);

      if (isset($form['source_section']['source_configuration'])) {
        $subformState = SubformState::createForSubform(
          $form['source_section']['source_configuration'],
          $form,
          $form_state,
        );
        $plugin->submitConfigurationForm($form['source_section']['source_configuration'], $subformState);
      }

      $entity->set('source_configuration', $plugin->getConfiguration());
    } catch (\Exception $e) {
      $entity->set('source_configuration', []);
    }
  }

  /**
   * Applies action plugin configuration from form state to the entity.
   *
   * @param array<string, mixed> $form
   *   The full form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity
   *   The entity to update.
   */
  private function applyActionConfiguration(
    array $form,
    FormStateInterface $form_state,
    CronActionsConfigEntity $entity,
  ): void {
    $actionId = $form_state->getValue(['action_section', 'action_id'], '');
    $entity->set('action_id', $actionId);

    if (empty($actionId)) {
      $entity->set('action_configuration', []);

      return;
    }

    try {
      $configuration = $entity->getActionId() === $actionId
        ? $entity->getActionConfiguration()
        : [];
      $plugin = $this->actionManager->createInstance($actionId, $configuration);

      if (isset($form['action_section']['action_configuration'])) {
        $subformState = SubformState::createForSubform(
          $form['action_section']['action_configuration'],
          $form,
          $form_state,
        );
        $plugin->submitConfigurationForm($form['action_section']['action_configuration'], $subformState);
      }

      $entity->set('action_configuration', $plugin->getConfiguration());
    } catch (\Exception $e) {
      $entity->set('action_configuration', []);
    }
  }

  /**
   * Applies basic scalar field values from form state to the entity.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity
   *   The entity to update.
   */
  private function applyBasicValues(
    FormStateInterface $form_state,
    CronActionsConfigEntity $entity,
  ): void {
    $cooldownDays = (int) $form_state->getValue(['throttle_section', 'cooldown_days'], 0);
    $entity->set('cooldown_days', max(0, $cooldownDays));
  }

  /**
   * Resolves the currently selected source plugin ID.
   *
   * Prefers the form state value (after AJAX) over the entity value.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity
   *   The config entity being edited.
   *
   * @return string
   *   The source plugin ID, or an empty string when none is selected.
   */
  private function resolveSelectedSourceId(
    FormStateInterface $form_state,
    CronActionsConfigEntity $entity,
  ): string {
    $fromState = $form_state->getValue(['source_section', 'source_id']);

    if ($fromState !== NULL) {
      return (string) $fromState;
    }

    return $entity->getSourceId();
  }

  /**
   * Resolves the currently selected action plugin ID.
   *
   * Prefers the form state value (after AJAX) over the entity value.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param \Drupal\cron_actions\Entity\CronActionsConfigEntity $entity
   *   The config entity being edited.
   *
   * @return string
   *   The action plugin ID, or an empty string when none is selected.
   */
  private function resolveSelectedActionId(
    FormStateInterface $form_state,
    CronActionsConfigEntity $entity,
  ): string {
    $fromState = $form_state->getValue(['action_section', 'action_id']);

    if ($fromState !== NULL) {
      return (string) $fromState;
    }

    return $entity->getActionId();
  }

  /**
   * Builds the options array for the source plugin select element.
   *
   * @return array<string, string>
   *   Plugin labels keyed by plugin ID.
   */
  private function buildSourceOptions(): array {
    $options = [];

    foreach ($this->sourceManager->getDefinitions() as $id => $definition) {
      $label = $definition['label'] ?? $id;
      $options[$id] = (string) $label;
    }

    return $options;
  }

  /**
   * Builds the options array for the action plugin select element.
   *
   * When a source plugin is selected, options are filtered to only include
   * actions compatible with the source's context types.
   *
   * @param string $sourceId
   *   The currently selected source plugin ID.
   *
   * @return array<string, string>
   *   Plugin labels keyed by plugin ID.
   */
  private function buildActionOptions(string $sourceId): array {
    $options = [];

    if ($sourceId !== '') {
      $definitions = $this->buildCompatibleActionDefinitions($sourceId);
    } else {
      $definitions = $this->actionManager->getDefinitions();
    }

    foreach ($definitions as $id => $definition) {
      $label = $definition['label'] ?? $id;
      $options[$id] = (string) $label;
    }

    return $options;
  }

  /**
   * Returns action definitions compatible with the given source plugin.
   *
   * @param string $sourceId
   *   The source plugin ID to check compatibility against.
   *
   * @return array<string, mixed>
   *   Compatible action plugin definitions keyed by plugin ID.
   */
  private function buildCompatibleActionDefinitions(string $sourceId): array {
    try {
      $sourcePlugin = $this->sourceManager->createInstance($sourceId);

      return $this->actionManager->getCompatibleDefinitions($sourcePlugin->getContextTypes());
    } catch (\Exception $e) {
      return $this->actionManager->getDefinitions();
    }
  }
}
