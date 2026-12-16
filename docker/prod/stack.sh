#!/usr/bin/env bash
# Whole production stack with one command (T-064): backend, migrations, site and the https reverse proxy.
#
#   docker/prod/stack.sh up        build and start everything, apply migrations (also the way to update)
#   docker/prod/stack.sh status    state of containers
#   docker/prod/stack.sh logs [service]
#   docker/prod/stack.sh down      stop and remove containers and networks (volumes with data stay)
#   docker/prod/stack.sh umami-password [--forgot] [user]   set the password of the Umami panel (T-172), default user admin
#
# Needs: .env.prod in the backend folder (template .env.prod.example) and .env.production in the frontend folder
# (template .env.production.example). The frontend repository is expected next to the backend one (../frontend);
# another place: FRONTEND_DIR=/path/to/frontend docker/prod/stack.sh up
# Order matters and is done here: the backend creates the network serversside_prod_api, the site joins it afterwards.
set -euo pipefail

BACKEND_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
FRONTEND_DIR=${FRONTEND_DIR:-$BACKEND_DIR/../frontend}
BACKEND_ENV=$BACKEND_DIR/.env.prod
FRONTEND_ENV=$FRONTEND_DIR/.env.production

be() { docker compose --project-directory "$BACKEND_DIR" --env-file "$BACKEND_ENV" -f "$BACKEND_DIR/docker-compose.prod.yml" "$@"; }
fe() { docker compose --project-directory "$FRONTEND_DIR" --env-file "$FRONTEND_ENV" -f "$FRONTEND_DIR/compose.prod.yaml" "$@"; }

need_files() {
    [ -f "$BACKEND_ENV" ] || { echo "No $BACKEND_ENV: copy .env.prod.example to .env.prod and fill it in." >&2; exit 1; }
    [ -d "$FRONTEND_DIR" ] || { echo "No frontend folder $FRONTEND_DIR: clone it there or set FRONTEND_DIR." >&2; exit 1; }
    [ -f "$FRONTEND_ENV" ] || { echo "No $FRONTEND_ENV: copy .env.production.example to .env.production and fill it in." >&2; exit 1; }
}

