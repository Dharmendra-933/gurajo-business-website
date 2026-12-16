#!/bin/bash
# Double-click this file in Finder to preview the site at http://localhost:8000
# If PHP isn't installed, a portable PHP 8.4 is downloaded once into ~/.gurajo-php (nothing system-wide).

cd "$(dirname "$0")" || { echo "Could not open the project folder."; read -r -p "Press Enter to close…"; exit 1; }

PHP_BIN="$(command -v php)"
if [ -z "$PHP_BIN" ]; then
  PHP_DIR="$HOME/.gurajo-php"
  PHP_BIN="$PHP_DIR/php"
  if [ ! -x "$PHP_BIN" ]; then
    ARCH="$(uname -m)"
    [ "$ARCH" = "arm64" ] && ARCH="aarch64"
    URL="https://dl.static-php.dev/static-php-cli/common/php-8.4.23-cli-macos-${ARCH}.tar.gz"
    echo "PHP not found — downloading portable PHP for ${ARCH}…"
    mkdir -p "$PHP_DIR"
    if ! curl -fL --progress-bar "$URL" -o "$PHP_DIR/php.tgz"; then
      echo "Download failed. Check your internet connection, or install PHP with:  brew install php"
      read -r -p "Press Enter to close…"; exit 1
    fi
    tar -xzf "$PHP_DIR/php.tgz" -C "$PHP_DIR" && rm -f "$PHP_DIR/php.tgz"
    chmod +x "$PHP_BIN" 2>/dev/null
  fi
fi

if ! "$PHP_BIN" -v >/dev/null 2>&1; then
  echo "PHP could not start ($PHP_BIN)."
  echo "If macOS blocked it: System Settings → Privacy & Security → 'Allow Anyway', then run this again."
  read -r -p "Press Enter to close…"; exit 1
fi

if lsof -nP -iTCP:8000 -sTCP:LISTEN >/dev/null 2>&1; then
  echo "Port 8000 is already in use — opening the browser anyway."
  open "http://localhost:8000"; exit 0
fi

echo ""
echo "  Gurajo Paris Business is running → http://localhost:8000"
echo "  Keep this window open. Press Ctrl+C to stop."
echo ""
(sleep 1.5 && open "http://localhost:8000") &
APP_ENV=development "$PHP_BIN" -d upload_max_filesize=10M -d post_max_size=64M -d max_file_uploads=20 -d memory_limit=256M -S localhost:8000 router.php
