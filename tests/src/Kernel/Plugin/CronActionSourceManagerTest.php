<?php

declare(strict_types=1);

namespace Drupal\Tests\cron_actions\Kernel\Plugin;

use Drupal\cron_actions\Plugin\CronActionSource\CronActionSourceInterface;
use Drupal\cron_actions\Plugin\CronActionSource\CronActionSourceManager;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for CronActionSourceManager plugin discovery and instantiation.
 *
 * Verifies that the source plugin manager correctly discovers plugins from
 * enabled modules and produces usable instances.
 */
#[CoversClass(CronActionSourceManager::class)]
#[Group('cron_actions')]
class CronActionSourceManagerTest extends KernelTestBase {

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
   * The source plugin manager under test.
   */
  private CronActionSourceManager $sourceManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->sourceManager = $this->container->get('cron_actions.source_manager');
  }

  /**
   * Tests that the source manager discovers at least one plugin.
   *
   * With cron_actions_test enabled, at minimum 'test_source' must be present,
   * confirming the manager is wired correctly and Attribute discovery works.
   */
  public function testSourceManagerDiscoversAtLeastOnePlugin(): void {
    // Assert — discovery returns at least the TestSource from cron_actions_test
    $this->assertGreaterThanOrEqual(1, count($this->sourceManager->getDefinitions()));
  }

  /**
   * Tests that the source manager discovers the TestSource plugin from the test module.
   */
  public function testSourceManagerDiscoversTestSourcePlugin(): void {
    // Act
    $definitions = $this->sourceManager->getDefinitions();

    // Assert
    $this->assertArrayHasKey('test_source', $definitions);
  }

  /**
   * Tests that the TestSource definition contains the expected metadata.
   */
  public function testTestSourceDefinitionContainsExpectedMetadata(): void {
    // Act
    $definitions = $this->sourceManager->getDefinitions();

    // Assert
    $this->assertArrayHasKey('test_source', $definitions);
    $definition = $definitions['test_source'];
    $this->assertSame('test_source', $definition['id']);
    $this->assertSame('Test Source', (string) $definition['label']);
  }

  /**
   * Tests that createInstance() returns a CronActionSourceInterface instance.
   */
  public function testCreateInstanceReturnsSourceInterface(): void {
    // Act
    $plugin = $this->sourceManager->createInstance('test_source');

    // Assert
    $this->assertInstanceOf(CronActionSourceInterface::class, $plugin);
  }

  /**
   * Tests that createInstance() passes configuration to the plugin.
   */
  public function testCreateInstancePassesConfigurationToPlugin(): void {
    // Arrange
    $configuration = ['some_setting' => 'value'];

    // Act
    $plugin = $this->sourceManager->createInstance('test_source', $configuration);

    // Assert — configuration is accessible via getConfiguration()
    $actualConfig = $plugin->getConfiguration();
    $this->assertSame('value', $actualConfig['some_setting']);
  }

  /**
   * Tests that getDefinitions() returns an array of definitions.
   *
   * The test module is enabled, so at least 'test_source' must appear.
   */
  public function testGetDefinitionsReturnsNonEmptyArray(): void {
    // Act
    $definitions = $this->sourceManager->getDefinitions();

    // Assert
    $this->assertNotEmpty($definitions);
  }

  /**
   * Tests that getDefinitions() returns only arrays (not objects).
   *
   * Plugin definitions from DefaultPluginManager are plain arrays.
   */
  public function testGetDefinitionsReturnsArrayDefinitions(): void {
    // Act
    $definitions = $this->sourceManager->getDefinitions();

    // Assert
    foreach ($definitions as $definition) {
      $this->assertIsArray($definition);
    }
  }

  /**
   * Tests that multiple createInstance() calls produce independent instances.
   *
   * Each instance must be a separate object so that configuring one does not
   * affect another.
   */
  public function testMultipleCreateInstanceCallsProduceIndependentInstances(): void {
    // Act
    $plugin1 = $this->sourceManager->createInstance('test_source');
    $plugin2 = $this->sourceManager->createInstance('test_source');

    // Assert
    $this->assertNotSame($plugin1, $plugin2);
  }

  /**
   * Tests that a TestSource instance can evaluate() and yield context arrays.
   *
   * This verifies that the plugin is fully functional after instantiation.
   */
  public function testInstantiatedTestSourceCanEvaluateAndYieldContexts(): void {
    // Arrange
    /** @var \Drupal\cron_actions_test\Plugin\CronActionSource\TestSource $plugin */
    $plugin = $this->sourceManager->createInstance('test_source');
    $expectedContext = ['key' => 'value'];
    $plugin->setContextsToYield([$expectedContext]);

    // Act
    $results = iterator_to_array($plugin->evaluate());

    // Assert
    $this->assertCount(1, $results);
    $this->assertSame($expectedContext, $results[0]);
  }

  /**
   * Tests that the TestSource plugin reports its declared context types.
   */
  public function testInstantiatedTestSourceReturnsDefaultContextTypes(): void {
    // Act
    $plugin = $this->sourceManager->createInstance('test_source');

    // Assert — TestSource defaults to ['user']
    $this->assertSame(['user'], $plugin->getContextTypes());
  }

  /**
   * Tests that plugin context types can be overridden after instantiation.
   */
  public function testTestSourceContextTypesCanBeOverridden(): void {
    // Arrange
    /** @var \Drupal\cron_actions_test\Plugin\CronActionSource\TestSource $plugin */
    $plugin = $this->sourceManager->createInstance('test_source');

    // Act
    $plugin->setContextTypes(['node', 'user']);

    // Assert
    $this->assertSame(['node', 'user'], $plugin->getContextTypes());
  }

}
