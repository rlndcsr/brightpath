# UI Contract: Coach Services (Feature 004)

Routes are signed-in only and `noindex`. None depends on `BRIGHTPATH_MARKETPLACE_PROTOTYPE`.

| Route | Title | Coach states |
|---|---|---|
| `/coach/services` | My Services | Every state with a profile; read-only without `manage_services` |
| `/coach/services/new` | Create a service | `manage_services`; otherwise an explanation |
| `/coach/services/[id]` | Service preview | Every state with a profile |
| `/coach/services/[id]/edit` | Edit service | `manage_services` and an editable service; otherwise an explanation |

`none` and `draft` go to `/coach/onboarding`, as elsewhere. A missing or foreign service shows "Service not found", and the
document title changes to it.

## My Services

- Status tabs with counts, title search, result count, pages, and one card per service: status, title, area, format,
  duration, price, availability line, actions.
- Loading skeleton; first-time empty state; no-result state with Clear search; error with Try again. No number is shown
  while loading or after a failure.
- A one-line statement that Learners cannot find or book services yet.

## Editor

- Sections: Basic information, Learning experience, Session details, Pricing. One component for create and edit.
- Actions: Save Draft (new, Draft) or Save Changes (Published, Unpublished); Preview; Publish or Republish when permitted;
  Cancel. Saving and previewing ask no confirmation; publishing does.
- After a save the Coach stays in the editor. After publishing the saved preview opens with the confirmation.
- Errors: a focused summary with links, and a message on each field. Input is never cleared by a failure.
- Conflict: "This service was changed somewhere else", with Load latest version, which asks before it discards unsaved
  input. A service archived elsewhere is reported as read-only, with a link to view it.
- If the Coach loses `manage_services` while the editor is open, the editor and its input stay; the save is refused and the
  limit is explained.
- A failure without a clear answer (no response, or a 5xx) says that the result could not be confirmed, never that nothing
  changed. Nothing is repeated automatically. The list and the saved preview read the current state again.
- A skill that was typed but not added counts as an unsaved change and survives a preview. Saving and publishing are refused
  with a message on the field until it is added or cleared.
- With no location to choose from, the message names what can be done (choose Online, or keep the service unpublished), and
  its link leads to an enabled control. A list that failed to load is an error with Try again, never an empty list.
- Unsaved changes use the existing `NavigationBlocker`. While a save is in flight, its dialog says so and offers Stay and
  Leave now instead of discarding or saving again:
  - It continues to the chosen page when the save finishes. If the save fails, the Coach stays, with the input and focus on
    the explanation. If newer input was typed meanwhile, the usual question follows.
  - Leave now leaves at once and says that the save may still go through, and that input entered since it was sent is lost.
  - A late answer never brings the Coach back to the editor and never replaces input typed after the save was sent.
  - The fields are locked while the editor is being replaced by the saved service or by the latest version.
  - Browser Back between pages of the application is still not intercepted (F002 D-TECH.11).

## Preview

Editor preview (unsaved input) and saved preview share one view. Each is labelled, shows the Coach's name, headline and photo
from the Coach profile, marks missing items, flags an outdated learning area or location, and has no booking action.

## Confirmations

Publish, Republish, Unpublish and Archive use `ConfirmDialog`; Archive says that it cannot be undone.

## Dashboard and navigation

My Services is a real navigation item when `view_services`. Create a Service opens `/coach/services/new` when
`manage_services`. Published Services shows the loaded count, or "Not available" after a failure.
