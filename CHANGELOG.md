# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.4.8 - 2026-12-20

### Fixed

- Release packaging: bundled runtime assets (`js/vendor`, `css/vendor`, public docs) are no longer dropped from the archive; the build now fails if any runtime file is missing.
- trim summaries to app store 128-char XSD limit
- harvest transfer-pack msgids + resync pl.js and app-feedback contract
- resync self-contained dropzone focus ring
- VerifyDeployedTree guard update + DI factory arity fix
- allow occ app:remove in UninstallRepairFlow (pack sync)
- add missing app-side ApiTrait contract for synced TransferApiController
- bump nextcloud/ocp stub to v35, drop stale TableCatalog import
- harden snapshot/restore deletes; test guard raises rotation clamp
- neutral pan-Spanish + usted register in es catalog
- synchronize pending translation corrections
- heal emitted-class + noop-compat gate reds
- restore color-scheme pins in synced check-shell tokens
- heal tr/zh catalog cells flagged by quality gate
- %n in plural form-0 across catalogs; it formal-register consistency
- re-sync config-transfer pack (donor phpstan-tightening wave); dedup + lint plural-arity roster
- re-sync config-transfer pack; register n() plural msgids in l10n catalogs
- heal transfer plural-cluster — sync pack, %n arity, tr single-form
- retire lazy-plural "(s)" msgids — canonical n() plural pairs

### Added

- transcreate store descriptions + summaries into 13 locales
- deployed-tree pre-migration gate
- declare agentExposure none (suite MCP readiness)
- add Transfer to sidebar settings nav
- add Russian (ru) catalog

### Changed

- sync pending worktree changes
- resync config-transfer
- commit pending worktree changes
- resync app-feedback, config-transfer and support-us consumer copies
- refresh localized app metadata
- resync config-transfer hidden-input pin
- resync config-transfer disclosure affordance
- resync shared engine (apply locks released post-commit, REPLACE wipe in locked window)
- resync config-transfer dropzone
- re-sync pack drift (config-transfer/license-page/support-us)
- update js files
- add full AGPL-3.0 license text
- commit pending workspace changes (bulk sync)
- define --lck-mono + muted-on-tint tokens (check-shell sync)
- re-sync shared packs (config-transfer, view-components) + l10n catalog regen
- l10n: formal register + identical-gap cleanup, zh_TW vocabulary flip

## 1.4.7 - 2026-12-17

### Fixed

- trim summaries to app store 128-char XSD limit
- harvest transfer-pack msgids + resync pl.js and app-feedback contract

## 1.4.6 - 2026-12-17

### Fixed

- resync self-contained dropzone focus ring
- VerifyDeployedTree guard update + DI factory arity fix
- allow occ app:remove in UninstallRepairFlow (pack sync)
- add missing app-side ApiTrait contract for synced TransferApiController
- bump nextcloud/ocp stub to v35, drop stale TableCatalog import
- harden snapshot/restore deletes; test guard raises rotation clamp
- neutral pan-Spanish + usted register in es catalog
- synchronize pending translation corrections
- heal emitted-class + noop-compat gate reds
- restore color-scheme pins in synced check-shell tokens
- heal tr/zh catalog cells flagged by quality gate
- %n in plural form-0 across catalogs; it formal-register consistency
- re-sync config-transfer pack (donor phpstan-tightening wave); dedup + lint plural-arity roster
- re-sync config-transfer pack; register n() plural msgids in l10n catalogs
- heal transfer plural-cluster — sync pack, %n arity, tr single-form
- retire lazy-plural "(s)" msgids — canonical n() plural pairs
- re-sync shared pack (dialog scope); test(repair) reflection setAccessible
- promote mobile sheet override to [open] specificity — pack resync

### Added

- transcreate store descriptions + summaries into 13 locales
- deployed-tree pre-migration gate
- declare agentExposure none (suite MCP readiness)
- add Transfer to sidebar settings nav
- add Russian (ru) catalog

### Changed

- sync pending worktree changes
- resync config-transfer
- commit pending worktree changes
- resync app-feedback, config-transfer and support-us consumer copies
- refresh localized app metadata
- resync config-transfer hidden-input pin
- resync config-transfer disclosure affordance
- resync shared engine (apply locks released post-commit, REPLACE wipe in locked window)
- resync config-transfer dropzone
- re-sync pack drift (config-transfer/license-page/support-us)
- update js files
- add full AGPL-3.0 license text
- commit pending workspace changes (bulk sync)
- define --lck-mono + muted-on-tint tokens (check-shell sync)
- re-sync shared packs (config-transfer, view-components) + l10n catalog regen
- l10n: formal register + identical-gap cleanup, zh_TW vocabulary flip
- re-sync config-transfer pack + test-harness fixes

