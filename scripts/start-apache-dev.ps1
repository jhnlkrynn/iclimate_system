<#
.SYNOPSIS
    Serve this copy of iClimate through XAMPP's Apache + four PHP FastCGI workers, next to `php artisan serve`.

.DESCRIPTION
    PHP's built-in server (`php artisan serve`, `php -S`) handles one request at a time and, on Windows, sometimes
    holds a finished response open for ~20 s. Apache with four php-cgi workers serves pages in parallel without that.

    Uses deploy/apache/httpd-iclimate.conf (stand-alone; XAMPP's own httpd.conf is not touched) on its own port and
    its own php-cgi ports, so it can run beside the iClimate Services copy (port 8000, php-cgi 9085-9088).
    Processes started from a terminal stop when that terminal closes. Logs: storage/logs/apache-*.log, php-cgi-dev-*.log.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File scripts\start-apache-dev.ps1            # http://127.0.0.1:8003
    powershell -ExecutionPolicy Bypass -File scripts\start-apache-dev.ps1 -Port 8004 -FcgiBase 9285
    powershell -ExecutionPolicy Bypass -File scripts\start-apache-dev.ps1 -Stop
#>
param(
    [int]$Port = 8003,
    [int]$FcgiBase = 9185,
    [string]$Php = 'C:\php85-cli\php-cgi.exe',
    [string]$ApacheDir = 'C:\xampp\apache',
    [switch]$Stop
)

$ErrorActionPreference = 'Stop'
$Root = Split-Path -Parent $PSScriptRoot
$RootFwd = $Root -replace '\\', '/'
$Conf = "$RootFwd/deploy/apache/httpd-iclimate.conf"
$FcgiPorts = 0..3 | ForEach-Object { $FcgiBase + $_ }
$Logs = Join-Path $Root 'storage\logs'

function Get-DevProcesses {
    Get-CimInstance Win32_Process -Filter "Name='httpd.exe' OR Name='php-cgi.exe'" | Where-Object {
        $cmd = [string]$_.CommandLine
        if ($_.Name -eq 'httpd.exe') {
            # Only the Apache started for this project and port (XAMPP's own httpd has no ICLIMATE_PORT define).
            $cmd -match [regex]::Escape("ICLIMATE_PORT $Port") -and $cmd -match 'httpd-iclimate\.conf'
        } else {
            $m = [regex]::Match($cmd, '-b 127\.0\.0\.1:(\d+)')
            $m.Success -and ($FcgiPorts -contains [int]$m.Groups[1].Value)
        }
    }
}

# Stop what this script started for this port (Apache's child process exits with its parent).
$running = @(Get-DevProcesses)
if ($running.Count -gt 0) {
    $running | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
    Write-Host "Stopped $($running.Count) process(es) for port $Port."
}
if ($Stop) { return }

foreach ($tool in $Php, "$ApacheDir\bin\httpd.exe") {
    if (-not (Test-Path $tool)) { throw "Not found: $tool (pass -Php or -ApacheDir)." }
}
$busy = Get-NetTCPConnection -State Listen -ErrorAction SilentlyContinue | Where-Object { $_.LocalPort -in (@($Port) + $FcgiPorts) }
if ($busy) { throw "Port(s) already in use: $(($busy.LocalPort | Sort-Object -Unique) -join ', '). Pick another -Port / -FcgiBase." }

# php-cgi ends itself after 500 requests by default; 0 = keep serving (nothing here restarts it).
$env:PHP_FCGI_MAX_REQUESTS = '0'
foreach ($fcgi in $FcgiPorts) {
    Start-Process -FilePath $Php -WindowStyle Hidden -WorkingDirectory "$Root\public" `
        -ArgumentList '-d', 'expose_php=0', '-d', 'display_errors=0', '-d', 'display_startup_errors=0', '-d', 'upload_max_filesize=55M', '-d', 'post_max_size=55M', '-d', 'memory_limit=256M', '-b', "127.0.0.1:$fcgi" `
        -RedirectStandardError (Join-Path $Logs "php-cgi-dev-$fcgi.log") -RedirectStandardOutput (Join-Path $Logs "php-cgi-dev-$fcgi.out.log")
}

$defines = @("ICLIMATE_ROOT $RootFwd", "ICLIMATE_APACHE $($ApacheDir -replace '\\', '/')", "ICLIMATE_PORT $Port", 'ICLIMATE_BIND 127.0.0.1') +
    (1..4 | ForEach-Object { "ICLIMATE_FCGI_$_ $($FcgiPorts[$_ - 1])" })
$httpdArgs = @(); foreach ($d in $defines) { $httpdArgs += '-C'; $httpdArgs += "`"Define $d`"" }
$httpdArgs += '-f'; $httpdArgs += "`"$Conf`""
Start-Process -FilePath "$ApacheDir\bin\httpd.exe" -WindowStyle Hidden -ArgumentList $httpdArgs `
    -RedirectStandardError (Join-Path $Logs 'apache-dev-console.log') -RedirectStandardOutput (Join-Path $Logs 'apache-dev-console.out.log')

for ($i = 0; $i -lt 30; $i++) {
    Start-Sleep -Milliseconds 500
    $status = 0
    try {
        # HttpWebRequest, not Invoke-WebRequest: Windows PowerShell 5.1 reports a 302 without its status code.
        $req = [System.Net.HttpWebRequest]::Create("http://127.0.0.1:$Port/login")
        $req.AllowAutoRedirect = $false; $req.Timeout = 10000
        $resp = $req.GetResponse(); $status = [int]$resp.StatusCode; $resp.Close()
    } catch [System.Net.WebException] {
        if ($_.Exception.Response) { $status = [int]$_.Exception.Response.StatusCode }
    }
    if ($status -in 200, 302) { Write-Host "iClimate is on http://127.0.0.1:$Port (Apache + php-cgi $($FcgiPorts -join ', ')). Stop: -Stop"; return }
}
throw "Apache did not answer on port $Port. See storage\logs\apache-error.log and apache-dev-console.log."
