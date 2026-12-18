<?php

namespace Drupal\islandora\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;

/**
 * Requires update access when changing Islandora parent relationships.
 *
 * @Constraint(
 *   id = "IslandoraParentUpdateAccess",
 *   label = @Translation("Islandora parent update access", context = "Validation")
 * )
 */
class ParentUpdateAccessConstraint extends Constraint {

  /**
   * The violation message.
   *
   * @var string
   */
  public $message = 'You do not have permission to change this parent relationship.';

}