## 1.4.5 - 2026-11-13

### Fixed

- re-sync pack — donor danger-ink token chain (slo r10 critic mandate)
- 375px dialog not full-bleed — check-shell [open] margin:auto outranks pack media rule
- route transfer messaging to app-owned toasts — OC.Notification fallback only
- overlay-scoped armor for body-mounted toast close button
- 480px media-boundary dead zone — min edge 481 → 480.02 complement
- re-sync config-transfer pack — dialog-qualified full-bleed selector
- margin:auto on pack dialog — NC core reset uncenters top-layer dialogs
- sync config-transfer pack — schema cache, file-input specificity, sheet clip
- sync config-transfer pack — positional t() interpolation
- un-stale locale rosters for zh_CN; generator emits 2-arg register
- L10nCatalogTest follows the 2-arg OC.L10N.register contract
- parity script summary lists actual checked locales
- directory people picker skips deactivated accounts

### Added

- config & data transfer — encrypted test→prod pack

### Changed

- settings-transfer surface + report/progress dialog cells in screenshot matrix
- l10n: catalogue 22 transfer msgids across all 15 locale catalogs + regen js mirrors
- pack re-sync — replace-confirm token width (cramped_form_controls)
- l10n: zh-Hant/zh_TW catalog + locale wiring
- l10n: add zh_CN catalog
- l10n: complete translations across the app language set
- translation updates + parity script
- repair v1.4.4 release section (lck-release-notes-144-fragments)

## 1.4.4 - 2026-11-05

### Added

- Upgrade backup now ships a generated schema catalog that verifies every expected database table after an update and fails loudly if one is missing, instead of warning and continuing.
- Restores skip database-generated columns on engines that recompute them (MySQL/MariaDB, Postgres).
- The log-watch background job honors the upgrade-backup restore lock and pauses while a restore runs instead of writing mid-restore.

### Fixed

- Upgrade-backup write failures are logged instead of silently swallowed — snapshot-folder cleanup and app-data restores report problems through the log rather than disappearing into empty catch blocks.
- The feedback footer renders its icons again (report a problem, suggest an improvement) and resolves the current page URL correctly.
- Navigation labels keep word breaks at narrow widths, so long words no longer overflow the menu.
- Translations repaired in Danish, German, Italian, Dutch, Brazilian Portuguese and Polish — in-app references now name the translated labels and agreement wording was corrected.

### Changed

- App Store screenshots refreshed with clean marketing captures.

## 1.4.3 - 2026-10-25

### Fixed

