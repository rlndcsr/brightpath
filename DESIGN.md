# BrightPath — Design System

Visual design guidance for `frontend/`. It records the system as implemented (owner-approved UI refinement,
2026-12-22); the source of truth for values is `frontend/src/app/globals.css` (`@theme` and `@layer components`).

It sits below the constitution, approved feature specifications, security and privacy requirements, and accessibility
requirements (CLAUDE.md §1). Where this guide and an approved spec disagree, the spec wins and the conflict is
reported. Changing the brand, the palette or the type families needs owner approval.

## 1. Personality and principles

Warm, trustworthy and calm: a Philippine learning marketplace, not a fintech dashboard or a toy.

- **Honest.** Nothing pretends to exist. Unbuilt features say "Coming soon"; no sample ratings, counts, badges or
  earnings in product UI. Self-reported Coach details are labelled *self-reported*.
- **Quiet chrome, clear content.** Navigation and frames stay neutral; colour and serif type are spent on the content.
- **One system.** One button family, one panel style, one input style, one radius scale. No per-screen variants.
- **Flat grouping.** Group with spacing, hairline dividers and headings before adding boxes. At most two boxes deep.
- **One brand moment per screen.** The navy band with the gold first name (Learner Home, Coach Dashboard) is the
  signature; other screens stay plain.

## 2. Colour

Brand: **navy** `#1b2550`, **sun** (gold) `#f6c453`, **sky** `#8fd3f4` / **sky-pale** `#d6effb`.

| Role | Token | Use |
|---|---|---|
| Primary text, primary action | `navy` | Headings, body on white, primary buttons, focus outline |
| Secondary text | `ink` `#44526e` | Descriptions, labels, muted tags (7.8:1 on white) |
| Page background | `paper` (public), `canvas` (workspace) | Never for text |
| Highlight | `sun` | The gold first name, avatar rings, step numerals, the paused dot. Decorative only, never text on white |
| Information | `sky-pale`, `sky` | Info notices, active navigation, the Coach invitation |
| Error | `error` `#b3243b` | Error text and borders, destructive actions (6.5:1) |
| Success | `success` `#1d7a5f` | "Complete" and "Active" text (`mint` is decorative only) |
| Warning | `warning` `#8a5a00` | Paused notice icon and text (`sun` is decorative only) |
| Secondary decorative | `muted`, `mint`, `peach`, `rose` | Illustrations only; `muted` is not body text |

- Use opacity variants of navy for hairlines (`navy/[0.07]` to `navy/15`) and tints (`navy/5`).
- **No lavender or violet in product UI.** The `lavender` tokens remain only for the approved auth-panel art, whose
  refinement is deferred.

## 3. Typography

Headings: **Newsreader** (`font-serif`). Text and UI: **Hanken Grotesk** (`font-sans`). Loaded with `next/font`.

| Level | Style |
|---|---|
| Page title (h1) | serif, 34px mobile / 40px desktop, tight leading |
| Section title (h2) | serif, 22px |
| Sub-heading (h3), labels | sans, 14px, semibold, navy |
| Body | sans, 15–16px, `ink` or navy, leading ~1.6, prose capped near 68ch |
| Small / meta | sans, 13px; 12px only inside tags |

- Emphasis in headings is italic serif (`<em>`), in `sun` on navy bands.
- Sentence case everywhere. **No uppercase eyebrow or kicker labels** above headings.

## 4. Spacing and layout

- Tailwind's 4px scale. Panels `p-6 sm:p-7`; section gaps `gap-6`–`gap-8`.
- Workspace frame: max width 1440px, gutters `px-4 sm:px-6 lg:px-8`. Two-column pages collapse to one below `lg`;
  side panels may be `lg:sticky lg:top-24`.
- Grids use `items-start`, so panels keep their natural height.
- Minimum supported width 320px, with no horizontal page scrolling; content must reflow at 200% zoom.

## 5. Radius

| Token | Value | Use |
|---|---|---|
| `--radius-sm` | 6px | Tooltips, small inline controls |
| `--radius-md` | 10px | Buttons, inputs, menu items, nav rows (`rounded-lg`/`rounded-[10px]`) |
| `--radius-lg` | 16px | Panels (`.surface`), notices (`rounded-xl` / `rounded-2xl`), dialogs |
| `--radius-xl` | 20px | Navy brand bands |
| full | 9999px | **Only** tags, toggle chips, the workspace switcher, avatars, the public `.pill-pair` |

## 6. Buttons and action hierarchy

Always `btn` plus one role. Minimum height 44px (`btn-sm`: 36px, only beside dense content).

