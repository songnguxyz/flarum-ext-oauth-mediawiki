# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0] - 2026-12-22

### Changed
- **Breaking**: Updated minimum requirements to **PHP 8.3+**, **Flarum `^2.0.0`**, and **`fof/oauth ^2.0.2`**.
- Updated `MediaWiki` provider to match `fof/oauth` 2.x strict method signatures (`suggestions(Registration $registration, mixed $user, string $token): void`, `getProviderVerifiedEmail(mixed $user, string $token): ?string`).
- Migrated admin frontend registration from `app.extensionData.for(...).registerPage(...)` to Flarum 2.x `Extend.Admin` (`js/src/admin/extend.ts`) importing `ConfigureWithOAuthPage` from `ext:fof/oauth/admin/components/ConfigureWithOAuthPage`.
- Upgraded frontend build toolchain to `flarum-webpack-config ^3.1.0`, `flarum-tsconfig ^2.0.0`, `typescript ^5.9.3`, `webpack ^5.104.1`, `webpack-cli ^7.2.3`, and `prettier ^3.9.0`.
- Added Composer `branch-alias` (`dev-2.x` -> `2.x-dev`) and updated CI workflow for PHP 8.3/8.4 and TypeScript typings checks.

### Added
- Implemented required `MediaWiki::pkceEnabled(): bool` (returning `false` for confidential MediaWiki OAuth2 clients).
- Implemented `MediaWiki::avatarUrl(mixed $user, string $token): ?string` returning `null` explicitly to prevent fallback re-execution of `suggestions()` when linking existing accounts.

## [1.4.0] - 2026-12-22

### Added
- Implemented `MediaWiki::getProviderVerifiedEmail()` to integrate with `fof/oauth` 1.8+ email trust and email synchronization, trusting only emails confirmed by MediaWiki (`confirmed_email` / `email_verified === true`).
- Added PHPUnit unit test suite (`tests/Unit`) covering `MediaWikiProvider`, `MediaWikiResourceOwner`, and `MediaWiki`.
- Added Catalan (`ca`) and Tamil (`ta`) translations and updated Vietnamese (`vi`) translations via Weblate.
- Added `CHANGELOG.md` and expanded setup documentation in `README.md` (`mwoauth-authonlyprivate`, `User Agent`, and `Provider Icon`).

### Fixed
- Fixed PHP 8 `Undefined array key "port"` error in `MediaWikiProvider::fetchBlockInfo()` when `base_url` did not specify an explicit port, which previously caused block detail lookups to fail silently under Flarum's error handler.
- Fixed `MediaWikiProvider::createResourceOwner()` to query `api.php` for block details only when the OAuth2 profile already marks the user as blocked, eliminating an extra HTTP request on normal logins and preventing a `blocked: true` profile flag from being overwritten with `false`.
- Fixed `MediaWikiProvider::checkResponse()` crashing with a `TypeError` on PHP 8 when MediaWiki returns a non-JSON string error response (such as an HTML 502/404 page).
- Fixed indefinite MediaWiki block expiry strings (`infinity`, `indefinite`, `infinite`) being displayed as `Expires: infinity.` instead of `This block is indefinite.`.
- Fixed `MediaWikiResourceOwner::getEmail()`, `isEmailConfirmed()`, and `isBlocked()` to normalize empty email strings to `null` and perform strict boolean checks.
- Fixed `MediaWiki::suggestions()` passing `null` to `suggestUsername()` when a username is absent, and only calling `provideTrustedEmail()` for verified emails (falling back to `suggestEmail()` otherwise).
- Fixed `MediaWiki::sanitizeIcon()` to validate tokens against `ICON_TOKEN_PATTERN` so malformed tokens such as `---` are rejected.
- Updated `.github/workflows/build.yml` to run on `main` (instead of `master`), upgraded GitHub Actions to `v4`, and added PHP lint and unit test checks.

## [1.3] - 2025-12-09

### Added
- Added configurable custom FontAwesome provider icon option (`icon` setting) with input sanitization.
- Added localized error strings for blocked wiki accounts and missing email addresses.

## [1.2] - 2025-12-08

### Added
- Added MediaWiki block enforcement to prevent blocked wiki accounts from logging in via OAuth2, including detailed block expiry and reason messages when available.
- Added English and Vietnamese localization files via Weblate.

## [1.1.2] - 2025-12-06

### Added
- Initial MediaWiki OAuth2 provider implementation replacing the Amazon OAuth template (`songnguxyz/oauth-mediawiki`).
- Added optional custom `User-Agent` header configuration for MediaWiki requests.
- Set default provider icon to `fab fa-wikipedia-w`.
