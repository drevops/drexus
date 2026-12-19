<?php

declare(strict_types=1);

namespace Drupal\drexus\Controller;

use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Draws the site's content model with Nexus.
 */
class DiagramController extends ControllerBase {

  /**
   * The config name prefixes that the Nexus parser reads.
   */
  protected const PREFIXES = [
    'node.type.',
    'taxonomy.vocabulary.',
    'media.type.',
    'paragraphs.paragraphs_type.',
    'block_content.type.',
    'field.storage.',
    'field.field.',
  ];

  public function __construct(
    #[Autowire(service: 'config.storage')]
    protected StorageInterface $activeStorage,
  ) {}

  /**
   * Renders the element that Nexus mounts into, with the model config.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function diagram(): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'class' => ['drexus-diagram'],
        'data-drexus-diagram' => TRUE,
      ],
      '#attached' => [
        'library' => ['drexus/diagram'],
        'drupalSettings' => [
          'drexus' => [
            'config' => $this->modelConfig(),
            'title' => $this->config('system.site')->get('name'),
          ],
        ],
      ],
      // Adding a bundle or a field changes the config list, which no cache
      // tag covers.
      '#cache' => [
        'max-age' => 0,
      ],
    ];
  }

  /**
   * Returns the active content model config, keyed by config name.
   *
   * @return array<string, array<string, mixed>>
   *   The config data, keyed by config name.
   */
  protected function modelConfig(): array {
    $config = [];

    foreach (self::PREFIXES as $prefix) {
      $names = $this->activeStorage->listAll($prefix);

      if ($names === []) {
        continue;
      }

      $config += $this->activeStorage->readMultiple($names);
    }

    return $config;
  }

}
