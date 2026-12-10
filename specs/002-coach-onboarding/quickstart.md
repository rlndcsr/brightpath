# Quickstart and Validation Guide: Coach Onboarding and Management (Feature 002)

**Status**: a validation guide for after implementation, corrected 2026-12-11 (C-1, B-1 to B-3, M-1, M-10, M-11);
journeys J2 and J4 aligned with the D-TECH.11 clarification of FR-108 (2026-12-11).
**Nothing here may be run before the tasks are approved and the infrastructure approvals (TD-15, TD-16) are
granted.** No scenario below has been executed.

**References**: [plan.md](plan.md) · [data-model.md](data-model.md) · [contracts/coach-api.md](contracts/coach-api.md)
· [contracts/ui-routes.md](contracts/ui-routes.md) · [research.md](research.md)

## 0. Safety rules (always)

- **Development database.** `brightpath_dev` is never used by automated tests, the concurrency workers or the browser
  tests. Applying the Feature 002 migrations to it, and any destructive command against it, needs explicit developer
  approval (CLAUDE.md §7).
- **Data.** Only fictional accounts on reserved domains (`example.com`, `*.test`, `*.example`) and generated test
  images, never personal photos. The repository is under OneDrive sync.
- **Environment files.** No environment file is edited. Every special setting below is a process-only environment
  variable or a value forced by a committed PHPUnit configuration.
- **Secrets.** No password, application key or cookie value is printed, logged or committed.
- **Processes.** Only processes started by the harness or the launcher are ever stopped, and only after their process
  ID and command line are re-verified.
- **Windows Application Control.** If a policy blocks child processes or any other step, the affected scenarios are
  reported as **untested** with the reason. The policy is never bypassed.

## 1. Prerequisites

| Item | Check |
|---|---|
| Branch | `git branch --show-current` → `002-coach-onboarding`; working tree inspected |
| Backend platform | `cd backend; composer check-platform-reqs`; `php -m` lists `gd`, `exif`, `fileinfo`, `intl`, `zlib`; `gd_info()` reports JPEG, PNG and WebP |
| Test isolation (unit and feature suite) | `php artisan about` shows Config "NOT CACHED"; no `DB_*` variables in the shell (`Get-ChildItem Env:DB_*`); no `backend/.env.testing` |
| MySQL test database (TR-013) | Created by the developer after TD-15 approval: database `brightpath_test`, account `brightpath_test` with privileges on that database only (research R16) |
| MySQL test password | Supplied only through the process variable `BRIGHTPATH_TEST_DB_PASSWORD` (§3). The development password in `.env` is never used |
| Child processes (B-2) | `proc_open` available and not in `disable_functions`; a trivial child PHP process starts. The suite checks this itself before the concurrency tests |
| Browser-test environment (TR-015 to TR-021) | Created by the developer after TD-16 approval: database `brightpath_browser_test`, account `brightpath_browser_test`, the git-ignored key and password files under `backend/storage/app/browser-test/` (research R17) |
| Browser | A Chrome, Chromium or Edge executable for the CDP harness |

## 2. Automated backend suite (SQLite in memory)

```powershell
cd backend
composer test                       # clears the config cache, then php artisan test (Unit and Feature suites only)
vendor/bin/pint --test
composer validate; composer audit; composer check-platform-reqs
```

**Expected**:

- every Feature 001 test still passes (125 at its closure), with no weakened assertion. `RouteInventoryTest` is
  extended to the 16 Coach routes (contracts/coach-api.md §10) and gains the full-route-list assertion that no
  `storage/*` route exists (TD-9); nothing is loosened;
- every Feature 002 test class passes (mapping in plan.md, "Testing strategy");
- Pint clean and no advisories.

