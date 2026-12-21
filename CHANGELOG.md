# Changelog

All notable changes to this project will be documented in this file.

The format is based on Keep a Changelog, and this project adheres to Semantic Versioning.

## [Unreleased]

## [1.15.3] - 2026-12-21

### Fixed
- **An email's heading is its subject, not the word "subject".** The shared header's heading was
  `{{title|subject}}`, and the text after `|` is printed as it stands when there is no value. The
  body, which includes the header, was rendered before the title was set, so every template with
  the header was headed "subject" unless the sender passed a `title`. The renderer now sets
  `title` and `subject` before it renders the body: the heading is the template's own subject
  (an edited one included), or the `title` the sender passed. A header you edited that still says
  `{{title|subject}}` works too.
- **A button has one label.** `{{else}}` was never supported and a conditional inside another one
  ended at the first `{{/if}}`, so the default and welcome templates' button read
  "OpenGet Started", and an email without a link kept a stray `</a>`. `{{#if}}` blocks now nest and
  take an `{{else}}`; a template you edited that uses them is fixed too.

### Security
- **A value can't act as template code.** Rendering read its own output again, so a value shown
  through the header, footer or another partial could contain `{{{name}}}` and put unescaped HTML,
  such as a link, in the email, or `{{otp}}` and show another variable. A template is now rendered
  in one pass and values are only ever text. A sender that relied on placeholders inside a value
  (`{{name}}` in a `message`) must fill them in before sending.

## [1.15.2] - 2026-12-10

### Fixed
- **A template's test send names the site and the year.** The test send filled every placeholder
  with its sample, and `{{app_name}}`'s sample is "Glueful", so a site's test email read "Welcome
  to Glueful" and "© Glueful. All rights reserved." with no year, while its real emails named the
  site. The test send now fills `{{app_name}}` and `{{current_year}}` the way a real send does
  (`APP_NAME` and the date, through the new `EmailNotificationProvider::siteVariables()`), and the
  template list shows the site's name as `{{app_name}}`'s sample. `TemplatesController` takes the
  provider as a new constructor argument; the container autowires it.

## [1.15.1] - 2026-12-06

### Fixed
- **The extension boots without an encryption key.** `boot()` resolves the email channel, which
  reads its settings through `SettingsRepository`, and the repository was built with the
  framework's `EncryptionService`, whose constructor throws while `APP_KEY` is empty. Since
  glueful/framework 1.99 a throw in an extension's `boot()` stops the boot, so an install with no
  key yet could not run any command, including the one that generates the key. The provider now
  builds the repository with `makeSettingsRepository()`, which defers the encryption service to the
  first SMTP password read or write. Storing the password still needs the key.

## [1.15.0] - 2026-12-03

### Added
- **Route switch `emailnotification.routes.enabled`** (env `EMAIL_NOTIFICATION_ROUTES_ENABLED`,
  default on). Switching it off removes every `/email/*` admin API route (templates and settings)
  while the email channel, template registry, renderer and settings services keep working, for
  hosts that mount their own API. It is a framework route switch declared by
  `EmailNotificationServiceProvider::register()`
  (`EmailNotificationServiceProvider::ROUTE_SWITCHES`), so its value is part of the cached route
  table's signature and flipping it rebuilds the table.

### Upgrade notes
- Requires `glueful/framework` ^1.96.0 (route switches).
- No behaviour change by default: the switch is on, so every route registers as before.

## [1.14.1] - 2026-11-30

### Fixed
- **`{{app_name}}` follows APP_NAME.** When the sender passed no `app_name`, the provider read it
  only from this extension's own `emailnotification.app_name`, which apps rarely set, so subjects
  went out as "Your Glueful Application verification code" even with `APP_NAME` set. It now falls
  back to the framework's shared mail variables (`services.mail.templates.global_variables.app_name`,
  which reads `APP_NAME`), then `app.name`, before the old default.

