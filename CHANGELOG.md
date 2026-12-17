# Changelog

All notable changes to `laravel-idempotency` are documented here. The format
follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/) and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- `EnsureIdempotency` middleware for POST/PUT/PATCH/DELETE requests.
- Database store backed by a UNIQUE constraint (default) and a cache store
  backed by an atomic `add()`.
- Request-fingerprint check that rejects key reuse with a different payload.
- In-flight detection returning `409` while a request is still processing.
- Configurable header, methods, TTL, cacheable status codes and enforcement.
- `idempotency:prune` Artisan command to delete expired keys.
- Pest test suite and a GitHub Actions matrix (PHP 8.2/8.3 × Laravel 10/11).
