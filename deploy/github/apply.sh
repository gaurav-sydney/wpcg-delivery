#!/usr/bin/env bash
# GitHub settings as code for gaurav-sydney/wpcg-delivery: deploy environments and rulesets. Needs a token with
# repo Administration (write). Idempotent: re-running updates in place.
#
#   deploy/github/apply.sh environments   wpcg-staging (tags deploy/staging/*) and wpcg-prod (tags deploy/prod/*,
#                                         required reviewer gaurav-sydney, no self-review bypass for admins)
#   deploy/github/apply.sh rulesets       main: PRs only, CI checks "contract" and "unit" must pass, no force push
#                                         or deletion; deploy tags: no update/deletion (a deploy tag is a record)
#   deploy/github/apply.sh show           what is set now
#
# Rulesets are NOT applied by delivery sessions: they change how every open PR merges, so Gaurav applies them.
# Secrets are set by Gaurav too (names in context/secrets.md):
#   gh secret set HOSTINGER_SSH_KEY  -R gaurav-sydney/wpcg-delivery --env wpcg-staging < <key file>
#   gh secret set HOSTINGER_SSH_USER -R gaurav-sydney/wpcg-delivery --env wpcg-staging   (and HOST, PORT; same for wpcg-prod)
set -euo pipefail
R=gaurav-sydney/wpcg-delivery
HERE="$(cd "$(dirname "$0")" && pwd)"
REVIEWER_ID=67030541   # gh api users/gaurav-sydney --jq .id

env_with_tags() {  # name, tag pattern, reviewers json
  local name="$1" pattern="$2" reviewers="$3"
  gh api -X PUT "repos/$R/environments/$name" --input - <<JSON >/dev/null
{"wait_timer":0,"prevent_self_review":false,"reviewers":$reviewers,
 "deployment_branch_policy":{"protected_branches":false,"custom_branch_policies":true}}
JSON
  existing="$(gh api "repos/$R/environments/$name/deployment-branch-policies" --jq '.branch_policies[] | "\(.type):\(.name)"')"
  grep -qx "tag:$pattern" <<<"$existing" || gh api -X POST "repos/$R/environments/$name/deployment-branch-policies" \
    -f name="$pattern" -f type=tag >/dev/null
  echo "environment $name: deploys only from tags $pattern; reviewers $reviewers"
}

case "${1:-show}" in
environments)
  env_with_tags wpcg-staging 'deploy/staging/*' '[]'
  env_with_tags wpcg-prod 'deploy/prod/*' "[{\"type\":\"User\",\"id\":$REVIEWER_ID}]"
  ;;
rulesets)
  for f in "$HERE"/rulesets/*.json; do
    name="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["name"])' "$f")"
    id="$(gh api "repos/$R/rulesets" --jq ".[] | select(.name==\"$name\") | .id")"
    if [ -n "$id" ]; then gh api -X PUT "repos/$R/rulesets/$id" --input "$f" >/dev/null; else gh api -X POST "repos/$R/rulesets" --input "$f" >/dev/null; fi
    echo "ruleset $name applied"
  done
  ;;
show)
  gh api "repos/$R/environments" --jq '.environments[] | {name, rules: [.protection_rules[] | .type]}'
  for e in wpcg-staging wpcg-prod; do gh api "repos/$R/environments/$e/deployment-branch-policies" --jq ".branch_policies[] | \"$e: \(.type) \(.name)\"" 2>/dev/null || true; done
  gh api "repos/$R/rulesets" --jq '.[] | "\(.name) \(.target) \(.enforcement)"'
  ;;
*) echo "usage: $0 environments|rulesets|show"; exit 2 ;;
esac
