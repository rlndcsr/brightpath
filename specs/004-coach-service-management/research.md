# Research: Coach Service Management (Feature 004)

**Date**: 2026-12-29 · **Spec**: [spec.md](spec.md) · **Plan**: [plan.md](plan.md)

Each entry gives the decision, why, and what was rejected. Decisions were made by the implementation lead under the
owner's 2026-12-29 development brief, which waived intermediate planning approval. They are for the owner's review.

## R1. Philippine location reference (FR-009, FR-012, FR-067; spec Dependencies)

**Decision**: a versioned, local, file-based reference: `backend/resources/reference/philippine-locations.json`, read by
`App\CoachServices\Locations\LocationReference`. The intended source is the PSA's Philippine Standard Geographic Code
(PSGC). **The file ships with no locations**, because the authoritative data and its licence could not be verified in
this session. A script builds the file from a PSGC CSV that the owner exports.

**What was checked (2026-12-29)**

| Source | Result |
|---|---|
| `psa.gov.ph/classification/psgc`, `psa.gov.ph/terms-of-use` | HTTP 403 to automated requests |
| `openstat.psa.gov.ph` (home, Terms, Open Data Product Agreement), `rsso09.psa.gov.ph` | HTTP 403 |
| `data.gov.ph` | No readable dataset listing |
| Search-engine extracts of the PSA pages | Say that OpenSTAT datasets are "Open Data with Creative Commons Attribution License (cc-by)". Not read at the source, and not shown to cover the PSGC datafile |
| `psgc.cloud`, `psgc.gitlab.io`, `github.com/jeffreybernadas/psgc-api` | Third-party copies. No verifiable edition, and no evidence that they may license PSA data |

The refusals were not worked around, and no third-party copy was used.

**Consequence**: until the owner supplies the data, no location can be selected. Online services work completely.
Face-to-face and Both services can be saved as drafts without a location but cannot be published, and the interface says
so. Tests and the isolated browser environment use a clearly fictional fixture.

**Shape and rules**

- *Areas* are provinces, or the PSGC region for a city whose code belongs to no province (Metro Manila and highly
  urbanized cities). This follows from the codes alone; no relationship is invented.
- *Stable identity*: `id` is the 10-digit PSGC code at the first import and never changes afterwards. `code` is the current
  code. `aliases` lists other codes that mean the same place. A rename changes only `name`. A place with a new code keeps
  its `id` through an explicit successor mapping supplied at import. The builder never guesses one: an unmatched old place
  is reported and becomes unsupported.
- A city that moves to another province stays supported; its area is read from the current reference.
- The service stores the ids and the names as saved, so a place that is no longer supported can still be shown.
- The file records `edition`, `source`, `licence` and `retrieved_on`. The builder requires all of them.
- The builder reads the levels `Reg`, `Prov`, `City` and `Mun`, and knowingly ignores `SubMun` and `Bgy`. Any other or missing
  level refuses the whole import and names the rows, so no place is left out silently. The owner decides about such rows from
  the PSA publication (quickstart §F).
- The new file is written beside the old one, checked, and then renamed over it, so the application never reads half a file.
- A cell with a line break (an unbalanced quotation mark can hide whole rows in one) and a missing current file (every place
  would lose its identity) also stop the import.
- A missing or damaged file is a fault, not an empty reference. It is logged once per request that needs it, without a path,
  and only disables what needs a trustworthy place (contracts §8).
- `"fictional": true` marks test data. The loader refuses fictional data except in the `testing` environment and the
  guarded browser-test environment.

**Maintenance**: PSA publishes updates periodically. For each update the owner downloads the edition, runs the builder
with the existing file as `--previous`, reviews the reported additions, renames and removals, and commits the result.

**Rejected**: a database table (needs seeding in every environment and an update path, for about 1,650 read-only rows);
a live third-party API (availability, provenance, privacy); free text (the spec requires a supported reference); a small
hand-written list (fabricated or partial data).

## R2. Price (FR-014, SC-009)

**Decision**: integer centavos (`price_centavos`, unsigned integer, 100 to 10,000,000). The API carries a decimal string
with two digits, for example `"750.00"`. Input is a string of digits with at most two decimals, or a JSON integer. JSON
floats are refused. Parsing is string-based; no float is ever created. The frontend also parses strings to centavos.

**Rejected**: `DECIMAL(8,2)` (exact in MySQL, but SQLite tests and PHP casts can pass through floats).

## R3. Skills and outcomes

**Decision**: JSON list columns on the service row. They are always read and written whole with the row, so a save is one
atomic `UPDATE`. Feature 005 can add search structures when it has a requirement. Skill uniqueness uses the existing
`CoachText::key()`.

**Rejected**: child tables (no query needs them; more writes per save and per evidence snapshot).

## R4. Concurrency and stale edits (FR-023, SPR-003, TR-007)

