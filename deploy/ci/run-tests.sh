#!/usr/bin/env bash
# Runs the tests one file at a time, each in its own process.
#   bash deploy/ci/run-tests.sh plain            tests that need no database server
#   bash deploy/ci/run-tests.sh postgres         tests that need PostgreSQL (DB_* and PROVISIONING_TEST_DATABASE, ending in _test)
#   bash deploy/ci/run-tests.sh postgres 1/2     the first half of them
set -uo pipefail
cd "$(dirname "$0")/../.."
lane=${1:-} part=${2:-1/1}
[[ $lane == plain || $lane == postgres ]] && [[ $part =~ ^([1-9])/([1-9])$ ]] || { echo 'Usage: run-tests.sh plain|postgres [part/parts]' >&2; exit 2; }
n=${BASH_REMATCH[1]} of=${BASH_REMATCH[2]} i=0 ran=0
if [[ $lane == postgres && ${PROVISIONING_TEST_DATABASE:-} != *_test ]]; then echo 'PROVISIONING_TEST_DATABASE must name a database ending in _test.' >&2; exit 2; fi
failed=()
# In the postgres lane a skipped test means the database was not used, so that fails too.
strict=()
if [[ $lane == postgres ]]; then strict=(--fail-on-skipped); fi
while IFS= read -r file; do
    if grep -qE 'PROVISIONING_TEST_DATABASE|McpSiteTestCase|MakesStores' "$file"; then needs=postgres; else needs=plain; fi
    [[ $needs == "$lane" ]] || continue
    (( i++ % of == n - 1 )) || continue
    ran=$((ran + 1))
    if out=$(php -d memory_limit=1024M vendor/bin/phpunit --no-progress --colors=never --do-not-cache-result "${strict[@]}" "$file" 2>&1 < /dev/null); then
        echo "ok    $file: $(grep -E '^(OK|Tests:)' <<< "$out" | tail -1)"
    else
        failed+=("$file")
        echo "FAIL  $file"
        tail -60 <<< "$out"
        # Shown on the summary page of the run too, so the reason can be read without opening the log.
        if [[ -n ${GITHUB_ACTIONS:-} ]]; then
            why=$(grep -m1 -A25 -E '^There (was|were) |Fatal error' <<< "$out" || tail -25 <<< "$out")
            why=${why:0:3000}
            why=${why//'%'/%25} why=${why//$'\r'/} why=${why//$'\n'/%0A}
            echo "::error file=$file::$why"
        fi
    fi
done < <(find tests -name '*Test.php' | LC_ALL=C sort)
echo "$ran files, ${#failed[@]} failed."
if (( ran == 0 )); then echo 'No test was found.' >&2; exit 1; fi
if (( ${#failed[@]} )); then printf 'Failed: %s\n' "${failed[@]}"; exit 1; fi