### Upgrade Notes
- No configuration changes. Since glueful/framework 1.92.1 runs `beforeSend()` for this
  extension, apps that never set `emailnotification.app_name` have been sending "Glueful
  Application" in subjects and footers; after this release they send their `APP_NAME`. An app that
  set `emailnotification.app_name` keeps that value.

## [1.14.0] - 2026-09-23

### Added
- **The settings API says what each mailer takes.** `GET /email/settings` carries `capabilities`:
  per mailer, the transports it offers, the settings each of those reads, and whether a keyed
  transport has its key. A form built for SMTP showed empty Host, Port and Encryption boxes
  against a provider bridge that has none of them.
- **A mailer that sends two ways can be told which to use.** `transport` is a saved setting,
  applied to the mailer that offers it — Brevo through its API (`brevo+api`) or its SMTP relay
  (`brevo+smtp`). A transport the chosen mailer does not offer is refused with 422.

### Fixed
- **Credentials reach the mailer whose transport reads them.** The stored username and password
  were only ever applied to the `smtp` mailer, so a credential saved against `brevo+smtp` did
  nothing. The stored values now apply to exactly the settings the effective transport reads.

## [1.13.0] - 2026-08-17

### Added
- Declares the Glueful schema manifest (migration descriptors, requires.extensions, structural
  verifier); requires framework >=1.79.0 for schema-on-enable participation. Migrations are now
  registered by the manifest, not by provider boot.

## [1.12.0] - 2026-07-05

### Added
- Editable layout partials: `layout`, `header`, `footer`, and a new `styles`
  partial join the templates admin API (`partial.{name}` keys in the same
  override store — body-only, engine-linted, reset-to-default). The layout's
  embedded CSS moved into the `styles` partial (included bare in the layout
  `<head>`; the partial carries its own `<style>` wrapper so the templates
  stay IDE-parseable), making a styles override the clean way to restyle
  every email without touching layout structure. The `default` template
  became body-only like the other four — it previously shipped as a full
  document with a duplicated, drifting copy of the CSS that bypassed the
  layout entirely; it now renders through the layout + shared styles. Partial resolution
  is DB-first everywhere: the engine and the layout wrapper consult the
  override store before shipped files.

## [1.11.0] - 2026-07-05

### Added
- Definition-first email templates backed by `glueful/extension-contracts`. Templates are now
  registered through `EmailTemplateRegistry`, can be overridden in the `email_templates` table,
  and are managed through the new `/email/templates` admin API guarded by
  `email.templates.manage`.
- Database-backed email transport settings in `email_settings`, with per-send resolution over the
  existing `services.mail` defaults. SMTP passwords are encrypted at rest and API responses expose
  only `password_set`.
- `/email/settings` admin API for reading, saving, and testing the effective email settings.
- Real test-sends: `POST /email/templates/{key}/test` and `POST /email/settings/test` send an
  actual message to an operator-supplied (validated) address through the normal formatter path —
  template test-sends render the SAVED override (or default) with the definition's placeholder
  samples, and the domain policy applies exactly as in production. `transport_misconfigured`
  maps to 422; other transport failures to 502.
- `email.templates.manage` permission declared via `ServiceProvider::permissions()` (Aegis
  catalog sync), enforced on every route by the new `email_permission` middleware — the
  extension's first HTTP surface.
- `EmailChannel::createTransport()` is now protected (the transport seam): tests can subclass
  with a capturing transport and assert the actual message content sent.

### Changed
- Email subjects are now template-owned and rendered through the same placeholder engine as email
  bodies — via the new `TemplateEngine::renderPlain()` (identical pipeline, NO HTML escaping on
  interpolation: a subject header is plain text, so `Q&A Hub` never arrives as `Q&amp;A Hub`).
  Send callers choose a registered template key and provide data; they no longer pass a trusted
  subject string for the rendered message.
