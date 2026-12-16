#!/bin/bash
set -euo pipefail

REPO="darkterminal/escpos-printer-server"
INSTALL_DIR="${1:-${HOME}/.local/share/escpos-printer-server}"

detect_platform() {
    local os
    os="$(uname -s)"
    case "$os" in
        Linux) echo "linux" ;;
        Darwin) echo "darwin" ;;
        MINGW*|MSYS*|CYGWIN*) echo "windows" ;;
        *) echo "unknown" ;;
    esac
}

PLATFORM="$(detect_platform)"

if [ "$PLATFORM" = "windows" ]; then
    cat <<'EOF'
ESC/POS Printer Server installer: Windows detected.

Windows installer flow:
  1. Download the Windows bundle from the releases page:
     https://github.com/darkterminal/escpos-printer-server/releases/latest
  2. Extract it.
  3. Run eps-install.bat (installs and starts EPS-WS + EPS-HTTP via NSSM).
  4. For uninstall: run eps-uninstall.bat.

This script does not run Windows binaries from a non-Windows host.
EOF
    exit 0
fi

if [ "$PLATFORM" = "unknown" ]; then
    echo "Unsupported platform: $(uname -s). Aborting." >&2
    exit 1
fi

if ! command -v jq >/dev/null 2>&1; then
    echo "ERROR: jq is required to resolve the latest release asset." >&2
    exit 1
fi

if ! command -v unzip >/dev/null 2>&1; then
    echo "ERROR: unzip is required to extract the bundle." >&2
    exit 1
fi

TAG="$(curl -fsSL "https://api.github.com/repos/${REPO}/releases/latest" | jq -r .tag_name)"
ASSET_URL="$(
    curl -fsSL "https://api.github.com/repos/${REPO}/releases/tags/${TAG}" |
    jq -r '.assets[] | select(.name | startswith("eps-unix-bundle-")) | .browser_download_url' |
    head -n 1
)"

if [ -z "$ASSET_URL" ]; then
    echo "ERROR: eps-unix-bundle asset not found for release ${TAG}." >&2
    exit 1
fi

TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT

stop_and_clean_install() {
  local dir="$1"
  local backup_config=""

  if [ ! -d "$dir" ]; then
    return 0
  fi

  echo "Existing installation found at: $dir"

  if [ -f "$dir/config/printer-settings.json" ]; then
    backup_config="$TMP_DIR/printer-settings.json"
    cp "$dir/config/printer-settings.json" "$backup_config"
    echo "Backed up printer config."
  fi

  if [ -f "$dir/eps.phar" ] && command -v php >/dev/null 2>&1; then
    echo "Stopping running server (if any)..."
    (cd "$dir" && php eps.phar stop >/dev/null 2>&1) || true
  elif [ -f "$dir/eps" ] && command -v php >/dev/null 2>&1; then
    echo "Stopping running server (if any)..."
    (cd "$dir" && php eps stop >/dev/null 2>&1) || true
  fi

  if [ -f "$dir/logs/workerman.pid" ]; then
    local pid
    pid="$(cat "$dir/logs/workerman.pid" 2>/dev/null || true)"
    if [ -n "${pid:-}" ] && kill -0 "$pid" >/dev/null 2>&1; then
      echo "Stopping process $pid..."
      kill "$pid" >/dev/null 2>&1 || true
      sleep 1
      if kill -0 "$pid" >/dev/null 2>&1; then
        kill -9 "$pid" >/dev/null 2>&1 || true
      fi
    fi
  fi

  echo "Removing existing installation directory..."
  rm -rf "$dir"

  if [ -n "$backup_config" ] && [ -f "$backup_config" ]; then
    mkdir -p "$dir/config"
    cp "$backup_config" "$dir/config/printer-settings.json"
    echo "Restored printer config."
  fi
}

stop_and_clean_install "$INSTALL_DIR"
curl -fsSL -o "${TMP_DIR}/eps-unix-bundle.zip" "$ASSET_URL"
mkdir -p "$INSTALL_DIR"
unzip -q "${TMP_DIR}/eps-unix-bundle.zip" -d "$INSTALL_DIR"
chmod +x "${INSTALL_DIR}/eps" "${INSTALL_DIR}/eps.phar" 2>/dev/null || chmod +x "${INSTALL_DIR}/eps"

echo "ESC/POS Printer Server installed to: ${INSTALL_DIR}"
echo "Next steps:"
echo "  cd ${INSTALL_DIR}"
echo "  export EPS_TIMEZONE=Asia/Jakarta   # optional, recommended if Printed At timezone is wrong"
echo "  ./eps"
echo "  # Web UI:    http://localhost:1100"
echo "  # WebSocket: ws://localhost:1945"
