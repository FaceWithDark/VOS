# VOS Multitenancy Test Guide

Multitenancy tests live under `tests/Multitenancy`. They use the real test database to verify the schema-per-tenant layout, catalog and tenant fixtures, `search_path`-based entity resolution, request host resolution through the tenant resolver, tenant fixtures loading in internal and external modes, and the OpenAPI server list exposed on `/api`.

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

The suite seeds the tenant it needs through `tenant:fixtures:load --mode=internal --tenant=vot6 --group=vot`.

`TenantFixturesLoadTest` runs `tenant:fixtures:load --mode=external --tenant=... --group=...` against the test database, creating and then dropping a temporary `igts_catalog` schema and its `IGTS25`/`IGTS26` registrations, including description updates, required-option errors, and mode validation. `SchemaAdaptationTest` covers internal fixture loading, the `vot_catalog`/`vtc_catalog` mirroring of matching `vos_catalog` rows, and command validation. `TenantResolutionTest` also covers resolution of an active external tournament using the primary application user.

---

## Writing multitenancy tests

Put tests that exercise the tenant schema layout, tenant seeding, or `search_path` behaviour in `tests/Multitenancy`. Use `tests/Integration` for broader integration tests that are not specific to multitenancy.