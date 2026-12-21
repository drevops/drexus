# Threat model: Drexus
<!-- threat-model-format: 1 -->

## System
Drexus is a Drupal module, published on Drupal.org as `drupal/drexus`, that site owners install on their own Drupal 11 or 12 sites.
It adds 1 administration page, `/admin/reports/nexus`, that passes the site's bundle and field configuration to the third-party Nexus JavaScript library, which draws it as a diagram in the browser.
The site owner installs Nexus separately into `libraries/nexus`; the module does not ship it.
`tests/`, `scripts/`, `.github/` and the other `export-ignore` entries in `.gitattributes` do not ship.

## Principals
- P1 Anonymous visitor: anyone who can reach the site. Controls: request paths. Trusted for: nothing.
- P2 Authenticated user without the `view nexus content model` permission. Controls: request paths and their own session. Trusted for: nothing on the diagram page.
- P3 Content structure administrator: holds the bundle or field administration permissions of core. Controls: bundle and field labels, descriptions and help text in active config. Trusted for: editing the content model, not for running script in another user's browser.
- P4 Diagram viewer: holds `view nexus content model` (marked `restrict access: true`). Controls: nothing the page reads. Trusted for: reading the full configuration of every bundle and field.
- P5 Site owner: installs the module and the Nexus library. Controls: the file at `libraries/nexus/dist/nexus.js`. Trusted for: everything.
- P6 Pull request author: opens pull requests against this repository. Controls: the code and scripts that CI runs. Trusted for: nothing beyond the pull request jobs (assumed).

## Assets
- A1 Site configuration: the bundle, field storage and field config, which reveals the site's structure and module settings.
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
- V2 A script injection finding names the config key P3 sets, the value, and the Drexus or Nexus code path that inserts it as HTML.
- V3 Run `ahoy test-functional` for the access tests in `tests/src/Functional/DiagramFunctionalTest.php`, and `ahoy test-javascript` for the behavior tests in `js/drexus.test.js`.

## Surfaces
### S1 Content model page
- paths: `drexus.routing.yml`, `drexus.permissions.yml`, `drexus.libraries.yml`, `drexus.links.menu.yml`, `src/Controller/**`, `js/drexus.js`
- reached by: P1, P2, P3, P4
- input: bundle and field config in the active config storage (set by P3), the site name, and the Nexus script at `/libraries/nexus/dist/nexus.js` (set by P5)
- invariants:
  - I1 The `drexus.diagram` route requires the `view nexus content model` permission. Enforced: `drexus.routing.yml` `drexus.diagram`.
  - I2 The permission is marked `restrict access: true`. Enforced: `drexus.permissions.yml` `view nexus content model`.
  - I3 The controller reads only config names under the content model prefixes, and takes no request input. Enforced: `src/Controller/DiagramController.php` `DiagramController::PREFIXES`, `DiagramController::modelConfig()`.
  - I4 Config reaches the page only as `drupalSettings`, which core encodes as JSON. Enforced: `src/Controller/DiagramController.php` `DiagramController::diagram()`.
  - I5 The behavior writes its own messages with `textContent`. Enforced: `js/drexus.js` `Drupal.behaviors.drexus`.
- sinks: `Nexus.mount()` with the config, and the element's `textContent`

### S2 Status report requirement
- paths: `src/Hook/**`
- reached by: P5
- input: whether `libraries/nexus/dist/nexus.js` exists under the Drupal root
- invariants:
  - I6 The requirement checks a fixed path under `app.root` and interpolates only constants into its description. Enforced: `src/Hook/RequirementsHooks.php` `RequirementsHooks::runtimeRequirements()`.
- sinks: the status report page

### S3 Development and CI tooling
- paths: `composer.dev.json`, `renovate.json`, `scripts/.eddy-tooling-version`, `.github/workflows/*.yml`
- reached by: P6
- input: the pull request's code, the Nexus release archive downloaded from GitHub, and the action and image updates that Renovate opens. Renovate merges every update automatically apart from the actions of `assign-author.yml`, `deploy.yml` and `draft-release-notes.yml` and the Docker images, such as the Semgrep image in `audit.yml`. The Semgrep image runs with the workspace mounted and `security-events: write`, but gets no token.
- invariants:
  - I7 Composer installs Nexus only after the archive's SHA-1 matches the pinned sum. Enforced: `composer.dev.json` `repositories.nexus.package.dist.shasum`.
  - I8 Every workflow starts from `permissions: {}`. Enforced: `.github/workflows/*.yml` top-level `permissions`.
  - I9 The deploy job reads the `DEPLOY_*` secrets only through the `release` and `canary` environments, and only `canary` has no reviewers. Enforced: `.github/workflows/deploy.yml` job `environment`. The job runs on `workflow_run`, so its ref is always the default branch and the environments' branch policy never filters by the tested branch. The `environment` job's `if` and its selection step decide which runs reach the secrets: `canary` goes only to the commit at the tip of the default branch or of a branch matching `^[0-9]+\.x$`, and every other branch and tag takes `release`. Who can create a branch with a major branch name is set by the repository's rulesets, outside this repository.
  - I10 The `Assign author` job skips pull requests opened by `renovate[bot]`, and Renovate never merges an update of its action on its own, so the update runs with the `pull-requests: write` token only after a reviewer merges it. Enforced: `.github/workflows/assign-author.yml` job `if`, and the `automerge: false` package rule in `renovate.json`.
  - I11 Renovate never merges a Docker image update on its own, because a digest with no release timestamp skips the 3-day release-age wait. Enforced: `renovate.json` the `docker` package rule with `automerge: false`.
  - I12 The deploy job installs the exact `drevops/eddy-tooling` release that the repository names, because it runs that release with the deploy key. Enforced: `scripts/.eddy-tooling-version` holds an exact version, such as `1.5.4`, and no range.
- sinks: the Composer extraction into `build/web/libraries/nexus`, the deploy push

## Global invariants
- G1 The module sends config to the browser only on the `drexus.diagram` route. Enforced: `src/Controller/DiagramController.php` `DiagramController::diagram()`.
