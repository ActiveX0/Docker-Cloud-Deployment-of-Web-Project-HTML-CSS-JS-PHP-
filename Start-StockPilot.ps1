$ErrorActionPreference = 'Stop'
$project = $PSScriptRoot.TrimEnd('\')

# First use Bilal's Ubuntu WSL installation. The project is copied to Linux only once.
if (Get-Command wsl.exe -ErrorAction SilentlyContinue) {
    Write-Host 'Trying Ubuntu-26.04 WSL Docker...'
    & wsl.exe -d Ubuntu-26.04 --cd $project -- bash -lc 'if [ ! -d ~/inventory-agent ]; then cp -r . ~/inventory-agent; fi; cd ~/inventory-agent && bash ./start-stockpilot.sh'
    if ($LASTEXITCODE -eq 0) { exit 0 }
    Write-Host 'WSL setup was unavailable; checking Docker Desktop on Windows...' -ForegroundColor Yellow
}

if (-not (Get-Command docker.exe -ErrorAction SilentlyContinue)) {
    Write-Host 'No usable Docker found. Install/start Docker in Ubuntu WSL, or install Docker Desktop for Windows.' -ForegroundColor Red
    exit 1
}
& docker.exe info *> $null
if ($LASTEXITCODE -ne 0) {
    Write-Host 'Docker Desktop is installed but its engine is not running. Start Docker Desktop and retry.' -ForegroundColor Red
    exit 1
}
& docker.exe compose version
if ($LASTEXITCODE -ne 0) {
    Write-Host 'Docker Compose plugin is missing. Update Docker Desktop and retry.' -ForegroundColor Red
    exit 1
}

Push-Location $project
try {
    if (-not (Test-Path '.env')) { Copy-Item '.env.example' '.env' }
    $envPath = Join-Path $project '.env'
    $contents = [IO.File]::ReadAllText($envPath)
    if ($contents.Contains('ADMIN_PASSWORD=change-this-to-a-long-unique-password')) {
        $bytes = New-Object byte[] 16
        $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
        try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
        $password = [BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
        $contents = $contents.Replace('ADMIN_PASSWORD=change-this-to-a-long-unique-password', "ADMIN_PASSWORD=$password")
        [IO.File]::WriteAllText($envPath, $contents, (New-Object System.Text.UTF8Encoding($false)))
        Write-Host "New admin password (save it now): $password"
    }
    & docker.exe compose up -d --build
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    & docker.exe compose ps
    Write-Host 'Dashboard: http://localhost/'
    Write-Host 'PHP backend: http://localhost/api.php?action=health'
    Start-Process 'http://localhost/'
} finally { Pop-Location }
