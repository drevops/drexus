<?php

declare(strict_types=1);

namespace Drupal\drexus;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\field\FieldConfigInterface;

/**
 * Links the bundles and fields of the active config to their edit forms.
 */
class EditLinks {

  use StringTranslationTrait;

  /**
   * Constructs an EditLinks.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(protected EntityTypeManagerInterface $entityTypeManager) {}

  /**
   * Returns the links to the forms that the current user can open.
   *
   * @param string[] $names
   *   The names of the active config to link.
   *
   * @return array<string, array{url: string, label: string}>
   *   The links, keyed by the id that Nexus gives the bundle or field.
   */
  public function links(array $names): array {
    $links = [];

    foreach (ContentModelReader::BUNDLE_PREFIXES as $entity_type => $prefix) {
      $bundle_entity_type = $this->entityTypeManager->getDefinition($entity_type, FALSE)?->getBundleEntityType();

      if ($bundle_entity_type === NULL) {
        continue;
      }

      $label = $this->t('Edit @type', ['@type' => $this->entityTypeManager->getDefinition($bundle_entity_type)->getSingularLabel()]);

      foreach ($this->load($bundle_entity_type, $prefix, $names) as $bundle => $entity) {
        $links[$entity_type . '.' . $bundle] = $this->link($entity, 'edit-form', $label);
      }
    }

    foreach ($this->load('field_config', ContentModelReader::FIELD_PREFIX, $names) as $field) {
      if ($field instanceof FieldConfigInterface) {
        $entity_type = $field->getTargetEntityTypeId();
        $id = sprintf('field:%s.%s:%s', $entity_type, $field->getTargetBundle(), $field->getName());
        $links[$id] = $this->link($field, $entity_type . '-field-edit-form', $this->t('Edit field settings'));
      }
    }

    return array_filter($links);
  }

  /**
   * Loads the config entities whose config names have a prefix.
   *
   * @param string $entity_type
   *   The type of the config entities.
   * @param string $prefix
   *   The config name prefix of the type.
   * @param string[] $names
   *   The config names.
   *
   * @return array<int|string, \Drupal\Core\Entity\EntityInterface>
   *   The entities, keyed by id.
   */
  protected function load(string $entity_type, string $prefix, array $names): array {
    $names = array_filter($names, static fn(string $name): bool => str_starts_with($name, $prefix));

    // Config of an uninstalled module can stay behind.
    if ($names === [] || !$this->entityTypeManager->hasDefinition($entity_type)) {
      return [];
    }

    $ids = array_map(static fn(string $name): string => substr($name, strlen($prefix)), array_values($names));

    return $this->entityTypeManager->getStorage($entity_type)->loadMultiple($ids);
  }

  /**
   * Returns the link to a form of an entity.
   *
   * @return array{url: string, label: string}|null
   *   The link, or NULL when the entity has no such form or the current user
   *   can't open it.
   */
  protected function link(EntityInterface $entity, string $template, TranslatableMarkup $label): ?array {
    if (!$entity->hasLinkTemplate($template)) {
      return NULL;
    }

    $url = $entity->toUrl($template);

    if (!$url->access()) {
      return NULL;
    }

    return ['url' => $url->toString(TRUE)->getGeneratedUrl(), 'label' => (string) $label];
  }

}
