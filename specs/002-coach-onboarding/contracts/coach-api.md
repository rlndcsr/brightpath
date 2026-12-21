# API Contract: Coach Onboarding and Management (Feature 002)

**Status**: approved design (D-TECH.2, 2026-12-11), with the review corrections (M-1, M-3, M-5, M-14, B-1, B-3).
Nothing is implemented. **Base URL (local)**: `http://localhost:8000`.
**Prefix**: `/api/v1/coach`. **Format**: JSON (UTF-8), except photo upload (multipart) and photo retrieval (image
bytes).

**Spec**: FR-001 to FR-109, SPR-001 to SPR-012. **Data**: [../data-model.md](../data-model.md).
**Research**: [../research.md](../research.md) R4 to R15, R19.

## 0. Common rules

### 0.1 Client requirements (unchanged from Feature 001)

These are as in `specs/001-account-foundation/contracts/auth-api.md` and `profile-api.md`:

- `credentials: include`, `Accept: application/json`, `X-Requested-With: XMLHttpRequest`;
- every non-GET request sends `X-XSRF-TOKEN` from the `XSRF-TOKEN` cookie. Multipart uploads send it too;
- JSON requests send `Content-Type: application/json`. Multipart requests let the client set the boundary;
- CORS stays `GET, POST, PATCH` with the existing header allowlist. **No CORS change is needed.**

### 0.2 Middleware and ownership

- **Chain on every route**: `auth.no-store`, then `remember.current`, then `auth:sanctum`, then `account.active`, then
  the named throttle. `PreventResponseCaching` is also outermost on the `api` group.
- **Every response**, including errors and photo bytes, carries `Cache-Control: no-store, private` and
  `Pragma: no-cache`.
- **Session owner only.** No route or body parameter selects another account.
  - The only route parameter is a photo's opaque ULID, resolved by an owner-scoped query. **No route-model binding,
    `findOrFail()` or `firstOrFail()` is used on Coach routes** (research R19, M-5).
  - A `user_id`, `id`, status, verification, basis, restriction, completeness or checklist value in a body is
    rejected as an unknown key (FR-049, SPR-002).
- **Bearer tokens never authenticate.**

### 0.3 Evaluation order

1. An expired remembered-session marker ends the session.
2. 419: CSRF, non-GET only.
3. 401: unauthenticated.
4. 429: per-user throttle.
5. 403 `account.active`: the account is not active; the session is ended.

Steps 4 and 5 keep the existing Feature 001 middleware precedence (owner decision, 2026-12-11): the framework's
middleware priority list sorts `ThrottleRequests` ahead of `account.active`, so a throttled request from an
inactive account can receive 429 before 403. This reveals nothing: a 429 body is fixed text, carries no Coach or
account data, and the request still never reaches a controller. Authorization and confidentiality tests cover both
orders.

6. Route preconditions without locks (a fast path only): 404 when the target is absent, and the capability pre-check
   (403 or 409).
7. 422: validation. Nothing is written.
8. The locked transaction re-reads the account row, the profile or draft and the photo rows, and re-checks account
   status, restriction, eligibility, state and tokens from those **freshly locked rows**, never from the middleware's
   user instance (research R4, M-2). A failure returns 403, 404 or 409, and nothing is written.
9. Success.

### 0.4 Error bodies (Feature 001 shapes only)

