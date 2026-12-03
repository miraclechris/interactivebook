#!/bin/bash
# Runs the ZAP plan as one user, for .github/workflows/security.yml. CI only.
# Fails on any High alert. Medium alerts are listed in the job summary but do not fail.
# Usage: zap_scan.sh <role> <username> <password>
set -u
role=$1
here=$(cd "$(dirname "$0")" && pwd)
work="$GITHUB_WORKSPACE/zap"
mkdir -p "$work/report"
cp "$here/zap_plan.yaml" "$work/"
chmod -R 777 "$work"

cookie=$(cd "$here" && node zap_login.js http://localhost:8080 "$2" "$3") || exit 1

docker run --rm --network host -v "$work:/zap/wrk:rw" \
    -e ZAP_TARGET=http://localhost:8080 -e ZAP_ROLE="$role" \
    -e ZAP_COURSE -e ZAP_CMID -e ZAP_CHAPTER -e ZAP_QUIZITEM -e ZAP_GRADEDITEM \
    -e ZAP_AUTH_HEADER=Cookie -e ZAP_AUTH_HEADER_VALUE="$cookie" -e ZAP_AUTH_HEADER_SITE=localhost \
    zaproxy/zap-stable zap.sh -cmd -autorun /zap/wrk/zap_plan.yaml
status=$?

{
    echo "## ZAP scan as $role"
    cat "$work/report/zap-report-$role.md" 2>/dev/null || echo "No report was written."
} >> "$GITHUB_STEP_SUMMARY"

# Exit code 2 means only warnings (Medium alerts): report them, but pass.
if [ "$status" -eq 2 ]; then
    exit 0
fi
exit "$status"
