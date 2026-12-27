<?php

declare(strict_types=1);

namespace Drupal\Tests\asset\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\asset\Entity\Asset;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests update of the archived field default value.
 */
#[Group('farm')]
#[RunTestsInSeparateProcesses]
class AssetArchivedFieldUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'asset',
    'asset_test',
    'entity',
    'field',
    'system',
    'text',
    'user',
    'views',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('asset');
    $this->installConfig(['asset_test']);
    require_once dirname(__DIR__, 3) . '/asset.post_update.php';
  }

  /**
   * Test that the archived field default value is updated to FALSE.
   */
  public function testArchivedFieldDefaultValueUpdate() {

    // Simulate a site updated from v3 where the stored archived field default
    // value does not match the FALSE default value in code.
    $repository = \Drupal::service('entity.last_installed_schema.repository');
    $definitions = $repository->getLastInstalledFieldStorageDefinitions('asset');
    $storage_definition = clone $definitions['archived'];
    $storage_definition->setDefaultValue(TRUE);
    $repository->setLastInstalledFieldStorageDefinition($storage_definition);

    // Confirm the mismatch is detected before the update hook is run.
    $update_manager = \Drupal::entityDefinitionUpdateManager();
    $definitions = $repository->getLastInstalledFieldStorageDefinitions('asset');
    $this->assertTrue($definitions['archived']->getDefaultValue());
    $this->assertTrue($update_manager->needsUpdates());
    $this->assertNotEmpty($update_manager->getChangeSummary());

    // Run the update hook.
    $sandbox = [];
    asset_post_update_archived_field_default_value($sandbox);

    // Confirm the stored archived field default value is now FALSE.
    $definitions = $repository->getLastInstalledFieldStorageDefinitions('asset');
    $this->assertFalse($definitions['archived']->getDefaultValue());

    // Confirm the field definition update detection no longer reports a need
    // to update the archived field.
    $this->assertFalse($update_manager->needsUpdates());
    $this->assertEmpty($update_manager->getChangeSummary());
  }

  /**
   * Test that new assets on a fresh install are not archived by default.
   */
  public function testFreshInstallArchivedFieldDefaultValue() {

    // Confirm the stored archived field default value is FALSE.
    $repository = \Drupal::service('entity.last_installed_schema.repository');
    $definitions = $repository->getLastInstalledFieldStorageDefinitions('asset');
    $this->assertFalse($definitions['archived']->getDefaultValue());

    // Create a new asset and confirm it is not archived by default.
    $asset = Asset::create([
      'type' => 'default',
      'name' => $this->randomString(),
    ]);
    $asset->save();
    $this->assertFalse($asset->get('archived')->value);
  }

  /**
   * Test that running the update hook on a correct site is idempotent.
   */
  public function testArchivedFieldUpdateOnCorrectSite() {

    // Confirm the site is already in the correct state.
    $repository = \Drupal::service('entity.last_installed_schema.repository');
    $update_manager = \Drupal::entityDefinitionUpdateManager();
    $definitions = $repository->getLastInstalledFieldStorageDefinitions('asset');
    $this->assertFalse($definitions['archived']->getDefaultValue());
    $this->assertFalse($update_manager->needsUpdates());

    // Run the update hook multiple times without errors.
    $sandbox = [];
    asset_post_update_archived_field_default_value($sandbox);
    asset_post_update_archived_field_default_value($sandbox);

    // Confirm the archived field default value remains FALSE.
    $definitions = $repository->getLastInstalledFieldStorageDefinitions('asset');
    $this->assertFalse($definitions['archived']->getDefaultValue());
    $this->assertFalse($update_manager->needsUpdates());
    $this->assertEmpty($update_manager->getChangeSummary());
  }

}