- `EmailChannel` resolves settings on every send, so DB changes apply to the next message without a
  restart or channel rebuild.

### Removed
- Removed the enhanced/payload-selected template branch. Payload-supplied `template` names no
  longer select files; all rendering funnels through registered template keys and unknown keys fail
  loudly.
- Removed the retired template path/mapping config model. File-guessing via extension mappings and
  custom paths is replaced by registry definitions plus DB overrides.

## [1.10.0] - 2026-06-13

### Security
- **The recipient domain policy now covers every recipient and blocks subdomains.** Only the primary recipient was checked against `security.allowed_domains`/`blocked_domains`; cc/bcc addresses were added to the message unchecked, so an allowlist meant to stop outbound leaks was bypassable via a cc field. Every recipient (primary, cc, bcc) is now validated fail-closed — any disallowed (or non-string) entry returns the non-retryable `blocked_domain` failure. The blocklist also gains subdomain matching (blocking `evil.com` now blocks `sub.evil.com`); the allowlist deliberately stays exact-match, since widening it to subdomains would silently loosen the permitted set.

- **Template engine now HTML-escapes all interpolated notification data.** `EmailFormatter` interpolated `{{variable}}` values raw into HTML, so any user-influenced value (display name, message) could inject markup/links into outgoing mail — including password-reset and 2FA messages. Every `{{var}}`/`{{var|default}}` interpolation (and the default literal) is now escaped with `htmlspecialchars(ENT_QUOTES | ENT_HTML5)`. A new raw triple-mustache `{{{var}}}` syntax exists for slots that intentionally receive pre-rendered HTML — the shipped layout's `{{{content}}}` is the only such slot. `action_url`/`reset_url` values are blanked unless their scheme is http(s) (relative URLs pass; malformed URLs are rejected), so `javascript:`/`data:` payloads can't reach href slots. Plain-text generation is unaffected (`htmlToText()` already entity-decodes).
- **Attachment and embedded-image paths are now confined to allowed directories.** Paths from notification data went straight to Symfony's `attachFromPath()`/`embedFromPath()` with at most a `file_exists()` check, letting any caller who can influence notification data exfiltrate arbitrary readable files (`.env`, keys) to a recipient of their choosing. A new `AttachmentPathValidator` — the single chokepoint for both the standard and enhanced send branches — accepts a path only when `realpath()` resolves it inside an allowed base (`security.attachment_allowed_paths`; default: the application storage directory), with sibling-dir-safe prefix matching (`/app/storage-evil` cannot pass for `/app/storage`). A rejected path is a loud, non-retryable `invalid_attachment` failure with an ERROR log naming the path — never a silent skip.
- **No more secrets or payload values in logs and diagnostics.** Transport failures logged the entire notification payload (OTP pins, password-reset tokens/URLs, PII) — values the log sink's key-name-based redaction cannot catch; the failure log now records only payload keys plus the `subject`/`type`/`template_name` identifiers. `EmailNotificationProvider::getExtensionInfo()` returned the full merged mail config (SMTP/API credentials) to any diagnostic surface; it now returns a credential-free summary (default mailer, transport type, from address, boolean feature flags).
- **Misconfigured transport no longer silently discards mail while reporting success.** `EmailChannel::createTransport()` fell back to the `null://null` transport on a missing SMTP host, missing provider-bridge credentials, or any transport-factory failure (including a broken failover chain) — `sendNotification()` then returned success while every message vanished. Each path now throws `TransportMisconfiguredException`, surfaced as a non-retryable `transport_misconfigured` failure result with an ERROR log (config keys only — never credential values). Explicitly configured null sinks (`transport: 'null'` / `null://` DSN) keep working. Also hardened DSN construction: SMTP `host` is validated against a hostname/IP pattern before interpolation (rejects smuggled authorities like `smtp.legit.com@evil.com`), `port` is cast to int, the Brevo SMTP username is URL-encoded like the password, and disabling TLS peer verification now logs a warning.

