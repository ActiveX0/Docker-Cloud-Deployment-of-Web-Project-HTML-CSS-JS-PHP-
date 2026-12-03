$launcher = Join-Path $PSScriptRoot 'Start-StockPilot.cmd'
if (-not (Test-Path $launcher)) { throw 'Start-StockPilot.cmd was not found beside this script.' }
$desktop = [Environment]::GetFolderPath('Desktop')
$shortcut = (New-Object -ComObject WScript.Shell).CreateShortcut((Join-Path $desktop 'StockPilot.lnk'))
$shortcut.TargetPath = $launcher
$shortcut.WorkingDirectory = $PSScriptRoot
$shortcut.Description = 'Start StockPilot in Ubuntu 26.04 WSL'
$shortcut.Save()
Write-Host "Desktop shortcut created: $desktop\StockPilot.lnk"
