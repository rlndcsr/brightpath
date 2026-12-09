# Feature 001 Closure Record — Account Foundation

**Branch**: `001-account-foundation` | **Closure review**: 2026-12-09, at HEAD `d037c19` | **Decisions**: D-CLOSE.1 to
D-CLOSE.8, approved by the project owner on 2026-12-09

This record consolidates the closure of Feature 001. It does not replace the detailed history in spec.md, plan.md and
tasks.md. Its **Pre-release verification checklist** (below) is the single tracking list for outstanding Feature 001
items. Earlier "Still open" lists in spec.md and tasks.md are kept as history and point here.

## Status

| Dimension | Status |
|---|---|
| Planned implementation | **Complete** (D-CLOSE.1) |
| Development integration (`dev`) | **Approved, subject to the owner's final review of this documentation** (D-CLOSE.8). The merge itself needs separate authorization. |
| Full feature acceptance | **Pending**: deferred manual verification, usability timing, and CEO/PM acceptance (checklist below) |
| Public production readiness | **Not ready** (blockers below) |

Feature 001 is not fully accepted and not production-ready.

## Approved closure decisions (2026-12-09)

| ID | Decision |
|---|---|
| D-CLOSE.1 | Feature 001's planned implementation scope is complete. Development integration is approved subject to final documentation review; full feature acceptance is pending; public production readiness is not established. |
| D-CLOSE.2 | The remaining manual accessibility and credential-tool checks (T020/A18 autofill, K5 password manager, T034/D4 hands-on keyboard and screen reader, T103/I9 screen reader, SC-020 profile screen reader, screen reader on `/home` and `/discover`, forced colours) and their associated TRs and SCs are **deferred to before public release**. This defers the timing of verification only; it does not waive any accessibility or security requirement. The checks stay visibly outstanding. |
| D-CLOSE.3 | SC-006 and SC-010 (first-time-user usability and timing) carry forward as pending manual verification. SC-008 and SC-016 remain pending CEO/PM acceptance. The two are tracked separately. |
| D-CLOSE.4 | T121 (Increment 2 final review) is closed with the owner's explicit approval, based on the consolidated closure review and the existing Increment 2 verification evidence. |
| D-CLOSE.5 | M12, I2 and G6 are consolidated into one intermittent protected-route redirection observation (KI-1). The dashboard P2/P3 findings are carried forward as minor technical debt (KI-2). User Story 7 scenario 5 is carried forward as a verification gap (KI-3). |
| D-CLOSE.6 | Documentation reconciled: routing requirements (FR-051, FR-057, FR-071 with FR-097), requirement and task classification, the migration description, and the production-readiness list (temporary 307 redirects are a URL-strategy decision, not a blocker). |
| D-CLOSE.7 | FR-094 (profile photo) and FR-095 (profile location) remain deferred, outside Feature 001's completed scope, and are not assigned to any future feature. |
| D-CLOSE.8 | Development integration readiness is approved, subject to final review of these documentation changes. Merging into `dev`, and deleting the feature branch, need separate authorization. |

**Constitution note.** The Definition of Done requires the *applicable* items before a merge into `dev`, and
Principles V and VI require *appropriate* accessibility verification. Automated keyboard, focus, contrast, structure
and overflow checks passed in every increment. D-CLOSE.2 records the owner's judgement that the deferred manual
assistive-technology checks are required before public release rather than before integration. Their outcome is
disclosed as outstanding (Definition of Done item 9), and Feature 001 is not reported as fully complete. No
constitutional requirement is waived.

## Completed implementation scope

