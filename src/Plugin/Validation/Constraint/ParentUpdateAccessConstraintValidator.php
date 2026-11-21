<?php

namespace Drupal\islandora\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates changed parent references in entity forms and validated APIs.
 */
class ParentUpdateAccessConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  /**
   * Constructs the validator.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected AccountInterface $account,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static($container->get('entity_type.manager'), $container->get('current_user'));
  }

  /**
   * {@inheritdoc}
   */
  public function validate($items, Constraint $constraint): void {
    $entity = $items->getEntity();
    $original = $entity->isNew() ? NULL : $this->entityTypeManager
      ->getStorage($entity->getEntityTypeId())->loadUnchanged($entity->id());
    $langcode = $entity->language()->getId();
    if ($original && $original->hasTranslation($langcode)) {
      $original = $original->getTranslation($langcode);
    }
    $field_name = $items->getName();
    $previous = $original && $original->hasField($field_name)
      ? array_column($original->get($field_name)->getValue(), 'target_id') : [];
    $current = array_filter(array_column($items->getValue(), 'target_id'), static fn($id) => $id !== NULL && $id !== '');
    // Unchanged relationships must not prevent unrelated content edits.
    $changed = array_unique(array_merge(array_diff($current, $previous), array_diff($previous, $current)));
    foreach ($changed as $id) {
      $parent = $this->entityTypeManager->getStorage('node')->load($id);
      if (!$parent || !$parent->access('update', $this->account)) {
        $this->context->addViolation($constraint->message);
        return;
      }
    }
  }

}
