$ErrorActionPreference = 'Stop'
$sourceRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$proofRoot = Join-Path $sourceRoot ('storage/install-proof-' + [guid]::NewGuid().ToString('N').Substring(0,12))
New-Item -ItemType Directory -Path $proofRoot | Out-Null
foreach ($name in @('VERSION','composer.json','composer.lock','config.example.php','src','bin','database','index.php','router.php','assets','resources','templates')) {
    Copy-Item -LiteralPath (Join-Path $sourceRoot $name) -Destination $proofRoot -Recurse
}
New-Item -ItemType Directory -Path (Join-Path $proofRoot 'storage') | Out-Null
Push-Location $proofRoot
$webProcess = $null
try {
    & composer install --no-dev --no-interaction --no-scripts --classmap-authoritative
    if ($LASTEXITCODE -ne 0) { throw 'Clean composer install failed.' }
    & composer check-platform-reqs --no-dev
    if ($LASTEXITCODE -ne 0) { throw 'Platform requirements failed.' }
    & php bin/console.php config:init
    if ($LASTEXITCODE -ne 0) { throw 'Configuration init failed.' }
    & php -r '$c=require "config.php";$c["database"]=["driver"=>"sqlite","sqlite_path"=>getcwd()."/storage/install.sqlite"];$c["app"]["base_url"]="http://127.0.0.1:3002";file_put_contents("config.php","<?php\nreturn ".var_export($c,true).";\n");'
    if ($LASTEXITCODE -ne 0) { throw 'Isolated configuration failed.' }
    & php bin/console.php migrate
    if ($LASTEXITCODE -ne 0) { throw 'Clean migrations failed.' }
    & php bin/console.php migrate
    if ($LASTEXITCODE -ne 0) { throw 'Repeated migrations failed.' }
    & php bin/console.php user:seed --development
    if ($LASTEXITCODE -ne 0) { throw 'Development seed failed.' }
    & php bin/console.php system:health-check
    if ($LASTEXITCODE -ne 0) { throw 'Health check failed.' }
    $webProcess=Start-Process -FilePath (Get-Command php).Source -ArgumentList @('-S','127.0.0.1:3002','-t','.','router.php') -WorkingDirectory $proofRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $proofRoot 'storage/http.log') -RedirectStandardError (Join-Path $proofRoot 'storage/http-error.log')
    $login=$null
    for($attempt=0;$attempt -lt 30;$attempt++) {
        try { $login=Invoke-WebRequest -Uri 'http://127.0.0.1:3002/login';break }
        catch { Start-Sleep -Milliseconds 100 }
    }
    if (!$login -or $login.StatusCode -ne 200 -or !$login.Content.Contains('jeX')) { throw 'Fresh HTTP login failed.' }
    $releaseVersion=(Get-Content -LiteralPath 'VERSION' -Raw).Trim()
    $cssUrl='/assets/app.css?v=' + $releaseVersion
    if (!$login.Content.Contains('href="' + $cssUrl + '"') -or ([regex]::Matches($login.Content,'<!doctype','IgnoreCase')).Count -ne 1) { throw 'Malformed login HTML or stylesheet URL.' }
    $css=Invoke-WebRequest -Uri ('http://127.0.0.1:3002' + $cssUrl)
    if ($css.StatusCode -ne 200 -or $css.Headers.'Content-Type' -notmatch 'text/css') { throw 'Versioned stylesheet MIME check failed.' }
    foreach ($path in @('/config.php','/composer.json','/storage/install.sqlite','/bin/console.php','/assets/missing.css','/assets/%2e%2e/composer.json')) {
        $response=Invoke-WebRequest -Uri ('http://127.0.0.1:3002' + $path) -SkipHttpErrorCheck
        if ($response.StatusCode -ne 404) { throw "Unexpected HTTP status for $path." }
    }
    $versionPath=Join-Path $proofRoot 'VERSION'
    $versionBytes=[IO.File]::ReadAllBytes($versionPath)
    try {
        [IO.File]::WriteAllText($versionPath,'invalid-version')
        $broken=Invoke-WebRequest -Uri 'http://127.0.0.1:3002/login' -SkipHttpErrorCheck
        if ($broken.StatusCode -ne 500 -or ([regex]::Matches($broken.Content,'<!doctype','IgnoreCase')).Count -ne 1 -or !$broken.Content.Contains('href="/assets/app.css"') -or $broken.Content.Contains('href="<!doctype')) { throw 'Error renderer leaked partial HTML.' }
    } finally { [IO.File]::WriteAllBytes($versionPath,$versionBytes) }
    $api=Invoke-WebRequest -Uri 'http://127.0.0.1:3002/api/v1/tasks' -SkipHttpErrorCheck
    if ($api.StatusCode -ne 404) { throw 'Removed module endpoint is still available.' }
    Write-Output 'Clean installation passed: production dependencies, new isolated SQLite, migrations twice, seed, health, HTTP login and removed API endpoint guard.'
    Write-Output ('Proof directory: ' + $proofRoot)
} finally {
    if($webProcess -and !$webProcess.HasExited) { Stop-Process -Id $webProcess.Id }
    Pop-Location
}
