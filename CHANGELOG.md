# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](http://semver.org/spec/v2.0.0.html).

## [Unreleased]
### Changed
- `docs/getting-started.md`: the Hyvä satellite's install command now requires
  `mage-os/module-digital-signature-hyva:^0.7`, like the core module's.

## [0.7.12] - 2026-12-21
### Fixed
- Hyva satellite: two more CI failures (phpstan's bootstrap, and the unit-test-extension/
  integration_test jobs failing on missing test directories). See `src-hyva/CHANGELOG.md`.

## [0.7.11] - 2026-12-21
### Fixed
- `src-hyva/composer.json`: the Hyva satellite's `composer install` still failed inside CI's full
  Magento install matrix even after the previous release's fix. See `src-hyva/CHANGELOG.md` for
  details.

## [0.7.10] - 2026-12-21
### Fixed
- `src-hyva/composer.json`: `composer install`/`require` of the Hyva satellite failed on every
  CI run with "could not be found in any version" for both of its declared dependencies. See
  `src-hyva/CHANGELOG.md` for details.

## [0.7.9] - 2026-12-21
### Fixed
- The v0.7.8 release's PHPStan job still failed: the baseline entry for
  `SetRequestedControllerTest.php`'s `Bootstrap::getObjectManager()` call undercounted by one,
  missing the call made by the shared `EnsuresCacheTagsDirectory::setUp()` trait. Corrected from
  2 to 3.

## [0.7.8] - 2026-12-21
### Fixed
- The v0.7.7 release commit's PHPStan job was failing on both the Core and Hyva repos: the
  `SetRequestedControllerTest` fixture's hand-rolled anonymous `RequestInterface` implementation
  didn't satisfy the Request contract `bitexpert/phpstan-magento` expects, and
  `Controller/Cart/SetRequested` called the deprecated `Quote::getResource()`. Replaced the
  fixture's request with the production `Magento\Framework\App\Request\Http` class, and injected
  `Magento\Quote\Model\ResourceModel\Quote` directly into the controller instead of calling
  `getResource()`. Added the resulting, now-legitimate PHPStan baseline entries.
