# Build and optimize fullstack React + Laravel application for Wasmer Edge deployment
$ErrorActionPreference = "Stop"

Write-Host "=========================================" -ForegroundColor Cyan
Write-Host " Building Fullstack App for Wasmer Edge" -ForegroundColor Cyan
Write-Host "=========================================" -ForegroundColor Cyan

$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$publicDir = Join-Path $scriptDir "public"

# 1. Build Frontend directly into public/
Write-Host "`n[1/5] Building React Frontend with Vite..." -ForegroundColor Yellow
Push-Location $scriptDir
try {
    npm run build

    # 2. Install production Composer dependencies and optimize autoloader
    Write-Host "`n[2/5] Installing production Composer dependencies (--no-dev -o)..." -ForegroundColor Yellow
    composer install --no-dev --optimize-autoloader --no-interaction

    # 3. Cache env-independent Laravel artifacts (do NOT run config:cache so app.yaml runtime env vars remain active)
    Write-Host "`n[3/5] Caching Laravel routes, views, and events..." -ForegroundColor Yellow
    php artisan config:clear
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
} finally {
    Pop-Location
}

# 4. Verify Built Public Assets
Write-Host "`n[4/5] Verifying compiled assets in Laravel public directory..." -ForegroundColor Yellow
$indexHtml = Join-Path $publicDir "index.html"
$assetsDir = Join-Path $publicDir "assets"
if ((Test-Path $indexHtml) -and (Test-Path $assetsDir)) {
    Write-Host "  -> Verified index.html and assets/ in $publicDir" -ForegroundColor Green
} else {
    Write-Error "Compiled frontend assets were not generated in $publicDir."
}

# 5. Validation
Write-Host "`n[5/5] Validating Wasmer configuration..." -ForegroundColor Yellow
$wasmerToml = Join-Path $scriptDir "wasmer.toml"
$appYaml = Join-Path $scriptDir "app.yaml"
if ((Test-Path $wasmerToml) -and (Test-Path $appYaml)) {
    Write-Host "  -> wasmer.toml and app.yaml verified in $scriptDir" -ForegroundColor Green
} else {
    Write-Warning "Wasmer configuration files missing in $scriptDir"
}

Write-Host "`n=========================================" -ForegroundColor Green
Write-Host " Build Complete & Ready for Wasmer Deploy!" -ForegroundColor Green
Write-Host " Deploy to Wasmer Edge:" -ForegroundColor White
Write-Host "   & `"`$HOME\.wasmer\bin\wasmer.exe`" deploy" -ForegroundColor Cyan
Write-Host " (Run 'composer install' afterward if you want to run PHPUnit locally.)" -ForegroundColor DarkGray
Write-Host "=========================================" -ForegroundColor Green