**Decision**: every service write and every restriction change takes the existing account lock first (`AccountLock`), then
the profile, then the service row. This is Feature 002's lock order, extended at the end. Pause, suspension, restriction,
learning-area changes and service writes of one Coach therefore serialize, and every rule is evaluated from locked rows.

One `revision` counter covers information and status. Each Coach change requires the current value and increments it; a
different value gives 409. A restriction change does not increment it: an edit prepared before a restriction is still
allowed (FR-046), and the counter must not hint at internal activity. For the same reason a restriction change leaves
`updated_at` alone.

## R5. Duplicate creation (FR-024)

**Decision**: the client generates a random UUID `creation_key` when the editor opens and sends it with the create request.
`UNIQUE(coach_profile_id, creation_key)` is the final guard; under the account lock a repeat is found first.

- Same key and the service still equals the submission: 200 with the existing service.
- Same key but different content (an earlier attempt was saved and the Coach kept typing): 409 `already_created` with the
  saved service, so the editor continues as an edit and keeps the input. Nothing is lost or silently ignored.

A deliberate second service comes from a new editor, with a new key.

## R6. Repeated lifecycle requests (FR-038)

**Decision**: refused with 409, as for Coach participation (F002 TD-18). The status does not change and nothing else
happens. The interface reloads the service and shows its actual status. A silent 200 would hide that a request was based on
outdated information (FR-023).

## R7. Validation (FR-009, FR-017, FR-022, FR-067)

**Decision**: one rule class with two modes. *Progressive* checks every supplied value and allows absences and a short
description. *Complete* also requires everything. Drafts and Unpublished services save progressively; saving a Published
service and publishing use the complete mode on the merged result. Checks that depend on saved state (declared areas,
outdated references) run inside the transaction, from locked rows.

An unchanged outdated reference is recognised by comparing with the saved value: a saved value was valid when it was saved,
so "same as saved" is exactly "unchanged outdated reference".

## R8. Availability (FR-039 to FR-042)

**Decision**: `ServiceAvailability` derives `marketplaceReady` and Coach-visible reason codes on each read and stores
nothing. `isDiscoverable()` is marketplace-ready **and** `CoachEligibility::productionPathSatisfied()`, which always returns
false. The API returns readiness and reasons only; no endpoint returns services to anyone but the owner.

## R9. Service restriction and evidence (FR-043 to FR-047, FR-065, FR-068)

**Decision**

- Overlay columns on the service: `restricted_at` and `restriction_explanation` (Coach-visible text only).
- `coach_service_restriction_events`: private, append-only records with event, actor category, reason category, time, the
  explanation authorized at that point, and `evidence` (a JSON snapshot of the FR-009 information, status and revision),
  written only when a restriction is applied.
- `ServiceRestrictionService` applies, lifts and changes the explanation. As in F002 (R18) nothing reaches it but tests,
  workers and the guarded browser seeder.
- Lifting clears the overlay, including its explanation; the history keeps both.

The evidence is one snapshot per application, not a revision history. It has no name, email or photo.

**Rejected**: a generic audit or versioning package (scope); snapshots on every save (a revision history).

## R10. Deletion

`CoachService` and its events refuse deletion through Eloquent (FR-036). Foreign keys cascade from the account, as every
Feature 002 table does, so a future authorized erasure (PR4-1) is possible. No code deletes an account today.

## R11. Paging and search (FR-049 to FR-051)

Offset pages of 12, ordered by `updated_at` descending then `id` descending. A page beyond the last returns the last page.
Search is a `LIKE` with escaped wildcards; the MySQL collation is case-insensitive. Counts are one grouped query that never
uses the search or filter. Cursor paging was rejected: the interface needs page numbers, and one Coach's list is small.

## R12. IR-01: Mailpit blocked by Smart App Control

