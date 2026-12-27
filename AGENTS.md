# AGENTS.md

This file provides guidance to AI agents when working with code in this repository.

## Overview

Drexus (`drexus`) is a Drupal module that draws a site's content model as a diagram on an administration page, with the Nexus JavaScript library. The repository also holds the development environment, the tests, the CI configuration and the deployment to Drupal.org.

## Development Commands

**HARD RULE - use the provided command wrappers, never the tool binaries directly.** When `ahoy` exposes a command for a task, use that command and never the underlying binary. Each wrapper runs the tool where CI runs it, in `build/` for most tools, with the config, plugins and environment of CI. A raw invocation from the repository root can pass locally while CI fails, or the other way around. It can also crash when a relative path resolves against the wrong directory. If no wrapped command covers what you need, extend the `ahoy` target. If that isn't feasible, stop and ask.

**HARD RULE - never modify `scripts/eddy-tooling`.** It comes from Eddy as-is, and a scaffold update replaces it with the release's copy. To change what a tooling command does, declare a patch for the `drevops/eddy-tooling` package in a `composer.dev.json` in the project root. To hold the project on other tooling releases, change the constraint in `scripts/.eddy-tooling-version`, which the first run of `scripts/eddy-tooling` writes, and commit the file.

Run each tool through its `ahoy` wrapper, never the binary directly:

- **PHPCS / PHPCBF**: `ahoy lint` / `ahoy lint-fix` - never `vendor/bin/phpcs` or `vendor/bin/phpcbf`.
- **PHPStan**: `ahoy lint`, and `ahoy phpstan-baseline` to regenerate `phpstan-baseline.neon` - never `vendor/bin/phpstan`.
- **Rector**: `ahoy lint` (dry-run) / `ahoy lint-fix` - never `vendor/bin/rector`.
- **Twig CS Fixer**: `ahoy lint` / `ahoy lint-fix` - never `vendor/bin/twig-cs-fixer`.
- **Composer Normalize**: `ahoy lint` / `ahoy lint-fix` - never `composer normalize` in the project root, which has no plugin installed.
- **ESLint / Stylelint**: `ahoy lint` / `ahoy lint-fix` - never `npx eslint` or `npx stylelint`.
- **CSpell**: `ahoy lint` - never `npx cspell`.
- **PHPUnit**: `ahoy test` / `ahoy test-unit` / `ahoy test-kernel` / `ahoy test-functional` - never `vendor/bin/phpunit`.
- **Jest**: `ahoy test-javascript` - never `npx jest`.
- **Drush**: `ahoy drush <command>` - never `build/vendor/bin/drush` directly.

### Build and Environment Management

**Using Ahoy:**
- `ahoy build` - Complete build process
- `ahoy assemble` - Assemble codebase
- `ahoy start` - Start development server
- `ahoy stop` - Stop development server
- `ahoy provision` - Provision Drupal site
- `ahoy debug` - Restart the development server with XDebug step-debugging (aliases: `ahoy debug-on`, `ahoy xdebug`, `ahoy xdebug-on`)
- `ahoy eject <file>` - Copy a tooling configuration file into the project root, to change it there
- `ahoy reset` - Clean build directory, logs and installed tooling (aliases: `ahoy delete`, `ahoy destroy`)

### Code Quality

**Linting:**
- `ahoy lint` - Run all linting tools
- `ahoy lint-fix` - Auto-fix coding standards violations
- `ahoy phpstan-baseline` - Regenerate the PHPStan baseline in `phpstan-baseline.neon`, which Drupal.org GitLab CI reads too

**Testing:**
- `ahoy test` - Run all tests
- `ahoy test-unit` - Run unit tests only
- `ahoy test-kernel` - Run kernel tests only
- `ahoy test-functional` - Run functional tests only
- `ahoy test-functional-javascript` - Run FunctionalJavascript tests (uses the local Chrome by default; set `WEBDRIVER_BACKEND=selenium` for Docker)
- `ahoy test-javascript` - Run JavaScript unit tests with Jest (alias: `ahoy test-js`)
- `ahoy browser-start` - Start the browser for FunctionalJavascript tests (local Chrome by default; set `WEBDRIVER_BACKEND=selenium` for Docker)
- `ahoy browser-stop` - Stop the browser

