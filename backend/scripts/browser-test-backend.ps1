<#
.SYNOPSIS
    Isolated browser-test environment for Feature 002 (research R17; tasks.md T065; quickstart section 5), extended by
    Feature 003 with the browser-test Mailpit (research R16; tasks.md T036; PD-F, PD-G; M1, M2, M4).

.DESCRIPTION
    One action per run:
      -Reset   Guarded reset of brightpath_browser_test: a read-only preflight seeder, then
               migrate:fresh with the fixture seeder (which clears the browser-test photo files).
      -Build   Builds the frontend for the test backend (NEXT_PUBLIC_API_URL=http://127.0.0.1:8001) into
               BRIGHTPATH_NEXT_DIST_DIR=.next-browser-test. If frontend/next.config.ts does not read that variable
               (option (a)), the build would replace frontend/.next, so -AllowDefaultDistDir is required and the
               ordinary build must be rebuilt afterwards (npm run build).
      -Start -MailpitPath <mailpit.exe>
               Checks that ports 8001, 3001, 1026 and 8026 are free; starts the browser-test Mailpit (SMTP
               127.0.0.1:1026, API and UI 127.0.0.1:8026, its database in storage/app/browser-test/mailpit/) and
               verifies that its only listeners are those two, on 127.0.0.1; checks the effective mail and log
               configuration (SMTP 127.0.0.1:1026, no mail URL or legacy driver, no 1025 or 8025 anywhere, log channel
               stderr); then starts http://127.0.0.1:8001 (php built-in server with Laravel's router) and
               http://127.0.0.1:3001 (next start). Every process ID, executable path and command line is recorded in
               storage/app/browser-test/processes.json.
      -StopMailpit
               Stops only the recorded test Mailpit, after re-verifying its process ID, executable path, command line
               and listeners (1026 and 8026 on 127.0.0.1), and confirms both ports closed (delivery-failure journeys).
      -StartMailpit -MailpitPath <mailpit.exe>
               Restarts only the recorded, stopped test Mailpit with the same executable and arguments, and confirms its
               loopback listeners again.
      -Start -WithoutMailpit
               Feature 004 (T046), for journeys that send no email: the same start without Mailpit. Ports 1026 and 8026
               must be free and stay closed, and mail stays pinned to 127.0.0.1:1026, so any mail attempt fails and
               nothing is delivered anywhere. It is not evidence for a mail journey. It cannot be combined with
               -MailpitPath.
      -Start ... -StandardActivation
               Feature 003 (T049): also enables the local standard Coach activation pathway for the started backend
               (process-only BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION=true). Without the switch the setting is pinned
               to false, so backend/.env can never enable it here. The effective value is checked before anything starts.
      -ActivationBasisReport
               Read-only (after the same preflight guards): prints only the number of Coach profiles and of "activated"
               events per activation basis in brightpath_browser_test. No account, email or other row data is printed.
      -Stop    Stops only the recorded processes, after re-verifying each process ID and command line (and, for
               Mailpit, its executable path), then deletes storage/app/browser-test/mailpit/ only if its resolved full
               path is exactly that directory, it is not a symbolic link or junction, and it holds only Mailpit database
               files; otherwise it refuses and reports.

    Every setting is a process-only environment variable of this PowerShell process and the processes it starts;
    no environment file is read for secrets or edited. Laravel's environment repository is immutable, so these
    values take precedence over backend/.env. Secrets come from git-ignored files written by the developer:
      storage/app/browser-test/app-key       (php artisan key:generate --show)
      storage/app/browser-test/db-password   (the brightpath_browser_test account password)
    Neither value is ever printed.

    Mail and logs (Feature 003): the backend sends only to the test Mailpit (MAIL_HOST=127.0.0.1, MAIL_PORT=1026) and
    logs only to the launcher-owned storage/app/browser-test/backend.err.log (LOG_CHANNEL=stderr), never to the shared
    storage/logs/laravel.log. Mailpit runs quietly (errors only), with every MP_* environment variable cleared, no relay,
    forwarding, webhook or POP3 configuration, the version check disabled and remote CSS and fonts blocked. The owner's
    Mailpit (1025/8025) and its storage are never touched.

    Developer approval: AG-2 (Feature 002) and AG-4 (Feature 003). The script refuses the development database and
    photo root through the seeder guards (Database\Seeders\BrowserTest\BrowserTestEnvironment) and refuses a cached
    configuration.
#>
[CmdletBinding()]
param(
    [switch] $Reset,
    [switch] $Build,
    [switch] $Start,
    [switch] $Stop,
    [switch] $StopMailpit,
    [switch] $StartMailpit,
    [string] $MailpitPath,
    [switch] $WithoutMailpit,
    [switch] $StandardActivation,
    [switch] $ActivationBasisReport,
    [switch] $AllowDefaultDistDir
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$actions = @(@($Reset, $Build, $Start, $Stop, $StopMailpit, $StartMailpit, $ActivationBasisReport) | Where-Object { $_ })
if ($actions.Count -ne 1) {
    throw 'Choose exactly one action: -Reset, -Build, -Start, -Stop, -StopMailpit, -StartMailpit or -ActivationBasisReport.'
}
if ($StandardActivation -and -not $Start) {
    throw '-StandardActivation applies only to -Start.'
}
if ($WithoutMailpit -and (-not $Start -or $MailpitPath)) {
    throw '-WithoutMailpit applies only to -Start, without -MailpitPath.'
}

$BackendDir = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$FrontendDir = (Resolve-Path (Join-Path $BackendDir '..\frontend')).Path
$StateDir = Join-Path $BackendDir 'storage\app\browser-test'
$ProcessFile = Join-Path $StateDir 'processes.json'

$BackendHost = '127.0.0.1'
$BackendPort = 8001
$FrontendPort = 3001
$DistDir = '.next-browser-test'

# Browser-test Mailpit (Feature 003 AG-4). The owner's development Mailpit uses 1025/8025, which are refused everywhere.
$MailpitSmtpPort = 1026
$MailpitHttpPort = 8026
$OwnerMailPorts = @(1025, 8025)
$MailpitDir = Join-Path $StateDir 'mailpit'
# SHA-256 of the owner-approved executable (C:\Tools\Mailpit\1.35.1\mailpit.exe, extracted from the official v1.35.1
# Windows AMD64 archive whose digest the owner verified; Feature 003 verification.md T024). Any other binary is refused.
$ApprovedMailpitSha256 = '2b51b1e3b143c70c2b22ea7b8f4c44f269152f107659f9ecbb1b044a07a9173e'
$MailpitDatabaseFiles = '^mailpit\.db(-wal|-shm|-journal)?$'

# The allowlisted fixture accounts of CoachStateFixtureSeeder::ACCOUNTS. The seeder refuses unless this list equals
# its allowlisted set exactly, so a drift fails closed.
$FixtureAllowlist = @(
    'bt.none@browser-test.example',
    'bt.none2@browser-test.example',
    'bt.draft@browser-test.example',
    'bt.ready@browser-test.example',
    'bt.photo@browser-test.example',
    'bt.deactivated@browser-test.example',
    'bt.active@browser-test.example',
    'bt.paused@browser-test.example',
    'bt.editor@browser-test.example',
    'bt.suspactive@browser-test.example',
    'bt.susppaused@browser-test.example',
    'bt.suspdeact@browser-test.example',
    'bt.inactive@browser-test.example',
    'bt.lifecycle@browser-test.example',
    'bt.stale@browser-test.example',
    'bt.revoke@browser-test.example',
    'bt.svcnew@browser-test.example',
    'bt.svcedit@browser-test.example',
    'bt.svcmany@browser-test.example',
    'bt.svcpaused@browser-test.example',
    'bt.svcrestr@browser-test.example',
    'bt.svcold@browser-test.example',
    'bt.svcother@browser-test.example'
) -join ','

function Read-SecretFile([string] $Name) {
    $path = Join-Path $StateDir $Name
    if (-not (Test-Path -LiteralPath $path -PathType Leaf)) {
        throw "Missing git-ignored file storage/app/browser-test/$Name (AG-2 setup)."
    }
    $value = (Get-Content -LiteralPath $path -Raw).Trim()
    if ([string]::IsNullOrEmpty($value)) {
        throw "storage/app/browser-test/$Name is empty."
    }
    return $value
}

function Set-BrowserTestBackendEnvironment {
    if (Test-Path -LiteralPath (Join-Path $BackendDir 'bootstrap\cache\config.php')) {
        throw 'Configuration is cached (bootstrap/cache/config.php); process-only variables would be ignored. Refused.'
    }

    $env:APP_ENV = 'local'
    $env:APP_DEBUG = 'false'
    $env:APP_URL = "http://${BackendHost}:$BackendPort"
    $env:APP_KEY = Read-SecretFile 'app-key'
    $env:BRIGHTPATH_BROWSER_TEST = 'true'

    $env:DB_CONNECTION = 'mysql'
    $env:DB_URL = 'null'        # Laravel's env() reads the string "null" as null; an empty value would unset it.
    $env:DB_HOST = '127.0.0.1'
    $env:DB_PORT = '3306'
    $env:DB_DATABASE = 'brightpath_browser_test'
    $env:DB_USERNAME = 'brightpath_browser_test'
    $env:DB_PASSWORD = Read-SecretFile 'db-password'

    $env:BRIGHTPATH_DEV_COACH_ACTIVATION = 'true'
    $env:BRIGHTPATH_DEV_COACH_ACCOUNTS = $FixtureAllowlist
    # Feature 001 registration, so verify-auth.mjs and verify-profile.mjs can create their own fictional accounts
    # against the same instances (TR-022).
    $env:BRIGHTPATH_DEV_REGISTRATION = 'true'

    $env:FRONTEND_URL = "http://${BackendHost}:$FrontendPort"
    $env:SANCTUM_STATEFUL_DOMAINS = "${BackendHost}:$FrontendPort"
    $env:SESSION_DOMAIN = 'null'   # host-only cookies
    $env:SESSION_COOKIE = 'brightpath_browser_test_session'
    $env:SESSION_SECURE_COOKIE = 'false'

    # Feature 003: verification mail goes only to the browser-test Mailpit; every other mail setting is pinned so
    # nothing from backend/.env can redirect it (no URL, no legacy driver, no credentials).
    $env:MAIL_MAILER = 'smtp'
    $env:MAIL_URL = 'null'
    $env:MAIL_SCHEME = 'null'
    $env:MAIL_HOST = '127.0.0.1'
    $env:MAIL_PORT = "$MailpitSmtpPort"
    $env:MAIL_USERNAME = 'null'
    $env:MAIL_PASSWORD = 'null'
    $env:MAIL_TIMEOUT = '10'
    $env:MAIL_FROM_ADDRESS = 'no-reply@brightpath.test'
    $env:MAIL_FROM_NAME = 'BrightPath'
    # M2: the backend logs only to stderr, which -Start redirects to the launcher-owned backend.err.log.
    $env:LOG_CHANNEL = 'stderr'

    # Feature 003 T049: the local standard Coach activation pathway is off unless -Start -StandardActivation.
    $env:BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION = if ($StandardActivation) { 'true' } else { 'false' }
}

function Invoke-Artisan([string[]] $Arguments) {
    Push-Location $BackendDir
    try {
        & php artisan @Arguments
        if ($LASTEXITCODE -ne 0) {
            throw "php artisan $($Arguments[0]) failed with exit code $LASTEXITCODE."
        }
    } finally {
        Pop-Location
    }
}

# Reads the effective configuration with the process-only variables applied and prints only a verdict, never a value.
function Assert-EffectiveMailConfiguration {
    $owner = ($OwnerMailPorts | ForEach-Object { "$_" }) -join '|'
    $standardMode = if ($StandardActivation) { 'true' } else { 'false' }
    $code = @"
`$m = config('mail');
`$s = `$m['mailers']['smtp'] ?? [];
`$checks = [
  'default mailer is smtp' => (`$m['default'] ?? null) === 'smtp',
  'smtp host is 127.0.0.1' => (`$s['host'] ?? null) === '127.0.0.1',
  'smtp port is $MailpitSmtpPort' => (int) (`$s['port'] ?? 0) === $MailpitSmtpPort,
  'no smtp url' => empty(`$s['url'] ?? null),
  'no legacy mail.driver' => empty(`$m['driver'] ?? null),
  'no owner Mailpit port in any mail setting' => ! preg_match('/(?<![0-9])($owner)(?![0-9])/', json_encode(`$m)),
  'log channel is stderr' => config('logging.default') === 'stderr',
  'frontend url is the test frontend' => config('brightpath.frontend_url') === 'http://${BackendHost}:$FrontendPort',
  'local standard activation is $standardMode' => config('brightpath.local_standard_coach_activation') === $standardMode,
];
`$failed = array_keys(array_filter(`$checks, fn (`$ok) => ! `$ok));
echo `$failed === [] ? 'MAIL-GUARD-OK' : 'MAIL-GUARD-FAIL: '.implode('; ', `$failed);
"@
    Push-Location $BackendDir
    try {
        $verdict = (& php artisan tinker --execute=$code 2>&1 | Out-String).Trim()
    } finally {
        Pop-Location
    }
    if ($verdict -ne 'MAIL-GUARD-OK') {
        throw "Effective mail configuration refused ($($verdict -replace '[^ -~]', '')). Nothing was started."
    }
    Write-Host 'Mail guard: SMTP 127.0.0.1:1026, no mail URL or legacy driver, no 1025/8025, log channel stderr.'
    Write-Host "Local standard Coach activation: $(if ($StandardActivation) { 'ENABLED (-StandardActivation)' } else { 'off' })."
}

