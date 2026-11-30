$ErrorActionPreference = 'Stop'
$plannerRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$statePath = Join-Path $plannerRoot 'storage/logs/local-environment.json'
if (-not (Test-Path -LiteralPath $statePath)) { Write-Output 'Tidak ada proses yang dicatat oleh start-local.ps1.'; exit }
$state = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json
if ($state.root -ne $plannerRoot) { throw 'Lokasi environment tidak cocok; penghentian dibatalkan.' }
foreach ($localProcessId in $state.pids) {
    $process = Get-CimInstance Win32_Process -Filter "ProcessId=$([int]$localProcessId)"
    if ($process -and $process.ExecutablePath -eq $state.php -and $process.CommandLine.Contains($plannerRoot)) { Stop-Process -Id $process.ProcessId }
}
Remove-Item -LiteralPath $statePath
Write-Output 'Server environment lokal dihentikan.'