### Drupal Commands

- `ahoy drush <command>` - Run Drush commands
- `ahoy login` - Get one-time login link

### Diagnostics

- `ahoy info` - Print a read-only summary of PHP/Drupal/Composer/Drush/Node/npm and tooling versions, webserver host/port (with source), site URL, XDebug state, WebDriver port, build directory, database path, active profile and the tooling files that the project commits or `assemble` generates. (alias: `ahoy describe`)

## Project Structure

**Key Directories:**
- `src/` - Extension source code (controller, forms, content model classes, hooks, commands and the library installer)
- `js/` - `drexus.js`, the behavior that mounts Nexus. `drexus.test.js` holds its Jest tests
- `css/` - Styles of the diagram page
- `tests/src/` - PHPUnit tests (Unit/, Kernel/, Functional/, FunctionalJavascript/) and the traits they share (Traits/)
- `build/` - Assembled Drupal codebase (symlinked extension)
- `vendor/` - The installed `drevops/eddy-tooling` package, whose commands (`vendor/bin/eddy-*`) assemble, start, provision and deploy the extension. Not committed and not part of the extension
- `scripts/eddy-tooling` - Installs the tooling package into `vendor/`, from the releases that the constraint in `scripts/.eddy-tooling-version` allows, and records the newest release there when the file is missing. The command wrappers and CI run it before the tooling commands
- `scripts/` - Custom lifecycle hooks: post-assemble (`assemble-*.sh`), post-provision (`provision-*.sh`), post-start (`start-*.sh`) and pre-stop (`stop-*.sh`). They run automatically during each phase in lexicographic order, and a script that fails stops the command that ran it. `.gitattributes` keeps the directory out of distribution archives

## Architecture

