#!/usr/bin/env bash
# Make and push a deploy tag. Pushing the tag starts .github/workflows/deploy.yml; nothing changes before the tag exists.
#
#   deploy/release.sh staging [<ref>]   tag <ref> (default HEAD) as deploy/staging/<UTC time>-<short sha> and push it
#   deploy/release.sh prod [<ref>]      the same for prod; <ref> must be on origin/main, and the run waits for
#                                       Gaurav's approval in the wpcg-prod environment
#   DRY_RUN=1 deploy/release.sh ...     print the tag, push nothing
#
# Roll back: GitHub > Actions > Deploy (wpcg-delivery) > Run workflow, tag = the previous deploy tag, dry_run = false
# (or: gh workflow run deploy.yml -f tag=<previous tag> -f dry_run=false). See context/runbooks/DEPLOY.md.
set -euo pipefail
ENV="${1:-}"; REF="${2:-HEAD}"
case "$ENV" in staging|prod) ;; *) echo "usage: $0 staging|prod [<ref>]"; exit 2 ;; esac
git fetch -q origin main --tags
SHA="$(git rev-parse --verify "$REF^{commit}")"
if [ "$ENV" = prod ] && ! git merge-base --is-ancestor "$SHA" origin/main; then
  echo "refusing: $REF (${SHA:0:7}) is not on origin/main; prod deploys only merged commits"; exit 1
fi
if ! git branch -r --contains "$SHA" | grep -q .; then
  echo "refusing: ${SHA:0:7} is not on any pushed branch; push it first so CI has tested it"; exit 1
fi
TAG="deploy/$ENV/$(date -u +%Y%m%d-%H%M%S)-${SHA:0:7}"
PREV="$(git tag --list "deploy/$ENV/*" --sort=creatordate | tail -n1)"
echo "tag:      $TAG -> ${SHA:0:12} ($(git log -1 --format=%s "$SHA"))"
echo "previous: ${PREV:-none} (the rollback target)"
if [ "${DRY_RUN:-0}" = 1 ]; then echo "DRY_RUN=1: not tagged"; exit 0; fi
git tag -a "$TAG" "$SHA" -m "deploy $ENV ${SHA:0:12}; previous ${PREV:-none}"
git push origin "refs/tags/$TAG"
echo "pushed $TAG: watch it with  gh run list -R gaurav-sydney/wpcg-delivery --workflow deploy.yml --limit 3"
