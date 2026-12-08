# Data Model: Account Foundation — Frontend Phase

**Scope**: transient client-side form state only. Nothing is persisted, transmitted, or logged (FR-025). There is
no backend schema in this phase. Database schemas remain a deferred decision for the backend stage.

## SignUpValues

| Field | Type | Rules (UX-only, FR-009–FR-012) | Error copy |
|---|---|---|---|
| `firstName` | string | Required after trim. At most 100 characters (`maxLength`). | "Enter your first name." Over the limit: "Keep your first name to 100 characters or fewer." |
| `lastName` | string | Required after trim. At most 100 characters. | "Enter your last name." Over the limit: "Keep your last name to 100 characters or fewer." |
| `email` | string | Required after trim. At most 254 characters. Must match `^[^\s@]+@[^\s@]+\.[^\s@]+$` after trim. | Empty: "Enter your email address." Invalid: "Enter an email address like name@example.com." |
| `password` | string | Required (not trimmed). No length or strength rule. | "Create a password." |
| `confirmPassword` | string | Required. Must equal `password` exactly. | Empty: "Re-enter your password." Mismatch: "Passwords don't match. Enter the same password in both fields." |
| `acceptTerms` | boolean | Must be `true`. Demonstration only; never recorded (FR-004). | "Tick the box to agree to the Terms of Service and acknowledge the Privacy Notice." |

## SignInValues

| Field | Type | Rules | Error copy |
|---|---|---|---|
| `email` | string | Same as Sign Up. | Same as Sign Up. |
| `password` | string | Required. No other rule (FR-012). | "Enter your password." |
| `remember` | boolean | No validation and no effect (FR-022). | — |

## Form UI state (per form, owned by `useAuthForm`)

| State | Meaning |
|---|---|
| `values` | The current field values. |
| `touched` | The set of fields the user has left after interacting with them. |
| `submitted` | Whether a submit has been attempted. Once true, all errors are visible. |
| `errors` | Derived as `validate(values)`. Visible for a field if it is `touched` or `submitted`. |
| `notice` | `null`, or `{ source: "google" \| "form", message }`. At most one notice at a time. |

### Transitions

1. **Edit field**: `values` updates. If that field's error is visible, it is recomputed live (FR-013).
2. **Blur field after an edit**: the field is added to `touched`.
3. **Submit with errors**: `submitted` becomes true, `notice` becomes `null`, and focus moves to the first invalid
   field in DOM order.
4. **Submit with no errors**: `notice` becomes the form notice. `values` are kept, with no reset and no redirect.
5. **Google pressed**: `notice` becomes the Google notice.
6. **Leave or reload the page**: all state is discarded. Password visibility is reset on a `pageshow` restore.

---

# Increment 2 Data Model — Functional Authentication

**Scope**: persisted account data (MySQL in development, SQLite in-memory in tests), the API input payloads, and
frontend authentication state. This section is the canonical source for field constraints (`Entity.field`) cited by
`tasks.md`. Database schemas were a deferred decision, now approved for these tables by D-AUTH.2.

## User (table `users`, existing; altered by a new migration)

| Field | Type / storage | Constraints | Source |
|---|---|---|---|
| `User.id` | `BIGINT UNSIGNED` auto-increment, primary key | Never user-assignable | existing |
| `User.email` | `VARCHAR(255)`, unique index (existing `users_email_unique`). **Collation changed to `utf8mb4_bin` on MySQL** (R31). | Required. Stored trimmed and lowercase (FR-048) by the model mutator and the Form Requests. Valid format. Max 255 characters. Unique by exact normalized value (FR-081). Dots and `+suffix` preserved. | existing column; D-AUTH.2/3 |
| `User.email_verified_at` | `TIMESTAMP NULL` | `NULL` at registration. Never user-assignable. Not set by any Increment 2 flow. | existing |
| `User.password` | `VARCHAR(255)` | Argon2id hash only (`$argon2id$…`), never plaintext. Never returned. Never user-assignable except through the registration `password` input. | existing; FR-050 |
| `User.status` | `VARCHAR(32) NOT NULL DEFAULT 'active'` | One of `App\Enums\AccountStatus`: `active`, `suspended` (OD-2, approved). Only `active` grants access. Any unknown value fails closed (treated as not active). Not fillable. | **new**; FR-043 |
| `User.remember_token` | `VARCHAR(100) NULL` | Framework-managed remembered-sign-in credential. Cycled on Sign Out, on expiry, and on restriction. Hidden. | existing |
| `User.remember_expires_at` | `TIMESTAMP NULL` | Set to issuance + 30 days when a new remember token is issued. Never extended by a later remembered Sign In. Cleared on Sign Out and restriction. A null or past value means no remembered sign-in can restore authentication (`RememberAwareUserProvider`). Backend-only: hidden and never in any response. | **new, OD-1 approved** |
| `User.created_at`, `User.updated_at` | `TIMESTAMP NULL` | Framework-managed | existing |
| ~~`User.name`~~ | ~~`VARCHAR(255)`~~ | **Removed**. 0 rows existed (2026-12-07). Re-verify before migrating. | FR-042 |

