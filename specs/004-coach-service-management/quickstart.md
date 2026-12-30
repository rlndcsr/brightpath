# Quickstart: verifying Coach Service Management (Feature 004)

Contracts: [services-api.md](contracts/services-api.md), [ui-routes.md](contracts/ui-routes.md).

## A. Backend (SQLite in memory)

From `backend/`, with no cached configuration and no `DB_*` variable in the shell:

```powershell
php artisan test --filter=CoachServices   # this feature
php artisan test                          # complete regression, once per boundary
vendor/bin/pint --test
composer validate; composer audit
```

## B. MySQL suite (owner; needs the `brightpath_test` password)

In a trusted terminal, set `BRIGHTPATH_TEST_DB_PASSWORD` for the process only, then from `backend/`:

```powershell
vendor/bin/phpunit -c phpunit.mysql.xml --filter=CoachService   # this feature
vendor/bin/phpunit -c phpunit.mysql.xml                         # complete suite
Remove-Item Env:BRIGHTPATH_TEST_DB_PASSWORD
```

The same in Git Bash. The password is not shown or stored in the history:

```bash
ls bootstrap/cache/config.php; env | cut -d= -f1 | grep '^DB_'      # both must find nothing
IFS= read -rsp 'Test DB password: ' BRIGHTPATH_TEST_DB_PASSWORD; echo
export BRIGHTPATH_TEST_DB_PASSWORD MSYS2_ENV_CONV_EXCL=BRIGHTPATH_TEST_DB_PASSWORD
php vendor/bin/phpunit -c phpunit.mysql.xml --filter=CoachService
php vendor/bin/phpunit -c phpunit.mysql.xml
unset BRIGHTPATH_TEST_DB_PASSWORD MSYS2_ENV_CONV_EXCL
```

Do not run it while the browser environment (§D) is in use. The local MySQL server must be running.

## C. Frontend

From `frontend/`: `npm run lint`, `npx tsc --noEmit`, `npm run build`.

## D. Browser journeys (isolated `brightpath_browser_test`)

```powershell
backend/scripts/browser-test-backend.ps1 -Reset
backend/scripts/browser-test-backend.ps1 -Build
backend/scripts/browser-test-backend.ps1 -Start                     # with the test mail catcher
node frontend/scripts/verify-services.mjs --browser "<Edge or Chrome>" --width 360      # then 768 and 1280
backend/scripts/browser-test-backend.ps1 -Stop
```

`--width` runs every journey completely at that width. TR-011 and SC-011 need all three, with a `-Reset` before each. The
script header names two groups that can run at the same time.

`-Start` also starts the test mail catcher (research R14; after `npm ci` in `frontend/`). Do not pipe it into another command.
`-WithoutMail` leaves the mail service out; such a run is not a complete regression run and must be reported without the mail
journeys. `-MailpitPath <approved exe>` uses Mailpit instead, where Windows allows it. Reset before each harness.

Feature 003 mail journeys (T051), about 12 minutes, then the part with standard activation on:

```powershell
node --test --test-timeout=30000 frontend/scripts/mail-catcher.test.mjs      # before -Start: it needs the same ports
backend/scripts/browser-test-backend.ps1 -Reset
backend/scripts/browser-test-backend.ps1 -Start
node frontend/scripts/verify-email.mjs --browser "<Edge or Chrome>" --standard-activation off
backend/scripts/browser-test-backend.ps1 -Stop
backend/scripts/browser-test-backend.ps1 -Start -StandardActivation
node frontend/scripts/verify-email.mjs --browser "<Edge or Chrome>" --only "Coach V13 V14" --standard-activation on
backend/scripts/browser-test-backend.ps1 -ActivationBasisReport
backend/scripts/browser-test-backend.ps1 -Stop
```

Prototype setting (T049): stop the environment's frontend, then from `frontend/` start a development server in its place.
Leave out the second variable to check the setting off, and run the harness with `--only prototype-off`.

```powershell
$env:NEXT_PUBLIC_API_URL = 'http://127.0.0.1:8001'; $env:BRIGHTPATH_MARKETPLACE_PROTOTYPE = '1'
node node_modules/next/dist/bin/next dev -H 127.0.0.1 -p 3001
node scripts/verify-services.mjs --browser "<Edge or Chrome>" --only prototype-on      # in a second terminal
```

## E. Owner manual acceptance (`brightpath_dev`, T057)

**Migration readiness** (owner only; from `backend/`, with Laragon MySQL running):

```powershell
Test-Path bootstrap/cache/config.php   # False
php artisan about --only=environment   # Environment: local
php artisan db:show                    # Database: brightpath_dev
php artisan migrate:status             # expected pending: 2026_12_29_100000_create_coach_services_tables only
```

Stop if the environment or database differs, or if another migration is pending. Otherwise, once you decide to apply it:

```powershell
php artisan migrate
php artisan migrate:status             # nothing pending
```

The migration only adds `coach_services` and `coach_service_restriction_events`.

**Preconditions**: install the location reference first (§F). Use your own Active, eligible Coach; with a verified account this
needs `BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION=true` (Feature 003 quickstart §E, step 4). Then run `php artisan serve` and,
from `frontend/`, `npm run dev`.

The scripted journeys already cover every field limit, status pair, eligibility state, 200-service list and concurrent action
(verification.md). These steps are the owner's judgement of the real flow, not a repeat of them.

