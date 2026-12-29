#!/usr/bin/env bash
# Before/after test for the save code (see post-store-parity.php).
#
#   tools/tests/post-store-parity.sh save  <dir>   record both editions into <dir>
#   tools/tests/post-store-parity.sh check <dir>   run again and diff against <dir>
#
# Needs the Local site running and its shell (source ../.envrc from public/).
# Run it from this plugin's folder in the free repo or the Pro repo; both
# editions are tested either way, because both plugins sit side by side.
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
MODE="${1:-}"; DIR="${2:-}"
[ -n "$MODE" ] && [ -n "$DIR" ] || { echo "usage: $0 save|check <dir>"; exit 2; }
mkdir -p "$DIR"
run() { # $1 edition
  if [ "$1" = free ]; then
    wp eval-file "$HERE/post-store-parity.php" --require="$HERE/_free-only.php" 2>/dev/null
  else
    wp eval-file "$HERE/post-store-parity.php" 2>/dev/null
  fi
}
status=0
for ed in pro free; do
  out="$(run "$ed")"
  echo "$out" | grep -q "\"edition\": \"$ed\"" || { echo "FAIL $ed: no result (is the site running?)"; status=1; continue; }
  if [ "$MODE" = save ]; then
    echo "$out" > "$DIR/$ed.json"; echo "saved: $DIR/$ed.json ($(echo "$out" | grep -c '"step"') calls)"
  else
    if diff -u "$DIR/$ed.json" <(echo "$out") > "$DIR/$ed.diff"; then
      echo "same: $ed ($(echo "$out" | grep -c '"step"') calls)"; rm -f "$DIR/$ed.diff"
    else
      echo "DIFFERENT: $ed (see $DIR/$ed.diff)"; status=1
    fi
  fi
done
exit $status
