<?php

declare(strict_types=1);

namespace Drupal\drexus\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Drupal\drexus\AnnotationScope;
use Drupal\drexus\ContentModelGraph;
use Drupal\drexus\ContentModelReader;
use Drupal\drexus\DiagramLayout;
use Drupal\drexus\EditLinks;
use Drupal\drexus\Form\SaveLayoutForm;
use Drupal\drexus\NexusLibrary;
use Drupal\drexus\SettingsJson;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Draws the site's content model with Nexus.
 *
 * @phpstan-consistent-constructor
 */
class DiagramController extends ControllerBase {

  /**
   * The supported admin themes, with their dark mode classes on the root.
   *
   * A theme with no class has no dark mode. A theme with a class also covers
   * its sub-themes.
   */
  protected const DARK_MODE_CLASSES = [
    'claro' => [],
    // Early Drupal 11.4 releases set the Gin class.
    'default_admin' => ['dark-mode', 'gin--dark-mode'],
    'gin' => ['gin--dark-mode'],
  ];

  /**
   * The query parameter that selects the config source.
   */
  protected const SOURCE_PARAMETER = 'source';

  /**
   * The value of the query parameter that selects the sync directory.
   */
  protected const SOURCE_SYNC = 'sync';

  /**
   * The value of the query parameter that compares both sources.
   */
  protected const SOURCE_COMPARE = 'compare';

  /**
   * The query parameter that selects the depth of a bundle's diagram.
   */
  protected const DEPTH_PARAMETER = 'depth';

  /**
   * The number of references that a bundle's diagram follows by default.
   */
  protected const DEPTH_DEFAULT = 1;

  /**
   * The highest number of references that a bundle's diagram can follow.
   */
  protected const DEPTH_MAX = 3;

