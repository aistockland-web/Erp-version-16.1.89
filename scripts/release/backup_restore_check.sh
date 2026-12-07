#!/usr/bin/env bash
# Logical backup/restore integrity drill on an explicitly disposable WordPress site.
# Usage: STOCKLAND_DISPOSABLE_SITE=yes backup_restore_check.sh <wp-path> [out-dir]
set -euo pipefail

[[ "${STOCKLAND_DISPOSABLE_SITE:-}" == "yes" ]] || {
  echo "Refusing: STOCKLAND_DISPOSABLE_SITE=yes is required."
  exit 2
}

WP_PATH="${1:?wp path is required}"
OUT="${2:-$(mktemp -d)}"
mkdir -p "$OUT"

read -r -a MYSQL_ADMIN_FLAGS <<< "${MYSQL_ADMIN_ARGS:--uroot}"
ADMIN_USER=""
for arg in "${MYSQL_ADMIN_FLAGS[@]}"; do
  case "$arg" in
    -u?*) ADMIN_USER="${arg#-u}" ;;
    --user=*) ADMIN_USER="${arg#--user=}" ;;
    -p?*|--password=*) ;; # Never print a password.
    *)
      echo "Refusing: unsupported MySQL admin option. Only explicit user/password options are allowed."
      exit 2
      ;;
  esac
done
[[ -n "$ADMIN_USER" ]] || {
  echo "Refusing: MYSQL_ADMIN_ARGS must specify an administrative user."
  exit 2
}
mysql_admin() {
  mysql --no-defaults --host=127.0.0.1 --protocol=TCP "${MYSQL_ADMIN_FLAGS[@]}" "$@"
}
wp_site() {
  wp --path="$WP_PATH" --allow-root "$@"
}

EXPECTED_DB="${STOCKLAND_DISPOSABLE_DB_NAME:-}"
EXPECTED_HOST="${STOCKLAND_DISPOSABLE_DB_HOST:-}"
DB="$(wp_site config get DB_NAME 2>/dev/null | tail -n 1)"
ACTUAL_HOST="$(wp_site config get DB_HOST 2>/dev/null | tail -n 1)"
[[ -n "$EXPECTED_DB" && "$DB" == "$EXPECTED_DB" ]] || {
  echo "Refusing: WordPress database name does not match STOCKLAND_DISPOSABLE_DB_NAME."
  exit 2
}
[[ "$EXPECTED_HOST" == "127.0.0.1" && "$ACTUAL_HOST" == "$EXPECTED_HOST" ]] || {
  echo "Refusing: WordPress database host must match the explicitly approved loopback host."
  exit 2
}

[[ "$DB" =~ ^[A-Za-z0-9_]+$ ]] || {
  echo "Refusing: the configured database name is not a safe SQL identifier."
  exit 2
}

