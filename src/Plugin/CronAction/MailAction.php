<?php

declare(strict_types=1);

namespace Drupal\cron_actions\Plugin\CronAction;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Sends an email with optional Token module integration.
 *
 * Works with any context (getRequiredContextTypes returns []). When the Token
 * module is available, uses entities from the context array as token data,
 * enabling [user:*], [node:*], and similar token replacements.
 *
 * @CronAction(
 *   id = "cron_actions_mail",
 *   label = @Translation("Send email"),
 *   description = @Translation("Sends an email with configurable recipient,
 *   subject, and body.")
 * )
 */
class MailAction extends CronActionBase implements ContainerFactoryPluginInterface {

  /** The token service, or NULL when Token module is not available. */
  protected readonly ?object $token;

  /**
   * Constructs a new MailAction instance.
   *
   * @param array $configuration
   *   Plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\Mail\MailManagerInterface $mailManager
   *   The mail manager service.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager service.
   * @param object|null $token
   *   The token service, or NULL when Token module is not available.
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected readonly MailManagerInterface $mailManager,
    protected readonly LanguageManagerInterface $languageManager,
    ?object $token,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->token = $token;
    $this->setConfiguration($configuration);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    // @phpstan-ignore-next-line
    $token = $container->has('token') ? $container->get('token') : NULL;

    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('plugin.manager.mail'),
      $container->get('language_manager'),
      $token,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'to' => '',
      'subject' => '',
      'body' => '',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getRequiredContextTypes(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form['to'] = [
      '#type' => 'textfield',
      '#title' => new TranslatableMarkup('To'),
      '#description' => new TranslatableMarkup('Recipient email address. Supports tokens if Token module is enabled.'),
      '#default_value' => $this->configuration['to'],
      '#required' => TRUE,
    ];

    $form['subject'] = [
      '#type' => 'textfield',
      '#title' => new TranslatableMarkup('Subject'),
      '#description' => new TranslatableMarkup('Email subject. Supports tokens if Token module is enabled.'),
      '#default_value' => $this->configuration['subject'],
      '#required' => TRUE,
    ];

    $form['body'] = [
      '#type' => 'textarea',
      '#title' => new TranslatableMarkup('Body'),
      '#description' => new TranslatableMarkup('Email body. Supports tokens if Token module is enabled.'),
      '#default_value' => $this->configuration['body'],
      '#rows' => 10,
    ];

    if ($this->token !== NULL) {
      $form['token_help'] = $this->buildTokenBrowserElement($form_state);
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    $this->configuration['to'] = $form_state->getValue('to');
    $this->configuration['subject'] = $form_state->getValue('subject');
    $this->configuration['body'] = $form_state->getValue('body');
  }

  /**
   * {@inheritdoc}
   */
  public function execute(array $context): void {
    $langcode = $this->languageManager->getDefaultLanguage()->getId();
    $to = $this->replaceTokens($this->configuration['to'], $context);
    $subject = $this->replaceTokens($this->configuration['subject'], $context);
    $body = $this->replaceTokens($this->configuration['body'], $context);

    $this->mailManager->mail(
      'cron_actions',
      'cron_actions_mail',
      $to,
      $langcode,
      [
        'subject' => $subject,
        'body' => [$body],
      ],
    );
  }

  /**
   * Builds the token browser render element for the configuration form.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state, which may carry source context types.
   *
   * @return array<string, mixed>
   *   The token_tree_link render element.
   */
  private function buildTokenBrowserElement(FormStateInterface $form_state): array {
    $tokenTypes = $form_state->get('cron_actions_context_types') ?? [];

    return [
      '#theme' => 'token_tree_link',
      '#token_types' => $tokenTypes,
      '#global_types' => TRUE,
      '#click_insert' => TRUE,
      '#weight' => 100,
    ];
  }

  /**
   * Replaces tokens in a string using entities from the context array.
   *
   * Falls back to the original string when the Token module is not available.
   *
   * @param string $text
   *   The text containing tokens to replace.
   * @param array<string, mixed> $context
   *   Context array from the source plugin, keyed by entity type ID.
   *
   * @return string
   *   The text with tokens replaced.
   */
  private function replaceTokens(string $text, array $context): string {
    if ($this->token === NULL) {
      return $text;
    }

    // @phpstan-ignore-next-line
    return $this->token->replace($text, $context);
  }

}
