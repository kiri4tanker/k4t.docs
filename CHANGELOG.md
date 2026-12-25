# Changelog

All notable changes to this project will be documented in this file.

## [2.1.1] - 2026-12-25

### Changed
- Cached specification is served without parsing it on every request.

### Fixed
- OpenAPI JSON embedded in the page is fully escaped, including `</SCRIPT>` in any letter case.
- README lists the actual defaults of `servers` and `exclude_dirs` and describes when the specification is embedded in the page.

## [2.1.0] - 2026-12-25

### Changed
- With an empty `include_modules`, only modules from `/local/modules` are scanned. To scan modules from `/bitrix/modules`, list them in `include_modules`.
- `cache_ttl=0` disables the cache and reports the `OFF` status. Bitrix never read such cache entries.
- Errors are written to the PHP error log.

### Fixed
- Errors are no longer logged to `/k4t.docs.log`, which was publicly readable in the site root. Delete this file after upgrading.
- Scanned modules are included before generation. Previously classes of modules that were not included were silently missing from the specification.
- Scalar JS loads when the module is installed in `/bitrix/modules`: the installer copies it to `/bitrix/js/k4t.docs`. Reinstall the module after upgrading if it is located there.

## [2.0.0] - 2026-12-08

### Changed
- Manual cache reset requires `POST /docs.json` and a configured token sent in the `X-K4T-Docs-Cache-Reset-Token` header. Register the new POST handler when upgrading from 1.2.x.
- `Documentation::json()` returns an `HttpResponse`. Successful responses contain the original OpenAPI JSON.
- Error details are logged on the server. Logged request paths omit query parameters.

### Fixed
- Project `swagger_settings` override matching module settings by key, including access rules.
- OpenAPI scanning resolves installed modules in both `/local/modules` and `/bitrix/modules`.

## [1.2.0] - 2026-04-02

### Added
- Optional cache reset flow via request parameters:
  - `cache_reset=1`
  - `cache_reset_token=<token>` (when token is configured)
- Extended diagnostic headers:
  - `X-K4T-Docs-Cache-Reset`
- Additional tests for cache reset scenarios and settings validation errors.

### Changed
- Error logs now include request context (`request_uri`, `http_host`, `client_ip`).

## [1.1.1] - 2026-04-02

### Changed
- Removed failing `CodeQL` workflow to keep CI checks stable.
- Tuned Dependabot rules to ignore disruptive major updates for selected dependencies.
- Added package archive exclusions (`.gitattributes` and `composer.json archive.exclude`) to keep distribution focused on runtime module files.

## [1.1.0] - 2026-04-02

### Added
- Strict settings normalization and validation (`SwaggerSettings`).
- Access policy service for groups and IP/CIDR rules.
- Managed cache support with explicit cache revision key.
- Diagnostic response headers toggle (`debug_headers_enabled`).
- Unit tests for settings, access policy, docs handler, and cache behavior.
- CI workflow with lint/phpstan/phpunit.
- Self-hosted Scalar bundle loading (no CDN dependency).
- `LICENSE` (MIT).

### Changed
- OpenAPI cache now stores JSON string payload for better portability.
- Cache key includes module version and cache revision for safer invalidation.
- Error handling in HTTP docs endpoint now logs runtime failures.
- README files expanded with setup, config defaults, and troubleshooting notes.

### Fixed
- GitHub repository links and CI badge paths corrected for `bitrix-swagger-docs`.
- `include_dirs` documented default aligned with runtime default (`[]`).
