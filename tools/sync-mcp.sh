#!/usr/bin/env bash
# The Domain For Sale MCP module is developed in domain-for-sale/mcp/ and
# bundled byte-identical in Domain For Sale Pro, the same way Eventful Core is
# (eventful/tools/sync-core.sh). The newest bundled copy wins at runtime (see
# mcp/register.php), so bump its version whenever anything under mcp/ changes.
#
# The test harness is mirrored into ../domain-for-sale-pro/tools/ the same
# way, so Pro can run it without this repo. It is developed here only.
#
#   tools/sync-mcp.sh          copy mcp/ and the harness into ../domain-for-sale-pro/
#   tools/sync-mcp.sh --check  exit 1 if any bundled copy differs, or the
#                              module's three version strings disagree
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TARGETS=("$HERE/../domain-for-sale-pro")
HARNESS=(
  tools/tests/_free-only.php
  tools/tests/_mcp-on.php
  tools/tests/mcp-admin.php
  tools/tests/mcp-admin.sh
  tools/tests/mcp-prompts.php
  tools/tests/mcp-prompts.sh
  tools/tests/mcp-read.php
  tools/tests/mcp-read.sh
  tools/tests/mcp-write.php
  tools/tests/mcp-write.sh
  tools/tests/post-store-parity.php
  tools/tests/post-store-parity.sh
)
status=0

# One version in three places: the registrar's function name, the version it
# registers, and Bootstrap::VERSION.
fn_ver="$(sed -n "s/.*function_exists( 'domain_for_sale_mcp_register_\([0-9_]*\)' ).*/\1/p" "$HERE/mcp/register.php" | tr _ .)"
reg_ver="$(sed -n "s/.*DomainForSaleMcp_Versions::register( '\([^']*\)'.*/\1/p" "$HERE/mcp/register.php")"
boot_ver="$(sed -n "s/.*const VERSION = '\([^']*\)'.*/\1/p" "$HERE/mcp/src/Bootstrap.php")"
if [ -z "$fn_ver" ] || [ "$fn_ver" != "$reg_ver" ] || [ "$reg_ver" != "$boot_ver" ]; then
  echo "VERSION MISMATCH: register function $fn_ver, registered $reg_ver, Bootstrap::VERSION $boot_ver"
  status=1
fi

for t in "${TARGETS[@]}"; do
  [ -d "$t" ] || { echo "MISSING: $t"; status=1; continue; }
  if [ "${1:-}" = "--check" ]; then
    if diff -r "$HERE/mcp" "$t/mcp" >/dev/null 2>&1; then echo "in sync: $t/mcp (version $reg_ver)"; else echo "OUT OF SYNC: $t/mcp"; status=1; fi
    h=0
    for f in "${HARNESS[@]}"; do
      if ! cmp -s "$HERE/$f" "$t/$f"; then echo "OUT OF SYNC: $t/$f"; status=1; h=1; fi
    done
    [ $h = 0 ] && echo "in sync: $t (harness, ${#HARNESS[@]} files)"
  else
    [ $status = 0 ] || { echo "not syncing until the version strings agree"; exit $status; }
    mkdir -p "$t/mcp" && rsync -a --delete --exclude=.DS_Store "$HERE/mcp/" "$t/mcp/" && echo "synced: $t/mcp (version $reg_ver)"
    for f in "${HARNESS[@]}"; do
      mkdir -p "$(dirname "$t/$f")" && cp -p "$HERE/$f" "$t/$f"
    done
    echo "synced: $t (harness, ${#HARNESS[@]} files)"
  fi
done
exit $status
