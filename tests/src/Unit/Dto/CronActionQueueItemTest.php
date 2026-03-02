<?php

declare(strict_types=1);

namespace Drupal\Tests\cron_actions\Unit\Dto;

use Drupal\cron_actions\Dto\CronActionQueueItem;
use Drupal\cron_actions\Plugin\CronAction\CronActionInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Unit tests for the CronActionQueueItem DTO.
 *
 * Verifies immutability, correct property storage, and that the DTO carries
 * all required data for queue-based action processing.
 */
#[CoversClass(CronActionQueueItem::class)]
#[Group('cron_actions')]
class CronActionQueueItemTest extends UnitTestCase {

  /**
   * Returns a stub CronActionInterface for use in tests.
   */
  private function createActionPlugin(): CronActionInterface {
    return $this->createMock(CronActionInterface::class);
  }

  /**
   * Tests that all constructor properties are stored and accessible.
   */
  public function testConstructorStoresAllProperties(): void {
    // Arrange
    $cronActionId = 'password_reminder';
    $actionPlugin = $this->createActionPlugin();
    $context = ['user' => new \stdClass()];
    $contextId = 'user:42';

    // Act
    $item = new CronActionQueueItem(
      cronActionId: $cronActionId,
      actionPlugin: $actionPlugin,
      context: $context,
      contextId: $contextId,
    );

    // Assert
    $this->assertSame($cronActionId, $item->cronActionId);
    $this->assertSame($actionPlugin, $item->actionPlugin);
    $this->assertSame($context, $item->context);
    $this->assertSame($contextId, $item->contextId);
  }

  /**
   * Tests that cronActionId stores the machine name without modification.
   */
  public function testCronActionIdIsStoredExactly(): void {
    // Arrange
    $actionPlugin = $this->createActionPlugin();

    // Act
    $item = new CronActionQueueItem(
      cronActionId: 'my_custom_cron_action',
      actionPlugin: $actionPlugin,
      context: [],
      contextId: 'ctx:1',
    );

    // Assert
    $this->assertSame('my_custom_cron_action', $item->cronActionId);
  }

  /**
   * Tests that contextId is stored exactly as provided.
   *
   * The contextId is used by the throttle system for deduplication and must
   * not be modified during DTO construction.
   */
  public function testContextIdIsStoredExactly(): void {
    // Arrange
    $actionPlugin = $this->createActionPlugin();
    $contextId = 'user:123|node:456';

    // Act
    $item = new CronActionQueueItem(
      cronActionId: 'my_action',
      actionPlugin: $actionPlugin,
      context: [],
      contextId: $contextId,
    );

    // Assert
    $this->assertSame('user:123|node:456', $item->contextId);
  }

  /**
   * Tests that the context array is stored as provided, preserving keys.
   */
  public function testContextArrayIsStoredWithEntityTypeKeys(): void {
    // Arrange
    $actionPlugin = $this->createActionPlugin();
    $userEntity = new \stdClass();
    $nodeEntity = new \stdClass();
    $context = [
      'user' => $userEntity,
      'node' => $nodeEntity,
    ];

    // Act
    $item = new CronActionQueueItem(
      cronActionId: 'my_action',
      actionPlugin: $actionPlugin,
      context: $context,
      contextId: 'user:1|node:2',
    );

    // Assert
    $this->assertArrayHasKey('user', $item->context);
    $this->assertArrayHasKey('node', $item->context);
    $this->assertSame($userEntity, $item->context['user']);
    $this->assertSame($nodeEntity, $item->context['node']);
  }

  /**
   * Tests that the action plugin reference is preserved exactly.
   *
   * The queue worker executes the action directly from the DTO without
   * reloading it, so the plugin reference must be identical.
   */
  public function testActionPluginReferenceIsPreserved(): void {
    // Arrange
    $actionPlugin = $this->createActionPlugin();

    // Act
    $item = new CronActionQueueItem(
      cronActionId: 'my_action',
      actionPlugin: $actionPlugin,
      context: [],
      contextId: 'ctx:1',
    );

    // Assert - same object reference, not just equality
    $this->assertSame($actionPlugin, $item->actionPlugin);
  }

  /**
   * Tests that an empty context array is a valid state.
   *
   * Actions with getRequiredContextTypes() returning [] accept any context,
   * including an empty one.
   */
  public function testEmptyContextArrayIsValid(): void {
    // Arrange
    $actionPlugin = $this->createActionPlugin();

    // Act
    $item = new CronActionQueueItem(
      cronActionId: 'my_action',
      actionPlugin: $actionPlugin,
      context: [],
      contextId: 'global',
    );

    // Assert
    $this->assertSame([], $item->context);
  }

  /**
   * Tests that properties are readonly and cannot be modified after creation.
   *
   * CronActionQueueItem is designed as an immutable DTO. The readonly keyword
   * enforces this at the PHP level, preventing accidental mutation of queue
   * data during processing.
   */
  public function testPropertiesAreReadonly(): void {
    // Arrange
    $actionPlugin = $this->createActionPlugin();
    $item = new CronActionQueueItem(
      cronActionId: 'original_id',
      actionPlugin: $actionPlugin,
      context: [],
      contextId: 'ctx:1',
    );

    // Assert - attempting to set a readonly property must throw an Error
    $this->expectException(\Error::class);
    // @phpstan-ignore-next-line
    $item->cronActionId = 'modified_id';
  }

  /**
   * Tests that two DTOs with the same data are not the same object instance.
   *
   * Ensures each queue item is an independent value object.
   */
  public function testTwoItemsWithSameDataAreDistinctInstances(): void {
    // Arrange
    $actionPlugin = $this->createActionPlugin();
    $args = [
      'cronActionId' => 'my_action',
      'actionPlugin' => $actionPlugin,
      'context' => [],
      'contextId' => 'ctx:1',
    ];

    // Act
    $item1 = new CronActionQueueItem(...$args);
    $item2 = new CronActionQueueItem(...$args);

    // Assert
    $this->assertNotSame($item1, $item2);
    $this->assertSame($item1->cronActionId, $item2->cronActionId);
  }

}