| Part | Commit | Delivered |
|---|---|---|
| Increment 1 | `8740d8b` | Sign In and Sign Up interfaces: accessible client validation, password visibility toggles, Google and Forgot Password placeholders |
| Increment 2 | `2ec27f8` | Laravel 13 + Sanctum SPA authentication: register, login, me, logout (plus the CSRF cookie); password policy and common-password blocklist; Remember Me with server-side 30-day expiry; `active`/`suspended` status; rate limits; CSRF; no-store responses; protected dashboard. Registration only in the `local` environment with `BRIGHTPATH_DEV_REGISTRATION=true` (committed default `false`) |
| Increment 3 | `6863730` | `GET`/`PATCH /api/v1/profile` for the session user's own profile only; My Profile view and edit |
| Workspace refinements | `286ff50` | Account avatar menu, profile summary card |
| Increment 4, Coach alignment, M9 correction | `d037c19` | `/home` (default signed-in destination) and `/discover` (honest empty state); expandable sidebar; Dashboard and My Profile in the account menu. Public `/coaches`, `/coaches/[id]`, `/become-a-coach` with temporary 307 redirects from the old URLs. Shared-form fix for lost first submit clicks (M9) |

**Database migrations.** Feature 001 added five migrations to Laravel's three defaults:

| Migration | Kind |
|---|---|
| `2026_12_07_121651_create_personal_access_tokens_table` | Additive (new table; no tokens issued) |
| `2026_12_07_130000_update_users_table_for_accounts` | **Modifies existing schema**: removes `users.name`; adds `status` and `remember_expires_at` |
| `2026_12_07_130100_create_user_profiles_table` | Additive (new table) |
| `2026_12_07_130200_set_binary_collation_on_users_email` | **Modifies existing schema**: changes `users.email` to `utf8mb4_bin` (MySQL) |
| `2026_12_08_100000_add_personal_fields_to_user_profiles_table` | Additive (five nullable columns) |

The removal of `users.name` was reviewed before it ran (PC-3: no records depended on it). No destructive database
command (`migrate:fresh`, `db:wipe`, reset, unauthorized rollback) was ever run; data was changed only through
authorized, targeted updates of fictional rows.

## Requirement and task totals

Each item is counted once, under its primary status.

**Functional requirements: 103 (FR-001 to FR-103)**

| Primary status | Count | Items |
|---|---|---|
| Implemented and verified | 87 | All FRs not listed below |
| Implemented; automated checks passed; manual confirmation deferred (D-CLOSE.2) | 5 | FR-014, FR-017, FR-020, FR-026 (assistive technology and password managers), FR-030 (decorative visuals hidden from assistive technology) |
| Partially superseded; retained clauses implemented and verified | 6 | FR-010, FR-012, FR-025 (by Increment 2); FR-051, FR-057, FR-071 (destination clauses, by FR-097) |
| Superseded | 3 | FR-019, FR-021, FR-022 |
| Deferred (owner-approved) | 2 | FR-094, FR-095 |

**Technical requirements: 27 (TR-001 to TR-027)**

| Primary status | Count | Items |
|---|---|---|
| Met | 22 | All TRs not listed below (TR-019 is a process rule and is complied with: deferred manual items stay pending) |
| Pending manual verification, deferred to pre-release (D-CLOSE.2) | 3 | TR-003 (A18), TR-005 (D4, forced colours), TR-018 (I9 screen reader) |
| Superseded | 2 | TR-007, TR-008 |

**Success criteria: 22 (SC-001 to SC-022)**

| Primary status | Count | Items |
|---|---|---|
| Met | 14 | SC-004, SC-005, SC-007, SC-009, SC-011 to SC-015, SC-017 to SC-019, SC-021, SC-022 |
| Pending manual accessibility or credential-tool verification, deferred to pre-release (D-CLOSE.2) | 3 | SC-001 (A18), SC-003 (hands-on keyboard, forced colours), SC-020 (screen reader) |
| Pending usability and timing verification (D-CLOSE.3) | 2 | SC-006, SC-010 |
| Pending CEO/PM acceptance (D-CLOSE.3) | 2 | SC-008, SC-016 |
| Superseded | 1 | SC-002 (by SC-012) |

SC-007 ("pre-existing public addresses still resolve") is met for the renamed Coach routes through the approved 307
redirects (harness check C7b).

