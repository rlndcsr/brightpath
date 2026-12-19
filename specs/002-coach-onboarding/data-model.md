# Data Model: Coach Onboarding and Management (Feature 002)

**Spec**: [spec.md](spec.md) | **Plan**: [plan.md](plan.md) | **Research**: [research.md](research.md) R2 to R13

**Status**: approved physical schema design (D-TECH.1, 2026-12-11), with the corrections of the technical review
(M-14, M-15 and the photo corrections C-1, B-1, M-4). The constitution lists database schemas as a deferred decision;
this approval decides it for Feature 002. No migration has been written or run.

## 1. Conventions (Feature 001, retained)

- `BIGINT UNSIGNED` auto-increment primary keys. Foreign keys are declared with `foreignId()->constrained()`.
- Status values are `VARCHAR` backed by PHP enums that fail closed on unknown values. There are no database `ENUM` or
  `CHECK` constraints, which keeps SQLite and MySQL behaviour aligned (§9 lists what the application enforces
  instead).
  - **Fail closed, sanitized** (owner decision, 2026-12-11): an unknown stored value reads as `null` and is never
    treated as any real state. `CoachAccess` refuses to resolve a state from it, so the request ends in the generic
    500 body (`Something went wrong. Please try again.`): no capability is granted, nothing is written, and neither
    the stored value nor the cause appears in the response. A restriction still takes precedence, so a restricted
    profile with an unknown underlying status is `suspended`. Writing an unknown value is refused.
- The database default collation is `utf8mb4_unicode_ci`. Columns that need exact comparison use `utf8mb4_bin` on
  MySQL (Feature 001 research R31).
- Framework timestamps are nullable `TIMESTAMP`s. There are no soft deletes.
- Models declare `#[Fillable]` and `#[Hidden]`. Ownership columns, statuses, the activation basis and the revision
  counters are **never** fillable.
- Opaque public identifiers are ULIDs (`CHAR(26)`), used where a client must refer to a specific row (a draft
  generation or a photo). Internal numeric IDs are never serialized.
- Coach code changes Coach rows only through Eloquent model saves inside the domain actions, never through
  query-builder updates or deletes, so model guards always run (§9).

## 2. Entity relationship diagram

```mermaid
erDiagram
    users ||--|| user_profiles : "existing, 1:1 (Feature 001)"
    users ||--o| coach_onboarding_drafts : "0..1 (user_id UNIQUE)"
    users ||--o| coach_profiles : "0..1 (user_id UNIQUE)"
    users ||--o{ coach_photos : "owns (user_id)"
    coach_onboarding_drafts |o--o| coach_photos : "photo_id UNIQUE, RESTRICT"
    coach_profiles |o--o| coach_photos : "photo_id UNIQUE, RESTRICT"
    coach_profiles ||--|{ coach_profile_languages : "1..16"
    coach_profiles ||--|{ coach_profile_learning_areas : "1..6"
    coach_profiles ||--|{ coach_profile_skills : "1..12"
    coach_profiles ||--|{ coach_status_events : "append-only"

    users {
        bigint id PK "existing, unchanged"
        string status "active or suspended"
    }
    coach_onboarding_drafts {
        bigint id PK
        string public_id UK "ULID generation id"
        bigint user_id FK "UNIQUE"
        int current_step
        json data
        int schema_version
        bigint photo_id FK "UNIQUE, RESTRICT"
        int revision
    }
    coach_profiles {
        bigint id PK
        bigint user_id FK "UNIQUE"
        string headline
        string introduction
        string experience
        string education
        string certifications
        json portfolio_links
        bigint photo_id FK "UNIQUE, RESTRICT"
        string participation_status
        timestamp restricted_at
        string activation_basis "write-once (application)"
        timestamp activated_at
        int revision
        int status_revision
    }
    coach_photos {
        bigint id PK
        string public_id UK "ULID"
        bigint user_id FK
        string state "pending, staged, attached, discarded"
        string path UK
        string mime
        int width
        int height
        int size_bytes
    }
    coach_profile_languages {
        bigint id PK
        bigint coach_profile_id FK
        string language
        int position
    }
    coach_profile_learning_areas {
        bigint id PK
        bigint coach_profile_id FK
        string learning_area
        int position
    }
    coach_profile_skills {
        bigint id PK
        bigint coach_profile_id FK
        string name
        string name_key "utf8mb4_bin"
        int position
    }
    coach_status_events {
        bigint id PK
        bigint coach_profile_id FK
        string event
        string from_status
        string to_status
        string participation_status
        string actor_type
        string activation_basis
        string reason_category "confidential"
        timestamp created_at
    }
```

