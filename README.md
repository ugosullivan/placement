# Placement

Grades the finance and economics roles you find against the BU placement rules and your CV, tracks applications, builds a tailored CV for each role, and keeps the BU paperwork on track once there is an offer. It uses the same Laravel, Filament and Docker setup as the Me Hub (me.ugosullivan.com), and the hub shows its stats, calendar items and push alerts.

## What runs on its own

| When (UTC) | Command | Does |
| --- | --- | --- |
| Daily 06:00 | `compliance:refresh` | For a placement with an offer: creates the BU tasks and adds each finished week to the hours log with the contracted hours. |

Nothing is fetched from job boards or public registers: every role and company is added by you.

Also automatic: changing your CV profile grades the open roles again; applying sets a follow-up date 10 days later; an offer fills in default start/end dates and hours; a rejection hides the role it came from; roles past their closing date leave **To review**.

## What you do

1. Once: set the `CV_*` values in `.env` (see `.env.example`), and paste your CV into **CV profile → Import from CV text**.
2. When you find a role: **Roles → Add role**, paste the advert, upload the CV for that job (PDF or .docx, optional), and read the grade. **Shortlist** it if it is worth applying for; that moves it to Placements with your CV (or, if you uploaded none, one tailored from your CV profile) and a draft cover letter. Each job keeps its own advert and CV; after shortlisting, edit them in Placements.
3. To apply: finish the bracketed parts of the cover letter, download the CV and apply. Use **Move to Applied** when sent.
4. After an offer: set the status to Offer, correct the dates if the contract differs, tick BU tasks as you do them, and edit an hours week only if it differed from the contract.

## Scoring

The score is the average of two parts, both shown on the role's details:

- **Role rules** (0–100), below.
- **CV match**: the share of the skills and tools named in the advert that appear in the CV you uploaded for that job (or, without one, anywhere in your CV profile), with the missing ones listed. It matches keywords and their word endings, not meaning. If there is no readable CV or the advert names fewer than 3 known skills, the score is the role rules alone.

Clearly non-finance roles are capped at 45. The BU flag comes from the rules only, so a good CV match never hides a failed rule.

For the role rules, each role starts at 40 and gains or loses points: finance title +15, placement or year in industry +15, June 2027 start +15, 7–18 months +15, full-time +5, open to postgraduates +10, preferred location +5. Hard fails set the BU flag to **Unlikely**: part-time, zero hours, under 30 weeks, undergraduates only, "unrestricted right to work", or a start outside June 2027. All rules passing makes it **Likely OK**; anything unclear is **Check** (ask the employer). Settings are in `config/placement.php`.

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
| `test [args]` | Run the tests against a separate throwaway MySQL (`db-test`), never the real database |
| `logs` | Follow logs |

Log in with `ADMIN_EMAIL` / `ADMIN_PASSWORD` from `.env`.

## Hub API

The hub reads from these endpoints. Each request must send `Authorization: Bearer <HUB_API_TOKEN>`. If `HUB_API_TOKEN` is empty, the API is switched off. The limit is 60 requests a minute.

| Endpoint | Returns |
| --- | --- |
| `GET /api/hub/summary` | The standard summary every site returns: `{ data: { title, stats: [{label, value, description, color}], agenda: [{date, title, detail, badge, color}], alerts: [{key, title, message, priority, url, tags}] }, meta: { site, admin_url, generated_at } }`. The hub shows `stats` on its dashboard and `agenda` on its calendar, and pushes each new alert key to your phone once through its ntfy server. Alerts: deadlines in 3 days, follow-ups due, BU tasks due or overdue, and any week under 30 hours. This site sends no email or notifications itself. |
| `GET /api/hub/listings` | Scored roles, best first. Optional query: `search`, `flag[]=likely`, `status[]=shortlisted`, `min_score`, `open=1`, `per_page` (max 100), `page` |
| `GET /api/hub/placements` | `{ data: [ ...placements ], meta: { page, per_page, last_page, total } }`. Optional query: `search`, `status[]=applied`, `active=1`, `per_page` (max 100), `page` |

To connect this site to the hub, open the hub's **Settings → Sites** page and add it with key `placement`, this site's URL, and the same token.

Try it locally:

```sh
curl -H "Authorization: Bearer $HUB_API_TOKEN" http://localhost:8081/api/hub/summary
```
