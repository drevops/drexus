# Threat model: Drexus
<!-- threat-model-format: 1 -->

## System
Drexus is a Drupal module, published on Drupal.org as `drupal/drexus`, that site owners install on their own Drupal 11 or 12 sites.
It adds an administration page, `/admin/reports/nexus`, and a page for each bundle under it, `/admin/reports/nexus/{entity_type}/{bundle}`. They pass parts of the site's bundle and field configuration, from the active config, the config sync directory or both, and the annotations that other modules add, to the third-party Nexus JavaScript library. Nexus draws them as a diagram in the browser.
The site owner installs Nexus separately into `libraries/nexus`; the module does not ship it. The `drexus:install-library` console command downloads the pinned Nexus release from GitHub and installs it there.
`tests/`, `scripts/`, `.github/` and the other `export-ignore` entries in `.gitattributes` do not ship.

## Principals
- P1 Anonymous visitor: anyone who can reach the site. Controls: request paths. Trusted for: nothing.
- P2 Authenticated user without the `view nexus content model` permission. Controls: request paths and their own session. Trusted for: nothing on the diagram page.
- P3 Content structure administrator: holds the bundle or field administration permissions of core. Controls: bundle and field labels, descriptions and help text in active config. Trusted for: editing the content model, not for running script in another user's browser.
- P4 Diagram viewer: holds `view nexus content model` (marked `restrict access: true`). Controls: the `source` query parameter of the pages, and the entity type and bundle in the path and the `depth` query parameter of a bundle's page. Trusted for: reading the config keys that Nexus reads, for every bundle and field, in the active config and in the config sync directory, and the annotations that modules add.
- P5 Site owner: installs the module, the Nexus library and the other modules of the site. Controls: the file at `libraries/nexus/dist/nexus.js`, the files in the config sync directory, which modules implement `hook_drexus_annotations_alter()`, and the console that runs the command of S4. Trusted for: everything.
- P6 Pull request author: opens pull requests against this repository. Controls: the code and scripts that CI runs. Trusted for: nothing beyond the pull request jobs (assumed).
- P7 Network attacker or compromised release host: sits between the site and GitHub, or controls what GitHub or its asset host sends. Controls: every response to the download of S4. Trusted for: nothing.
- P8 Layout editor: a P4 that also holds `save nexus diagram layout`. Controls: the saved positions that the diagram uses for every P4. Trusted for: arranging the diagram, not for running script in another user's browser.

## Assets
- A1 Site configuration: the bundle, field storage and field config, which reveals the site's structure and module settings. The page gets only the keys that Nexus reads, such as labels, descriptions, default values and allowed values. A field's default value is sent whole, so it can hold the UUID of the content that it points to. The config sync directory can hold a content model that is not live yet.
- A2 Diagram viewer sessions: script that runs on the diagram page runs with the viewer's administrative privileges.
- A3 Deploy credentials: the `DEPLOY_*` secrets of the `release` and `canary` environments that push to Drupal.org.
- A4 Files under the web root: a file written there can run on the server, or as script in the browser of every visitor.

## Wanted
- W1 A principal without `view nexus content model` reads the content model config. Where: S1. Why: A1 leaks site structure. (assumed)
- W2 Config text written by P3 runs as script in P4's browser on the diagram page. Where: S1. Why: A2 escalates P3 to P4's privileges. (assumed)
- W3 The development or CI tooling installs a Nexus archive other than the pinned release. Where: S3. Why: CI runs it with access to the build. (assumed)
- W4 A pull request job reads the deploy secrets or pushes to Drupal.org. Where: S3. Why: A3. (assumed)
- W5 P7 gets a file other than those of the pinned release under the web root, or a file outside `libraries/nexus` written. Where: S4. Why: A4, and A2 through the Nexus script.
- W6 A principal other than P5 starts the download, or chooses its address, version or destination. Where: S4. Why: A4.
- W7 A failed installation damages or removes the library that the site had. Where: S4. Why: the diagram page stops working.
- W8 A principal other than P8 saves or resets the layout, or makes P8's browser do it from another site. Where: S5. Why: the layout applies to every viewer.
- W9 A saved layout runs script in P4's browser, or stops the diagram for every P4. Where: S5. Why: A2.