- substitute %s before render on JS async paths (lck-mf-24)
- de register — formal Sie on the 3 new indirect-t() msgids (lck-mf-22)
- JS mirrors registered catalog under donor appid mobilitycheck (lck-mf-21)
- port SSOT form-rhythm + minmax grid shrink fixes
- atomic control labels never break mid-word at 320px (lck-mf-20)
- EntitlementMiddleware JSON 500 envelope + sv/nb lexicon-bleed + grid-table wrap (lck-mf-16/17/18)
- define dark-theme --lck-accent-ink + maxcontrast form border
- deep_link to /settings/admin/logging, not /logreader (GH #2)
- migrate media boundaries to 769px/768.98px family convention
- dark-theme accent-ink token + e2e user-state reset

### Added

- SSRF-guarded health-probe settings + Atlas v3.5.15 seal batch

### Changed

- l10n: catalog 4 indirect t() msgids + add canonical JS-mirror regen script
- notification links need overwrite.cli.url in production
- normalize tarball modes + host-side signature audit (GH #47)
- shared e2e instance-lock harness
- Atlas farm v3.5.15: logcheck reseal — dual critic ACCEPT on post-seal drift
- upgrade-backup integrity hardening; l10n parity sync
- fleet sync — drop deprecated clip: rect(), eslint-clean app-feedback regex

## 1.4.2 - 2026-10-10

### Changed

- Atlas farm v3.5.15: logcheck exit_met seal

## 1.4.1 - 2026-10-04

### Fixed

- Confirmation dialog now closes on Escape even when another Nextcloud app suppresses the native dialog cancel event.
- Permission-denied page now renders with the app's styles on every path.
- Toasts deduplicate identical messages; field-level form errors marked aria-invalid for screen readers.
- Localization: corpus register fixes and correct per-locale plural rules.

### Changed

- Atlas v3.5.14 verification pass; store screenshot URLs corrected.

## 1.3.24 — 2026-09-09

- App Store: shorten EN/DE `<summary>` to ≤128 characters (info.xml schema)

## 1.3.23 — 2026-09-09

- UX: sticky Save on Alerts/People/Rules forms so the primary action stays reachable when long sections expand
- UX: Watching / health cards expose a **Try again** action that re-runs the log check; degraded cards prefer Try again over a blind Alerts link
- Reliability: health probe routes secret/webhook/mail failures to Alerts setup and permission/read failures to Logs

## 1.3.22 — 2026-08-27

- Fix: in-app notification icon must be an absolute URL (NC 34) — stops InvalidValueException / deprecation spam when the bell loads
- UX: alert notifications open Logs; paused-channel notifications open Alerts; clearer notification body text

## 1.3.21 — 2026-08-27

- UX: People settings explain who can open HealthCheck (Nextcloud admins, app admins, everyone else)

## 1.3.20 — 2026-08-27

- Security: record delivery as sent even if pending markSent loses claim_gen (reclaim duplicate HTTP)
- Reliability: pin watcher_node when watch is turned on; clear on disable (topology gate before first run)
- Reliability: patchRuntime retries with backoff under contended settings saves
- Audit: email recipient list changes (count only, no addresses)
- UX: clearer Watching section heading and help text on Home
- Brand: replace SnackCheck fridge icon with HealthCheck status ring + heartbeat (`app.svg`, `app-dark.svg`)

## 1.3.19 — 2026-08-27

- Brand: App Store listing name and navigation match the UI — **HealthCheck** everywhere users see it (technical app id remains `logcheck`)

## 1.3.18 — 2026-08-27

- Security: full log download is Nextcloud system admin only (App Admins keep in-app viewer/search)
- Reliability: skip outbound channel send when DeliveryStore already recorded `sent` (stale-reclaim dedupe)

## 1.3.17 — 2026-08-27

- A11y: form fields, chips, and buttons use solid `--lck-focus` outlines (WCAG 2.4.11); no `outline:none` with only a diluted halo
- Tokens: form control heights bind to `--lck-touch`

## 1.3.16 — 2026-08-27

- Security: fix AuditService TypeError — `CriticalActionPerformedEvent` now gets `array` parameters (settings audits no longer abort saves)
- Security: re-enable channel no longer clears auto-disable before a successful test (broken channels stay blocked)
- Security: `occ logcheck:test-channel` prints operator-safe errors (no raw webhook hosts)
- Docs: DE App Store blurb no longer claims email turn-on lives on the home page

## 1.3.15 — 2026-08-27

- Architecture: WatchRunner no-ops on topology mismatch (Can't watch ⇒ no log processing)
- Architecture: purge aged `sent` rows from `lck_pending` (delivery audit retains history)

## 1.3.14 — 2026-08-27

- Security: redact `runtime.watcher_node` from UI/API DTO (topology fingerprint)
- Security: block deprecated IPv6 site-local `fec0::/10` in SSRF guard
- Security: audit `channel_tested` / `check_run`; never log raw channel exception text

## 1.3.13 — 2026-08-27

- E2E: WCAG 2.4.11 focus-ring contrast ≥3:1 across all 4 NC themes
- npm `e2e:theme` script for theme/responsive/contrast gauntlet

## 1.3.12 — 2026-08-27

- E2E: programmatic WCAG 1.4.3 contrast checks across all 4 NC themes
- E2E: visual layout regression (geometry fingerprints @ 320/768/1440/2560 + modal axe)

## 1.3.11 — 2026-08-27

- Theme/responsive: solid `--lck-focus` rings (no diluted color-mix) for WCAG 2.4.7 / 2.4.11
- E2E theme gauntlet expanded to all 6 routes × 4 NC themes × 6 viewports + custom CSS override test

## 1.3.10 — 2026-08-27

- Bachus F-05 / NH-B01: watch toggle and settings Save refresh status in-place (no full reload; reload only on 409 conflict or Check again)
- F-11: remove redundant multi-server callout from Support page
- E2E: **J-BACH-01…06** journey suite (Bachus acceptance)

## 1.3.9 — 2026-08-27

- Health cards: one recovery action on every non-ok probe (MH-B05) — security settings, admin overview, cron, logs, alerts
- E2E: align Alerts/Logs tests with **Test & turn on** and danger-zone `<details>`

## 1.3.8 — 2026-08-27

- Bachus UX: per-channel **Send test & turn on** on Alerts (MH-B01)
- Home: watch vs alerts checklist; single **Check again**; **Watch log file** label (MH-B02, MH-B06)
- Log health card: **Set up alerts** (honest navigation label)
- Access denied + People search loading/empty states; HealthCheck branding (MH-B03, MH-B07)


## 1.3.7 — 2026-08-27

- Logs viewer: readable structured rows (time, level badge, app, message) with text-safe rendering
- Severity filter chips (All / Warnings+ / Errors+) — viewer-only; session persistence; server-side tail/before/search filtering
- Bachus toolbar: search row; Reload · Copy · More (download, raw toggle, remove copy); Load older below viewer
- Loading and empty-filter states with Show all levels + Load older CTAs
- Danger zone (start fresh / delete) moved under progressive disclosure for NC admins

## 1.3.6 — 2026-08-26

- Fix dead “Check again” on the watch status card (bind all `data-lck-action="check-again"`)
- Re-enable & test for Slack and webhook when auto-disabled (not only email)
- Hook HealthCheck error toasts into “Report this problem”
- E2E: exhaustive shipped-control smoke (`e2e/controls.spec.js`)


## 1.3.5 — 2026-08-26

- Fix Logs “Load older” / “Download” when new API routes were not registered (stale app route cache): bump forces refresh; clearer reload toast on 404
- Log download is CSRF-bound POST (no cross-site GET download via `<a href>`)
- Separate per-action rate limits so Load older is not blocked by an immediate prior Tail
- OpenAPI covers `/api/logs/before` and `/api/logs/download`


## 1.3.4 — 2026-08-26

- Home no longer hosts email/Slack/webhook setup — one CTA to **Alerts** (channel config lives there)
- Log health “Turn on alerts” links to Alerts settings

## 1.3.3 — 2026-08-26

- Never show Watching/OK after a failed watch run or unreadable channel secrets (Health + Home)
- Pending delivery: `claim_gen` pin on markSent/markFailed so late senders cannot complete after reclaim (same-second safe)
- Channel test rate limit: atomic `add` only (fail closed without it)
- Home shows safe error copy + Check again when the last run failed

## 1.3.2 — 2026-08-26

- Consolidate HealthCheck + HealthCheck planning into one CORE (`planning/app-ideas/logcheck` v0.8.0)
- Jobs health card: Open admin settings CTA when unhealthy
- Health l10n coverage for summary / free-space / admin CTA strings

## 1.3.1 — 2026-08-26

- Harden Health probes: IPv6 + subdirectory HTTPS paths; require `installed` JSON for HTTPS OK
- Log card never green before first check; Updates refuse empty/`{}` cache as “up to date”
- Health summary strip + card CTAs (turn on / check again); shorter HTTPS soft timeout
- Disk thresholds via shared `stateForRatio`; more unit/mutation coverage

## 1.3.0 — 2026-08-26

- **Health dashboard:** instance health cards (Log, Jobs, PHP, Database, Disk, HTTPS, Updates)
- Nav: Health · Logs · Alerts · Rules · People · Support; UI brand **HealthCheck** (app id stays `logcheck`)
- Disk probe: datadirectory only; HTTPS: instance `/status.php` only; Updates: read-only core cache (no outbound)
- Argus FULL gate on ops-heavy probes; Absolute No-Gos + critical mutants for NN-H08/H09/H20

## 1.2.0 — 2026-08-26

- **Multiple log files:** pick the current log or older copies (`.1` … `.50`, HealthCheck start-fresh archives) in the same folder
- View/search older copies without changing alert watching (still the current file only)
- System admins can remove an older copy with typed `DELETE_COPY` confirmation
- Basename allowlist + realpath jail (NN-17); no client-supplied paths

## 1.1.0 — 2026-08-26

- **Logs** page: view newest log lines, literal search, copy shown lines
- **Start fresh log** (rename aside + empty file) and **Delete log** for Nextcloud system admins with typed confirmation
- Chunked I/O only (no full-file load); watch lease held during mutate; cursor re-seeded
- Nav chrome: Logs under Watch; SECURITY / OpenAPI / l10n updated

## 1.0.0 — 2026-08-26

- Initial release: file-log watch, digests, email / Slack / webhook / notifications
- Home-first “Turn on alerts” setup; Alerts / Rules / People / Support settings
- Restricted-only access with App Admins; excerpts default off (system-admin gate)
- Durable cursor, lease lock, pending per-channel delivery, optimistic settings versioning
