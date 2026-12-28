<div align="center">
  <a href="https://www.drupal.org/project/drexus" rel="noopener">
  <img width=200px height=200px src="logo.png" alt="Drexus logo"></a>
</div>

<h1 align="center">Drexus</h1>

<div align="center">

Bring Nexus content model diagrams into your Drupal site

[![GitHub Issues](https://img.shields.io/github/issues/drevops/drexus.svg)](https://github.com/drevops/drexus/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/drexus.svg)](https://github.com/drevops/drexus/pulls)
[![Build, test and deploy](https://github.com/drevops/drexus/actions/workflows/test.yml/badge.svg)](https://github.com/drevops/drexus/actions/workflows/test.yml)
[![codecov](https://codecov.io/gh/drevops/drexus/graph/badge.svg)](https://codecov.io/gh/drevops/drexus)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/drevops/drexus)
![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-orange.svg)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/drevops/drexus/badge)](https://scorecard.dev/viewer/?uri=github.com/drevops/drexus)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/18522/badge)](https://www.bestpractices.dev/projects/18522)

![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4.svg)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4.svg)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4.svg)
![Drupal 11.4+](https://img.shields.io/badge/Drupal-11.4%2B-006AA9.svg)
![Drupal 12](https://img.shields.io/badge/Drupal-12-004B7A.svg)

</div>

---

![The Content model page, where Drexus draws a site's content types, vocabulary, media types, block type and user as 1 diagram](screenshot.png)

**Drexus** draws your Drupal site's content model as a diagram on an administration page. It's for site builders and developers who need to see how the site's bundles, fields and references connect. Drexus reads the site's active configuration or its config sync directory, and passes the config to [Nexus](https://github.com/drevops/nexus), which draws every bundle, field and reference on 1 canvas.

## Features

- **Live content model** - Shows the bundles and fields the site has at the moment you open the page, with nothing to export first.
- **Pending content model** - Draws the config in the sync directory too, so you can check a model before you import it.
- **Comparison with sync** - Marks what a config import would add, change and remove.
- **Every bundle type** - Covers content types, vocabularies, media types, paragraph types and block types with their fields, and the fields of user accounts.
- **Reference map** - Draws each entity reference field as a line between bundles, so you can follow how content links together.
- **Diagram of 1 bundle** - Opens a bundle with only the bundles around it, from a link in the lists of content types, vocabularies, media types, paragraph types and block types.
- **Edit links** - Links each bundle and field to its edit form in Drupal, when you have access to the form.
- **Saved layout** - Keeps your arrangement of the diagram on the site, for everyone who can view it.
- **Annotations from modules** - Draws the events, APIs, callbacks and computed fields that your modules add through a hook.
- **Dark mode** - Matches the light or dark mode of a [supported admin theme](#dark-mode).
- **Library install command** - Downloads the pinned Nexus release and checks its checksum before it extracts the files.
- **Restricted access** - Shows the diagram only to roles that you grant its permission, because it reveals the site's structure.
- **Drawn in the browser** - Keeps the configuration on the page, with no request to an outside service.

## Installation

```bash
composer require drupal/drexus
drush pm:install drexus
```

## Post-installation

1. Install the Nexus library with `drush drexus:install-library` or `vendor/bin/dr drexus:install-library`. Use Composer instead when your site deploys from `composer.lock`. [Install the Nexus library](#install-the-nexus-library) describes both, and how to install Nexus by hand.
2. Grant the **View the content model diagram** permission to the roles that need the diagram, at `/admin/people/permissions`.
3. Open **Reports > Content model** at `/admin/reports/nexus`.

Drexus has no settings page. Check the library at **Reports > Status report**, at `/admin/reports/status`. It warns when `nexus.js` or `nexus.css` is missing, or when the installed Nexus is older than 1.3.0.

### Install the Nexus library

Drexus loads Nexus from `/libraries/nexus/dist/nexus.js` and doesn't ship it. Pick the method that matches how your site deploys:

- If your site deploys from `composer.lock`, [install Nexus with Composer](#install-with-composer). This is the recommended method, because `composer.lock` then pins the release.
- For any other site, [install Nexus with Drush](#install-with-drush). Composer doesn't track a library that Drush downloads, so run the command on each copy of the site.

#### Install with Drush

The command installs Nexus 1.3.0, the release that this version of Drexus pins. It downloads the archive from GitHub over HTTPS and extracts it only when its SHA-256 checksum matches the one in the module. To install the library:

```bash
drush drexus:install-library
```

Drush has this command in version 13.7 and later releases of Drush 13. With any other Drush version, or with no Drush, use `dr`, the command-line tool in Drupal core:

```bash
vendor/bin/dr drexus:install-library
```

When `libraries/nexus` already exists, the command stops and leaves it as it is. To replace the whole directory, add the `--replace` option, which both tools take. Then rebuild the caches so browsers load the new files:

```bash
drush drexus:install-library --replace
drush cache:rebuild
```

When the installation fails, the command prints the reason, exits with an error code and keeps the existing library. If the existing library can't be moved back into place, the message names the directory that holds it. A warning after a successful installation names temporary files that you need to delete by hand.

In a script that runs on every deploy, always pass `--replace`, because the command exits with an error when the library exists. The option is safe to repeat: the old library stays when a replacement fails.

Run the command as a system user that can write to `libraries`, or to the docroot when `libraries` doesn't exist yet. That system user owns the new files, and every other user can read them.

#### Install with Composer

Composer puts the library where your `composer.json` maps `type:drupal-library`. A project made from `drupal/recommended-project` maps it to `web/libraries/{$name}`.

1. Add this entry to the `repositories` list in your site's `composer.json`:

    ```json
    {
        "type": "package",
        "package": {
            "name": "drevops/nexus",
            "version": "1.3.0",
            "type": "drupal-library",
            "dist": {
                "type": "tar",
                "url": "https://github.com/drevops/nexus/releases/download/1.3.0/nexus-1.3.0.tar.gz",
                "shasum": "cb5ee0eb79e8f020bfccc09866fb88c495295c4e"
            }
        }
    }
    ```

    Composer installs the archive only when its SHA-1 sum matches `shasum`.

2. Require the library:

    ```bash
    composer require drevops/nexus:1.3.0
    ```

    Confirm that `libraries/nexus/dist/nexus.js` exists in your docroot.

#### Install by hand

1. Download `nexus-1.3.0.tar.gz` from [Nexus releases](https://github.com/drevops/nexus/releases).
2. Print the SHA-256 checksum of the archive:

    ```bash
    shasum -a 256 nexus-1.3.0.tar.gz
    ```

    Confirm that the checksum is `dedd5aee0275423c9665922dddc2abb550110d34a2b1e5da5c5e82436087dc5f`. If it differs, delete the archive and stop.

3. If your docroot already has a `libraries/nexus` directory, delete it.
4. Extract the archive into `libraries/nexus` in your docroot.

    Confirm that `libraries/nexus/dist/nexus.js` exists. If you replaced an older library, rebuild the caches with `drush cache:rebuild`.

## Config source

The diagram shows the content model from 1 of 2 config sources, or compares them. Pick what to draw with the links on the page:

| Link                  | What the diagram shows                                            | Address                               |
|-----------------------|-------------------------------------------------------------------|---------------------------------------|
| **Active**            | The content model that the site uses now. This is the default     | `/admin/reports/nexus`                |
| **Sync**              | The config in the sync directory, which a config import would use | `/admin/reports/nexus?source=sync`    |
| **Compare with sync** | What a config import would add, change and remove                 | `/admin/reports/nexus?source=compare` |

For **Sync**, a warning on the page says that the model isn't live, and the diagram's title starts with "Sync:". All 3 links need the same permission, **View the content model diagram**.

Drexus shows an error message in place of the **Active** diagram and the comparison in these cases:

- The site has no content types, vocabularies, media types, paragraph types or block types.
- A content model config object is empty or corrupt, or holds a value that JSON can't hold, such as text with invalid UTF-8. The message names the object, and the site log has the error.

Drexus shows an error message in place of the **Sync** diagram and the comparison in these cases:

- The site has no `$settings['config_sync_directory']` in `settings.php`.
- The sync directory is missing, unreadable or has no content types, vocabularies, media types, paragraph types or block types.
- A content model file is empty, can't be read or holds a value that JSON can't hold. The message names the file, and the site log has the error.

Drexus reads the files as they are. Modules such as Config Split can change the config during an import, and the diagram doesn't show those changes.

### Compare with sync

Before a config import, open **Compare with sync** to see what the import would do to the content model. The diagram marks each bundle, field and reference that the import would add, change or remove. The **Changes** panel lists them by bundle. When both sources hold the same model, the panel says **No changes**.

To return to the plain diagram of the active config, click **Stop comparing**.

## Diagram of 1 bundle

On a large site, open the diagram of 1 bundle to see what it connects to. In the list of content types, vocabularies, media types, paragraph types or block types, open the bundle's operations and select **Content model**. The link appears only if you have the **View the content model diagram** permission.

The diagram shows the bundle and the bundles 1 reference away from it, in both directions. To go further, use the **2 references** and **3 references** links on the page. **Show the full diagram** leads back to every bundle.

The address holds the entity type, the bundle, the depth and the [config source](#config-source), which is **Active** or **Sync**:

| Address                                               | What the diagram shows                                              |
|-------------------------------------------------------|---------------------------------------------------------------------|
| `/admin/reports/nexus/node/article`                   | The `article` content type and the bundles 1 reference away         |
| `/admin/reports/nexus/node/article?depth=3`           | The `article` content type and the bundles up to 3 references away  |
| `/admin/reports/nexus/taxonomy_term/tags?source=sync` | The `tags` vocabulary and the bundles 1 reference away, in **Sync** |

The entity type is `node`, `taxonomy_term`, `media`, `paragraph` or `block_content`. The depth is `1`, `2` or `3`. Drupal answers any other depth, or a bundle that the source doesn't have, with a "Page not found" error. When the other source doesn't have the bundle, its **Active** or **Sync** link opens the full diagram.

References work as in the full diagram, with these details:

- A reference field with no target bundles can point at any bundle of its type. Nexus draws it to an "Any" box, and Drexus doesn't follow it in either direction.
- A Paragraphs field can exclude the paragraph types in its list. Drexus follows it to every other paragraph type.
- A reference can lead to a bundle beyond the depth. Nexus draws that bundle under a label made from its machine name, without its configured fields.

## Edit links

To open the Drupal form of a bundle or field from the diagram:

1. Click **Edit** in the diagram's toolbar.
2. Click the bundle or field. The **Inspector** panel opens with a link at the top, such as **Edit content type** or **Edit field settings**.
3. Click the link. The form opens in a new tab.

The link appears only when you have access to the form. Field forms also need the Field UI module. The links edit the active config, so the **Sync** diagram has none. During a comparison, Nexus turns **Edit** off until you click **Stop comparing**.

Editing the diagram itself leaves the site as it is. Only the Drupal form changes the content model.

## Saved layout

Nexus arranges the diagram by itself. To keep your own arrangement, you need the **Save the content model diagram layout** and **View the content model diagram** permissions:

1. Open the **Active** diagram and click **Edit** in its toolbar.
2. Drag the bundles and fields to where you want them.
3. Click **Save layout** above the diagram. The page reloads with a message that the layout has been saved.

The saved layout applies to everyone who views the **Active** or **Sync** diagram. A comparison starts from it too, but Nexus rearranges the diagram when the import would add a field to an existing bundle. The [diagram of 1 bundle](#diagram-of-1-bundle) keeps the arrangement of Nexus. When the content model changes, Nexus finds a place for each new bundle and field, and the others stay where you saved them.

To return to the arrangement of Nexus, click **Reset layout** and confirm. Drexus stores the layout in the site's database, so a config export leaves it out. Uninstalling Drexus deletes it.

## Dark mode

On a supported admin theme, the diagram matches the light or dark mode of the page. Drexus supports these admin themes:

| Admin theme                               | Diagram                               |
|-------------------------------------------|---------------------------------------|
| Claro                                     | Light, because Claro has no dark mode |
| Default Admin, the theme in Drupal core   | Follows the theme's dark mode setting |
| [Gin](https://www.drupal.org/project/gin) | Follows the theme's dark mode setting |

Sub-themes of Default Admin and Gin work the same way. On a supported theme, the page's mode replaces the theme that you picked in Nexus on an earlier visit. When the mode changes, reload the page to update the diagram.

On any other theme, Nexus uses the theme saved in your browser or your system theme. Drupal shows your admin theme only if your role has the **View the administration theme** permission.

## Annotations

Configuration leaves out parts of a site such as domain events, external APIs, integration callbacks and computed fields. A module can add them to the diagram with `hook_drexus_annotations_alter()`. This example draws an external API with a line from the `article` content type:

```php
function mymodule_drexus_annotations_alter(array &$annotations): void {
  $annotations['nodes'][] = [
    'id' => 'mymodule_newsletter_api',
    'kind' => 'api',
    'label' => 'Newsletter API',
    'attach' => 'node.article',
  ];
}
```

The array takes the `nodes`, `edges` and `computed_fields` of a [Nexus annotation overlay](https://github.com/drevops/nexus/blob/main/docs/annotations.md). Drexus ignores the overlay's `title`, because it sets the diagram's title from the site name. [drexus.api.php](drexus.api.php) lists every key, with an example of nodes, edges and computed fields.

On the [diagram of 1 bundle](#diagram-of-1-bundle), Drexus leaves out the annotations that connect only to bundles beyond the depth.

## Additional requirements

- Drupal 11.4 or later, or Drupal 12.
- [Nexus](https://github.com/drevops/nexus) - The JavaScript library that draws the diagram, installed in `libraries/nexus`.

## Recommended modules

None.

## Similar projects

- [Content Model & Site Documentation](https://www.drupal.org/project/content_model_documentation) - Adds field documentation and Mermaid diagrams from a CDN, where Drexus draws the whole model on 1 canvas with no outside request.
- [Entity Relationship Diagrams](https://www.drupal.org/project/erd) - Draws entity references with JavaScript from a CDN, where Drexus loads Nexus from your site's `libraries` directory.
- [Entity relationship diagram](https://www.drupal.org/project/entity_relationship_diagram) - Renders a PNG through Graphviz on Drupal 9 and 10, where Drexus draws an interactive diagram in the browser.
- [Structure Map](https://www.drupal.org/project/structure_map) - Reports entities, bundles and field settings as tables for a spreadsheet, where Drexus draws them as a diagram.

## Supporting this project

- [DrevOps on GitHub Sponsors](https://github.com/sponsors/drevops) - Funds DrevOps, which maintains Drexus and Nexus.

## Community documentation

- [Embed Nexus in a page](https://github.com/drevops/nexus/blob/main/docs/embedding.md) - The options that Drexus passes to Nexus, and how Nexus behaves inside a Drupal page.
- [Nexus documentation](https://github.com/drevops/nexus/tree/main/docs) - How to explore, edit and export the diagram after Nexus draws it.
- [Nexus demo](https://nexus.drevops.com) - Nexus in the browser, where you can open a template or exported configuration before you install Drexus.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards, running the tests and submitting a change. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

The diagram page shows every bundle and field with its descriptions and default values, so its permission is marked as restricted. The permission covers the config sync directory too, which can hold a content model that isn't live yet.

The **Save the content model diagram layout** permission lets a role change the arrangement of the diagram for every viewer. Drexus accepts only node ids and coordinates for it.

Drexus passes the site name and the config keys that Nexus reads to the page in `drupalSettings`, which Drupal encodes as JSON. The dependencies, own UUIDs and third-party settings of config objects stay on the server. A field's default value reaches the page whole, so it can hold the UUID of the content that it points to. The annotations that modules add reach the page too, so keep secrets such as API keys out of them.

Nexus draws the diagram inside a shadow root on the page. It shows field help text and bundle descriptions with basic formatting only, and drops every other tag, as [Nexus privacy and security](https://github.com/drevops/nexus/blob/main/docs/privacy-and-security.md) describes. It shows any HTML in an annotation as text.

The `drexus:install-library` command is the only part of Drexus that downloads anything, and no page or form can start it. It accepts only the Nexus release that Drexus pins.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
