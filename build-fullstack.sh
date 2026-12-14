#!/usr/bin/env bash
set -e

echo "========================================="
echo " Building Fullstack App for Wasmer Edge"
echo "========================================="

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PUBLIC_DIR="$SCRIPT_DIR/public"

# 1. Build Frontend directly into public/
echo ""
echo "[1/5] Building React Frontend with Vite..."
cd "$SCRIPT_DIR"
npm run build

# 2. Install production Composer dependencies and optimize autoloader
echo ""
echo "[2/5] Installing production Composer dependencies (--no-dev -o)..."
composer install --no-dev --optimize-autoloader --no-interaction

# 3. Cache env-independent Laravel artifacts (do NOT run config:cache so app.yaml runtime env vars remain active)
echo ""
echo "[3/5] Caching Laravel routes, views, and events..."
php artisan config:clear
php artisan route:cache
php artisan view:cache
php artisan event:cache

# 4. Verify Built Public Assets
echo ""
echo "[4/5] Verifying compiled assets in Laravel public directory..."
if [ -f "$PUBLIC_DIR/index.html" ] && [ -d "$PUBLIC_DIR/assets" ]; then
    echo "  -> Verified index.html and assets/ in $PUBLIC_DIR"
else
    echo "Error: Compiled frontend assets were not generated in $PUBLIC_DIR." >&2
    exit 1
fi

# 5. Validation
echo ""
echo "[5/5] Validating Wasmer configuration..."
if [ -f "$SCRIPT_DIR/wasmer.toml" ] && [ -f "$SCRIPT_DIR/app.yaml" ]; then
    echo "  -> wasmer.toml and app.yaml verified in $SCRIPT_DIR"
fi

echo ""
echo "========================================="
echo " Build Complete & Ready for Wasmer Deploy!"
echo " Deploy to Wasmer Edge:"
echo "   wasmer deploy"
echo " (Run 'composer install' afterward if you want to run PHPUnit locally.)"
echo "========================================="
