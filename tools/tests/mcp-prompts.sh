#!/usr/bin/env bash
# MCP prompts for Domain For Sale (free) and Domain For Sale Pro, on this
# site's own database. Everything the test writes is rolled back
# (mcp-prompts.php).
#
#   tools/tests/mcp-prompts.sh [free|pro|all]
#
# Needs the Local site running and its shell (source ../.envrc from public/),
# and WordPress 6.9+ (Abilities API). The MCP server checks run when the MCP
# Adapter plugin is active.
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
eds=(pro free); [ "${1:-all}" != all ] && eds=("$1")
status=0
for ed in "${eds[@]}"; do
  echo "== $ed"
  req=(--require="$HERE/_mcp-on.php")
  [ "$ed" = free ] && req+=(--require="$HERE/_free-only.php")
  out="$(wp eval-file "$HERE/mcp-prompts.php" "${req[@]}" 2>&1 | grep -v 'Deprecated' || true)"
  echo "$out"
  echo "$out" | grep -q ' 0 failed$' || status=1
done
exit $status
