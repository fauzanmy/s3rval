#!/usr/bin/env bash
# Builds a ready-to-install package: bin/release.sh 1.0.0 -> dist/s3rval-1.0.0.zip
# Needs Node, Composer and zip on the machine that builds it, not on the target server.
set -euo pipefail

version="${1:-}"
if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    echo "Usage: bin/release.sh VERSION, e.g. bin/release.sh 1.0.0" >&2
    exit 1
fi

root="$(cd "$(dirname "$0")/.." && pwd)"
archive="$root/dist/s3rval-$version.zip"
cd "$root"

for tool in npm composer php zip; do
    command -v "$tool" > /dev/null || { echo "$tool is required." >&2; exit 1; }
done
[[ -d node_modules ]] || { echo "Install the build tools first (npm install or pnpm install)." >&2; exit 1; }
[[ ! -e "$archive" ]] || { echo "$archive already exists. Use another version or remove it." >&2; exit 1; }

npm run build

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
stage="$work/s3rval"
mkdir -p "$stage/storage/cache" "$stage/storage/logs" "$root/dist"

# Only what is named here is included, so .env, logs and other files cannot slip in
cp -R app bootstrap config public routes views "$stage/"
cp composer.json composer.lock .env.example README.md THIRD-PARTY-NOTICES.md "$stage/"
[[ ! -f LICENSE ]] || cp LICENSE "$stage/"
touch "$stage/storage/cache/.gitkeep" "$stage/storage/logs/.gitkeep"
printf '%s\n' "$version" > "$stage/VERSION"

composer install --working-dir="$stage" --no-dev --optimize-autoloader --no-interaction --no-progress

# The package must be able to load the SDK after the other AWS services are removed
(cd "$stage" && php -r 'require "vendor/autoload.php"; new Aws\S3\S3Client(["region" => "us-east-1", "credentials" => false]);')
for file in public/index.php public/.htaccess public/.user.ini public/assets/css/app.css public/assets/js/app.js public/assets/js/theme.js; do
    [[ -s "$stage/$file" ]] || { echo "$file is missing from the package." >&2; exit 1; }
done
if [[ -n "$(find "$stage" -path "$stage/vendor" -prune -o -name '.env*' ! -name '.env.example' -print)" ]]; then
    echo "The package contains an .env file. Remove it from the copied directories." >&2
    exit 1
fi

(cd "$work" && zip -qr s3rval.zip s3rval)
mv "$work/s3rval.zip" "$archive"
echo "Created $archive ($(du -h "$archive" | cut -f1))"