- `.github/publish/dependabot-hyva.yml` dropped the `composer` ecosystem: both of the Hyva
  module's dependencies are unresolvable by Dependabot without extra config it cannot have
  (`mage-os/module-digital-signature` is VCS-only, `hyva-themes/magento2-theme-module` lives on
  Hyva's own paid private Composer repository), so every run failed with
  "could not be found in any version".

## [0.7.7] - 2026-12-21
### Changed
- `README.md`, `docs/getting-started.md` and `docs/troubleshooting.md` now point to the published
  `mage-os/module-digital-signature-hyva` satellite module (install commands, links) instead of
  describing it as "not published yet".
- `bin/publish.sh` now copies the GitHub CI scaffolding (issue templates, `check-extension`
  workflow, `check-extension.json`) to the Hyva repo too, not just Core. Added
  `.github/publish/dependabot-hyva.yml`, a `require-dev`-free `dependabot.yml` for the Hyva repo
  (Core's version ignores `phpunit`/`phpspreadsheet` major bumps that don't apply there).

### Fixed
- `Controller/Cart/SetRequested` now force-writes `quote.digitalsignature_requested` directly
  through the resource connection after `CartRepositoryInterface::save()`, working around a
  Magento/Mage-OS core defect: `VersionControl\Snapshot::isModified()` (used by `Quote`'s resource
  model) compares column values with a loose `!=`, under which `0 != null` is `false` in PHP, so a
  `NULL -> 0` transition on this nullable column was never recognised as a change and the whole
  `UPDATE` was silently skipped whenever it was the only field touched in that save - exactly this
  controller's case when a user deselects the signature checkbox on an already-settled cart. See
  `docs/internal/report-versioncontrol-snapshot-null-zero.md` for the full root-cause analysis and
  a minimal, module-independent reproduction. Covered by a new integration test,
  `Test/Integration/Checkout/SetRequestedControllerTest`.

## [0.7.6] - 2026-12-18
### Changed
- Updated `actions/checkout` from `4.4.0` to `7.0.1` in `.github/workflows/check-extension.yaml`.
- Configured `dependabot.yml` to ignore incompatible major bumps for `phpoffice/phpspreadsheet` (`>=3.0.0`) and `phpunit/phpunit` (`>=11.0.0`).

### Fixed
- Updated installation constraints in `README.md` and `docs/getting-started.md` from `^0.6` to `^0.7` and updated admin menu paths across `README.md` and `docs/*.md` to `Sales > Digital Signature > ...` (#10).

## [0.7.5] - 2026-12-18
### Fixed
- Replaced `Magento/Sales/_files/order.php` in the Observer and Plugin integration tests with a
  self-contained `Test/Integration/_files/order.php` fixture so test setup no longer pulls in
  `Magento/Catalog/_files/product_simple.php`. Saving that catalog product/category inside
  `Transaction::startTest()` triggered 144 `fopen(.../var/cache/mage-tags/mage---c8c_CAT_*)`
  warnings in `colinmollenhour/cache-backend-file` on `magento/project-community-edition:2.4.7-p10`
  before PHPUnit's test-level error handler was active.

## [0.7.4] - 2026-12-18
### Fixed
- `EnsuresCacheTagsDirectory`'s `setUp()` hook (v0.7.3) still ran too late: `@magentoDataFixture`
  is applied by a PHPUnit listener before `setUp()`/`setUpBeforeClass()` ever runs, so a
  fixture-driven save (e.g. `Magento/Sales/_files/order.php`) still hit the missing
  `var/cache/mage-tags` directory first - on `2.4.7-p10` as the same cascade as before, and
  newly on `2.4.8-p5` (always fail-fast-cancelled before, so never actually run until now) as a
  foreign key violation when the order fixture's own save silently failed. Moved the directory
  creation into its own data fixture, listed first in every affected test's
  `@magentoDataFixture` annotations.
- CI's `phpstan` job failed with ~470 errors because `bin/publish.sh` copies `tests/stubs/`
  into the published repository root and `phpstan.neon` only excluded `vendor/*`, causing
  PHPStan to analyse `tests/stubs/MagentoStubs.php` and shadow real `Magento\*` classes from
  `vendor/`. Excluded `tests/*` in `phpstan.neon` and added the new
  `Test/Integration/_files/ensure_cache_tags_directory.php` fixture to `phpstan-baseline.neon`.

## [0.7.3] - 2026-12-18
### Fixed
- `composer-audit` still failed after v0.7.2's PHP bump: Composer's `audit` command fails by
  default on abandoned packages too, not just real advisories, and this module has 2
  unrelated ones. Added `--abandoned=report` so only real security advisories fail the job.
- The PHPStan baseline regenerated for v0.7.2 was built against a real Magento install, but
  CI's `phpstan` job never installs Magento - it runs `composer install` inside the module's
  own directory, with `bitexpert/phpstan-magento`'s static stubs standing in for Magento's
  classes, and those stubs disagree with the real framework on some signatures. Regenerated
  the baseline against that same standalone setup instead.
- `EnsuresCacheTagsDirectory` (added in v0.7.2) created `var/cache/mage-tags` once per test
  class in `setUpBeforeClass()`, but `magento/project-community-edition:2.4.7-p10`'s CI
  sandbox resets `var/` between test *methods*, undoing it before the second method of any
  class ran. Moved the creation to `setUp()`, which runs before every method.

## [0.7.2] - 2026-12-18
### Fixed
- `composer-audit` ran on the module's floor PHP (8.1), where Composer's advisory-blocking
  policy made every version of `magento/framework` in the module's declared range
  unresolvable (each is blocked by a transitive CVE, or requires PHP 8.2+/8.3+); the job only
  audits the dependency graph, so it now runs on the module's ceiling (8.5) instead.
- The PHPStan baseline was generated against a stub-only scratchpad install and didn't match
  CI's real Magento install, causing most of its entries to come back unmatched there, plus
  new real findings; regenerated it against a real install and fixed the 3 genuine bugs it
  surfaced (`addExceptionMessage()`'s second parameter is `string|null`, not `Phrase`, in 3
  admin Save controllers).
- `PaymentSignaturePreferenceTest`'s guest-checkout test now skips when
  `Magento_OfflinePayments` isn't installed (e.g. `mage-os/project-minimal-edition`): without
  it, Magento substitutes the `checkmo` payment method with `Substitution`, whose
  `isAvailable()` always returns `false`, failing before this module's own wiring is reached.
- Every `Test/Integration` class that saves a product, order or category now ensures
  `var/cache/mage-tags` exists first: `colinmollenhour/cache-backend-file` expects that
  directory to already exist and never creates it, and some integration test sandboxes (seen
  on `magento/project-community-edition:2.4.7-p10` in CI) don't pre-create it either, causing
  144 cache-tag write errors across the whole suite.

## [0.7.1] - 2026-12-17
### Fixed
- `composer.json`'s `support.security` was a bare email address; Composer's schema requires a
  URL, which broke `composer audit`, PHPStan, the coding-standard check and Dependabot in CI.
  Points at `SECURITY.md` instead.
- `PaymentSignaturePreferenceTest` set a shipping method without enabling
  `carriers/flatrate/active` first (disabled by default in a fresh Magento install), failing
  every `integration_test` matrix entry in CI.

## [0.7.0] - 2026-12-17
### Added
- **Checkout**: the "signature requested" opt-in is now applied to the quote synchronously,
  in the same request that places the order (`PaymentInformationManagementPlugin`,
  `GuestPaymentInformationManagementPlugin`, `PaymentSignaturePreferenceApplier`), and carried
  to the order by a new `CopySignaturePreferenceToOrder` observer. Closes a race between the
  async "signature requested" AJAX call on the cart checkbox and order placement, where the
  order could be created before the preference was saved.
- First `Test/Integration` suite: real-DB coverage for the order-placed and invoice-created
  triggers (`TriggerHandler` via `etc/events.xml`), verified against a real Magento install
  (mandatory/optional template resolution, the `digitalsignature_requested` column round-trip,
  module-disabled short-circuit, and the "only on first invoice creation" guard). CI's
  `integration_test` job, disabled until now for lack of any test, is back to its default (on).
- `Test/Integration` coverage for the payment-signature-preference race fix: the
  `digitalsignature_requested` extension attribute is applied to the quote by the webapi_rest
  checkout plugins and copied to the order by `CopySignaturePreferenceToOrder`, for both a
  logged-in customer and a guest checkout through the masked cart id.
- `Test/Integration` coverage for `DispatchWebhook`: an active subscription receives a delivery
  row with the expected JSON payload, store-scoped and disabled subscriptions are skipped,
  `digital_signature/webhooks/enabled` gates the whole observer, and only a `status_change` log
  event triggers it.
- `Test/Integration` coverage for `DocumentScopePlugin`: an API consumer mapped to a store sees
  its documents through both `getById` and `getList`, an out-of-scope document is masked as a
  404, a disabled or unmapped consumer is fail-closed to zero results, and a non-integration
  caller (e.g. admin token) stays unrestricted.

### Fixed
- **Orders grid**: the "Generate signature documents" mass action never appeared in Sales >
  Orders because `massaction` was declared outside the `listingToolbar` the core grid expects
  it in.
- **PDF templates**: a template with merge fields (`{FIELD:...}`) but no `{WSIGN}` tag was
  accepted even though the provider has no signature box to place; it is now rejected like a
  template with no replaceable content at all. Merge field values are also re-encoded to
  Windows-1252 before being written into the PDF content stream, which uses single-byte simple
  fonts: UTF-8 bytes (e.g. the euro sign) were rendering as mojibake.
- **Translations**: escaped apostrophes (`\'`) in the CSV locale files rendered literally
  instead of as `'`; where the escape was in the translation key itself, the string stayed
  untranslated in every locale. Added the missing `it_IT` translation for the audit-trail
  configuration warning.
- **Admin menu**: moved under Sales instead of its own top-level entry.
- **Security**: provider credentials (WsSign/AdobeSign/DocuSign tokens, passwords, the DocuSign
  JWT private key) are now marked `#[\SensitiveParameter]` so PHP redacts them from uncaught-
  exception backtraces.

### Changed
- Adopted PHPStan level 8 (`bitexpert/phpstan-magento`) and the official Magento coding
  standard; fixed the real findings (missing `Http` narrowing before `getPostValue()`/
  `getPost()`, an unguarded possibly-null grid filter).
- Hardened the `check-extension` CI workflow: GitHub Actions pinned to commit SHAs, `contents:
  read` permissions, a `composer audit` job, and a Dependabot config; added `SECURITY.md` and
  `.gitattributes` export-ignore rules.
- Documentation (`README.md`, `docs/getting-started.md`, `docs/troubleshooting.md`) no longer
  gives install instructions for the Hyvä satellite module, which is not published yet.

## [0.6.5] - 2026-12-02
### Compatibility
- **Mage-OS 4.0.0** is now supported and verified: clean `composer require` (path-repository,
  `symlink:false`), `setup:install`, `setup:di:compile`, `setup:upgrade` (idempotent),
  `setup:static-content:deploy -f`, `module:disable`/`enable`, storefront and admin, Playwright
  PDF builder flow, unit suite (475 tests) on PHP 8.1 and 8.5. No code change needed.

## [0.6.4] - 2026-11-19
### Fixed
- **Magento DI compilation with PHP 8.1+**: avoid default constructor parameters containing
  instantiated service objects in `TagReplacer` and `SignatureStamp`. Compiled DI metadata
  serialized those defaults and later failed because `StreamObjectScanner` has no `__set_state()`.

## [0.6.3] - 2026-10-27
### Added
- **Dummy provider: visible signing stamp**: the test-only Dummy provider now draws a
  black-bordered box with "DUMMY SIGNED at HH:MM:SS" at the signature tag's exact position
  (reusing the font already added for the tag, no QR code), so a demo document visibly looks
  signed instead of coming back unchanged.

### Changed
- Raised the PDF incremental-update xref chain depth limit from 2 to 3 revisions: a document
  ready for signing already carries 2 increments (signature tag injected at template build time,
  signer's real email merged in at order time), and the new signing stamp adds a third.

## [0.6.2] - 2026-10-19
### Fixed
- **Dossier export leftovers with personal data**: a consumer or request killed while
  `ZipArchive` was writing left a partial `<archive>.XXXXXX` file in
  `var/digitalsignature/dossiers/` that no cleanup ever removed. The hourly cleanup cron now
  deletes these files after 24 hours, like the `tmp-` files of synchronous exports (files only,
  never directories).
- **Queued dossier export without a queue message**: if publishing to
  `digitalsignature.dossier.export` failed, the job stayed `queued` forever. The job is now
  removed and the admin sees the error.
- The "Recommended" provider badge in the admin configuration used an Italian source string,
  so it showed "Consigliato" in every language. Also translated "Platform URL" (Italian) and
  "Item" (Dutch). The same source-string fix is applied to the Hyvä satellite templates, which
  are not published yet.

### Documentation
- Installation: the package is not on Packagist yet, so README and the getting-started guide
  now register the GitHub repository with Composer before `composer require`.

## [0.6.1] - 2026-10-16
### Fixed
- **Audit trail compliance notice never shown, CRITICAL logged on every admin page** (0.6.0
  regression): the system message was registered on `MessageList` as `xsi:type="object"`, but the
  core resolves each entry through `ObjectManager::get()` and expects a class name. Every admin page
  logged `TypeError: ltrim()` and no system message was displayed, the module's own included. Now
  registered as `xsi:type="string"`, like the core messages.

### Compatibility
- **Mage-OS 3.6.0** (Magento 2.4.9 base) is now supported and verified: upgrade from 3.5.0 via
  Composer, `setup:upgrade` (idempotent), `setup:di:compile`, static content deploy,
  `module:disable`/`enable`, all five queue consumers start, REST ACL, storefront and admin,
  Playwright PDF builder flow, unit suite on PHP 8.1 and 8.5. No code change needed for 3.6.0
  itself; the fix above was found during this run.

## [0.6.0] - 2026-10-14
### Upgrade notes
- **Document generation stops after upgrading until the audit trail choice is made.** Set
  `digital_signature/audit_trail/data_collection` to `0` (opt out) or `1` (opt in, with
  `policy_ack` and `retention_days`) under Stores > Configuration > Mage-OS > Digital Signature >
  Audit trail. See [docs/audit-trail.md](docs/audit-trail.md).
- Run the new `digitalsignatureAuditTrailFetch` and `digitalsignatureDossierExport` consumers if your consumers are not started by cron.

### Added
- **Audit trail compliance choice (eIDAS)**: once Digital Signature is enabled, no document is
  generated until the merchant chooses explicitly whether to collect audit trail data (signer
  IP, provider certificates) and for how long. An unset choice is logged and skipped on
  automatic triggers and shown as an error on manual generation; opting out is a valid choice.
  A critical admin notice links to the setting while any enabled store has no valid choice.
- **Audit trail for DocuSign and Adobe Sign**: when collection is on, the module stores a SHA-256
  hash of the document before and after signing (every provider), and the reconcile cron fetches
  and stores DocuSign's Certificate of Completion / Adobe Sign's Audit Trail Report through the
  new `digitalsignatureAuditTrailFetch` consumer. wSign has no certificate API: hashes only.
- **Asynchronous dossier export**: selections up to `dossier_export/sync_threshold` (20) still
  download immediately, now streamed from a file with bounded memory; larger ones are queued,
  built by the `digitalsignatureDossierExport` consumer and listed in the new **Digital
  Signature > Dossier exports** grid (download, delete, progress), with an admin notification
  when ready or failed. Selections above `dossier_export/max_documents` (500) are refused. ZIPs
  are deleted after `dossier_export/retention_hours` (72) by the hourly
  `digitalsignature_dossier_export_cleanup` cron, which also fails exports that stopped making
  progress.
- **Download certificate** action in the Signature documents grid.
- **Export dossier (ZIP)** mass action in the Signature documents grid: each document's PDF, its
  provider certificate when available, and a `manifest.json` with hashes, provenance and the
  reason for any missing file. Immediate exports are streamed and unlinked; queued exports are
  stored temporarily under `var/digitalsignature/dossiers/`. New ACL resource
  `MageOS_DigitalSignature::document_dossier_export`.
- **Separate retention for audit trail personal data**
  (`digital_signature/audit_trail/retention_days`): the certificate, signer IP and
  authentication method are purged by the retention cron on that schedule even when the document
  retention is disabled; hashes and transaction id are kept.
- `AuditTrailCertificateProviderInterface` for third-party connectors that expose a certificate.
- Documentation: [audit trail guide](docs/audit-trail.md), plus updates to getting started,
  configuration reference, troubleshooting and the provider integration guide.

### Fixed
- `db_schema_whitelist.json` was missing the REST API and webhook tables
  (`mageos_digitalsignature_api_consumer`, `..._api_consumer_store`, `..._webhook_subscription`,
  `..._webhook_delivery`) since 0.3.0. It is now generated from a real installation.

## [0.5.1] - 2026-10-13
### Fixed
- **Public CI check-extension**: upgraded graycoreio actions to `v8.11.0` so `.github/check-extension.json`
  is properly read (disabling integration tests on the extension), and declared `allow-plugins` for
  `magento/*` and `dealerdirect` in `composer.json` to allow `coding-standard` to install and run.

## [0.5.0] - 2026-10-13
### Added
- **English developer documentation** in `docs/`: getting started, triggers and configuration
  reference, merge fields, REST API, outbound webhooks (with HMAC verification examples),
  available connectors, troubleshooting; the provider integration and testing guides are now in
  English too. A `context7.json` lets Context7 index the documentation.
- **Admin fields for the remaining quota settings** of wSign, DocuSign and Adobe Sign, which the
  code already read but could only be set from the command line: *Alert Threshold (remaining
  signatures)*, *When Quota Is Exhausted* (allow and log / block new requests), *Monthly Reset
  Day*, *Prepaid Pool Start Date* (validated as `YYYY-MM-DD`) and *Quota Alert Recipient*.
  Translated into all 8 locales.
- **Complete localization across all 8 supported locales**: added 46 previously unregistered
  strings to the translation dictionary and fully localized all 594 strings in `en_US`, `it_IT`,
  `es_ES`, `pt_BR`, `fr_FR`, `de_DE`, `nl_NL`, and `zh_Hans_CN`.

### Changed
- **REST/SOAP output of signature documents no longer includes internal fields**:
  `callback_token_hash`, `pdf_path` and `signed_pdf_path` are excluded from
  `GET /V1/digitalsignature/documents` and `/documents/:documentId`. They were never needed by
  an integration (PDFs are not downloadable through the API).

### Fixed
- The developer guide link in the provider configuration pointed to a private repository; it
  now points to the public one.
- Unit tests now also pass inside a real Magento/Mage-OS installation with PHPUnit 12 (as run
  by the `check-extension` workflow): data providers use attributes, mocks target the concrete
  `Order`/`Store` classes where the code calls their methods, and the standalone framework
  stubs now match the real signatures, so the same mistakes can no longer hide locally.
- Magento coding standard errors: removed `final` from the PDF cross-reference classes,
  explicit escaping in the statistics panel template, no `md5()` in export file names.
- Translation fixes in code: corrected hardcoded Italian base string in DocuSign client and
  removed string concatenation inside `__()` in Adobe Acrobat Sign client to enable static extraction.

## [0.4.2] - 2026-10-13
### Added
- GitHub issue templates (bug report, feature request) and a `check-extension` workflow that runs
  the Magento coding standard, `setup:di:compile` and the unit suite inside a Mage-OS install for
  every supported version.

### Fixed
- The standalone test manifest (`composer.test.json`) of the published package now requires
  `phpoffice/phpspreadsheet`, so `composer install && vendor/bin/phpunit` runs the full suite
  without missing-class errors.

## [0.4.1] - 2026-09-21
### Added
- **Mage-OS 3.5.0 compatibility verified** (Magento 2.4.9 base, PHP 8.5): clean `composer require`,
  `setup:install`, `setup:di:compile`, idempotent `setup:upgrade`, static content deploy and
  module disable/enable, no errors in the logs, storefront (home, login, cart) working, the full
  PHPUnit suite (312 tests) green on PHP 8.1 and PHP 8.5, and the Playwright admin flow passing.
  No changes to the module code were required for this. A "Compatibility" section in the README now
  lists the Magento, Mage-OS and PHP versions tested (Mage-OS 3.4.0 was verified natively earlier).
- **Admin-configurable status mapping for DocuSign and Adobe Sign**: both connectors now resolve
  the provider status to the internal status through `ProviderConfig::mapConfiguredStatus()` first
  (the same grid WsSign already had), falling back to the built-in pairs only when nothing is
  configured. The target is validated against the known internal statuses, so an admin can support
  a new provider status without a code deploy, and a connector can no longer reference a
  non-existent status constant.
- **Warning when DocuSign is in Demo/Sandbox mode**: the DocuSign box in the provider configuration
  shows a banner whenever the environment is not explicitly set to Production, every time the
  section is opened (not only at save time).
- Regression test asserting the cart signature checkbox stays wired to the current `cart.summary`
  container.

### Changed
- **E2E script is now locale-independent**: `tests/e2e/pdf-builder-flow.js` matches admin labels
  in both Italian and English (sign-in, menu, "New template", "Confirm Position", "Save", preview
  download) instead of Italian only, so it runs against any admin language. New optional
  environment variables `DS_E2E_CHROMIUM_PATH` and `DS_E2E_HOST_MAP` select a specific Chromium
  build and map the test domain to a local port without editing `/etc/hosts`.

## [0.4.0] - 2026-08-24
### Added
- **Provider cost & quota tracking**: a `Quota\Calculator` computes consumed/remaining quota per
  provider (WsSign, DocuSign, Adobe Sign, Dummy) from configurable quota type and limit, exposed
  via `QuotaStatusInterface`; a `Provider Quotas & Consumption` panel on the Signature Documents
  stats page shows a color-coded progress bar per provider (green/yellow/red) plus days remaining
  until cycle reset. A daily/hourly `digitalsignature_quota_check` cron job raises an admin
  notification and sends a `quota_warning` email once a provider crosses the warning or exhausted
  threshold, with configurable behavior when quota is exceeded (`ExceededBehavior`): when set to
  "Block new signature requests", `DocumentProcessor` refuses to dispatch to the provider once its
  quota is exhausted, failing the document with a permanent error instead of silently overshooting.
- **Document grid export**: an "Export ▾" dropdown on the Signature Documents admin grid exports the
  currently filtered/searched rows to CSV, XML, or XLSX. All three formats share the grid's column
  set and always exclude the generated/signed PDF paths and the callback token hash.

### Fixed
- **Remaining Italian comments and strings** (#1): translated the last leftover Italian text from the
  EN codebase standardization pass — an untranslated `__()` error message in the DocuSign client, and
  internal log/exception messages across 25 files (queue consumers, provider clients, controllers,
  observers, notifier) that were missed because they are plain internal strings rather than `__()`
  calls. User-facing translatable strings (`__()`, admin UI, email templates) were already fully
  translated in 0.3.0; this closes out the remaining internal-only Italian text.
- **Magento 2.4.5 compatibility**: `Controller/Adminhtml/WebhookSubscription/Edit.php` declared
  `execute(): Page|Redirect`, a union return type. Magento 2.4.5's DI compiler
  (`Interceptor::getReturnTypeValue()`) unconditionally calls `ReflectionType::getName()`, a
  method `ReflectionUnionType` doesn't implement, so `setup:di:compile` crashed on this class —
  and on 2.4.5 any admin controller with a union return type hits the same crash, since admin
  controllers are routinely intercepted by core plugins. Changed the return type to
  `\Magento\Framework\Controller\ResultInterface`, the interface both `Page` and `Redirect`
  implement — Magento's own recommended pattern for controller `execute()` methods, and
  unaffected by the compiler bug. Verified: `setup:di:compile` now completes cleanly against a
  real Magento 2.4.5 install with this module installed.
- **Document grid export (CSV/XML/XLSX)** (0.4.0 regression): all three formats failed with a
  generic server error. CSV/XML (core Magento grid export) were broken by a missing
  `selectionsColumn` on the listing, which the export button's JS needs to build its request;
  XLSX (this module's own controller) declared itself GET-only while the grid always POSTs,
  so `HttpMethodValidator` rejected every request before `execute()` ran.
- **`composer.json` made the module uninstallable on every real Magento release** (found while
  investigating backward compatibility): a single `>=103.0.4` floor had been copy-pasted onto
  every `magento/module-*` dependency, but each of those packages versions independently of the
  others — `magento/module-checkout`, `-config`, `-email`, `-media-storage`, `-quote`, `-store`
  and `-ui` never reach 103.x on any Magento release, including the latest (2.4.9). Replaced with
  per-package floors verified against the real Magento 2.4.4-2.4.9 dependency trees
  (repo.magento.com); `composer require` now resolves cleanly across that whole range.

### Verified
- **Backward compatibility**: confirmed against real Magento installs across the whole
  2.4.5-2.4.9 range (Composer resolution, `setup:install`, `setup:di:compile`, `setup:upgrade`,
  storefront) — see the fixes above for the one real module bug this surfaced.

## [0.3.0]
### Added
- **REST API for signature documents**: `getById`/`getList` (with standard search criteria) plus
  `generate`/`regenerate` actions exposed via `webapi.xml`, all secured by the module's own ACL
  resources.
- **Multi-store API scoping ("API Integrations")**: Magento integrations can be mapped to a
  restricted set of stores (`ApiConsumer` entity + admin CRUD); any REST caller resolved as an
  unmapped or disabled integration is fail-closed (sees no documents, cannot generate for
  out-of-scope orders) via `ApiConsumerScope` and a `DocumentRepositoryInterface` plugin.
- **Outbound webhooks**: a `WebhookSubscription` entity (admin CRUD) lets external systems
  subscribe to document status changes; each transition dispatches a Magento event, queues one
  signed HTTP delivery per active subscription (HMAC-SHA256, re-signed with the current secret on
  every attempt), and retries failed deliveries with exponential backoff (1'/5'/30'/2h) via a
  dedicated consumer and cron job. Deliveries that exhaust all attempts are marked failed and
  trigger an admin notification email. The signature is sent in the `X-Signature` header
  (`sha256=<hex>`), the JSON payload carries a `delivery_id` for receiver-side deduplication,
  delivery rows are claimed atomically (`sending` status) so parallel consumers never send the
  same POST twice, and permanent HTTP errors (4xx other than 408/429) fail immediately instead of
  burning the remaining retries. Target URLs are restricted to the `http`/`https` schemes.

### Changed
- **System-wide English codebase standardization**: all inline code comments, docblocks, system XML configuration labels/comments, exception/log messages, UI component labels, email templates, and primary translation keys (`__()`/`$t()`) have been standardized to English across the entire module. Updated `src/i18n/*.csv` (including `it_IT.csv` and all foreign locales) to use English source keys as the primary translation dictionary.

## [0.2.0]
### Added
- **PDF 1.5+ cross-reference stream support**: a custom parser (`ClassicXrefReader`, `XrefStreamReader`,
  `XrefChainResolver`, `DictFields`, `StartxrefLocator`) reads both classic and compressed
  xref tables, with real LibreOffice-generated PDF fixtures for round-trip testing. On-demand
  preview of the processed template is now available from the admin template form.
- **Precise-coordinate signature tag injection** (`SignatureTagInjector`): places the signature
  tag at exact page coordinates on both flat and nested page trees, supports indirect
  `/Resources` references, falls back to a dedicated embedded Helvetica font when the page has
  none (avoiding subset fonts that can't render the tag's characters), and prints the tag in a
  configurable color (invisible by default).
- **Signature reminders**: automatic reminder/escalation emails for documents awaiting signature,
  with a dedicated `EligibilityCalculator`, `SignatureReminder` cron job, new DB columns and
  config group, and translations for all supported locales.
- **eIDAS legal signature level**: each provider now exposes its legal level (e.g. Simple/Advanced/
  Qualified) with a disclaimer shown in the admin provider configuration block.
- **Available connectors catalog**: a DTO/model/block/template listing the signature providers
  that can be integrated, with cross-linked documentation.
- **Dynamic merge fields**: order and invoice data (order number, grand total, customer name,
  order/invoice date) can be substituted directly into PDF templates.
- **Document stats panel**: a live, DB-backed admin dashboard (5 summary cards) on document
  volumes and outcomes over a configurable period.
- **Visual PDF builder** (admin): a pdf.js-based frontend to preview a template and place the
  signature tag by clicking on the page, with a dedicated CSP collector, upload/preview/inject-tag
  controllers, and coordinate conversion between screen and PDF space.
- **DocuSign provider**: JWT Server-to-Server authentication (with session caching), envelope
  creation via AutoPlace anchor tab (`{WSIGN#`), status polling, signed PDF download and envelope
  cancellation (void).
- **Adobe Sign provider**: OAuth refresh-token authentication (with session caching), transient
  document upload, agreement creation/status polling/cancellation, signed PDF download and
  status mapping.
- Unit test suite for the DocuSign provider (`Docusign`/`Docusign\Client`, 39 tests), covering
  the JWT auth flow (cache hit/miss/corrupt, incomplete config, invalid key, account selection,
  demo/production environment), envelope lifecycle and HTTP error classification.
- Unit test suite for the Adobe Sign provider (`AdobeSign`/`AdobeSign\Client`, 35 tests), covering
  the OAuth refresh-token flow (cache hit/miss/corrupt, incomplete config), agreement lifecycle
  and HTTP error classification.
- The unit test suite can now be run standalone directly from this repository, without a full
  Magento installation: see `composer.test.json` and the "Running the test suite" section in the
  README.

### Fixed
- Ambiguous `created_at` column in the document statistics aggregation query.
- `Docusign::start()` passed a `Phrase` object to `sprintf()` instead of a string, causing a
  PHP type error.
- `Docusign::mapStatus()` referenced non-existent `Status` constants
  (`STATUS_IN_PROGRESS`/`STATUS_SIGNED`/`STATUS_REJECTED`/`STATUS_EXPIRED`), causing a fatal
  error on every real status returned by DocuSign during polling.
- Non-AMD loading of pdf.js and an admin fieldset switcher error in the visual PDF builder.
- File uploader mixin dropped the original upload response data (e.g. `files`) in its success
  callback.

## [0.1.0]
### Added
- Generation and digital signature of order contract documents through external providers
  (WsSign, plus a dummy provider for testing).
- PDF template management with dynamic placeholders and validation.
- Automatic triggers on order placed and invoice paid/created, plus bulk generation from the
  admin order grid.
- Asynchronous message queue processing for document generation and status refresh.
- Email notifications to the customer about the signature outcome.
- Digital signature opt-in in cart, minicart and checkout, for both the Luma and Hyvä themes.
- Dedicated customer-data section for minicart updates.
- Admin panel for templates, documents and provider configuration, with dedicated ACL resources
  and menu entry.
- Retention/cleanup cron for documents and a status reconciliation cron.
- PHPUnit test suite and CI pipeline (PHP lint, XML validation, unit tests, Magento Coding
  Standard) across a PHP 8.1-8.5 matrix.
- Technical guide for developing third-party signature providers.
- Translations for the main languages supported by Mage-OS.

### Changed
- Module license switched to MIT for open source distribution on the Mage-OS repository.
- Declared PHP compatibility extended to 8.1-8.5.
- Dependencies on core Magento modules declared explicitly in `composer.json` and `module.xml`,
  in line with the code's actual usage.
- Renamed the project for official distribution under the `mage-os-lab/module-digital-signature`
  repository: vendor/namespace changed from `Digitalway`/`Digitalway_FirmaDigitale` to
  `MageOS`/`MageOS_DigitalSignature` (and the Hyvä satellite to `MageOS_DigitalSignatureHyva`),
  Composer packages moved to `mage-os/module-digital-signature(-hyva)`, the frontName/route moved
  from `firmadigitale` to `digitalsignature`, config paths moved from `firmadigitale/*` to
  `digital_signature/*`, and the database tables/columns/indexes were renamed accordingly
  (`mageos_digitalsignature_*`).

### Fixed
- Decompression bomb in the PDF template parser.
- PDF template upload blocked by a core Media Gallery plugin.
- Invalid XML in `sales_order_grid.xml` (massaction nested inside `columns`).
- ARIA accessibility of the signature opt-in components in cart/minicart/checkout.

### Security
- Added a dedicated production-mode gate and document retention policy (GDPR compliance).
- Fixed IDOR and CSRF vulnerabilities on the signature provider callback controllers.