- **Content model page**: `src/Controller/DiagramController.php` serves `/admin/reports/nexus` (permission `view nexus content model`). `src/ContentModelReader.php` reads the bundle and field config from the active config storage, or from core's `config.storage.sync` service for `?source=sync`. It keeps the keys listed in `ContentModelReader::KEYS`, those that the Nexus parser reads, and the controller passes them to the page in `drupalSettings.drexus`. For a theme listed in `DiagramController::DARK_MODE_CLASSES`, it also passes the theme's dark mode classes as `darkModeClasses`. When the selected source has no complete model to draw, the page shows a message and no diagram element. It also passes `installCommand`, the command that `js/drexus.js` names when the Nexus library didn't load
- **JSON check**: `src/SettingsJson.php` reports settings that JSON can't hold, because 1 such value empties `drupalSettings` for the whole page. The reader checks each config object with it and shows a message that names the object. The controller checks the annotations and leaves them out when the check fails
- **Nexus embed**: `js/drexus.js` calls `Nexus.mount()` on the page's `[data-drexus-diagram]` element. With `darkModeClasses`, it sets the `theme` option to `dark` or `light` from the classes on `<html>`, and without it Nexus picks its own theme. The `drexus/nexus` library loads the Nexus release from `/libraries/nexus/dist/nexus.js`, which the module doesn't ship
- **Diagram of 1 bundle**: `DiagramController::bundleDiagram()` serves `/admin/reports/nexus/{entity_type}/{bundle}` with the same permission, and takes a `depth` of 1 to 3 and `source`. `src/ContentModelGraph.php` follows references the way that the Nexus parser resolves them, and returns only the config in reach. It resolves a negated Paragraphs selection from the whole model, because Nexus would resolve it from the filtered config. `src/AnnotationScope.php` leaves out the annotations of other bundles. `src/Hook/EntityOperationHooks.php` adds the **Content model** operation to the bundles of each type in `ContentModelReader::BUNDLE_PREFIXES`
- **Comparison with sync**: For `?source=compare`, the controller reads both sources and passes the sync config as the `compare` setting. `js/drexus.js` gives it to `compareConfig()` of the mounted Nexus, with the same annotations as the active config, because a computed field on 1 side only counts as a change
- **Edit links**: `src/EditLinks.php` builds the `links` setting for diagrams of the active config, keyed by the id that Nexus gives a bundle or field. It keeps only the forms that the current user can open
- **Saved layout**: `src/DiagramLayout.php` keeps the layout in the `drexus` key-value collection, which `drexus.install` deletes on uninstall. `src/Form/SaveLayoutForm.php` has a hidden input that `js/drexus.js` fills from `getDocument().layout` on submit, and `src/Form/ResetLayoutForm.php` serves `/admin/reports/nexus/layout/reset`. Both need the permissions `view nexus content model` and `save nexus diagram layout`. The full diagram, the sync diagram and the comparison get the layout, and the diagram of 1 bundle doesn't. During a comparison, Nexus lays the whole diagram out again when an added element joins an existing bundle, and restores the saved positions when the comparison stops
- **Annotations**: Modules add nodes, edges and computed fields through `hook_drexus_annotations_alter()`, documented in `drexus.api.php`. The controller sends them in `drupalSettings.drexus.annotations` only when there are some. The `drexus_test` module in `tests/modules/` implements the hook for the tests
- **Nexus library installer**: `src/NexusLibraryInstaller.php` downloads, verifies and extracts the release that `src/NexusLibrary.php` pins. `src/Command/InstallLibraryCommand.php` is the `drexus:install-library` command, which Drupal core's `dr` finds. `src/Drush/Commands/InstallLibraryCommand.php` extends it for Drush 13.7 and later releases of Drush 13, which don't search `src/Command/`
- **Nexus library in development and CI**: `composer.dev.json` declares the pinned Nexus release archive as a `drupal-library` package, so `assemble` installs it into `build/web/libraries/nexus` and Composer checks the archive's SHA-1 sum. To update Nexus, follow [Update Nexus](#update-nexus)
- **Status report**: `src/Hook/RequirementsHooks.php` warns when `nexus.js` or `nexus.css` is missing, or when the version in `libraries/nexus/dist/version.txt` is older than `MINIMUM_VERSION`. It also warns when `version.txt` is missing, because every supported release ships it
- **Tests**: Unit, Kernel, Functional and FunctionalJavascript tests in `tests/src/`, and Jest tests in `js/drexus.test.js`

### Update Nexus

To pin a newer Nexus release, follow these steps:

1. In `composer.dev.json`, change the version in `version`, `url` and `require-dev`. Set `shasum` to the SHA-1 sum of the new archive.
2. Make the same changes to the package in the "Install the Nexus library" section of `README.md`. Change every other Nexus version in that section too.
3. In `src/NexusLibrary.php`, set `VERSION` to the new version. Set `SHA256` to the SHA-256 digest of the same archive, which Nexus publishes in the release's `nexus-<version>.sha256` file. Set the checksum in the "Install by hand" section of `README.md` to the same digest.
4. Raise `MINIMUM_VERSION` only when Drexus stops working with older releases. Change the minimum that `README.md` states to match.
5. Compare the file extensions in the new archive with `NexusLibrary::EXTENSIONS`. Add an extension only when the release needs it, because the installer rejects an archive with any other file.
6. Run `ahoy assemble`, so the tests use the new library. Then run `ahoy start` and `ahoy provision`, because `assemble` replaces the site.
7. Run `ahoy drush drexus:install-library --replace`, because no test covers `SHA256` or the content of the real archive. The installer's tar reader also rejects long-name headers, pax headers and paths over 100 bytes. When it rejects the archive for its headers or paths, extend `NexusLibraryInstaller::readEntries()`.
8. Compare the keys that `src/parser.js` reads in the new release with `ContentModelReader::KEYS`. Add each new key to the constant and its tests. The page drops an unlisted key, so the diagram misses it without an error. Then compare how `src/parser.js` resolves reference targets with `src/ContentModelGraph.php`, so the diagram of 1 bundle keeps the references of the full diagram. Set the version in the `@see` link of that class to the new release.
9. Compare the top-level keys that `src/annotations.js` reads with the list in `DiagramController::annotations()`, which drops every other key. Add each new key to the list, its tests and `drexus.api.php`. Leave `title` out, because the controller sets the diagram's title.
10. Check invariant I12 in `THREAT-MODEL.md` against the new release's source, because it states how Nexus escapes text.
11. Run `ahoy test`. `tests/src/Unit/NexusLibraryUnitTest.php` fails when the pinned versions differ.

