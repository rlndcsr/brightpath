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
backend/scripts/browser-test-backend.ps1 -Start -WithoutMailpit     # or -MailpitPath <approved exe>
node frontend/scripts/verify-services.mjs --browser "<Edge or Chrome>" --width 360      # then 768 and 1280
backend/scripts/browser-test-backend.ps1 -Stop
```

`--width` runs every journey completely at that width. TR-011 and SC-011 need all three, with a `-Reset` before each. The
script header names two groups that can run at the same time.

`-WithoutMailpit` cannot run `verify-email.mjs`. **It never replaces the Feature 003 mail journeys (T051, IR-01)**: a run
without Mailpit is not a complete regression run and must be reported without them. Reset before each harness.

Prototype setting (T049): stop the environment's frontend, then from `frontend/` start a development server in its place.
Leave out the second variable to check the setting off, and run the harness with `--only prototype-off`.

```powershell
$env:NEXT_PUBLIC_API_URL = 'http://127.0.0.1:8001'; $env:BRIGHTPATH_MARKETPLACE_PROTOTYPE = '1'
node node_modules/next/dist/bin/next dev -H 127.0.0.1 -p 3001
node scripts/verify-services.mjs --browser "<Edge or Chrome>" --only prototype-on      # in a second terminal
```

## E. Owner manual acceptance (`brightpath_dev`)

0. Migration readiness: confirm the environment is `local` and the database `brightpath_dev`; run
   `php artisan migrate:status`; apply the pending Feature 004 migration yourself only after deciding to; run
   `migrate:status` again and confirm that nothing required is pending.
1. Create a service with a title only, sign out, sign in, complete it, preview it and publish it (Online).
2. Edit it from two tabs and confirm that the older tab is refused and keeps its input.
3. Unpublish, republish, unpublish and archive.
4. Compare Published Services and the checklist on the Dashboard.
5. Pause, and confirm that saving works and publishing is refused.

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
