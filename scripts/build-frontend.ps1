param(
    [string]$ApiBase = "https://antrenol.malaysiawest.cloudapp.azure.com/",
    [string]$OutDir = "build/frontend"
)

$ErrorActionPreference = "Stop"

$repoRoot = Split-Path -Parent $PSScriptRoot
$publicDir = Join-Path $repoRoot "public"
$targetDir = if ([System.IO.Path]::IsPathRooted($OutDir)) { $OutDir } else { Join-Path $repoRoot $OutDir }

if (-not $ApiBase.EndsWith('/')) {
    $ApiBase = "$ApiBase/"
}

if (Test-Path $targetDir) {
    Remove-Item -Path $targetDir -Recurse -Force
}
New-Item -ItemType Directory -Path $targetDir -Force | Out-Null

# Copy static frontend directories and files (exclude index.php, .htaccess, uploads/)
foreach ($dir in @("app", "assets")) {
    $src = Join-Path $publicDir $dir
    if (Test-Path $src) {
        Copy-Item -Path $src -Destination (Join-Path $targetDir $dir) -Recurse -Force
    }
}

foreach ($file in @("credits.html", "favicon.ico", "favicon.svg", "names.json", "robots.txt", "share.jpg")) {
    $src = Join-Path $publicDir $file
    if (Test-Path $src) {
        Copy-Item -Path $src -Destination (Join-Path $targetDir $file) -Force
    }
}

# Generate index.html from public/landing.html (inject <base href="/"> after viewport meta)
$landingHtml = Get-Content -Path (Join-Path $publicDir "landing.html") -Raw -Encoding UTF8
$landingHtml = $landingHtml -replace '(<meta name="viewport"[^>]*>)', "`$1`r`n<base href=`"/`">"
[System.IO.File]::WriteAllText((Join-Path $targetDir "index.html"), $landingHtml, [System.Text.UTF8Encoding]::new($false))

# Generate app.html from public/app.html with placeholders replaced
$appHtml = Get-Content -Path (Join-Path $publicDir "app.html") -Raw -Encoding UTF8
$appHtml = $appHtml.Replace('{{BASE_HREF}}', '/')
$appHtml = $appHtml.Replace('{{API_BASE}}', $ApiBase)
$appHtml = $appHtml.Replace('{{CSRF_TOKEN}}', '')
$appHtml = $appHtml.Replace('{{CSRF_HEADER}}', 'X-CSRF-TOKEN')
[System.IO.File]::WriteAllText((Join-Path $targetDir "app.html"), $appHtml, [System.Text.UTF8Encoding]::new($false))

# Generate staticwebapp.config.json for Azure Static Web Apps
$swaConfig = @'
{
  "navigationFallback": {
    "rewrite": "/app.html",
    "exclude": ["/assets/*", "/app/*", "/favicon.*", "/share.jpg", "/credits.html", "/names.json", "/robots.txt", "/index.html"]
  },
  "globalHeaders": {
    "X-Content-Type-Options": "nosniff",
    "Referrer-Policy": "strict-origin-when-cross-origin"
  }
}
'@
[System.IO.File]::WriteAllText((Join-Path $targetDir "staticwebapp.config.json"), $swaConfig, [System.Text.UTF8Encoding]::new($false))

Write-Host "Built static frontend in $targetDir (API_BASE=$ApiBase)"
