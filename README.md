# Placement

Tracks placement applications. It uses the same Laravel, Filament and Docker setup as the Me Hub (me.ugosullivan.com). It also exposes a small read-only API so the hub can show placement data on its dashboard.

## Layout

```
app/                         the Laravel project (mounted into the container)
  app/                       Laravel's PHP classes: Models, Filament, Http...
  config/ database/ routes/  standard Laravel folders
services/php/Dockerfile      one image, two targets: dev (bind mount) and prod (code baked in)
docker-compose.yml           production stack: app, scheduler, db. Dokploy uses only this file
docker-compose.override.yml  local-only extras: port 8081, live code mount, local DB folder
scripts/                     env.sh / env.cmd helpers (see Commands)
docs/DEPLOY.md               how to deploy to Dokploy
```

## Commands

Use `scripts/env.sh <command>` on Linux/Mac and `scripts\env <command>` on Windows.

| Command | Does |
| --- | --- |
| `init` | Copy `.env.example` to `.env` if missing, build images, install packages, generate `APP_KEY`, migrate, seed the admin user. Safe to re-run. |
| `up` / `down` | Start / stop the stack. The app is at http://localhost:8081/admin (the hub uses 8080) |
| `shell` | Open a shell in the app container |
| `artisan <args>` | Run artisan in the app container |
| `logs` | Follow logs |

Log in with `ADMIN_EMAIL` / `ADMIN_PASSWORD` from `.env`.

## Hub API

The hub reads from these endpoints. Each request must send `Authorization: Bearer <HUB_API_TOKEN>`. If `HUB_API_TOKEN` is empty, the API is switched off. The limit is 60 requests a minute.

| Endpoint | Returns |
| --- | --- |
| `GET /api/hub/summary` | The standard summary every site returns: `{ data: { title, stats: [{label, value, description, color}], agenda: [{date, title, detail, badge, color}] }, meta: { site, admin_url, generated_at } }`. The hub shows `stats` on its dashboard and `agenda` on its calendar. |
| `GET /api/hub/placements` | `{ data: [ ...placements ], meta: { page, per_page, last_page, total } }`. Optional query: `search`, `status[]=applied`, `active=1`, `per_page` (max 100), `page` |

To connect this site to the hub, open the hub's **Settings → Sites** page and add it with key `placement`, this site's URL, and the same token.

Try it locally:

```sh
curl -H "Authorization: Bearer $HUB_API_TOKEN" http://localhost:8081/api/hub/summary
```