**Relationships**: `User` has one `UserProfile` (`profile`).

**Mass assignment**: fillable = `email` and `password` only. Hidden = `password`, `remember_token`, and
`remember_expires_at`.

## UserProfile (table `user_profiles`, new)

| Field | Type / storage | Constraints |
|---|---|---|
| `UserProfile.id` | `BIGINT UNSIGNED` primary key | Never user-assignable |
| `UserProfile.user_id` | `BIGINT UNSIGNED`, FK → `users.id`, **UNIQUE**, `ON DELETE CASCADE` | Exactly one profile per user. Set only through the relationship. |
| `UserProfile.first_name` | `VARCHAR(100) NOT NULL` | 1–100 characters after trimming. Unicode letters, marks, spaces, and name punctuation are allowed. Control and bidirectional-override characters are rejected (FR-047). |
| `UserProfile.last_name` | `VARCHAR(100) NOT NULL` | Same as `UserProfile.first_name` |
| `UserProfile.created_at`, `UserProfile.updated_at` | `TIMESTAMP NULL` | Framework-managed |

**Mass assignment**: fillable = `first_name` and `last_name` only.

## Retained, unchanged

- `sessions`: database session store, reused (`user_id`, `ip_address`, `user_agent`, `payload`, `last_activity`).
- `password_reset_tokens`: retained for future use. Not read or written in Increment 2.
- `personal_access_tokens`: Sanctum's standard table, created by its published migration. It stays empty. No
  issuance exists.

## RegisterInput (request body of `POST /api/v1/auth/register`)

| Field | Constraints (authoritative, backend) |
|---|---|
| `RegisterInput.first_name` | Required string. Trimmed. 1–100 characters. Rejects `\p{Cc}` and U+202A–U+202E, U+2066–U+2069. Stored as `UserProfile.first_name`. |
| `RegisterInput.last_name` | Same rules. Stored as `UserProfile.last_name`. |
| `RegisterInput.email` | Required string. Trimmed and lowercased first. `email:rfc`. Max 255. Unique in `users.email`. Stored as `User.email`. |
| `RegisterInput.password` | Required string. 12–128 Unicode characters. Never trimmed or modified. Not in the common-password blocklist (case-insensitive). Must equal `password_confirmation`. Stored only as `User.password` (Argon2id). |
| `RegisterInput.password_confirmation` | Required. Must equal `password` exactly. Never stored. |
| *(any other field)* | Ignored. Only validated fields are used (FR-044). The Terms/Privacy checkbox is never sent. |

## LoginInput (request body of `POST /api/v1/auth/login`)

| Field | Constraints |
|---|---|
| `LoginInput.email` | Required string. Trimmed and lowercased. `email:rfc`. Max 255. |
| `LoginInput.password` | Required string. Max 1,024 characters. Never trimmed. No registration policy applied. |
| `LoginInput.remember` | Optional boolean (`true`, `false`, `1`, `0`). Defaults to `false`. |

## AccountRepresentation (`UserResource`, response `data`)

| Field | Source | Notes |
|---|---|---|
| `AccountRepresentation.id` | `User.id` | integer |
| `AccountRepresentation.email` | `User.email` | normalized |
| `AccountRepresentation.email_verified_at` | `User.email_verified_at` | ISO-8601 string or `null` |
| `AccountRepresentation.status` | `User.status` | `"active"` / `"suspended"` |
| `AccountRepresentation.profile.first_name` | `UserProfile.first_name` | |
| `AccountRepresentation.profile.last_name` | `UserProfile.last_name` | |

No other attribute is ever serialized. In particular, the representation never contains `password`,
`remember_token`, `remember_expires_at`, timestamps, or tokens.

## Frontend form changes (Increment 2 updates to Increment 1 `SignUpValues` and `SignInValues`)