### Fixed
- **The enhanced template send path now honors its template name and keeps cc/bcc/reply-to.** `EnhancedEmailFormatter::buildEmailFromTemplate()` ignored its `$templateName` parameter — `data['template']` acted only as an accidental feature flag while the actual template came from `data['type']`/`data['template_name']` (usually the default). The name is now fed into the parent's selection key (an explicit `data['template_name']` still wins). The enhanced branch of `EmailChannel::createEmail()` also returned early before the standard branch's cc/bcc/reply-to handling, silently dropping them; both branches now apply cc/bcc (policy-validated beforehand) and config `reply_to` through one shared helper so they cannot drift.
- **One channel, one engine: removed the provider's dead parallel channel wiring.** `EmailNotificationProvider::initialize()` built a second `EmailChannel` with the plain `EmailFormatter` and the opposite config-merge precedence to the live DI channel (the framework never invokes that path — it only stores the provider for beforeSend/afterSend hooks). The provider now receives the shared DI-built channel and registers that same instance; its merged config copy is documented as hook/diagnostics-only. `isEmailProviderConfigured()` also validated against transport names that don't exist (`ses`, `mailgun`, `sendgrid`, `postmark`) so credential validation never ran for any API provider — it now switches on the real values (`ses+api`, `mailgun+api`, `sendgrid+api`, `postmark+api`, `brevo+api`, `brevo+smtp`), checks the credential keys each factory actually requires (Mailgun: `key`, not `secret`), passes credential-less transports (`null`/`log`/`array`), and fails closed on unknown transports. The provider's `initialize()` failure log now records config keys only, never values.

### Added
- `logging.enabled` config key (env `MAIL_LOG_RESULTS`, default `false`). The provider's `afterSend()` result logging was gated on this key but it was defined nowhere, making the feature unreachable; it now works and logs recipient/subject/type only (no payload values).

### Removed
- `TransportFactory::createRoundRobin()` — dead code with zero callers and no corresponding config surface.
- Dead config blocks that nothing reads: `queue.*` (the extension manages no queue), `events.*` (no event dispatch exists in the extension), `templates.processing.*` (`minify_html`/`inline_css`/`auto_text_version` were loaded but never applied — the loading lines are gone too), and the unread `debug.log_all_emails`/`preview_mode`/`test_email` keys (`debug.enabled` stays).
- `EmailChannel::getQueueSize()` — zero callers, and it read the framework-level `queue` key instead of any extension config.
- `EmailNotificationProvider::getMetrics()` — zero callers, not part of the `NotificationExtension` contract, and its hand-rolled SQL aggregations over the `notifications` table were never verified against the real schema. Delivery metrics are owned by the framework's `NotificationMetricsService` (via `NotificationService::getMetricsService()`), fed by the structured `NotificationResult` this channel already returns per send.

### Documentation
- **README aligned with actual behavior.** Removed claims for features that don't exist (queue integration/monitoring, round-robin transport, rate limiting, template caching, `/health/email`–`/metrics/email` endpoints, a `test:email` command); corrected env vars (`EMAIL_DEBUG` → `MAIL_DEBUG`, dropped unread `MAIL_QUEUE_*`/`MAIL_TEMPLATE_CACHE*`/`MAIL_RATE_LIMIT_PER_MINUTE`); template list corrected to the 6 shipped templates including `two-factor-pin`. Documented this round's behavior: automatic HTML escaping with `{{{var}}}` raw opt-out, URL scheme validation, the cc/bcc + subdomain domain-policy semantics, attachment path confinement, the `transport_misconfigured`/`invalid_attachment` failure codes, and `MAIL_LOG_RESULTS`.

## [1.9.0] - 2026-06-11 — Recipient Domain Policy & Hardening (Framework 1.51)

### Added