# Value of a variable in a dotenv file the way docker compose reads it (T-097): the last line wins, an optional "export ",
# the CR of a file saved on Windows, surrounding spaces, surrounding quotes and a " # comment" after an unquoted value are removed.
env_value() {
    local v
    v=$(grep -E "^[[:space:]]*(export[[:space:]]+)?$2[[:space:]]*=" "$1" | tail -n1 | cut -d= -f2- || true)
    v=${v//$'\r'/}
    v=${v#"${v%%[![:space:]]*}"}
    case "$v" in
        \"*) v=${v#\"}; v=${v%%\"*} ;;
        \'*) v=${v#\'}; v=${v%%\'*} ;;
        *) v=${v%%[[:space:]]#*}; v=${v%"${v##*[![:space:]]}"} ;;
    esac
    printf '%s' "$v"
}

# Why a mailer DSN would not deliver e-mails: "test" (null/sendmail/native, Mailpit, loopback), "scheme" (a transport
# that is not installed: the project has only symfony/mailer, so smtp:// and smtps://), "malformed"; nothing if it is fine.
# Parsed like Symfony (parse_url): scheme://[user[:password]@]host[:port][/path][?query], the host after the last "@"
# of the authority, an IPv6 host in brackets; scheme and host are compared in lower case. failover(...) and
# roundrobin(...) are checked part by part, without the closing parenthesis they are "malformed". The value itself is never printed.
mail_dsn_problem() {
    local dsn scheme rest host part parts problem
    dsn=$(printf '%s' "$1" | tr '[:upper:]' '[:lower:]')
    case "$dsn" in
        failover\(*\)*|roundrobin\(*\)*)
            rest=${dsn#*\(}
            rest=${rest%\)*}
            read -r -a parts <<< "$rest"
            [ "${#parts[@]}" -gt 0 ] || { echo malformed; return; }
            for part in "${parts[@]}"; do
                problem=$(mail_dsn_problem "$part")
                [ -z "$problem" ] || { echo "$problem"; return; }
            done
            return ;;
        failover\(*|roundrobin\(*) echo malformed; return ;; # no closing parenthesis (T-117)
        *[[:space:]]*) echo malformed; return ;;
        *://*) ;;
        *) echo malformed; return ;;
    esac
    scheme=${dsn%%://*}
    rest=${dsn#*://}
    rest=${rest%%[/?#]*}
    host=${rest##*@}
    if [ "${host#\[}" != "$host" ]; then host=${host#\[}; host=${host%%\]*}; else host=${host%%:*}; fi
    host=${host%.}
    case "$scheme" in
        null|null+*|sendmail|sendmail+*|native|native+*) echo test; return ;;
        smtp|smtps) ;;
        *) echo scheme; return ;;
    esac
    case "$host" in
        "") echo malformed ;;
        localhost|*.localhost|*mailpit*|127.[0-9]*|0.0.0.0|::|::1|0:0:0:0:0:0:0:1|::ffff:127.[0-9]*|::ffff:7f*) echo test ;;
    esac
}

# Mail must be real in production (T-097). The compose file already refuses an empty MAILER_DSN/MAILER_FROM; this
# also refuses values that would silently lose e-mails (null://, the dev Mailpit, loopback) or a malformed sender.
# It does not connect to the SMTP server: a wrong login or password shows up only in "stack.sh logs scheduler".
check_mail() {
    local dsn from
    dsn=$(env_value "$BACKEND_ENV" MAILER_DSN)
    from=$(env_value "$BACKEND_ENV" MAILER_FROM)
    case "$dsn" in
        ""|CHANGE_ME*) echo "MAILER_DSN is empty in $BACKEND_ENV: set the real SMTP of the mail provider (docs/deploy.md, section 'Mail')." >&2; exit 1 ;;
    esac
    case "$(mail_dsn_problem "$dsn")" in
        test) echo "MAILER_DSN points to a test or discarding transport (null, sendmail, native, Mailpit or localhost/loopback): e-mails would be lost. Use a real SMTP (docs/deploy.md, section 'Mail')." >&2; exit 1 ;;
        scheme) echo "MAILER_DSN uses a transport that is not installed in this project: use smtp:// or smtps:// of the mail provider (docs/deploy.md, section 'Mail')." >&2; exit 1 ;;
        malformed) echo "MAILER_DSN is not a valid connection string, expected smtp://<login>:<password>@<smtp-host>:587 (docs/deploy.md, section 'Mail')." >&2; exit 1 ;;
    esac
    if ! printf '%s' "$from" | grep -Eq '^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$' || printf '%s' "$from" | grep -Eqi '@(localhost|example\.(com|org|net))$'; then
        echo "MAILER_FROM in $BACKEND_ENV is not a real sender address of your domain (docs/deploy.md, section 'Mail')." >&2
        exit 1
    fi
}

# --- Visit statistics Umami (T-172, docs/deploy.md section 9) ---------------------------------------------------------

# Secrets of Umami (security T-172, B1): Umami itself accepts a stub APP_SECRET, and with a known secret a login can be
# forged. Refused: empty, CHANGE_ME, a wrong format, too few different characters, a value repeated in another secret.
# The values are never printed.
check_umami_secrets() {
    local name v re fmt others other
    for name in UMAMI_APP_SECRET UMAMI_2FA_KEY UMAMI_DB_PASSWORD; do
        v=$(env_value "$BACKEND_ENV" "$name")
        case "$v" in
            ""|[Cc][Hh][Aa][Nn][Gg][Ee]_[Mm][Ee]*)
                echo "$name is empty or a CHANGE_ME stub in $BACKEND_ENV: generate it (docs/deploy.md, section 9.1)." >&2; exit 1 ;;
        esac
        if [ "$name" = UMAMI_DB_PASSWORD ]; then
            re='^[0-9a-f]{48,}$'; fmt='at least 48 characters 0-9a-f, generate: openssl rand -hex 24'
        else
            re='^[0-9a-f]{64}$'; fmt='exactly 64 characters 0-9a-f, generate: openssl rand -hex 32'
        fi
        if ! printf '%s' "$v" | grep -Eq "$re"; then
            echo "$name in $BACKEND_ENV has a wrong format: $fmt (docs/deploy.md, section 9.1)." >&2; exit 1
        fi
        if [ "$(printf '%s' "$v" | fold -w1 | sort -u | wc -l)" -lt 10 ]; then
            echo "$name in $BACKEND_ENV is not random (too few different characters): generate it (docs/deploy.md, section 9.1)." >&2; exit 1
        fi
        others=""
        for other in UMAMI_APP_SECRET UMAMI_2FA_KEY UMAMI_DB_PASSWORD APP_SECRET POSTGRES_PASSWORD; do
            [ "$other" = "$name" ] && continue
            [ "$(env_value "$BACKEND_ENV" "$other")" = "$v" ] && others="$others $other"
        done
        if [ -n "$others" ]; then
            echo "$name in $BACKEND_ENV repeats the value of$others: every secret must be generated separately (docs/deploy.md, section 9.1)." >&2; exit 1
        fi
    done
}

