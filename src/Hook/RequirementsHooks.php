<?php

declare(strict_types=1);

namespace Drupal\drexus\Hook;

use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reports whether the Nexus library is installed.
 */
class RequirementsHooks {

  use StringTranslationTrait;

  /**
   * The path of the Nexus embed script, relative to the Drupal root.
   */
  protected const LIBRARY_PATH = 'libraries/nexus/dist/nexus.js';

  public function __construct(
    #[Autowire(param: 'app.root')]
    protected string $root,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   *
   * @return array<string, array<string, mixed>>
   *   The requirements.
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    $requirement = [
      'title' => $this->t('Nexus library'),
    ];

    if (is_file($this->root . '/' . self::LIBRARY_PATH)) {
      $requirement['value'] = $this->t('Installed');
      $requirement['severity'] = RequirementSeverity::OK;
    }
    else {
      $requirement['value'] = $this->t('Not installed');
      $requirement['description'] = $this->t('The content model diagram needs the Nexus library at %path. Extract a <a href=":url">Nexus release</a> archive into the %dir directory.', [
        '%path' => '/' . self::LIBRARY_PATH,
        '%dir' => '/libraries/nexus',
        ':url' => 'https://github.com/drevops/nexus/releases',
      ]);
      $requirement['severity'] = RequirementSeverity::Warning;
    }

    return ['drexus_nexus_library' => $requirement];
  }

}
