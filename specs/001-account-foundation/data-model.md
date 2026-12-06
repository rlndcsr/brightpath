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