**Existing tables are not altered.** `users` and `user_profiles` keep their schema. The Coach's account name is read
from `user_profiles` at response time and never copied (FR-005).

## 3. Tables

### 3.1 `coach_photos`

**Purpose**: one row per upload reservation and sanitized professional photo. It covers the upload reservation,
staging, ownership, opaque retrieval and recoverable deletion (FR-053 to FR-063; research R9, R10). It is created
first, because drafts and profiles reference it.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | auto | Primary key (internal) |
| `public_id` | CHAR(26) | No | — | ULID; the only identifier exposed (`photo.id` in the API). Unique |
| `user_id` | BIGINT UNSIGNED | No | — | Owner. FK `users.id`, `cascadeOnDelete` |
| `state` | VARCHAR(16) | No | — | `pending`, `staged`, `attached` or `discarded` (enum `CoachPhotoState`; fail closed) |
| `path` | VARCHAR(64) | No | — | `{ULID}.{jpg|png|webp}` relative to the photo root; application-generated. Unique. Never serialized |
| `mime` | VARCHAR(16) | No | — | `image/jpeg`, `image/png` or `image/webp`, determined by the server |
| `width`, `height` | SMALLINT UNSIGNED | No | — | Dimensions of the re-encoded file (128 to 4,096) |
| `size_bytes` | INT UNSIGNED | No | — | Size of the re-encoded file (at most 2,097,152; research R9 step 9) |
| `state_changed_at` | TIMESTAMP | No | — | Set on every state change |
| `created_at`, `updated_at` | TIMESTAMP | Yes | — | Framework |

The validated, re-encoded image is complete before the `pending` row is inserted, so `mime`, `width`, `height` and
`size_bytes` are known and non-null from the start.

**Indexes**:

- `UNIQUE(public_id)`;
- `UNIQUE(path)`;
- `INDEX(user_id, state)`, for supersession and owner lookups;
- `INDEX(state, state_changed_at)`, for the prune command.

**State machine** (research R10):

```mermaid
stateDiagram-v2
    [*] --> pending : reserve (account lock, capability re-check)
    pending --> staged : finalize (account lock, capability re-check, still pending)
    pending --> discarded : write or finalize failure, superseded by a newer upload, or prune retirement
    staged --> attached : draft or profile save (account lock, photo lock)
    staged --> discarded : superseded by a newer upload, cancelled, or retired by a successful save, activation or draft discard
    attached --> discarded : replaced, removed, or draft discarded
    discarded --> [*] : purge (file deleted or confirmed absent, then row deleted)
```

**Rules**:

- At most one `staged` photo per account (application-enforced under the account lock, §9). The saved attached photo
  is not counted.
- `discarded` is terminal: a discarded photo can never be attached again.
- The row is the recoverable pending-deletion marker. It is deleted only after the file is deleted or confirmed absent
  (research R10, "Recoverable deletion").
- The `RESTRICT` foreign keys below stop a referenced row from being deleted at the database level.

**Deletion behaviour**: the owner FK cascades on account deletion, in line with the Feature 001 conventions. Any files
left behind become orphans for the prune command. See §6 for the account-deletion ordering note.

### 3.2 `coach_onboarding_drafts`

**Purpose**: the single private, resumable onboarding draft of an account without a Coach profile (FR-026 to FR-037;
research R3).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | auto | Primary key |
| `public_id` | CHAR(26) | No | — | ULID **generation identifier** (`draft_id` in the API), new for every draft. Unique |
| `user_id` | BIGINT UNSIGNED | No | — | FK `users.id`, `cascadeOnDelete`. **Unique**: one draft per account |
| `current_step` | TINYINT UNSIGNED | No | 1 | Saved step, 1 to 4 (application-validated) |
| `data` | JSON | No | — | Draft content (§4). Validated on every write |
| `schema_version` | SMALLINT UNSIGNED | No | 1 | Version of the `data` shape |
| `photo_id` | BIGINT UNSIGNED | Yes | NULL | FK `coach_photos.id`, **`restrictOnDelete`**. **Unique**. The draft's photo is in state `attached` |
| `revision` | INT UNSIGNED | No | 1 | Incremented on every committed save |
| `created_at`, `updated_at` | TIMESTAMP | Yes | — | Framework |

