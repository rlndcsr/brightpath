# UI Contract: Coach Routes and Workspace Behaviour (Feature 002)

**Status**: approved design (D-TECH.6, 2026-12-11), with the review corrections (M-7, M-8, M-9, B-1, M-1), aligned
with the D-TECH.11 clarification of FR-108 and FR-045 (2026-12-11).
**Spec**: FR-014, FR-042 to FR-087, FR-100, FR-101, FR-108, US1 to US9.
**API**: [coach-api.md](coach-api.md). **Feature 001 baseline**: `specs/001-account-foundation/contracts/ui-routes.md`,
superseded only as recorded in the spec's "Feature 001 Contract Supersession". **Research**:
[../research.md](../research.md) R20.

The CEO-approved visual direction of `ff079d7` is preserved (FR-014, FR-100). The changes below are behavioural,
except for the new profile page, the modal, dialogs and status panels, which reuse the existing visual language.

## 1. Route categories (FR-071)

| Category | Route | Group and layout | Guard |
|---|---|---|---|
| Public Coach informational page | `/become-a-coach` | `(site)` | None. Guests see Sign In and Sign Up. Signed-in users see one action leading to their Coach entry (FR-073). Shows no Coach, draft or account data |
| Protected onboarding | `/coach/onboarding` | `(dashboard)` → `DashboardShell` → `RequireAuth` | Guests → `/login`. Then `CoachGate` |
| Protected workspace and management | `/coach/dashboard`, `/coach/profile` **(new)** | same | Guests → `/login`. Then `CoachGate` |

- The existing `/coach/*` routes are preserved (I-4).
- `/coach/profile` is **added** for the dedicated professional profile view, the edit modal and lifecycle management
  (FR-043, FR-044, FR-086; TD-19). It replaces the prototype's "My Coach Profile → onboarding wizard" behaviour.
- No route is removed or renamed.

## 2. Backend-confirmed entry (`CoachGate`, FR-073, FR-076)

`CoachGate` reads `GET /api/v1/coach` (through `CoachStatusProvider`) and renders the page only if the page matches
the entry for the state. Otherwise it redirects with `forceNavigate()` (§3.1) and renders nothing private meanwhile.

| `state` (API) | Entry route | What the user sees there |
|---|---|---|
| `none` | `/coach/onboarding` | Onboarding introduction ("Get started" creates the draft). No lifecycle status is shown: the account has no Coach profile |
| `draft` | `/coach/onboarding` | Resume at `resume_step`. No lifecycle status is shown |
| `active`, `paused` | `/coach/dashboard` | Coach Dashboard (paused status shown when `paused`) |
| `ineligible` | `/coach/profile` | Read-only profile and status panel: "Coach features are currently unavailable", with no claim of pause, deactivation or suspension (FR-087). Pause (Active only) and Deactivate offered |
| `deactivated` | `/coach/profile` | Read-only profile, status panel, Reactivate (enabled only when `capabilities.reactivate`) |
| `suspended` | `/coach/profile` | Read-only profile and photo, "Suspended" status, the generic explanation from `status_explanation` ("Your Coach participation is restricted. Some Coach features are unavailable.") and the list of unavailable capabilities. **Nothing else** (FR-090) |

**Allowed page per state**:

- `/coach/onboarding`: `none`, `draft`.
- `/coach/dashboard`: `active`, `paused`.
- `/coach/profile`: every state with a Coach profile.

An Active or Paused Coach with eligibility may open `/coach/profile` directly. That is where editing and lifecycle
controls live.

### 2.1 Interim delivery (Increments 2 and 3)

US3 is delivered partially in Increment 2 and completed in Increments 3 and 4 (spec "Delivery increments"). The
interim behaviour below never grants a capability the backend has not confirmed and never routes to a page that does
not yet exist:

- **Increment 2 (`/coach/profile` does not exist yet)**:
  - `none` and `draft` enter `/coach/onboarding` as in §2.
  - `active` and `paused` reach an interim `/coach/dashboard` built only from `CoachStatusProvider`. It shows the
    read-only name and the backend-confirmed Active or Paused status. Completeness, the checklist, verification and
    the four metrics show honest "Coming soon" placeholders, with no number, no badge and no `GET /dashboard` call
    (FR-077; SC-006).
  - `deactivated`, `suspended` and `ineligible` are **not redirected**. `CoachGate` renders an interim status panel
    in place. It shows only the status and the generic explanation (for `suspended`, only the FR-090 allowlist), and
    a link to `/home`. It offers no edit, photo, lifecycle, Dashboard or onboarding action.
  - The prototype's in-memory Coach workspace is removed only after every consumer has been migrated to
    `CoachStatusProvider`.
- **Increment 3**: `/coach/profile` exists. `CoachGate` redirects `deactivated`, `suspended` and `ineligible` there
  as in §2. The interim status panel is reused on that page. The interim dashboard is replaced by the real Dashboard
  (`GET /dashboard`).
- **Increment 4**: the status panel is completed (Reactivate, the Ineligible Pause and Deactivate actions, and the
  suspended capability list), giving the full §2 table.

**Loading and error states**:

- Loading: a skeleton.
- Error: the existing "We couldn't check your account" card pattern, with a retry, and no redirect.
- Session expiry: the Feature 001 handling (FR-078), through `forceNavigate()`.

## 3. Navigation, switcher and entry points (FR-071 to FR-075)

Every application-controlled link below is a `GuardedLink` (§3.1).

- **Workspace switcher**: "Coach" → `/coach/dashboard`, after which `CoachGate` routes by state. "Learner" → `/home`.
  The current workspace is identified accessibly (`aria-current`).
- **Coach sidebar**:
  - Overview → `/coach/dashboard`; My Coach Profile → `/coach/profile`;
  - Services, Bookings, Availability, Messages and Earnings stay Coming soon placeholders (FR-077);
  - the items shown depend on `capabilities`;
  - unavailable items are never offered as working links (FR-075).
- **Learner sidebar "Become a Coach"**: shown only for the `none` and `draft` states, leading to `/coach/onboarding`
  (supersession row 2).
- **`/home` Become a Coach card**: "Become a Coach" for `none`, "Continue Coach setup" for `draft`, and "Go to Coach
  workspace" otherwise (supersession row 3).
- **Mode detection** uses `CoachStatusProvider` state, never an in-memory "completed" flag.

### 3.1 Unsaved-changes protection for application-controlled navigation (FR-108, FR-045; M-7, D-TECH.11)

One mechanism, the `NavigationBlocker` context, holds the dirty state and the pending destination. A page or the
editor registers as dirty while it holds unsaved input. Application-controlled navigation, as FR-108 defines it, is
every surface in the table below except the forced redirects and the browser-controlled rows.

- `GuardedLink`: `next/link` with `onNavigate`, which calls `preventDefault()` while dirty and opens the
  `UnsavedChangesDialog`.
- `guardedNavigate(action)`: wraps every programmatic navigation initiated by a user action. It runs the action at once
  when nothing is dirty, and otherwise opens the same dialog first.
- `forceNavigate(href)`: for forced redirects. It clears the dirty state and navigates without a dialog.

**The dialog** offers:

- **Stay**: cancels; the user keeps their input;
- **Leave without saving**: discards only the unsaved changes and continues;
- **Save and exit**: saves, then continues to the destination. If the save fails, the user stays with their input
  and a failure message.

No dialog appears when nothing is unsaved.

