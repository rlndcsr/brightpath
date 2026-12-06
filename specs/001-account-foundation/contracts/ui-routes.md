# UI Contract: Routes and User-Facing Behaviour

This phase exposes no API. Its external interface is the set of public routes and the behaviour visible on them.
Later stages replace the placeholder notices with real calls to the Laravel REST API, whose contract will be
specified separately.

## Routes

| URL | Group / layout | Title | Status |
|---|---|---|---|
| `/signup` | `(auth)`: standalone | "Sign Up · BrightPath" | Replaces the "coming soon" placeholder |
| `/login` | `(auth)`: standalone | "Sign In · BrightPath" | Replaces the "coming soon" placeholder |
| `/forgot-password` | `(site)`: header and footer | "Forgot Password · BrightPath" | New placeholder |
| `/terms` | `(site)` | "Terms of Service · BrightPath" | New placeholder |
| `/privacy` | `(site)` | "Privacy Notice · BrightPath" | New placeholder |
| `/`, `/tutors`, `/tutors/[id]`, `/how-it-works`, `/resources`, `/become-a-tutor` | `(site)` | Unchanged | Moved into a route group only; URLs unchanged |

## Navigation links

| From | Link | To |
|---|---|---|
| Site header (desktop and mobile menu), footer | "Sign In" (was "Log In") | `/login` |
| Site header (desktop and mobile menu), footer | "Sign Up" | `/signup` |
| Auth pages | Logo, "Back to home" | `/` |
| `/signup` | "Already have an account? Sign in" | `/login` |
| `/login` | "New to BrightPath? Create an account" | `/signup` |
| `/login` | "Forgot password?" | `/forgot-password` |
| `/signup` checkbox label | "Terms of Service", "Privacy Notice" | `/terms`, `/privacy` |
| `/forgot-password` | "Back to Sign In", "Back to Home" | `/login`, `/` |
| `/terms`, `/privacy` | "Back to Sign Up", "Back to Home" | `/signup`, `/` |

## Placeholder notices (`role="status"`)

| Trigger | Message |
|---|---|
| Valid Sign Up submit | "Account creation isn't available yet. BrightPath accounts aren't connected in this preview, so nothing you entered was sent or saved." |
| Valid Sign In submit | "Sign-in isn't available yet. BrightPath accounts aren't connected in this preview, so nothing you entered was sent or saved." |
| Continue with Google (either page) | "Google sign-in isn't available yet. Nothing was sent to Google." |

Field error messages are listed in [data-model.md](../data-model.md).

## Guarantees (testable)

- No network request, storage write, URL change, or console output results from form interaction (FR-025).
- No success, signed-in, or redirect state exists (FR-021).
- Every control is reachable by keyboard, and every input has a visible label and an identified purpose
  (FR-026, FR-034).