- **Recipient domain policy.** `EmailChannel` now enforces an optional allow-list /
  block-list on the recipient's domain (`security.allowed_domains` / `security.blocked_domains`,
  each a comma-separated string or array) **before** sending. A disallowed recipient yields a
  non-retryable `NotificationResult` failure (`blocked_domain`) and no mail is sent. With
  neither configured, all domains are allowed (prior behavior).
- **A test suite** (the extension previously had none). Covers the domain policy
  (allow/block/no-policy/no-recipient), `sendNotification()` success/failure result mapping via
  Symfony's null transport, `TransportFactory` DSN/transport building, and `EnhancedEmailFormatter`
  instantiation. Adds `phpunit.xml`.

### Changed

- **`EnhancedEmailFormatter` is now the default formatter** for `EmailChannel` (and registered
  in `services()`), so the enhanced-template path (priority, embedded images, attachments,
  custom headers) is actually reachable. Twig remains opt-in (off by default), so no
  optional `twig/twig` dependency is required.
- **Config honesty.** Removed config blocks that were defined but never enforced anywhere
  (`rate_limit.*`, `monitoring.*`, `performance.*`, `security.content_scanning`/`verify_ssl`,
  and the dead `events.listeners` entry pointing at a removed class). The README's
  corresponding "Performance Monitoring / Rate limiting" and over-broad "Enhanced Security"
  claims were removed/replaced with the real recipient-domain-policy docs; fixed the stale
  "Version 1.0.0 / Glueful 1.22.0" header.

### Fixed

- **`EnhancedEmailFormatter` was uninstantiable.** Its constructor called
  `parent::__construct($templates, $options)`, but the base `EmailFormatter` requires an
  `ApplicationContext` first -- so constructing it threw a `TypeError`, and the `EmailChannel`
  enhanced-template path (priority, embedded images, attachments, custom headers) could never
  run. The constructor now accepts and forwards `ApplicationContext`, and exposes
  `isUsingTwig()` (the Twig-enabled flag was previously write-only).
- **PHPStan raised to level 8 and green** (was 16 errors, then level 5): fixed the constructor
  type error, removed an unreachable statement in `EmailFormatter::renderTemplate()` and five
  dead duplicate transport methods in `TransportFactory`, and added a `phpstan.neon.dist` that
  ignores the optional `twig/twig` (`suggest`) class references. Reaching level 8 also added
  array-shape (`array<string, mixed>` / `array<int, string>`) annotations across all public
  signatures and fixed real robustness gaps surfaced by levels 7–8: `preg_replace`/
  `preg_replace_callback` returning `null` on a backtrack-limit failure (now falls back to the
  unmodified input instead of producing a `null` string), `glob()` returning `false` in
  `EmailFormatter::registerDefaultTemplates()` (now `?: []` so the `foreach` is always iterable),
  and `file_get_contents()` returning `false` before `json_decode()` in `composerVersion()`.
- **Debug-log gate never fired.** `process()` checked `!empty($this->config['debug'])`, but
  `debug` is configured as an array (`['enabled' => false, ...]`), so the check was always
  truthy and the debug log path ran regardless of the flag. Now keys off
  `$this->config['debug']['enabled']`.
- **`getMetrics()` bypassed the container.** It built a `new \Glueful\Database\Connection()`
  directly instead of resolving from the application context; now uses
  `app($this->context, Connection::class)` so the pooled/configured connection is reused.
- **Code-style standard switched from the deprecated `Squiz` to `PSR12`** (`composer phpcs` /
  `phpcbf`), matching the framework and the other extensions; `src/` is clean under PSR-12.

## [1.8.0] - 2026-06-06 — Notification Subsystem Refinement (Framework 1.51)

### Added