| Scenario group | Proves | TR |
|---|---|---|
| Migrations up and down on an empty schema; constraints present | Additive schema; exact rollback | TR-001 |
| Learner endpoints (`/auth/me`, `/profile`) for each Coach state | Learner capabilities kept; account status first | TR-002 |
| Draft create, save, Continue, resume step, discard; staged photos retired on save and discard | Draft persistence (FR-026 to FR-037) | TR-003 |
| Activation success; failure leaves the draft intact; repeat gives 409; check order (profile 409, no draft 404, stale 409, eligibility 403, strict 422) | Atomic, duplicate-safe activation | TR-004 |
| Every field boundary (exact, −1, +1); catalogs; skill and link rules; a "suggested" label has no effect | Validation | TR-005 |
| Two-user tests on every route; protected keys rejected; exact 404 bodies for foreign and unknown photo IDs | Ownership | TR-006 |
| Stale `draft_id` and `revision`; old-tab save after discard (404); save against a replacement draft (409); save after activation (409) | Stale requests (logic) | TR-007 |
| Development activation matrix: local and flag on and allowlisted and reserved domain; then each missing | Eligibility gating | TR-008, TR-031 |
| The photo matrix in §4 | Photo safety | TR-009 |
| Completeness for each component; 70 / 73 / 100; checklist items 2 to 4 never complete | Completeness | TR-010 |
| Every transition pair; repeated actions 409; stale Pause after Pause and Resume 409; stale Deactivate accepted from a permitting committed status; eligibility loss and restoration; activation basis write-once (application-enforced) | Lifecycle and eligibility | TR-011 |
| Restriction service: precedence, lifting rules, confidentiality of every response; Suspended responses contain the status and generic explanation but no `status_revision` | Restrictions | TR-012 |
| FR-079 matrix by direct request, every state × capability | Capability enforcement | TR-027 |
| Route and command inventory: no restriction endpoint or command; no `storage/*` route | No operational tools | TR-028 |
| Response headers on photos; exact error bodies; database exception log redaction (Feature 001 and Coach routes) | Exposure | TR-029 |
| CSRF on every write; no-store on every response; per-user rate limits | Session protections | TR-030 |
| Application-enforced invariants (data-model §9) | Invariants hold through every action | TR-001, TR-011 |

## 3. Production-equivalent MySQL verification (TR-013; after TD-15)

```powershell
cd backend
php artisan config:clear
$env:BRIGHTPATH_TEST_DB_PASSWORD = [System.Net.NetworkCredential]::new('', (Read-Host 'Test DB password' -AsSecureString)).Password
php vendor/bin/phpunit -c phpunit.mysql.xml           # suite tests/MySql only
Remove-Item Env:BRIGHTPATH_TEST_DB_PASSWORD
```

The password line works in Windows PowerShell 5.1 and PowerShell 7 and never echoes the value.

**Isolation (research R16)**: `phpunit.mysql.xml` forces `APP_ENV=testing`, `DB_URL=""`, host, port, database
`brightpath_test` and username `brightpath_test`, so shell variables and `.env` cannot redirect it. The isolation
guard runs in `createApplication()`, before any migration, and refuses to continue unless the live connection reports
`brightpath_test` as both database and user and `SHOW GRANTS` lists no privilege beyond that database.

**Expected results**:

- migrations apply to a database pre-seeded with fictional Feature 001 accounts, and those rows are unchanged;
- `down()` restores the Feature 001 schema;
- unique constraints, the `utf8mb4_bin` skill key ("Español" and "Espanol" distinct; "Python" and "python"
  duplicates), strict-mode `VARCHAR` limits, JSON round-trip, and `RESTRICT` blocking deletion of a referenced photo;
- **supplementary lock tests** (single process): while a second connection holds an account's lock, each Coach write
  times out with a lock-wait error. This proves the lock is taken, not how races resolve.

**Concurrency scenarios (B-2)**: each runs with independent PHP worker processes started by `proc_open`, a `READY` and
`GO` barrier, and a holder worker that keeps the account lock for a fixed period. A scenario counts as evidence only
if the recorded timings show the contenders started before the holder released the lock and finished after it.
Sequential HTTP requests are never counted.

