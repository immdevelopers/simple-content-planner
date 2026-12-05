param([string]$PhpPath = '', [ValidateRange(1024,65535)][int]$Port = 8000, [switch]$Build)
$ErrorActionPreference = 'Stop'
$plannerRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
if (-not $PhpPath) {
    $bundledPhp = Join-Path $plannerRoot '../work/runtime/php/php.exe'
    $PhpPath = if (Test-Path -LiteralPath $bundledPhp) { (Resolve-Path -LiteralPath $bundledPhp).Path } else { (Get-Command php -ErrorAction Stop).Source }
}
$PhpPath = (Resolve-Path -LiteralPath $PhpPath).Path
$localEnvPath = Join-Path $plannerRoot '.env'
if (-not (Test-Path -LiteralPath $localEnvPath)) { throw 'Siapkan .env lokal sesuai docs/local-environment.md terlebih dahulu.' }
$localEnv = Get-Content -LiteralPath $localEnvPath -Raw
if ($localEnv -notmatch '(?m)^APP_ENV=["'']?local["'']?\s*$' -or $localEnv -notmatch '(?m)^DB_CONNECTION=["'']?sqlite["'']?\s*$') { throw 'Script ini khusus APP_ENV=local dan DB_CONNECTION=sqlite.' }
$statePath = Join-Path $plannerRoot 'storage/logs/local-environment.json'
if (Test-Path -LiteralPath $statePath) { throw 'Environment sudah memiliki catatan proses. Jalankan scripts/stop-local.ps1 dahulu.' }
$processes = @()
Push-Location $plannerRoot
try {
    & $PhpPath artisan migrate --force
    if ($LASTEXITCODE -ne 0) { throw 'Migrasi database gagal.' }
    & $PhpPath artisan media:cleanup
    if ($LASTEXITCODE -ne 0) { Write-Warning 'Masih ada file yang menunggu pembersihan; periksa storage dan jalankan artisan media:cleanup kembali.' }
    if ($Build -or -not (Test-Path 'public/build/manifest.json')) { & npm.cmd run build; if ($LASTEXITCODE -ne 0) { throw 'Build frontend gagal.' } }
    $logDir = Join-Path $plannerRoot 'storage/logs'
    New-Item -ItemType Directory -Path $logDir -Force | Out-Null
    $portUsed = [System.Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners() | Where-Object Port -eq $Port
    if ($portUsed) { throw "Port $Port sedang dipakai. Gunakan -Port lain atau hentikan server lama terlebih dahulu." }
    $router = Join-Path $plannerRoot 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
    $server = Start-Process -FilePath $PhpPath -ArgumentList @('-d','upload_max_filesize=512M','-d','post_max_size=600M','-d','max_execution_time=600','-S',"127.0.0.1:$Port",('"{0}"' -f $router)) -WorkingDirectory (Join-Path $plannerRoot 'public') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $logDir 'local-server.log') -RedirectStandardError (Join-Path $logDir 'local-server-error.log')
    $processes += $server.Id
    if ($server.WaitForExit(300)) { throw 'Server berhenti saat startup. Periksa storage/logs/local-server-error.log.' }
    if ($localEnv -match '(?im)^TEAM_WORKFLOW_ENABLED=["'']?(true|1)["'']?\s*$') {
        $artisanPath = Join-Path $plannerRoot 'artisan'
        $scheduler = Start-Process -FilePath $PhpPath -ArgumentList @(('"{0}"' -f $artisanPath), 'schedule:work') -WorkingDirectory $plannerRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $logDir 'local-scheduler.log') -RedirectStandardError (Join-Path $logDir 'local-scheduler-error.log')
        $processes += $scheduler.Id
        if ($scheduler.WaitForExit(300)) { throw 'Pengingat tim gagal dijalankan. Periksa storage/logs/local-scheduler-error.log.' }
    }
    @{ root=$plannerRoot; php=$PhpPath; pids=$processes; port=$Port } | ConvertTo-Json | Set-Content -LiteralPath $statePath -Encoding utf8
    Write-Output "Aplikasi: http://127.0.0.1:$Port | Database: SQLite lokal | Log: storage/logs"
} catch {
    foreach ($startedProcessId in $processes) { Stop-Process -Id $startedProcessId -ErrorAction SilentlyContinue }
    throw
} finally { Pop-Location }
