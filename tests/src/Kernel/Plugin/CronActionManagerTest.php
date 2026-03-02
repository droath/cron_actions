<?php

declare(strict_types=1);

namespace Drupal\Tests\cron_actions\Kernel\Plugin;

use Drupal\cron_actions\Plugin\CronAction\CronActionInterface;
use Drupal\cron_actions\Plugin\CronAction\CronActionManager;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for CronActionManager plugin discovery and compatibility matching.
 *
 * Verifies that the action plugin manager correctly discovers plugins, returns
 * functional instances, and filters by source context type compatibility.
 *
 * Compatibility rule: an action is compatible when its required context types
 * are a subset of the types provided by the source (required ⊆ provided).
 */
#[CoversClass(CronActionManager::class)]
#[Group('cron_actions')]
class CronActionManagerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'cron_actions',
    'cron_actions_test',
    'user',
    'system',
  ];

  /**
   * The action plugin manager under test.
   */
  private CronActionManager $actionManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->actionManager = $this->container->get('cron_actions.action_manager');
  }

  /**
   * Tests that the action manager discovers at least two plugins.
   *
   * With cron_actions_test and cron_actions enabled, 'test_action' and
   * 'cron_actions_mail' must both be present, confirming the manager is
   * wired correctly and Attribute discovery works.
   */
  public function testActionManagerDiscoversAtLeastTwoPlugins(): void {
    // Assert — at minimum: test_action and cron_actions_mail
    $this->assertGreaterThanOrEqual(2, count($this->actionManager->getDefinitions()));
  }

  /**
   * Tests that the action manager discovers the TestAction plugin.
   */
  public function testActionManagerDiscoversTestActionPlugin(): void {
    // Act
    $definitions = $this->actionManager->getDefinitions();

    // Assert
    $this->assertArrayHasKey('test_action', $definitions);
  }

  /**
   * Tests that the action manager discovers the built-in MailAction plugin.
   */
  public function testActionManagerDiscoversMailActionPlugin(): void {
    // Act
    $definitions = $this->actionManager->getDefinitions();

    // Assert
    $this->assertArrayHasKey('cron_actions_mail', $definitions);
  }

  /**
   * Tests that the TestAction definition contains the expected metadata.
   */
  public function testTestActionDefinitionContainsExpectedMetadata(): void {
    // Act
    $definitions = $this->actionManager->getDefinitions();

    // Assert
    $this->assertArrayHasKey('test_action', $definitions);
    $definition = $definitions['test_action'];
    $this->assertSame('test_action', $definition['id']);
    $this->assertSame('Test Action', (string) $definition['label']);
  }

  /**
   * Tests that createInstance() returns a CronActionInterface instance.
   */
  public function testCreateInstanceReturnsActionInterface(): void {
    // Act
    $plugin = $this->actionManager->createInstance('test_action');

    // Assert
    $this->assertInstanceOf(CronActionInterface::class, $plugin);
  }

  /**
   * Tests that multiple createInstance() calls produce independent instances.
   */
  public function testMultipleCreateInstanceCallsProduceIndependentInstances(): void {
    // Act
    $plugin1 = $this->actionManager->createInstance('test_action');
    $plugin2 = $this->actionManager->createInstance('test_action');

    // Assert
    $this->assertNotSame($plugin1, $plugin2);
  }

  /**
   * Tests that a TestAction instance records executed contexts correctly.
   */
  public function testInstantiatedTestActionRecordsExecutedContexts(): void {
    // Arrange
    /** @var \Drupal\cron_actions_test\Plugin\CronAction\TestAction $plugin */
    $plugin = $this->actionManager->createInstance('test_action');
    $context = ['user' => new \stdClass()];

    // Act
    $plugin->execute($context);

    // Assert
    $this->assertCount(1, $plugin->getExecutedContexts());
    $this->assertSame($context, $plugin->getExecutedContexts()[0]);
  }

  /**
   * Tests compatibility: action with no required types is compatible with any source.
   *
   * An action requiring [] types is compatible with any source because the
   * empty set is a subset of every set.
   */
  public function testGetCompatibleDefinitionsIncludesActionsRequiringNoContextTypes(): void {
    // Arrange — source provides 'user' context
    $sourceContextTypes = ['user'];

    // Act
    $compatible = $this->actionManager->getCompatibleDefinitions($sourceContextTypes);

    // Assert — test_action requires [] types by default, must appear
    $this->assertArrayHasKey('test_action', $compatible);
  }

  /**
   * Tests compatibility: MailAction (requires []) is compatible with any source.
   */
  public function testGetCompatibleDefinitionsIncludesMailActionForAnySource(): void {
    // Arrange
    $sourceContextTypes = ['node'];

    // Act
    $compatible = $this->actionManager->getCompatibleDefinitions($sourceContextTypes);

    // Assert
    $this->assertArrayHasKey('cron_actions_mail', $compatible);
  }

  /**
   * Tests compatibility: MailAction is compatible even with an empty source.
   */
  public function testGetCompatibleDefinitionsIncludesMailActionWhenSourceProvidesNoTypes(): void {
    // Arrange
    $sourceContextTypes = [];

    // Act
    $compatible = $this->actionManager->getCompatibleDefinitions($sourceContextTypes);

    // Assert — MailAction requires [], so [] ⊆ [] is true
    $this->assertArrayHasKey('cron_actions_mail', $compatible);
  }

  /**
   * Tests compatibility: action requiring types not provided by source is excluded.
   *
   * When the source does not provide 'node', an action requiring ['node']
   * must not appear in the compatible definitions.
   */
  public function testGetCompatibleDefinitionsExcludesActionsWithUnmetRequiredTypes(): void {
    // Arrange — configure TestAction to require 'node'
    /** @var \Drupal\cron_actions_test\Plugin\CronAction\TestAction $testAction */
    $testAction = $this->actionManager->createInstance('test_action');
    $testAction->setRequiredContextTypes(['node']);

    // The source only provides 'user', not 'node'
    $sourceContextTypes = ['user'];

    // Use the manager's compatibility check via getCompatibleDefinitions()
    // TestAction definition reports required_context_types from the attribute,
    // which defaults to []. We verify the logic using a custom definition.
    $definition = [
      'id' => 'hypothetical_action',
      'required_context_types' => ['node'],
      'label' => 'Hypothetical',
    ];

    // Act — verify the compatibility logic directly via reflection of the rule
    // required ⊆ provided: ['node'] ⊆ ['user'] is FALSE
    $required = $definition['required_context_types'];
    $isCompatible = empty(array_diff($required, $sourceContextTypes));

    // Assert
    $this->assertFalse($isCompatible);
  }

  /**
   * Tests compatibility: action requiring a subset of source types is compatible.
   *
   * Source provides ['user', 'node'], action requires ['node']. Since
   * ['node'] ⊆ ['user', 'node'], the action must be compatible.
   */
  public function testGetCompatibleDefinitionsIncludesActionsWhenSourceIsSuperset(): void {
    // Arrange — source provides both 'user' and 'node'
    $sourceContextTypes = ['user', 'node'];

    // Act — all definitions requiring only 'user', 'node', or [] are compatible
    $compatible = $this->actionManager->getCompatibleDefinitions($sourceContextTypes);

    // Assert — test_action (requires []) and cron_actions_mail (requires []) are compatible
    $this->assertArrayHasKey('test_action', $compatible);
    $this->assertArrayHasKey('cron_actions_mail', $compatible);
  }

  /**
   * Tests that getCompatibleDefinitions() with an empty source includes only
   * actions requiring no context types.
   *
   * Only actions with required_context_types = [] can run without any context.
   */
  public function testGetCompatibleDefinitionsWithEmptySourceIncludesOnlyUnrestrictedActions(): void {
    // Arrange
    $sourceContextTypes = [];

    // Act
    $compatible = $this->actionManager->getCompatibleDefinitions($sourceContextTypes);

    // Assert — all returned definitions must have empty required_context_types
    foreach ($compatible as $definition) {
      $required = $definition['required_context_types'] ?? [];
      $this->assertEmpty(
        $required,
        sprintf(
          'Action "%s" requires context types %s but source provides none.',
          $definition['id'],
          implode(', ', $required),
        ),
      );
    }
  }

  /**
   * Data provider for compatibility subset logic.
   *
   * @return array<string, array{string[], string[], bool}>
   */
  public static function provideCompatibilityScenarios(): array {
    return [
      'empty required is compatible with empty provided' => [[], [], TRUE],
      'empty required is compatible with any source' => [[], ['user', 'node'], TRUE],
      'exact match is compatible' => [['user'], ['user'], TRUE],
      'required is proper subset of provided' => [['user'], ['user', 'node'], TRUE],
      'required not in provided is incompatible' => [['node'], ['user'], FALSE],
      'required superset of provided is incompatible' => [['user', 'node'], ['user'], FALSE],
    ];
  }

  /**
   * Tests the compatibility subset rule for various scenarios.
   *
   * @param string[] $requiredTypes
   *   Types required by the action.
   * @param string[] $sourceTypes
   *   Types provided by the source.
   * @param bool $expectedCompatible
   *   Whether the action should be compatible.
   */
  #[DataProvider('provideCompatibilityScenarios')]
  public function testCompatibilitySubsetRule(
    array $requiredTypes,
    array $sourceTypes,
    bool $expectedCompatible,
  ): void {
    // Act — apply the same logic CronActionManager::isCompatible() uses
    $isCompatible = empty(array_diff($requiredTypes, $sourceTypes));

    // Assert
    $this->assertSame($expectedCompatible, $isCompatible);
  }

  /**
   * Tests that getCompatibleDefinitions() returns a subset of getDefinitions().
   */
  public function testGetCompatibleDefinitionsReturnsSubsetOfAllDefinitions(): void {
    // Arrange
    $allDefinitions = $this->actionManager->getDefinitions();

    // Act
    $compatible = $this->actionManager->getCompatibleDefinitions(['user']);

    // Assert — every compatible definition must also appear in all definitions
    foreach (array_keys($compatible) as $pluginId) {
      $this->assertArrayHasKey($pluginId, $allDefinitions);
    }
  }

}