# A unique scratch name avoids deleting/replacing any pre-existing database.
SUFFIX="${BASHPID}_${RANDOM}"
DB_PREFIX="${DB:0:28}"
RST="${DB_PREFIX}_restore_${SUFFIX}"
[[ "$RST" != "$DB" && ${#RST} -le 64 ]] || {
  echo "Refusing: generated scratch database name is invalid."
  exit 2
}

RESTORE_DB_CREATED=0
cleanup() {
  if [[ "$RESTORE_DB_CREATED" == "1" ]]; then
    mysql_admin -e "DROP DATABASE IF EXISTS $RST;" >/dev/null 2>&1 || true
  fi
}
trap cleanup EXIT

echo "Source database: $DB"
echo "Scratch restore database: $RST"

wp_site db export "$OUT/backup.sql" --single-transaction >/dev/null
test -s "$OUT/backup.sql"
sha256sum "$OUT/backup.sql" | tee "$OUT/backup.sql.sha256"

mysql_admin -e "CREATE DATABASE $RST;"
RESTORE_DB_CREATED=1
mysql_admin "$RST" < "$OUT/backup.sql"

mapfile -t TABLES < <(mysql_admin -N -B -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$DB' ORDER BY table_name")
[[ ${#TABLES[@]} -gt 0 ]] || {
  echo "FAIL: source database has no tables."
  exit 1
}

fail=0
n=0
for table in "${TABLES[@]}"; do
  [[ "$table" =~ ^[A-Za-z0-9_\$]+$ ]] || {
    echo "FAIL: unsupported table identifier encountered."
    exit 1
  }
  source_checksum="$(mysql_admin -N -e "CHECKSUM TABLE $DB.$table" | awk 'NR == 1 { print $2 }')"
  restore_checksum="$(mysql_admin -N -e "CHECKSUM TABLE $RST.$table" | awk 'NR == 1 { print $2 }')"
  source_rows="$(mysql_admin -N -e "SELECT COUNT(*) FROM $DB.$table")"
  restore_rows="$(mysql_admin -N -e "SELECT COUNT(*) FROM $RST.$table")"
  n=$((n + 1))
  if [[ "$source_checksum" != "$restore_checksum" || "$source_rows" != "$restore_rows" ]]; then
    echo "FAIL $table source=$source_checksum/$source_rows restored=$restore_checksum/$restore_rows"
    fail=$((fail + 1))
  fi
done

echo "Tables compared: $n; mismatches: $fail"
if [[ "$fail" -ne 0 || "$n" -le 0 ]]; then
  echo "RESULT: FAIL"
  exit 1
fi

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
QA_VAULT_ROOT="${STOCKLAND_PRIVATE_VAULT_DIR:-}"
QA_KEY_BACKUP="${STOCKLAND_QA_VAULT_KEY_BACKUP:-}"
QA_VAULT_REAL=""
QA_VAULT_CLEANUP=0
QA_KEY_CLEANUP=0
EXPECTED_QA_VAULT=""
EXPECTED_QA_KEY=""
VAULT_KEY_FOR_CLEANUP=""

cleanup() {
  if [[ "$RESTORE_DB_CREATED" == "1" ]]; then
    mysql_admin -e "DROP DATABASE IF EXISTS $RST;" >/dev/null 2>&1 || true
  fi
  if [[ "$QA_VAULT_CLEANUP" == "1" && -n "$QA_VAULT_REAL" && "$QA_VAULT_REAL" == "$EXPECTED_QA_VAULT" && -d "$QA_VAULT_REAL" && ! -L "$QA_VAULT_REAL" ]]; then
    rm -rf -- "$QA_VAULT_REAL" >/dev/null 2>&1 || true
  fi
  if [[ "$QA_KEY_CLEANUP" == "1" && -n "$QA_KEY_BACKUP" && "$QA_KEY_BACKUP" == "$EXPECTED_QA_KEY" && -f "$QA_KEY_BACKUP" && ! -L "$QA_KEY_BACKUP" ]]; then
    if [[ -n "$WP_PATH" && -d "$WP_PATH" && -n "$VAULT_KEY_FOR_CLEANUP" ]]; then
      wp_site config set STOCKLAND_PRIVATE_VAULT_KEY "$VAULT_KEY_FOR_CLEANUP" --type=constant >/dev/null 2>&1 || true
    fi
    rm -f -- "$QA_KEY_BACKUP" >/dev/null 2>&1 || true
  fi
}
trap cleanup EXIT

if [[ -n "$QA_VAULT_ROOT" || -n "$QA_KEY_BACKUP" ]]; then
  [[ -n "$QA_VAULT_ROOT" && -n "$QA_KEY_BACKUP" ]] || {
    echo "Refusing: both disposable vault and separate key-backup paths must be supplied."
    exit 2
  }
  [[ -n "${RUNNER_TEMP:-}" && -d "$RUNNER_TEMP" && ! -L "$RUNNER_TEMP" ]] || {
    echo "Refusing: RUNNER_TEMP must identify the isolated CI runner temporary directory."
    exit 2
  }
  RUNNER_TEMP_REAL="$(realpath -e "$RUNNER_TEMP")"
  EXPECTED_QA_VAULT="$RUNNER_TEMP_REAL/stockland-private-vault-qa"
  EXPECTED_QA_KEY="$RUNNER_TEMP_REAL/stockland-private-vault-keyring-qa.txt"
  [[ "$(realpath -m "$QA_VAULT_ROOT")" == "$EXPECTED_QA_VAULT" && "$(realpath -m "$QA_KEY_BACKUP")" == "$EXPECTED_QA_KEY" ]] || {
    echo "Refusing: private vault and key backup must use their exact disposable RUNNER_TEMP paths."
    exit 2
  }
  [[ ! -e "$EXPECTED_QA_VAULT" && ! -L "$EXPECTED_QA_VAULT" ]] || {
    echo "Refusing: the disposable private-vault directory already exists."
    exit 2
  }
  [[ -f "$QA_KEY_BACKUP" && ! -L "$QA_KEY_BACKUP" && "$(stat -c '%a' "$QA_KEY_BACKUP")" == "600" ]] || {
    echo "Refusing: the separate disposable vault key backup must be a regular mode-0600 file."
    exit 2
  }
  VAULT_KEY_FOR_CLEANUP="$(cat "$QA_KEY_BACKUP")"
  [[ "$VAULT_KEY_FOR_CLEANUP" =~ ^[a-f0-9]{64}$ ]] || {
    VAULT_KEY_FOR_CLEANUP=""
    echo "Refusing: the separate disposable vault key backup is not a 32-byte hexadecimal key."
    exit 2
  }
  QA_VAULT_CLEANUP=1
  QA_KEY_CLEANUP=1
  # Set the exact disposable cleanup target before invoking WordPress: partial fixture
  # creation must not leave an orphaned private directory when WP-CLI exits early.
  QA_VAULT_REAL="$EXPECTED_QA_VAULT"
  WP_PATH_REAL="$(realpath -e "$WP_PATH")"
  case "$EXPECTED_QA_VAULT/" in
    "$WP_PATH_REAL/"*) echo "Refusing: the private vault must be outside the WordPress web root."; exit 2 ;;
  esac
  MANIFEST="$OUT/private-vault-fixture.json"
  [[ ! -e "$MANIFEST" && ! -L "$MANIFEST" ]] || {
    echo "Refusing: private-vault QA manifest already exists."
    exit 2
  }
  STOCKLAND_QA_VAULT_MODE=create STOCKLAND_QA_VAULT_MANIFEST="$MANIFEST" wp_site eval-file "$REPO_ROOT/ci/qa/private_vault_backup_restore.php"
  QA_VAULT_REAL="$(realpath -e "$EXPECTED_QA_VAULT")"
  [[ "$QA_VAULT_REAL" == "$EXPECTED_QA_VAULT" && ! -L "$QA_VAULT_REAL" ]] || {
    echo "FAIL: native private-vault root did not resolve to the exact disposable location."
    exit 1
  }
  if find "$QA_VAULT_REAL" -type l -print -quit | grep -q .; then
    echo "FAIL: symbolic links are not permitted in the disposable private vault."
    exit 1
  fi
  FILE_COUNT="$(find "$QA_VAULT_REAL" -type f | wc -l | tr -d ' ')"
  [[ "$FILE_COUNT" == "1" ]] || {
    echo "FAIL: expected exactly one synthetic encrypted private-vault object."
    exit 1
  }
  ( cd "$QA_VAULT_REAL" && find . -type f -print0 | sort -z | xargs -0 -r sha256sum ) > "$OUT/private-vault-files.before.sha256"
  tar -czf "$OUT/private-hr-vault.tar.gz" -C "$QA_VAULT_REAL" .
  chmod 0600 "$OUT/private-hr-vault.tar.gz"
  sha256sum "$OUT/private-hr-vault.tar.gz" | tee "$OUT/private-hr-vault.tar.gz.sha256"
  while IFS= read -r entry; do
    case "$entry" in
      /*|..|../*|*/../*|*/..) echo "FAIL: unsafe path in private-vault archive."; exit 1 ;;
    esac
  done < <(tar -tzf "$OUT/private-hr-vault.tar.gz")

  # The separately protected key copy is the recovery source; it is never bundled into the ciphertext archive.
  wp_site config delete STOCKLAND_PRIVATE_VAULT_KEY --type=constant >/dev/null
  STOCKLAND_QA_VAULT_MODE=expect-missing-key STOCKLAND_QA_VAULT_MANIFEST="$MANIFEST" wp_site eval-file "$REPO_ROOT/ci/qa/private_vault_backup_restore.php"

  wp_site config set STOCKLAND_PRIVATE_VAULT_KEY "$VAULT_KEY_FOR_CLEANUP" --type=constant >/dev/null
  [[ "$(realpath -e "$QA_VAULT_REAL")" == "$EXPECTED_QA_VAULT" && ! -L "$QA_VAULT_REAL" ]] || {
    echo "Refusing: disposable private-vault root changed before restore."
    exit 2
  }
  find "$QA_VAULT_REAL" -mindepth 1 -maxdepth 1 -exec rm -rf -- {} +
  tar -xzf "$OUT/private-hr-vault.tar.gz" -C "$QA_VAULT_REAL" --no-same-owner --no-same-permissions
  find "$QA_VAULT_REAL" -type d -exec chmod 0700 {} +
  find "$QA_VAULT_REAL" -type f -exec chmod 0600 {} +
  if find "$QA_VAULT_REAL" -type l -print -quit | grep -q .; then
    echo "FAIL: restored private vault contains a symbolic link."
    exit 1
  fi
  ( cd "$QA_VAULT_REAL" && find . -type f -print0 | sort -z | xargs -0 -r sha256sum ) > "$OUT/private-vault-files.after.sha256"
  cmp -s "$OUT/private-vault-files.before.sha256" "$OUT/private-vault-files.after.sha256" || {
    echo "FAIL: restored encrypted vault file hashes do not match the pre-backup files."
    exit 1
  }
  STOCKLAND_QA_VAULT_MODE=verify STOCKLAND_QA_VAULT_MANIFEST="$MANIFEST" wp_site eval-file "$REPO_ROOT/ci/qa/private_vault_backup_restore.php"
  echo "PRIVATE HR VAULT BACKUP/RESTORE RESULT: PASS"
else
  echo "PRIVATE HR VAULT BACKUP/RESTORE RESULT: NOT RUN (no disposable vault recovery fixture configured)"
fi

echo "RESULT: PASS"
