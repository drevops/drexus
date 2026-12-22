<?php

declare(strict_types=1);

namespace Drupal\drexus_test\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Adds annotations to the content model diagram.
 */
class DrexusTestHooks {

  /**
   * Implements hook_drexus_annotations_alter().
   *
   * @param array<string, mixed> $annotations
   *   The annotations.
   */
  #[Hook('drexus_annotations_alter')]
  public function drexusAnnotationsAlter(array &$annotations): void {
    $annotations['title'] = 'Overlay title';

    $annotations['nodes'][] = [
      'id' => 'drexus_test_article_published',
      'kind' => 'event',
      'label' => 'Article published',
      'attach' => 'node.article',
    ];
    $annotations['nodes'][] = [
      'id' => 'drexus_test_newsletter_api',
      'kind' => 'api',
      'label' => 'Newsletter API',
      'method' => 'POST',
    ];
    $annotations['nodes'][] = [
      'id' => 'drexus_test_note',
      'kind' => 'note',
      'note' => 'Sent **daily** <img src="x" onerror="window.drexusTestInjected = true">',
    ];

    $annotations['edges'][] = [
      'from' => 'drexus_test_article_published',
      'to' => 'drexus_test_newsletter_api',
      'label' => 'notifies',
    ];

    $annotations['computed_fields']['node.article'][] = [
      'name' => 'drexus_test_reading_time',
      'label' => 'Reading time',
    ];
  }

}