**Rules**:

- A draft cannot be created or saved while a Coach profile exists for the account. This is checked under the account
  lock; the database cannot express it across tables (§9).
- A draft is deleted by discard or consumed by activation.
- No expiry exists (FR-037, UD-7).

### 3.3 `coach_profiles`

**Purpose**: the single persistent professional profile (FR-002, FR-038 to FR-052, FR-079 to FR-092).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | auto | Primary key (internal) |
| `user_id` | BIGINT UNSIGNED | No | — | FK `users.id`, `cascadeOnDelete`. **Unique**: the final guard against duplicate activation |
| `headline` | VARCHAR(80) | No | — | 5 to 80 code points |
| `introduction` | VARCHAR(600) | No | — | 40 to 600 code points |
| `experience` | VARCHAR(1000) | Yes | NULL | At most 1,000 |
| `education` | VARCHAR(500) | Yes | NULL | At most 500 |
| `certifications` | VARCHAR(500) | Yes | NULL | At most 500 |
| `portfolio_links` | JSON | Yes | NULL | Ordered array of 0 to 3 strings (`null` and `[]` both mean none) |
| `photo_id` | BIGINT UNSIGNED | Yes | NULL | FK `coach_photos.id`, **`restrictOnDelete`**. **Unique** |
| `participation_status` | VARCHAR(16) | No | — | `active`, `paused` or `deactivated` (enum `ParticipationStatus`; fail closed to "no capability") |
| `restricted_at` | TIMESTAMP | Yes | NULL | Administrative restriction overlay. Set means the lifecycle status is Suspended |
| `activation_basis` | VARCHAR(16) | No | — | `development` or `production` (enum `ActivationBasis`). Written once at insert; immutability is application-enforced (research R8, §9) |
| `activated_at` | TIMESTAMP | No | — | Activation time |
| `revision` | INT UNSIGNED | No | 1 | Content and photo concurrency token |
| `status_revision` | INT UNSIGNED | No | 1 | Lifecycle concurrency token, required for Pause, Resume and Reactivate (research R5) |
| `created_at`, `updated_at` | TIMESTAMP | Yes | — | Framework |

**Size check (MySQL)**: the maximum row size is about 10.7 KB of VARCHAR data (utf8mb4, 4 bytes per character), well
within InnoDB's 65,535-byte row limit. `VARCHAR` lengths give strict-mode backstop enforcement; SQLite ignores them,
so the application tests every boundary.

**Rules**:

- `participation_status` changes only through activation and voluntary transitions, and never because eligibility
  changed (FR-102).
- `restricted_at` changes only through `CoachRestrictionService` (fixtures and tests in Feature 002).
- No voluntary action reads or writes `restricted_at` except to check it.
- `activation_basis` is neither fillable nor updatable through any application code path. The database itself does
  not prevent a direct `UPDATE` (§9).

### 3.4 `coach_profile_languages`

**Purpose**: the Coach's languages, validated against the 16-entry catalog (FR-019).

| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | Primary key |
| `coach_profile_id` | BIGINT UNSIGNED | No | FK `coach_profiles.id`, `cascadeOnDelete` |
| `language` | VARCHAR(8) | No | BCP 47 code from enum `CoachLanguage` (research R11) |
| `position` | TINYINT UNSIGNED | No | The user's order, 0-based |

**Indexes**: `UNIQUE(coach_profile_id, language)`. No timestamps: the set is replaced as a whole on each profile save.

### 3.5 `coach_profile_learning_areas`

The same shape as languages, with `learning_area` VARCHAR(32) from enum `LearningArea` (FR-017) and
`UNIQUE(coach_profile_id, learning_area)`. The index is named explicitly `coach_profile_learning_areas_profile_area_unique`,
because the generated name (66 characters) exceeds MySQL's 64-character identifier limit; the constraint is unchanged.

