#!/usr/bin/env bash
set -euo pipefail

DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
PHAR="$DIR/eps.phar"

if [ ! -f "$PHAR" ]; then
  echo "eps.phar not found next to this launcher: $PHAR" >&2
  exit 1
fi

exec php "$PHAR" "$@"