function Test-PortListening([int] $Port) {
    return [bool] (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)
}

function Get-CommandLine([int] $ProcessId) {
    $process = Get-CimInstance Win32_Process -Filter "ProcessId = $ProcessId" -ErrorAction SilentlyContinue
    if ($null -eq $process) { return $null }
    return [string] $process.CommandLine
}

function Get-ExecutablePath([int] $ProcessId) {
    $process = Get-CimInstance Win32_Process -Filter "ProcessId = $ProcessId" -ErrorAction SilentlyContinue
    if ($null -eq $process) { return $null }
    return [string] $process.ExecutablePath
}

function Test-DistDirSupported {
    $config = Get-Content -LiteralPath (Join-Path $FrontendDir 'next.config.ts') -Raw
    return $config -match 'BRIGHTPATH_NEXT_DIST_DIR'
}

function Read-ProcessRecords {
    # Windows PowerShell 5.1 emits a JSON array as one object; assigning it first lets foreach enumerate the items.
    $parsed = Get-Content -LiteralPath $ProcessFile -Raw | ConvertFrom-Json
    return @(foreach ($item in $parsed) { $item })
}

function Write-ProcessRecords($Records) {
    ConvertTo-Json -InputObject @($Records) -Depth 4 | Set-Content -LiteralPath $ProcessFile -Encoding utf8
}