| Scenario | Expected committed state |
|---|---|
| 10 concurrent activations of one draft | Exactly 1 profile, 1 `activated` event, 0 drafts; 9 results of 409 (profile exists) |
| Activation against discard | Exactly one succeeds. Never both a profile and a draft; never neither with an attached photo lost |
| Draft creation against activation | Never a draft and a profile at once |
| Two concurrent draft saves with the same revision | 1 success and 1 409; the revision advances once |
| Stale save against a replacement draft | 409; the replacement draft is unchanged |
| Two profile saves attaching different staged photos | 1 success and 1 409. The winning photo is `attached`; the other is `discarded` (retired by the winning save) and its file is purged; no referenced file deleted |
| Upload finalize against a newer upload | The newer upload is `staged`; the older one gets 409 and is `discarded`; at most one `staged` photo |
| Purge against an attach attempt for the same photo | The photo is either attached and kept, or discarded and deleted; never a reference to a deleted file |
| Pause and Deactivate from Active | Final `deactivated`; events exactly match the committed transitions (US7 scenario 9) |
| Two Resumes with the same `status_revision` | 1 success and 1 409; 1 `resumed` event |
| Stale Pause after another session's Pause and Resume | 409; the Coach stays Active; no event |
| Stale Deactivate after another session's Pause and Resume | Accepted (documented residual, research R5); 1 `deactivated` event |
| Restriction applied against an edit and against a Resume | No voluntary write commits after the restriction |
| Account suspension (`users.status`) against a Coach write | The write is refused from the freshly locked account row |

If the capability check fails (no `proc_open`, child processes blocked by policy), these scenarios are **skipped,
reported as untested with the reason**, and never counted as passed. The fallback (a concurrent web server on the
test database, research R16) needs separate approval.

SC-003's production-equivalent part, and SC-015 as a whole, are reported as passed only once this section has run with
the overlap evidence. §2 covers SC-015's logic cases on SQLite, but SQLite results are never counted as MySQL
concurrency evidence.

## 4. Photo validation and lifecycle matrix (TR-009, TR-029)

All images are generated in tests: GD output, plus segments and chunks built byte by byte (TD-24).

**Validation** (research R9; messages in contracts §9):

| Input | Expected |
|---|---|
| Valid JPEG (baseline and progressive), PNG (palette, alpha, interlaced) and WebP (lossy, lossless, alpha), 640 × 640 | 201, staged; the re-encoded file has the same format and no metadata |
| JPEG with GPS EXIF and Orientation 6 | Stored without EXIF or GPS; pixels rotated upright |
| PNG and WebP with transparency | Alpha preserved |
| 2,097,152 bytes / 2,097,153 bytes | Accepted / rejected |
| 127 × 127 / 128 × 128 / 4,096 × 4,096 / 4,097 × 10 | Rejected / accepted / accepted / rejected (before decoding) |
| SVG, GIF, AVIF, HEIC; a `.txt` or HTML file renamed `.jpg`; a GIF renamed `.webp` | Rejected: "Choose a JPEG, PNG or WebP image." |
| Lossless (`SOF3`) JPEG | Rejected: "Choose a JPEG, PNG or WebP image." |
| JPEG with appended HTML or a ZIP after `EOI`; `<script>` in a `COM` segment; `<?php` in EXIF | **Rejected**: "This image contains content that isn't allowed." Nothing stored |
| JPEG with an MPF index and an appended second image | Rejected (content not allowed); a standard still image is requested |
| PNG with data or a ZIP after `IEND`; `<?php` in `tEXt`; an unknown chunk | Rejected (content not allowed) |
| PNG with a corrupt CRC; truncated JPEG with no `EOI` | Rejected: "We couldn't read this image." Saved photo unchanged |
| PNG with a `zTXt` decompression bomb | Rejected within the 64 KiB inflation bound; memory stays bounded |
| WebP whose RIFF size is smaller than the file; WebP with an unknown chunk | Rejected (content not allowed) |
| APNG; animated WebP | Rejected: "Animated images aren't supported." |
| Re-encoded output larger than 2,097,152 bytes (a forced test case) | Rejected: "We couldn't prepare this image within the 2 MB limit." Nothing stored |

**Lifecycle** (research R10):