## Environment Variables

- `DRUPAL_VERSION` - Target Drupal version (such as `11`, `12`, `11.4.0`, `12@beta`). Defaults to the highest major in the `core_version_requirement` of the `.info.yml` file that has a stable release
- `WEBSERVER_HOST` - Development server host (default: localhost)
- `WEBSERVER_PORT` - Development server port. Auto-discovered from range 8000-8099 and written to `.env` if not already set
- `WEBDRIVER_BACKEND` - FunctionalJavascript WebDriver backend: `chromedriver` (default, drives the locally installed Chrome with no Docker) or `selenium` (Docker container)
- `WEBDRIVER_PORT` - Port for the WebDriver endpoint (both backends). Auto-discovered from 4444 and written to `.env` if not already set, so several projects can run FunctionalJavascript tests simultaneously. The endpoint in `phpunit.xml` is the default for port 4444; tests reach the resolved port because the FunctionalJavascript base class rewrites the port in `MINK_DRIVER_ARGS_WEBDRIVER` from this variable, so FunctionalJavascript tests must extend that base class (or export their own `MINK_DRIVER_ARGS_WEBDRIVER`)
- `WEBDRIVER_HOST` - Address the FunctionalJavascript browser uses to reach the PHP webserver. Defaults to `localhost` with `chromedriver`, and to `host.docker.internal` (macOS) or `172.17.0.1` (other systems) with `selenium`
- `WEBSERVER_WAIT_TIMEOUT` - Seconds that `start` waits for the development server to accept connections (default: 5)
- `DRUPAL_PROFILE` - Install profile that `provision` installs the site from (default: `standard`)
- `XDEBUG` - Set to `1` to start the development server with XDebug step-debugging
- `CLOUDFLARE_TUNNEL` - Set to `1` to expose the development server through a public Cloudflare quick tunnel. The tunnel opens after a site is installed, and its URL goes to `.env` as `TUNNEL_URL`
- `LOGIN_QRCODE` - Set to `1` to also render the `login` link as a terminal QR code (needs `qrencode`)
- `GITHUB_TOKEN` - GitHub API token to avoid rate limits
- `DEBUG` - Set to `1` to stream the full output of the underlying commands (Composer, npm, Drush). By default this output is suppressed and shown only when a command fails

## Development Workflow

1. Build environment: `ahoy build`
2. Develop Drexus code in `src/`
3. Check standards: `ahoy lint`
4. Run tests: `ahoy test`
5. Access site at the URL that `ahoy info` reports

## Code Quality Tools

The `drevops/eddy-tooling` package supplies the configuration file of each tool, and `assemble` copies it into `build/`. A file in the project root replaces the tooling's copy as a whole.

To change a file, run `ahoy eject <file>` to copy the tooling's version into the project root, edit the copy, then run `assemble` again. `ahoy info` lists the files that the project commits and the files that `assemble` generates.

- **CSpell**: Spell checking across the codebase (project words in `.cspell-project-words.txt`, which the tooling supplies until the project ejects it)
- **PHPCS**: Drupal, DrupalPractice, DrevOps and PHPCompatibility standards
- **PHPStan**: Static analysis with Drupal extensions, which reads the baseline in `phpstan-baseline.neon` when the project root has one
- **Rector**: Automated refactoring and deprecation fixes
- **Twig CS Fixer**: Twig template formatting
- **Composer Normalize**: Key order and formatting of the extension's `composer.json`, through the `ergebnis/composer-normalize` plugin installed in `build/`
- **ESLint**: JavaScript and YAML linting, with Prettier formatting of JavaScript
- **Stylelint**: CSS linting

