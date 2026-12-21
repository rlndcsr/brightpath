# Email Contract: Verification Email (Feature 003, D-EMAIL.16)

Implements FR-053 to FR-058. Mailable `App\Mail\VerifyEmailAddress`; views
`backend/resources/views/mail/verify-email.blade.php` (HTML) and `verify-email-text.blade.php` (plain text). Used for
both registration and resend.

## Envelope

| Field | Value |
|---|---|
| From name | `BrightPath` (fixed in the Mailable) |
| From address | `config('mail.from.address')` (`MAIL_FROM_ADDRESS`, environment-specific) |
| To | The account's current email address only |
| Subject | `Verify your email address \| BrightPath` |
| Parts | `text/html` and `text/plain` (multipart/alternative) |

## Content (both parts, this order, exact copy)

1. `Hi {first_name},` — `first_name` is the trimmed profile first name; if missing or empty: `Hi there,`.
2. `Welcome to BrightPath! We're excited to be part of your learning and coaching journey.`
3. `Please verify your email address to confirm your account and unlock features that require email verification.`
4. Button `Verify email address` → `{frontend_url}/verify-email#token={token}`.
5. `This verification link expires in 60 minutes.`
6. `If you didn't create a BrightPath account or request this email, you can safely ignore this message.`
7. `See you on BrightPath,` / `The BrightPath Team`

Plus, after the button, the fallback line: "If the button doesn't work, copy and paste this link into your browser:"
followed by the full link as selectable text (HTML) or on its own line (plain text). This line is the accessible
fallback required by FR-055; it adds no new claims.

## HTML presentation

- Max width 600 px, single column, layout tables with `role="presentation"`, inline styles only, `lang="en"`.
- Header: text wordmark "BrightPath" (serif stack `Georgia, 'Times New Roman', serif`, navy `#1b2550`). No image, no
  logo file, no tagline.
- Body text ink `#44526e` on white; page background canvas `#f8f9fc`; button navy `#1b2550` with white text, at least
  44 px tall, text-labelled.
- No `<img>`, no remote CSS or fonts, no tracking pixels or link tracking, no scripts.
- Readable with images blocked and in dark-mode clients (no text baked into images).

## Escaping and privacy

- `first_name` is HTML-escaped (Blade `{{ }}`); the link is generated server-side and escaped.
- No other personal data: no last name, no email address in the body, no account id.
- The rendered message and the link are never logged (research R10, R18).
- Sent only through an allowlisted transport (`smtp`; `array` in automated tests); never through `log` (R10).
- Content tests render the Mailable from a fixed fictional token and assert with booleans and custom messages, so a
  failing assertion never prints a real link. Locally captured copies (Mailpit) are sensitive test material: deleted
  after use, never copied into reports.
