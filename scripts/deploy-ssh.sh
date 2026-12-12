#!/usr/bin/env bash
# Build-free deployment entry point. Requires a release ZIP and SSH/WP-CLI host.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ZIP_GLOB="${1:-$ROOT/dist/vendor-credential-desk-*.zip}"
ZIP_PATH="$(ls -1t $ZIP_GLOB 2>/dev/null | head -n 1 || true)"

: "${DEPLOY_HOST:?Set DEPLOY_HOST}"
: "${DEPLOY_USER:?Set DEPLOY_USER}"
: "${DEPLOY_PATH:?Set DEPLOY_PATH to the WordPress root on the host}"
[[ -n "$ZIP_PATH" && -f "$ZIP_PATH" ]] || { echo "Release ZIP not found: $ZIP_GLOB" >&2; exit 2; }

DEPLOY_PORT="${DEPLOY_PORT:-22}"
PLUGIN_SLUG="${PLUGIN_SLUG:-vendor-credential-desk}"
WP_CLI="${WP_CLI:-wp}"
RELEASES_DIR="${DEPLOY_RELEASES_DIR:-/home/$DEPLOY_USER/vcd-releases}"
HEALTHCHECK_URL="${HEALTHCHECK_URL:-}"
RELEASE_ID="$(date -u +%Y%m%d%H%M%S)-$$"
VERSION="$(basename "$ZIP_PATH" | sed -E "s/^${PLUGIN_SLUG}-(.+)\.zip$/\1/")"
SHA256="$(sha256sum "$ZIP_PATH" | awk '{print $1}')"
REMOTE_ZIP="/tmp/${PLUGIN_SLUG}-${RELEASE_ID}.zip"
SSH_TARGET="$DEPLOY_USER@$DEPLOY_HOST"

SSH_OPTS=(-p "$DEPLOY_PORT" -o BatchMode=yes -o StrictHostKeyChecking=yes)
if [[ -n "${DEPLOY_SSH_KEY:-}" ]]; then
  SSH_OPTS+=(-i "$DEPLOY_SSH_KEY")
fi
if [[ -n "${DEPLOY_SSH_KNOWN_HOSTS:-}" ]]; then
  KNOWN_HOSTS_FILE="$(mktemp)"
  printf '%s\n' "$DEPLOY_SSH_KNOWN_HOSTS" > "$KNOWN_HOSTS_FILE"
  SSH_OPTS+=(-o "UserKnownHostsFile=$KNOWN_HOSTS_FILE")
  trap 'rm -f "$KNOWN_HOSTS_FILE"' EXIT
fi

printf '[deploy] Target: %s, WordPress: %s, version: %s\n' "$SSH_TARGET" "$DEPLOY_PATH" "$VERSION"
ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "mkdir -p '$RELEASES_DIR' && test -w '$RELEASES_DIR'"
scp "${SSH_OPTS[@]}" "$ZIP_PATH" "$SSH_TARGET:$REMOTE_ZIP"
scp "${SSH_OPTS[@]}" "$ROOT/scripts/deploy-remote.sh" "$SSH_TARGET:/tmp/deploy-remote-$RELEASE_ID.sh"

set +e
ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "bash /tmp/deploy-remote-$RELEASE_ID.sh '$REMOTE_ZIP' '$SHA256' '$PLUGIN_SLUG' '$DEPLOY_PATH' '$WP_CLI' '$RELEASES_DIR' '$RELEASE_ID' '$VERSION'"
DEPLOY_EXIT=$?
set -e
ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "rm -f /tmp/deploy-remote-$RELEASE_ID.sh" || true
if [[ "$DEPLOY_EXIT" -ne 0 ]]; then
  echo "[deploy] Remote deployment failed with exit $DEPLOY_EXIT; rollback was attempted." >&2
  exit "$DEPLOY_EXIT"
fi

if [[ -n "$HEALTHCHECK_URL" ]]; then
  curl --fail --silent --show-error --max-time 30 "$HEALTHCHECK_URL" >/dev/null
  echo "[deploy] Health check passed: $HEALTHCHECK_URL"
fi
echo "[deploy] Deployment complete: $VERSION"