## CI/CD Support

- **GitHub Actions**: `.github/workflows/test.yml` and deployment
- **Matrix testing**:
  - Drupal 11 on PHP 8.3 and 8.5
  - Drupal 12 on PHP 8.5
- **Automated deployment**: Mirror to Drupal.org after CI passes, for branches and for version tags on the default branch and the major branches. Version tags deploy through the `release` environment, with required reviewers, and the default branch and the `.x` branches through `canary`. Both environments hold the `DEPLOY_*` secrets and allow only the default branch and the major branches, so pull request jobs can't read them
- **Audit**: `.github/workflows/audit.yml` uploads OpenSSF Scorecard, CodeQL and Semgrep results to code scanning
- **Dependency updates**: Renovate updates the actions and container images of the workflows, from the rules in `renovate.json`. It leaves major updates out and merges the other updates by itself, apart from container images, the OpenSSF Scorecard action and the actions of `assign-author.yml`, `deploy.yml` and `draft-release-notes.yml`. `tests/src/Unit/RenovateConfigUnitTest.php` tests the rule for container images
- **Release notes**: `.github/workflows/draft-release-notes.yml` keeps a draft release with the merged pull requests, through Release Drafter (config at `.github/release-drafter.yml`)
- **Pull request assignment**: `.github/workflows/assign-author.yml` assigns each pull request without an assignee to its author
- **Pull request template**: `.github/PULL_REQUEST_TEMPLATE.md` prefills the description of a new pull request
- **Workflow permissions**: Every workflow starts from `permissions: {}` and grants each job only what it needs
- **Releases**: `RELEASING.md` describes the release flow and `SECURITY.md` the security policy

## Important Notes

- The `build/` directory contains the assembled Drupal site
- Extension files are symlinked from root into `build/web/modules/custom/`
- `assemble` links each top-level file and directory of the project on its own, apart from `build/`, `vendor/` and names that start with a dot, so a top-level entry added after the build, such as a new `components/` or `templates/` directory, stays invisible to Drupal until `assemble`, `start` and `provision` run again. `assemble` replaces `build/`, including the site's `settings.php`, so `provision` reinstalls the site in a fresh database
- SQLite database created in `build/site_drexus.sqlite`, so `assemble` and `reset` remove it with the build
- The PHP and JavaScript quality tools run from within the `build/` directory
- CSpell runs from the project root

## Agent skills

The `drevops/eddy-tooling` package ships the skills below in `vendor/drevops/eddy-tooling/skills/`, so they match the tooling release that the project installs. Read the skill's `SKILL.md` there and follow its steps.

When `vendor/` has no such file, such as in a fresh clone, run `ahoy info` first, which installs the tooling. When the file is still missing, the tooling release that `scripts/.eddy-tooling-version` allows predates the skill: tell the user.

### Updating the scaffold

When the user asks to update this project's scaffold (for example, "update scaffold" or "update Eddy"), follow `vendor/drevops/eddy-tooling/skills/update-consumer-eddy/SKILL.md`.

### README

When the user asks to write, fill in or restructure the README (for example, "update the README"), follow `vendor/drevops/eddy-tooling/skills/update-readme/SKILL.md`. It fills in each section from the extension's code, in the structure that the Drupal.org project page copies.

### Drupal.org project page

When the user asks to write or update the extension's Drupal.org project page (for example, "update the Drupal.org project page"), follow `vendor/drevops/eddy-tooling/skills/create-drupalorg-project-page/SKILL.md`. It copies the README into the page body and writes it to `.artifacts/drupalorg-project-page.html` for you to paste into the project's description on Drupal.org.
