# API Contract: Coach Services (Feature 004)

**Prefix**: `/api/v1/coach`. The common rules of `specs/002-coach-onboarding/contracts/coach-api.md` §0 apply unchanged:
session cookies, CSRF, no-store, middleware chain, session owner only, no route-model binding, and `{message}` or
`{message, errors}` bodies. Only additions are described here.

## 1. Routes

| Method and path | Purpose | Throttle (per user) |
|---|---|---|
| `GET services` | List, search, filter, counts | `coach-service-read` 120/min |
| `POST services` | Create a draft or publish directly | `coach-service-write` 30/min |
| `GET services/{service}` | One service (saved preview, editor) | `coach-service-read` |
| `PATCH services/{service}` | Save information | `coach-service-write` |
| `POST services/{service}/publish` | Publish or republish, optionally with changes | `coach-service-write` |
| `POST services/{service}/unpublish` | Unpublish | `coach-service-write` |
| `POST services/{service}/archive` | Archive | `coach-service-write` |
| `GET service-locations` | Supported locations | `coach-service-read` |

`{service}` is the public ULID, resolved by an owner-scoped query. There is no delete, restore, restriction or public route.

## 2. Service representation

```json
{
  "id": "01J…", "status": "draft", "revision": 3, "updated_at": "2026-12-29T04:00:00+00:00",
  "fields": {
    "title": "…", "learning_area": "technology", "description": "…", "skills": ["…"],
    "experience_level": "beginner", "outcomes": ["…"], "preparation": null,
    "delivery_format": "both",
    "location": { "area": { "id": "…", "name": "…" }, "city": { "id": "…", "name": "…" } },
    "duration_minutes": 60, "price": "750.00"
  },
  "issues": [ { "field": "description", "kind": "missing", "message": "…" } ],
  "availability": { "ready": false, "reasons": ["not_published"] },
  "restriction": null,
  "actions": { "edit": true, "publish": true, "unpublish": false, "archive": true }
}
```

- `location` is null or has an `area` and a `city` that may be null. Names are current when the place is supported,
  otherwise as saved.
- `issues` lists what blocks publication. `kind` is `missing`, `invalid`, `outdated`, or `unavailable` when a
  saved place cannot be checked because the location reference is missing or damaged. Empty for Archived services.
- `availability.reasons` codes, in order: `coach_suspended`, `coach_deactivated`, `coach_unavailable`, `coach_paused`,
  `restricted`, `not_published`, `outdated_learning_area`, `outdated_location`, `location_unavailable`,
  `incomplete`. `ready` means marketplace-ready. It never means that Learners can find or book the service.
- `restriction` is null, or `{ "notice": "<generic text>", "explanation": "<authorized text>" | null }`. Nothing else about
  a restriction is ever returned.
- `actions` is display information. The backend checks every request again.

**List item**: the same, but `fields` has only `title`, `learning_area`, `delivery_format`, `duration_minutes` and `price`.

## 3. `GET services`

Query: `status` = `all` (default; excludes Archived), `draft`, `published`, `unpublished` or `archived`; `search` (title part,
at most 80 characters); `page` (from 1). Invalid values give 422. A page beyond the last returns the last page.

```json
{ "data": [ … ],
  "meta": { "page": 1, "per_page": 12, "total": 3, "last_page": 1,
            "counts": { "all": 4, "draft": 1, "published": 2, "unpublished": 1, "archived": 1 } } }
```

`total` counts matches. `counts` never depends on the query.

## 4. `POST services`

Body: `creation_key` (UUID), `intent` (`draft` or `publish`), `fields`. **201** `{message, data}`. **200** with the same shape
for an exact repeat. **409** `{message, code: "already_created", data}` when the key already created a service that differs
from the submission.

## 5. `PATCH services/{service}` and `POST …/publish`

Body: `revision` and `fields` (optional for publish). Absent field keys are unchanged. **200** `{message, data}`.

`fields.location` is null or `{ "area_id": "…", "city_id": "…" | null }`. The rules apply to the merged result. When its
`delivery_format` is `online`, the saved location is removed, and a location sent in the same request gives 422. `fields.price` is a decimal string, an integer, or null.

## 6. `POST …/unpublish` and `POST …/archive`

Body: `revision` only. **200** `{message, data}`.

## 7. Order of evaluation and errors

After the common steps (419, 401, 429, account not active): Coach state, envelope (422), then under the lock: Coach
state again, service lookup, Archived, revision, status, restriction (publish only), information. Archived comes before the
revision, so a Coach whose service was archived elsewhere is told that it is read-only.

| Status | Message | When |
|---|---|---|
| 404 | `No Coach profile found.` | No profile (including an onboarding draft) |
| 404 | `Service not found.` | Unknown, malformed or another Coach's service: identical |
| 403 | `This isn't available for your Coach profile right now.` | Deactivated, Suspended or ineligible Coach changes something |
| 403 | `Your Coach participation is paused. Resume it to publish services.` | A Paused Coach publishes |
| 403 | `This service is restricted, so it can't be published.` | Publishing a restricted service |
| 409 | `This was changed somewhere else. Load the latest version and try again.` | Old `revision` |
| 409 | `This service is archived, so it can't be changed.` | Any change to an Archived service |
| 409 | `Unpublish this service before you archive it.` | Archiving a Published service |
| 409 | `This change can't be made from the service's current status.` | Any other transition |
| 422 | field errors `fields.<key>` or `fields.<key>.<index>` | Every problem is reported at once |

Protected or unknown keys (owner, status, restriction, explanation, timestamps, availability) give 422 on that key and
change nothing.

## 8. `GET service-locations`

`{ "data": { "edition": "…" | null, "areas": [ { "id", "name", "cities": [ { "id", "name" } ] } ] } }`. An empty `areas` means
that no reference is installed. Needs a Coach profile.

A missing or damaged reference is not an empty one: **503** `Locations can't be loaded right now. Please try again later.`
While it lasts, Online services, reading, unpublishing and archiving work, and an unchanged place can be kept when a Draft
or Unpublished service is saved. Choosing a place, publishing with one, and saving a Published service with one give 422 on
`fields.location`. No place is reported as outdated.

## 9. Changes to existing responses

- `GET /coach` `capabilities` gains `view_services`, `manage_services` and `publish_services`.
- `GET /coach/dashboard` gains `services: { "published_count": n }`, and checklist item `first_service` is `complete` or
  `incomplete` (F002 supersession). Nothing else changes.
