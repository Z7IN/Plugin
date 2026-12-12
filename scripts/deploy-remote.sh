#!/usr/bin/env bash
# Runs on the WordPress host. Invoked by deploy-ssh.sh; not intended directly.
set -euo pipefail

if [[ $# -ne 8 ]]; then
  echo "Usage: deploy-remote.sh ZIP SHA256 PLUGIN_SLUG WP_PATH WP_CLI RELEASES_DIR RELEASE_ID EXPECTED_VERSION" >&2
  exit 2
fi

ZIP_PATH="$1"
EXPECTED_SHA="$2"
PLUGIN_SLUG="$3"
WP_PATH="$4"
WP_CLI="$5"
RELEASES_DIR="$6"
RELEASE_ID="$7"
EXPECTED_VERSION="$8"

PLUGINS_DIR="$WP_PATH/wp-content/plugins"
TARGET="$PLUGINS_DIR/$PLUGIN_SLUG"
RELEASE_ROOT="$RELEASES_DIR/$PLUGIN_SLUG"
RELEASE_DIR="$RELEASE_ROOT/$RELEASE_ID"
BACKUP_DIR="$RELEASE_ROOT/backups/$RELEASE_ID"
WP=( "$WP_CLI" --path="$WP_PATH" --no-color )

log() { printf '[deploy] %s\n' "$*"; }
fail() { printf '[deploy] ERROR: %s\n' "$*" >&2; exit 1; }

[[ -d "$WP_PATH" ]] || fail "WordPress path does not exist: $WP_PATH"
[[ -d "$PLUGINS_DIR" ]] || fail "Plugins directory does not exist: $PLUGINS_DIR"
command -v unzip >/dev/null 2>&1 || fail "unzip is required on the remote host"

ACTUAL_SHA="$(sha256sum "$ZIP_PATH" | awk '{print $1}')"
[[ "$ACTUAL_SHA" == "$EXPECTED_SHA" ]] || fail "Uploaded ZIP checksum mismatch"

"${WP[@]}" core is-installed >/dev/null
"${WP[@]}" plugin list --field=name >/dev/null

mkdir -p "$RELEASE_DIR" "$RELEASE_ROOT/backups"
unzip -q "$ZIP_PATH" -d "$RELEASE_DIR"
NEW_PLUGIN="$RELEASE_DIR/$PLUGIN_SLUG"
[[ -f "$NEW_PLUGIN/vendor-credential-desk.php" ]] || fail "ZIP layout is missing plugin entry point"

if [[ -d "$TARGET" ]]; then
  cp -a "$TARGET" "$BACKUP_DIR"
fi

ROLLED_BACK=0
rollback() {
  if [[ "$ROLLED_BACK" -eq 1 ]]; then return; fi
  ROLLED_BACK=1
  printf '[deploy] Deployment failed; attempting rollback...\n' >&2
  if [[ -d "$BACKUP_DIR" ]]; then
    rm -rf "$TARGET"
    cp -a "$BACKUP_DIR" "$TARGET"
    "${WP[@]}" plugin activate "$PLUGIN_SLUG" >/dev/null 2>&1 || true
  else
    rm -rf "$TARGET"
  fi
  "${WP[@]}" maintenance-mode deactivate >/dev/null 2>&1 || true
}
trap rollback ERR

"${WP[@]}" maintenance-mode activate >/dev/null 2>&1 || log "Maintenance mode unavailable; continuing briefly."
if [[ -d "$TARGET" ]]; then
  rm -rf "$TARGET"
fi
mv "$NEW_PLUGIN" "$TARGET"

"${WP[@]}" plugin activate "$PLUGIN_SLUG" >/dev/null
"${WP[@]}" eval 'if (get_option("vcd_db_version") !== VCD_DB_VERSION) { WP_CLI::error("VCD database version mismatch"); }' >/dev/null
"${WP[@]}" eval 'if (!class_exists("VCD_Repository") || !class_exists("VCD_Status")) { WP_CLI::error("VCD core classes did not load"); }' >/dev/null
"${WP[@]}" cache flush >/dev/null 2>&1 || true
"${WP[@]}" maintenance-mode deactivate >/dev/null 2>&1 || true
trap - ERR

# Retain the five newest release/backup directories by modification time.
find "$RELEASE_ROOT" -mindepth 1 -maxdepth 1 -type d ! -name backups -printf '%T@ %p\n' 2>/dev/null \
  | sort -nr | tail -n +6 | awk '{$1=""; sub(/^ /,""); print}' \
  | while IFS= read -r old; do [[ -n "$old" ]] && rm -rf -- "$old"; done
find "$RELEASE_ROOT/backups" -mindepth 1 -maxdepth 1 -type d -printf '%T@ %p\n' 2>/dev/null \
  | sort -nr | tail -n +6 | awk '{$1=""; sub(/^ /,""); print}' \
  | while IFS= read -r old; do [[ -n "$old" ]] && rm -rf -- "$old"; done

rm -f "$ZIP_PATH"
log "Successfully deployed $PLUGIN_SLUG $EXPECTED_VERSION ($RELEASE_ID)"
