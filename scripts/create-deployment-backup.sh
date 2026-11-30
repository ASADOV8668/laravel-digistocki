#!/usr/bin/env bash
set -euo pipefail

cd "${HOME}/public_html"
stamp="$(date +%Y%m%d-%H%M%S)"
backup="${HOME}/private-backups/digistocki-${1:-deployment}-${stamp}"
mkdir -p "${backup}"

tar -czf "${backup}/public_html-full.tar.gz" --exclude='./storage/logs' .
cp -p .env "${backup}/.env"

{
  printf 'Digistocki deployment backup\n'
  printf 'Title: %s\n' "${1:-deployment}"
  printf 'Created: %s\n' "$(date '+%Y-%m-%d %H:%M:%S %Z')"
  printf 'Host user: %s\n\n' "$(id -un)"
  printf '%s\n' 'Git state'
  printf 'Branch: '; git branch --show-current
  printf 'Commit: '; git rev-parse HEAD
  printf 'Commit subject: '; git log -1 --format='%s'
  printf '\n%s\n' 'Recent operations/changes'
  git log -8 --date=iso --pretty='format:%ad | %h | %s'
  printf '\n\n%s\n' 'Changed files in current commit'
  git diff-tree --no-commit-id --name-status -r HEAD || true
  printf '\n%s\n' 'Deployment checklist'
  printf '%s\n' '- Full public_html archive and .env copied before deployment.'
  printf '%s\n' '- Application cache, routes, views, and config must be cleared after deployment.'
  printf '%s\n' '- Run view:cache, route:list, and an HTTPS health check before declaring success.'
  printf '%s\n' '- Restore command: extract public_html-full.tar.gz and restore .env, then clear Laravel caches.'
} > "${backup}/CHANGELOG-${stamp}.txt"

git branch --show-current > "${backup}/git-branch.txt"
git rev-parse HEAD > "${backup}/git-commit.txt"
printf 'BACKUP CREATED\nREPORT: %s\nPATH: %s\n' "${backup}/CHANGELOG-${stamp}.txt" "${backup}"