- **Structured channel results.** `EmailChannel` now implements `Glueful\Notifications\Contracts\RichNotificationChannel` and returns a `NotificationResult` from `sendNotification()` — surfacing the Symfony provider message id, send latency, and stable error codes (`no_recipient` → non-retryable, `transport_exception` → retryable). The framework dispatcher (1.51.0+) records these per channel; the legacy `send(): bool` contract is preserved by delegating to `sendNotification()`.

### Changed

- **Minimum framework requirement raised to `glueful/framework >=1.51.0`** (`require-dev` pinned to `^1.51.0`).
- **Channel/hook registration migrated to the framework's extension helpers.** `EmailNotificationServiceProvider::boot()` now calls `registerNotificationChannel()` / `registerNotificationExtension()` instead of reaching into the container by hand. This is now the **only** wiring path — framework 1.51.0 stopped hardcoding the `EmailNotification` provider in its notification jobs, so an extension that doesn't register from `boot()` won't auto-wire into the shared dispatcher used by async dispatch/retries.
- **Retry config moved to the channel-agnostic key.** Framework 1.51.0 reads notification retry options from `notifications.retry` (was `emailnotification.retry`). The provider now merges its `retry` block under `notifications.retry` in `register()`, so existing `MAIL_RETRY_*` env tuning keeps working with no app change.

### Fixed

- **Extension version reporting.** `composerVersion()` read a non-existent top-level `version` key (returning `0.0.0` to the CLI/diagnostics); it now reads the canonical `extra.glueful.version`.

### Notes

- The active email-delivery path (formatting, transports, failover) is unchanged. The rich result is captured by sending through the configured transport directly (equivalent to the prior `Mailer::send()` path, which used no Messenger bus).

## [1.7.0] - 2026-06-05 — Framework 1.50 Compatibility

### Changed

- **Minimum framework requirement raised to `glueful/framework >=1.50.1`** (`require-dev` pinned to `^1.50.1`).
- Widened the `symfony/http-client` suggestion to `^6.3 || ^7.0` (the framework ships Symfony 7.4).

### Removed

- **`EmailNotificationListener`** (`src/Listeners/EmailNotificationListener.php`). It implemented `Glueful\Events\EventListener`, an interface **removed** in the framework's current event system (now `EventSubscriberInterface` registered via `EventService::subscribe()`). The listener was never registered (dead code) and broke static analysis against 1.50. If email-event retry/metrics are wanted, wire them as an `EventSubscriberInterface` subscriber.

### Notes

- Compatibility + cleanup release — **no change to the active email-delivery path** (channel registration, formatting, transports all unchanged). Requires Glueful Framework 1.50.1+.

## [1.6.0] - 2026-05-28

### Added
- **`two-factor-pin` email template** (`src/Templates/html/two-factor-pin.html`): Renders the 6-digit PIN for the framework's core email-PIN 2FA feature (Glueful Framework 1.45.0 "Fomalhaut"). Mirrors the existing `password-reset`/`verification` templates (`{{> header}}` / `{{> footer}}` partials) and uses the `{{pin}}` and `{{ttl_minutes}}` variables dispatched by `TwoFactorService`.

### Notes
- No breaking changes; no API changes. Purely additive — the template is only used when paired with Glueful Framework 1.45.0+ and `TWO_FACTOR_ENABLED=true`. Older framework versions simply ignore the unused template.
- Framework requirement unchanged (`>=1.30.0`).

## [1.5.0] - 2026-02-09

### Changed
- **Framework Compatibility**: Updated minimum framework requirement to Glueful 1.30.0 (Diphda release)
- **Exception Imports**: Migrated from deleted legacy bridge class to modern exception namespace
  - `Glueful\Exceptions\BusinessLogicException` → `Glueful\Http\Exceptions\Domain\BusinessLogicException` in `EmailFormatter`
- **composer.json**: Updated `extra.glueful.requires.glueful` to `>=1.30.0`, version bumped to `1.5.0`

### Notes
- No breaking changes to extension API. Import path change is internal.
- Requires Glueful Framework 1.30.0+ due to removal of legacy exception bridge classes.