**Tasks: 174 (T001 to T174), no duplicate IDs**

| Status | Count | Items |
|---|---|---|
| Complete | 171 | Includes T121, closed by owner approval (D-CLOSE.4) |
| Open, verification deferred to pre-release (D-CLOSE.2) | 3 | T020 (A18), T034 (D4), T103 (I9 screen reader) |

The requirements-quality checklist (`checklists/requirements.md`) is complete: 32/32.

## Verification evidence

| Area | Kind | Result |
|---|---|---|
| PHPUnit (`php artisan test`) | Automated, in-memory SQLite, isolation verified first | **125/125** at Increment 3. No backend file changed afterward (diff `6863730..d037c19` has no `backend/` changes) |
| Pint, `composer validate`, `check-platform-reqs`, `composer audit`, `migrate:status` | Automated | Passed; no advisories at the last run |
| MySQL-specific checks L1–L3 (TR-020) | Real development database, non-destructive | Passed (T115) |
| ESLint, `tsc --noEmit`, production build | Automated | Passed at the final state |
| `verify-auth.mjs` | Real backend and MySQL, headless browser | Increment 1: 70/70. Increment 2: 110/110 (run 13 failed A16, a harness count error, fixed). Increment 3: 108/110 (I2, G6; see KI-1), then 110/110 on identical code. Increment 4: 84/87 incomplete (dev server; outdated harness step), then 112/112 in production, **final 115/115** (includes Coach checks C7 to C7d) |
| Profile journey (`verify-profile.mjs` from Increment 4) | Real backend | Increment 3: 20/21 (script selector), then 21/21. Increment 4: 11/21 (outdated assertions), then 20/21 (M9 defect), **final 21/21** |
| Focused form checks (Sign In, Sign Up, My Profile × mouse, touch, keyboard) | Real backend | 23/25 before the M9 fix, **25/25** after |
| M12 repeats and 409 reconciliation | Real backend; 409 failure paths also with simulated `/me` responses | **17/17** (real 409 Sign In and Sign Up; simulated 5/5 after correcting one harness assertion) |
| STALE-1, STALE-2, I6 (two browsers), I7 (approved targeted `suspended` update) | Real backend | Passed |
| Increment 4 shell check (T172) | Simulated API data | 28/28 (UI behaviour only, not backend integration) |
| Owner personal acceptance | Manual | Increment 3 **22/22**; workspace refinements **16/16**; Increment 4 **18/18** |

Full details, run IDs and earlier failures: tasks.md verification records for each increment.

## Known issues and technical debt

- **KI-1 — Intermittent protected-route redirection (M12, I2, G6). Unresolved.** In Increment 3 run `mxesa56oeb11`,
  I2 and G6 failed once (guest `/dashboard` did not reach `/login`; details lost to output truncation). In the first
  Increment 4 profile-journey run, M12 failed once (stayed on `/dashboard/profile`, API 401, no diagnostics). Every
  later run passed, including 16 instrumented M12 repeats and the final 115/115 and 21/21 runs. No private data was
  observed on screen in any failure. **Unconfirmed hypothesis**: a network-level failure of the session check puts
  the guard in its "We couldn't check your account" state, which does not redirect; `php artisan serve` handles one
  request at a time. The root cause is not established, the issue is not resolved, and this record does not claim
  that exposure is impossible. Review milestone: pre-release verification gate (checklist PR-10).
- **KI-2 — Dashboard P2/P3 findings (research.md, T102). Minor technical debt.** P2: loading and error states have
  no heading and the error copy names no cause. P3: skeleton spacing differs from the loaded view; a raw status
  fallback (unreachable while only active accounts load); the page ends on a repeated "not available yet" note.
  Review milestone: pre-release verification gate (PR-11).
- **KI-3 — User Story 7 scenario 5 has no dedicated check.** Sign Out after the session has already expired should
  lead to `/login`. Review milestone: pre-release verification gate (PR-12).

## Deferred requirements (owner-approved)

