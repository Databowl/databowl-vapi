# Changelog

## 0.2.0

Runs on PHP 7.4 to 8.6 without deprecations, and works with Guzzle 6 and 7. No behaviour change:
the requests, their signatures and the results are the same as in 0.1.5.

### Changed

- Requires PHP 7.4 or later and `guzzlehttp/guzzle ^6.5.8 || ^7.4` (0.1.5 required `^7.0` and
  0.1.4 `^6.2`, with no PHP requirement). Guzzle 6.5.8 and 7.4.5 are the first releases with
  Guzzle's 2022 security fixes. Guzzle 6 is no longer maintained, and every 6.x release and 7.x
  before 7.15.2 has security advisories published since; use a current 7.x where you can.

### Fixed

- PHP 8.4 implicit nullable parameter deprecation: `Client::__construct()` now declares
  `?HttpClientInterface $httpClient = null`.

### Added

- PHPUnit tests that pin the client's requests (the query, its order and the HMAC signature), the
  base URI, each request and result class, and the errors.
- GitHub Actions: tests on PHP 7.4 (lowest and highest dependencies), 8.5 and 8.6 (highest), with
  deprecations failing the run, and `php -l` of `src`, `tests` and `examples` on 8.5 and 8.6.
- This changelog.

### Removed

- `composer.lock` is no longer committed (it is a library; CI resolves the lowest and highest
  versions instead).
