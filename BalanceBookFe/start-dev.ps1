$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $PSScriptRoot
$backendPath = Join-Path $projectRoot 'BalanceBookBe'
$port = 8000
$apiProbeUrl = "http://127.0.0.1:$port/api/me"

if (-not (Test-Path -LiteralPath (Join-Path $backendPath 'artisan'))) {
    throw "Laravel tidak ditemukan di '$backendPath'."
}

$phpCommand = Get-Command php -ErrorAction SilentlyContinue
if (-not $phpCommand) {
    throw 'PHP tidak ditemukan di PATH. Pastikan PHP/Laragon sudah tersedia.'
}

$adbCandidates = @()
foreach ($sdkRoot in @($env:ANDROID_HOME, $env:ANDROID_SDK_ROOT, (Join-Path $env:LOCALAPPDATA 'Android\Sdk'))) {
    if ($sdkRoot) {
        $adbCandidates += Join-Path $sdkRoot 'platform-tools\adb.exe'
    }
}

$localProperties = Join-Path $PSScriptRoot 'local.properties'
if (Test-Path -LiteralPath $localProperties) {
    $sdkMatch = Select-String -Path $localProperties -Pattern '^sdk\.dir=(.+)$' | Select-Object -First 1
    if ($sdkMatch) {
        $sdkRoot = $sdkMatch.Matches[0].Groups[1].Value.Replace('\\', '\').Replace('\:', ':')
        $adbCandidates += Join-Path $sdkRoot 'platform-tools\adb.exe'
    }
}

$adbPath = $null
foreach ($candidate in $adbCandidates) {
    if (Test-Path -LiteralPath $candidate) {
        $adbPath = $candidate
        break
    }
}
if (-not $adbPath) {
    $adbCommand = Get-Command adb -ErrorAction SilentlyContinue
    if ($adbCommand) {
        $adbPath = $adbCommand.Source
    }
}
if (-not $adbPath) {
    throw 'ADB tidak ditemukan. Instalasikan Android platform-tools atau konfigurasikan SDK di local.properties.'
}

$deviceOutput = @(& $adbPath devices -l)
if ($LASTEXITCODE -ne 0) {
    throw 'Gagal menjalankan adb devices.'
}

$deviceSerials = @()
foreach ($line in ($deviceOutput | Select-Object -Skip 1)) {
    $columns = $line.Trim() -split '\s+'
    if ($columns.Count -ge 2 -and $columns[1] -eq 'device') {
        $deviceSerials += $columns[0]
    }
}
if ($deviceSerials.Count -eq 0) {
    Write-Host ($deviceOutput -join [Environment]::NewLine)
    throw 'Tidak ada perangkat USB berstatus device. Periksa kabel dan aktifkan USB debugging.'
}

function Get-ApiProbeStatus {
    try {
        $response = Invoke-WebRequest -Uri $apiProbeUrl -TimeoutSec 10 -UseBasicParsing
        return [int]$response.StatusCode
    } catch {
        if ($_.Exception.Response) {
            return [int]$_.Exception.Response.StatusCode
        }
        return $null
    }
}

$status = Get-ApiProbeStatus
if ($status -eq 200 -or $status -eq 401) {
    Write-Host "Backend Laravel sudah aktif pada port $port."
} elseif ($null -ne $status) {
    throw "Port $port merespons HTTP $status, bukan endpoint API BalanceBook yang diharapkan."
} else {
    Write-Host "Menunggu Laravel merespons di port $port..."
    $ready = $false
    for ($attempt = 0; $attempt -lt 3; $attempt++) {
        $status = Get-ApiProbeStatus
        if ($status -eq 200 -or $status -eq 401) {
            $ready = $true
            break
        }
        if ($null -ne $status) {
            throw "Backend merespons HTTP $status, bukan endpoint API BalanceBook yang diharapkan."
        }
        Start-Sleep -Seconds 1
    }
    if (-not $ready) {
        throw "Backend tidak merespons dalam sekitar 30 detik. Periksa jendela server Laravel."
    }
    Write-Host "Backend Laravel aktif pada port $port."
}

foreach ($serial in $deviceSerials) {
    & $adbPath -s $serial reverse "tcp:$port" "tcp:$port"
    if ($LASTEXITCODE -ne 0) {
        throw "Gagal mengaktifkan USB reverse untuk perangkat $serial."
    }
    Write-Host "[OK] $serial : tcp:$port -> tcp:$port"
}

Write-Host "Android dapat mengakses API di http://localhost:$port/api/"