function Resolve-ApprovedMailpit([string] $Path) {
    if ([string]::IsNullOrWhiteSpace($Path)) {
        throw '-MailpitPath is required (the owner-approved mailpit.exe).'
    }
    if (-not (Test-Path -LiteralPath $Path -PathType Leaf)) {
        throw "Mailpit executable not found: $Path"
    }
    $resolved = (Resolve-Path -LiteralPath $Path).Path
    $hash = (Get-FileHash -LiteralPath $resolved -Algorithm SHA256).Hash.ToLowerInvariant()
    if ($hash -ne $ApprovedMailpitSha256) {
        throw 'The Mailpit executable is not the owner-approved v1.35.1 binary (SHA-256 mismatch). Refused.'
    }
    return $resolved
}

function Get-MailpitArguments {
    $database = Join-Path $MailpitDir 'mailpit.db'
    return @(
        '--smtp', "${BackendHost}:$MailpitSmtpPort",
        '--listen', "${BackendHost}:$MailpitHttpPort",
        '--database', "`"$database`"",
        '--max', '200',
        '--allowed-hosts', "$BackendHost,localhost",
        '--disable-version-check',
        '--block-remote-css-and-fonts',
        '--label', 'brightpath-browser-test',
        '--quiet'
    )
}

function Start-TestMailpit([string] $Executable) {
    foreach ($port in @($MailpitSmtpPort, $MailpitHttpPort)) {
        if (Test-PortListening $port) {
            throw "Port $port is already in use; the test Mailpit was not started and no existing process was touched."
        }
    }
    if (-not (Test-Path -LiteralPath $MailpitDir)) {
        New-Item -ItemType Directory -Path $MailpitDir | Out-Null
    }
    Assert-MailpitDirectory

    # No inherited Mailpit configuration (relay, forwarding, webhooks, POP3, authentication files) can reach the child.
    Get-ChildItem Env: | Where-Object { $_.Name -like 'MP_*' } | ForEach-Object { Remove-Item -LiteralPath "Env:$($_.Name)" }

    $process = Start-Process -FilePath $Executable -ArgumentList (Get-MailpitArguments) `
        -WorkingDirectory $MailpitDir -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $StateDir 'mailpit.out.log') `
        -RedirectStandardError (Join-Path $StateDir 'mailpit.err.log')

    try {
        Wait-MailpitListeners $process.Id
    } catch {
        # Not yet recorded, so -Stop could not find it: stop the process this call just started before failing.
        Stop-Process -Id $process.Id -ErrorAction SilentlyContinue
        throw
    }
    return [pscustomobject]@{
        role = 'mailpit'; pid = $process.Id; port = $MailpitSmtpPort; httpPort = $MailpitHttpPort
        executablePath = (Get-ExecutablePath $process.Id); commandLine = (Get-CommandLine $process.Id); state = 'running'
    }
}

# Both listeners must be on 127.0.0.1 only and owned by the Mailpit process, and it must listen on nothing else.
function Wait-MailpitListeners([int] $ProcessId) {
    $deadline = (Get-Date).AddSeconds(30)
    while ($true) {
        $listeners = @(Get-NetTCPConnection -State Listen -OwningProcess $ProcessId -ErrorAction SilentlyContinue)
        $ports = @($listeners | ForEach-Object { $_.LocalPort } | Sort-Object -Unique)
        if ($ports -contains $MailpitSmtpPort -and $ports -contains $MailpitHttpPort) { break }
        if ((Get-Date) -gt $deadline -or $null -eq (Get-CommandLine $ProcessId)) {
            throw 'The test Mailpit did not listen on 1026 and 8026 within 30 s; see storage/app/browser-test/mailpit.err.log. Run -Stop.'
        }
        Start-Sleep -Milliseconds 300
    }
    foreach ($listener in $listeners) {
        if ($listener.LocalAddress -ne $BackendHost) {
            throw "The test Mailpit listens on $($listener.LocalAddress):$($listener.LocalPort), not loopback only. Run -Stop."
        }
        if (@($MailpitSmtpPort, $MailpitHttpPort) -notcontains $listener.LocalPort) {
            throw "The test Mailpit listens on unexpected port $($listener.LocalPort). Run -Stop."
        }
    }
    foreach ($port in @($MailpitSmtpPort, $MailpitHttpPort)) {
        foreach ($other in @(Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue)) {
            if ($other.OwningProcess -ne $ProcessId) {
                throw "Port $port is also owned by process $($other.OwningProcess). Run -Stop."
            }
        }
    }
    Write-Host "Test Mailpit listening on ${BackendHost}:$MailpitSmtpPort (SMTP) and ${BackendHost}:$MailpitHttpPort (API) only (pid $ProcessId)."
}

# The recorded Mailpit must still be the same process: PID alive, same executable path and command line, and the owner
# of the test ports. Anything else is refused.
function Assert-RecordedMailpit($Record) {
    if ($Record.state -ne 'running') {
        throw 'The recorded test Mailpit is not running.'
    }
    $commandLine = Get-CommandLine ([int] $Record.pid)
    if ($null -eq $commandLine) {
        throw "The recorded test Mailpit (pid $($Record.pid)) is no longer running."
    }
    if ($commandLine -ne $Record.commandLine) {
        throw "pid $($Record.pid) has a different command line; it is not the recorded test Mailpit. Refused."
    }
    if ((Get-ExecutablePath ([int] $Record.pid)) -ne $Record.executablePath) {
        throw "pid $($Record.pid) has a different executable; it is not the recorded test Mailpit. Refused."
    }
    foreach ($port in @($MailpitSmtpPort, $MailpitHttpPort)) {
        $owners = @(Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue | ForEach-Object { $_.OwningProcess } | Sort-Object -Unique)
        if ($owners.Count -ne 1 -or $owners[0] -ne [int] $Record.pid) {
            throw "Port $port is not owned by the recorded test Mailpit (pid $($Record.pid)). Refused."
        }
    }
}

function Wait-PortsClosed([int[]] $Ports) {
    $deadline = (Get-Date).AddSeconds(15)
    while (@($Ports | Where-Object { Test-PortListening $_ }).Count -gt 0) {
        if ((Get-Date) -gt $deadline) {
            throw "Ports $($Ports -join ', ') are still listening after the stop."
        }
        Start-Sleep -Milliseconds 300
    }
}

# The Mailpit directory must be exactly storage/app/browser-test/mailpit, a real directory (no symbolic link or junction),
# holding only Mailpit database files.
function Assert-MailpitDirectory {
    $item = Get-Item -LiteralPath $MailpitDir -Force
    $expected = [System.IO.Path]::GetFullPath((Join-Path $BackendDir 'storage\app\browser-test\mailpit'))
    if ($item.FullName.TrimEnd('\') -ne $expected.TrimEnd('\')) {
        throw "The Mailpit directory resolves to $($item.FullName), not $expected. Refused."
    }
    if (-not $item.PSIsContainer -or ($item.Attributes -band [System.IO.FileAttributes]::ReparsePoint)) {
        throw 'storage/app/browser-test/mailpit is not a plain directory (symbolic link or junction?). Refused.'
    }
    # No parent up to backend/ may be a symbolic link or junction either, or the deletion could land elsewhere.
    foreach ($relative in @('storage', 'storage\app', 'storage\app\browser-test')) {
        $parent = Get-Item -LiteralPath (Join-Path $BackendDir $relative) -Force
        if ($parent.Attributes -band [System.IO.FileAttributes]::ReparsePoint) {
            throw "backend/$($relative -replace '\\', '/') is a symbolic link or junction. Refused."
        }
    }
    $children = @(Get-ChildItem -LiteralPath $MailpitDir -Force)
    foreach ($child in $children) {
        if ($child.PSIsContainer -or ($child.Attributes -band [System.IO.FileAttributes]::ReparsePoint) -or $child.Name -notmatch $MailpitDatabaseFiles) {
            throw "storage/app/browser-test/mailpit holds an unexpected entry ($($child.Name)). Refused."
        }
    }
}

function Remove-MailpitDirectory {
    if (-not (Test-Path -LiteralPath $MailpitDir)) { return }
    Assert-MailpitDirectory
    Remove-Item -LiteralPath $MailpitDir -Recurse -Force
    Write-Host 'Removed the test Mailpit storage (storage/app/browser-test/mailpit).'
}

if ($Reset) {
    Set-BrowserTestBackendEnvironment
    Write-Host 'Preflight (read-only guards)...'
    Invoke-Artisan @('db:seed', '--class=Database\Seeders\BrowserTest\BrowserTestPreflightSeeder', '--no-interaction')
    Write-Host 'Resetting brightpath_browser_test and seeding fixtures...'
    Invoke-Artisan @('migrate:fresh', '--seed', '--seeder=Database\Seeders\BrowserTest\CoachStateFixtureSeeder', '--no-interaction')
    Write-Host 'Reset complete.'
    return
}

if ($ActivationBasisReport) {
    Set-BrowserTestBackendEnvironment
    Invoke-Artisan @('db:seed', '--class=Database\Seeders\BrowserTest\BrowserTestPreflightSeeder', '--no-interaction')
    $code = @'
$p = DB::table('coach_profiles')->selectRaw('activation_basis, count(*) as n')->groupBy('activation_basis')->pluck('n', 'activation_basis');
$e = DB::table('coach_status_events')->where('event', 'activated')->selectRaw('activation_basis, count(*) as n')->groupBy('activation_basis')->pluck('n', 'activation_basis');
echo 'BASIS-REPORT '.json_encode(['profiles' => $p, 'activated_events' => $e]);
'@
    Push-Location $BackendDir
    try {
        $out = (& php artisan tinker --execute=$code 2>&1 | Out-String)
    } finally {
        Pop-Location
    }
    $line = ($out -split "`n" | Where-Object { $_ -match '^BASIS-REPORT \{[a-z_":,{}\[\]0-9 ]*\}\s*$' } | Select-Object -First 1)
    if (-not $line) { throw 'The activation basis report could not be read.' }
    Write-Host $line.Trim()
    return
}

