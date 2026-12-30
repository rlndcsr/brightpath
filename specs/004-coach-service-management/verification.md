# Progress and Verification Record: Feature 004

Statuses: Passed, Failed, Blocked, Not run, Not applicable. Times are +08:00. First pass: 2026-12-29; correction pass:
2026-12-29 and 2026-12-30.

## Progress

| Item | State |
|---|---|
| Session start | 03:51:41 |
| First implementation pass finished | 05:09 |
| Independent post-development review | Conditionally ready, nine findings |
| Correction pass | All nine findings corrected; see "Correction pass" |
| Tasks | 51 of 57 complete. T044, T045, T051, T052, T056 and T057 are open |
| Next task | T045, by the owner |
| Open | T045 (owner password), T051 (IR-01), T052 (Composer advisories), T056 and T057 (owner) |

The feature is **not accepted**. Acceptance is the owner's decision (SC-015).

## Analysis gate (`/speckit-analyze`)

| ID | Severity | Finding | Correction |
|---|---|---|---|
| E1 | High | Four constrained columns cited only by wildcard | Named in T007 |
| C1 | Medium | Face-to-face paths depend on the PSGC data | Recorded as an acceptance condition in plan.md |
| C2 | Medium | Location with Online or without a format was undefined | Contract §5 |
| C3 | Low | SC-002 and SC-010 had no named check | T013, T047 |
| E2 | Low | SPR-004 and SPR-006 to SPR-009 covered only by a range | T015, T053 |

Critical findings: 0. Constitution conflicts: 0. Every FR, SPR and TR has at least one task. The corrections were
documentation only and leave no open finding.

## Results

"Final code" means the code after the correction pass. "Earlier" means the first pass, before that pass changed shared
code; those results are kept as history and are not evidence for the final code. After the full PHPUnit run only one browser
fixture and the browser harness changed; the launcher and fixture tests were repeated and passed.

### Executed on the final code

| Check | Status | Evidence |
|---|---|---|
| PHPUnit, complete suite (in-memory SQLite) | Passed | 1969 tests, 1966 passed, 3 skipped (the baseline before the feature also had 3) |
| Pint, `composer validate`, platform requirements | Passed | |
| ESLint, type check, `npm run build` | Passed | |
| Service journeys at 360 px (T048) | Passed | 161 of 161, production build |
| Service journeys at 768 px (T048) | Passed | 161 of 161, production build |
| Service journeys at 1280 px (T048) | Passed | 161 of 161, production build |
| Prototype setting off and on, development server (T049) | Passed | 10 of 10 each. The production build is covered by US8 in T048. Evidence for IR-02, which the owner closes |
| Feature 002 journeys, `verify-coach.mjs` (T050) | Passed, without Mailpit | 150 of 150, 9 INFO, 2 not run (the same two as when Feature 002 closed) |
| Feature 001 journeys, `verify-auth.mjs`, `verify-profile.mjs` (T050) | Passed, without Mailpit | 115 of 115 and 21 of 21. No mail delivery was checked |
| Composer audit | **Failed** | 7 advisories in 4 packages; see "Composer advisories" |

### Not executed

| Check | Status | Reason |
|---|---|---|
| MySQL suite, including `CoachServiceConcurrencyTest` (T045) | Blocked | Needs `BRIGHTPATH_TEST_DB_PASSWORD`, which the owner enters |
| Feature 003 mail journeys (T051) | Blocked | IR-01: Smart App Control blocks the approved Mailpit binary. No mail delivery was checked, so the Feature 001 to 003 regression is incomplete (TR-013) |
| MySQL tests written (T044) | Open | The tests are complete, but a task is ticked only after its checks have passed |
| Screen reader and forced colours (T056) | Not run | Owner check |
| Installing the PSGC reference, manual acceptance (T057) | Not run | Owner action |

### What the evidence does not show

- **MySQL.** No test of `CoachServiceConcurrencyTest` has ever run on MySQL. Its code was read by a reviewer, and its worker
  actions were run one after another on in-memory SQLite to find mistakes in the test code: 12 of 14 passed, and two cannot
  pass there because they need MySQL (`SET SESSION`, collation). None of this is evidence for locking, collation or
  concurrency. The feature's migration did run on real MySQL (`-Reset` of `brightpath_browser_test`).
