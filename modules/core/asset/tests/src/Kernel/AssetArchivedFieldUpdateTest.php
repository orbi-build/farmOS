<?php

declare(strict_types=1);

namespace Drupal\Tests\asset\Kernel;

use Drupal\asset\Entity\Asset;
use Drupal\KernelTests\KernelTestBase;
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
   * The last installed schema repository.
   *
   * @var \Drupal\Core\Entity\EntityLastInstalledSchemaRepositoryInterface
   */
  protected $lastInstalledSchemaRepository;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('asset');
    $this->installConfig(['asset_test']);
    $this->lastInstalledSchemaRepository = \Drupal::service('entity.last_installed_schema.repository');
    require_once dirname(__DIR__, 3) . '/asset.post_update.php';
  }

  /**
   * Returns the last installed archived field storage definition.
   *
   * @return \Drupal\Core\Field\FieldStorageDefinitionInterface
   *   The stored archived field storage definition.
   */
  protected function getStoredArchivedFieldStorageDefinition() {
    $definitions = $this->lastInstalledSchemaRepository->getLastInstalledFieldStorageDefinitions('asset');
    return $definitions['archived'];
  }

  /**
   * Returns the archived field default value from the code definition.
   *
   * @return array
   *   The default value of the archived field storage definition in code.
   */
  protected function getCodeDefaultValueLiteral() {
    $definitions = \Drupal::service('entity_field.manager')->getFieldStorageDefinitions('asset');
    return $definitions['archived']->getDefaultValueLiteral();
  }

  /**
   * Returns the pending field storage definition changes for an asset field.
   *
   * @param string $field_name
   *   The field name.
   *
   * @return int|null
   *   The change type, or NULL if no change is detected for the field.
   */
  protected function getFieldStorageDefinitionChange($field_name) {
    $change_list = \Drupal::entityDefinitionUpdateManager()->getChangeList();
    return $change_list['asset']['field_storage_definitions'][$field_name] ?? NULL;
  }

  /**
   * Test that the archived field default value is updated to FALSE.
   */
  public function testArchivedFieldDefaultValueUpdate() {

    // Confirm the archived field is installed with a FALSE default value.
    $this->assertSame([['value' => FALSE]], $this->getStoredArchivedFieldStorageDefinition()->getDefaultValueLiteral());

    // Simulate a site updated from v3, where the stored archived field
    // definition does not have the FALSE default value that is defined in
    // code.
    $storage_definition = clone $this->getStoredArchivedFieldStorageDefinition();
    $storage_definition->setDefaultValue(NULL);
    $this->lastInstalledSchemaRepository->setLastInstalledFieldStorageDefinition($storage_definition);

    // Confirm the stored default value is not FALSE before the update hook is
    // run.
    $this->assertSame([], $this->getStoredArchivedFieldStorageDefinition()->getDefaultValueLiteral());

    // Run the update hook.
    $sandbox = [];
    asset_post_update_archived_field_default_value($sandbox);

    // Confirm the stored archived field default value is now FALSE.
    $this->assertSame([['value' => FALSE]], $this->getStoredArchivedFieldStorageDefinition()->getDefaultValueLiteral());

    // Confirm the stored archived field default value matches the code
    // definition.
    $this->assertSame($this->getCodeDefaultValueLiteral(), $this->getStoredArchivedFieldStorageDefinition()->getDefaultValueLiteral());

    // Confirm the field definition update detection no longer reports that the
    // archived field needs to be updated.
    $this->assertNull($this->getFieldStorageDefinitionChange('archived'));
  }

  /**
   * Test that new assets on a fresh install are not archived by default.
   */
  public function testFreshInstallArchivedFieldDefaultValue() {

    // Confirm the stored archived field default value is FALSE.
    $this->assertSame([['value' => FALSE]], $this->getStoredArchivedFieldStorageDefinition()->getDefaultValueLiteral());

    // Create a new asset and confirm it is not archived by default.
    $asset = Asset::create([
      'type' => 'default',
      'name' => $this->randomString(),
    ]);
    $asset->save();
    $asset = Asset::load($asset->id());
    $this->assertNotNull($asset->get('archived')->value);
    $this->assertFalse((bool) $asset->get('archived')->value);
  }

  /**
   * Test that running the update hook on a correct site is idempotent.
   */
  public function testArchivedFieldUpdateOnCorrectSite() {

    // Confirm the site is already in the correct state.
    $this->assertSame([['value' => FALSE]], $this->getStoredArchivedFieldStorageDefinition()->getDefaultValueLiteral());
    $this->assertNull($this->getFieldStorageDefinitionChange('archived'));

    // Run the update hook multiple times without errors.
    $sandbox = [];
    asset_post_update_archived_field_default_value($sandbox);
    asset_post_update_archived_field_default_value($sandbox);

    // Confirm the stored archived field default value remains FALSE.
    $this->assertSame([['value' => FALSE]], $this->getStoredArchivedFieldStorageDefinition()->getDefaultValueLiteral());

    // Confirm the field definition update detection still reports no pending
    // update for the archived field.
    $this->assertNull($this->getFieldStorageDefinitionChange('archived'));
  }

}
