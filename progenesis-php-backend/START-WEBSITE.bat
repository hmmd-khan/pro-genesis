@echo off
setlocal
set "PG_LAUNCHER=%~f0"
set "PG_PROJECT=%~dp0"
title ProGenesis - Start website
powershell.exe -NoLogo -NoProfile -Command "$source=[IO.File]::ReadAllText($env:PG_LAUNCHER); $marker=[regex]::Match($source,'(?m)^:POWERSHELL_PAYLOAD\r?$'); if(-not $marker.Success){throw 'Launcher payload missing.'}; & ([scriptblock]::Create($source.Substring($marker.Index+$marker.Length)))"
set "PG_EXIT=%ERRORLEVEL%"
if not "%PG_EXIT%"=="0" echo Launcher stopped with an error. Read the message above.
echo.
pause
exit /b %PG_EXIT%
:POWERSHELL_PAYLOAD
$ErrorActionPreference = 'Stop'
$port = 8000
$serviceName = 'MySQL80'
$ruleName = 'ProGenesis-LAN-PHP-8000'
$server = $null
function Say([string]$Text, [string]$Color = 'White') { Write-Host $Text -ForegroundColor $Color }
function Quote-PS([string]$Text) { return "'" + $Text.Replace("'", "''") + "'" }
function Rule-Ready([string]$PhpPath) {
    try {
        $rule = Get-NetFirewallRule -Name $ruleName -ErrorAction Stop
        $app = $rule | Get-NetFirewallApplicationFilter
        $ports = $rule | Get-NetFirewallPortFilter
        $addresses = $rule | Get-NetFirewallAddressFilter
        $interfaces = $rule | Get-NetFirewallInterfaceTypeFilter
        return ($rule.Enabled -eq 'True' -and $rule.Direction -eq 'Inbound' -and $rule.Action -eq 'Allow' -and [string]$rule.Profile -eq 'Private' -and $app.Program -ieq $PhpPath -and [string]$ports.LocalPort -eq '8000' -and [string]$ports.Protocol -eq 'TCP' -and [string]$addresses.RemoteAddress -eq 'LocalSubnet' -and [string]$interfaces.InterfaceType -eq 'Wireless')
    } catch { return $false }
}
try {
    Say '=============================================' Cyan
    Say '  PROGENESIS - ONE-CLICK WEBSITE LAUNCHER' Cyan
    Say '=============================================' Cyan
    $root = [IO.Path]::GetFullPath($env:PG_PROJECT)
    $public = Join-Path $root 'public'
    foreach ($file in @('index.html','style.css','app.js','api.php','admin-api.php','assets')) {
        if (-not (Test-Path -LiteralPath (Join-Path $public $file))) { throw "Missing public\$file. Put START-WEBSITE.bat in your progenesis-php-backend folder, with the frontend files inside public." }
    }
    if (-not (Test-Path -LiteralPath (Join-Path $root 'app\config.local.php') -PathType Leaf)) { throw 'Missing app\config.local.php. Restore your existing backend configuration before starting.' }
    $known = Join-Path $env:USERPROFILE 'Downloads\php-8.4.28-nts-Win32-vs17-x64\php.exe'
    $php = $null
    $cmd = Get-Command php.exe -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
    foreach ($candidate in @($known, (Join-Path $root 'php\php.exe'), $(if ($cmd) { $cmd.Source }))) {
        if ($candidate -and (Test-Path -LiteralPath $candidate -PathType Leaf)) { $php = (Get-Item -LiteralPath $candidate).FullName; break }
    }
    if (-not $php) {
        $downloads = Join-Path $env:USERPROFILE 'Downloads'
        $candidate = Get-ChildItem -LiteralPath $downloads -Directory -Filter 'php-*' -ErrorAction SilentlyContinue | Sort-Object LastWriteTime -Descending | ForEach-Object { Join-Path $_.FullName 'php.exe' } | Where-Object { Test-Path -LiteralPath $_ -PathType Leaf } | Select-Object -First 1
        if ($candidate) { $php = (Get-Item -LiteralPath $candidate).FullName }
    }
    if (-not $php) { throw 'PHP not found. Restore your downloaded PHP folder or add php.exe to PATH.' }
    Say "PHP: $php" Gray
    $listeners = @(Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue)
    if ($listeners.Count -gt 0) { throw "Port $port is already in use (process ID(s): $((($listeners | Select-Object -ExpandProperty OwningProcess -Unique)) -join ', ')). Stop the old PHP terminal with Ctrl+C, then launch again. No running process was stopped." }
    # Prefer a real connected Wi-Fi interface, not a VPN adapter.
    $wifi = @()
    try {
        $adapters = @(Get-NetAdapter -Physical -ErrorAction Stop | Where-Object { $_.Status -eq 'Up' -and ($_.NdisPhysicalMedium -in @(1,9) -or [string]$_.NdisPhysicalMedium -match '802\.11|Wireless' -or $_.Name -match 'Wi-?Fi|WLAN|Wireless' -or $_.InterfaceDescription -match '802\.11|Wi-?Fi|Wireless|WLAN') })
        foreach ($adapter in $adapters) {
            $cfg = Get-NetIPConfiguration -InterfaceIndex $adapter.ifIndex -ErrorAction SilentlyContinue
            $profile = Get-NetConnectionProfile -InterfaceIndex $adapter.ifIndex -ErrorAction SilentlyContinue | Select-Object -First 1
            foreach ($addr in @($cfg.IPv4Address)) {
                if ($addr.IPAddress -and $addr.IPAddress -notmatch '^(169\.254\.|127\.|0\.)') {
                    $wifi += [pscustomobject]@{ IP = $addr.IPAddress; Name = $adapter.Name; Private = ($profile.NetworkCategory -eq 'Private'); Gateway = [bool]$cfg.IPv4DefaultGateway }
                }
            }
        }
    } catch { Say 'Wi-Fi detection unavailable; continuing in local-only mode.' Yellow }
    $privateWifi = @($wifi | Where-Object Private | Sort-Object Gateway -Descending)
    $lan = $privateWifi.Count -gt 0
    if ($lan) {
        Say "Private Wi-Fi detected: $($privateWifi[0].Name) ($($privateWifi[0].IP))" Green
    } else {
        Say 'No connected Private Wi-Fi network detected. Website will start for this PC only.' Yellow
        if ($wifi.Count -gt 0) { Say 'If this is your trusted router, set its Network profile type to Private in Windows Wi-Fi settings, then restart the launcher.' Yellow }
    }
    $svc = Get-Service -Name $serviceName -ErrorAction Stop
    $needDb = $svc.Status -ne 'Running'
    $needRule = $lan -and -not (Rule-Ready $php)
    $ruleConfigured = $lan -and -not $needRule
    if ($needDb -or $needRule) {
        Say 'Windows may ask for administrator permission to start MySQL and/or enable the scoped Wi-Fi firewall rule.' Yellow
        # Only the service/firewall helper is elevated. PHP runs normally.
        $helper = '$ErrorActionPreference = ''Stop''; try {'
        if ($needDb) { $helper += " Start-Service -Name '$serviceName'; (Get-Service -Name '$serviceName').WaitForStatus('Running',[TimeSpan]::FromSeconds(30));" }
        if ($needRule) {
            $helper += " if (Get-NetFirewallRule -Name '$ruleName' -ErrorAction SilentlyContinue) { Remove-NetFirewallRule -Name '$ruleName' -ErrorAction Stop };"
            $helper += " New-NetFirewallRule -Name '$ruleName' -DisplayName 'ProGenesis Wi-Fi LAN (PHP 8000)' -Direction Inbound -Action Allow -Enabled True -Profile Private -Protocol TCP -LocalPort $port -RemoteAddress LocalSubnet -InterfaceType Wireless -Program " + (Quote-PS $php) + ' | Out-Null;'
        }
        $helper += ' exit 0 } catch { Write-Host $_.Exception.Message -ForegroundColor Red; Start-Sleep -Seconds 4; exit 1 }'
        $encoded = [Convert]::ToBase64String([Text.Encoding]::Unicode.GetBytes($helper))
        try {
            $elevated = Start-Process -FilePath "$env:SystemRoot\System32\WindowsPowerShell\v1.0\powershell.exe" -ArgumentList @('-NoProfile','-EncodedCommand',$encoded) -Verb RunAs -Wait -PassThru
            if ($elevated.ExitCode -eq 0 -and $needRule) { $ruleConfigured = $true }
            elseif ($elevated.ExitCode -ne 0) { Say 'Administrator setup did not finish successfully.' Yellow }
        } catch { Say 'Administrator permission was declined or unavailable.' Yellow }
    }
    if ((Get-Service -Name $serviceName).Status -ne 'Running') { throw 'MySQL80 is not running. Approve the Windows administrator prompt and try again.' }
    Say '[OK] MySQL80 is running.' Green
    if ($lan -and -not $ruleConfigured -and -not (Rule-Ready $php)) { Say 'Wi-Fi firewall rule could not be verified. Starting in local-only mode.' Yellow; $lan = $false }
    $bind = if ($lan) { '0.0.0.0' } else { '127.0.0.1' }
    if ($lan) { Say '[OK] Scoped Private Wi-Fi firewall rule is configured.' Green }
    Say 'Starting PHP...' Cyan
    $server = Start-Process -FilePath $php -ArgumentList @('-S',"${bind}:$port",'-t','public','router.php') -WorkingDirectory $root -NoNewWindow -PassThru
    $localUrl = "http://127.0.0.1:$port/index.html"
    $ready = $false
    for ($i=0; $i -lt 15; $i++) {
        Start-Sleep -Milliseconds 400
        if ($server.HasExited) { throw "PHP stopped during startup (exit code $($server.ExitCode)). Read the PHP error above." }
        try {
            $r = Invoke-WebRequest -Uri $localUrl -UseBasicParsing -TimeoutSec 2 -ErrorAction Stop
            if ($r.StatusCode -eq 200) { $ready = $true; break }
        } catch { }
    }
    if (-not $ready) { throw 'PHP did not serve index.html. Check the terminal output and public folder.' }
    Say '[OK] Website responds on this computer.' Green
    try {
        $api = Invoke-RestMethod -Uri "http://127.0.0.1:$port/api.php?action=status" -TimeoutSec 5 -ErrorAction Stop
        if ($api.ok -eq $true) { Say '[OK] Participant API responded successfully.' Green } else { Say 'WARNING: Participant API returned an error. Check backend configuration.' Yellow }
    } catch { Say 'WARNING: Participant API did not pass its startup check. Check PHP/MySQL configuration.' Yellow }
    Write-Host ''
    Say 'YOUR WEBSITE LINKS' Cyan
    Say "This PC:       $localUrl" Green
    Say "Admin on PC:   $localUrl#admin" Green
    if ($lan) {
        foreach ($net in $privateWifi) {
            Say "Wi-Fi ($($net.Name)): http://$($net.IP):$port/index.html" Green
        }
        Say 'Share the Wi-Fi URL with participants on the same router. Guest network isolation or other firewall rules can still prevent access.' Gray
    } else { Say 'LAN access is not enabled for this run.' Yellow }
    Say 'Local testing only: HTTP and the PHP development server are not suitable for a live competition.' Yellow
    Say 'Keep this window open. Press Ctrl+C here to stop PHP; MySQL remains running.' Cyan
    try { Start-Process $localUrl -ErrorAction Stop } catch { Say 'Open the displayed address manually in Chrome.' Yellow }
    $server.WaitForExit()
    Say 'PHP server stopped.' Cyan
} catch {
    Say "ERROR: $($_.Exception.Message)" Red
    exit 1
} finally {
    if ($server -and -not $server.HasExited) { Stop-Process -Id $server.Id -ErrorAction SilentlyContinue }
}
