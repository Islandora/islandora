<?php

namespace Drupal\Tests\islandora\Functional;

use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests indexing and de-indexing in hooks with pre-configured actions.
 */
#[Group('islandora')]
class DerivativeReactionTest extends IslandoraFunctionalTestBase {

  /**
   * Node to hold the media.
   *
   * @var \Drupal\node\NodeInterface
   */
  protected $node;

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    parent::setUp();

    $this->node = $this->container->get('entity_type.manager')->getStorage('node')->create([
      'type' => 'test_type',
      'title' => 'Test Node',
    ]);
    $this->node->save();
  }

  /**
   * Tests executing derivative reactions.
   */
  public function testExecuteDerivativeReaction() {
    // Create a test user.
    $account = $this->drupalCreateUser([
      'bypass node access',
      'administer contexts',
      'administer actions',
      'create media',
      'update media',
    ]);
    $this->drupalLogin($account);

    $this->createContext('Test', 'test');
    $this->addPresetReaction('test', 'derivative', 'hello_world');

    // Create a new media.
    $values = [
      'name[0][value]' => 'Test Media',
      'files[field_media_file_0]' => __DIR__ . '/../../fixtures/test_file.txt',
      'field_media_of[0][target_id]' => 'Test Node',
    ];
    $this->drupalGet('media/add/' . $this->testMediaType->id());
    $this->submitForm($values, 'Save');

    // field_media_of is set and there's a file, so derivatives should fire.
    $this->assertSession()->pageTextContains("Hello World!");

    // Change media but not file, so derivatives should not fire.
    $values = [
      'name[0][value]' => 'Test Media Changed',
    ];
    $this->postEntityEditForm($this->getUrl(), $values, 'Save');
    $media_url = $this->getUrl();
    $this->assertSession()->pageTextNotContains("Hello World!");

    // Change the file, so derivatives should fire again.
    $values = [
      'files[field_media_file_0]' => __DIR__ . '/../../fixtures/test_file2.txt',
    ];
    $this->drupalGet($media_url . '/edit');
    $this->getSession()->getPage()->pressButton('Remove');
    $this->getSession()->getPage()->fillField('files[field_media_file_0]', __DIR__ . '/../../fixtures/test_file2.txt');
    $this->getSession()->getPage()->pressButton('Save');
    $this->assertSession()->pageTextContains("Hello World!");
  }

  /**
   * Tests that changing only an image's alt text does not fire derivatives.
   */
  public function testAltTextChangeDoesNotFireDerivatives() {
    // Alt text is stored in the source field of image media, so it can change
    // while the file stays the same.
    $image_type = $this->createMediaType('image', ['id' => 'test_image_type']);
    $this->createEntityReferenceField('media', $image_type->id(), 'field_media_of', 'Media Of', 'node', 'default', [], 2);
    $source_field = $image_type->getSource()->getSourceFieldDefinition($image_type)->getName();

    $account = $this->drupalCreateUser([
      'bypass node access',
      'administer contexts',
      'administer actions',
      'create media',
      'update media',
      'update any media',
    ]);
    $this->drupalLogin($account);

    $this->createContext('Test', 'test');
    $this->addPresetReaction('test', 'derivative', 'hello_world');

    $files = [];
    foreach (array_slice($this->getTestFiles('image'), 0, 2) as $image) {
      $file = File::create(['uri' => $image->uri, 'uid' => $account->id()]);
      $file->setPermanent();
      $file->save();
      $files[] = $file;
    }

    $media = Media::create([
      'bundle' => $image_type->id(),
      'name' => 'Test Image',
      'uid' => $account->id(),
      $source_field => ['target_id' => $files[0]->id(), 'alt' => 'Original alt text'],
      'field_media_of' => ['target_id' => $this->node->id()],
    ]);
    $media->save();
    $edit_url = $media->toUrl('edit-form');

    // Change the alt text but not the file, so derivatives should not fire.
    $this->drupalGet($edit_url);
    $this->submitForm(["{$source_field}[0][alt]" => 'Updated alt text'], 'Save');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextNotContains('Hello World!');

    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    $storage->resetCache([$media->id()]);
    $media = $storage->load($media->id());
    $this->assertSame('Updated alt text', $media->get($source_field)->alt);
    $this->assertEquals($files[0]->id(), $media->get($source_field)->target_id);

    // Change the file but not the alt text, so derivatives should fire.
    $this->drupalGet($edit_url);
    $this->getSession()->getPage()->pressButton('Remove');
    $this->getSession()->getPage()->attachFileToField("files[{$source_field}_0]", $this->container->get('file_system')->realpath($files[1]->getFileUri()));
    $this->getSession()->getPage()->pressButton('Upload');
    $this->submitForm(["{$source_field}[0][alt]" => 'Updated alt text'], 'Save');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Hello World!');
  }

}
