<?php

/**
 * @file
 * Hooks provided by the Drexus module.
 */

declare(strict_types=1);

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Alter the annotations that the content model diagram draws.
 *
 * Annotations show the parts of a site that its config leaves out, such as
 * domain events, external APIs, integration callbacks and computed fields. The
 * hook runs each time the page at /admin/reports/nexus draws a diagram, from
 * the active config or from the config sync directory. It also runs each time
 * the page of 1 bundle, such as /admin/reports/nexus/node/article, draws one.
 *
 * The array has the shape of a Nexus annotation overlay. An entity's id is its
 * entity type and bundle, such as 'node.article'. A field's id is 'field:', the
 * entity's id, a colon and the field name, such as
 * 'field:node.article:field_tags'. An edge or a computed field that names an id
 * the diagram does not have draws nothing.
 *
 * The page of 1 bundle shows only the bundles within its depth. Drexus leaves
 * out the annotations of other bundles after the hook runs, so the hook can add
 * every annotation. Nodes that connect to each other, through 'attach' or
 * edges, form a group. Drexus leaves out a group, with its edges, when it
 * connects to bundles or their fields, but to none within the depth. A group
 * that connects to no bundle stays. An edge between 2 bundles stays when 1 of
 * them is within the depth. Computed fields stay only on the bundles within the
 * depth.
 *
 * Nexus shows labels and methods as plain text, so markup in them appears as
 * written. The 'note' of a 'note' node is drawn as Markdown, with any HTML in
 * it shown as written. Don't pass HTML-escaped text, such as the result of t()
 * with '@' or '%' placeholders: 'Tom & Jerry' would show as 'Tom &amp; Jerry'.
 *
 * Every value must be an array or a scalar, and every string valid UTF-8. When
 * the annotations can't be encoded as JSON, Drexus logs a warning and draws the
 * diagram without any annotations.
 *
 * Every user with the 'view nexus content model' permission can read the
 * annotations in the page source, so leave out secrets such as API keys.
 *
 * @param array $annotations
 *   The annotations, with these keys. Any other key is ignored, including the
 *   'title' of an overlay: Drexus sets the diagram's title.
 *   - nodes: A list of nodes, each with these keys:
 *     - id: The id of the node. It must differ from every other id in the
 *       diagram, so prefix it with the module name.
 *     - kind: (optional) 'event', 'api', 'callback' or 'note'. Defaults to
 *       'event'.
 *     - label: (optional) The text in the node. Defaults to the id.
 *     - attach: (optional) The id of a node to draw an edge from.
 *     - method: (optional) A second line of text, such as an HTTP method.
 *     - note: (optional) The text of a note badge on the node, or the body of a
 *       'note' node.
 *   - edges: A list of edges, each with these keys:
 *     - from: The id of the node where the edge starts.
 *     - to: The id of the node where the edge ends.
 *     - label: (optional) The text on the edge.
 *   - computed_fields: Lists of computed fields, keyed by the id of the entity
 *     that they belong to. Each field has these keys:
 *     - name: The machine name of the field. It must differ from every other
 *       field name of the entity.
 *     - label: (optional) The label of the field. Defaults to the name.
 *
 * @see https://github.com/drevops/nexus/blob/main/docs/annotations.md
 */
function hook_drexus_annotations_alter(array &$annotations): void {
  $annotations['nodes'][] = [
    'id' => 'mymodule_article_published',
    'kind' => 'event',
    'label' => 'Article published',
    'attach' => 'node.article',
  ];
  $annotations['nodes'][] = [
    'id' => 'mymodule_newsletter_api',
    'kind' => 'api',
    'label' => 'Newsletter API',
    'method' => 'POST',
    'note' => 'Sends each new article to subscribers.',
  ];

  $annotations['edges'][] = [
    'from' => 'mymodule_article_published',
    'to' => 'mymodule_newsletter_api',
    'label' => 'notifies',
  ];

  $annotations['computed_fields']['node.article'][] = [
    'name' => 'mymodule_reading_time',
    'label' => 'Reading time',
  ];
}

/**
 * @} End of "addtogroup hooks".
 */
