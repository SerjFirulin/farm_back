#!/usr/bin/env bash
# Whole production stack with one command (T-064): backend, migrations, site and the https reverse proxy.
#
#   docker/prod/stack.sh up        build and start everything, apply migrations (also the way to update)
#   docker/prod/stack.sh status    state of containers
#   docker/prod/stack.sh logs [service]
#   docker/prod/stack.sh down      stop and remove containers and networks (volumes with data stay)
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
case "${1:-}" in
    up)
        need_files
        check_mail
        echo "== 1/5 backend: build and start (scheduler waits for the migrations: its queue table does not exist yet on an empty database)"
        be up -d --build --wait database redis php nginx
        echo "== 2/5 migrations"
        be exec -T php php bin/console doctrine:migrations:migrate --no-interaction
        echo "== 3/5 catalog cache"
        be exec -T php php bin/console cache:pool:clear app.tagged_cache
        echo "== 4/5 scheduler: start after the migrations"
        be up -d --build --wait scheduler
        echo "== 5/5 site and https proxy: build and start"
        fe up -d --build --wait
        site=$(env_value "$FRONTEND_ENV" SITE_ADDRESS)
        port=$(env_value "$FRONTEND_ENV" HTTPS_PORT)
        echo "Ready: https://${site:-localhost}$([ -n "$port" ] && [ "$port" != 443 ] && [ "${site#*:}" = "$site" ] && echo ":$port" || true)"
        ;;
    status)
        need_files
        be ps
        fe ps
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
        echo "Usage: $0 up|status|logs [service]|down" >&2
        exit 2
        ;;
esac