| Field | Increment 2 UX rule (mirrors backend; not authoritative) | New error copy |
|---|---|---|
| `SignUpValues.email` | Max **255** (was 254). Otherwise unchanged. | unchanged |
| `SignUpValues.password` | Required. **12–128 code points** (`Array.from(v).length`). No `maxLength` attribute. | Short: "Use at least 12 characters." Long: "Use 128 characters or fewer." |
| `SignUpValues.confirmPassword` | Unchanged (exact match) | unchanged |
| `SignUpValues.acceptTerms` | Unchanged: required on the page, **never sent** | unchanged |
| `SignInValues.email` | Max 255 | unchanged |
| `SignInValues.password` | Required. Max 1,024 code points. No other rule. | unchanged |
| `SignInValues.remember` | Sent as `remember` (boolean) | — |

Server-only rules (blocklist, uniqueness) arrive as 422 field errors. They are mapped `first_name` → `firstName`,
`last_name` → `lastName`, `email` → `email`, `password` → `password`, `password_confirmation` → `confirmPassword`.

## AuthState (frontend, `AuthProvider`)

| Field | Values | Rules |
|---|---|---|
| `AuthState.status` | `loading` \| `authenticated` \| `unauthenticated` \| `error` | Starts as `loading`. Network, timeout, 429, or 5xx on the check → `error` (never `unauthenticated`). |
| `AuthState.user` | `AccountRepresentation` \| `null` | Non-null only when `authenticated`. Held in memory only. Never written to storage. |
| `AuthState.reason` | `restricted` \| `expired` \| `null` | Explains an `unauthenticated` state for the Sign In page message |

### AuthState transitions

1. Mount, `pageshow` (persisted), or visibility regained → `GET /me`:
   - 200 → `authenticated`
   - 401 → `unauthenticated`
   - 403 → `unauthenticated`, with `reason=restricted`
   - otherwise → `error`
2. Register or login 201/200 → `authenticated`, with the response `data`. Then `router.replace('/dashboard')`.
3. Logout 200, or 401 → `unauthenticated`. Then `router.replace('/login')`. (A restricted account also gets 200.)
4. Logout network failure, timeout, 419 after one retry, 403, 429 or 5xx → state unchanged, and an error is shown.
5. Any authenticated call returning 401 → `unauthenticated` (`reason=expired`). 403 → `unauthenticated`
   (`reason=restricted`).
6. `retry()` from `error` → `loading` → step 1.

---

# Increment 3 Data Model — Personal Profile

## UserProfile (table `user_profiles`, existing; extended by an additive migration)

New columns, all nullable, no defaults, no indexes. Existing columns and rows are unchanged.

| Field | Storage | Validation (authoritative, `UpdateProfileRequest`) |
|---|---|---|
| `UserProfile.middle_name` | `VARCHAR(100) NULL` | Optional; trimmed; empty → `null`; ≤ 100 code points; name pattern (FR-085) |
| `UserProfile.suffix` | `VARCHAR(20) NULL` | Optional; ≤ 20; name pattern (e.g. "Jr.", "III") |
| `UserProfile.display_name` | `VARCHAR(100) NULL` | Optional; ≤ 100; name pattern. Never an identifier (BR-10) |
| `UserProfile.bio` | `TEXT NULL` | Optional; CRLF → LF; ≤ 500 code points; LF and TAB allowed; other `\p{Cc}` and bidi overrides rejected |
| `UserProfile.mobile_number` | `VARCHAR(20) NULL` | Optional; normalized to `+639XXXXXXXXX`; not unique; unverified (BR-12) |

`first_name` and `last_name` keep their Increment 2 rules (required, ≤ 100, name pattern).
**Mass assignment**: fillable = `first_name`, `last_name` and the five fields above.

## ProfileUpdateInput (body of `PATCH /api/v1/profile`)

Permitted keys only: `first_name`, `middle_name`, `last_name`, `suffix`, `display_name`, `bio`, `mobile_number`.
Every key is optional (partial update). Any other key → 422 on that key, nothing saved.

## ProfileRepresentation (`ProfileResource`, response `data`)

| Field | Source |
|---|---|
| `profile.first_name` … `profile.mobile_number` (7 fields) | `UserProfile` |
| `account.email` | `User.email` (read-only) |
| `account.email_verified_at` | ISO-8601 or `null` (read-only) |
| `account.status` | `User.status` (read-only) |
| `account.created_at` | `User.created_at`, ISO-8601 (read-only) |

Never serialized: IDs, `password`, `remember_token`, `remember_expires_at`, profile timestamps, session data.

## Frontend state

- `ProfileView`: `{ phase: "loading" | "ready" | "error", profile: ProfileRepresentation | null, mode: "view" | "edit" }`.
  A sequence number discards a `GET` response that started before the latest save.
- `ProfileFormValues`: the seven fields as strings (`null` shown as empty). Client checks mirror the table above.
- `AuthState` (Increment 2) gains a write version; `applyProfile` updates `user.profile.first_name/last_name`.
