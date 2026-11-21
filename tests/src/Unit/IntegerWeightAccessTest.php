<?php

namespace Drupal\Tests\islandora\Unit;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormState;
use Drupal\islandora\Plugin\views\field\IntegerWeightSelector;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Tests entity and field authorization when submitting weight changes.
 *
 * @group islandora
 */
class IntegerWeightAccessTest extends TestCase {

  /**
   * Both entity update and field edit access are required before saving.
   */
  public function testWeightAccess(): void {
    foreach ([[FALSE, TRUE], [TRUE, FALSE], [TRUE, TRUE]] as [$entity_access, $field_access]) {
      $allowed = $entity_access && $field_access;
      $field = $this->createMock(FieldItemListInterface::class);
      $field->method('access')->with('edit')->willReturn($field_access);
      $node = $this->createMock(NodeInterface::class);
      $node->method('hasField')->with('field_weight')->willReturn(TRUE);
      $node->method('access')->with('update')->willReturn($entity_access);
      $node->method('get')->with('field_weight')->willReturn($field);
      $node->expects($allowed ? $this->once() : $this->never())->method('set')->with('field_weight', 2);
      $node->expects($allowed ? $this->once() : $this->never())->method('save');
      $state = (new FormState())->setValues([
        'views_field' => 'field_weight',
        'field_weight' => [['entity' => $node, 'langcode' => NULL, 'weight' => 2]],
      ]);
      $plugin = $this->getMockBuilder(IntegerWeightSelector::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
      $form = [];
      try {
        $plugin->viewsFormSubmit($form, $state);
        $this->assertTrue($allowed);
      }
      catch (AccessDeniedHttpException $e) {
        $this->assertFalse($allowed);
      }
    }
  }

  /**
   * Read-only rows are not saved when other rows are submitted.
   */
  public function testReadOnlyRow(): void {
    $node = $this->createMock(NodeInterface::class);
    $node->expects($this->never())->method('set');
    $node->expects($this->never())->method('save');
    $state = (new FormState())->setValues([
      'views_field' => 'field_weight',
      'field_weight' => [['entity' => $node, 'langcode' => NULL]],
    ]);
    $plugin = $this->getMockBuilder(IntegerWeightSelector::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
    $form = [];
    $plugin->viewsFormSubmit($form, $state);
  }

}
