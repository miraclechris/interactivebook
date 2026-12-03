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

# Check the session works before scanning, so a broken login cannot pass as a clean scan.
start="http://localhost:8080/mod/interactivebook/view.php?id=$ZAP_CMID"
code=$(curl -s -o "$work/start.html" -w '%{http_code}' -H "Cookie: $cookie" "$start")
if [ "$code" != "200" ]; then
    echo "The book page returned HTTP $code as $role, so the scan would not be logged in."
    sed -e 's/<[^>]*>/ /g' "$work/start.html" | tr -s ' \n' | grep -i -m5 'error\|exception\|debug\|login' || head -c 2000 "$work/start.html"
    exit 1
fi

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
