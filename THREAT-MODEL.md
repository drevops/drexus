# Threat model: Drexus
<!-- threat-model-format: 1 -->

## System
Drexus is a Drupal module, published on Drupal.org as `drupal/drexus`, that site owners install on their own Drupal 11 or 12 sites.
It adds 1 administration page, `/admin/reports/nexus`, that passes parts of the site's bundle and field configuration, from the active config or the config sync directory, and the annotations that other modules add, to the third-party Nexus JavaScript library. Nexus draws them as a diagram in the browser.
The site owner installs Nexus separately into `libraries/nexus`; the module does not ship it.
`tests/`, `scripts/`, `.github/` and the other `export-ignore` entries in `.gitattributes` do not ship.

## Principals
- P1 Anonymous visitor: anyone who can reach the site. Controls: request paths. Trusted for: nothing.
- P2 Authenticated user without the `view nexus content model` permission. Controls: request paths and their own session. Trusted for: nothing on the diagram page.
- P3 Content structure administrator: holds the bundle or field administration permissions of core. Controls: bundle and field labels, descriptions and help text in active config. Trusted for: editing the content model, not for running script in another user's browser.
- P4 Diagram viewer: holds `view nexus content model` (marked `restrict access: true`). Controls: the `source` query parameter of the page. Trusted for: reading the config keys that Nexus reads, for every bundle and field, in the active config and in the config sync directory.
- P5 Site owner: installs the module, the Nexus library and the other modules of the site. Controls: the file at `libraries/nexus/dist/nexus.js`, the files in the config sync directory, and which modules implement `hook_drexus_annotations_alter()`. Trusted for: everything.
- P6 Pull request author: opens pull requests against this repository. Controls: the code and scripts that CI runs. Trusted for: nothing beyond the pull request jobs (assumed).

## Assets
- A1 Site configuration: the bundle, field storage and field config, which reveals the site's structure and module settings. The page gets only the keys that Nexus reads, such as labels, descriptions, default values and allowed values. The config sync directory can hold a content model that is not live yet.
- A2 Diagram viewer sessions: script that runs on the diagram page runs with the viewer's administrative privileges.
- A3 Deploy credentials: the `DEPLOY_*` secrets of the `release` and `canary` environments that push to Drupal.org.

## Wanted
- W1 A principal without `view nexus content model` reads the content model config. Where: S1. Why: A1 leaks site structure. (assumed)
- W2 Config text written by P3 runs as script in P4's browser on the diagram page. Where: S1. Why: A2 escalates P3 to P4's privileges. (assumed)
- W3 The development or CI tooling installs a Nexus archive other than the pinned release. Where: S3. Why: CI runs it with access to the build. (assumed)
- W4 A pull request job reads the deploy secrets or pushes to Drupal.org. Where: S3. Why: A3. (assumed)

## Not wanted

## Validation
- V1 An access finding names the principal, the request and the route requirement it passes.
- V2 A script injection finding names the config key P3 sets or the annotation key a module fills from site data, the value, and the Drexus or Nexus code path that inserts it as HTML.
- V3 Run `ahoy test-functional` for the access tests in `tests/src/Functional/DiagramFunctionalTest.php`, and `ahoy test-javascript` for the behavior tests in `js/drexus.test.js`.