| Surface | Covered by |
|---|---|
| Dashboard shell logo | `GuardedLink` |
| Sidebar items (Learner and Coach) | `GuardedLink` |
| Workspace switcher | `GuardedLink` |
| Account menu: Dashboard, My Profile | `GuardedLink` |
| Sign Out (a button) | `guardedNavigate()` around the whole sign-out. Leave without saving signs out at once. Save and exit saves first and signs out only after a confirmed save |
| In-page links: My Profile in onboarding step 1, Dashboard and Home cards, the Paused banner link | `GuardedLink` |
| Programmatic navigation after user actions | Save and exit, "Go to dashboard" and the post-activation redirect save first and then clear the dirty state, so they never prompt. Any other user-initiated navigation uses `guardedNavigate()` |
| Profile modal dismissal (Escape, backdrop, Cancel, close button) | The modal's own confirmation (§6.1) |
| Forced redirects: session expired (401), account no longer active (403), `CoachGate` after a 403 or a state change | `forceNavigate()`: **never blocked or delayed**, and no unsaved-changes dialog (FR-108, security precedence). The unsaved input is discarded with the unmounted page; it is held in no Web Storage, so it is not retained or shown again, including after signing in again. Saved draft and profile information is intact on the backend. If a refreshed state no longer permits profile editing while the editor is open on `/coach/profile`, the editor closes without its confirmation and discards its input the same way |
| Reload, tab or window close, address bar entry, external navigation | `beforeunload`, registered only while dirty (§3.2) |
| Browser Back and Forward | §3.2 |

**Code rule**: inside the dashboard shell, the account menu, `SignOutButton` and `src/components/coach`, every
`next/link` is a `GuardedLink`, and every `router.push` or `router.replace` goes through `guardedNavigate()` or
`forceNavigate()`. `RequireAuth` uses `forceNavigate()`.

### 3.2 Browser-controlled navigation (M-8, D-TECH.11)

FR-108 requires appropriate, supported best-effort protection here, with no guaranteed dialog or warning. This is
the supported behaviour, documented rather than hidden:

| Navigation | Behaviour with unsaved changes |
|---|---|
| Reload, tab or window close | `beforeunload` asks the browser for its native warning. Whether it appears is browser-dependent (Chromium, for example, shows it only after the user has interacted with the page), and its wording cannot be customized. No three-choice dialog is possible |
| Address bar entry, external links | Same as reload |
| Browser Back or Forward **leaving the application** (another site, or a full page load) | Same as reload |
| Browser Back or Forward **between client-side routes** | **No dialog and no native warning.** The App Router handles history navigation itself, `onNavigate` does not run for it, and no page unload occurs. The unsaved input on the page is lost; saved draft and profile information is intact. The onboarding steps share one route, so Back from any step leaves onboarding |

- History manipulation (sentinel history entries or `popstate` interception) is **not** used. It conflicts with the
  App Router's own history state and is fragile.
- **Consistency with FR-108 and FR-045** (as clarified by D-TECH.11): every application-controlled surface has the
  dialog; reload, closure and navigation away from the application request the native warning through
  `beforeunload`; browser Back and Forward between application pages MAY proceed without a dialog or warning, which
  FR-108 now states explicitly; saved backend information stays intact; history is not manipulated (research R20).
- Browser verification (quickstart J2, J4) records the actual behaviour for each row of this table.

## 4. Onboarding (`/coach/onboarding`; US1, US2)

| Element | Behaviour |
|---|---|
| Introduction | "Get started" → `POST /onboarding-draft` → step 1 |
| Steps | 1 Profile (read-only account name, photo, headline, introduction, languages); 2 Expertise (learning areas, suggested and custom skills); 3 Experience (optional fields, up to 3 links); 4 Review |
| Continue | `PATCH` with `advance: true`. The step advances only after a 200. On 422 the user stays with their input, the errors are focused and announced, and nothing is saved (FR-029) |
| Back (in-wizard button) | Moves back, keeps the in-form values in memory, no request, no validation (FR-030). This is the wizard's button, not the browser's Back (§3.2) |
| Save and exit | `PATCH` without `advance`. "Saved" appears only after a 200 (FR-036). Then leave to `/home` |
| Unsaved-changes dialog | §3.1 for every application-controlled navigation. A failed Save and exit keeps the user on the step with a failure message |
| Browser-controlled navigation | §3.2 |
| Discard draft | Confirmation dialog → `POST /discard` → introduction state (FR-034). Any staged photo is retired by the backend |
| Review | Every section is shown, each with an Edit link to its step (FR-024). Self-reported labels on education, certifications, experience and links (FR-023) |
| Activate | Enabled only when `activation.available` is true. Otherwise the button is not rendered as enabled, and an honest explanation is shown: "Coach activation isn't available yet. Your draft is saved and you can keep editing it." Draft save, resume, edit and discard stay available (FR-013). On 201 → `/coach/dashboard` |
| Draft progress | Shown only if `progress` is present, labelled "Draft progress" (FR-070) |
| Limits shown | The spec limits (headline 5 to 80, introduction 40 to 600, skills 2 to 50 each, 1 to 12, experience 1,000, education 500, certifications 500, links 3 × 2,048), replacing the prototype's limits. Counters count code points after NFC normalization and trimming |
| Conflict (409, stale) | "This draft was changed in another tab or device." Keep the input; offer **Load latest version** (FR-035) |
| Draft gone (404) | The draft was discarded or activated elsewhere. Refresh `GET /coach` and follow `CoachGate`; the in-memory input is not saved |

