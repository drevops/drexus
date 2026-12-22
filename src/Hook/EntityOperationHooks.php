<?php

declare(strict_types=1);

namespace Drupal\drexus\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\drexus\ContentModelReader;

/**
 * Links each bundle to its own diagram.
 */
class EntityOperationHooks {

  use StringTranslationTrait;

  public function __construct(
    protected AccountInterface $currentUser,
  ) {}

  /**
   * Implements hook_entity_operation().
   *
   * @return array<string, array<string, mixed>>
   *   The operations.
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity, ?CacheableMetadata $cacheability = NULL): array {
    $entity_type = $entity->getEntityType()->getBundleOf();

    if ($entity_type === NULL || !isset(ContentModelReader::BUNDLE_PREFIXES[$entity_type])) {
      return [];
    }

    $access = AccessResult::allowedIfHasPermission($this->currentUser, 'view nexus content model');
    $cacheability?->addCacheableDependency($access);

    if (!$access->isAllowed()) {
      return [];
    }

    return [
      'drexus-diagram' => [
        'title' => $this->t('Content model'),
        'weight' => 30,
        'url' => Url::fromRoute('drexus.bundle_diagram', ['entity_type' => $entity_type, 'bundle' => $entity->id()], [
          'attributes' => ['aria-label' => $this->t('Content model of @label', ['@label' => $entity->label()])],
        ]),
      ],
    ];
  }

}