## Not wanted

## Validation
- V1 An access finding names the principal, the request and the route requirement it passes.
- V2 A script injection finding names the config key P3 sets or the annotation key a module fills from site data, the value, and the Drexus or Nexus code path that inserts it as HTML.
- V3 Run `ahoy test-functional` for the access tests in `tests/src/Functional/DiagramFunctionalTest.php`, and `ahoy test-javascript` for the behavior tests in `js/drexus.test.js`.
- V4 A finding on the download names the response of P7 and the check in `src/NexusLibraryInstaller.php` that it passes. Run `ahoy test-unit` for the tests in `tests/src/Unit/NexusLibraryInstallerUnitTest.php`.

## Surfaces
### S1 Content model page
- paths: `drexus.routing.yml`, `drexus.permissions.yml`, `drexus.libraries.yml`, `drexus.links.menu.yml`, `src/Controller/**`, `src/ContentModelReader.php`, `src/ContentModelGraph.php`, `src/AnnotationScope.php`, `src/SettingsJson.php`, `src/EditLinks.php`, `src/Hook/EntityOperationHooks.php`, `src/NexusLibrary.php`, `js/drexus.js`, `css/drexus.css`
- reached by: P1, P2, P3, P4
- input: bundle and field config in the active config storage (set by P3), the YAML files in the config sync directory (set by P5, or uploaded by a holder of core's restricted `import configuration` permission), the `source` and `depth` query parameters and the entity type and bundle in the path (set by any principal, read only after the permission check), the site name, the active theme and its base themes, the annotations that modules add through `hook_drexus_annotations_alter()` (module code set by P5, which can build text from site data that P1, P2 or P3 wrote), the Nexus script at `/libraries/nexus/dist/nexus.js` (set by P5), and whether something exists at `libraries/nexus` under the Drupal root (set by P5)
- invariants:
  - I1 The `drexus.diagram` and `drexus.bundle_diagram` routes require the `view nexus content model` permission. Enforced: `drexus.routing.yml` `drexus.diagram`, `drexus.bundle_diagram`.
  - I2 The permission is marked `restrict access: true`. Enforced: `drexus.permissions.yml` `view nexus content model`.
  - I3 The reader reads only config names under the content model prefixes, and the page gets only the keys listed for each prefix, for both sources. Enforced: `src/ContentModelReader.php` `ContentModelReader::KEYS`, `ContentModelReader::activeConfig()`, `ContentModelReader::syncConfig()`. For a supported theme, it also sends a constant list of dark mode classes, and no theme name. Enforced: `src/Controller/DiagramController.php` `DiagramController::DARK_MODE_CLASSES`. It also sends the name of the install command, with `--replace` when something is at `libraries/nexus`. Enforced: `src/NexusLibrary.php` `NexusLibrary::installCommand()`.
  - I4 Config and annotations reach the page only as `drupalSettings`, which core encodes as JSON. Enforced: `src/Controller/DiagramController.php` `DiagramController::diagramElement()`.
  - I5 The behavior writes its own messages with `textContent`. Enforced: `js/drexus.js` `Drupal.behaviors.drexus`.
  - I11 Of the annotations, the controller sends only the `nodes`, `edges` and `computed_fields` keys. It doesn't filter the items inside them, so every viewer (P4) can read whatever a module puts there. A bundle's page leaves out the annotations of other bundles to keep the diagram short, and that is no access check. It sends no annotations when the hook leaves something other than an array, or a value that JSON can't hold, such as text with invalid UTF-8. The second case logs a warning. Without this check, 1 such value would empty `drupalSettings` for every script on the page. Enforced: `src/Controller/DiagramController.php` `DiagramController::annotations()`.
  - I12 Nexus 1.3.0 never inserts unescaped config or annotation text as HTML. It draws labels and methods on a canvas, escapes them in tooltips and sets the text of note badges with `textContent`. It parses bundle descriptions and field help text into an allow-list of tags and escapes every string. Only a link keeps its address, as the title of a `span`. Its panels and tables bind config text through Preact. It draws the body of a `note` node from a Markdown subset, where every string is escaped and a link becomes a `span` with no address to open. Enforced: Nexus `src/render.js`, `src/ui.js`, `src/inspector.js`, `src/note-markdown.js` and `src/rich-text.js`. Tested: `tests/src/FunctionalJavascript/DiagramFunctionalJavascriptTest.php` `testAnnotations()`, for the body of a `note` node.
  - I13 The request input is the `source` query parameter, the form of S5 and, on a bundle's page, the input of I26. The exact string `sync` selects core's `config.storage.sync` service. On the full diagram, the exact string `compare` reads both sources. Any other value, an array included, selects the active config. The value reaches no storage call, file path, message or log entry. Enforced: `src/Controller/DiagramController.php` `DiagramController::isSync()`, `DiagramController::isCompare()`. Tested: `tests/src/Unit/DiagramControllerUnitTest.php` `testSource()`, `testCompare()`, `testBundleCompare()`.
  - I14 Both sources use the routes of I1, so I1 covers the config sync directory. No further permission guards it: P4 is trusted to read a content model that is not live yet. Tested: `tests/src/Functional/DiagramFunctionalTest.php` `testAccess()`.
  - I15 The controller reads the sync directory only through `config.storage.sync`, in its default collection. Core parses the YAML, and `!php/const` and `!php/enum` tags in it resolve, as they do in a config import. A directory or file that can't be read, an empty file or a value that JSON can't hold stops the diagram. A PHP warning from the storage becomes an exception, so its path doesn't reach the page. The page names the config file when it knows it, and only the site log gets the parser's error, which can hold a path or part of the file. Enforced: `src/ContentModelReader.php` `ContentModelReader::syncConfig()`. Tested: `tests/src/Kernel/DiagramKernelTest.php` `testSyncProblems()`, `testUnreadableSyncDirectory()`.
  - I25 An active config object that is missing, empty or corrupt, or that holds a value that JSON can't hold, stops the diagram. The page names the object, and only the site log gets the error. Enforced: `src/ContentModelReader.php` `ContentModelReader::activeConfig()`, `ContentModelReader::pickReadable()`. Tested: `tests/src/Unit/DiagramControllerUnitTest.php` `testBrokenActiveObject()`, `tests/src/Kernel/DiagramKernelTest.php` `testActiveProblems()`.
  - I26 On a bundle's page, the entity type must be a key of a constant list, and the bundle must complete a config name that the selected source lists under the constant prefix of that type. Any other value gets a 404, and never reaches a storage call, file path, message or log entry of the module. A valid bundle appears on the page as escaped text and in links that the URL generator encodes. Its label (set by P3) appears in the page title, the text above the diagram and the operation's `aria-label`, where Drupal escapes it, and in the `title` option of `Nexus.mount()`, which Nexus sets as the value of an input. The depth must be exactly `1`, `2` or `3`, and any other value, an array included, gets a 404. The permission check runs first, so P1 and P2 get a 403 for a known and an unknown bundle alike. Enforced: `src/ContentModelReader.php` `ContentModelReader::hasBundle()`, `src/Controller/DiagramController.php` `DiagramController::bundleDiagram()`, `DiagramController::depth()`. Tested: `tests/src/Unit/DiagramControllerUnitTest.php` `testBundleNotFound()`, `tests/src/Functional/DiagramFunctionalTest.php` `testAccess()`.
  - I27 A bundle's page reads the same config as the full diagram and sends a part of it, so it shows P4 nothing new. The walk over references visits each bundle once and stops at the depth, so a cycle can't extend it. Enforced: `src/ContentModelGraph.php` `ContentModelGraph::reach()`. Tested: `tests/src/Unit/ContentModelGraphUnitTest.php` `testReach()`.
  - I28 The **Content model** operation in the lists of bundles appears only to users with the permission, and the lists vary by permission in the cache. The link is a convenience: I1 guards the page. Enforced: `src/Hook/EntityOperationHooks.php` `EntityOperationHooks::entityOperation()`. Tested: `tests/src/Functional/DiagramFunctionalTest.php` `testOperation()`.
  - I29 The page sends the address of an edit form only when the current user passes the access check of its route. The address comes from the URL generator, and the label from the entity type definition or a constant. The link is a convenience: core guards the form. The page has a `max-age` of 0, so no user gets the links of another. Enforced: `src/EditLinks.php` `EditLinks::link()`. Tested: `tests/src/Kernel/EditLinksKernelTest.php` `testLinks()`.
- sinks: `Nexus.mount()` with the config, the annotations, the links and the saved layout, `compareConfig()` with the sync config and the annotations, and the element's `textContent`. Without a `theme` option, Nexus picks one from the `nexusTheme` browser storage key or the system theme

### S2 Status report requirement
- paths: `src/Hook/RequirementsHooks.php`, `src/NexusLibrary.php`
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

### S4 Library installation command
- paths: `src/NexusLibrary.php`, `src/NexusLibraryInstaller.php`, `src/Command/**`, `src/Drush/**`, `drexus.services.yml`
- reached by: P5, P7
- input: the HTTP response, the `--replace` flag, and the existing content of `libraries/nexus`
- invariants:
  - I16 The command runs only from the console, through Drush or the `dr` command of Drupal core. No route, form or hook calls the installer. Enforced: `drexus.routing.yml`, `src/Command/InstallLibraryCommand.php`.
  - I17 The address is a constant HTTPS URL with the pinned version. The only option is the `--replace` flag. Enforced: `src/NexusLibrary.php` `NexusLibrary::ARCHIVE_URL`.
  - I18 The whole archive must match the pinned SHA-256 digest, compared with `hash_equals()`, before it is decompressed or written. Until then it stays in memory, so no unverified data reaches the disk. SHA-256 covers the command and SHA-1 covers I7, because Composer supports only SHA-1 there. The digest comes from the same release that the archive does, so it protects against a later change of the archive and not against a release that was malicious when it was pinned. Enforced: `NexusLibraryInstaller::download()`.
  - I19 The request goes through the HTTP client of Drupal, so the proxy and certificate settings of the site apply. It follows at most 3 redirects, to HTTPS only. It accepts any host, because GitHub sends release files from another host whose name can change, and I18 decides whether the content is used. Each request stops after 10 seconds without a connection, after 120 seconds in total or after 10 MiB. A redirect starts a new request with new limits, so 3 redirects can take 480 seconds and transfer 40 MiB, but memory holds the body of 1 request at a time. Only status 200 is accepted. The client does not decode the content, so the digest covers the bytes of the release file. Enforced: `NexusLibraryInstaller::download()`.
  - I20 The archive is decompressed once, to at most 20 MiB. The installer reads the tar headers itself and never decompresses anything inside them, so an archive in an archive is rejected. It checks all entries before it writes the first one, and rejects the archive when any check fails: at most 1000 entries, only files and directories (no symbolic links, hard links or devices), and a size in plain octal that fits in the data. Each part of a path can hold only ASCII letters, digits, `.`, `_` and `-`, and cannot start with a dot, so absolute paths, `..` and dotfiles are rejected. A file must have a last extension in `NexusLibrary::EXTENSIONS`. No file or directory can have an extension in `NexusLibrary::BLOCKED_EXTENSIONS` anywhere in its name, in any case, because a web server can run `x.php.txt` as PHP. The blocked list names common server-side types, so it does not cover a server that runs other extensions. Files get mode `0644` and directories `0755`, whatever the archive or the umask says. Enforced: `NexusLibraryInstaller::extract()`, `NexusLibraryInstaller::readEntries()`.
  - I21 Extraction happens in a new directory with a random name and mode `0700` beside `libraries/nexus`, not in the system temporary directory. The library is moved into place only when it holds every file in `NexusLibrary::FILES`. Enforced: `NexusLibraryInstaller::install()`, `NexusLibraryInstaller::readEntries()`.
  - I22 An existing library, or a symbolic link in its place, stays unless `--replace` is set. This is checked before the download and again before the move, so a library that appears during the download stays too. With `--replace`, the old library is moved aside, and moved back when the new one cannot take its place. A symbolic link is removed without its target. When the old library cannot be moved back, it is never deleted, and the message names the directory that holds it. Enforced: `NexusLibraryInstaller::swap()`, `NexusLibraryInstaller::install()`.
  - I23 The temporary directory is deleted after success, and after any failure that PHP can catch, unless it holds the only copy of the old library (I22). When it cannot be deleted, a message names it. A killed process or a fatal PHP error, such as the memory limit, skips the cleanup and leaves a `libraries/.nexus-*` directory with mode `0700`. It can hold a part of the new library, or the old library when the process ends between the 2 moves. Enforced: `NexusLibraryInstaller::install()`.
  - I24 Messages hold no control characters, so text from the archive or the server cannot change the terminal or the log. Enforced: `src/NexusLibraryException.php` `NexusLibraryException::__construct()`.
  - The unit tests cover I17 to I24: `tests/src/Unit/NexusLibraryInstallerUnitTest.php`.
- sinks: the files in `libraries/nexus`, owned by the system user that runs the command, and the console output

### S5 Saved layout
- paths: `src/DiagramLayout.php`, `src/Form/**`, `drexus.routing.yml`, `drexus.permissions.yml`, `drexus.install`, `js/drexus.js`
- reached by: P1, P2, P4, P8
- input: the JSON in the hidden `layout` value of the form on the full diagram of the active config, and the confirmation of the reset form
- invariants:
  - I30 Both forms need the permissions `view nexus content model` and `save nexus diagram layout`. The controller builds the save form only for a user with both, so a request from anyone else submits nothing. Enforced: `drexus.routing.yml` `drexus.reset_layout`, `src/Controller/DiagramController.php` `DiagramController::diagram()`. Tested: `tests/src/Functional/LayoutFunctionalTest.php` `testAccess()`.
  - I31 Both changes go through the Form API, so a request without the form token of the user's session changes nothing. Enforced: core's form builder, through `src/Form/SaveLayoutForm.php` and `src/Form/ResetLayoutForm.php`. Tested: `tests/src/Functional/LayoutFunctionalTest.php` `testRejected()`.
  - I32 The layout is an object of at most 2 MiB of JSON that holds only integer coordinates, up to 1000000000 from the origin, keyed by ids of up to 1024 bytes. Any other part rejects the whole layout, and extra keys of a position are dropped. The ids are free text: they reach the page only as `drupalSettings` (I4), and Nexus ignores an id that the diagram lacks. Enforced: `src/DiagramLayout.php` `DiagramLayout::parse()`. Tested: `tests/src/Unit/DiagramLayoutUnitTest.php` `testParse()`.
  - I33 The module writes only the key `layout` in its own key-value collection, and never config. Enforced: `src/DiagramLayout.php` `DiagramLayout::save()`, `DiagramLayout::reset()`.
- sinks: the key-value store of the site, and the `layout` option of `Nexus.mount()` for every viewer

## Global invariants
- G1 The module sends config and annotations to the browser only on the `drexus.diagram` and `drexus.bundle_diagram` routes. Enforced: `src/Controller/DiagramController.php` `DiagramController::diagram()`, `DiagramController::bundleDiagram()`.
- G2 Only the command of S4 sends a request to another server. Enforced: `src/NexusLibraryInstaller.php` `NexusLibraryInstaller::download()`.
