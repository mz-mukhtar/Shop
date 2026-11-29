# Local Docker environment

This Compose stack is for local development and synthetic demonstrations. It builds the PHP application and Vite assets from the committed lockfiles, starts MariaDB 11.4 and captures mail in Mailpit. The app and inbox bind to loopback; the database has no host port. It does not configure a production web server or public TLS.

## Start

From the repository root, with Docker Compose and OpenSSL installed:

```bash
bash deploy/docker/up.sh
```

The script creates `deploy/docker/.env.local` with a stable local app key and random database passwords. This ignored file and the named database/storage volumes survive an ordinary restart. The script builds the image, waits for MariaDB, applies migrations and seeds the Basic, Standard and Business reference plans. Re-run it after pulling source changes to rebuild and apply new migrations.

The Compose network defaults to `172.29.250.0/24` so it can start on Docker hosts whose automatic subnet pool is exhausted. If that subnet overlaps a local network, set `SHOP_DOCKER_SUBNET` to a free private `/24` before running `up.sh`; Compose will use that value. Do not remove unrelated Docker networks to make room.

Open `http://127.0.0.1:18094` for the site and `http://127.0.0.1:18095` for the local inbox. The addresses are local only. Do not point this stack at Yegara or use real shop data or mailboxes.

## First platform administrator

Create the first administrator through the interactive, password-prompting command. Use a synthetic email whose messages you will read in Mailpit:

```bash
docker compose --env-file deploy/docker/.env.local -f deploy/docker/compose.yaml exec app \
  php artisan platform:bootstrap-admin 'operator@example.test' 'Local Platform Operator' --confirm-new-platform
```

Sign in, verify the email from Mailpit, then create shops in the application. The bootstrap command intentionally asks for the password privately; no administrator password is stored in Compose.

## Stop or remove local data

```bash
docker compose --env-file deploy/docker/.env.local -f deploy/docker/compose.yaml down
```

For a new disposable database and media volume, run `down --volumes` instead and then run `up.sh`. That deletes only this Compose project's named volumes. Removing `.env.local` generates new credentials and an app key on the next run; do that only after removing the old volumes. The cPanel package and its deployment procedure are separate from this local stack.
