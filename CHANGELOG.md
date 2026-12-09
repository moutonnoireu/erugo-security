# Changelog

Versions are `<upstream Erugo version>-sec.<n>`: `0.2.15-sec.1` is the first security release of this fork
based on Erugo 0.2.15. Image tags: `X.Y.Z-sec.N` (fixed), `X.Y.Z` (latest fork release for that upstream
version), `latest` (latest release), `edge` (current `php-fix` branch, not a release).

Every release image is rebuilt daily from scratch to pick up Alpine and PHP security updates.

## [0.2.15-sec.10] - 2026-12-09

### Fixed
- **E-mail texts**: the queue worker kept the previous texts for up to an hour after an edit; texts missing
  from a language now come from the English edited by the admin; codes such as `pt-BR` keep their case.

## [0.2.15-sec.9] - 2026-12-08

### Security
- **ALTCHA** (only when enabled): digits of a solved challenge's number could be moved into its expiry
  without changing the hash or the signature, so the solution was accepted again after its expiry.
  Affects every release with ALTCHA up to `0.2.15-sec.8`. The salt must now have the exact issued form,
  and an expiry further ahead than the challenge lifetime is refused.

## [0.2.15-sec.8] - 2026-12-08

### Security
- **Encryption of stored files**: an encrypted file copied from the storage volume or a backup and
  uploaded again as a single file share was sent back decrypted. Affects `0.2.15-sec.1` to
  `0.2.15-sec.7` when `STORAGE_ENCRYPTION_KEY` is set. Such an upload is now encrypted again and sent
  back as uploaded (refused without a key).
- Shares created this way before the update cannot be told apart from normal ones: if the storage
  volume or a backup may have been copied, review the existing single file shares.

### Dependencies
- Laravel 12.75.0 (denial of service through numeric validation and JSON request bodies),
  web-auth/webauthn-lib 5.3.18 (attestation chain validation bypass), spomky-labs/cbor-php 3.5.0,
  spomky-labs/pki-framework 1.6.4, DOMPurify 3.5.1.

