# VOS Platform Data Dictionary

## Schema layout

- Catalog schemas: `vos_catalog`, `vot_catalog`, `vtc_catalog`, plus external group catalogs named `<group>_catalog` (for example `igts_catalog`) created by `tenant:fixtures:load --mode=external`; group catalogs mirror the parent-catalog `tournaments` table, and rows use the same format as `vos_catalog.tournaments`. The Catalog migration flow seeds the existing VOT/VTC rows into `vot_catalog` and `vtc_catalog`.
- Tenant schemas: `vot1_tenant`, `vot2_tenant`, `vot3_tenant`, `vot4_tenant`, `vot5_tenant`, `vot5_5_tenant`, `vot6_tenant`, `vtc1_tenant`, `vtc2_tenant`, `vtc3_tenant`, plus external `<tenant>_tenant` schemas managed by their external team.
- Every tenant schema mirrors the tables documented below for `vot6_tenant`.
- Tenant entity mappings are unqualified; the connection's `search_path` selects the tenant schema.

## Table: `tournaments` (Schema: `vos_catalog`)

- **Description**: Catalog of all registered tournaments. The `name` maps to the subdomain and the tenant schema name.
- **Owner**: postgres

| Field Name | Data Type | Length | Constraints | Nullable | Default Value | Description | Example Value |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| id | INTEGER (IDENTITY) | 4 bytes | PK | No | Always generated as identity | Unique auto-incrementing identifier for the tournament. | 6 |
| name | TEXT | Variable | UK | No | None | Unique identifier used for subdomain and schema routing. | VOT6 |
| description | TEXT | Variable | None | Yes | None | Detailed description of the tournament. | Vietnamese Osu!taiko Tournament 6 |
| tenant_mode | CHARACTER VARYING | 20 | CHECK | No | 'internal' | Determines who manages the tenant ('internal' or 'external'). | internal |
| status | BOOLEAN | 1 byte | None | No | TRUE | Operational toggle state (true = active, false = inactive). | true |
| create_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | No | NOW() | Timestamp when the tournament was registered. | 2026-07-17 00:00:00+00 |
| update_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | Yes | NULL | Timestamp when the tournament record was last modified. | 2026-07-18 12:00:00+00 |

---

## Table: `roles` (Schema: `vos_catalog`)

- **Description**: Global roles definition for the base VOS domain.
- **Owner**: postgres

| Field Name | Data Type | Length | Constraints | Nullable | Default Value | Description | Example Value |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| id | INTEGER (IDENTITY) | 4 bytes | PK | No | Always generated as identity | Unique auto-incrementing identifier for the role. | 1 |
| name | TEXT | Variable | UK | No | 'User' | String descriptor of the user role name. | User |
| description | TEXT | Variable | None | Yes | NULL | Extended narrative explaining the role permissions. | can only interact with what exposed to the website. |
| status | BOOLEAN | 1 byte | None | No | TRUE | Operational toggle state (true = active, false = inactive). | true |
| create_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | No | NOW() | Timestamp when the role was created. | 2026-07-16 22:00:00+00 |
| update_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | Yes | NULL | Timestamp when the role was last modified. | NULL |

---

## Table: `users` (Schema: `vos_catalog`)

- **Description**: Info about osu!taiko users that DO NOT belong to any registered tournaments.
- **Owner**: postgres

| Field Name | Data Type | Length | Constraints | Nullable | Default Value | Description | Example Value |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| id | INTEGER | 4 bytes | PK | No | None | User ID taken from osu! API. | 19817503 |
| role_id | INTEGER | 4 bytes | FK (roles.id) | No | None | Foreign key linking to global role definitions. | 1 |
| name | TEXT | Variable | UK | No | None | User osu! username. | DeepInDark |
| avatar | TEXT | Variable | None | No | None | User osu! avatar URL. | https://a.ppy.sh/19817503?1752731877.png |
| rank | SMALLINT | 2 bytes | UK | No | None | User osu!taiko rank (max 32,767 due to SMALLINT type). | 5147 |
| country_flag | CHARACTER VARYING | 2 | None | No | None | ISO 3166-1 alpha-2 country code. | VN |
| status | BOOLEAN | 1 byte | None | No | TRUE | Operational toggle state (true = active, false = inactive). | true |
| create_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | No | NOW() | Timestamp when the user record was created. | 2026-07-16 23:00:00+00 |
| update_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | Yes | NULL | Timestamp when the user record was last modified. | NULL |

---

## Table: `tournaments` (Schema: `vot_catalog` / `vtc_catalog`)

- **Description**: Parent catalog for a tournament series, grouping its registered iterations (VOT1, VOT2, ...).
- **Owner**: postgres

| Field Name | Data Type | Length | Constraints | Nullable | Default Value | Description | Example Value |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| id | INTEGER (IDENTITY) | 4 bytes | PK | No | Always generated as identity | Unique auto-incrementing identifier. | 1 |
| name | TEXT | Variable | UK | No | None | Unique name of the parent tournament series. | VOT |
| description | TEXT | Variable | None | Yes | NULL | Detailed description of the parent series. | Vietnamese Osu!taiko Tournament series hosted under VOS organisation. |
| status | BOOLEAN | 1 byte | None | No | TRUE | Operational toggle state (true = active, false = inactive). | true |
| create_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | No | NOW() | Timestamp when the record was created. | 2026-07-15 10:00:00+00 |
| update_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | Yes | NULL | Timestamp when the record was last modified. | NULL |

---

## Table: `roles` (Schema: tenant schemas)

- **Description**: Tenant-specific roles definition (e.g., VOT6).
- **Owner**: postgres