| # | Do | Expect |
|---|---|---|
| 1 | My Services → Create Service; enter only a title; Save Draft; sign out and in; open it | The draft and its title are there |
| 2 | Select Publish | Refused with a list of what is missing; each entry leads to its field; nothing is saved |
| 3 | Complete it: Online, 60 minutes, price `750.50`; Preview | The preview shows ₱750.50 exactly and says Learners can't find or book services yet; previewing saves nothing |
| 4 | Publish and confirm | Published; the Dashboard shows Published Services 1, and "Create your first service" is done |
| 5 | Edit it in two tabs; save in the first, then in the second | The second is refused, keeps your entries and offers the latest version |
| 6 | Change a field, then leave through the menu; choose to stay. Then stop `php artisan serve` and save; restart it and save again | You are asked before leaving; the failed save explains itself and keeps your entries; the later save works |
| 7 | Create a Face-to-face service: choose an area, then a city; try to publish without a city first | Only cities of that area are offered; publishing needs a city; no address is requested |
| 8 | Change it to Both, publish it, then change it to Online and save | Both keeps the location; Online shows no location |
| 9 | Unpublish, republish, unpublish and archive one service | Each asks first; the Archived service is read-only and can't be restored; the Dashboard figure follows |
| 10 | Pause participation; edit and save a service; try to publish; then resume | Saving works; publishing is unavailable with a reason; your statuses did not change |

Record the result of each step in verification.md, without personal data. Accepting the feature (SC-015) is a separate, explicit
decision and also needs T056.

## F. Installing the location reference (owner)

1. Download the current PSGC datafile from <https://psa.gov.ph/classification/psgc>. Confirm its licence and the required
   attribution on the PSA site.
2. Open the PSGC sheet in Excel and save it as **CSV UTF-8**.
3. From `backend/`:

   ```powershell
   php scripts/build-location-reference.php --csv=<file.csv> --edition="<edition>" --licence="<licence>" `
     --source="https://psa.gov.ph/classification/psgc" --retrieved=<YYYY-MM-DD> [--successors=<old,new.csv>] [--write]
   ```

   Without `--write` it only reports. Later imports use the existing file as the previous edition automatically.

   If rows have an unknown or missing geographic level, nothing is imported and the rows are listed. Look each one up in the
   PSA publication. If it is a place that services should offer, correct its level in the CSV; if it is not (for example a
   heading or note), remove the row. Keep a note of each change with the edition. Never guess.
   The import also stops on duplicate codes, on a cell that contains a line break (often an unbalanced quotation mark that
   hides rows), and when the current reference file is missing or damaged. Correct the CSV, or restore the reference file
   from Git, and repeat it. A refused import never changes the current file.
4. Review the counts, renames and removals. Check that some known cities outside a province, such as those of Metro Manila,
   are listed under the right region. Then commit the JSON file.
5. Restart the backend if it caches configuration or code, open `/coach/services/new`, choose Face-to-face and confirm that
   the areas load.

## G. Owner accessibility checks (isolated `brightpath_browser_test`, T056)

What a script can show is done (verification.md, "Accessibility pre-check"). These checks need a person.

**Prepare**, from the repository root. `-Reset` clears only `brightpath_browser_test`. Do not pipe `-Start` into another command.

```powershell
backend/scripts/browser-test-backend.ps1 -Reset
backend/scripts/browser-test-backend.ps1 -Build
backend/scripts/browser-test-backend.ps1 -Start -WithoutMail
```

Open <http://127.0.0.1:3001/login> in Edge. Sign in as `bt.svcedit@browser-test.example` (steps 1 to 7) and
`bt.svcrestr@browser-test.example` (step 8); the fictional password is the `PASSWORD` constant in
`frontend/scripts/verify-services.mjs`. Finish with `-Stop`.

**Screen reader**: Narrator (Ctrl+Win+Enter) or NVDA. Use the keyboard only and do not look at the screen where you can avoid it.

| # | Screen | Do | Expect to hear |
|---|---|---|---|
| 1 | My Services | Move by headings, then through the status filters; choose Published | Page title; each service as a heading; "pressed" on the chosen filter; the new number of services |
| 2 | My Services | Reach the actions of two services | Each action names its service |
| 3 | Create Service | Tab through the form | Label, help text and required information of every field; groups named for format and duration |
| 4 | Create Service | Publish while it is empty; follow one entry of the list | The refusal is announced; focus goes to the field, and its error is read |
| 5 | Create Service | Add and remove a skill; complete the form; Preview | Adding and removing are understandable; focus moves to the preview |
| 6 | Create Service | Publish; cancel once, then confirm | The dialog's title and text; focus returns after cancelling; "Service published." |
| 7 | Dashboard | Read Overview and the checklist | The Published Services figure and the state of each item |
| 8 | A restricted service | Open it | The restriction and its explanation, and which actions remain |

**Forced colours**: Windows Settings → Accessibility → Contrast themes → *Night sky*, then *Desert*. Repeat steps 1, 3, 4, 6 and 8 with the
eyes. Expect: visible borders on fields and buttons, visible focus, the chosen filter and choices recognizable, errors with an icon and
text, readable dialogs. Known: the menu does not mark the current page in this mode (verification.md); decide whether that matters.

Record browser, screen reader, theme and the result of each step in verification.md. Reset is needed again before any scripted run.
