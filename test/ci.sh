#!/bin/bash
# Non-interactive, sudo-free CI test suite for PCon.

set -euo pipefail

DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" >/dev/null 2>&1 && pwd )"
ROOT="$( cd "$DIR/.." >/dev/null 2>&1 && pwd )"

echo "=== PHP Version ==="
php -v

echo ""
echo "=== 1. PHP Syntax & Compile-Time Deprecation Lint ==="
lint_file() {
    local target="$1"
    local out
    out="$(php -d error_reporting=-1 -d display_errors=1 -l "$target" 2>&1)"
    echo "$out"
    if echo "$out" | grep -E "(Deprecated:|Warning:|Notice:|Fatal error:|Parse error:)" >/dev/null; then
        echo "FAIL: PHP lint reported warning/deprecation in $target" >&2
        return 1
    fi
}

lint_file "$ROOT/pcon"
while IFS= read -r -d '' file; do
    lint_file "$file"
done < <(find "$ROOT/src" "$ROOT/test" -name '*.php' -print0 | sort -z)

echo ""
echo "=== 2. Unit Tests ==="
php -d error_reporting=-1 -d display_errors=1 "$ROOT/test/unit.php"

echo ""
echo "=== 3. End-to-End Create, Run, Package, Run Smoke Test ==="
WORK_DIR="$(mktemp -d)"
FAKE_HOME="$WORK_DIR/home"
mkdir -p "$FAKE_HOME"
trap 'rm -rf "$WORK_DIR"' EXIT

run_checked() {
    local desc="$1"
    shift
    echo "--- $desc ---"
    local out
    out="$(HOME="$FAKE_HOME" "$@" 2>&1)"
    echo "$out"
    if echo "$out" | grep -E "(PHP Deprecated:|Deprecated:|PHP Warning:|PHP Notice:|Fatal error:|Parse error:)" >/dev/null; then
        echo "FAIL: PHP warning/deprecation detected during: $desc" >&2
        return 1
    fi
}

run_checked "pcon version" "$ROOT/pcon" version --no-update-version-url
run_checked "pcon help" "$ROOT/pcon" help --no-update-version-url

run_checked "pcon create" "$ROOT/pcon" create \
    "Example Test Tool" \
    "chrisputnam9" \
    "A simple example tool, used to test PCon tooling." \
    "https://raw.githubusercontent.com/chrisputnam9/pcon/master/test/dist/test-readme.md" \
    "_test" \
    "$WORK_DIR" \
    "true" \
    --no-update-version-url

TOOL_EXEC="$WORK_DIR/_test/example-test-tool"
TOOL_SRC="$WORK_DIR/_test/src/example-test-tool.php"

lint_file "$TOOL_EXEC"
lint_file "$TOOL_SRC"

run_checked "generated tool version" "$TOOL_EXEC" version --no-update-version-url
run_checked "generated tool help" "$TOOL_EXEC" help --no-update-version-url
run_checked "generated tool help test" "$TOOL_EXEC" help test --no-update-version-url
run_checked "generated tool test" "$TOOL_EXEC" test --no-update-version-url
run_checked "generated tool test custom" "$TOOL_EXEC" test "Custom Message" --verbose --stamp-lines --no-update-version-url

run_checked "pcon package" "$ROOT/pcon" package "$TOOL_EXEC" --verbose --no-update-version-url

PACKAGED_EXEC="$WORK_DIR/_test/dist/example-test-tool"
lint_file "$PACKAGED_EXEC"

run_checked "packaged tool version" "$PACKAGED_EXEC" version --no-update-version-url
run_checked "packaged tool help" "$PACKAGED_EXEC" help --no-update-version-url
run_checked "packaged tool test" "$PACKAGED_EXEC" test --no-update-version-url
run_checked "packaged tool test custom" "$PACKAGED_EXEC" test "Packaged Message" --verbose --stamp-lines --no-update-version-url

echo ""
echo "=== ALL CI CHECKS PASSED ==="
