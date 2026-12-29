# VOS Multitenancy Test Guide

Multitenancy tests live under `tests/Multitenancy`. They use the real test database to verify the schema-per-tenant layout, catalog and tenant fixtures, `search_path`-based entity resolution, request host resolution through the tenant resolver, and the OpenAPI server list exposed on `/api`.

---

## Running the multitenancy suite

> [!TIP]
> See the [**General Testing Guide**](./README.md) for the shared container setup,
> the coverage reports and the Composer scripts that set `XDEBUG_MODE=coverage`.

Prepare a fresh test database first, then run the suite:

```bash
php bin/console doctrine:database:drop --if-exists --force --env=test --no-interaction
php bin/console doctrine:database:create --env=test --no-interaction
php bin/console doctrine:migrations:migrate --env=test --no-interaction
php bin/console doctrine:fixtures:load --append --env=test --no-interaction
composer test:multitenancy
```

The suite seeds the tenant it needs through `tenant:fixtures:load --tenant=vot6`.

---

## Writing multitenancy tests

Put tests that exercise the tenant schema layout, tenant seeding, or `search_path` behaviour in `tests/Multitenancy`. Use `tests/Integration` for broader integration tests that are not specific to multitenancy.