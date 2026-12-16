# Placement

Finds UK finance and economics placements, checks each one against the BU placement rules, tracks applications, builds a tailored CV for each role, and keeps the BU paperwork on track once there is an offer. It uses the same Laravel, Filament and Docker setup as the Me Hub (me.ugosullivan.com), and the hub shows its stats, calendar items and push alerts.

## What runs on its own

| When (UTC) | Command | Does |
| --- | --- | --- |
| Daily 05:30 | `listings:fetch` | Searches Reed and Adzuna, and the Greenhouse / Lever / Ashby boards of target firms. Scores each role, merges the same role from two boards, closes roles that have gone, and moves roles scoring `PLACEMENT_AUTO_SHORTLIST_SCORE`+ into Placements with a tailored CV and draft cover letter. |
| Daily 06:00 | `compliance:refresh` | For a placement with an offer: creates the BU tasks and adds each finished week to the hours log with the contracted hours. |
| Sundays 04:00 | `sponsors:import` | Downloads the Home Office sponsor register and tags sponsors. |
| Mondays 04:30 | `companies:fetch` | Adds active accounting and finance firms in the configured towns from Companies House. |

Also automatic: applying sets a follow-up date 10 days later; an offer fills in default start/end dates and hours; a rejection hides the role it came from; target firms get their job board detected from their name.

## What you do

1. Once: set the API keys and `CV_*` values in `.env` (see `.env.example`), and paste your CV into **CV profile → Import from CV text**.
2. Each day: check the hub's alerts, open the auto-shortlisted placements, finish the bracketed parts of the cover letter, download the CV and apply. Use **Move to Applied** when sent.
3. After an offer: set the status to Offer, correct the dates if the contract differs, tick BU tasks as you do them, and edit an hours week only if it differed from the contract.

## Scoring

Each role starts at 40 and gains or loses points (shown on the role's details): finance title +15, placement or year in industry +15, June 2027 start +15, 7–18 months +15, full-time +5, open to postgraduates +10, preferred location +5, sponsor +3. Hard fails set the BU flag to **Unlikely**: part-time, zero hours, under 30 weeks, undergraduates only, "unrestricted right to work", or a start outside June 2027. All rules passing makes it **Likely OK**; anything unclear is **Check** (ask the employer). Settings are in `config/placement.php`.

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
| `GET /api/hub/summary` | The standard summary every site returns: `{ data: { title, stats: [{label, value, description, color}], agenda: [{date, title, detail, badge, color}], alerts: [{key, title, message, priority, url, tags}] }, meta: { site, admin_url, generated_at } }`. The hub shows `stats` on its dashboard and `agenda` on its calendar, and pushes each new alert key to your phone once through its ntfy server. Alerts: a daily digest of new good-fit roles, each auto-shortlisted role, deadlines in 3 days, follow-ups due, BU tasks due or overdue, and any week under 30 hours. This site sends no email or notifications itself. |
| `GET /api/hub/listings` | Scored roles, best first. Optional query: `search`, `flag[]=likely`, `status[]=shortlisted`, `min_score`, `open=1`, `per_page` (max 100), `page` |
| `GET /api/hub/placements` | `{ data: [ ...placements ], meta: { page, per_page, last_page, total } }`. Optional query: `search`, `status[]=applied`, `active=1`, `per_page` (max 100), `page` |

To connect this site to the hub, open the hub's **Settings → Sites** page and add it with key `placement`, this site's URL, and the same token.

Try it locally:

```sh
curl -H "Authorization: Bearer $HUB_API_TOKEN" http://localhost:8081/api/hub/summary
```
