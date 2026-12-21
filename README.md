# MageOS Digital Signature for Magento 2 / Mage-OS

Digital signature of order contracts through external providers (WsSign and others)

**[View the presentation page →](https://mageos-digitalsignature.sthdev04.myvdc.it/)**

---

## Overview

The **MageOS_DigitalSignature** module generates the contractual document for an order from a
customizable PDF template and hands it off to an external digital signature provider (e.g.
[WsSign](https://www.firmadigitale.com/)), tracking its status through signing, rejection or
expiry. Customers can opt in to the signature from the cart, minicart and checkout; admins
manage templates, documents and providers from a dedicated backend panel.

The module works with the **Luma** theme out of the box. For **Hyvä** (Tailwind/Alpine) stores,
the satellite module
[`mage-os/module-digital-signature-hyva`](https://github.com/mage-os-lab/module-digital-signature-hyva)
replaces only the frontend templates and reuses the same backend.

## Development process

This module is developed with AI assistance (Claude, Anthropic) under human review: every change —
including commits — is authored or reviewed by the maintainer before being merged or published. AI
involvement is disclosed here for transparency; it does not change responsibility for the code, which
remains with the human maintainer.

## Why agencies choose this module

- **A sellable feature, not just a technical add-on.** Digital signature on orders/contracts
  (B2B, financing, rentals, warranties) is something you can resell to your own clients as a
  service, not only a plugin you install.
- **No vendor lock-in.** The provider integration is pluggable: WsSign is the native, recommended
  connector, DocuSign and Adobe Sign are already implemented, and a documented pattern lets you
  build a custom connector for any regional/local provider — see the
  [sign provider integration guide](docs/sign-provider-integration.md). If a client's signature
  vendor changes, you don't rewrite the integration.
- **eIDAS compliance out of the box.** Each provider exposes its legal signature level (Simple/
  Advanced/Qualified) directly in the admin, with a disclaimer — a real objection-handler in
  front of legally cautious clients, especially in the EU/Italian market.
- **GDPR by design.** A configurable retention cron deletes PDFs and personal data (email/phone)
  of closed documents past the retention period, keeping only the audit trail — an easy line in a
  commercial proposal.
- **Low maintenance risk.** The suite has 450+ automated unit tests and runs standalone without a
  full Magento installation, which means fewer silent breakages after a Magento/dependency
  upgrade and fewer non-billable support hours.
- **End-client UX already built.** A visual PDF builder (click-to-place signature tag), a document
  statistics dashboard and automatic signature reminders are features you'd otherwise have to
  build from scratch to justify the price to a client.
- **Multi-language ready.** All strings are translated into 8 locales (it_IT, en_US, es_ES, fr_FR,
  de_DE, nl_NL, pt_BR, zh_Hans_CN), which matters for agencies serving multi-market clients.
- **Try before you commit.** The bundled `Dummy` provider simulates a full signature flow locally,
  with no real credentials, so you can evaluate or demo the module end-to-end before configuring
  a real provider.

## Features

- PDF document generation from a template with dynamic placeholders, validated on upload.
- Configurable automatic triggers (order placed, invoice paid/created) plus bulk generation from
  the admin order grid.
- Pluggable integration with external digital signature providers (WsSign included, plus a
  "dummy" provider for testing/development); see the
  [third-party sign provider integration guide](docs/sign-provider-integration.md).
- Asynchronous processing via message queue (`queue_consumer.xml`/`queue_publisher.xml`) for
  document generation and status refresh, with a reconciliation cron.
- Email notifications to the customer (document ready/signed/expired-rejected) and to the admin
  on final error, with configurable templates.
- Signature opt-in in cart, minicart and checkout, for the Luma theme, with ARIA
  support for accessibility.
- Retention/cleanup cron for documents and a dedicated production-mode gate (GDPR compliance).
- eIDAS audit trail (opt-in, explicit merchant choice required): SHA-256 hashes of the document
  before and after signing, DocuSign/Adobe Sign certificates fetched and stored automatically,
  and a ZIP dossier export (PDF + certificate + manifest) for disputes; see the
  [audit trail guide](docs/audit-trail.md).
- Admin panel for template and document management, provider configuration, with dedicated ACL
  resources and menu entries.

## Installation

1. Install the core module into your Magento 2 / Mage-OS project with composer. The package
   is not on Packagist yet, so first tell Composer where it lives:
    ```
    composer config repositories.mage-os-digital-signature vcs https://github.com/mage-os-lab/module-digital-signature
    composer require mage-os/module-digital-signature:^0.7
    ```
2. Enable the module:
    ```
    bin/magento setup:upgrade
    ```

**Hyvä stores**: install the frontend satellite as well, see its
[README](https://github.com/mage-os-lab/module-digital-signature-hyva#readme) for the exact
composer commands.

## Compatibility

The module has been installed, compiled (`setup:di:compile`), upgraded and exercised end-to-end
against every platform version below (the only compatibility fix needed so far was a return
type on Magento 2.4.5, already included; Mage-OS 3.5.0, 3.6.0 and 4.0.0 required no code changes):

| Platform | Versions tested |
|---|---|
| Magento Open Source | 2.4.5, 2.4.6, 2.4.7, 2.4.8, 2.4.9 |
| Mage-OS | 3.4.0, 3.5.0, 3.6.0, **4.0.0** (verified 2026-12-02) |
| PHP | 8.1, 8.2, 8.3, 8.4, 8.5 |

The unit test suite (475 tests) also passes on PHP 8.1 and PHP 8.5. Compatibility with newer
releases is not guaranteed until tested; please open an issue if you hit a problem.

## Configuration

Configuration lives under **Stores > Configuration > Mage-OS > Digital Signature**:

- **General**: module enable toggle, GDPR acknowledgement for production mode, default
  generation trigger, active signature provider, maximum retry attempts and the document limit
  per reconciliation run.
- **Email notifications**: sender, admin recipient, and templates for each event (document
  ready, signed, expired/rejected, error).

PDF templates and their placeholders are managed under **Sales > Digital Signature > Document
templates** in the admin panel; generated documents and their status under **Sales > Digital Signature >
Signature documents**.

## Documentation

- [Getting started](docs/getting-started.md): install, consumers and cron, first signed
  document with the dummy provider
- [Triggers and configuration reference](docs/triggers-and-configuration.md): templates,
  triggers, every config path, quotas, reminders, retention
- [Merge fields](docs/merge-fields.md): order data inside the PDF, custom fields
- [REST API](docs/rest-api.md): endpoints, authentication, store scoping
- [Webhooks](docs/webhooks.md): payload, HMAC verification, retries
- [Audit trail](docs/audit-trail.md): compliance choice, document hashes, provider certificates,
  dossier export
- [Available connectors](docs/available-connectors.md) and
  [building a provider connector](docs/sign-provider-integration.md)
- [Troubleshooting](docs/troubleshooting.md)
- [Testing](docs/testing.md)

## Running the test suite

The unit test suite runs standalone, without a full Magento installation (a set of minimal
framework stubs under `tests/stubs/` stands in for `magento/framework` and friends). The
module's own `composer.json` requires `magento/*` packages from the private
`repo.magento.com` repository, so it cannot be installed on its own for this purpose. Use the
dedicated test manifest instead:

```
COMPOSER=composer.test.json composer install
vendor/bin/phpunit
```

## Known limitations

- **Encrypted PDFs and PDFs using object streams (a PDF 1.5+ compression feature) are rejected at
  upload**, with an explicit error message. This is the most common cause of an unexpected
  rejection: **Adobe Acrobat's default export settings enable object-level compression**, as do
  many modern LaTeX distributions. If your template is rejected, disable "Object Level
  Compression" (or equivalent) in your PDF exporter's settings and re-export. **LibreOffice,
  Microsoft Word and Google Docs export PDFs without object streams by default**, so templates
  produced by those tools normally work without any changes. Cross-reference *streams* (a
  different PDF 1.5+ feature, also common) are fully supported.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.