- **SC-001 and SC-010 times** are those of the script, which types prepared content. They show that the application does not
  hold the Coach up; they are not times of people.
- **Locations** in every browser journey are fictional fixtures. Nothing was checked with PSA data.
- **Accessibility.** Keyboard, focus and reduced motion were checked by script. That is not a WCAG 2.2 conformance claim.

### Times measured by the harness

| Criterion | Limit | 360 px | 768 px | 1280 px |
|---|---|---|---|---|
| SC-001 create, preview and publish in one visit | 600 s | 9.6 s | 15.2 s | 6.1 s |
| SC-010 open My Services with 200 services | 30 s | 9.9 s | 8.9 s | 3.4 s |
| SC-010 find and open one of 200 by title | 30 s | 15.2 s | 14.4 s | 4.8 s |

### Earlier results, corrected

- The first pass recorded the service journeys as "119 of 119 at 360, 768 and 1280 px". That was misleading: the journeys ran
  at 1280 px only, and the other two widths had a layout audit of some pages. The table above replaces it.
- It also recorded 1957 of 1960 PHPUnit tests and the regression runs of T049 and T050. They were made before the correction
  pass changed the shared dialog, navigation guard and tag input. Only the repeated runs above count.

## Correction pass

| # | Finding of the post-development review | Correction |
|---|---|---|
| 1 | A MySQL test could not pass, because it looked up the service by a wrong value | Test corrected; same key with different content, and edit and archive against a restriction, added. Not executed (T045) |
| 2 | The journeys ran at one width; no keyboard-only journey; no times | `--width` runs every journey at one width; journey `keys`; times printed and checked |
| 3 | Leaving during a save could discard input or bring the Coach back | The dialog explains a save in progress; a late answer never navigates; newer input is kept and marked unsaved |
| 4 | Skill text that was typed but not added was lost without notice | It counts as unsaved input and stops saving until it is added or cleared |
| 5 | After a 5xx the interface said that the action had failed | It says that the result is unconfirmed, rereads the status and never repeats the action by itself |
| 6 | An empty and an unavailable location list looked alike | Separate messages, a retry, and a link to the format; Face-to-face still cannot be published |
| 7 | The importer skipped unknown geographic levels | It refuses them and names the rows |
| 8 | Weak assertions: reduced motion, focus ring, archived service | Compared with a control; focus compared before and after; 409 and unchanged data checked through the API |
| 9 | A damaged location file broke every service page | Only location work fails (503, reason in the log); it is never treated as an empty list; imports are written atomically |

A focused independent review of this pass found nothing critical or high. All findings were corrected:

| Severity | Finding | Correction |
|---|---|---|
| Medium | Input typed between a successful save and the page change was lost | Fields are locked in that moment |
| Medium | The dialog said that everything was being saved when newer input was not | Separate text for newer input |
| Low | Browser Back while the dialog waits; Leave now with a failed Sign Out; an old answer clearing newer state; loading the latest version over new typing | Corrected in `NavigationBlocker.tsx` and `ServiceEditor.tsx` |
| Low | An unbalanced quotation mark could hide rows from the importer; a missing current file was accepted | Both refused |

A second independent review read the browser harness and these records. It found nothing critical. All findings were
corrected before the final runs:

| Severity | Finding | Correction |
|---|---|---|
| High | The keyboard journey covered one Online service only | Locations, filters, paging, search, conflict, Stay and Save and exit added |
| High | Twelve acceptance scenarios had no browser check | Added: US1-1, US1-4, US2-4, US2-7, US2-14, US3-11, US4-3, US4-5, US5-3, US9-3, US9-6, US9-8 |
| Medium | A search assertion could pass without results; page width was measured only after clicks; the navigation check ignored the drawer below 1024 px | Corrected |
| Medium | T049 and T050 were ticked on earlier evidence; runs without Mailpit were not labelled | Reopened until repeated; labelled |
| Low | Weak checks of Escape, focus, reduced motion, unavailable locations, preview flags, prototypes and indexing | Strengthened |
| Low | T044 was ticked although its tests have never run | Reopened |

Approved decisions: PD4-2, PD4-6, PD4-7 and PD4-9 are recorded with their limits in plan.md. PR4-1 stays open.

Advisory, outside this feature: the skills field of the Feature 002 onboarding still loses text that was typed but not added.

