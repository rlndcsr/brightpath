# Data Model: Coach Service Management (Feature 004)

**Spec**: [spec.md](spec.md) · **Research**: [research.md](research.md). One additive migration creates two tables. No
existing table changes.

## 1. `coach_services`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | Never exposed |
| `public_id` | char(26) unique | ULID used in URLs |
| `coach_profile_id` | FK `coach_profiles`, cascade | The owner, set at creation and immutable (FR-004) |
| `creation_key` | char(36) | Client UUID; unique with `coach_profile_id` (FR-024) |
| `status` | varchar(16) | `draft`, `published`, `unpublished`, `archived` |
| `title` | varchar(80) | Always present |
| `learning_area` | varchar(32) null | `LearningArea` code |
| `description` | varchar(2000) null | |
| `skills`, `outcomes` | json | Lists, possibly empty |
| `experience_level` | varchar(16) null | `beginner`, `intermediate`, `advanced`, `all_levels` |
| `preparation` | varchar(1000) null | |
| `delivery_format` | varchar(16) null | `online`, `face_to_face`, `both` |
| `area_id`, `area_name` | varchar(16), varchar(120) null | Province or equivalent, as saved |
| `city_id`, `city_name` | varchar(16), varchar(120) null | City or municipality, as saved |
| `duration_minutes` | smallint null | 30, 45, 60, 90, 120 |
| `price_centavos` | unsigned int null | 100 to 10,000,000 |
| `restricted_at` | timestamp null | Restriction overlay |
| `restriction_explanation` | varchar(500) null | Coach-visible explanation only (FR-068) |
| `revision` | unsigned int, default 1 | Stale-edit token for information and status |
| `created_at`, `updated_at` | timestamps | `updated_at` changes only with Coach changes |

Indexes: `unique(public_id)`, `unique(coach_profile_id, creation_key)`, `(coach_profile_id, updated_at, id)`,
`(coach_profile_id, status, updated_at, id)`.

## 2. `coach_service_restriction_events` (private, append-only)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `coach_service_id` | FK, cascade | |
| `event` | varchar(24) | `restricted`, `explanation_changed`, `lifted` |
| `actor_type` | varchar(16) | `administrator` or `system`; never `owner` |
| `reason_category` | varchar(32) null | Required for `restricted` and `lifted` |
| `coach_explanation` | varchar(500) null | The explanation in force after the event |
| `evidence` | json null | Only for `restricted`: status, revision and every FR-009 item as saved |
| `created_at` | timestamp | |

The model refuses updates and deletes and hides every attribute.

## 3. Status transitions (FR-029)

```text
(new) ─save draft→ draft ─publish→ published ─unpublish→ unpublished ─republish→ published
(new) ─publish──────────────────→ published
draft ─archive→ archived          unpublished ─archive→ archived (final)
```

## 4. Rules by operation

| Operation | Coach state | Service status | Validation | Restriction |
|---|---|---|---|---|
| Create draft | Active, Paused | none | Progressive | none |
| Create and publish | Active | none | Complete | none |
| Save | Active, Paused | draft, unpublished | Progressive; unchanged outdated references allowed | Allowed |
| Save | Active, Paused | published | Complete, no outdated reference | Allowed |
| Publish, republish | Active | draft, unpublished | Complete, no outdated reference | Refused |
| Unpublish | Active, Paused | published | None | Allowed |
| Archive | Active, Paused | draft, unpublished | None | Allowed |
| Read | Any state with a profile | any | None | Notice and authorized explanation |

## 5. Location reference file

`backend/resources/reference/philippine-locations.json` (research R1):

```json
{
  "schema": 1, "fictional": false,
  "edition": null, "source": null, "licence": null, "retrieved_on": null,
  "areas": [
    { "id": "…", "code": "…", "name": "…", "kind": "province | region", "aliases": [],
      "cities": [ { "id": "…", "code": "…", "name": "…", "kind": "city | municipality", "aliases": [] } ] }
  ]
}
```

Every id, code and alias resolves to one place; the loader refuses a file with duplicates. A missing or refused file makes the
reference *unavailable*, which is logged and is not the same as a valid file with no areas.

## 6. Derived values (never stored)

- **Issues**: each unmet publication requirement, with its field, kind (`missing`, `invalid`, `outdated`, `unavailable`) and message.
- **Marketplace-ready**: published, no issues, not restricted, and the Coach is Active and eligible (FR-041).
- **Discoverable**: marketplace-ready and production eligibility; always false in Feature 004 (FR-042).