| Status | Body | When |
|---|---|---|
| 401 | `{ "message": "Unauthenticated." }` | No session |
| 403 | `{ "message": "This account can't be used right now." }` | Account not active (session ended; Feature 001) |
| 403 | `{ "message": "This isn't available for your Coach profile right now." }` | Coach capability denied: restriction, eligibility, or a state without the capability. **Never states the cause** (FR-090) |
| 403 | `{ "message": "Coach activation isn't available yet. Your draft is saved." }` | Activation denied for eligibility, only after the draft was found (FR-013; §3) |
| 404 | `{ "message": "No onboarding draft found." }` | No draft exists for the account |
| 404 | `{ "message": "No Coach profile found." }` | No profile exists for the account |
| 404 | `{ "message": "Photo not found." }` | Any photo ID that is malformed, unknown, another user's, `pending` or `discarded`, or whose file is missing. Existence is never revealed (M-5) |
| 409 | `{ "message": "This was changed somewhere else. Load the latest version and try again." }` | Stale `draft_id` (a different draft exists), `revision` or `status_revision` |
| 409 | `{ "message": "You already have a Coach profile." }` | Draft read, create or save, or activation, when a profile exists |
| 409 | `{ "message": "You already have an onboarding draft." }` | Draft create when one exists |
| 409 | `{ "message": "This change can't be made from your current status." }` | Lifecycle transition not permitted from the committed status (including repeats) |
| 409 | `{ "message": "This photo can't be used. Upload it again." }` | `photo_id` is not a `staged` photo of the user (superseded, retired, attached or another user's), or an upload was superseded before it finished |
| 413 | `{ "message": "Content Too Large" }` | Multipart body over the server limit (framework status text through the existing renderer) |
| 419 | `{ "message": "Your session expired. Please try again." }` | CSRF |
| 422 | `{ "message": "…", "errors": { "field": ["…"] } }` | Validation; messages in §9 |
| 429 | `{ "message": "Too many requests. Try again in N seconds." }` + `Retry-After` | Throttle |
| 500 | `{ "message": "Something went wrong. Please try again." }` | Always generic; no trace, SQL, path or exception class |

No 404 or other error body contains a model class name, an internal numeric ID, a storage path or exception details.
Tests assert the exact bodies above (research R19).

**Client handling**:

- After any 403 or 409, the client reloads `GET /api/v1/coach` (and the affected resource) to learn the current
  state.
- On 409 it keeps the user's unsaved input and offers to load the latest version (FR-035).
- On 403 it first calls `GET /api/v1/auth/me`. If the account is no longer active, the Feature 001 handling applies.

### 0.5 Rate limits (TD-6, approved)

| Limiter | Limit (per user) | Routes |
|---|---|---|
| `coach-read` | 120/min | §1, §2.1, §4.1, §6 |
| `coach-photo-read` | 120/min | §5.2 |
| `coach-write` | 30/min | §2.2, §2.3, §2.4, §4.2, §5.3 |
| `coach-activate` | 10/min | §3 |
| `coach-lifecycle` | 10/min | §7 |
| `coach-photo-upload` | 10/min and 50/day | §5.1 |

### 0.6 Shared shapes

```jsonc
// AccountName: read-only, from the personal profile (FR-005). Never editable here.
{ "first_name": "María José", "last_name": "Dela Cruz" }

// PhotoRef: an opaque reference only. No path, URL, size or file name.
{ "id": "01JF8Y3K2M7Q9T4V6W8X0Z1A2B", "width": 640, "height": 640 }

// CoachProfileFields
{
  "headline": "Laravel and web development coach",
  "introduction": "I help beginners build real web projects step by step…",
  "languages": ["fil", "en"],             // codes from §8.1, in the user's order
  "learning_areas": ["technology"],       // codes from §8.2
  "skills": ["Laravel", "Web design"],    // display names, in order
  "experience": null,
  "education": "BS Computer Science (self-reported)",
  "certifications": null,
  "portfolio_links": ["https://example.com/portfolio"]
}
```

`Capabilities` (booleans, computed by `CoachAccess` from FR-079):

```json
{
  "start_onboarding": false, "edit_draft": false, "activate": false,
  "view_dashboard": true, "view_profile": true, "edit_profile": true, "manage_photo": true,
  "pause": true, "resume": false, "deactivate": true, "reactivate": false
}
```

## 1. `GET /api/v1/coach` — status and workspace entry

**Purpose**: backend-confirmed state, workspace entry (FR-073) and capabilities (FR-075). Available in every state,
because it is the workspace-entry endpoint.

**200**:

```json
{
  "data": {
    "state": "active",
    "entry": "dashboard",
    "lifecycle_status": "active",
    "status_revision": 3,
    "draft": null,
    "activation": null,
    "capabilities": { "…": "see §0.6" }
  }
}
```

| `state` | `entry` | `lifecycle_status` | `status_revision` | `status_explanation` | `draft` | `activation` |
|---|---|---|---|---|---|---|
| `none` | `introduction` | `null` (no profile, so no lifecycle status) | omitted | omitted | `null` | `{ "available": bool }` |
| `draft` | `onboarding` | `null` (no profile, so no lifecycle status) | omitted | omitted | `{ "resume_step": 1–4 }` | `{ "available": bool }` |
| `active`, `paused` | `dashboard` | `active` / `paused` | present | omitted | `null` | `null` |
| `ineligible` | `profile` | `active` / `paused` (persisted, unchanged) | present | omitted | `null` | `null` |
| `deactivated` | `profile` | `deactivated` | present | omitted | `null` | `null` |
| `suspended` | `profile` | `suspended` | **omitted** | `"Your Coach participation is restricted. Some Coach features are unavailable."` | `null` | `null` |

Rules:

- `activation.available` is the result of the eligibility check for this account. **No reason codes** are returned,
  so the development allowlist and configuration are not revealed (TD-14).
- **Suspended allowlist (FR-090, CR-1, TD-14)**: a Suspended Coach receives exactly:
  - `state: "suspended"` and `entry: "profile"`;
  - their effective status, `lifecycle_status: "suspended"`;
  - the generic explanation `status_explanation`, identical for every Suspended Coach;
  - `capabilities`, which shows every unavailable capability as `false` (only `view_profile` is `true`);
  - `draft: null` and `activation: null`, as in the table above. These keys are part of the response shape for every
    state with a profile (owner decision, 2026-12-11) and are constant for every Suspended Coach, so they reveal
    nothing about the restriction or the underlying status.

  The response **never** contains the underlying participation status, `status_revision` (a mutation token a Suspended
  Coach cannot use), `restricted_at`, a reason or reason category, actor details, or any event or audit data.
- `ineligible` keeps the persisted `lifecycle_status`. The UI explains that Coach capabilities are currently
  unavailable without claiming a status change (FR-087).
- The activation basis is never returned.

## 2. Onboarding draft

### 2.1 `GET /api/v1/coach/onboarding-draft`

**Capability**: `ViewDraft` (state `draft`). **200**:

```json
{
  "data": {
    "draft": {
      "draft_id": "01JF8XZ5…",
      "revision": 4,
      "current_step": 3,
      "resume_step": 2,
      "fields": { "…CoachProfileFields, any value may be null or empty…": "" },
      "photo": null,
      "progress": 55
    },
    "account_name": { "first_name": "María José", "last_name": "Dela Cruz" }
  }
}
```

- `progress` is draft progress calculated by the backend with the FR-064 weights, labelled as draft progress
  (FR-070).
- `resume_step` follows the draft-validity rule (data-model §4).
- `photo` is the draft's `attached` photo, if any. A staged upload is not part of the draft until a save attaches it.

**409** `You already have a Coach profile.` when a profile exists (checked first). **404** when there is no draft.
**403** is not reachable in the `none` or `draft` states.

### 2.2 `POST /api/v1/coach/onboarding-draft` — start onboarding

**Capability**: `StartOnboarding` (state `none`). Request body: `{}` (unknown keys → 422). Under the account lock it
re-checks that no profile and no draft exist.

- **201** `{ "message": "Onboarding started.", "data": { …same as §2.1… } }`, with a new `draft_id`, `revision: 1`,
  `current_step: 1` and empty fields.
- **409** `You already have a Coach profile.` (checked first) or `You already have an onboarding draft.`
- A unique-constraint race is mapped to the same 409.

### 2.3 `PATCH /api/v1/coach/onboarding-draft` — save a step, Save and exit, Continue

**Capability**: `SaveDraft`. **Request**:

```json
{
  "draft_id": "01JF8XZ5…",
  "revision": 4,
  "step": 2,
  "advance": true,
  "fields": { "learning_areas": ["technology"], "skills": ["Laravel", "Web design"] },
  "photo_id": "01JF8Y3K…"
}
```

| Key | Rule |
|---|---|
| `draft_id` | Required; must be the current draft's generation ID, otherwise **409 stale** |
| `revision` | Required integer; must equal the current revision, otherwise **409 stale** |
| `step` | Required, 1 to 4: the step the user is on |
| `advance` | Optional boolean (default `false`). `true` = Continue: the step's fields must pass the **strict** rules (data-model §4) on the merged result, and the saved `current_step` becomes `step + 1`. Allowed only for steps 1 to 3. `false` = Save and exit or a plain save: only draft rules; `current_step = step` |
| `fields` | Optional object containing any subset of the draft keys. Absent keys are unchanged; `null` or `""` clears; arrays replace whole. Unknown keys → 422 |
| `photo_id` | Optional. Absent = unchanged. `null` = remove the draft photo (it becomes `discarded`). A ULID = attach that **staged** photo of the user (the old draft photo becomes `discarded`), otherwise **409 photo** |

- **Locked transaction**, in this order:
  1. lock the account row and the draft row;
  2. a profile exists → **409** `You already have a Coach profile.`;
  3. no draft exists → **404** `No onboarding draft found.` (an old tab after discard or activation; FR-109 case 1);
  4. a draft exists but `draft_id` differs (a replacement draft) or `revision` differs → **409 stale** (FR-109 case 2);
  5. validate the merged document;
  6. write; increment `revision`; attach or discard photos; mark every other `staged` photo of the account
     `discarded` (research R10).

  Discarded files are deleted after commit by the recoverable purge.
- **200** `{ "message": "Draft saved.", "data": { …same as §2.1, new revision… } }`
- **422**: errors keyed `fields.<key>` (for example `fields.headline`, `fields.skills.3`) or `photo_id`. **Nothing is
  saved**, including on a failed `advance`, and the user keeps their input.
- Only §2.2 creates drafts; a save never does.

### 2.4 `POST /api/v1/coach/onboarding-draft/discard`

**Capability**: `DiscardDraft`. **Request**: `{ "draft_id": "…", "revision": 4 }`.

- Locked transaction: lock the account and draft; profile exists → 409; no draft → 404; stale tokens → 409; delete
  the draft; set its photo and every `staged` photo of the account to `discarded`. The files are deleted after
  commit.
- **200** `{ "message": "Draft discarded." }`.

**Why POST and not DELETE**: the request needs a body (generation ID and revision), and bodies on `DELETE` are
unreliable. A query string would put tokens in logs, and `DELETE` would need a CORS change (research R14).

## 3. `POST /api/v1/coach/onboarding-draft/activate` — initial activation

**Capability**: `Activate` (state `draft` with current eligibility). **Request**: `{ "draft_id": "…", "revision": 4 }`.

**Sequence**: see plan.md, "Critical sequences" S1. The checks run in this order, so every response is accurate (M-14):

1. **Fast path without locks** (the same order): profile exists → **409** `You already have a Coach profile.`; no draft
   → **404** `No onboarding draft found.`; not eligible → **403** `Coach activation isn't available yet. Your draft
   is saved.`
2. Begin the transaction and lock the account row (the freshly read row is authoritative, M-2), then the draft row.
3. A profile exists → **409**. No draft → **404**. Stale `draft_id` or `revision` → **409 stale**.
4. Re-check the account status and eligibility from the locked row → **403** (the eligibility message above, since a
   draft exists).
5. Apply the strict rules to the **saved** draft, not to anything in the request (US2 scenario 13). If they fail:
   **422**, with errors keyed `fields.<key>`.
6. Insert the profile (`participation_status=active`, `activation_basis` from the eligibility path,
   `revision=1`, `status_revision=1`) and its child rows; move the draft's photo to the profile (still `attached`);
   mark every `staged` photo of the account `discarded`; write the `activated` event (actor `owner`, basis); delete
   the draft. Commit.
7. A `UniqueConstraintViolationException` gives **409** `You already have a Coach profile.`

**201** `{ "message": "Your Coach profile is set up.", "data": { …§1 shape for the new state… } }`. The wording never
implies verification, publication or booking eligibility (FR-041).

**Repeat after success**: **409**. Nothing new is created (FR-040).

## 4. Professional profile

### 4.1 `GET /api/v1/coach/profile`

**Capability**: `ViewProfile` (states `active`, `paused`, `deactivated`, `suspended`, `ineligible`). **200**:

```json
{
  "data": {
    "profile": { "…CoachProfileFields…": "", "photo": { "id": "01JF…", "width": 640, "height": 640 } },
    "account_name": { "first_name": "María José", "last_name": "Dela Cruz" },
    "lifecycle_status": "active",
    "read_only": false,
    "revision": 7
  }
}
```

- `read_only` is `true` for `deactivated`, `suspended` and `ineligible`. In those states `revision` is omitted.
- For `suspended`, the body is exactly this allowlist plus `status_explanation` (the same generic text as §1). Nothing
  about the restriction is included.
- **404** `No Coach profile found.` in the `none` and `draft` states.

### 4.2 `PATCH /api/v1/coach/profile` — save from the editing modal

**Capability**: `EditProfile` (`active` or `paused` with eligibility). **Request**:

```json
{
  "revision": 7,
  "fields": { "headline": "Senior Laravel coach", "experience": null },
  "photo_id": null
}
```

- The rules are the **strict** rules for every sent key, applied to the merged result (FR-046). Required fields
  cannot be emptied; optional fields can be cleared.
- `photo_id` semantics are the same as in §2.3. Attaching requires a `staged` photo of the user.
- Protected or unknown keys give **422** `This field can't be changed here.` (FR-049).
- **Locked transaction**: lock the account and profile; re-check the capability from the locked rows (403); check
  `revision` (409); validate; replace the child rows as whole sets; update; increment `revision`; handle the photo;
  mark every other `staged` photo of the account `discarded`.
- **200** `{ "message": "Profile saved.", "data": { …§4.1… } }`. **403** when not permitted (including a restriction
  or loss of eligibility since the editor opened; US4 scenario 11). **409** stale. **422** with nothing saved.

## 5. Professional photo

### 5.1 `POST /api/v1/coach/photos` — upload to staging (multipart)

**Capability**: `ManageDraftPhoto` (state `draft`) or `ManageProfilePhoto` (`active` or `paused` with eligibility).
**Body**: `multipart/form-data` with exactly one file field, `photo`. Other fields → 422.

**Processing** (research R9 and R10):

1. **Validate and sanitize before anything is stored**: the R9 pipeline (size, actual format, structural validation,
   embedded-content checks, dimensions, decoding, orientation, re-encoding, output re-validation and output size). Any
   failure: **422** with a §9 message; nothing is reserved or written.
2. **Reserve** (locked): re-check the capability from the freshly locked account and profile or draft rows (**403**,
   nothing written); retire any earlier `pending` upload of the account; insert a `pending` row.
3. **Write** the re-encoded file to the validated photo directory (exclusive create; no locks held).
4. **Finalize** (locked): re-check the capability (US5 scenario 10) and that the row is still `pending`; set it
   `staged`; mark the account's previous `staged` photo `discarded` (**one staged photo per account**).

- **201** `{ "data": { "photo": { "id": "01JF…", "width": 640, "height": 640 } } }`. The photo is **staged**: it is
  attached to nothing until a draft or profile save sends its `photo_id`. The saved attached photo is unchanged.
- **403** if the capability was lost before finalize: the new row is set `discarded` and its file is purged; the
  previous staged and attached photos are unchanged.
- **409** `This photo can't be used. Upload it again.` if a newer upload superseded this one before it finished.
- **413** for an oversized request body. **500** (generic) if the file cannot be written; the reservation is set
  `discarded`, and if that fails the `pending` row remains as the recovery record (R10).
- There is no staged-photo cap error: a new upload always supersedes the previous unused one (B-1).

### 5.2 `GET /api/v1/coach/photos/{id}` — owner-only retrieval

**Capability**: `ViewDraft` or `ViewProfile` (including Deactivated, Suspended and ineligible Coaches; FR-057), for
the user's own `staged` or `attached` photos.

- **Lookup**: an owner-scoped query on `user_id` and `public_id` with state `staged` or `attached`. There is no route
  pattern constraint and no model binding (M-5).
- **200**: the image bytes. Headers:
  - `Content-Type: image/jpeg|image/png|image/webp`;
  - `X-Content-Type-Options: nosniff`;
  - `Content-Disposition: inline; filename="photo.jpg"`;
  - `Content-Security-Policy: default-src 'none'; sandbox`;
  - `Cross-Origin-Resource-Policy: same-site`;
  - `Cache-Control: no-store, private` and `Pragma: no-cache`.
- **404** `Photo not found.` for a malformed or unknown ID, another user's photo, a `pending` or `discarded` photo, or
  a missing file. Existence is never revealed. A missing file is logged with the public ID only.
- No public, signed or permanent URL exists (FR-057).

### 5.3 `POST /api/v1/coach/photos/{id}/discard` — cancel a staged upload

**Capability**: the same as §5.1. **Request**: `{}`.

- Locked: require the user's own `staged` photo; set it `discarded`. The file is deleted after commit.
- **200** `{ "message": "Photo removed." }`. **404** `Photo not found.` for an unknown, foreign, `pending` or
  `discarded` photo. **409** `This photo can't be used. Upload it again.` if the photo is `attached` (use a draft or
  profile save with `photo_id: null` instead).
- The frontend ignores a 404 or 409 here: the staged photo was already superseded or retired.

## 6. `GET /api/v1/coach/dashboard`

**Capability**: `ViewDashboard` (`active` or `paused` with eligibility only; the final capability matrix decision).
`deactivated`, `suspended` and `ineligible` give **403**; `none` and `draft` give **404** `No Coach profile found.`
**200**:

```json
{
  "data": {
    "lifecycle_status": "active",
    "status_revision": 3,
    "summary": {
      "account_name": { "first_name": "María José", "last_name": "Dela Cruz" },
      "headline": "Laravel and web development coach",
      "skills": ["Laravel", "Web design"],
      "photo": null
    },
    "completeness": {
      "percent": 70,
      "components": [
        { "key": "headline", "weight": 15, "complete": true },
        { "key": "introduction", "weight": 20, "complete": true },
        { "key": "languages", "weight": 10, "complete": true },
        { "key": "learning_areas", "weight": 10, "complete": true },
        { "key": "skills", "weight": 15, "complete": true },
        { "key": "photo", "weight": 10, "complete": false },
        { "key": "experience", "weight": 10, "complete": false },
        { "key": "education", "weight": 3, "complete": false },
        { "key": "certifications", "weight": 2, "complete": false },
        { "key": "portfolio_links", "weight": 5, "complete": false }
      ],
      "suggestions": ["photo", "experience", "portfolio_links", "education", "certifications"]
    },
    "checklist": [
      { "key": "profile_setup", "state": "complete" },
      { "key": "identity_verification", "state": "coming_soon" },
      { "key": "first_service", "state": "coming_soon" },
      { "key": "availability", "state": "coming_soon" }
    ],
    "verification": [
      { "type": "identity", "status": "not_verified", "available": false },
      { "type": "credential", "status": "not_verified", "available": false },
      { "type": "mobile", "status": "not_verified", "available": false },
      { "type": "financial", "status": "not_verified", "available": false }
    ]
  }
}
```

- **No metric values are returned.** Active Services, Upcoming Sessions, Booking Requests and Total Earnings are fixed
  Coming soon content in the frontend (OD-4c, FR-077).
- `complete` and `percent` are calculated from saved data only (FR-066). Checklist items 2 to 4 can never be
  `complete` (FR-069).

## 7. Lifecycle actions (corrected per M-1)

| Route | Capability | Body | From → to | Event |
|---|---|---|---|---|
| `POST /api/v1/coach/participation/pause` | `Pause` *(R)* | `{ "status_revision": 3 }` | active → paused | `paused` |
| `POST /api/v1/coach/participation/resume` | `Resume` *(E)* | `{ "status_revision": 3 }` | paused → active | `resumed` |
| `POST /api/v1/coach/participation/reactivate` | `Reactivate` *(E)* | `{ "status_revision": 3 }` | deactivated → active (same profile) | `reactivated` |
| `POST /api/v1/coach/participation/deactivate` | `Deactivate` *(R)* | `{}` | active or paused → deactivated | `deactivated` |

- **Locked transaction**: lock the account row (re-checking its status from the locked row) and the profile row. Then,
  in order:
  1. a restriction gives **403**;
  2. for Pause, Resume and Reactivate: if `status_revision` differs from the committed value, **409 stale**;
  3. for Resume and Reactivate: if eligibility is missing, **403**;
  4. a transition not permitted from the **committed** participation status (including a repeat) gives **409**
     `This change can't be made from your current status.`;
  5. otherwise update `participation_status`, increment `status_revision`, and write the event (actor `owner`) in the
     same transaction.
- **Deactivate** carries no token. It is evaluated against the committed participation status, as US7 scenario 9
  requires (a Deactivate prepared while Active must still commit after a concurrent Pause). A stale Deactivate that
  the committed status permits is accepted; this is the documented residual in research R5.
- A missing or malformed `status_revision` on Pause, Resume or Reactivate gives **422** ("Reload the page and try
  again.").
- **200**:

  ```json
  { "message": "Coach participation paused.", "data": { "…§1 shape…": "" } }
  ```

  The messages are: `Coach participation paused.`, `Coach participation resumed.`, `Coach profile deactivated.` and
  `Coach profile reactivated.` The returned §1 shape carries the new `status_revision`.
- No reason is requested (I-2). Confirmation happens in the UI before the request (FR-080).

## 8. Supported catalogs

### 8.1 Languages (FR-019; BCP 47)

`fil` Filipino · `ceb` Cebuano · `hil` Hiligaynon · `ilo` Ilocano · `war` Waray · `pam` Kapampangan · `bik` Bikol ·
`pag` Pangasinan · `en` English · `cmn` Mandarin Chinese · `ja` Japanese · `ko` Korean · `es` Spanish · `fr` French ·
`de` German · `ar` Arabic.

### 8.2 Learning areas (FR-017)

`academics` Academics · `technology` Technology · `languages` Languages · `creative_skills` Creative Skills ·
`career_business` Career & Business · `gaming_hobbies` Gaming & Hobbies.

Suggested skills are frontend content only. The API has no notion of a suggested skill, and every skill passes the
same rules (BL-2).

## 9. Validation messages (shown verbatim by the frontend)

| Field | Case | Message |
|---|---|---|
| `fields.headline` | Missing (strict) | Enter a professional headline. |
| | Length | Use 5 to 80 characters for your headline. *(draft rule: "Keep your headline to 80 characters or fewer.")* |
| | Characters | Remove unsupported characters from your headline. |
| `fields.introduction` | Missing (strict) | Write a professional introduction. |
| | Length | Use 40 to 600 characters for your introduction. *(draft: "…600 characters or fewer.")* |
| | Characters | Remove unsupported characters from your introduction. |
| `fields.languages` | None (strict) | Choose at least one language. |
| | Not in catalog | Choose languages from the list. |
| | Repeated | Each language can be chosen once. |
| `fields.learning_areas` | None / not in catalog / repeated | Choose at least one learning area. / Choose learning areas from the list. / Each learning area can be chosen once. |
| `fields.skills` | None (strict) | Add at least one skill. |
| | More than 12 | Add up to 12 skills. |
| `fields.skills.N` | Length | Use 2 to 50 characters for each skill. |
| | Duplicate (case-insensitive) | Each skill can be added once. |
| | Characters | Remove unsupported characters from this skill. |
| `fields.experience` | Too long | Keep your experience to 1,000 characters or fewer. |
| `fields.education` / `fields.certifications` | Too long | Keep your education to 500 characters or fewer. / Keep your certifications to 500 characters or fewer. |
| `fields.portfolio_links` | More than 3 | Add up to 3 links. |
| `fields.portfolio_links.N` | Not http or https, or invalid | Enter a full link starting with http:// or https://. |
| | Too long | Keep each link to 2,048 characters or fewer. |
| | Embedded credentials (TD-11) | Remove the username or password from this link. |
| | Duplicate after normalization | Each link can be added once. |
| `photo` (upload) | Missing or not a file | Choose an image to upload. |
| | Wrong or disguised type (including SVG, GIF, AVIF, HEIC, renamed files) and unsupported JPEG variants | Choose a JPEG, PNG or WebP image. |
| | Over 2,097,152 bytes | Choose an image of 2 MB or less. |
| | Under 128 × 128 | Choose an image at least 128 × 128 pixels. |
| | Over 4,096 on a side | Choose an image no larger than 4,096 pixels on each side. |
| | Animated (APNG, animated WebP) | Animated images aren't supported. Choose a still image. |
| | Prohibited structure or content: data after the image end, multi-picture JPEG, unknown chunks or markers, embedded markup, script or archive content | This image contains content that isn't allowed. Choose a standard still image. |
| | Undecodable, truncated, corrupt or failing integrity checks | We couldn't read this image. Choose another file. |
| | Re-encoded output over 2,097,152 bytes | We couldn't prepare this image within the 2 MB limit. Choose a smaller image. |
| `draft_id`, `revision`, `status_revision`, `step` | Missing or malformed | Reload the page and try again. |
| Any other key | Unknown or protected | This field can't be changed here. |

## 10. Route inventory (to extend `RouteInventoryTest`)

```text
GET   api/v1/coach
GET   api/v1/coach/onboarding-draft
POST  api/v1/coach/onboarding-draft
PATCH api/v1/coach/onboarding-draft
POST  api/v1/coach/onboarding-draft/discard
POST  api/v1/coach/onboarding-draft/activate
GET   api/v1/coach/profile
PATCH api/v1/coach/profile
POST  api/v1/coach/photos
GET   api/v1/coach/photos/{photo}
POST  api/v1/coach/photos/{photo}/discard
GET   api/v1/coach/dashboard
POST  api/v1/coach/participation/pause
POST  api/v1/coach/participation/resume
POST  api/v1/coach/participation/deactivate
POST  api/v1/coach/participation/reactivate
```

That is 16 routes. **No** restriction, lift, audit, verification, administrative or eligibility-override route exists
(FR-106, TR-028).

**Storage routes (TD-9, D-TECH.5)**: `local.serve` is set to `false`, and the `coach_photos` disk has no `serve`
option and no `url`. A new assertion covers the **full** route list (not only `api/` and `sanctum/`): no route URI
starts with `storage/`. The existing Feature 001 API, Sanctum and authentication route assertions are unchanged.