## Security review (T053)

No critical, high or medium finding.

| ID | Severity | Finding | Correction |
|---|---|---|---|
| F1 | Low | The locking lookup of the creation key could deadlock two Coaches creating their first service at once | Plain read under the account lock; test added to `CoachServiceConcurrencyTest` |
| U1 | Unverified point | Search text that is not valid UTF-8 | Refused with 422; test added |

## Specification review (T054)

No critical or high finding. All were corrected, and the interface corrections are checked in `verify-services.mjs`.

| Requirement | Finding | Correction |
|---|---|---|
| FR-026, FR-007 | The editor closed and lost its input when the Coach lost the capability while editing | The editor stays, with the refusal and the limit |
| FR-067 | The editor preview did not flag an outdated learning area or location | Flagged |
| FR-061 | The skills error was not linked to its field | Linked |
| Edge case | A service archived elsewhere was reported only as changed | Archived is checked before the revision; the editor says it is read-only |
| FR-037 | Loading the latest version discarded input without a confirmation | Confirmation added |
| SC-013 | The Unpublish text implied that the service was on offer | Reworded |
| FR-043 | A restriction could be lifted without a reason category | Required |
| TR-007, TR-008, TR-009, TR-011 | Missing cases | Added: MySQL unpublish, pause, suspension and area removal; other environments; log content; reload, Back, announcements, lost capability, reduced motion |

`/speckit-converge` afterwards found no missing, partial, contradicting or unrequested work outside the open tasks.

## Defect of an earlier feature

`verify-coach.mjs` J10 found 4 px of horizontal overflow in the Coach profile editor from 768 px. Commit `0c99bfb` had
changed the dialog padding but not the matching footer margin. Corrected in `CoachProfileEditor.tsx`.

## Composer advisories

Published between 2026-12-22 and 2026-12-28. This feature did not change `composer.json` or `composer.lock`.

| Package | Locked | Fixed in | Highest severity |
|---|---|---|---|
| egulias/email-validator | 4.0.5 | 4.0.7 | High: SMTP command injection; quadratic CPU use |
| league/commonmark | 2.10.15 | 2.12.0 | Medium |
| nesbot/carbon | 3.16.0 | 3.17.0 | Medium |
| nette/utils | 4.1.6 | 4.1.7 | Low |

Exposure check for the injection: the registration rule and the mailer both refused the four line-break forms tried
(quoted text folded and unfolded, comment, domain literal), and the 255-character limit bounds the CPU cost. The update is
an owner decision, because it changes the dependencies of Features 001 to 003. Proposed: a separate branch
`fix/composer-security-updates` from `dev`, with
`composer update egulias/email-validator league/commonmark nesbot/carbon nette/utils`, then the full test suite. All seven
advisories are unresolved and keep T052 open.

## Superseded assertions of earlier features

Only assertions that the spec replaces were changed; each now states the exact new value.

| Where | Before | Now |
|---|---|---|
| Feature 002 PHPUnit tests | No services figure; first service "Coming soon" | Real count and state; new capabilities, routes, limits and migration listed |
| `verify-coach.mjs` J6n | A Suspended Coach has only `view_profile` | Only `view_profile` and `view_services` (FR-006) |
| `verify-coach.mjs` J3b, J9a | No digit in the Dashboard tiles; three checklist rows "Coming soon" | Published Services is exactly 0 for Coaches without services and no other tile has a figure; first service is "Not done yet", two rows stay "Coming soon" |

## Open prerequisites

Before owner acceptance of this feature:

- T045: MySQL suite, run by the owner (quickstart §B).
- T052: the Composer advisories above.
- T051: Feature 003 mail journeys, after IR-01 is resolved (research R12 lists safe options).
- T056: screen-reader and forced-colours checks.
- T057: verified PSGC reference (quickstart §F) and manual acceptance (quickstart §E). Until the reference is installed,
  Face-to-face services can be drafted but not published.
- The Feature 004 migration on `brightpath_dev`, applied by the owner (quickstart §E, step 0).

Before public release: IR-02, IR-03, PR4-1 to PR4-5, the update of the packages above, the geographic maintenance duty of
FR-067, and every open prerequisite in the `closure.md` of Features 001 to 003. None is resolved by this feature.