**Evidence (read-only, 2026-12-29)**: Smart App Control is On in enforcement mode. The approved `mailpit.exe` 1.35.1
matches the pinned SHA-256, but it has no Authenticode signature. Code Integrity events 3077 and 3033 (2026-12-23) show
the load refused by the Smart App Control policy. The refusal comes from that policy, not from the project setup. The
missing signature alone does not explain it: another unsigned Mailpit build (1.22.3, the owner's own) runs on the same
workstation. Smart App Control also uses a reputation check, so an unknown reputation of the approved file is likely, but
that is an assumption.

**Remediation options for the owner** (none was performed):

1. Run the integrated Mailpit journeys on another machine or VM without Smart App Control. No security change on this
   workstation. **Recommended.**
2. Approve a Mailpit build that Smart App Control accepts (signed, or with an established reputation), and update the pinned
   hash and Feature 003's evidence.
3. Run Mailpit in WSL or a container bound to loopback, with the launcher's process and listener guards redesigned.

Before these, the owner can try the approved 1.35.1 binary once more with the normal launcher, because a reputation can
change. If it is blocked again, use option 1. Do not use 1.22.3 for the tests: it is not the approved version and has
published advisories. Turning Smart App Control off is not recommended.

**Second attempt (2026-12-30, 17:20:59, owner-authorized)**: one normal launch, blocked again (events 3033, 3077 and 3118, policy
`VerifiedAndReputableDesktop`, the approved hash). It was not repeated. New facts:

- The file is authentic: the official v1.35.1 archive matches the digest published by GitHub, and the `mailpit.exe` in it is identical
  to the installed one. Event 3118 does not mark it as unfriendly, and Defender has no detection for it.
- The same file ran on 2026-12-22 (Feature 003 T025, T057) while Smart App Control was already enforcing (it blocked another file on
  2026-12-21), and was first refused that evening at 22:32:40. The verdict of the reputation service therefore changed. The reason is
  not known.
- WSL, Docker and Go are not installed, so option 3 would add software.

**Option 4 (proposed, needs the owner's approval)**: a small capture service for tests only, run by the already installed Node.js, on
127.0.0.1:1026 and 8026, without dependencies. The mail harness uses three Mailpit operations: search by recipient, read one message, and
delete messages, plus an availability check. The blocked file is not executed and no protection changes. Cost: a new
test tool with its own tests, a launcher change to a guarded part, and a focused security review. It must parse real SMTP and MIME
strictly, so that it cannot hide a defect that Mailpit would show. It replaces the approved tool of Feature 003 (AG-4), so it is not a
routine correction.

**Recommendation then**: option 4 if the owner accepts a substitute for Mailpit; otherwise option 1. In parallel, the owner can submit the
file to Microsoft as incorrectly blocked (<https://www.microsoft.com/en-us/wdsi/filesubmission>); the outcome and time are not predictable.

**Decision for Feature 004**: service journeys send no email. The launcher gets an opt-in `-WithoutMailpit` start that runs
the same isolated environment with the mail port closed, a state the harness already produces with `-StopMailpit`. Every
other guard is unchanged, mail settings still point only at 127.0.0.1:1026, and nothing blocked is executed. This allows
service and dashboard journeys to run. **It does not resolve IR-01**: Feature 003 mail journeys still need a mail service.

**Outcome (2026-12-30)**: the owner approved option 4, including small project-local test dependencies. See R14. Mailpit itself is still
blocked on this workstation, and nothing here claims otherwise.

## R13. Remaining prototypes

The service prototype modules are removed. `fixtures.ts`, `ui.tsx` and the discovery, profile, request and booking modules
stay behind their gate and import nothing from the real feature.

## R14. Test mail catcher (replaces Mailpit in automated tests)

**Decision (owner-approved 2026-12-30)**: `frontend/scripts/mail-catcher.mjs` receives the email that Laravel sends over real SMTP in the
isolated browser-test environment. The launcher starts it by default. It is a test tool: the application, its mail configuration and
production delivery are unchanged.

**Dependencies** (`frontend/package.json`, development only, exact versions): `smtp-server` 3.23.5 for the SMTP protocol and
`postal-mime` 4.3.1 for MIME. They bring in `nodemailer` and `punycode.js`; the catcher never uses nodemailer to send. They were installed
without install scripts, and `npm audit` reports nothing for them.

| Alternative | Why not |
|---|---|
| Handwritten SMTP and MIME parsing | More code to trust, and a lenient parser could hide a defect in the email |
| `mailparser` | More dependencies for the same result |
| `maildev`, `smtp-tester` | A large package with its own interface; an old package |

**Safeguards**

- Fixed addresses 127.0.0.1:1026 (SMTP) and 127.0.0.1:8026 (API). The command has no option to change them.
- It does not deliver: there is no sending code, accidental outgoing connections and name lookups are blocked in the process (Node.js 24
  has no network sandbox, so this is not a barrier against hostile code), and only mail from
  `no-reply@brightpath.test` to `browser-test.example` or `example.com` is accepted.
- It runs in the Node.js permission sandbox: it reads its own files, writes nothing and starts no process. The built-in SQLite module
  ignores that sandbox, so it is switched off, and the catcher refuses to start with it. Messages exist in memory only, so older Mailpit inboxes are out of reach and stopping it deletes everything.
- Size, number of messages, memory, connections and time are limited (`LIMITS`); beyond them it refuses.
- It refuses to start without the browser-test marker and the sandbox, in production, or with a database password or application key in its
  environment. The launcher passes it only a few Windows variables and the marker.
- Its log is one start line, with no email addresses, links or content.
- Any program on the same computer can read the captured messages while it runs, as with Mailpit. They are fictional.

**API**: the few Mailpit v1 routes that the harness needs, with the same field names. One harness therefore works with both providers, and
Mailpit stays an option (`-MailpitPath`, same pinned hash) without code of its own in the harness.

**Differences from Mailpit**: no web interface, no storage between runs, and no spam, link or HTML checks. The harness never used them.
The parser would derive a missing text or HTML part from the other one; the catcher reports only parts that really exist.
