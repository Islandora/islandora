<?php

namespace Drupal\Tests\islandora\Functional;

use Drupal\Core\Form\FormStateInterface;
use Drupal\islandora\Form\AddMediaForm;
use Drupal\islandora\Form\AddChildrenForm;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Tests adjacent relationship creation and reference validation paths.
 */
#[Group('islandora')]
class RelationshipAccessTest extends IslandoraFunctionalTestBase {

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    parent::setUp();
    // The base fixture rebuilds Drupal's container after creating fields.
    $this->container = \Drupal::getContainer();
  }

  /**
   * Direct entity validation also protects added and removed relationships.
   */
  public function testReferenceValidation(): void {
    $creator = $this->drupalCreateUser([
      'access content',
      'create test_type content',
      'create test_media_type media',
      'edit own test_type content',
    ]);
    $own = $this->drupalCreateNode(['type' => 'test_type', 'uid' => $creator->id()]);
    $other = $this->drupalCreateNode(['type' => 'test_type', 'uid' => 1]);
    $manager = $this->container->get('entity_type.manager');
    $switcher = $this->container->get('account_switcher');
    $switcher->switchTo($creator);
    try {
      $this->assertTrue($own->access('update', $creator));
      foreach (['node' => 'field_member_of', 'media' => 'field_media_of'] as $type => $field) {
        $entity = $manager->getStorage($type)->create($type === 'node'
          ? ['type' => 'test_type', 'title' => 'Child']
          : ['bundle' => 'test_media_type', 'name' => 'Media']);
        $entity->set($field, $other->id());
        $this->assertCount(1, $entity->get($field)->validate());
        $entity->set($field, $own->id());
        $violations = $entity->get($field)->validate();
        $this->assertCount(0, $violations, (string) $violations);
        // Existing references may be kept during unrelated edits, but removing
        // or replacing them still requires authorization on the old parent.
        $entity->set($field, $other->id());
        $entity->save();
        $violations = $entity->get($field)->validate();
        $this->assertCount(0, $violations, (string) $violations);
        $entity->set($field, []);
        $this->assertCount(1, $entity->get($field)->validate());
        $entity->set($field, $own->id());
        $this->assertCount(1, $entity->get($field)->validate());
      }

      // Query-string defaults must not disclose an inaccessible node's title.
      $hidden = $this->drupalCreateNode(['type' => 'test_type', 'uid' => 1, 'status' => 0]);
      $request = $this->container->get('request_stack')->getCurrentRequest();
      $query = $request->query->all();
      try {
        $state = $this->createMock(FormStateInterface::class);
        foreach ([$hidden, $own] as $node) {
          $request->query->set('edit', ['field_media_of' => ['widget' => [['target_id' => $node->id()]]]]);
          $form = ['#form_id' => 'media_file_add_form', 'name' => ['widget' => [['value' => ['#default_value' => '']]]]];
          islandora_form_alter($form, $state, 'media_file_add_form');
          $expected = $node === $hidden ? '' : $node->label();
          $this->assertSame($expected, $form['name']['widget'][0]['value']['#default_value']);
          $element = islandora_add_default_image_alt_text(['alt' => ['#access' => TRUE, '#default_value' => '']], $state, []);
          $this->assertSame($expected, $element['alt']['#default_value']);
        }
      }
      finally {
        $request->query->replace($query);
      }
    }
    finally {
      $switcher->switchBack();
    }
  }

  /**
   * Legacy and wizard batches enforce selected bundle and parent access.
   */
  public function testBatchAuthorization(): void {
    $parent = $this->drupalCreateNode(['type' => 'test_type', 'uid' => 1]);
    $switcher = $this->container->get('account_switcher');
    $resolver = $this->container->get('class_resolver');
    $legacy_media = $resolver->getInstanceFromDefinition(AddMediaForm::class);
    $legacy_children = $resolver->getInstanceFromDefinition(AddChildrenForm::class);
    $media = $this->container->get('islandora.upload_media.batch_processor');
    $children = $this->container->get('islandora.upload_children.batch_processor');
    $values = [
      'node' => $parent->id(),
      'media_type' => 'test_media_type',
      'bundle' => 'test_type',
      'model' => NULL,
      'use' => [],
    ];
    $cases = [
      // No parent access.
      ['create test_type content', 'create test_media_type media'],
      // Parent access, but no selected media bundle permission.
      ['edit any test_type content', 'create test_type content'],
    ];
    foreach ($cases as $permissions) {
      $switcher->switchTo($this->drupalCreateUser($permissions));
      try {
        $context = ['results' => []];
        $calls = [
          fn() => $legacy_media->buildMediaForFile(999999, $parent->id(), 'test_media_type', [], $context),
          fn() => $legacy_children->buildNodeForFile(999999, $parent->id(), 'test_type', NULL, 'test_media_type', [], $context),
          fn() => $media->batchOperation(0, NULL, $values, $context),
          fn() => $children->batchOperation(0, NULL, $values, $context),
        ];
        foreach ($calls as $call) {
          try {
            $call();
            $this->fail('The unauthorized batch must fail before accessing the file.');
          }
          catch (AccessDeniedHttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
          }
        }
      }
      finally {
        $switcher->switchBack();
      }
    }

    // Media creation alone must not allow creation of a child node.
    $switcher->switchTo($this->drupalCreateUser(['edit any test_type content', 'create test_media_type media']));
    try {
      $context = ['results' => []];
      foreach ([
        fn() => $children->batchOperation(0, NULL, $values, $context),
        fn() => $legacy_children->buildNodeForFile(999999, $parent->id(), 'test_type', NULL, 'test_media_type', [], $context),
      ] as $call) {
        try {
          $call();
          $this->fail('Child creation requires node bundle create access.');
        }
        catch (AccessDeniedHttpException $e) {
          $this->assertSame(403, $e->getStatusCode());
        }
      }
    }
    finally {
      $switcher->switchBack();
    }
  }

}
