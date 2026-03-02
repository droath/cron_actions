<?php

declare(strict_types=1);

namespace Drupal\cron_actions_test\Plugin\CronAction;

use Drupal\cron_actions\Plugin\CronAction\CronActionBase;

/**
 * A configurable mock action plugin for testing.
 *
 * Allows tests to capture execute() calls, configure required context types,
 * and simulate action failures without real side effects.
 *
 * Usage in tests:
 * @code
 * $plugin = $this->container->get('plugin.manager.cron_action')
 *   ->createInstance('test_action');
 *
 * // Verify execute() was called with expected context.
 * $plugin->execute(['user' => $user]);
 * $this->assertSame([['user' => $user]], $plugin->getExecutedContexts());
 *
 * // Simulate a failure.
 * $plugin->setShouldFail(TRUE);
 * @endcode
 *
 * @CronAction(
 *   id = "test_action",
 *   label = @Translation("Test Action")
 * )
 */
class TestAction extends CronActionBase {

  /**
   * Contexts passed to execute() across all calls.
   *
   * @var array<int, array<string, mixed>>
   */
  protected array $executedContexts = [];

  /**
   * Required context types for compatibility matching.
   *
   * @var string[]
   */
  protected array $requiredContextTypes = [];

  /**
   * Whether execute() should throw an exception.
   */
  protected bool $shouldFail = FALSE;

  /**
   * The exception message used when shouldFail is TRUE.
   */
  protected string $failureMessage = 'Test action failure.';

  /**
   * Returns all context arrays that were passed to execute().
   *
   * @return array<int, array<string, mixed>>
   *   Each element is a context array from one execute() invocation.
   */
  public function getExecutedContexts(): array {
    return $this->executedContexts;
  }

  /**
   * Returns the number of times execute() was called.
   */
  public function getExecutionCount(): int {
    return count($this->executedContexts);
  }

  /**
   * Resets the recorded execution history.
   */
  public function resetExecutions(): void {
    $this->executedContexts = [];
  }

  /**
   * Sets the required context types for compatibility matching.
   *
   * @param string[] $types
   *   Array of entity type IDs.
   */
  public function setRequiredContextTypes(array $types): void {
    $this->requiredContextTypes = $types;
  }

  /**
   * Configures the plugin to throw on the next execute() call.
   *
   * @param bool $shouldFail
   *   When TRUE, execute() throws a \RuntimeException.
   * @param string $message
   *   Exception message to use.
   */
  public function setShouldFail(bool $shouldFail, string $message = 'Test action failure.'): void {
    $this->shouldFail = $shouldFail;
    $this->failureMessage = $message;
  }

  /**
   * {@inheritdoc}
   */
  public function getRequiredContextTypes(): array {
    return $this->requiredContextTypes;
  }

  /**
   * {@inheritdoc}
   *
   * @throws \RuntimeException
   *   When shouldFail is set to TRUE via setShouldFail().
   */
  public function execute(array $context): void {
    if ($this->shouldFail) {
      throw new \RuntimeException($this->failureMessage);
    }

    $this->executedContexts[] = $context;
  }

}
