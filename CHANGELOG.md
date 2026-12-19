# Changelog

All notable changes to `invaise/invaise-php`. The version follows [Semantic Versioning](https://semver.org); 0.x versions may change the API in a minor release.

## 0.1.1 (unreleased)

- Requires PHP 8.2 or newer (PHP 8.1 is end-of-life since 31 Dec 2025); CI tests PHP 8.2, 8.3 and 8.4, the lowest dependencies on 8.2. No change to the API.

## 0.1.0 (19 Dec 2026)

- First version: `checkout->start()`, `licenses->activate/validate/deactivate()` (SaaS check without domain), `licenses->seats`, `licenses->setQuantity()`, `portal->createSession()`, `licenseStatus()`, webhook verification (`Webhook::verify()`, `Webhook::constructEvent()`), REST client for every operation of the OpenAPI spec (API 1.0.0) with `paginate()`.
- PHP 8.1+, any PSR-18 HTTP client; Laravel service provider, config, facade and `invaise.webhook` middleware.