| Scenario | Expected |
|---|---|
| Second upload while a staged photo exists | 201; the new photo is `staged`, the previous one `discarded` and purged. There is no cap error |
| Upload whose capability is lost before finalize | 403; the new row is `discarded` and its file purged; previous staged and attached photos unchanged |
| Upload that fails validation or writing | Previous staged and attached photos unchanged |
| Save attaching a superseded or retired `photo_id` | 409 "This photo can't be used." Nothing saved |
| Successful draft save, profile save, activation or draft discard | Every other `staged` photo of the account `discarded` |
| Cancel in the editor (`POST /photos/{id}/discard`) | The staged photo `discarded`; the attached photo unchanged |
| Replacement whose save fails | Old photo still attached; the new photo still staged, until superseded or retired |
| Another user's photo ID; a `pending` or `discarded` photo; a malformed ID | 404 with the exact body `{"message":"Photo not found."}` |
| Retrieval headers | `nosniff`, `Content-Security-Policy: default-src 'none'; sandbox`, `no-store`, server-chosen `Content-Type` |
| Purge: file deletion fails | The `discarded` row stays as the retry record; the next purge completes |
| Purge: the file is already absent | The row is deleted (confirmed safe absence) |

**Directory safety and prune (C-1)**, each with decoy files that must survive:

| Scenario | Expected |
|---|---|
| `coach:photos:prune --dry-run`, then a real run | Discarded unreferenced rows and their files removed; `pending` rows older than the liveness window retired and purged under locks; orphan files (no row in any state) removed; `staged` and `attached` photos and their files untouched |
| Decoys in the root: non-matching names, the marker file, a matching name in a subdirectory, a subdirectory | All survive; no directory is deleted |
| A symbolic link and, where the environment permits, a junction pointing outside the root | Not followed; the target survives. Where a junction cannot be created, reported as **untested** |
| Missing, malformed, wrong-kind or wrong-database marker | The operation refuses and deletes nothing |
| Root replaced by `storage/app/private`, `storage/app`, `base_path()` or a directory outside `storage/` | Refused; nothing deleted |
| Browser-test reset with the development root or the development database | Refused; nothing deleted |
| A `pending` upload with and without its file; a `staged` and an `attached` photo | None of their files deleted by the sweep |

## 5. Browser verification (TR-015 to TR-021, TR-023; after TD-16)

**Isolation (research R17)**: the browser-test instances use the `127.0.0.1` host (cookies are scoped by host, not by
port, so `localhost:3001` would share cookies with the development instance on `localhost:3000`), a separate
process-only `APP_KEY`, a distinct session cookie name, host-only cookies, the `brightpath_browser_test` database and
its own photo root. The harness always uses a fresh temporary browser profile.

```powershell
# 1. Reset and seed the browser-test database (guarded; refuses any other database or photo root)
backend/scripts/browser-test-backend.ps1 -Reset

# 2. Build the frontend for the test backend into a separate output directory (option (c), research R17)
backend/scripts/browser-test-backend.ps1 -Build

# 3. Start both instances: checks that ports 8001 and 3001 are free, then starts
#    http://127.0.0.1:8001 (backend) and http://127.0.0.1:3001 (frontend) and records their process IDs
backend/scripts/browser-test-backend.ps1 -Start

# 4. Run the harness
node frontend/scripts/verify-coach.mjs --browser "<path>" --base http://127.0.0.1:3001 --api http://127.0.0.1:8001

# 5. Stop only the recorded processes (process ID and command line re-verified first)
backend/scripts/browser-test-backend.ps1 -Stop
```

- `-Build` sets `NEXT_PUBLIC_API_URL=http://127.0.0.1:8001` and `BRIGHTPATH_NEXT_DIST_DIR=.next-browser-test` for its
  own process only, so the ordinary `frontend/.next` build is untouched. If option (c) is not approved, the fallback is
  a documented rebuild: after browser testing, `npm run build` must be run again before the ordinary `npm run start`.
- The launcher never attaches to or stops a process it did not start.