| Class | Role |
|---|---|
| `btn-primary` | The one main action in a region (navy) |
| `btn-secondary` | Alternatives, Cancel (white, navy/18 border) |
| `btn-ghost` | Low-emphasis inline actions (Edit, Remove, Discard draft) |
| `btn-danger` | Opens a destructive flow (white, red text and border) |
| `btn-danger-solid` | Confirms the destructive action, inside the confirmation dialog only |
| `btn-on-dark` | Secondary action on a navy band |

- At most one primary per region; the main action comes first in reading order.
- Unavailable features use a disabled control or a quiet "Coming soon" tag, never a working-looking button.
- Destructive actions always go through `ConfirmDialog`, with initial focus on the least destructive choice.

## 7. Inputs and forms

- `.field` for every text input, search field, textarea and select: 1px navy/55 border (3.55:1), 10px radius,
  `aria-invalid="true"` turns it red. Height `h-11`/`h-12`. Focus is a single indicator: the border thickens to 2px
  navy (red when invalid) with an inset shadow, so nothing shifts. Fields get no outer outline, halo or second ring;
  their outline stays transparent so forced-colours mode still paints one. No per-component focus rings on fields.
- Visible label above every field; hints below in 13px `ink`; errors in `error` text tied with `aria-describedby`.
- Checkboxes use the native control (`accent-color` is navy). Choice chips are pills with a border; selected chips are
  navy-filled.
- Keep existing validation, error messages and focus management. Styling never changes them.

## 8. Panels and grouping

- `.surface` is the only panel: white, 1px navy/9 hairline, 16px radius, near-flat shadow.
- Inside a panel, group with `divide-y`, headings and spacing, not nested cards.
- Notices are tinted, bordered `rounded-xl` blocks: info `sky-pale` + `sky`, success `mint` tints with `success`
  text, warning `sun-soft` + `sun` with `warning` icon, error white with `error` border.
- Metric or category sets use one hairline tile grid (`surface grid gap-px`), not a card per item.

## 9. Tags and status

- `.tag` (navy/5 fill) for subjects and skills; `.tag-muted` (outline) for "Coming soon" and *self-reported*.
- Status: a small coloured dot plus the word (`Active`, `Paused`, …). Colour never carries the meaning alone.
- "Complete" uses `success` text on `success/10`. One status label per item.

## 10. Navigation and shell

- Header: logo, search placeholder (marked "Coming soon"), message and notification placeholders, account menu.
- Workspace switcher: pill segmented control, active segment navy-filled (strong state contrast).
- Sidebar rows 40px high, 10px radius; active row `sky-pale/80` with a navy icon; upcoming items listed under a
  sentence-case "Coming soon" heading.
- Responsive: the sidebar (expand/collapse) shows from `lg` (1024px). Below `lg` a hamburger button in the header opens
  a left navigation drawer: a native modal `<dialog>` with the same item list (`NavItems`), the BrightPath logo, a close
  button and a `navy/30` backdrop. It closes on a choice, the backdrop, Escape, a route change or reaching `lg`; the page
  does not scroll behind it and focus returns to the hamburger. Motion: a 240ms slide and fade, none under reduced
  motion. Below `sm` the workspace switcher and the Messages placeholder move from the header into the drawer.
- A section stays current on its nested routes (e.g. Discover Coaches on a Coach profile).
- Mobile: a horizontally scrollable row of navigation chips under the header.

## 11. Dialogs and overlays

- `Dialog` / `ConfirmDialog` (`components/ui/Dialog.tsx`): native `<dialog>` with `showModal()`, labelled and
  described, Escape and backdrop dismiss when allowed, focus returns to the trigger.
- 16px radius, hairline border, overlay shadow, navy/40 backdrop. Wide editors go full screen on small screens.
- Menus and tooltips are the only other elements with a real shadow.

## 12. States

| State | Convention |
|---|---|
| Hover | Fine pointers only; a background or border step, no movement |
| Pressed | `translateY(1px) scale(0.985)` (none with reduced motion) |
| Focus | `:focus-visible` 2px navy outline, 2px offset, following the element's shape; sky on navy bands (`.on-dark`). Form fields (`.field`) use their 2px focus border instead |
| Disabled | `disabled` attribute, 55% opacity, `not-allowed`; keep the reason visible nearby |
| Loading (action) | Button disabled, `aria-busy`, label changes ("Saving…", "Signing in…"), the rest of the form stays readable |
| Loading (page) | `animate-pulse` skeletons in the shape of the real layout, plus an `sr-only` "Loading …" message |
| Empty | Dashed region, short honest message, small aria-hidden illustration (path + sun) |
| Error / success | Notices from §8, announced through `role="alert"` or `role="status"` |

## 13. Accessibility

Target WCAG 2.2 AA (constitution); never claim compliance without evidence.