  /**
   * Constructs a DiagramController.
   *
   * @param \Drupal\drexus\ContentModelReader $reader
   *   The content model reader.
   * @param \Drupal\drexus\EditLinks $editLinks
   *   The links to the edit forms.
   * @param \Drupal\drexus\DiagramLayout $diagramLayout
   *   The saved layout.
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager.
   * @param string $root
   *   The Drupal root.
   */
  public function __construct(
    protected ContentModelReader $reader,
    protected EditLinks $editLinks,
    protected DiagramLayout $diagramLayout,
    protected ThemeManagerInterface $themeManager,
    protected string $root,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(ContentModelReader::class),
      $container->get(EditLinks::class),
      $container->get(DiagramLayout::class),
      $container->get('theme.manager'),
      (string) $container->getParameter('app.root'),
    );
  }

  /**
   * Renders the source switch and the diagram of the selected source.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function diagram(Request $request): array {
    $sync = $this->isSync($request);
    $compare = $this->isCompare($request);
    $compare_url = Url::fromRoute('drexus.diagram', [], ['query' => [self::SOURCE_PARAMETER => self::SOURCE_COMPARE]]);

    $build = [
      'switch' => $this->linkList('drexus-source', $this->t('Config source'), [
        'active' => $this->link($this->t('Active'), $this->fullUrl(FALSE), !$sync && !$compare),
        'sync' => $this->link($this->t('Sync'), $this->fullUrl(TRUE), $sync),
        'compare' => $this->link($this->t('Compare with sync'), $compare_url, $compare),
      ]),
    ] + $this->page();

    $config = $this->reader->read($sync);

    if ($config instanceof TranslatableMarkup) {
      $build['source'] = $this->message('error', $config);

      return $build;
    }

    $settings = [];

    if ($compare) {
      $later_config = $this->reader->read(TRUE);

      if ($later_config instanceof TranslatableMarkup) {
        $build['source'] = $this->message('error', $later_config);

        return $build;
      }

      $settings['compare'] = ['config' => $later_config, 'title' => (string) $this->t('Sync directory')];
      $build['source'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('This compares the active config with the config sync directory. The diagram marks what a config import would add, change and remove.'),
      ];
    }
    else {
      $build['source'] = $this->sourceMessage($sync);
    }

    if (!$sync && !$compare && $this->currentUser()->hasPermission('save nexus diagram layout')) {
      $build['layout'] = $this->formBuilder()->getForm(SaveLayoutForm::class);
    }

    $layout = $this->diagramLayout->load();

    if ($layout !== []) {
      // Nexus rejects a JSON array, which an array with numeric ids can become.
      $settings['layout'] = (object) $layout;
    }

    if (!$sync) {
      $settings += $this->linkSettings($config);
    }

    $build['diagram'] = $this->diagramElement($config, $this->diagramTitle($sync), $this->annotations(), $settings);

    return $build;
  }

  /**
   * Renders the diagram of 1 bundle and the bundles around it.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   * @param string $entity_type
   *   The entity type of the bundle, such as 'node'.
   * @param string $bundle
   *   The bundle.
   *
   * @return array<string, mixed>
   *   The render array.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the selected source doesn't have the bundle, or the depth is not
   *   supported.
   */
  public function bundleDiagram(Request $request, string $entity_type, string $bundle): array {
    $sync = $this->isSync($request);
    $depth = $this->depth($request);

    if ($depth === NULL || $this->reader->hasBundle($sync, $entity_type, $bundle) === FALSE) {
      throw new NotFoundHttpException();
    }

    // The other source answers with a 404 when it doesn't have the bundle, so
    // link to its full diagram.
    $source_url = fn(bool $source): Url => $source === $sync || $this->reader->hasBundle($source, $entity_type, $bundle) ? $this->bundleUrl($entity_type, $bundle, $source, $depth) : $this->fullUrl($source);

    $build = [
      'switch' => $this->linkList('drexus-source', $this->t('Config source'), [
        'active' => $this->link($this->t('Active'), $source_url(FALSE), !$sync),
        'sync' => $this->link($this->t('Sync'), $source_url(TRUE), $sync),
      ]),
    ] + $this->page(['route', 'url.query_args:' . self::DEPTH_PARAMETER]);

    $full_link = ['#type' => 'link', '#title' => $this->t('Show the full diagram'), '#url' => $this->fullUrl($sync)];
    $config = $this->reader->read($sync);

    if ($config instanceof TranslatableMarkup) {
      $build['source'] = $this->message('error', $config);
      $build['full'] = $full_link;

      return $build;
    }

    $bundle_config = $config[ContentModelReader::BUNDLE_PREFIXES[$entity_type] . $bundle] ?? NULL;

    // The source can change between the check and the read.
    if ($bundle_config === NULL) {
      throw new NotFoundHttpException();
    }

    $label = $bundle_config['name'] ?? $bundle_config['label'] ?? $bundle;
    $label = is_scalar($label) ? (string) $label : $bundle;

    $graph = new ContentModelGraph($config);
    $ids = $graph->reach($entity_type . '.' . $bundle, $depth);

    $build['#title'] = $this->t('Content model: @bundle', ['@bundle' => $label]);
    $build['source'] = $this->sourceMessage($sync);
    $build['scope'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#attributes' => ['class' => ['drexus-scope']],
      '#value' => $this->formatPlural($depth, 'This diagram shows %bundle (@type) and the bundles up to 1 reference away from it.', 'This diagram shows %bundle (@type) and the bundles up to @count references away from it.', [
        '%bundle' => $label,
        '@type' => $this->bundleTypeLabel($entity_type),
      ]),
      // Nexus draws the target of every reference, in reach or not.
      'beyond' => ['#markup' => ' ' . $this->t('A bundle farther away appears without its configured fields where one of these references it.') . ' '],
      'full' => $full_link,
    ];

    $depth_links = [];

    for ($option = 1; $option <= self::DEPTH_MAX; $option++) {
      $title = $this->formatPlural($option, '1 reference', '@count references');
      $depth_links['depth-' . $option] = $this->link($title, $this->bundleUrl($entity_type, $bundle, $sync, $option), $option === $depth);
    }

    $build['depth'] = $this->linkList('drexus-depth', $this->t('Diagram depth'), $depth_links);
    $reached_config = $graph->configOf($ids);
    $settings = $sync ? [] : $this->linkSettings($reached_config);
    $build['diagram'] = $this->diagramElement($reached_config, $this->diagramTitle($sync, $label), AnnotationScope::reduce($this->annotations(), $ids), $settings);

    return $build;
  }

  /**
   * Checks whether a request selects the sync directory.
   */
  protected function isSync(Request $request): bool {
    return $this->source($request) === self::SOURCE_SYNC;
  }

  /**
   * Checks whether a request compares the 2 sources.
   */
  protected function isCompare(Request $request): bool {
    return $this->source($request) === self::SOURCE_COMPARE;
  }

  /**
   * Returns the value of the source parameter, which can hold anything.
   */
  protected function source(Request $request): mixed {
    // InputBag::get() throws on an array value.
    return $request->query->all()[self::SOURCE_PARAMETER] ?? NULL;
  }

  /**
   * Returns the depth that a request selects, or NULL for an unsupported one.
   */
  protected function depth(Request $request): ?int {
    $value = $request->query->all()[self::DEPTH_PARAMETER] ?? (string) self::DEPTH_DEFAULT;
    $depth = array_search($value, array_map(strval(...), range(1, self::DEPTH_MAX)), TRUE);

    return $depth === FALSE ? NULL : $depth + 1;
  }

  /**
   * Returns the parts of the page that both diagrams share.
   *
   * @param string[] $contexts
   *   The cache contexts to add.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function page(array $contexts = []): array {
    return [
      '#attached' => ['library' => ['drexus/page']],
      '#cache' => [
        'contexts' => ['url.query_args:' . self::SOURCE_PARAMETER, ...$contexts],
        // No cache tag covers the config list, the files in the sync directory
        // or the data that annotation hooks read.
        'max-age' => 0,
      ],
    ];
  }

  /**
   * Returns the title of the diagram.
   *
   * @param bool $sync
   *   Whether the diagram shows the sync directory.
   * @param string|null $label
   *   The label of the bundle, or NULL for the full diagram.
   */
  protected function diagramTitle(bool $sync, ?string $label = NULL): string {
    $title = (string) $this->config('system.site')->get('name');

    if ($label !== NULL) {
      $title = sprintf('%s: %s', $label, $title);
    }

    // An exported diagram carries its title, but not the message on the page.
    // A placeholder of t() would escape the site name, and Nexus shows the
    // title as plain text.
    return $sync ? sprintf('%s: %s', $this->t('Sync'), $title) : $title;
  }

  /**
   * Returns the text that says which source the diagram shows.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function sourceMessage(bool $sync): array {
    if ($sync) {
      return $this->message('warning', $this->t('This is the config in the sync directory, not the live content model. The site uses it only after a config import.'));
    }

    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('This is the active config: the content model that the site uses now.'),
    ];
  }

  /**
   * Returns the name of the bundles of an entity type.
   */
  protected function bundleTypeLabel(string $entity_type): TranslatableMarkup {
    return match ($entity_type) {
      'node' => $this->t('content type'),
      'taxonomy_term' => $this->t('vocabulary'),
      'media' => $this->t('media type'),
      'paragraph' => $this->t('paragraph type'),
      default => $this->t('block type'),
    };
  }

  /**
   * Returns the address of the full diagram.
   */
  protected function fullUrl(bool $sync): Url {
    return Url::fromRoute('drexus.diagram', [], $this->queryOption($sync));
  }

  /**
   * Returns the address of the diagram of 1 bundle.
   */
  protected function bundleUrl(string $entity_type, string $bundle, bool $sync, int $depth): Url {
    $query = $depth === self::DEPTH_DEFAULT ? [] : [self::DEPTH_PARAMETER => $depth];

    return Url::fromRoute('drexus.bundle_diagram', ['entity_type' => $entity_type, 'bundle' => $bundle], $this->queryOption($sync, $query));
  }

  /**
   * Returns the URL options with the query of a page.
   *
   * @param bool $sync
   *   Whether the page shows the sync directory.
   * @param array<string, int> $query
   *   The other query parameters.
   *
   * @return array<string, array<string, int|string>>
   *   The options.
   */
  protected function queryOption(bool $sync, array $query = []): array {
    if ($sync) {
      $query[self::SOURCE_PARAMETER] = self::SOURCE_SYNC;
    }

    return $query === [] ? [] : ['query' => $query];
  }

  /**
   * Returns a link for a link list.
   *
   * @return array<string, mixed>
   *   The link.
   */
  protected function link(TranslatableMarkup $title, Url $url, bool $current): array {
    return ['title' => $title, 'url' => $url, 'attributes' => $current ? ['aria-current' => 'page'] : []];
  }

  /**
   * Returns a navigation element with a list of links.
   *
   * @param string $class
   *   The class of the element.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The accessible name of the element.
   * @param array<string, array<string, mixed>> $links
   *   The links.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function linkList(string $class, TranslatableMarkup $label, array $links): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'nav',
      '#attributes' => ['class' => [$class], 'aria-label' => $label],
      'links' => [
        '#theme' => 'links',
        '#links' => $links,
        '#attributes' => ['class' => ['drexus-links']],
      ],
    ];
  }

  /**
   * Returns a message in the style of the theme.
   *
   * @param string $type
   *   The message type: 'warning' or 'error'.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $text
   *   The text of the message.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function message(string $type, TranslatableMarkup $text): array {
    return [
      '#theme' => 'status_messages',
      '#message_list' => [$type => [$text]],
      '#status_headings' => [
        'warning' => $this->t('Warning message'),
        'error' => $this->t('Error message'),
      ],
    ];
  }

  /**
   * Returns the setting with the links to the edit forms of active config.
   *
   * @param array<string, array<string, mixed>> $config
   *   The config on the diagram, keyed by config name.
   *
   * @return array<string, array<string, array{url: string, label: string}>>
   *   The setting, or an empty array when the user can open no form.
   */
  protected function linkSettings(array $config): array {
    return array_filter(['links' => $this->editLinks->links(array_keys($config))]);
  }

  /**
   * Returns the element that Nexus mounts into, with its settings.
   *
   * @param array<string, array<string, mixed>> $config
   *   The content model config, keyed by config name.
   * @param string $title
   *   The title of the diagram.
   * @param array<string, array<int|string, mixed>> $annotations
   *   The annotations.
   * @param array<string, mixed> $extra
   *   The 'compare', 'layout' and 'links' settings that apply.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function diagramElement(array $config, string $title, array $annotations, array $extra): array {
    $settings = ['config' => $config, 'title' => $title, 'installCommand' => NexusLibrary::installCommand($this->root)] + $extra;

    if ($annotations !== []) {
      $settings['annotations'] = $annotations;
    }

    $dark_mode_classes = $this->darkModeClasses();

    if ($dark_mode_classes !== NULL) {
      $settings['darkModeClasses'] = $dark_mode_classes;
    }

    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'class' => ['drexus-diagram'],
        'data-drexus-diagram' => TRUE,
      ],
      '#attached' => [
        'library' => ['drexus/diagram'],
        'drupalSettings' => ['drexus' => $settings],
      ],
    ];
  }

  /**
   * Returns the annotations that modules add to the diagram.
   *
   * @return array<string, array<int|string, mixed>>
   *   The 'nodes', 'edges' and 'computed_fields' that hold items. Any other key
   *   is left out.
   *
   * @see hook_drexus_annotations_alter()
   */
  protected function annotations(): array {
    $annotations = ['nodes' => [], 'edges' => [], 'computed_fields' => []];
    $this->moduleHandler()->alter('drexus_annotations', $annotations);

    if (!is_array($annotations)) {
      return [];
    }

    $computed_fields = $annotations['computed_fields'] ?? [];

    // A list with a gap in its keys encodes as a JSON object, and Nexus skips
    // a list that is not a JSON array.
    $annotations = array_filter([
      'nodes' => $this->reindex($annotations['nodes'] ?? []),
      'edges' => $this->reindex($annotations['edges'] ?? []),
      'computed_fields' => is_array($computed_fields) ? array_filter(array_map($this->reindex(...), $computed_fields)) : [],
    ]);

    $error = SettingsJson::error(['annotations' => $annotations]);

    if ($error !== NULL) {
      $this->getLogger('drexus')->warning('The content model diagram left out the annotations of modules, because they cannot be encoded as JSON: @error', ['@error' => $error]);

      return [];
    }

    return $annotations;
  }

  /**
   * Returns the values of a list with sequential keys.
   *
   * @param mixed $list
   *   The list.
   *
   * @return array<int, mixed>
   *   The values, or an empty array when the list is not an array.
   */
  protected function reindex(mixed $list): array {
    return is_array($list) ? array_values($list) : [];
  }

  /**
   * Returns the dark mode classes of the theme that renders the page.
   *
   * @return string[]|null
   *   The classes, an empty array for a theme with no dark mode, or NULL for
   *   a theme that is not supported.
   */
  protected function darkModeClasses(): ?array {
    $theme = $this->themeManager->getActiveTheme();
    $name = $theme->getName();

    if (isset(self::DARK_MODE_CLASSES[$name])) {
      return self::DARK_MODE_CLASSES[$name];
    }

    // Base themes are listed from the nearest parent to the root.
    foreach (array_keys($theme->getBaseThemeExtensions()) as $base_name) {
      // A sub-theme of a light-only theme can add its own dark styles.
      if (!empty(self::DARK_MODE_CLASSES[$base_name])) {
        return self::DARK_MODE_CLASSES[$base_name];
      }
    }

    return NULL;
  }

}
