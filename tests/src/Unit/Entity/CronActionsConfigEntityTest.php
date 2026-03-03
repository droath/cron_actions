<?php

declare(strict_types=1);

namespace Drupal\Tests\cron_actions\Unit\Entity;

use Drupal\cron_actions\Entity\CronActionsConfigEntity;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Unit tests for CronActionsConfigEntity cron expression methods.
 *
 * Focuses on the pure-logic methods of the config entity that can be verified
 * without a database or full Drupal bootstrap.
 */
#[CoversClass(CronActionsConfigEntity::class)]
#[Group('cron_actions')]
class CronActionsConfigEntityTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // ConfigEntityBase requires a minimal container to resolve the entity type
    // manager and UUID generator during construction.
    $entityType = $this->createMock(EntityTypeInterface::class);
    $entityType->method('getKey')->willReturnMap([
      ['id', 'id'],
      ['uuid', 'uuid'],
      ['langcode', 'langcode'],
      ['label', 'label'],
      ['status', 'status'],
    ]);
    $entityType->method('id')->willReturn('cron_actions_config');
    $entityType->method('entityClassImplements')->willReturn(FALSE);
    $entityType->method('isRevisionable')->willReturn(FALSE);
    $entityType->method('isTranslatable')->willReturn(FALSE);

    $entityTypeManager = $this->createMock('Drupal\Core\Entity\EntityTypeManagerInterface');
    $entityTypeManager->method('getDefinition')
      ->willReturn($entityType);

    $uuid = $this->createMock('Drupal\Component\Uuid\UuidInterface');
    $uuid->method('generate')->willReturn('test-uuid-1234');

    $languageManager = $this->createMock('Drupal\Core\Language\LanguageManagerInterface');

    $container = new ContainerBuilder();
    $container->set('entity_type.manager', $entityTypeManager);
    $container->set('uuid', $uuid);
    $container->set('language_manager', $languageManager);

    \Drupal::setContainer($container);
  }

  /**
   * Creates a CronActionsConfigEntity with a specific cron expression.
   *
   * @param string $cronExpression
   *   A standard 5-field cron expression.
   *
   * @return \Drupal\cron_actions\Entity\CronActionsConfigEntity
   */
  private function createEntityWithCronExpression(string $cronExpression): CronActionsConfigEntity {
    return new CronActionsConfigEntity(
      ['id' => 'test_action', 'cron_expression' => $cronExpression],
      'cron_actions_config',
    );
  }

  /**
   * Tests that getCronExpression() returns the stored expression unmodified.
   */
  public function testGetCronExpressionReturnsStoredExpression(): void {
    // Arrange
    $entity = $this->createEntityWithCronExpression('0 * * * *');

    // Act
    $expression = $entity->getCronExpression();

    // Assert
    $this->assertSame('0 * * * *', $expression);
  }

  /**
   * Tests that getCronExpression() returns the daily default expression.
   */
  public function testGetCronExpressionReturnsDefaultForNewEntity(): void {
    // Arrange
    $entity = new CronActionsConfigEntity(
      ['id' => 'test_action'],
      'cron_actions_config',
    );

    // Act
    $expression = $entity->getCronExpression();

    // Assert
    $this->assertSame('0 0 * * *', $expression);
  }

  /**
   * Tests that getCooldownDays() returns the configured integer value.
   */
  public function testGetCooldownDaysReturnsConfiguredValue(): void {
    // Arrange
    $entity = new CronActionsConfigEntity(
      ['id' => 'test_action', 'cron_expression' => '0 0 * * *', 'cooldown_days' => 30],
      'cron_actions_config',
    );

    // Act
    $cooldownDays = $entity->getCooldownDays();

    // Assert
    $this->assertSame(30, $cooldownDays);
  }

  /**
   * Tests that getCooldownDays() returns 0 when throttling is disabled.
   *
   * A cooldown of 0 means every evaluate() context is always processed
   * without throttle checking or recording.
   */
  public function testGetCooldownDaysReturnsZeroWhenThrottlingDisabled(): void {
    // Arrange
    $entity = new CronActionsConfigEntity(
      ['id' => 'test_action', 'cron_expression' => '0 0 * * *', 'cooldown_days' => 0],
      'cron_actions_config',
    );

    // Act
    $cooldownDays = $entity->getCooldownDays();

    // Assert
    $this->assertSame(0, $cooldownDays);
  }

}