- Text contrast 4.5:1 (3:1 at 24px+ or 18.66px bold); UI boundaries and focus indicators 3:1.
- 44px minimum targets for primary controls; full keyboard operation; logical focus order; skip link.
- Semantic structure: one h1 per page, landmarks, lists for lists, `dl` for label-value data.
- Screen-reader text where the visual carries meaning (step numbers, completion percentages, status).
- Reflow at 320px and at 200% zoom; respect `prefers-reduced-motion`.

## 14. Motion

Motion explains, acknowledges or carries the one brand moment; it never decorates for its own sake. Tools: CSS for
entrances and interaction states; Motion for React (`motion`, pinned) only where values follow scroll or must be
sequenced. Shared utilities live in `src/components/motion/Motion.tsx` (`Parallax`, `RevealList`, `EASE_ENTER`).

**Signature: the path to the sun.** On Learner Home the band's rings settle, the dotted path travels toward the sun
and the sun arrives (about 1.1s, after the words). While the band scrolls away the layers part slightly. It plays once
per page load (not on every return to Home) and only from `lg` up, where the art is shown.

| Use | Duration | Easing |
|---|---|---|
| Hover in / out, press | 150ms / 120ms, press immediate | `cubic-bezier(0.2, 0.8, 0.2, 1)` |
| Landing hero (`lift`: 10px, no fade) | 560ms | `EASE_ENTER` `cubic-bezier(0.22, 1, 0.36, 1)` |
| Client-rendered entrance (`rise`: 12px + fade; Learner Home) | 520ms | `EASE_ENTER` |
| List reveal (`RevealList`: 14px + fade) | 450ms, 60ms stagger | `EASE_ENTER` |
| Hero / signature sequence | about 1.1s in total | `EASE_ENTER`; the path travels on `cubic-bezier(0.65, 0, 0.35, 1)` |

- **Entrances:** once, on load, 60–120ms apart, words before art. Nothing waits for an entrance: controls work
  throughout. Entrances are CSS (`--d` sets the delay), so they run without script. Server-rendered first-screen content uses
  `lift`, which never fades: a CSS animation can wait on a busy main thread at load, and a fade would then hold the
  headline and CTA invisible after the page has painted. `rise` (with a fade) is for content that renders on the
  client. A saturated decorative shape on a dark surface does not fade: it switches on and grows (the Home sun, from 0.5
  scale), so its colour never passes through brown or grey.
- **Reveals:** only for a list that reads as a list (landing categories, Home learning areas), once. A list already
  painted is never hidden; only one below the fold waits for its reveal. In a tiled grid the cells stay put and only
  their contents move (`revealContents`). Not for headings, sections or single cards. Surfaces (the navy band) never
  fade: they stand at rest and their contents move.
- **Settled layout first:** an entrance starts only after late content that changes layout (the Home verification
  notice) is in place.
- **Hover:** fine pointers only. The control holds still and a child moves (a card lifts 2px, an arrow 3px); buttons
  change colour, press scales to 0.985. Non-interactive tiles get no hover.
- **Parallax:** decorative layers only (clouds, hills, the sun and rings), never text or controls. Depth through
  different speeds: at most about 0.22 of the scroll, within the first screen. Driven by motion values: no React state
  per scroll event, transforms only.
- **Reduced motion:** the page is complete at rest: no entrance, reveal, parallax or movement on hover and press;
  colour feedback stays.
- **Performance:** transform and opacity only, never width, height, top, left or margins; no layout shift; decorative
  layers `pointer-events: none` and `aria-hidden`; client boundaries stay small (pages pass server-rendered children).

Do not: scroll-jack or smooth-scroll; loop or float anything; bounce or overshoot; scale content; parallax text;
animate every card or heading; add route transitions; delay reading or input for an animation.

## 15. Anti-patterns

Do not:

- Add per-file card, button or input class strings instead of `.surface`, `.btn-*` and `.field`.
- Use `!important` radius overrides, pill-shaped buttons in product UI, or large soft shadows on static panels.
- Nest cards, add coloured side bars to rounded boxes, or tint every icon tile a different pastel.
- Add uppercase eyebrows, gradient text, violet accents, or decorative emoji.
- Show fabricated numbers, ratings, reviews, availability or "verified" badges.
- Signal state by colour alone, or hide focus outlines.

## 16. Future marketplace screens

Coach cards, search results, booking and payments still need approved specifications. When they arrive:

- Coach cards: `.surface`, avatar with name and headline first, then languages and up to three skill tags. One
  status label. Price and ratings only when real data and approved rules exist.
- Search and filters: `.field` search, pill filter chips, results in a single-column list on mobile, a grid from `md`.
- Booking and payment flows: one primary action per step, explicit confirmation for anything irreversible, clear
  error recovery. These follow the Critical-risk verification rules (CLAUDE.md §7).
- Reuse the existing primitives first. Add a new one to `globals.css` and to this file only when it is used in more
  than one place.