| Journey | Checks |
|---|---|
| J1 Onboarding | Introduction; step saves; Continue only after a 200; the wizard's Back keeps input; Save and exit; resume on a second browser profile at the saved step (SC-002); discard; a save after discard in another tab returns to the entry state |
| J2 Unsaved changes (FR-108 as clarified by D-TECH.11; TR-015) | Four categories, each reported separately. **(a) Application-controlled navigation requires confirmation** (asserted): with unsaved changes, each surface in contracts/ui-routes.md §3.1 opens the dialog: logo, sidebar, switcher, account menu, Sign Out, in-page links, My Profile link. Stay, Leave without saving and Save and exit, plus a failed Save and exit. No dialog without changes. **(b) Browser-controlled navigation with documented limits** (recorded, not asserted as a dialog or warning): reload and tab close register `beforeunload`, and whether the browser shows its warning is recorded per browser; browser Back and Forward between application pages are exercised and the outcome recorded (expected: no dialog or warning, unsaved input lost). **(c) Saved information intact** (asserted): after each (b) case, reloading the page shows the last saved draft step and values unchanged. **(d) Security-driven redirects take precedence** (asserted): session expired, account deactivated and Coach state change redirect **without** a dialog and without delay, and after signing in again the unsaved input is not shown anywhere |
| J3 Activation | A fixture-allowlisted account activates and reaches the Dashboard at 70% (SC-001). A non-allowlisted account sees no enabled Activate, the honest explanation, and working draft functions |
| J4 Profile modal (FR-045, FR-108 as clarified by D-TECH.11; TR-016) | Open; Cancel restores; a single Escape and **repeated Escape** with no interaction in between (the editor stays open or re-opens with the confirmation, and no input is lost); **backdrop click** with and without changes; Save with announcement; 422 and conflict (two tabs) paths; focus containment and return. With unsaved edits, the same four categories as J2: **(a)** application-controlled navigation (sidebar, account menu, Sign Out) asks for confirmation; **(b)** reload and browser Back or Forward behaviour recorded, with no dialog or warning required; **(c)** the saved profile is unchanged afterwards; **(d)** a forced redirect or loss of editing permission closes the editor without its confirmation, and the unsaved edits are not shown again |
| J5 Photo | Preview; client rejection; save; cancel discards the staged upload; replace (the earlier staged photo is superseded); upload in two tabs (the older tab's save gets 409); remove; initials fallback |
| J6 Entry per state | Every FR-073 row using the fixture accounts: none, draft, active, paused, deactivated, suspended (each underlying status), eligibility lost, account suspended. No lifecycle status shown for none and draft. No confidential text anywhere in the Suspended interface (SC-016) |
| J7 Lifecycle | Confirm and cancel for every permitted transition; denied transitions not offered; a stale Pause from a second tab shows the status-changed message |
| J8 Guards | Guests are redirected from protected Coach routes; `/become-a-coach` is public; session expiry; KI-1 regression repeats on Coach routes |
| J9 Honesty | No `0`, `₱0.00`, rating, badge or completed future milestone on any Coach page (SC-006) |
| J10 Responsive and keyboard | 320, 375, 768, 1024 and 1440 px with no horizontal overflow; keyboard-only onboarding, modal and dialogs (SC-009) |

**Then**: run the Feature 001 harnesses (`verify-auth.mjs`, `verify-profile.mjs`) with the same base and API URLs
(TR-022). Harness assertions change only for superseded entries.

## 6. Frontend static checks (TR-014)

```powershell
cd frontend
npm run lint; npx tsc --noEmit; npm run build
```

## 7. Manual verification (TR-024; tracked in PR2-8)

- A screen reader (NVDA or Narrator) on onboarding, the modal, the lifecycle confirmations and the Suspended
  interface.
- Forced colours.
- Developer acceptance of each increment (SC-013).

## 8. Reporting (TR-025)

Report every TR and SC as **passed**, **failed**, **deferred** or **untested**, citing the evidence section above.

- MySQL-dependent criteria stay **untested** until §3 has run against `brightpath_test`.
- The concurrency criteria stay **untested** until the worker scenarios have run with overlap evidence.
- Directory-safety cases that the environment cannot create (for example a junction) are reported as **untested**.
- Browser-dependent behaviour (`beforeunload`, history navigation) is reported as observed, per browser.
