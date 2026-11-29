#!/usr/bin/env bash
set -euo pipefail

docker_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
private_env="$docker_dir/.env.local"

if [[ ! -f "$private_env" ]]; then
    umask 077
    {
        printf 'APP_KEY=base64:%s\n' "$(openssl rand -base64 32)"
        printf 'DB_PASSWORD=%s\n' "$(openssl rand -hex 24)"
        printf 'DB_ROOT_PASSWORD=%s\n' "$(openssl rand -hex 24)"
    } > "$private_env"
fi

docker compose --env-file "$private_env" -f "$docker_dir/compose.yaml" up --build -d --wait
docker compose --env-file "$private_env" -f "$docker_dir/compose.yaml" exec -T app php artisan migrate --force --no-interaction
docker compose --env-file "$private_env" -f "$docker_dir/compose.yaml" exec -T app php artisan db:seed --class=SubscriptionPlanSeeder --no-interaction

printf '%s\n' 'Local shop: http://127.0.0.1:18094' 'Local inbox: http://127.0.0.1:18095'
printf '%s\n' 'To create the first admin, follow deploy/docker/README.md.'