## [1.4.0] - 2026-02-06

### Changed
- **EmailFormatter**: `applyLayout()` now searches `custom_paths` first, then falls back to the default templates path, consistent with partial and template resolution.
- **EmailFormatter**: `includePartial()` now searches `custom_paths` first, then extension defaults.
- **EmailFormatter**: `registerDefaultTemplates()` now loads built-in templates first, then overrides/extends from `custom_paths`.

- **Version Management**: Version is now read from `composer.json` at runtime via `EmailNotificationServiceProvider::composerVersion()`.
  - `getVersion()`, `registerMeta()`, and `NotivaProvider::getExtensionInfo()` all use `composerVersion()` instead of hardcoded strings.
  - Config `extension_version` is injected dynamically in `register()` from `composer.json`.
  - Future releases only require updating `composer.json` and `CHANGELOG.md`.

### Notes
- No breaking changes. Custom paths configured via `services.mail.templates.custom_paths` now consistently override built-in templates, partials, and layouts.

## [1.3.0] - 2026-01-31

### Changed
- **Framework Compatibility**: Updated minimum framework requirement to Glueful 1.22.0
  - Compatible with the new `ApplicationContext` dependency injection pattern
  - No code changes required in extension - framework handles context propagation
- **composer.json**: Updated `extra.glueful.requires.glueful` to `>=1.22.0`

### Notes
- This release ensures compatibility with Glueful Framework 1.22.0's context-based dependency injection
- All existing functionality remains unchanged
- Run `composer update` after upgrading

## [1.2.1] - 2026-01-24

### Changed
- **EmailChannel**: Improved configuration loading to merge core mail settings from `services.mail` with extension-specific config.
  - Core framework mail settings now take precedence for mail transport configuration.
  - Allows centralized mail configuration in the main application while extension-specific settings remain customizable.
- **EmailFormatter**: Updated logo URL resolution to use `global_variables` from config.
  - Now reads from `services.mail.templates.global_variables.logo_url` for consistency with core framework.
  - Falls back to extension default if not configured.

### Notes
- No breaking changes. Existing configurations continue to work.
- For centralized mail configuration, define settings in `config/services.php` under the `mail` key.

## [1.2.0] - 2026-01-17

### Breaking Changes
- **PHP 8.3 Required**: Minimum PHP version raised from 8.2 to 8.3.
- **Glueful 1.9.0 Required**: Minimum framework version raised to 1.9.0.

### Changed
- Updated `composer.json` PHP requirement to `^8.3`.
- Updated `extra.glueful.requires.glueful` to `>=1.9.0`.

### Notes
- Ensure your environment runs PHP 8.3 or higher before upgrading.
- Run `composer update` after upgrading.

## [1.0.0] - 2025-09-13

### Added
- Modern ServiceProvider-based integration (`Glueful\\Extensions\\ServiceProvider`).
- Composer-based provider discovery via `extra.glueful.provider`.
- New config file at `config/email-notification.php` merged via `register()`.
- Symfony Mailer transports with failover and provider bridges.

### Changed
- Composer metadata updated to reflect Symfony Mailer and modern discovery.
- Provider `getVersion()` now returns `1.0.0`.
- Minimum Glueful compatibility raised to `>=1.0.0` in `extra.glueful.requires`.

### Removed
- Legacy `manifest.json` (replaced by Composer discovery).
- Legacy top-level `EmailNotification` class.
- Legacy `src/config.php` (config moved to `config/email-notification.php`).

### Migration Notes
- Ensure your app uses the modern extensions system and runs `php glueful extensions:cache` after install.
- If overriding templates, update paths per README guidance.
- Install provider bridge packages as needed (e.g., `symfony/brevo-mailer`, `symfony/sendgrid-mailer`).

[1.0.0]: https://github.com/glueful/email-notification/releases/tag/v1.0.0