## Surfaces
### S1 Content model page
- paths: `drexus.routing.yml`, `drexus.permissions.yml`, `drexus.libraries.yml`, `drexus.links.menu.yml`, `src/Controller/**`, `js/drexus.js`, `css/drexus.css`
- reached by: P1, P2, P3, P4
- input: bundle and field config in the active config storage (set by P3), the YAML files in the config sync directory (set by P5, or uploaded by a holder of core's restricted `import configuration` permission), the `source` query parameter (set by any principal, read only after the permission check), the site name, the active theme and its base themes, the annotations that modules add through `hook_drexus_annotations_alter()` (module code set by P5, which can build text from site data that P1, P2 or P3 wrote), and the Nexus script at `/libraries/nexus/dist/nexus.js` (set by P5)
- invariants:
  - I1 The `drexus.diagram` route requires the `view nexus content model` permission. Enforced: `drexus.routing.yml` `drexus.diagram`.
  - I2 The permission is marked `restrict access: true`. Enforced: `drexus.permissions.yml` `view nexus content model`.
  - I3 The controller reads only config names under the content model prefixes, and sends only the keys listed for each prefix, for both sources. Enforced: `src/Controller/DiagramController.php` `DiagramController::KEYS`, `DiagramController::modelConfig()`, `DiagramController::syncConfig()`. For a supported theme, it also sends a constant list of dark mode classes, and no theme name. Enforced: `src/Controller/DiagramController.php` `DiagramController::DARK_MODE_CLASSES`.
  - I4 Config and annotations reach the page only as `drupalSettings`, which core encodes as JSON. Enforced: `src/Controller/DiagramController.php` `DiagramController::diagramElement()`.
  - I5 The behavior writes its own messages with `textContent`. Enforced: `js/drexus.js` `Drupal.behaviors.drexus`.
  - I11 Of the annotations, the controller sends only the `nodes`, `edges` and `computed_fields` keys. It doesn't filter the items inside them, so every viewer (P4) can read whatever a module puts there. It sends no annotations when the hook leaves something other than an array, or a value that JSON can't hold, such as text with invalid UTF-8. The second case logs a warning. Without this check, 1 such value would empty `drupalSettings` for every script on the page. Enforced: `src/Controller/DiagramController.php` `DiagramController::annotations()`.
  - I12 Nexus 1.2.0 never inserts unescaped annotation text as HTML. It draws labels and methods on a canvas, escapes them in tooltips and sets the text of note badges with `textContent`. It draws the body of a `note` node from a Markdown subset, where every string is escaped and a link becomes a `span` with no address to open. Enforced: Nexus `src/render.js`, `src/note-markdown.js` and `src/rich-text.js`. Tested: `tests/src/FunctionalJavascript/DiagramFunctionalJavascriptTest.php` `testAnnotations()`, for the body of a `note` node.
  - I13 The only request input is the `source` query parameter. The exact string `sync` selects core's `config.storage.sync` service, and any other value, an array included, selects the active config. The value reaches no storage call, file path, message or log entry. Enforced: `src/Controller/DiagramController.php` `DiagramController::diagram()`. Tested: `tests/src/Unit/DiagramControllerUnitTest.php` `testSource()`.
  - I14 Both sources use the `drexus.diagram` route, so I1 covers the config sync directory. No further permission guards it: P4 is trusted to read a content model that is not live yet. Tested: `tests/src/Functional/DiagramFunctionalTest.php` `testAccess()`.
  - I15 The controller reads the sync directory only through `config.storage.sync`, in its default collection. Core parses the YAML, and `!php/const` and `!php/enum` tags in it resolve, as they do in a config import. A file that can't be read, is empty or holds a value that JSON can't hold stops the diagram. The page then names the config file, and only the site log gets the parser's error, which can hold a path or part of the file. Enforced: `src/Controller/DiagramController.php` `DiagramController::syncConfig()`. Tested: `tests/src/Kernel/DiagramKernelTest.php` `testSyncProblems()`.
- sinks: `Nexus.mount()` with the config and the annotations, and the element's `textContent`. Without a `theme` option, Nexus picks one from the `nexusTheme` browser storage key or the system theme

### S2 Status report requirement
- paths: `src/Hook/**`
- reached by: P5
- input: whether `nexus.js` and `nexus.css` exist in `libraries/nexus/dist` under the Drupal root, and the text of `version.txt` there
- invariants:
  - I6 The requirement reads only fixed paths under `app.root`. Its descriptions interpolate only constants. It shows the text of `version.txt` only when that text is a version number. Enforced: `src/Hook/RequirementsHooks.php` `RequirementsHooks::libraryStatus()`, `RequirementsHooks::installedVersion()`.
- sinks: the status report page

### S3 Development and CI tooling
- paths: `composer.dev.json`, `renovate.json`, `.github/workflows/*.yml`
- reached by: P6
- input: the pull request's code, the Nexus release archive downloaded from GitHub, and the action and image updates that Renovate opens. Renovate merges every update automatically apart from the actions of `deploy.yml` and `draft-release-notes.yml`, including the Semgrep image in `audit.yml`. The Semgrep image runs with the workspace mounted and `security-events: write`, but gets no token.
- invariants:
  - I7 Composer installs Nexus only after the archive's SHA-1 matches the pinned sum. Enforced: `composer.dev.json` `repositories.nexus.package.dist.shasum`.
  - I8 Every workflow starts from `permissions: {}`. Enforced: `.github/workflows/*.yml` top-level `permissions`.
  - I9 The deploy job reads the `DEPLOY_*` secrets only through the `release` and `canary` environments. Enforced: `.github/workflows/deploy.yml` `environment`. The job runs on `workflow_run`, so its ref is always the default branch and the environments' branch policy never filters by the tested branch. Only the job's `if` and the `environment` expression decide which runs reach the secrets, and a pushed branch whose name ends in `.x` with no `-` takes `canary`, which has no reviewers.
  - I10 The `Assign author` job skips pull requests opened by `renovate[bot]`, so a Renovate digest update of its action never runs with the `pull-requests: write` token. Enforced: `.github/workflows/assign-author.yml` job `if`.
- sinks: the Composer extraction into `build/web/libraries/nexus`, the deploy push

## Global invariants
- G1 The module sends config and annotations to the browser only on the `drexus.diagram` route. Enforced: `src/Controller/DiagramController.php` `DiagramController::diagram()`.
