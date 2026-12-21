<#
.SYNOPSIS
    Isolated browser-test environment for Feature 002 (research R17; tasks.md T065; quickstart section 5).

.DESCRIPTION
    One action per run:
      -Reset   Guarded reset of brightpath_browser_test: a read-only preflight seeder, then
               migrate:fresh with the fixture seeder (which clears the browser-test photo files).
      -Build   Builds the frontend for the test backend (NEXT_PUBLIC_API_URL=http://127.0.0.1:8001) into
               BRIGHTPATH_NEXT_DIST_DIR=.next-browser-test. If frontend/next.config.ts does not read that variable
               (option (a)), the build would replace frontend/.next, so -AllowDefaultDistDir is required and the
               ordinary build must be rebuilt afterwards (npm run build).
      -Start   Checks that ports 8001 and 3001 are free, starts http://127.0.0.1:8001 (php built-in server with
               Laravel's router) and http://127.0.0.1:3001 (next start), and records their process IDs and
               command lines in storage/app/browser-test/processes.json.
      -Stop    Stops only the recorded processes, after re-verifying each process ID and command line.

    Every setting is a process-only environment variable of this PowerShell process and the processes it starts;
    no environment file is read for secrets or edited. Laravel's environment repository is immutable, so these
    values take precedence over backend/.env. Secrets come from git-ignored files written by the developer:
      storage/app/browser-test/app-key       (php artisan key:generate --show)
      storage/app/browser-test/db-password   (the brightpath_browser_test account password)
    Neither value is ever printed.

    Developer approval: AG-2 (tasks.md). The script refuses the development database and photo root through the
    seeder guards (Database\Seeders\BrowserTest\BrowserTestEnvironment) and refuses a cached configuration.
#>
[CmdletBinding()]
param(
    [switch] $Reset,
    [switch] $Build,
    [switch] $Start,
    [switch] $Stop,
    [switch] $AllowDefaultDistDir
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$actions = @(@($Reset, $Build, $Start, $Stop) | Where-Object { $_ })
if ($actions.Count -ne 1) {
    throw 'Choose exactly one action: -Reset, -Build, -Start or -Stop.'
}

$BackendDir = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$FrontendDir = (Resolve-Path (Join-Path $BackendDir '..\frontend')).Path
$StateDir = Join-Path $BackendDir 'storage\app\browser-test'
$ProcessFile = Join-Path $StateDir 'processes.json'

$BackendHost = '127.0.0.1'
$BackendPort = 8001
$FrontendPort = 3001
$DistDir = '.next-browser-test'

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
    'bt.revoke@browser-test.example'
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

function Test-PortListening([int] $Port) {
    return [bool] (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)
}

function Get-CommandLine([int] $ProcessId) {
    $process = Get-CimInstance Win32_Process -Filter "ProcessId = $ProcessId" -ErrorAction SilentlyContinue
    if ($null -eq $process) { return $null }
    return [string] $process.CommandLine
}

function Test-DistDirSupported {
    $config = Get-Content -LiteralPath (Join-Path $FrontendDir 'next.config.ts') -Raw
    return $config -match 'BRIGHTPATH_NEXT_DIST_DIR'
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
    foreach ($port in @($BackendPort, $FrontendPort)) {
        if (Test-PortListening $port) {
            throw "Port $port is already in use; nothing was started and no existing process was touched."
        }
    }
    $buildDir = if (Test-DistDirSupported) { $DistDir } else { '.next' }
    if (-not (Test-Path -LiteralPath (Join-Path $FrontendDir "$buildDir\BUILD_ID"))) {
        throw "No frontend build in frontend/$buildDir; run -Build first."
    }

    Set-BrowserTestBackendEnvironment
    # The same guards as the reset, before anything is served.
    Invoke-Artisan @('db:seed', '--class=Database\Seeders\BrowserTest\BrowserTestPreflightSeeder', '--no-interaction')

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
        [pscustomobject]@{ role = 'backend'; pid = $backend.Id; port = $BackendPort; commandLine = (Get-CommandLine $backend.Id) },
        [pscustomobject]@{ role = 'frontend'; pid = $frontend.Id; port = $FrontendPort; commandLine = (Get-CommandLine $frontend.Id) }
    )
    $records | ConvertTo-Json | Set-Content -LiteralPath $ProcessFile -Encoding utf8

    $deadline = (Get-Date).AddSeconds(60)
    foreach ($record in $records) {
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
    Write-Host "Started: backend http://${BackendHost}:$BackendPort (pid $($backend.Id)), frontend http://${BackendHost}:$FrontendPort (pid $($frontend.Id))."
    return
}

if ($Stop) {
    if (-not (Test-Path -LiteralPath $ProcessFile)) {
        Write-Host 'No recorded processes; nothing to stop.'
        return
    }
    # Windows PowerShell 5.1 emits a JSON array as one object; assigning it first lets foreach enumerate the items.
    $parsed = Get-Content -LiteralPath $ProcessFile -Raw | ConvertFrom-Json
    $records = foreach ($item in $parsed) { $item }
    foreach ($record in $records) {
        $current = Get-CommandLine ([int] $record.pid)
        if ($null -eq $current) {
            Write-Host "The $($record.role) (pid $($record.pid)) is no longer running."
        } elseif ($current -ne $record.commandLine) {
            Write-Warning "pid $($record.pid) now has a different command line; it is not ours and was not stopped."
        } else {
            Stop-Process -Id ([int] $record.pid)
            Write-Host "Stopped the $($record.role) (pid $($record.pid))."
        }
    }
    Remove-Item -LiteralPath $ProcessFile
    return
}
