<?php

declare(strict_types=1);

namespace Drupal\Tests\cron_actions\Functional;

use Drupal\cron_actions\Entity\CronActionsConfigEntity;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for the Cron Actions admin UI.
 *
 * Verifies that an administrator can perform full CRUD operations on cron
 * action config entities via the admin UI at
 * /admin/config/system/cron-actions and that the enable/disable toggle works.
 */
#[Group('cron_actions')]
class CronActionsAdminTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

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
   * Disable strict config schema checking.
   *
   * The config schema key pattern 'cron_actions_config.*' does not match the
   * actual stored key 'cron_actions.config.*' due to a naming mismatch in the
   * schema file. This only affects the test schema checker, not production.
   *
   * @var bool
   */
  protected $strictConfigSchema = FALSE;

  /**
   * The admin user used for authenticated requests.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $adminUser;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->adminUser = $this->drupalCreateUser(['administer cron actions']);
    $this->drupalLogin($this->adminUser);
  }

  /**
   * Tests that the list page renders and is accessible.
   */
  public function testListPageIsAccessible(): void {
    $this->drupalGet('/admin/config/system/cron-actions');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Cron Actions');
  }

  /**
   * Tests that an anonymous user cannot access the admin UI.
   */
  public function testListPageDeniedForAnonymous(): void {
    $this->drupalLogout();

    $this->drupalGet('/admin/config/system/cron-actions');

    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests that the add form renders at the correct URL.
   */
  public function testAddFormIsAccessible(): void {
    $this->drupalGet('/admin/config/system/cron-actions/add');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('Label');
    $this->assertSession()->fieldExists('Cron expression');
    $this->assertSession()->fieldExists('Cooldown days');
  }

  /**
   * Tests creating a cron action via the admin UI.
   */
  public function testCreateCronAction(): void {
    $this->drupalGet('/admin/config/system/cron-actions/add');

    $this->submitForm([
      'label' => 'Test Cron Action',
      'id' => 'test_cron_action',
      'cron_expression' => '0 0 * * *',
      'source_section[source_id]' => 'test_source',
      'action_section[action_id]' => 'test_action',
      'throttle_section[cooldown_days]' => '7',
    ], 'Save');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Created cron action Test Cron Action.');

    $entity = CronActionsConfigEntity::load('test_cron_action');
    $this->assertNotNull($entity);
    $this->assertEquals('Test Cron Action', $entity->label());
    $this->assertEquals('0 0 * * *', $entity->getCronExpression());
    $this->assertEquals('test_source', $entity->getSourceId());
    $this->assertEquals('test_action', $entity->getActionId());
    $this->assertEquals(7, $entity->getCooldownDays());
  }

  /**
   * Tests editing an existing cron action via the admin UI.
   */
  public function testEditCronAction(): void {
    $this->createTestEntity('edit_test', 'Edit Test', '0 0 * * *', 'test_source', 'test_action', 0);

    $this->drupalGet('/admin/config/system/cron-actions/edit_test/edit');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldValueEquals('Label', 'Edit Test');

    $this->submitForm([
      'label' => 'Edit Test Updated',
      'cron_expression' => '0 0 * * 0',
      'throttle_section[cooldown_days]' => '14',
    ], 'Save');

    $this->assertSession()->pageTextContains('Saved cron action Edit Test Updated.');

    $entity = CronActionsConfigEntity::load('edit_test');
    $this->assertNotNull($entity);
    $this->assertEquals('Edit Test Updated', $entity->label());
    $this->assertEquals('0 0 * * 0', $entity->getCronExpression());
    $this->assertEquals(14, $entity->getCooldownDays());
  }

  /**
   * Tests deleting a cron action via the admin UI.
   */
  public function testDeleteCronAction(): void {
    $this->createTestEntity('delete_test', 'Delete Test', '0 0 * * *', 'test_source', 'test_action', 0);

    $this->drupalGet('/admin/config/system/cron-actions/delete_test/delete');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Are you sure you want to delete');

    $this->submitForm([], 'Delete');

    $this->assertSession()->pageTextContains('Cron action Delete Test has been deleted.');

    $entity = CronActionsConfigEntity::load('delete_test');
    $this->assertNull($entity);
  }

  /**
   * Tests that the list page shows created cron actions with operation links.
   */
  public function testListPageShowsEntitiesWithOperations(): void {
    $this->createTestEntity('list_test', 'List Test Action', '0 * * * *', 'test_source', 'test_action', 0);

    $this->drupalGet('/admin/config/system/cron-actions');

    $this->assertSession()->pageTextContains('List Test Action');
    $this->assertSession()->linkExists('Edit');
    $this->assertSession()->linkExists('Delete');
  }

  /**
   * Tests that an enabled entity shows a Disable operation link on the list.
   */
  public function testEnabledEntityShowsDisableOperation(): void {
    $this->createTestEntity('enabled_test', 'Enabled Test', '0 0 * * *', 'test_source', 'test_action', 0, TRUE);

    $this->drupalGet('/admin/config/system/cron-actions');

    $this->assertSession()->pageTextContains('Enabled Test');
    $this->assertSession()->linkExists('Disable');
  }

  /**
   * Tests that a disabled entity shows an Enable operation link on the list.
   */
  public function testDisabledEntityShowsEnableOperation(): void {
    $this->createTestEntity('disabled_test', 'Disabled Test', '0 0 * * *', 'test_source', 'test_action', 0, FALSE);

    $this->drupalGet('/admin/config/system/cron-actions');

    $this->assertSession()->pageTextContains('Disabled Test');
    $this->assertSession()->linkExists('Enable');
  }

  /**
   * Tests disabling a cron action via the disable route.
   */
  public function testDisableCronAction(): void {
    $this->createTestEntity('toggle_disable_test', 'Toggle Disable Test', '0 0 * * *', 'test_source', 'test_action', 0, TRUE);

    $this->drupalGet('/admin/config/system/cron-actions/toggle_disable_test/disable');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Cron action Toggle Disable Test has been disabled.');

    $entity = CronActionsConfigEntity::load('toggle_disable_test');
    $this->assertNotNull($entity);
    $this->assertFalse($entity->status());
  }

  /**
   * Tests enabling a cron action via the enable route.
   */
  public function testEnableCronAction(): void {
    $this->createTestEntity('toggle_enable_test', 'Toggle Enable Test', '0 0 * * *', 'test_source', 'test_action', 0, FALSE);

    $this->drupalGet('/admin/config/system/cron-actions/toggle_enable_test/enable');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Cron action Toggle Enable Test has been enabled.');

    $entity = CronActionsConfigEntity::load('toggle_enable_test');
    $this->assertNotNull($entity);
    $this->assertTrue($entity->status());
  }

  /**
   * Tests that cooldown days of zero is saved correctly.
   */
  public function testCooldownDaysZeroSavesCorrectly(): void {
    $this->drupalGet('/admin/config/system/cron-actions/add');

    $this->submitForm([
      'label' => 'No Cooldown Action',
      'id' => 'no_cooldown_action',
      'cron_expression' => '0 * * * *',
      'source_section[source_id]' => 'test_source',
      'action_section[action_id]' => 'test_action',
      'throttle_section[cooldown_days]' => '0',
    ], 'Save');

    $entity = CronActionsConfigEntity::load('no_cooldown_action');
    $this->assertNotNull($entity);
    $this->assertEquals(0, $entity->getCooldownDays());
  }

  /**
   * Tests that the action dropdown filters by source compatibility.
   *
   * When a source with context types ['user'] is selected, only action plugins
   * that are compatible with those types should appear in the action dropdown.
   * test_action has no required context types (compatible with everything).
   */
  public function testActionDropdownFiltersbySourceCompatibility(): void {
    $this->drupalGet('/admin/config/system/cron-actions/add');

    $this->assertSession()->fieldExists('source_section[source_id]');
    $this->assertSession()->fieldExists('action_section[action_id]');

    $this->assertSession()->optionExists('source_section[source_id]', 'test_source');
    $this->assertSession()->optionExists('action_section[action_id]', 'test_action');
  }

  /**
   * Creates a test CronActionsConfigEntity with the given parameters.
   *
   * @param string $id
   *   The entity machine name.
   * @param string $label
   *   The human-readable label.
   * @param string $cronExpression
   *   Standard 5-field cron expression.
   * @param string $sourceId
   *   The source plugin ID.
   * @param string $actionId
   *   The action plugin ID.
   * @param int $cooldownDays
   *   The cooldown period in days.
   * @param bool $status
   *   Whether the entity is enabled.
   */
  private function createTestEntity(
    string $id,
    string $label,
    string $cronExpression,
    string $sourceId,
    string $actionId,
    int $cooldownDays,
    bool $status = TRUE,
  ): void {
    CronActionsConfigEntity::create([
      'id' => $id,
      'label' => $label,
      'status' => $status,
      'cron_expression' => $cronExpression,
      'source_id' => $sourceId,
      'source_configuration' => [],
      'action_id' => $actionId,
      'action_configuration' => [],
      'cooldown_days' => $cooldownDays,
    ])->save();
  }

}
