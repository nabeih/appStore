param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('runtime', 'queue')]
    [string] $Role
)

$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..\..')).Path
$identity = [System.Text.Encoding]::UTF8.GetBytes("$projectRoot|$Role")
$digest = [System.Security.Cryptography.SHA256]::Create().ComputeHash($identity)
$mutexName = 'Local\AppStoreVisual-' + [System.BitConverter]::ToString($digest, 0, 8).Replace('-', '')
$mutex = New-Object System.Threading.Mutex($false, $mutexName)
$ownsMutex = $false

try {
    try {
        $ownsMutex = $mutex.WaitOne(0)
    } catch [System.Threading.AbandonedMutexException] {
        $ownsMutex = $true
    }
    if (-not $ownsMutex) {
        Write-Output "The $Role service is already supervised for this AppStore instance."
        exit 0
    }

    Push-Location $projectRoot
    try {
        while ($true) {
            if ($Role -eq 'runtime') {
                & php artisan app:visual-runtime --threads=1 --no-interaction
            } else {
                & php artisan queue:work ai_database --queue=ai-indexing --sleep=2 --tries=3 --timeout=60 --max-time=3600 --no-interaction
            }
            Write-Output "$Role stopped with exit code $LASTEXITCODE; restarting in five seconds."
            Start-Sleep -Seconds 5
        }
    } finally {
        Pop-Location
    }
} finally {
    if ($ownsMutex) {
        $mutex.ReleaseMutex()
    }
    $mutex.Dispose()
}
