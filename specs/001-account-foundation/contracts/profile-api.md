# API Contract: Personal Profile (Increment 3)

**Base URL (local)**: `http://localhost:8000`. **Prefix**: `/api/v1`. **Format**: JSON (UTF-8).

**Decision**: D-PROFILE.1 Option B. **Spec**: FR-082 to FR-093. **Data shapes**: [data-model.md](../data-model.md)
(`ProfileUpdateInput`, `ProfileRepresentation`). Client requirements, error body shapes and cookies are the same as
in [auth-api.md](auth-api.md), with two additions: `PATCH` carries `Content-Type: application/json` and
`X-XSRF-TOKEN` exactly like POST, and CORS allows `PATCH`.

Both endpoints always act on the **session user's own profile**. There is no ID parameter; a `user_id` in the query
or body never selects another profile (in the body it is rejected, see 422). Bearer tokens never authenticate.
Every response carries `Cache-Control: no-store, private`.

**Evaluation order**: (expired remembered-session marker ends the session) → 419 (PATCH) → 401 → 403 (restricted;
session ended) → 429 (per user) → 404 (no profile row) → 422 (PATCH) → 200.

## 1. `GET /api/v1/profile`

Rate limit: 120 per minute per user (`profile-read`).

**200**

```json
{
  "data": {
    "profile": {
      "first_name": "María José", "middle_name": null, "last_name": "Dela Cruz", "suffix": null,
      "display_name": null, "bio": null, "mobile_number": null
    },
    "account": {
      "email": "maria.santos+demo@example.com", "email_verified_at": null, "status": "active",
      "created_at": "2026-12-08T13:00:00+00:00"
    }
  }
}
```

**401** `{ "message": "Unauthenticated." }` · **403** `{ "message": "This account can't be used right now." }` ·
**429** with `Retry-After`.

## 2. `PATCH /api/v1/profile`

Rate limit: 20 per minute per user (`profile-update`). Partial update: only keys sent are changed.

**Request** (any subset of the permitted keys):

```json
{ "first_name": "María José", "middle_name": "Reyes", "last_name": "Dela Cruz", "suffix": "Jr.",
  "display_name": "Majo", "bio": "Learning guitar.\nAlso calculus.", "mobile_number": "0917 123 4567" }
```

`null` or `""` clears an optional field. `mobile_number` is stored as `+639171234567`.

**200** `{ "message": "Profile updated.", "data": { …same shape as GET… } }`

**422** (nothing saved):

| Case | Field message |
|---|---|
| First or last name sent empty | "Enter your first name." / "Enter your last name." |
| Name field too long | "Keep your {field} to {N} characters or fewer." |
| Unsupported characters | "Remove unsupported characters from your {field}." |
| Bio too long | "Keep your bio to 500 characters or fewer." |
| Mobile number invalid | "Enter a Philippine mobile number, like 0917 123 4567." |
| Non-permitted key (`email`, `password`, `status`, `email_verified_at`, `user_id`, `id`, timestamps, anything else) | "This field can't be changed here." |
| Non-string value | Same as the field's "unsupported" or "Enter …" message |

**401**, **403**, **419** (`{ "message": "Your session expired. Please try again." }`), **429** as above.
