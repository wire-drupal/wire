# Changelog

All notable changes to Wire are listed in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).
Versions follow [Semantic Versioning](https://semver.org/).

When a change needs an action from site owners, the item starts with **Action:**.

## [Unreleased]

## [1.3.0] - 2026-12-15

**Action:** run `drush cr` after the update.
This registers the new hook class, loads the new `wire.js` and `init.js`, and removes cached pages that hold a CSRF token of another session.

### Security

- **Action:** upgrade to this version. Wire 1.2.1 and older are affected.
  Drupal 10 sites have no fixed version. Wire 1.2.x gets no backport, because Drupal 10 is end of life.
- `/wire/upload-file` accepted files from anyone, also from anonymous visitors.
  It checked no token and no signature, and it had no limit on file size or file count.
  Anyone could fill the temporary directory.
  Now the route accepts only signed upload URLs that Wire generates. A URL expires after 5 minutes.
  The signature contains the user ID. All anonymous visitors share the user ID 0,
  so a URL that one anonymous visitor gets also works for other anonymous visitors until it expires.
- `/wire/preview-file` served any temporary upload to anyone who knew the file name.
  Now it serves only files with a signed URL from `temporaryUrl()`. The URL expires after 30 to 40 minutes.
  The URL stays the same for up to 10 minutes, so the browser cache keeps the preview.
  It serves only image, audio and video files. It never serves SVG files, because a browser runs scripts inside them.
- The browser can no longer call lifecycle hooks as actions: `boot()`, `booted()`, `rendering()`, `rendered()`,
  and trait hooks such as `mountMyTrait()` or `initializeWithPagination()`. Before, the browser could run a hook again with its own arguments.
- Preview responses are now private and cached for at most 30 minutes, not public for 1 year.
- Wire now takes the extension of a stored upload from the file content, not from the client.
  Image, audio and video files keep their extension. All other files get `.bin`, so the server never serves an upload as HTML.
  This also makes previews work. Before, every upload got `.bin`, so `isPreviewable()` was always FALSE.
- **Action:** uploads now have limits: 12 MB for each file, 20 files for each request and 60 upload requests for each minute from one IP address.
  Wire counts every upload request for the IP limit, also requests with a wrong signature.
  To change the limits, add this to `settings.php`. Each key is optional.
  ```php
  $settings['wire_file_upload'] = [
    'max_file_size' => 12 * 1024 * 1024, // Bytes for each file.
    'max_files' => 20, // Files for each request.
    'allowed_extensions' => [], // For example ['jpg', 'png']. Empty allows all.
    'max_upload_time' => 5, // Minutes the signed upload URL stays valid.
    'max_uploads_per_minute' => 60, // Upload requests from one IP address.
  ];
  ```
  PHP (`upload_max_filesize`, `post_max_size`) and the web server also limit the upload size.
  Increase `max_upload_time` for very large files: an upload that takes longer fails.
  Behind a reverse proxy or CDN, set `$settings['reverse_proxy']`. Without it, all visitors share one IP address and one limit.

### Added

- `#[WireCache]` attribute to set cache contexts, tags and max-age on a component class.
  Example: `#[WireCache(contexts: ['user'], tags: ['node_list'], maxAge: 3600)]`
  You can add the attribute more than once. Wire merges the tags and the contexts, and the lowest max-age wins.
  `maxAge` is optional. Without it, the attribute sets no max-age.
- Wire's `hook_cron()` deletes temporary uploads that are older than 24 hours.
  Wire also deletes them when a component finishes an upload.
- Wire components now render outside an HTTP request, for example in a Drush command.
  Before, the HTML was empty and PHP logged `Undefined array key "html"`.
- Unit tests for PHP (PHPUnit) and JS (Vitest).
  - PHP: `composer install && vendor/bin/phpunit`
  - JS: `npm install && npm test`

### Changed

- **Action:** Wire now requires Drupal 11.1 and PHP 8.3 or newer.
  The constraints are `drupal/core: ^11.1 || ^12`, `php: >=8.3` and `core_version_requirement: ^11.1 || ^12`.
  Drupal 10 is end of life since 2026-12-11. Drupal 10 sites stay on Wire 1.2.x. Composer does not offer 1.3.0 to them.
  Drupal 11.0 sites must update to 11.1 first.
- Wire now supports Drupal 12.
- The hooks moved from `wire.module` to `src/Hook/WireHooks.php` (OOP hooks). `wire.module` is removed (closes #4).
- **Action:** the `illuminate/support` constraint is now `^11 || ^12 || ^13` (was `^10.6`).
  Composer now installs Carbon 3 (`nesbot/carbon`).
  In Carbon 3 the `diffIn*` methods return a signed float, for example `-1.5`, not a positive integer.
  If your own code uses Carbon through Illuminate, check the results.
- **Action:** the bundled Alpine.js is now 3.13.10 (was 3.13.0).
  The file name changed to `dist/alpinejs@3.13.10.min.js`.
  Themes that load `dist/alpinejs@3.13.0.min.js` directly must use the new path.
  The `wire/alpinejs` library is not affected.
- Wire requests now set `referrerPolicy: 'same-origin'`.
  The server gets the page URL in the `Referer` header, also when the site sets a stricter `Referrer-Policy`.
- Documentation links now point to https://wire.cornel.co.
- `composer.json` now has a `support` section with the links `docs`, `security`, `issues` (GitHub Issues) and `source`.
  Before, `docs` and `security` were top-level keys, and `composer validate` failed.
- The Drush suggestion in `composer.json` is now Drush 13.
- The `init` library version is now 0.0.6, so browsers load the new `dist/init.js`.
- The exception for a public property with a type that is not allowed now names the given type.
- **Action:** Wire now sends date properties to the browser in ISO 8601 with microseconds and the offset, for example `2026-07-14T10:20:30.000000+03:00`.
  Before, it sent RFC 7231 text, for example `Tue, 14 Jul 2026 10:20:30 GMT`.
  Check JS code that reads a date property through `$wire` or `$wire.entangle()`.
  A date with an offset in seconds, for example a historic local mean time, goes as UTC.
- `View` now has a final constructor, and the static properties `$view` and `$data` are removed. Subclasses of `View` that use them must change.
- **Action:** a component's `booted()` method now gets the request (`Drupal\wire\Request`), not an array with the request.
  Change `booted(array $request)` and `$request[0]` in your components.
- `wire/init` now depends on `core/drupal`, so pages with Wire also load Drupal's core JS.

### Fixed

- Logged-in Wire requests now work on sites that set a strict `Referrer-Policy`, for example `no-referrer`.
- A logged-in Wire request without a `Referer` header now returns HTTP 403, not HTTP 500.
- Logged-in Wire requests now work on sites installed in a subdirectory, for example `https://example.com/drupal`.
  Before, the CSRF check compared the path with the subdirectory and returned HTTP 403.
- Logged-in Wire requests no longer fail with HTTP 403 "Bad token" on pages that Dynamic Page Cache serves.
  Before, the cache stored the CSRF token of one session and sent it to other sessions and users.
  Now Drupal fills in the token for each request, and the page stays cacheable.
- The `js-base` library version now matches `dist/wire.js`.
  Browsers load the new file also when JS aggregation is off.
- `effects.dirty` in the response was always empty. Now a focused `wire:model` input shows the new value when the server changes it.
  A typed value that PHP converts, for example `1.` or `0.50` in a `float` property, does not reset the focused input.
- `emitTo()` with a component class name threw an error. Now Wire sends the event to the component with that class.
- `CacheTrait::setCache()` threw a `TypeError` when it got `max-age` a second time. Now the lowest max-age wins, as an integer.
- An upload over the size limit now shows a validation error, not HTTP 500.
- `SupportFileUploads` now imports `Drupal\wire\TemporaryUploadedFile` with the correct namespace case.
- `WireElement` now uses the `#[RenderElement('wire')]` attribute.
  The `@RenderElement` annotation is deprecated, and Drupal 13 removes it.
- PHP 8.5 no longer logs a deprecation notice for `DateTimeInterface::RFC7231` when a component has a date property.
- A date property in a time zone other than UTC no longer shifts by the zone offset after the first request.
  The time zone name goes in `dataMeta.timezones`, so the date comes back in its own time zone.
- A date property of a `DateTime` subclass, for example Carbon, now keeps its class after a request.
- A readonly public property no longer throws an `Error` on the next request.
- A nullable typed public property, for example `?string`, can now go back to `NULL`.
- Trait lifecycle hooks, for example `mountMyTrait()` or `updatedMyTrait()`, threw a `TypeError`. Now they run and get their arguments.
- `WithPagination` threw an error about the undefined `$pagerId`. Now the query argument is the `$pagerId` property, or `page` without it.
  A component can also change it with a `pagerId()` method.
  The page cache now varies by that query argument.
- A `View` built before a nested component mounted rendered the template of that nested component. Now each `View` keeps its own template and data.
- A component with `$queryString` now varies the page cache by the full URL (`url` cache context).
  Before, Dynamic Page Cache sent the state of one `?search=` value to all other values,
  and the address bar of the next visitor showed the query arguments of the first visitor, for example a token.
- An untyped `$queryString` property that got its value from the URL on the first page load lost it from the address bar.
  Wire stored the value as a `Stringable` object, and the URL that Wire sends back left it out.
- `$queryString` values from the URL now keep their exact text.
  Before, `hello world` became `hello_world`, `v1.2` became `v1_2`, `a&b` became `a`, and `why?` became `why`.
- A `$queryString` value of the wrong type in the URL no longer breaks the page. The property keeps its default.
- Components inside markup that Drupal AJAX inserts, for example a modal dialog or a Views AJAX pager, now start.
  Wire also stops the components whose markup Drupal AJAX removes from the page.
  A `$queryString` component that Drupal AJAX inserts does not change the address bar.
- A server-side `removeUpload()` no longer throws `TypeError: Cannot read properties of undefined (reading 'shift')` in the browser.
- `$wire.removeUpload()` now runs the callback of the file that the server removed, not the oldest pending callback for that property.
- The server now sends `upload:removed` only when it removed the file.
  Before, a property with multiple files sent it also for a file that was not in the property.
- Bad data from the browser now returns HTTP 400, not HTTP 500.
  Examples: an unknown component, method or property, a call to a protected method or to a lifecycle hook, and a changed checksum.
  Also a property value of the wrong type, action or hook arguments that do not fit the method, and an update to a readonly property.

[Unreleased]: https://github.com/wire-drupal/wire/compare/v1.3.0...HEAD
[1.3.0]: https://github.com/wire-drupal/wire/compare/v1.2.1...v1.3.0