# Two session functions defined before every SQL of this script (pg_temp: nothing is left in the database).
#
# pg_temp.shown_name(name): the only way a name from the Umami database (user, API key) reaches the terminal (security
# T-172, B8). In double quotes; printable ASCII stays, everything else (control characters, line breaks, non-latin
# letters such as the Cyrillic a U+0430 or the fullwidth a U+FF41, the quote and the backslash) is shown as \uXXXX
# (\UXXXXXXXX above U+FFFF): "admin" with the Cyrillic a is printed as "\u0430dmin". At most 40 characters of the name, a longer one ends with
# "...(N characters)". The output therefore never has a line break or a control character of its own.
#
# pg_temp.has_default_password(hash): the user logs in with the password "umami" (security T-172, B9). Not only the hash
# of the first migration of Umami (prisma/migrations/01_init, also src/lib/password.ts): any bcrypt hash of "umami" with
# any salt, checked by bcrypt itself (crypt() of pgcrypto), so no password is stored anywhere. pgcrypto knows the prefix
# $2a$ only, Umami (bcryptjs) writes $2b$: for passwords shorter than 256 bytes both are the same algorithm, so $2b$/$2y$ is
# checked as $2a$. Hashes with a cost above 14 are not computed (Umami uses 10; such a hash did not come from
# umami-password, so "up" refuses it anyway as a password of unknown length). pgcrypto is installed by the first migration
# of Umami (schema public); umami_password_state creates it in the schema serversside only if it is missing.
read -r -d '' UMAMI_SQL_FUNCTIONS <<'SQL' || true
SET search_path = public, serversside;
CREATE FUNCTION pg_temp.shown_name(name text) RETURNS text LANGUAGE sql IMMUTABLE AS $f$
SELECT '"' || coalesce((SELECT string_agg(CASE WHEN ascii(ch) BETWEEN 32 AND 126 AND ch NOT IN ('"', '\') THEN ch
                                              WHEN ascii(ch) < 65536 THEN '\u' || lpad(to_hex(ascii(ch)), 4, '0')
                                              ELSE '\U' || lpad(to_hex(ascii(ch)), 8, '0') END, '' ORDER BY n)
                        FROM unnest(string_to_array(left(name, 40), NULL)) WITH ORDINALITY AS c(ch, n)), '')
       || '"' || CASE WHEN char_length(name) > 40 THEN '...(' || char_length(name) || ' characters)' ELSE '' END
$f$;
CREATE FUNCTION pg_temp.has_default_password(hash text) RETURNS boolean LANGUAGE plpgsql AS $f$
DECLARE a text;
BEGIN
    IF hash = '$2b$10$BUli0c.muyCW1ErNJc3jL.vFRFtFJWrT8/GcR4A.sUdCznaXiqFXa' THEN RETURN true; END IF;
    IF hash IS NULL OR hash !~ '^\$2[aby]\$(0[4-9]|1[0-4])\$[./A-Za-z0-9]{53}$' THEN RETURN false; END IF;
    a := '$2a$' || substr(hash, 5);
    RETURN crypt('umami', a) = a;
END
$f$;
SQL

# SQL in the Umami database (from stdin, after the functions above), unaligned output without headers.
umami_sql() {
    { printf '%s\n' "$UMAMI_SQL_FUNCTIONS"; cat; } \
        | be exec -T -e PGOPTIONS='-c client_min_messages=warning' umami-db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -v ON_ERROR_STOP=1 -qtA'
}

# Panel passwords. Their length can not be read from the bcrypt hashes, and the passwords are not stored anywhere.
# Instead "umami-password" records a fingerprint (sha256 of the new bcrypt hash, not of the password) in the table
# serversside.panel_password of the Umami database after it has checked the length (16+). A user whose current hash has
# no fingerprint got the password elsewhere (in the panel, from an old database): its length is unknown.
# Prints one line per user that needs attention: "<state> <user id> <shown name>", the state decided by the database from
# the hash, never from the name: "default-admin" (the user admin logs in with "umami": the reverse proxy keeps the panel
# closed), "default" (another user logs in with "umami": the panel is open to anyone as that user), "weak" (hash without
# a fingerprint). "none" if Umami has not created its tables yet. Only the first word is read by the callers.
umami_password_state() {
    local exists
    exists=$(echo "SELECT to_regclass('public.\"user\"') IS NOT NULL;" | umami_sql) || return 1
    if [ "$exists" != t ]; then
        echo none
        return
    fi
    umami_sql <<'SQL'
CREATE SCHEMA IF NOT EXISTS serversside;
CREATE EXTENSION IF NOT EXISTS pgcrypto WITH SCHEMA serversside;
CREATE TABLE IF NOT EXISTS serversside.panel_password (
    hash_sha256 char(64) PRIMARY KEY,
    set_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS serversside.panel_forgot (
    user_id uuid PRIMARY KEY,
    old_hash text NOT NULL,
    tmp_hash text NOT NULL,
    started_at timestamptz NOT NULL DEFAULT now()
);
SELECT state || ' ' || user_id || ' ' || pg_temp.shown_name(username)
FROM (SELECT user_id, username,
             CASE WHEN pg_temp.has_default_password(password) THEN CASE WHEN username = 'admin' THEN 'default-admin' ELSE 'default' END
                  WHEN encode(sha256(convert_to(password, 'UTF8')), 'hex') NOT IN (SELECT hash_sha256 FROM serversside.panel_password) THEN 'weak'
             END AS state
      FROM "user" WHERE deleted_at IS NULL) s
WHERE state IS NOT NULL
ORDER BY state, username;
SQL
}

# Users of one state from the output of umami_password_state, as: "name" (id <uuid>), "name" (id <uuid>)
umami_users_in_state() {
    printf '%s\n' "$2" | awk -v s="$1" '$1 == s { r = $0; sub(/^[^ ]+ /, "", r); id = r; sub(/ .*/, "", id); sub(/^[^ ]+ /, "", r); printf "%s%s (id %s)", (n++ ? ", " : ""), r, id }'
}

# stack.sh up refuses to start (Lead T-172) while another user than admin logs in with the default password "umami"
# (security B9: the reverse proxy checks only admin, so the panel is open as that user) or a panel password of unknown
# length exists. The default password of admin itself is not refused: the reverse proxy keeps the panel closed while it
# works (Caddyfile and caddy-start.sh of the frontend: closed from the first request after its start until a check gets
# 401 for admin/umami, then an active check every 3 s), and the first start needs "up" before "umami-password".
check_umami_passwords() {
    local state open weak
    state=$(umami_password_state) || { echo "The Umami database (umami-db) does not answer: docker/prod/stack.sh logs umami-db. The site and the services were not updated." >&2; exit 1; }
    open=$(umami_users_in_state default "$state")
    weak=$(umami_users_in_state weak "$state")
    if [ -n "$open" ]; then
        echo "Umami panel: the user(s) $open log in with the default password 'umami'. The reverse proxy checks only admin, so the panel is OPEN to anyone as them (or will be as soon as the password of admin is set)." >&2
        echo "Set a password for each of them now: docker/prod/stack.sh umami-password <user>, or delete the user in the panel (Admin -> Users); a name with \\u escapes is not latin and not yours: delete it (docs/deploy.md, section 9.3)." >&2
    fi
    if [ -n "$weak" ]; then
        echo "Umami panel: the password of the user(s) $weak was not set by 'docker/prod/stack.sh umami-password' (for example it was changed in the panel, came with a restored copy or 'umami-password --forgot' was killed), so its length (16+) is unknown." >&2
        echo "Set it again for each of them: docker/prod/stack.sh umami-password <user> (--forgot if the password is not known; docs/deploy.md, section 9.3)." >&2
    fi
    if [ -n "$open$weak" ]; then
        echo "The site and the services were not updated." >&2
        exit 1
    fi
}

umami_panel_report() {
    local state open weak
    state=$(umami_password_state 2>/dev/null) || { echo "Umami panel: state unknown (umami-db does not answer)"; return 0; }
    if [ "$state" = none ]; then
        echo "Umami panel: Umami has not created its database yet"
        return 0
    fi
    open=$(umami_users_in_state default "$state")
    weak=$(umami_users_in_state weak "$state")
    if printf '%s\n' "$state" | awk '$1 == "default-admin" { f = 1 } END { exit !f }'; then
        echo "Umami panel: CLOSED, the default password admin/umami still works. Set yours: docker/prod/stack.sh umami-password (docs/deploy.md, section 9.3)"
        [ -z "$open" ] || echo "Umami panel: WARNING, the user(s) $open also log in with the default password 'umami': the panel opens to anyone as them as soon as the password of admin is set. Set theirs first: docker/prod/stack.sh umami-password <user>, or delete them in the panel; next 'up' refuses to start"
    elif [ -n "$open" ]; then
        echo "Umami panel: OPEN, the user(s) $open log in with the default password 'umami': anyone can enter the panel as them. Set theirs now: docker/prod/stack.sh umami-password <user>, or delete them in the panel (docs/deploy.md, section 9.3); next 'up' refuses to start"
    elif [ -z "$weak" ]; then
        echo "Umami panel: open (passwords set by stack.sh umami-password)"
    else
        echo "Umami panel: open, but the password of $weak was not set by stack.sh umami-password: next 'up' refuses to start"
        return 0
    fi
    [ -z "$weak" ] || echo "Umami panel: also, the password of $weak was not set by stack.sh umami-password: next 'up' refuses to start"
}

# API keys of Umami (Lead T-172, decision 1 b): a key works until it is deleted, neither a password change nor a new
# UMAMI_APP_SECRET revokes it. "up" and "status" warn about every key and name its owner, they do not refuse to start.
# Printed: user, creation and last use (UTC), key name. Never the key, its prefix or its hash. Both names go through
# pg_temp.shown_name (no control characters or line breaks reach the terminal, one key is always one line).
umami_api_key_report() {
    local rows count
    rows=$(umami_sql 2>/dev/null <<'SQL'
SELECT CASE WHEN to_regclass('public.api_key') IS NULL THEN 'none' ELSE 'table' END;
SQL
) || { echo "Umami API keys: state unknown (umami-db does not answer)"; return 0; }
    [ "$rows" = table ] || return 0
    rows=$(umami_sql 2>/dev/null <<'SQL'
SELECT 'user ' || CASE WHEN u.user_id IS NULL THEN '<no user>' ELSE pg_temp.shown_name(u.username) END
       || CASE WHEN u.deleted_at IS NOT NULL THEN ' (user deleted)' ELSE '' END
       || ', created ' || coalesce(to_char(k.created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') || ' UTC', 'unknown')
       || ', last used ' || coalesce(to_char(k.last_used_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') || ' UTC', 'never')
       || ', key name ' || pg_temp.shown_name(k.name)
FROM api_key k LEFT JOIN "user" u ON u.user_id = k.user_id
ORDER BY k.created_at, u.username;
SQL
) || { echo "Umami API keys: state unknown (umami-db does not answer)"; return 0; }
    [ -n "$rows" ] || return 0
    count=$(printf '%s\n' "$rows" | wc -l)
    echo "WARNING: Umami has $count API key(s). A key reads the statistics until it is deleted: changing the panel password or UMAMI_APP_SECRET does not revoke it."
    printf '%s\n' "$rows" | sed 's/^/  - /'
    echo "  If you did not create a key, delete it: the owner logs in to the panel, Settings -> API keys -> Delete (docs/deploy.md, section 9.3)."
}

# Login, optional second factor and password change inside the umami container (http://localhost:3000, past the reverse
# proxy, so it works while the panel is closed). Input on stdin, one value per line: user, current password, new password,
# two-factor code. Nothing of it reaches the command line, the environment or a log.
read -r -d '' UMAMI_PASSWORD_JS <<'JS' || true
const [username, currentPassword, newPassword, code] = require('fs').readFileSync(0, 'utf8').split('\n');
const post = (path, body, token) => fetch('http://localhost:3000' + path, {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', ...(token ? { Authorization: 'Bearer ' + token } : {}) },
  body: JSON.stringify(body),
});
(async () => {
  let r = await post('/api/auth/login', { username, password: currentPassword });
  if (r.status !== 200) { console.log('login failed (HTTP ' + r.status + '): wrong user name or current password'); process.exit(3); }
  let j = await r.json();
  if (j.requiresTwoFactor) {
    if (!code) { console.log('the user has two-factor authentication: a code is required'); process.exit(4); }
    r = await post('/api/2fa/verify', /^[0-9]{6}$/.test(code) ? { token: code } : { backupCode: code }, j.partialToken);
    if (r.status !== 200) { console.log('two-factor code not accepted (HTTP ' + r.status + ')'); process.exit(4); }
    j = await r.json();
  }
  r = await post('/api/me/password', { currentPassword, newPassword }, j.token);
  if (r.status !== 200) { console.log('password not changed (HTTP ' + r.status + '): ' + (await r.text()).slice(0, 200)); process.exit(5); }
  console.log('password changed');
})().catch((e) => { console.log('error: ' + e.message); process.exit(6); });
JS

# Sets the panel password of a user (default admin). The password is read hidden from the terminal (twice) or, without a
# terminal, as lines from stdin: [current password, only if not the default and without --forgot], new password,
# [two-factor code, only if the user has 2FA]. 16 to 72 bytes (bcrypt uses only the first 72).
# --forgot: the current password is not asked (security T-172, B9: the default password is never set, not even for a
# moment). After the new password and the code have been read, one SQL statement (one transaction) gives the user the
# bcrypt hash of a random password (pgcrypto, 48 hex characters generated by the database, known only to this run) and
# remembers the previous hash in serversside.panel_forgot. The change runs with the random password as the current one
# (so the second factor, code or backup code, is still required if the user has 2FA). On any failure and on SIGINT,
# SIGTERM or SIGHUP (umami_forgot_stop) the user ends with either the previous or the new password. If the command is
# killed (SIGKILL, power loss) in between, the user keeps the random password nobody knows: the panel stays closed to
# that user, "up" refuses it as a password of unknown length, and the command run again sets the password.
umami_password() {
    local forgot=no user info user_id default twofa cur new new2 code bytes run="" phase=""
    if [ "${1:-}" = --forgot ]; then forgot=yes; shift; fi
    user=${1:-admin}
    [[ "$user" =~ ^[A-Za-z0-9._@+-]{1,64}$ ]] || { echo "User name: latin letters, digits and . _ @ + -" >&2; exit 2; }
    [ -n "$(be ps -q --status running umami)" ] || { echo "Umami is not running: start it with docker/prod/stack.sh up." >&2; exit 1; }
    umami_password_state >/dev/null || { echo "The Umami database (umami-db) does not answer: docker/prod/stack.sh logs umami-db." >&2; exit 1; }
    info=$(umami_sql <<SQL
SELECT u.user_id || ' ' || pg_temp.has_default_password(u.password)::text || ' ' || coalesce(t.is_enabled, false)::text
FROM "user" u LEFT JOIN two_factor_auth t ON t.user_id = u.user_id
WHERE u.username = '$user' AND u.deleted_at IS NULL;
SQL
)
    [ -n "$info" ] || { echo "No user '$user' in the Umami panel." >&2; exit 1; }
    read -r user_id default twofa <<< "$info"
    [[ "$user_id" =~ ^[0-9a-f-]{36}$ ]] || { echo "Unexpected answer of the Umami database, nothing changed." >&2; exit 1; }
    if [ "$default" = true ]; then
        cur=umami
        echo "User $user has the default password: it will be replaced."
    elif [ "$forgot" = yes ]; then
        cur=""
        echo "Forgotten password of $user: the current one is not needed."
    elif [ -t 0 ]; then
        read -rs -p "Current panel password of $user: " cur; echo
    else
        IFS= read -r cur || true
    fi
    if [ -t 0 ]; then
        read -rs -p "New panel password (16+ characters, from a password manager): " new; echo
        read -rs -p "Repeat the new password: " new2; echo
        [ "$new" = "$new2" ] || { echo "The passwords differ, nothing changed." >&2; exit 1; }
    else
        IFS= read -r new || true
    fi
    bytes=$(printf '%s' "$new" | wc -c)
    if [ "${#new}" -lt 16 ]; then echo "The new password is shorter than 16 characters, nothing changed." >&2; exit 1; fi
    if [ "$bytes" -gt 72 ]; then echo "The new password is longer than 72 bytes (bcrypt ignores the rest), nothing changed." >&2; exit 1; fi
    [ "$new" != "$cur" ] || { echo "The new password equals the current one, nothing changed." >&2; exit 1; }
    code=""
    if [ "$twofa" = true ]; then
        if [ -t 0 ]; then read -r -p "Two-factor code (6 digits) or a backup code: " code; else IFS= read -r code || true; fi
    fi
    if [ "$forgot" = yes ] && [ "$default" != true ]; then
        # From here on an interruption is handled by umami_forgot_stop (bash runs the trap after the current command ends).
        run=$(od -An -N8 -tx1 /dev/urandom | tr -d ' \n')
        phase=start
        trap 'umami_forgot_stop "was interrupted"; exit 130' INT
        trap 'umami_forgot_stop "was interrupted"; exit 143' TERM
        trap 'umami_forgot_stop "was interrupted"; exit 129' HUP
        cur=$(umami_sql <<SQL
WITH h AS (SELECT pw, crypt(pw, gen_salt('bf', 10)) AS hash FROM (SELECT encode(gen_random_bytes(24), 'hex') AS pw) r),
     o AS (SELECT user_id, password FROM "user" WHERE user_id = '$user_id' AND deleted_at IS NULL FOR UPDATE),
     f AS (INSERT INTO serversside.panel_forgot AS p (user_id, old_hash, tmp_hash)
           SELECT o.user_id, o.password, h.hash FROM o, h
           ON CONFLICT (user_id) DO UPDATE
           SET old_hash = CASE WHEN p.tmp_hash = excluded.old_hash THEN p.old_hash ELSE excluded.old_hash END,
               tmp_hash = excluded.tmp_hash, started_at = now())
UPDATE "user" u SET password = h.hash FROM o, h WHERE u.user_id = o.user_id RETURNING h.pw;
SQL
) || cur=""
        [[ "$cur" =~ ^[0-9a-f]{48}$ ]] || { umami_forgot_stop failed; exit 1; }
        phase=random
        # The run mark in the arguments lets umami_forgot_stop find this client inside the container.
        if ! printf '%s\n%s\n%s\n%s\n' "$user" "$cur" "$new" "$code" | be exec -T umami node -e "$UMAMI_PASSWORD_JS" "umami-password-$run"; then
            umami_forgot_stop failed
            exit 1
        fi
        phase=changed
    else
        printf '%s\n%s\n%s\n%s\n' "$user" "$cur" "$new" "$code" | be exec -T umami node -e "$UMAMI_PASSWORD_JS"
    fi
    umami_password_record
    trap - INT TERM HUP
    cur=""; new=""; new2=""; code=""
    echo "The panel opens within 5 seconds (the reverse proxy checks the default password every 3 s)."
    echo "Logins of $user made with the previous password no longer work. API keys are not revoked by this; existing keys are listed below (docs/deploy.md, section 9.3)."
    umami_panel_report
    umami_api_key_report
}

# After a successful change: the fingerprint of the new hash (its length was checked), the --forgot record is not needed.
# Uses user_id of umami_password.
umami_password_record() {
    umami_sql >/dev/null <<SQL
DELETE FROM serversside.panel_forgot WHERE user_id = '$user_id';
INSERT INTO serversside.panel_password (hash_sha256)
SELECT encode(sha256(convert_to(password, 'UTF8')), 'hex') FROM "user" WHERE user_id = '$user_id' AND deleted_at IS NULL
ON CONFLICT DO NOTHING;
SQL
}

# Login check inside the umami container: stdin user and password, exit 0 if Umami accepts them.
read -r -d '' UMAMI_LOGIN_CHECK_JS <<'JS' || true
const [username, password] = require('fs').readFileSync(0, 'utf8').split('\n');
fetch('http://localhost:3000/api/auth/login', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ username, password }) })
  .then((r) => process.exit(r.status === 200 ? 0 : 1), () => process.exit(2));
JS

# --forgot did not finish (argument: "was interrupted" or "failed"); uses user, user_id, new, run and phase of umami_password.
# Further signals are ignored while it runs. Never leaves the default password and never puts back a previous hash that
# logs in with "umami". Phase "changed": the change went through, only the record is finished. Otherwise the client of
# this run inside the container is stopped (it sends nothing more), a request it already sent gets a second to end, and the
# row lock waits for an SQL statement of this run that is still running in the database (its docker client may be gone).
# Then the previous hash is put back if the random one of this run is still in place; if not, the change went through
# (checked by logging in with the new password) or someone else changed the password meanwhile.
umami_forgot_stop() {
    local back
    trap '' INT TERM HUP
    if [ "$phase" = changed ]; then
        umami_password_record 2>/dev/null || true
        echo "The command $1 after the password of $user had been changed: the new password is set." >&2
        return 0
    fi
    be exec -T umami pkill -f "umami-passwor[d]-$run" >/dev/null 2>&1 || true
    sleep 1
    back=$(umami_sql 2>/dev/null <<SQL | tail -n 1
BEGIN;
SELECT count(*) FROM (SELECT 1 FROM "user" WHERE user_id = '$user_id' FOR UPDATE) l;
WITH b AS (UPDATE "user" u SET password = f.old_hash FROM serversside.panel_forgot f
           WHERE f.user_id = '$user_id' AND u.user_id = f.user_id AND u.password = f.tmp_hash
             AND NOT pg_temp.has_default_password(f.old_hash)
           RETURNING u.user_id),
     d AS (DELETE FROM serversside.panel_forgot WHERE user_id = '$user_id' RETURNING user_id)
SELECT (SELECT count(*) FROM b) || ' ' || (SELECT count(*) FROM d);
COMMIT;
SQL
) || back=error
    case "$back" in
        "1 1") echo "The command $1: the previous password of $user is back, nothing changed." >&2 ;;
        "0 0") echo "The command $1 before the password of $user was replaced: nothing changed." >&2 ;;
        "0 1")
            if printf '%s\n%s\n' "$user" "$new" | be exec -T umami node -e "$UMAMI_LOGIN_CHECK_JS" >/dev/null 2>&1; then
                umami_password_record 2>/dev/null || true
                echo "The command $1 after the password of $user had been changed: the new password is set." >&2
            else
                echo "WARNING: the command $1, and the password of $user was changed by someone else meanwhile: check with docker/prod/stack.sh status (docs/deploy.md, section 9.3)." >&2
            fi ;;
        *) echo "WARNING: the command $1 and could not put the previous password of $user back. The user has a random password nobody knows (not the default one): run docker/prod/stack.sh umami-password --forgot $user again." >&2 ;;
    esac
}