if ($Build) {
    if (-not (Test-DistDirSupported)) {
        if (-not $AllowDefaultDistDir) {
            throw 'next.config.ts does not read BRIGHTPATH_NEXT_DIST_DIR (option (c) not applied); the build would replace frontend/.next. Re-run with -AllowDefaultDistDir (fallback (a)) and rebuild with npm run build afterwards.'
        }
        Write-Warning 'Fallback (a): building into frontend/.next. Run npm run build again before the ordinary npm run start.'
    }
    $env:NEXT_PUBLIC_API_URL = "http://${BackendHost}:$BackendPort"
    $env:BRIGHTPATH_NEXT_DIST_DIR = $DistDir
    Push-Location $FrontendDir
    try {
        & node node_modules/next/dist/bin/next build
        if ($LASTEXITCODE -ne 0) { throw "next build failed with exit code $LASTEXITCODE." }
    } finally {
        Pop-Location
    }
    Write-Host 'Build complete.'
    return
}

if ($Start) {
    if (Test-Path -LiteralPath $ProcessFile) {
        throw 'storage/app/browser-test/processes.json exists: run -Stop first (nothing was started).'
    }
    foreach ($port in @($BackendPort, $FrontendPort, $MailpitSmtpPort, $MailpitHttpPort)) {
        if (Test-PortListening $port) {
            throw "Port $port is already in use; nothing was started and no existing process was touched."
        }
    }
    $mailpitExe = if ($WithoutMailpit) { $null } else { Resolve-ApprovedMailpit $MailpitPath }
    if ((Test-Path -LiteralPath $MailpitDir) -and @(Get-ChildItem -LiteralPath $MailpitDir -Force).Count -gt 0) {
        throw 'storage/app/browser-test/mailpit is not empty (left by an earlier run): run -Stop first (nothing was started).'
    }
    $buildDir = if (Test-DistDirSupported) { $DistDir } else { '.next' }
    if (-not (Test-Path -LiteralPath (Join-Path $FrontendDir "$buildDir\BUILD_ID"))) {
        throw "No frontend build in frontend/$buildDir; run -Build first."
    }

    Set-BrowserTestBackendEnvironment
    # The same guards as the reset, before anything is served.
    Invoke-Artisan @('db:seed', '--class=Database\Seeders\BrowserTest\BrowserTestPreflightSeeder', '--no-interaction')
    Assert-EffectiveMailConfiguration

    $mailpit = $null
    if ($WithoutMailpit) {
        Write-Host "Without Mailpit: ports $MailpitSmtpPort and $MailpitHttpPort stay closed, so no mail can be sent."
    } else {
        $mailpit = Start-TestMailpit $mailpitExe
        # Recorded at once, so -Stop can clean up whatever happens next.
        Write-ProcessRecords @($mailpit)
    }

    # Laravel's router script resolves public/index.php from the working directory, as `php artisan serve` does.
    $router = Join-Path $BackendDir 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
    $backend = Start-Process -FilePath (Get-Command php).Source `
        -ArgumentList @('-S', "${BackendHost}:$BackendPort", '-t', '.', "`"$router`"") `
        -WorkingDirectory (Join-Path $BackendDir 'public') -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $StateDir 'backend.out.log') `
        -RedirectStandardError (Join-Path $StateDir 'backend.err.log')

    $env:BRIGHTPATH_NEXT_DIST_DIR = $DistDir
    $frontend = Start-Process -FilePath (Get-Command node).Source `
        -ArgumentList @('node_modules/next/dist/bin/next', 'start', '-H', $BackendHost, '-p', "$FrontendPort") `
        -WorkingDirectory $FrontendDir -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $StateDir 'frontend.out.log') `
        -RedirectStandardError (Join-Path $StateDir 'frontend.err.log')

    Start-Sleep -Milliseconds 500
    $records = @(
        $mailpit | Where-Object { $_ }
        [pscustomobject]@{ role = 'backend'; pid = $backend.Id; port = $BackendPort; commandLine = (Get-CommandLine $backend.Id) }
        [pscustomobject]@{ role = 'frontend'; pid = $frontend.Id; port = $FrontendPort; commandLine = (Get-CommandLine $frontend.Id) }
    )
    Write-ProcessRecords $records

    $deadline = (Get-Date).AddSeconds(60)
    foreach ($record in @($records | Where-Object { $_.role -ne 'mailpit' })) {
        while (-not (Test-PortListening $record.port)) {
            if ((Get-Date) -gt $deadline) {
                throw "The $($record.role) did not listen on port $($record.port) within 60 s; run -Stop. See storage/app/browser-test/$($record.role).err.log."
            }
            Start-Sleep -Milliseconds 500
        }
        $owner = (Get-NetTCPConnection -LocalPort $record.port -State Listen | Select-Object -First 1).OwningProcess
        if ($owner -ne $record.pid) {
            Write-Warning "Port $($record.port) is owned by process $owner, not the recorded $($record.pid)."
        }
    }
    Write-Host "Started: backend http://${BackendHost}:$BackendPort (pid $($backend.Id)), frontend http://${BackendHost}:$FrontendPort (pid $($frontend.Id)), $(if ($mailpit) { "test Mailpit (pid $($mailpit.pid))" } else { 'no Mailpit' })."
    return
}

