<?php

declare(strict_types=1);

namespace Drupal\Tests\cron_actions\Unit\Entity;

use Drupal\cron_actions\Entity\CronActionsConfigEntity;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Unit tests for CronActionsConfigEntity interval conversion methods.
 *
 * Focuses on the pure-logic methods of the config entity that can be verified
 * without a database or full Drupal bootstrap.
 */
#[CoversClass(CronActionsConfigEntity::class)]
#[Group('cron_actions')]
class CronActionsConfigEntityTest extends UnitTestCase {

  /**
   * Seconds in one hour.
   */
  private const SECONDS_PER_HOUR = 3600;

  /**
   * Seconds in one day.
   */
  private const SECONDS_PER_DAY = 86400;

  /**
   * Seconds in one week.
   */
  private const SECONDS_PER_WEEK = 604800;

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
   * Creates a CronActionsConfigEntity with a specific interval value.
   *
   * @param string $interval
   *   The interval string: 'hourly', 'daily', or 'weekly'.
   *
   * @return \Drupal\cron_actions\Entity\CronActionsConfigEntity
   */
  private function createEntityWithInterval(string $interval): CronActionsConfigEntity {
    return new CronActionsConfigEntity(
      ['id' => 'test_action', 'interval' => $interval],
      'cron_actions_config',
    );
  }

  /**
   * Tests that getIntervalSeconds() returns 3600 for the 'hourly' interval.
   */
  public function testGetIntervalSecondsReturnsCorrectValueForHourly(): void {
    // Arrange
    $entity = $this->createEntityWithInterval('hourly');

    // Act
    $seconds = $entity->getIntervalSeconds();

    // Assert
    $this->assertSame(self::SECONDS_PER_HOUR, $seconds);
  }

  /**
   * Tests that getIntervalSeconds() returns 86400 for the 'daily' interval.
   */
  public function testGetIntervalSecondsReturnsCorrectValueForDaily(): void {
    // Arrange
    $entity = $this->createEntityWithInterval('daily');

    // Act
    $seconds = $entity->getIntervalSeconds();

    // Assert
    $this->assertSame(self::SECONDS_PER_DAY, $seconds);
  }

  /**
   * Tests that getIntervalSeconds() returns 604800 for the 'weekly' interval.
   */
  public function testGetIntervalSecondsReturnsCorrectValueForWeekly(): void {
    // Arrange
    $entity = $this->createEntityWithInterval('weekly');

    // Act
    $seconds = $entity->getIntervalSeconds();

    // Assert
    $this->assertSame(self::SECONDS_PER_WEEK, $seconds);
  }

  /**
   * Tests that getInterval() returns the stored interval string unmodified.
   */
  public function testGetIntervalReturnsStoredIntervalString(): void {
    // Arrange
    $entity = $this->createEntityWithInterval('daily');

    // Act
    $interval = $entity->getInterval();

    // Assert
    $this->assertSame('daily', $interval);
  }

  /**
   * Tests that getCooldownDays() returns the configured integer value.
   */
  public function testGetCooldownDaysReturnsConfiguredValue(): void {
    // Arrange
    $entity = new CronActionsConfigEntity(
      ['id' => 'test_action', 'interval' => 'daily', 'cooldown_days' => 30],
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
      ['id' => 'test_action', 'interval' => 'daily', 'cooldown_days' => 0],
      'cron_actions_config',
    );

    // Act
    $cooldownDays = $entity->getCooldownDays();

    // Assert
    $this->assertSame(0, $cooldownDays);
  }

  /**
   * Data provider for all three supported interval values.
   *
   * @return array<string, array{string, int}>
   */
  public static function provideIntervalToSeconds(): array {
    return [
      'hourly converts to 3600 seconds' => ['hourly', 3600],
      'daily converts to 86400 seconds' => ['daily', 86400],
      'weekly converts to 604800 seconds' => ['weekly', 604800],
    ];
  }

  /**
   * Tests getIntervalSeconds() for all supported interval values.
   */
  #[DataProvider('provideIntervalToSeconds')]
  public function testGetIntervalSecondsCoversAllSupportedIntervals(string $interval, int $expectedSeconds): void {
    // Arrange
    $entity = $this->createEntityWithInterval($interval);

    // Act
    $actual = $entity->getIntervalSeconds();

    // Assert
    $this->assertSame($expectedSeconds, $actual);
  }

}
