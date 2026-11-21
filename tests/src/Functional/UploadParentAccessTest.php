<?php

namespace Drupal\Tests\islandora\Functional;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tests parent authorization for relationship creation routes and batches.
 */
#[Group('islandora')]
class UploadParentAccessTest extends IslandoraFunctionalTestBase {

  /**
   * Creators may only use relationship pages on parents they can update.
   */
  public function testParentRouteAccess(): void {
    $creator = $this->drupalCreateUser([
      'access content',
      'create test_type content',
      'create test_media_type media',
      'edit own test_type content',
    ]);
    $own = $this->drupalCreateNode(['type' => 'test_type', 'uid' => $creator->id()]);
    $other = $this->drupalCreateNode(['type' => 'test_type', 'uid' => 1]);
    $paths = ['members/add', 'media/add', 'members/upload/type_selection', 'media/upload/type_selection'];
    $this->drupalLogin($creator);
    foreach ($paths as $path) {
      $this->drupalGet("node/{$other->id()}/$path");
      $this->assertSession()->statusCodeEquals(403);
      $this->drupalGet("node/{$own->id()}/$path");
      $this->assertSession()->statusCodeEquals(200);
      // Repeat after an allowed response to exercise access caching.
      $this->drupalGet("node/{$other->id()}/$path");
      $this->assertSession()->statusCodeEquals(403);
      $this->drupalGet("node/999999/$path");
      $this->assertSession()->statusCodeEquals(404);
    }

    // Parent update permission alone must not grant creation permission.
    $editor = $this->drupalCreateUser(['access content', 'edit any test_type content']);
    $this->drupalLogin($editor);
    foreach ($paths as $path) {
      $this->drupalGet("node/{$other->id()}/$path");
      $this->assertSession()->statusCodeEquals(403);
    }
  }

  /**
   * Batch execution checks current access before any entity creation.
   */
  public function testBatchParentAccess(): void {
    $creator = $this->drupalCreateUser([
      'create test_type content',
      'create test_media_type media',
    ]);
    $parent = $this->drupalCreateNode(['type' => 'test_type', 'uid' => 1]);
    $manager = $this->container->get('entity_type.manager');
    $counts = [];
    foreach (['node', 'media'] as $type) {
      $counts[$type] = $manager->getStorage($type)->getQuery()->accessCheck(FALSE)->count()->execute();
    }
    $switcher = $this->container->get('account_switcher');
    $switcher->switchTo($creator);
    try {
      foreach (['islandora.upload_children.batch_processor', 'islandora.upload_media.batch_processor'] as $service) {
        $processor = $this->container->get($service);
        $context = ['results' => []];
        try {
          $processor->batchOperation(0, NULL, ['node' => $parent->id()], $context);
          $this->fail('A creator without parent update access must be denied.');
        }
        catch (AccessDeniedHttpException $e) {
          $this->assertSame(403, $e->getStatusCode());
        }
        try {
          $processor->batchOperation(0, NULL, ['node' => 999999], $context);
          $this->fail('A missing parent must be rejected.');
        }
        catch (NotFoundHttpException $e) {
          $this->assertSame(404, $e->getStatusCode());
        }
        $this->assertSame([], $context['results']);
      }
    }
    finally {
      $switcher->switchBack();
    }
    foreach ($counts as $type => $count) {
      $this->assertEquals($count, $manager->getStorage($type)->getQuery()->accessCheck(FALSE)->count()->execute());
    }

    // Authorized parent editors can still create both children and media.
    $editor = $this->drupalCreateUser([
      'edit any test_type content',
      'create test_type content',
      'create test_media_type media',
    ]);
    $switcher->switchTo($editor);
    try {
      $values = [
        'node' => $parent->id(),
        'media_type' => 'test_media_type',
        'bundle' => 'test_type',
        'model' => NULL,
        'use' => [],
      ];
      foreach (['islandora.upload_children.batch_processor', 'islandora.upload_media.batch_processor'] as $service) {
        $context = ['results' => []];
        $this->container->get($service)->batchOperation(0, NULL, $values, $context);
        $this->assertSame(1, $context['results']['count']);
      }
    }
    finally {
      $switcher->switchBack();
    }
    $children = $manager->getStorage('node')->loadByProperties(['field_member_of' => $parent->id()]);
    $this->assertCount(1, $children);
    $child = reset($children);
    $this->assertCount(1, $manager->getStorage('media')->loadByProperties(['field_media_of' => $child->id()]));
    $this->assertCount(1, $manager->getStorage('media')->loadByProperties(['field_media_of' => $parent->id()]));
  }

}