case "${1:-}" in
    up)
        need_files
        check_mail
        check_umami_secrets
        echo "== 1/7 Umami database: start and check the panel passwords"
        be up -d --wait umami-db
        check_umami_passwords
        echo "== 2/7 backend: build and start (scheduler waits for the migrations: its queue table does not exist yet on an empty database)"
        be up -d --build --wait database redis php nginx
        echo "== 3/7 migrations"
        be exec -T php php bin/console doctrine:migrations:migrate --no-interaction
        echo "== 4/7 catalog cache"
        be exec -T php php bin/console cache:pool:clear app.tagged_cache
        echo "== 5/7 scheduler: start after the migrations"
        be up -d --build --wait scheduler
        echo "== 6/7 Umami (visit statistics; the site does not depend on it)"
        be up -d --wait umami || echo "WARNING: Umami did not become healthy, the site starts without it: docker/prod/stack.sh logs umami" >&2
        echo "== 7/7 site and https proxy: build and start"
        fe up -d --build --wait
        site=$(env_value "$FRONTEND_ENV" SITE_ADDRESS)
        port=$(env_value "$FRONTEND_ENV" HTTPS_PORT)
        echo "Ready: https://${site:-localhost}$([ -n "$port" ] && [ "$port" != 443 ] && [ "${site#*:}" = "$site" ] && echo ":$port" || true)"
        umami_panel_report
        umami_api_key_report
        ;;
    umami-password)
        need_files
        shift
        umami_password "$@"
        ;;
    status)
        need_files
        be ps
        fe ps
        umami_panel_report
        umami_api_key_report
        ;;
    logs)
        need_files
        shift
        if [ "${1:-}" = proxy ] || [ "${1:-}" = web ]; then fe logs --tail 100 "$@"; else be logs --tail 100 "$@"; fi
        ;;
    down)
        need_files
        fe down
        be down
        ;;
    *)
        echo "Usage: $0 up|status|logs [service]|down|umami-password [--forgot] [user]" >&2
        exit 2
        ;;
esac
