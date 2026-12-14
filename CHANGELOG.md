# Changelog

All notable changes to Wire are listed in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).
Versions follow [Semantic Versioning](https://semver.org/).

When a change needs an action from site owners, the item starts with **Action:**.

## [Unreleased] (planned 1.3.0)

### Added

- `#[WireCache]` attribute to set cache contexts, tags and max-age on a component class.
  Example: `#[WireCache(contexts: ['user'], tags: ['node_list'], maxAge: 3600)]`
- Unit tests for PHP (PHPUnit) and JS (Vitest).
  - PHP: `composer install && vendor/bin/phpunit`
  - JS: `npm install && npm test`

### Changed

- **Action:** sites on Drupal 10.2 or older must upgrade Drupal core to 10.3 or newer.
  Wire now requires `drupal/core: ^10.3 || ^11`.
  Wire uses `RenderElementBase` and the `FileExists` enum, which first appear in Drupal 10.3.
- **Action:** sites on PHP 8.1 must upgrade to PHP 8.2 or newer.
  The `illuminate/support` constraint is now `^10.6 || ^11 || ^12`.
  On PHP 8.1 only v10 installs, and Composer 2.9 or newer blocks v10 because of security advisories in its `nesbot/carbon` dependency.
- Wire requests now set `referrerPolicy: 'same-origin'`.
  The server gets the page URL in the `Referer` header, also when the site sets a stricter `Referrer-Policy`.
- The bundled Alpine.js is now 3.13.10 (was 3.13.0).
- Documentation links now point to https://wire.cornel.co.

### Fixed

- **Action:** run `drush cr` after the update, so pages load the new `wire.js`.
  Logged-in Wire requests now work on sites that set a strict `Referrer-Policy`, for example `no-referrer`.
- A logged-in Wire request without a `Referer` header now returns HTTP 403, not HTTP 500.
- The `js-base` library version now matches `dist/wire.js`.
  Browsers load the new file also when JS aggregation is off.

[Unreleased]: https://github.com/wire-drupal/wire/compare/v1.2.1...HEAD