### 3.6 `coach_profile_skills`

**Purpose**: 1 to 12 skills per profile, unique case-insensitively (FR-018).

| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | Primary key |
| `coach_profile_id` | BIGINT UNSIGNED | No | FK `coach_profiles.id`, `cascadeOnDelete` |
| `name` | VARCHAR(50) | No | The normalized display name, 2 to 50 code points |
| `name_key` | VARCHAR(150) | No | `utf8mb4_bin` on MySQL. NFC plus full case folding of `name`. Folding can lengthen text, hence 150 |
| `position` | TINYINT UNSIGNED | No | The user's order |

**Indexes**: `UNIQUE(coach_profile_id, name_key)` (index length 4 × 150 + 8 bytes, within InnoDB's 3,072-byte limit).
The 1 to 12 count is enforced by the application under the account lock (§9).

### 3.7 `coach_status_events`

**Purpose**: the private lifecycle record (FR-085, FR-090; research R18). Append-only behaviour is
application-enforced (§9).

| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | Primary key |
| `coach_profile_id` | BIGINT UNSIGNED | No | FK `coach_profiles.id`, `cascadeOnDelete` (see §6) |
| `event` | VARCHAR(32) | No | `activated`, `paused`, `resumed`, `deactivated`, `reactivated`, `restricted`, `restriction_lifted` (enum `CoachStatusEvent`) |
| `from_status` | VARCHAR(16) | Yes | Lifecycle status before the event (`active`, `paused`, `deactivated`, `suspended`); null for `activated` |
| `to_status` | VARCHAR(16) | No | Lifecycle status after the event |
| `participation_status` | VARCHAR(16) | No | Underlying participation status after the event |
| `actor_type` | VARCHAR(16) | No | `owner`, `administrator` or `system` (enum `CoachActorType`) |
| `activation_basis` | VARCHAR(16) | Yes | Set only for `activated` |
| `reason_category` | VARCHAR(32) | Yes | Set only for `restricted` and `restriction_lifted`: `safety`, `security`, `fraud`, `eligibility` or `policy`. **Confidential**: never serialized |
| `created_at` | TIMESTAMP | No | When the event happened. No `updated_at` |

**Indexes**: `INDEX(coach_profile_id, id)`.

**Rules**:

- Each event is written in the same transaction as the change it records.
- The model throws on `update` and `delete`, and no Coach code uses query-builder updates or deletes on this table.
- No endpoint reads the table, and no user-facing operation can change or delete a row (FR-085).
- Eligibility changes are not events.
- No IP address, user agent, free-text reason or administrator identity is stored. The spec requires only the actor
  category, and storing more would add personal data.

## 4. Draft `data` document (schema version 1)

```json
{
  "headline": "string|null",
  "introduction": "string|null",
  "languages": ["fil", "en"],
  "learning_areas": ["technology"],
  "skills": ["Laravel", "Web design"],
  "experience": "string|null",
  "education": "string|null",
  "certifications": "string|null",
  "portfolio_links": ["https://example.com/work"]
}
```

| Key | Draft rule (every save, FR-028) | Strict rule (Continue for its step; activation, FR-038) |
|---|---|---|
| `headline` | string or null; NAME_PATTERN; ≤ 80 | required; 5 to 80 |
| `introduction` | string or null; BIO_PATTERN; ≤ 600 | required; 40 to 600 |
| `languages` | array ≤ 16 of distinct catalog codes | ≥ 1 |
| `learning_areas` | array ≤ 6 of distinct catalog codes | ≥ 1 |
| `skills` | array ≤ 12; each 2 to 50 after normalization; NAME_PATTERN; case-insensitively distinct | ≥ 1 |
| `experience` | string or null; BIO_PATTERN; ≤ 1,000 | optional |
| `education`, `certifications` | string or null; BIO_PATTERN; ≤ 500 | optional |
| `portfolio_links` | array ≤ 3; each a valid http or https URL ≤ 2,048, no credentials; distinct after normalization | optional |

Unknown keys are rejected. Steps: 1 Profile (headline, introduction, languages, photo); 2 Expertise (learning areas,
skills); 3 Experience (experience, education, certifications, links); 4 Review.

**Resume step** (draft-validity edge case): `resume_step = min(current_step, first step whose strict rules fail)`,
calculated on read.

## 5. Enums and value sets (code, not tables)

| Enum | Values | Notes |
|---|---|---|
| `ParticipationStatus` | `active`, `paused`, `deactivated` | Persisted |
| `CoachLifecycleStatus` | `active`, `paused`, `deactivated`, `suspended` | Derived: `suspended` while `restricted_at` is set, otherwise the participation status |
| `CoachState` | `none`, `draft`, `active`, `paused`, `deactivated`, `suspended`, `ineligible` | Derived effective state (research R6) |
| `CoachCapability` | the FR-079 rows (§7) | |
| `ActivationBasis` | `development`, `production` | `production` is unreachable in Feature 002 |
| `CoachPhotoState` | `pending`, `staged`, `attached`, `discarded` | §3.1 |
| `CoachStatusEvent` | §3.7 | |
| `CoachActorType` | `owner`, `administrator`, `system` | |
| `RestrictionReasonCategory` | `safety`, `security`, `fraud`, `eligibility`, `policy` | Internal only |
| `CoachLanguage` | 16 BCP 47 codes (research R11) | Extensible |
| `LearningArea` | 6 codes (research R11) | |
| `VerificationType` | `identity`, `credential`, `mobile`, `financial` | Status derived, always `not_verified` (research R12) |

## 6. Lifecycle state model

```mermaid
stateDiagram-v2
    [*] --> None
    None --> Draft : create draft
    Draft --> None : discard
    Draft --> Active : activate (eligible, valid)
    Active --> Paused : pause (status_revision)
    Paused --> Active : resume (eligible, status_revision)
    Active --> Deactivated : deactivate (committed status)
    Paused --> Deactivated : deactivate (committed status)
    Deactivated --> Active : reactivate (eligible, status_revision)
    state "Suspended overlay" as S
    Active --> S : restrict (fixture)
    Paused --> S : restrict (fixture)
    Deactivated --> S : restrict (fixture)
    S --> Active : lift (underlying active)
    S --> Paused : lift (underlying paused)
    S --> Deactivated : lift (underlying deactivated)
```

- The restriction is an overlay: `participation_status` is preserved underneath and restored on lift.
- Lifting never reactivates (FR-107).
- Eligibility is not a state: Active or Paused without eligibility is the derived `ineligible` capability state, and
  the persisted status is unchanged (FR-102, FR-103).
- Every transition, restriction and lift increments `status_revision` and writes exactly one event in the same
  transaction. Deactivate needs no token; a stale Deactivate that the committed status permits is accepted by design
  (research R5).

**Deletion and retention notes**:

- No Feature 002 operation deletes a profile or its events.
- The `cascadeOnDelete` foreign keys follow Feature 001's convention and do not pre-empt a future lawful
  account-deletion decision. How long Coach information and records are kept after account deletion is unresolved
  (UD-7).
- A future account-deletion feature must remove drafts and profiles before photos. Otherwise the `RESTRICT` photo
  references can block a raw cascade, because InnoDB's cascade order is not guaranteed. It must also purge photo files
  through the R10 purge, so that no file outlives its row. This is a technical ordering requirement, not a retention
  restriction.

## 7. Capability matrix mapped to backend checks

`CoachAccess::stateFor()` resolves the state in order of precedence. Inside transactions it uses the freshly locked
rows (research R4, M-2):

1. the account is not active → `account.active` returns 403 and ends the session (Feature 001); inside transactions,
   the locked row's status is re-checked (403);
2. `restricted_at` is set → `suspended`;
3. no profile → `draft` if a draft exists, otherwise `none`;
4. `participation_status = deactivated` → `deactivated`;
5. Active or Paused without current eligibility → `ineligible`;
6. otherwise `active` or `paused`.

| Capability (FR-079) | none | draft | active | paused | deactivated | suspended | ineligible | Enforced at |
|---|---|---|---|---|---|---|---|---|
| Learner workspace | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | Feature 001 (no Coach check) |
| `StartOnboarding` | ✓ | — (409) | — (409) | — (409) | — (409) | — (409) | — (409) | `POST /onboarding-draft` |
| `ViewDraft`, `SaveDraft`, `ManageDraftPhoto`, `DiscardDraft` | — (404) | ✓ | — (409) | — (409) | — (409) | — (409) | — (409) | draft routes; photo upload |
| `Activate` *(E)* | — (404) | ✓ if eligible | — (409) | — (409) | — (409) | — (409) | — (409) | activate |
| `ViewDashboard`, `ViewCompleteness`, `ViewChecklist`, `ViewVerification` *(E)* | — (404) | — (404) | ✓ | ✓ | — | — | — | `GET /dashboard` |
| `ViewProfile`, `ViewPhoto` | — (404) | draft photo only | ✓ | ✓ | ✓ | ✓ | ✓ | `GET /profile`, `GET /photos/{id}` |
| View lifecycle status and explanation | — (entry only) | — (entry only) | ✓ | ✓ | ✓ | generic only | ✓ | `GET /coach` |
| `EditProfile`, `ManageProfilePhoto` *(E)* | — | — | ✓ | ✓ | — | — | — | `PATCH /profile`; photo upload |
| `Pause` *(R)* | — | — | ✓ | — (409) | — (409) | — | ✓ if active, otherwise — (409) | lifecycle (requires `status_revision`) |
| `Deactivate` *(R)* | — | — | ✓ | ✓ | — (409) | — | ✓ | lifecycle (committed status) |
| `Resume` *(E)* | — | — | — (409) | ✓ | — (409) | — | — | lifecycle (requires `status_revision`) |
| `Reactivate` *(E)* | — | — | — (409) | — (409) | ✓ if eligible | — | — | lifecycle (requires `status_revision`) |

*(E)* means eligibility-dependent and *(R)* participation-reducing. "—" is denied: 403, unless the cell shows another
code. A 409 or 404 in a cell is a denial that reveals nothing confidential (for example "You already have a Coach
profile.").

Lifecycle rows follow the check order of contracts §7 (owner decision, 2026-12-11): no profile or a restriction gives
403; a stale `status_revision` gives 409; missing eligibility for Resume or Reactivate gives 403 (so the `ineligible`
column and an ineligible `deactivated` Coach show 403); a transition not permitted from the committed participation
status, **including a repeat** (Pause while paused, Deactivate while deactivated), gives 409 `This change can't be made
from your current status.`

**Entry information versus lifecycle status (M-14)**: `GET /coach` answers in every state, because it is the
workspace-entry endpoint (FR-073). For `none` and `draft` it returns only the entry, capabilities and activation
availability, with `lifecycle_status: null`; a lifecycle status exists only once a profile exists, matching FR-079's
"No" for those columns.

The future discovery and booking rows have no Feature 002 endpoint; `CoachAccess` exposes
`eligibleForFutureDiscovery()`, which is false for every state in Feature 002 (FR-083). Each cell is pinned by a
TR-027 test (direct requests), added in the increment that introduces its endpoint (plan, "Increment sequencing").

## 8. Migration plan (not executed)

Five additive migrations, in dependency order:

| # | Migration | Creates | Depends on |
|---|---|---|---|
| 1 | `create_coach_photos_table` | `coach_photos` | `users` |
| 2 | `create_coach_profiles_table` | `coach_profiles` | `users`, `coach_photos` |
| 3 | `create_coach_profile_attribute_tables` | `coach_profile_languages`, `coach_profile_learning_areas`, `coach_profile_skills` (with the `utf8mb4_bin` `name_key`, MySQL-only statement guarded by driver, as Feature 001 R31) | `coach_profiles` |
| 4 | `create_coach_onboarding_drafts_table` | `coach_onboarding_drafts` | `users`, `coach_photos` |
| 5 | `create_coach_status_events_table` | `coach_status_events` | `coach_profiles` |

**Compatibility**:

- Only new tables are created. No existing column, index or row in `users`, `user_profiles` or `sessions` changes,
  and existing accounts need no backfill: an account without Coach rows is in the `none` state.
- All indexes are created with their tables, on empty tables.

**Rollback**:

- Each `down()` drops only its own tables, in reverse order. Rolling back 5 to 1 restores the Feature 001 schema
  exactly.
- On a database that already holds Coach data, rollback destroys that data. It is therefore a destructive command
  that needs developer approval (CLAUDE.md §7), and it is never run against `brightpath_dev` without approval. Photo
  files are not removed by rollback; they would become orphans for the prune command.

**MySQL verification (TR-013), required before Increment 1 acceptance**:

- `migrate --pretend` review;
- migration applied to the isolated MySQL test database seeded with fictional Feature 001 accounts, which stay
  unchanged;
- the `utf8mb4_bin` collation on `name_key`;
- strict-mode `VARCHAR` enforcement;
- the `RESTRICT` foreign keys;
- JSON round-trip;
- `down()` returning to the exact Feature 001 schema.

Applying the migrations to `brightpath_dev` is an implementation step that needs separate approval.

## 9. Database-enforced constraints and application-enforced invariants (M-15)

**Enforced by the database** (hold even against direct SQL):

| Constraint | Mechanism |
|---|---|
| One draft per account; one profile per account | `UNIQUE(user_id)` on each table |
| A photo is referenced at most once per table | `UNIQUE(photo_id)` on drafts and on profiles |
| A referenced photo row cannot be deleted | `RESTRICT` foreign keys from `photo_id` |
| Unique photo identifiers and file paths | `UNIQUE(public_id)`, `UNIQUE(path)` |
| Unique skills, languages and learning areas per profile | `UNIQUE(coach_profile_id, name_key)`, `UNIQUE(coach_profile_id, language)`, `UNIQUE(coach_profile_id, learning_area)` |
| Ownership references exist | Foreign keys to `users` and `coach_profiles` |
| Maximum text lengths (MySQL strict mode) | `VARCHAR(n)` |

**Enforced by the application** (the database does not prevent a direct SQL change; enforcement points are the only
Coach write paths):

| Invariant | Enforcement point | Lock and transaction | Planned test |
|---|---|---|---|
| A photo's owner equals the owning draft's or profile's account | Attach in `SaveOnboardingDraft` and `UpdateCoachProfile`: the photo is loaded by `public_id` **and** `user_id` of the locked account | Account lock, then the photo row lock, in the save transaction | Attaching another user's staged photo ID returns 409 and changes nothing |
| A photo is referenced by at most one record across both tables | Only `staged` photos can be attached, and attaching sets `attached`; activation moves the reference from draft to profile and deletes the draft in one transaction | Account lock; activation transaction | Attaching an `attached` photo returns 409; after activation, the photo is referenced only by the profile |
| `attached` exactly when referenced | Every reference change sets the old photo `discarded` and the new one `attached` in the same transaction | Account lock, photo row locks | A consistency check after every action test and in the MySQL concurrency harness |
| At most one `staged` photo per account | Upload finalize supersedes the previous `staged` photo; successful saves, activation and draft discard retire staged photos | Account lock (reserve and finalize; saves) | Two uploads leave one `staged` photo; a superseded ID returns 409 on attach |
| No unfinished draft beside a profile | Draft create and save refuse when a profile exists; activation deletes the draft in the same transaction that creates the profile | Account lock | Draft create or save after activation returns 409; the activation race in the MySQL harness |
| 1 to 12 skills; catalog values; distinct languages and areas | Form Requests and `CoachRules` (draft and strict rule sets), re-applied at activation | Validation before the transaction; strict re-validation of saved data inside activation | TR-005 boundary tests |
| Supported status and state values | Backed enums that fail closed (an unknown stored value grants no capability); see §1 | — | An unknown stored value yields no capability: a generic 500 with no stored value or cause in the body; a restriction still reads as `suspended` |
| `activation_basis` written once | Not fillable; model `updating` hook throws when it is dirty; no query-builder updates on Coach tables | Activation transaction | Every user-facing request leaves it unchanged; the code scan for query-builder updates (research R8) |
| `coach_status_events` append-only | The model throws on `update` and `delete`; no query-builder writes; no endpoint reads or writes it | Same transaction as the change it records | Update and delete attempts through the model throw; each committed transition has exactly one event |
| One event per committed transition and none for rejected ones | The event is written inside the transition's transaction | Account lock | TR-011 and the MySQL harness count events |

Model hooks protect only Eloquent model operations. They do not stop direct SQL, migrations or database
administration, and this plan does not claim they do. Future lawful account deletion (UD-7) can still remove these
rows, following the ordering in §6.
