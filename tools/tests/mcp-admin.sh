#!/usr/bin/env bash
# The "AI & MCP" settings routes for Domain For Sale (free) and Domain For
# Sale Pro, on this site's own database, with MCP off (the screen has to work
# then). Everything the test writes is rolled back (mcp-admin.php).
#
#   tools/tests/mcp-admin.sh [free|pro|all]
#
# Needs the Local site running and its shell (source ../.envrc from public/),
# WordPress 6.9+ and the MCP Adapter plugin active.
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
eds=(pro free); [ "${1:-all}" != all ] && eds=("$1")
status=0
for ed in "${eds[@]}"; do
  echo "== $ed"
  req=()
  [ "$ed" = free ] && req+=(--require="$HERE/_free-only.php")
  out="$(wp eval-file "$HERE/mcp-admin.php" ${req[@]+"${req[@]}"} 2>&1 | grep -v 'Deprecated' || true)"
  echo "$out"
  echo "$out" | grep -q ' 0 failed$' || status=1
done
exit $status
