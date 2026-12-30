# Backend Security Maintenance Log

Dependency security updates that are not part of a numbered feature. Newest first.

## 2026-12-30: Composer security updates

Branch `fix/composer-security-updates`, from `dev` at `a00d36e`. Only `composer.lock` changed. `composer.json`,
application code and tests did not. PHP 8.4.22, Composer 2.11.3, Laravel 13.48.0 (unchanged).

### Updated packages

All four are transitive production dependencies, required through `laravel/framework`. No other package changed.

| Package | Old | New | Advisories resolved |
|---|---|---|---|
| `egulias/email-validator` | 4.0.5 | 4.0.7 | GHSA-gqww-hx7q-rvqm (High), GHSA-8fc8-4g95-gg3h (High) |
| `league/commonmark` | 2.10.15 | 2.12.0 | GHSA-5gh6-chcf-gvwv (Medium), GHSA-3jp3-hwvj-8g9p (Medium) |
| `nesbot/carbon` | 3.16.0 | 3.17.0 | GHSA-5cvh-686p-h46c (Medium), GHSA-3hfg-7jjg-93f8 (Low), GHSA-wmq3-qcp5-6wrg (Medium, see below) |
| `nette/utils` | 4.1.6 | 4.1.7 | GHSA-hccp-p4jh-xqp3 (Low) |

Each version is the lowest that contains the fixes. For `commonmark`, 2.12.1 and 2.12.2 (released on the day of this
update) add only bug fixes, so they were not needed. Command used (`--with` applies to that run only):

```bash
composer update egulias/email-validator league/commonmark nesbot/carbon nette/utils \
  --with egulias/email-validator:4.0.7 --with league/commonmark:2.12.0 \
  --with nesbot/carbon:3.17.0 --with nette/utils:4.1.7
```

### Advisory discrepancies

- **`email-validator` 4.0.6 is not a fix.** The advisories list versions up to 4.0.5 as affected, so `composer audit`
  would pass 4.0.6. The fixes are only in 4.0.7. Do not go back to 4.0.6.
- **GHSA-5cvh-686p-h46c** covers all versions below 3.17.0, but its text says only 3.16.1 is slow. The installed 3.16.0
  was not slow when measured.
- **GHSA-wmq3-qcp5-6wrg** (`CarbonPeriod` can call an arbitrary function when unserialized) was not reported by
  `composer audit`. It was reproduced on 3.16.0 and no longer happens on 3.17.0.

### Exposure in BrightPath before the update

| Advisory | Exposure |
|---|---|
| GHSA-gqww (SMTP injection), GHSA-8fc8 (CPU) | Registration and sign-in validate addresses with this package. Laravel's `email` rule already refused line breaks and anything over 254 bytes first, and Symfony refuses control characters when sending. Neither attack worked through BrightPath's rule. |
| GHSA-5gh6, GHSA-3jp3 (`commonmark`) | No Markdown is processed: the verification email uses Blade views. The Embed extension is not enabled. |
| GHSA-5cvh, GHSA-3hfg, GHSA-wmq3 (`carbon`) | No call to the affected methods was found in the application or the framework. Sessions use JSON, the cache refuses to unserialize classes and the application dispatches no queued jobs. |
| GHSA-hccp (`nette/utils`) | Used only by the configuration library behind `commonmark`, which does not call the affected methods. |

This is from code search and local probes. It does not prove that the code can never be reached.

### Verification

| Check | Before | After |
|---|---|---|
| `composer audit` (locked) | 7 advisories, 4 packages, exit 1 | None, exit 0 |
| PHPUnit, SQLite, default suite | 1,777 tests: 1,774 passed, 3 skipped, 15,608 assertions | Same |
| `composer validate --strict`, `check-platform-reqs`, Pint, `git diff --check` | – | Passed |
| Installed packages match the lockfile | Yes | Yes, 112 of 112 |
| Locked commits match the upstream release tags | – | Yes, all four |
| Application boot, route list | – | Passed, 27 routes |
| Local probes of the seven audited advisories and GHSA-wmq3 | Reproduced, except GHSA-5cvh | Fixed |
| Expiry, time window and date format samples | – | Identical |

The suite ran as four parallel parts that together cover all 1,777 tests.

**Email behavior change.** About 150,000 generated addresses, without line breaks, were checked with the old and the new
version of the package's own validator (not the full BrightPath rule). 45 distinct malformed ones are now refused, almost
all of the form `name@domain[127.0.0.1]`. 7 are now accepted: 4 with a 63-character domain part next to another part, 2
with a comment before a bracketed IP address, and 1 with a space after a dot in the name. The sampled ordinary addresses
behave as before.

**Remaining upstream behavior.** Version 4.0.7 on its own still accepts a lone carriage return inside a quoted name.
Laravel's rule and Symfony both refuse it, so BrightPath is not affected.

**Independent review (security and compatibility).** No Critical, High or Medium findings. Three Low notes on the wording
of this record were corrected. The reviewer also compared the four installed packages with the upstream commits and found
no differences.

### Not run, and required after integration

- **MySQL suite: Not run.** This branch does not have Feature 004's MySQL test isolation corrections.
- **Browser journeys, real email delivery and a run on PHP 8.3: Not run.** The packages' PHP requirements allow 8.3.
- After merging into Feature 004, run `composer install`, `composer audit`, the default suite and the MySQL suite there.
  Feature 004's T052 stays open until then.
- Repeat `composer audit` before release.
