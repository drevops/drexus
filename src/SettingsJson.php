<?php

declare(strict_types=1);

namespace Drupal\drexus;

use Drupal\Component\Serialization\Json;

/**
 * Checks that the settings of the module can be encoded as JSON.
 */
class SettingsJson {

  /**
   * Returns the error of encoding settings of the module as JSON.
   *
   * 1 value that JSON can't hold empties drupalSettings for the whole page.
   *
   * @param array<string, mixed> $settings
   *   The settings, keyed as in drupalSettings.drexus.
   *
   * @return string|null
   *   The error, or NULL when JSON can hold the settings.
   */
  public static function error(array $settings): ?string {
    // Nest the settings as deep as drupalSettings does, because JSON encoding
    // has a depth limit.
    Json::encode(['drexus' => $settings]);

    return json_last_error() === JSON_ERROR_NONE ? NULL : json_last_error_msg();
  }

}
