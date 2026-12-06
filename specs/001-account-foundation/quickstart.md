# Quickstart and Manual Verification Script

**Feature**: `001-account-foundation` (frontend phase). This file is the manual verification script required by
TR-003. Record each check as **Pass**, **Fail**, or **Manual verification required**.

## Run

From `frontend/`:

| Step | Command | Expected |
|---|---|---|
| Lint | `npm run lint` | No errors (TR-001) |
| Type check | `npx tsc --noEmit` | No errors (TR-001) |
| Build | `npm run build` | Succeeds. `/login`, `/signup`, `/forgot-password`, `/terms`, `/privacy` and all existing routes are listed (TR-002) |
| Serve | `npm run dev`, then open http://localhost:3000 | Pages load |

`npm run dev` may re-add its block to `frontend/AGENTS.md`. Report that rather than reverting it.

**Before implementation starts**, capture screenshots of `/`, `/tutors`, and `/how-it-works` at 375 and 1440
pixels wide. They are the regression baseline for TR-006.

## A. Sign Up (`/signup`): US1, FR-001–FR-005, FR-009–FR-021

| # | Action | Expected |
|---|---|---|
| A1 | Load the page | Logo, heading, lead, Google button, "or", the five labelled fields, the Terms/Privacy checkbox with its demo hint, Create Account, the Sign In prompt, and Back to home are all present. No site header or footer. No role, date-of-birth, or phone field. |
| A2 | Press Create Account on an empty form | All five fields and the checkbox show specific errors. Focus is on First Name. No notice appears. |
| A3 | Type "   " (spaces) in First Name, then Tab away | "Enter your first name." |
| A4 | Enter `María José`, `Dela Cruz`, `O'Neil`, `Sto. Tomas`, `Ñino` as names | All accepted |
| A5 | Paste a 101-character name | Capped at 100 characters. The layout stays intact. |
| A6 | Email `maria@`, then `maria.example.com`, then `maria@example.`, then Tab away | Format error each time |
| A7 | Email `  maria@example.com  ` | Accepted (trimmed) |
| A8 | Email of 254 characters, then try a 255th | 254 accepted. The 255th character cannot be typed. |
| A9 | Password `a`, Confirm `a` | No length or strength error. No password-rule hint is shown anywhere. |
| A10 | Password `abc`, Confirm `abd`, then Tab away | "Passwords don't match." |
| A11 | With the A10 error showing, change Password to `abd` | The mismatch error clears without resubmitting |
| A12 | Toggle visibility on Password | The text is readable. The toggle's name changes to "Hide password". The value is unchanged. Confirm Password stays hidden. |
| A13 | Toggle Confirm Password | It toggles independently |
| A14 | Fill everything validly and press Create Account | The account-creation notice appears below the button and is announced. Values remain. No redirect and no success wording. |
| A15 | Press Create Account three more times | One notice, no duplicates |
| A16 | Press Continue with Google | The Google notice appears below the Google button. No popup or redirect. The form notice is cleared. |
| A17 | Activate the Terms of Service and Privacy Notice links | `/terms` and `/privacy` open with the standard header and footer and "not yet published" text |
| A18 | Fill the form with browser autofill or a password manager | Autofilled values validate the same as typed ones |

## B. Sign In (`/login`): US2, FR-006–FR-008, FR-012, FR-019–FR-022

| # | Action | Expected |
|---|---|---|
| B1 | Load the page | Logo, heading, lead, Google button, "or", Email, Password with toggle, Remember me, Forgot password?, Sign In, the Sign Up prompt, and Back to home are present. No header or footer. |
| B2 | Press Sign In on an empty form | Both fields show errors. Focus is on Email. |
| B3 | Email `maria@`, then Tab away | Format error |
| B4 | Valid email, Password `x`, press Sign In | The sign-in notice appears. No length rule. Values remain. |
| B5 | Tick Remember me and submit again | The same notice appears. Nothing is stored (see E). |
| B6 | Press Continue with Google | The Google notice appears. No popup or redirect. |
| B7 | Press Forgot password? | `/forgot-password` opens, saying password reset isn't available, with Back to Sign In and Back to Home |

## C. Navigation and regression: US3, FR-031, TR-006

| # | Action | Expected |
|---|---|---|
| C1 | Desktop header: Sign In, then Sign Up | They open `/login` and `/signup`. The labels read "Sign In" and "Sign Up". |
| C2 | Mobile menu (375px): Sign In, then Sign Up | The correct pages open and the menu is gone |
| C3 | Footer links | "Sign In" opens `/login` and "Sign Up" opens `/signup` |
| C4 | Switch prompts on both auth pages | They cross-link correctly |
| C5 | Logo and Back to home on the auth pages | They open `/` |
| C6 | Browser back and forward across `/`, `/login`, `/signup`, `/forgot-password` | No errors. Password fields are hidden on return. |
| C7 | Visit every existing URL (`/`, `/tutors`, `/tutors/<id>`, `/how-it-works`, `/resources`, `/become-a-tutor`) | All resolve. Screenshots match the baseline apart from "Log In" now reading "Sign In". |

## D. Responsive and accessibility: TR-004, TR-005, FR-032–FR-038

| # | Check | Expected |
|---|---|---|
| D1 | Widths 320, 375, 768, 1024, 1280, 1440 on all five new pages | No horizontal scroll, clipping, or overlap. The panel appears only at 1024px and above. On narrower widths the form comes first. |
| D2 | 200% zoom at 1280px | Content reflows and stays usable |
| D3 | Keyboard only: Tab through each auth page | Focus order is skip link, logo, back link, Google, the fields (each toggle right after its field), the checkbox and its links, submit, then the switch link. Focus is visible on every element. Enter submits. Space toggles the checkboxes and visibility toggles. |
| D4 | Screen reader (NVDA or Narrator) | Labels are read. Errors are read when a field gains focus. Notices are announced. Toggle names change. The decorative owl and clouds are not read. |
| D5 | Contrast (DevTools or an equivalent checker) | Text is at least 4.5:1, including placeholders and errors. Field borders, the focus ring, checkboxes, and icons are at least 3:1. |
| D6 | OS "reduce motion" on | No entrance animation |
| D7 | Document titles | Each new page has the title listed in [contracts/ui-routes.md](contracts/ui-routes.md) |
| D8 | Target size | Every control is at least 24×24 px. Inputs and buttons are about 44–48 px tall. |

## E. Privacy: TR-007, FR-025, SC-002

| # | Check | Expected |
|---|---|---|
| E1 | DevTools Network tab (Preserve log) during A2–A16 and B2–B6 | Zero requests caused by form interaction or the Google button |
| E2 | DevTools Application tab: Local Storage, Session Storage, Cookies, IndexedDB | No form values or flags written |
| E3 | Address bar after every submit | The URL is unchanged, with no query string |
| E4 | Console | No form values logged |
| E5 | JavaScript disabled, then load `/signup` and `/login` | The page is readable. Submit is disabled and the `<noscript>` note is visible. Pressing Enter in a field does not submit. No request is made (FR-039). |
| E6 | Inspect the rendered HTML of both forms | No `<input>` has a `name` attribute. Each form has `method="post"`. Every non-submit button is `type="button"`. (FR-039) |