if ($StopMailpit -or $StartMailpit) {
    if (-not (Test-Path -LiteralPath $ProcessFile)) {
        throw 'No recorded processes: the test environment is not running. Refused.'
    }
    $records = Read-ProcessRecords
    $mailpit = @($records | Where-Object { $_.role -eq 'mailpit' })
    if ($mailpit.Count -ne 1) {
        throw 'No recorded test Mailpit (started with -WithoutMailpit?). Refused.'
    }
    $mailpit = $mailpit[0]

    if ($StopMailpit) {
        Assert-RecordedMailpit $mailpit
        Stop-Process -Id ([int] $mailpit.pid)
        Wait-PortsClosed @($MailpitSmtpPort, $MailpitHttpPort)
        $mailpit.state = 'stopped'
        Write-ProcessRecords $records
        Write-Host "Stopped the test Mailpit (pid $($mailpit.pid)); ports $MailpitSmtpPort and $MailpitHttpPort are closed."
        return
    }

    if ($mailpit.state -ne 'stopped') {
        throw 'The recorded test Mailpit was not stopped by -StopMailpit. Refused.'
    }
    if ($null -ne (Get-CommandLine ([int] $mailpit.pid)) -and (Get-CommandLine ([int] $mailpit.pid)) -eq $mailpit.commandLine) {
        throw "The recorded test Mailpit (pid $($mailpit.pid)) is still running. Refused."
    }
    $exe = Resolve-ApprovedMailpit $MailpitPath
    if ($exe -ne $mailpit.executablePath) {
        throw 'The Mailpit executable differs from the recorded one. Refused.'
    }
    $restarted = Start-TestMailpit $exe
    $mailpit.pid = $restarted.pid
    $mailpit.commandLine = $restarted.commandLine
    $mailpit.state = 'running'
    Write-ProcessRecords $records
    Write-Host "Restarted the test Mailpit (pid $($restarted.pid))."
    return
}

