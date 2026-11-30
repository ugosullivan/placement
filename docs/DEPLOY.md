# Deploying to Dokploy

## How it works

- Dokploy runs only `docker-compose.yml`. `docker-compose.override.yml` is for local development and is ignored.
- `services/php/Dockerfile` builds the `prod` target. It copies `app/` into the image, runs `composer install --no-dev` and publishes Filament's assets. No bind mounts are used.
- Three containers run:
  - `app`: nginx + php-fpm on port 8080. On start it runs migrations and caches config, routes and views (`AUTORUN_ENABLED`).
  - `scheduler`: `php artisan schedule:work`. Nothing is scheduled yet, but it is ready for jobs.
  - `db`: MySQL 8.4, stored in the `mysqldb` volume.
- Uploaded files and logs are stored in the `storage` volume.
- `.env` is never committed. In Dokploy, the **Environment** tab becomes that file.

## First deploy

1. Push the repo:
   ```sh
   git remote add origin https://github.com/ugosullivan/placement.git
   git branch -M main
   git push -u origin main
   ```
2. In Dokploy, open **Create Service → Compose**. Choose GitHub as the source, select the repo and the `main` branch, and set the compose path to `./docker-compose.yml`.
3. In the **Environment** tab, paste `.env.example` and change these values:
   ```env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://placement.ugosullivan.com
   APP_KEY=base64:...        # generate locally: scripts/env.sh artisan key:generate --show
   DB_PASSWORD=<strong random>
   ADMIN_EMAIL=<you>
   ADMIN_PASSWORD=<strong random>
   HUB_API_TOKEN=<openssl rand -hex 32>   # put the same value in the hub's .env
   ```
4. In the **Domains** tab, add your domain with service `app`, port `8080` and HTTPS on. Point the domain's DNS A record at the server.
5. Click **Deploy**.
6. Create the admin user. Do this once, and again whenever you change `ADMIN_PASSWORD`. Open a terminal on the `app` container and run:
   ```sh
   php artisan db:seed --force
   ```
7. Log in at `https://placement.ugosullivan.com/admin`, then set up two-factor authentication from your profile.

## Updating

Push to `main`, then click **Deploy**. You can turn on **Autodeploy** so every push deploys on its own. Migrations run automatically on start.

## Gotchas

- If you change `DB_PASSWORD` after the first deploy, MySQL will not pick it up, because the user already exists in the volume. Keep the password, or change it inside MySQL as well.
- Don't delete the `mysqldb` volume. It holds all your data.
- Back up the database from Dokploy's **Volume Backups**, or run `mysqldump` from the `db` container.
