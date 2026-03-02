<?php

declare(strict_types=1);

namespace Drupal\Tests\cron_actions\Unit\Plugin;

use Drupal\Core\Form\FormState;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\cron_actions\Plugin\CronAction\MailAction;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Unit tests for MailAction::buildConfigurationForm().
 *
 * Verifies that the token browser element is added when the Token module is
 * available, omitted when it is not, and that context types from form state
 * are passed through to the token_tree_link element.
 */
#[CoversClass(MailAction::class)]
#[Group('cron_actions')]
class MailActionFormTest extends UnitTestCase {

  /**
   * Creates a MailAction plugin instance with optional token service.
   *
   * @param object|null $token
   *   The token service stub, or NULL to simulate Token module absence.
   * @param array<string, mixed> $configuration
   *   Plugin configuration defaults.
   *
   * @return \Drupal\cron_actions\Plugin\CronAction\MailAction
   */
  private function createMailAction(?object $token = NULL, array $configuration = []): MailAction {
    $mailManager = $this->createMock(MailManagerInterface::class);
    $languageManager = $this->createMock(LanguageManagerInterface::class);

    $configuration += ['to' => '', 'subject' => '', 'body' => ''];

    return new MailAction(
      $configuration,
      'cron_actions_mail',
      ['label' => 'Send email', 'id' => 'cron_actions_mail'],
      $mailManager,
      $languageManager,
      $token,
    );
  }

  /**
   * Creates a minimal token service stub.
   *
   * @return object
   *   An object that satisfies the token service contract for form building.
   */
  private function createTokenStub(): object {
    return new class {

      /**
       * Stub replace method.
       *
       * @param string $text
       *   The input text.
       * @param array<string, mixed> $data
       *   Token data.
       *
       * @return string
       *   The text unchanged.
       */
      public function replace(string $text, array $data = []): string {
        return $text;
      }

    };
  }

  /**
   * Tests that token_help element is present when Token module is available.
   */
  public function testBuildConfigurationFormIncludesTokenBrowserWhenTokenModuleAvailable(): void {
    // Arrange
    $plugin = $this->createMailAction($this->createTokenStub());
    $form_state = new FormState();

    // Act
    $form = $plugin->buildConfigurationForm([], $form_state);

    // Assert
    $this->assertArrayHasKey('token_help', $form);
    $this->assertSame('token_tree_link', $form['token_help']['#theme']);
  }

  /**
   * Tests that token_help element is absent when Token module is not available.
   */
  public function testBuildConfigurationFormOmitsTokenBrowserWhenTokenModuleUnavailable(): void {
    // Arrange — no token service means Token module is absent
    $plugin = $this->createMailAction(NULL);
    $form_state = new FormState();

    // Act
    $form = $plugin->buildConfigurationForm([], $form_state);

    // Assert
    $this->assertArrayNotHasKey('token_help', $form);
  }

  /**
   * Tests that token browser uses context types passed via form state.
   */
  public function testBuildConfigurationFormTokenBrowserUsesContextTypesFromFormState(): void {
    // Arrange
    $plugin = $this->createMailAction($this->createTokenStub());
    $form_state = new FormState();
    $form_state->set('cron_actions_context_types', ['user', 'node']);

    // Act
    $form = $plugin->buildConfigurationForm([], $form_state);

    // Assert
    $this->assertArrayHasKey('token_help', $form);
    $this->assertSame(['user', 'node'], $form['token_help']['#token_types']);
  }

  /**
   * Tests that token browser falls back to empty token types when none in form state.
   */
  public function testBuildConfigurationFormTokenBrowserDefaultsToEmptyTokenTypes(): void {
    // Arrange — no context types set in form state
    $plugin = $this->createMailAction($this->createTokenStub());
    $form_state = new FormState();

    // Act
    $form = $plugin->buildConfigurationForm([], $form_state);

    // Assert
    $this->assertArrayHasKey('token_help', $form);
    $this->assertSame([], $form['token_help']['#token_types']);
  }

  /**
   * Tests that token browser has global_types and click_insert enabled.
   */
  public function testBuildConfigurationFormTokenBrowserHasExpectedOptions(): void {
    // Arrange
    $plugin = $this->createMailAction($this->createTokenStub());
    $form_state = new FormState();

    // Act
    $form = $plugin->buildConfigurationForm([], $form_state);

    // Assert
    $this->assertTrue($form['token_help']['#global_types']);
    $this->assertTrue($form['token_help']['#click_insert']);
  }

}