The prototype's "Complete setup" fake completion, its in-memory `completed` flag, and the "Welcome to your Coach
workspace" message shown without a backend save are removed.

## 5. Coach Dashboard (`/coach/dashboard`; US6)

- **Profile summary card**: name (read-only), headline, up to 5 skills, photo or initials, completeness with a
  progressbar (text plus percentage, not colour alone; FR-068), and the next suggestion.
- **Readiness checklist** from `checklist`: item 1 shows Complete; items 2 to 4 show "Coming soon" and are never shown
  complete.
- **Verification panel** (new, private): four rows, for example "Identity verification — Coming soon". No badge
  (FR-095, FR-096).
- **Metrics**: Active Services, Upcoming Sessions, Booking Requests and Total Earnings show **Coming soon**. The
  prototype's `0` and `₱0.00` are removed (OD-4c).
- **Paused**: a status banner "Your Coach participation is paused", with a link (`GuardedLink`) to the lifecycle
  section on `/coach/profile`.

## 6. Professional profile (`/coach/profile`; US4, US5, US7, US8, US9)

- **View**: all saved fields, the photo or initials, and a lifecycle status panel with a plain-language explanation
  (FR-087).
- **Edit** (when `capabilities.edit_profile` is true):
  - an Edit button opens a **modal**. Full screen below the small breakpoint is acceptable (FR-044);
  - Save and Cancel are explicit (FR-045);
  - Save submits once (repeated activation is ignored) and shows a submitting state;
  - success: close, announce "Profile saved." and refresh the view and completeness from the response (FR-048);
  - 422: keep the modal open, show field errors and keep the input;
  - 409 (stale revision): "Your profile was changed elsewhere", keep the input, **Load latest version**;
  - 409 (photo): "This photo can't be used. Upload it again." Keep the other input and clear the photo selection;
  - 403: close the editor without the unsaved-changes confirmation, discard the unsaved input, refresh `GET /coach`,
    and say the change couldn't be saved, with no restriction details (US4 scenario 11; §6.1, "Edit permission
    revoked").
- **Read-only modes** (`deactivated`, `suspended`, `ineligible`): no Edit button; the photo is still shown.

### 6.1 Native dialog safeguards (FR-045, FR-051; M-9)

The editor is a native `<dialog>` opened with `showModal()`. Intercepting one `cancel` event does **not** guarantee
the dialog stays open: under the HTML close-watcher rules, `cancel` is not cancellable if there has been no user
activation since the dialog opened or since the last cancel, so a repeated Escape can close it. The design is:

| Situation | Behaviour |
|---|---|
| Escape, nothing unsaved | The dialog closes; focus returns to the Edit button |
| Escape, unsaved changes | The `cancel` handler calls `preventDefault()` and opens the confirmation. Where supported, `closedby="none"` is also set as a progressive enhancement, not a guarantee |
| Repeated Escape, or any other unexpected closure, with unsaved changes | The `close` handler sees that the close was not initiated by Save or by a confirmed discard, **immediately re-opens** the editor with `showModal()` and shows the confirmation. The edit state lives in the React component, which stays mounted, so no input is lost |
| Backdrop click | A native modal dialog does not close on a backdrop click by itself. A click whose target is the `<dialog>` element outside its content box is treated as a dismissal request: it closes when nothing is unsaved, and otherwise asks for confirmation |
| Cancel button or close button | Same as a backdrop click |
| Confirmation dialog | A second native modal dialog on top (top layer). It has a label, a description of the consequence, initial focus on "Keep editing" (the least destructive choice) and "Discard changes". "Keep editing" returns to the editor with focus restored inside it. "Discard changes" closes both, discards the unsaved input and any staged photo, and returns focus to the Edit button |
| Focus | `showModal()` moves focus inside and makes the page inert; Tab and Shift+Tab stay within the dialog (browsers may let focus reach their own interface, which is native behaviour). On the final close, focus returns to the Edit button (FR-051) |
| Keyboard | Every control is reachable and operable by keyboard; Enter does not submit from multi-line fields |
| Navigation while open | The editor registers as dirty with the `NavigationBlocker` (§3.1) |
| Edit permission revoked (developer-approved 2026-12-11; FR-108 security precedence, FR-079) | Triggered only by an authoritative backend signal: a 403 on Save, or a refreshed `GET /coach` whose `capabilities.edit_profile` is false (for example after a restriction, loss of eligibility or deactivation in another session). The editor and any open confirmation close **without** the unsaved-changes confirmation, the unsaved input is discarded and is not retained or shown again, and the dirty registration is cleared. Saved backend information is unchanged. The page then shows the read-only mode for the refreshed state, with no restriction details. A client-side guess never triggers this |

Browser verification (quickstart J4) covers a single Escape, repeated Escape with no interaction in between, a
backdrop click with and without changes, focus containment and return, announcements, and edit-permission
revocation.

### 6.2 Professional photo (in the modal and in onboarding step 1; B-1)

- Immediate client checks for type and size, and a local preview through an object URL.
- **Upload to staging on selection**, to get the authoritative server validation. The account holds **at most one
  staged photo**: a new upload replaces the previous unused one. The saved photo is unchanged until Save.
- **Save** sends the staged `photo_id`; the backend attaches it and retires any other staged photo.
- **Cancel, or discarding the changes**, calls `POST /photos/{id}/discard` for the staged photo. A 404 or 409 response
  is ignored (the photo was already superseded or retired). The saved photo is unchanged.
- **Replacing the selection** before Save uploads the new file; the backend supersedes the previous staged photo.
- An upload that returns 409 ("This photo can't be used. Upload it again.") was superseded by a newer upload, for
  example from another tab. The selection is cleared and the user can choose again.
- **Remove** sets `photo_id: null` on Save.
- The initials fallback appears when there is no photo.
- Object URLs are revoked on replacement, cancel, unmount and account change (FR-063).

### 6.3 Lifecycle section (US7; M-1)

- Pause, Resume, Deactivate and Reactivate buttons are rendered per `capabilities`.
- Each opens a confirmation dialog stating the consequences (FR-080). Cancelling does nothing.
- Confirming sends the request:
  - Pause, Resume and Reactivate send `{ "status_revision": n }`, taken from the latest `GET /coach` response;
  - Deactivate sends `{}`.
- On success the status is refreshed from the response.
- A 409 or 403 refreshes the status and shows "Your Coach status changed. Review it and try again."

## 7. Account name

The account name is shown read-only (first and last name from My Profile), with a link (`GuardedLink`) to My Profile
for changes (FR-005; TD-13). When names are empty, the initials fallback renders without errors.

## 8. Accessibility and responsive obligations (TR-020, SC-009)

- No horizontal overflow at 320, 375, 768, 1024 and 1440 px.
- Keyboard-only operation with visible focus.
- Errors associated with their fields (`aria-describedby`) and summarized.
- Status changes announced through a polite live region.
- Dialogs labelled; their initial focus is the least destructive action.
- Progress conveyed as text as well as visually.
- WCAG 2.2 AA is targeted, not claimed.