- **FR-094** profile photo and **FR-095** profile location (province and city/municipality): outside Feature 001's
  completed scope (D-PROFILE.1, D-CLOSE.7). Not assigned to a future feature.

## Pre-release verification checklist

The single list of outstanding Feature 001 items. Completion milestone for every item: **before any public release**.

| # | Source IDs | Item | Status | Expected verification |
|---|---|---|---|---|
| PR-1 | T020/A18, TR-003, SC-001, FR-026 | Browser autofill | Deferred (D-CLOSE.2) | Autofilled values validate exactly as typed values on Sign Up and Sign In (quickstart A18) |
| PR-2 | K5, FR-026 | Password manager save and fill on a real Sign In | Deferred (D-CLOSE.2) | Credential saved after Sign In and filled on return (quickstart K5) |
| PR-3 | T034/D4, TR-005, SC-003, FR-014, FR-017, FR-020, FR-030 | Hands-on keyboard and screen reader on Sign Up and Sign In | Deferred (D-CLOSE.2) | NVDA or Narrator: labels, errors, notices and toggle names read; decorative visuals not read (quickstart D4) |
| PR-4 | T103/I9, TR-018 | Screen reader on the dashboard | Deferred (D-CLOSE.2) | Loading and error states announced (quickstart I9) |
| PR-5 | SC-020 | Screen reader on `/dashboard/profile` | Deferred (D-CLOSE.2) | View, edit, errors and save confirmation announced |
| PR-6 | FR-099 to FR-102 (WCAG 2.2 AA target) | Screen reader on `/home` and `/discover` | Deferred (D-CLOSE.2) | Sidebar names and state, Coming soon items, empty state announced |
| PR-7 | TR-005, SC-003 | Forced colours (high contrast) | Deferred (D-CLOSE.2) | Focus indicators and field borders visible on every page |
| PR-8 | SC-006, SC-010 | First-time-user usability and timing | Pending (D-CLOSE.3) | Timed sessions with a first-time user |
| PR-9 | SC-008, SC-016 | CEO/PM review and demonstration | Pending acceptance (D-CLOSE.3) | Fictional accounts only; placeholders not mistaken for working features |
| PR-10 | KI-1 (M12, I2, G6) | Intermittent protected-route redirection | Unresolved | Diagnose the failure path, or confirm with a production-like server that it does not occur |
| PR-11 | KI-2 (research.md T102) | Dashboard P2/P3 findings | Technical debt, owner decision pending | Owner decides: fix or accept |
| PR-12 | KI-3 (US7 scenario 5) | Sign Out after session expiry | Verification gap | A check that Sign Out with an expired session reaches `/login` |

## Public production-readiness blockers

Out of Feature 001's scope; each needs its own approved specification or decision:

- Public registration: legal prerequisites (Terms of Service, Privacy Notice, consent records), age eligibility (D3.5),
  and revisiting the OD-3 duplicate-email disclosure together with email verification.
- Email verification, password reset and Google sign-in (placeholders today).
- Broader compromised-password screening (the blocklist is a development safeguard).
- HTTPS with Secure cookies; hosting, CI/CD and production configuration (deferred decisions).
- Rate-limit keying behind proxies or load balancers, once hosting is chosen.
- Prototype sample Coach data on public pages must not be presented as real (Principle VI).
- The deferred verification in the checklist above.

Not a blocker: the temporary 307 redirects from the old Tutor URLs. Making them permanent (308) is a future URL-strategy
decision.

## Development integration

Ready for integration into `dev`, as approved in D-CLOSE.8, once the owner has reviewed this documentation:
`001-account-foundation` is 5 commits ahead of `origin/dev` and 0 behind (fast-forward). The merge needs separate
authorization, through a pull request targeting `dev` (not the default `main`) or a local merge as the owner directs.
Afterwards, the integrated result is verified on `dev` (constitution, "Integration and release"), and the feature
branch is deleted only with explicit approval.