if ($Stop) {
    if (-not (Test-Path -LiteralPath $ProcessFile)) {
        Write-Host 'No recorded processes; nothing to stop.'
        Remove-MailpitDirectory
        return
    }
    $records = Read-ProcessRecords
    $stoppedMailpit = $false
    foreach ($record in $records) {
        $hasState = $record.PSObject.Properties.Name -contains 'state'
        if ($hasState -and $record.state -eq 'stopped') {
            Write-Host "The $($record.role) was already stopped."
            continue
        }
        $current = Get-CommandLine ([int] $record.pid)
        if ($null -eq $current) {
            Write-Host "The $($record.role) (pid $($record.pid)) is no longer running."
        } elseif ($current -ne $record.commandLine) {
            Write-Warning "pid $($record.pid) now has a different command line; it is not ours and was not stopped."
        } elseif ($record.role -eq 'mailpit' -and (Get-ExecutablePath ([int] $record.pid)) -ne $record.executablePath) {
            Write-Warning "pid $($record.pid) now has a different executable; it is not ours and was not stopped."
        } else {
            Stop-Process -Id ([int] $record.pid)
            Write-Host "Stopped the $($record.role) (pid $($record.pid))."
            if ($record.role -eq 'mailpit') { $stoppedMailpit = $true }
        }
    }
    if ($stoppedMailpit) { Wait-PortsClosed @($MailpitSmtpPort, $MailpitHttpPort) }
    Remove-Item -LiteralPath $ProcessFile
    Remove-MailpitDirectory
    return
}