| Field Name | Data Type | Length | Constraints | Nullable | Default Value | Description | Example Value |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| id | INTEGER (IDENTITY) | 4 bytes | PK | No | Always generated as identity | Unique auto-incrementing identifier for the role. | 1 |
| name | TEXT | Variable | UK | No | 'Player' | String descriptor of the tenant role name. | Player |
| description | TEXT | Variable | None | Yes | NULL | Extended narrative explaining the role permissions. | can participate in list of active VOT tournaments as long the participant is within the rank range. |
| status | BOOLEAN | 1 byte | None | No | TRUE | Operational toggle state (true = active, false = inactive). | true |
| create_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | No | NOW() | Timestamp when the role was created. | 2026-07-16 22:00:00+00 |
| update_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | Yes | NULL | Timestamp when the role was last modified. | NULL |

---

## Table: `users` (Schema: tenant schemas)

- **Description**: Info about osu!taiko users that BELONG to this specific registered tournament.
- **Owner**: postgres

| Field Name | Data Type | Length | Constraints | Nullable | Default Value | Description | Example Value |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| id | INTEGER | 4 bytes | PK | No | None | User ID token from osu! API. | 19817503 |
| role_id | INTEGER | 4 bytes | FK (roles.id) | No | None | Foreign key linking to tenant role definitions. | 1 |
| name | TEXT | Variable | UK | No | None | User osu! username at time of registration. | DeepInDark |
| avatar | TEXT | Variable | None | No | None | User osu! avatar URL at time of registration. | https://a.ppy.sh/19817503?1752731877.png |
| rank | SMALLINT | 2 bytes | UK | No | None | User osu!taiko rank at time of registration (max 32,767 due to SMALLINT type). | 5147 |
| country_flag | CHARACTER VARYING | 2 | None | No | None | ISO 3166-1 alpha-2 country code. | VN |
| status | BOOLEAN | 1 byte | None | No | TRUE | Operational toggle state (true = active, false = inactive). | true |
| create_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | No | NOW() | Timestamp when the user record was created. | 2026-07-16 23:00:00+00 |
| update_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | Yes | NULL | Timestamp when the user record was last modified. | NULL |

---

## Table: `mods` (Schema: tenant schemas)

- **Description**: Storing mods definition used in a mappool within this tournament.
- **Owner**: postgres

| Field Name | Data Type | Length | Constraints | Nullable | Default Value | Description | Example Value |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| id | INTEGER (IDENTITY) | 4 bytes | PK | No | Always generated as identity | Unique auto-incrementing identifier for the mod. | 1 |
| name | TEXT | Variable | UK | No | None | Abbreviation of the mod. | HDHR |
| description | TEXT | Variable | None | Yes | NULL | Detailed description of the mod category. | Hard Rock + Hidden |
| status | BOOLEAN | 1 byte | None | No | TRUE | Operational toggle state (true = active, false = inactive). | true |
| create_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | No | NOW() | Timestamp when the mod was created. | 2026-07-16 22:00:00+00 |
| update_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | Yes | NULL | Timestamp when the mod was last modified. | NULL |

---

## Table: `rounds` (Schema: tenant schemas)

- **Description**: Rounds definition for this specific tournament.
- **Owner**: postgres

| Field Name | Data Type | Length | Constraints | Nullable | Default Value | Description | Example Value |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| id | INTEGER (IDENTITY) | 4 bytes | PK | No | Always generated as identity | Unique auto-incrementing identifier for the round. | 1 |
| name | TEXT | Variable | UK | No | None | Name of the tournament round. | RO32 |
| description | TEXT | Variable | None | Yes | NULL | Detailed description of the round rules. | Round of 32 (Best of 9, 1 ban). |
| status | BOOLEAN | 1 byte | None | No | TRUE | Operational toggle state (true = active, false = inactive). | true |
| create_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | No | NOW() | Timestamp when the round was created. | 2026-07-16 22:00:00+00 |
| update_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | Yes | NULL | Timestamp when the round was last modified. | NULL |

---

## Table: `beatmaps` (Schema: tenant schemas)

- **Description**: Beatmaps information used in a mappool within this tournament.
- **Owner**: postgres

| Field Name | Data Type | Length | Constraints | Nullable | Default Value | Description | Example Value |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| id | INTEGER | 4 bytes | PK | No | None | Beatmap ID taken from osu! API. | 4379530 |
| mod_id | INTEGER | 4 bytes | FK (mods.id) | No | None | Foreign key linking to the specific mod category. | 1 |
| round_id | INTEGER | 4 bytes | FK (rounds.id) | No | None | Foreign key linking to the specific tournament round. | 1 |
| details | JSONB | Variable | None | No | None | Structured JSON blob holding beatmap parameters. | *See footnote for more details*[^beatmap_note] |
| status | BOOLEAN | 1 byte | None | No | TRUE | Operational toggle state (true = active, false = inactive). | true |
| create_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | No | NOW() | Timestamp when the beatmap was added. | 2026-07-17 01:00:00+00 |
| update_on | TIMESTAMP WITH TIME ZONE | 8 bytes | None | Yes | NULL | Timestamp when the beatmap was last modified. | NULL |

---

## Footnotes & payload references

[^beatmap_note]: Template beatmap data structure stored in JSON binary (JSONB) format:
    ```yaml
    name: "アイデンティティ"
    fa: "宵崎 奏 (CV: 楠木ともり) × 初音ミク"
    banner: "https://assets.ppy.sh/beatmaps/2089661/covers/cover.jpg?1756886427"
    diff: "Identify me."
    sr: 4.77
    bpm: 195
    length: "02:28"
    od: 6.00
    hp: 6.00
    mapper: "DeepInDark"
    selector: "DeepInDark"
    ```