### Moving back to the official Erugo
This release allows moving to the official [Erugo](https://github.com/ErugoOSS/Erugo) **only once the
encryption of stored files has been merged and released there**
([ErugoOSS/Erugo#366](https://github.com/ErugoOSS/Erugo/pull/366), still a draft). **Do not switch to an
official release without it: your encrypted files would not be readable.**

Tested from `0.2.15-sec.8` to the branch of that pull request, on test data: encrypted and plain shares,
password protected shares, accounts with two-factor authentication and settings were kept.

1. Back up the `storage` volume. **There is no way back**: once on the official version, multi file shares
   are unpacked and `0.2.15-sec.8` cannot read them. To return, restore this backup.
2. Keep the same `STORAGE_ENCRYPTION_KEY`.
3. Remove `user: "1000:1000"`, `read_only` and `cap_drop`: the official image must start as root.
4. Publish the port as `"9998:80"`; `ERUGO_PORT` is not read.
5. Enter the trusted proxies again in the settings; `TRUSTED_PROXIES` is not read.
6. Once started, run `docker compose exec -u erugo app php artisan convert-zipped-shares` (it also runs
   every hour).
7. `reset-2fa` is named `reset-two-factor`. Scripts signing in through the API with two-factor
   authentication must be adapted.

**Protections you lose**: the official version has neither ALTCHA nor the login IP allowlist.

## [0.2.15-sec.7] - 2026-11-26

### Fixes
- E-mails: "&" and other special characters were escaped twice on the button, its link and the title
  ("&amp;" shown on the button).

## [0.2.15-sec.6] - 2026-11-26

### E-mails
- Outlook rendering: the logo and its plate are one image (dark mode no longer inverts the plate), the
  column is fluid instead of a fixed 570px, and the button keeps its padding.
- Optional footer per template, shown at the bottom; it replaces the "automatic message" line.
- Template editor: preview with sample data (wide or narrow, sandboxed) and "Send me a test" to the
  signed-in administrator. The preview does not reproduce dark mode nor a given mail client.

### Dependencies
- Symfony 7.4.24 (http-foundation, http-kernel, mailer, routing, serializer): fixes the `composer audit`
  advisories, among them SMTP man-in-the-middle in the mailer and URL generation to another host.

## [0.2.15-sec.5] - 2026-11-25

### Features
- `POST /api/reverse-shares/link` creates a reverse share invite and returns its link without sending
  any e-mail (`recipient_name`, `message`, `expiry_days` 1-30, all optional).
- `POST /api/reverse-shares/invite` accepts `expiry_days` (1-30, default 7) and `message`. The guest
  token of the e-mail link now lasts as long as the invite (it was 60 minutes).

### Dependencies
- Twig 3.31.1: sandbox policy bypasses and autoescaping advisories (affected `<3.31.1`).
- web-auth/webauthn-lib 5.3.17: CBOR denial of service and attestation/metadata check advisories
  (affected `<5.3.13`).

## [0.2.15-sec.4] - 2026-11-20

### Fixes
- ALTCHA: register the SHA solver worker. The `altcha/external` build bundles no solver, so every
  challenge failed with `Unsupported algorithm SHA-256`.
- Checkbox: the checked mark no longer depends on the Material Icons font, which is not served.
- French: "Tous les partages" (was "Toutes les partages").
- All shares table: file chips wrap, so the table no longer scrolls horizontally.

## [0.2.15-sec.3] - 2026-11-17

### Dependencies
- Laravel 12.73.0: fixes the "Task Output Injection" advisory in the Concurrency component
  (affected `<12.71.0`).
- phpseclib 3.0.58: fixes the unbounded PBKDF iteration count in encrypted key, PFX and CMS parsing
  (CPU-exhaustion denial of service).

## [0.2.15-sec.2] - 2026-11-07

### Privacy and security
- **No third-party requests**: the Outfit font and Bootstrap CSS are served by Erugo itself instead of
  Google Fonts and cdnjs (Cloudflare), so visitors, including share recipients, no longer send their IP
  address to those services. The unused Material Icons and Font Awesome stylesheets are removed.
- **Stricter Content-Security-Policy**: no inline `<style>` elements and no external origins. Theme
  colors are served as `/theme.css`, and the ALTCHA widget loads its stylesheet instead of injecting it.

### E-mails
- **New e-mail layout**: plain text with one button, name or logo on top, readable in dark mode and Outlook.
  Texts are in `lang/emails/<code>.json` (French and English); languages and the e-mail logo are set in
  *Settings*.

### Fixes
- **System settings and profile pages no longer go blank**: with an authentication provider that has a
  custom icon, these pages called DOMPurify without importing it and stopped rendering. A theme missing
  some values (saved by an older version or edited by hand) also broke the settings pages; missing values
  are now skipped and the defaults apply.
- **Expired-share warnings no longer stall on a deleted owner**: when a share's owner account had been
  deleted (`shares.user_id` is set to `NULL`), the hourly `sendExpiredWarningEmails` job crashed on that share
  before marking it processed, retried it every hour, and never reached the shares after it. The share is now
  marked processed without a mail, and the other shares get their warning. The expiry and deletion
  warnings skip such shares too.
- **Saving the settings**: an empty IP allowlist no longer makes the save fail, "authentication providers
  saved" is no longer shown on every save, and a failed provider save is reported as an error.

### Dependencies
- Symfony components 7.4.23 / contracts 3.8.1: fixes for the November 2026 Symfony advisories
  (serializer, routing, http-foundation, http-kernel, yaml), including CVE-2026-118514, CVE-2026-118515
  and CVE-2026-118516.

## [0.2.15-sec.1] - 2026-10-30

First release of the fork, based on Erugo 0.2.15.

### Security fixes
- **SMTP credentials readable by any signed-in user**, including reverse-share guests: admin-only
  setting groups are now refused and filtered out of wildcard reads.
- **Share password guessing** was unlimited: failed attempts are limited to 10 per share and IP per 10 minutes.
- **tusd hook endpoint** accepted requests from any private address, i.e. from any visitor when Erugo
  runs behind a reverse proxy: it is now only served on an internal loopback listener and only accepts
  loopback connections.
- **Security headers**: Content-Security-Policy, `Referrer-Policy: no-referrer` (share links never leak
  to other sites), Permissions-Policy, Cross-Origin-Opener-Policy; `Server`/`X-Powered-By` removed.
  HSTS no longer sets `includeSubDomains; preload`, which forced HTTPS on every host of the domain.
- 20+ community security fixes from upstream pull requests (authentication, path traversal, XSS,
  mass assignment, information disclosure), see [SECURITY-PATCHES.md](SECURITY-PATCHES.md).
- Laravel 12 (CVE-2026-114509 in Laravel 11), firebase/php-jwt 7, web-auth/webauthn-lib 5.3,
  symfony/yaml, psy/psysh and other dependency advisories.

### New, optional security features (off by default)
- Sign-in IP allowlist (IPv4/IPv6, CIDR), with `TRUSTED_PROXIES` support and a recovery command.
- Self-hosted ALTCHA proof-of-work on sign-in, password reset and registration forms.
- Two-factor authentication: authenticator app (TOTP), passkeys, recovery codes; admin reset.
- Admin policy requiring two-factor authentication for administrators or every user.
- Passwordless sign-in with a passkey.
- Encryption at rest of shared files (XChaCha20-Poly1305, key outside the storage volume).

### Image
- **FrankenPHP** (official `dunglas/frankenphp` Alpine image) with **PHP 8.5**, instead of Caddy +
  php-fpm on Alpine 3.19 (end of life) and PHP 8.3 upstream.
- **Unprivileged processes**: the server, tusd, the queue worker and the scheduler run as `erugo`
  (uid 1000). Root is only used at start to fix the ownership of `storage`, and is not needed at all
  with `user: "1000:1000"`. The application code is owned by root and read-only for `erugo`.
- The container can run with `read_only: true` (plus a `/tmp` tmpfs), `cap_drop: [ALL]` and
  `no-new-privileges`. New `ERUGO_PORT` variable (default `80`). See *Hardened deployment* in the README.
- The scheduler runs `schedule:work` instead of a root cron daemon; `sudo` and `cronie` removed.
  Docker `HEALTHCHECK` on `/api/health`.
- Production dependencies only; unused `imap` and `mongodb` extensions removed; Composer from its
  official image; tusd checked against pinned SHA-256; Node 22 for the asset build.
- **Supply chain**: images signed with cosign (keyless, Sigstore), SBOM (SPDX) and SLSA provenance
  attached; amd64 and arm64 built on native runners; GitHub Actions pinned to commit hashes.
- Every image scanned with Trivy (fails on fixable CRITICAL vulnerabilities), on pull requests too.

### Upgrading from `wardy784/erugo`
Back up the `storage` folder, replace the image with `ghcr.io/moutonnoireu/erugo-security:0.2.15-sec.1`
(or `latest`) and restart. The database is migrated automatically; existing data and settings are kept.
Same volume, same port (`80`); files in `storage` not owned by uid 1000 are fixed at start. If you set
`user:` yourself, use `1000:1000`. Run commands as `docker compose exec -u erugo app php artisan …`.
