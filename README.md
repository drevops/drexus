<div align="center">
  <a href="" rel="noopener">
  <img width=200px height=200px src="logo.png" alt="Drexus logo"></a>
</div>

<h1 align="center">Drexus</h1>

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/drevops/drexus.svg)](https://github.com/drevops/drexus/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/drexus.svg)](https://github.com/drevops/drexus/pulls)
[![Build, test and deploy](https://github.com/drevops/drexus/actions/workflows/test.yml/badge.svg)](https://github.com/drevops/drexus/actions/workflows/test.yml)
[![codecov](https://codecov.io/gh/drevops/drexus/graph/badge.svg)](https://codecov.io/gh/drevops/drexus)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/drevops/drexus)
![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-orange.svg)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/drevops/drexus/badge)](https://scorecard.dev/viewer/?uri=github.com/drevops/drexus)

![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4.svg)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4.svg)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4.svg)
![Drupal 11](https://img.shields.io/badge/Drupal-11-006AA9.svg)
![Drupal 12](https://img.shields.io/badge/Drupal-12-004B7A.svg)

[![Vortex Ecosystem](https://img.shields.io/badge/%F0%9F%8C%80-Vortex%20Ecosystem-2C5A68?style=for-the-badge&labelColor=65ACBC)](https://github.com/drevops/vortex)

</div>

---

**Drexus** draws your Drupal site's content model as a diagram on an administration page. It's for site builders and developers who need to see how the site's bundles, fields and references connect. Drexus reads the site's active configuration and passes it to [Nexus](https://github.com/drevops/nexus), which draws every bundle, field and reference on 1 canvas.

## Features

- **Live content model** - Shows the bundles and fields the site has at the moment you open the page, with nothing to export first.
- **Every bundle type** - Covers content types, vocabularies, media types, paragraph types and block types, with their fields.
- **Reference map** - Draws each entity reference field as a line between bundles, so you can follow how content links together.
- **Restricted access** - Shows the diagram only to roles that you grant its permission, because it reveals the site's structure.
- **Drawn in the browser** - Keeps the configuration on the page, with no request to an outside service.

## Installation

```bash
composer require drupal/drexus
drush pm:install drexus
```

## Post-installation

1. Download a Nexus release archive, such as `nexus-1.1.0.tar.gz`, from [Nexus releases](https://github.com/drevops/nexus/releases).
2. Extract the archive into the `libraries/nexus` directory of your docroot. Confirm that `libraries/nexus/dist/nexus.js` exists.
3. Grant the **View the content model diagram** permission to the roles that need the diagram, at `/admin/people/permissions`.
4. Open **Reports > Content model** at `/admin/reports/nexus`.

Drexus has no settings page. **Reports > Status report** at `/admin/reports/status` shows whether the Nexus library is installed.

## Additional requirements

- [Nexus](https://github.com/drevops/nexus) - The JavaScript library that draws the diagram, installed in `libraries/nexus`.

## Recommended modules

None.

## Similar projects

None.

## Supporting this project

None.

## Community documentation

- [Embed Nexus in a page](https://github.com/drevops/nexus/blob/main/docs/embedding.md) - The options that Drexus passes to Nexus, and how Nexus behaves inside a Drupal page.
- [Nexus documentation](https://github.com/drevops/nexus/tree/main/docs) - How to explore, edit and export the diagram after Nexus draws it.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards and running the tests. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

The diagram page shows the configuration of every bundle and field, so its permission is marked as restricted. Drexus passes that configuration and the site name to the page in `drupalSettings`, which Drupal encodes as JSON. Nexus draws the diagram inside a shadow root on the page. It shows field help text and bundle descriptions with basic formatting only, and drops every other tag, as [Nexus privacy and security](https://github.com/drevops/nexus/blob/main/docs/privacy-and-security.md) describes.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
