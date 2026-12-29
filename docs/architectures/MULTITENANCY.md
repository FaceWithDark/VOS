# VOS Platform Multitenancy Architecture

## Current state

Phase 1 (schema adaptation and Doctrine synchronisation) is implemented.

- **Catalog schemas:** `vos_catalog`, `vot_catalog`, `vtc_catalog`.
- **Tenant schemas:** one schema per default registered tournament (`vot1_tenant` through `vot6_tenant`, `vot5_5_tenant`, `vtc1_tenant` through `vtc3_tenant`). Each tenant schema contains its own `roles`, `users`, `mods`, `rounds` and `beatmaps` tables.
- **Catalog entity mappings** target `vos_catalog` explicitly.
- **Tenant entity mappings** (`App\Entity\Tourney\*`) leave the schema unset so PostgreSQL resolves tables through the connection's `search_path`.
- **Doctrine schema commands:** `schema_filter` excludes tenant and parent-catalog schemas from global schema commands; `schema_ignore_classes` excludes the unqualified tenant entities. Global `doctrine:schema:update` only compares the catalog entities.
- **Fixtures:** `doctrine:fixtures:load` seeds the catalog schemas only. Tenant defaults are loaded through `tenant:fixtures:load --tenant=<name>`, which sets the connection's `search_path`, loads the tenant roles, and restores `public` afterwards.
- **Request resolution:** a `kernel.request` listener at priority `4096` resolves active `internal` tournaments from `vos_catalog.tournaments` for main requests on `*.vososu.site` and `*.dev.vososu.site`. Matching is case-insensitive and treats `.` and `_` subdomain variants alike (so `vot5.5` and `vot5_5` resolve `VOT5.5`). The resolved `TournamentEntity` and schema name (for example `vot6_tenant`) live in `TenantContext`; unknown, inactive, and external tenants return 404, while base hosts (`vososu.site`, `dev.vososu.site`), `localhost`, and other hosts keep the global behaviour.
- **Search path:** after resolving, the listener runs `SET search_path TO "<tenant_schema>"` so unqualified tenant queries use only that schema; base/global requests reset an open connection to `public`. A Doctrine DBAL middleware reapplies the context schema on every physical connect/reconnect, and `TenantContext` is reset between requests.
- **Database schema reference:** see [DATA-DICTIONARY.md](./DATA-DICTIONARY.md).

## Planned phases

### Phase 3: OpenAPI server block handling

- Decorate API Platform's OpenAPI factory to inject active tenant subdomains as OpenAPI `Server` objects.
- Handle documentation being disabled without breaking the container.

### Phase 4: External tenant setup and isolation

- Create one PostgreSQL role per external tenant with schema usage and data privileges, no DDL, no access to other schemas, and a tenant-specific default `search_path`.
- Allow `TenantContext` to provide restricted credentials for external tenants; internal tenants keep the primary application user.
- Optionally add row-level security as a secondary safeguard.
- Add integration coverage for tenant isolation and denied cross-schema access.

## Testing guidance

Tenant isolation tests live under `tests/Multitenancy/`. `TenantResolutionTest` drives real HTTP requests through the kernel and verifies host resolution, `search_path` switching, tenant isolation, 404s, base-host fallback, and reconnects.
