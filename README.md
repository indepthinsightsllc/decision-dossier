# Decision Dossier

Private, passcode-protected Decision Dossiers for CFBDepth clients. Depth Leads manage players, offers, NIL and the Signed status in `/admin`; players and agents open their Dossier from a share link plus a 6-digit passcode.

- **Individual** account: one player. Share `/d/{link}` with the player's passcode.
- **Agent** account: many players. Share `/a/{link}` with the agent passcode; the Dossier has a player dropdown. Each player also keeps their own `/d/` link.

The staff comes from the coach tracker sheet (`src/Tracker.php`): the 2027 head coach and both play-callers at each school, with style, run/pass, pace, havoc and the last three seasons, plus targets by position counted from the player sheets. Coach ratings show only in the admin; `Tracker::forClient()` strips them from client pages. The player's side of the ball leads each school section. If the tracker can't be read, the last good copy stays and the admin home page says why. The 2027 defensive play-caller's scheme also sets the number of starting spots in the predictor.

Each school section shows the play-caller on the player's side and a head coach write-up (`src/HeadCoach.php`). The write-up is built from Coaches Import on every sync. "Good to know" facts start from `data/head_coaches.json` (keyed by coach ID, with sources) and can be edited on a player's admin page under **Head coach facts**.

Data comes from the Google Sheets (position Player Databases, 700 MASTER and the coach tracker), cached in MySQL every 15 minutes. The Playing Time Predictor follows the spec doc: 5,000 simulations per room, ranking on an adjusted rating that is never shown, with empirical FBS playing-time curves rebuilt on every sync. The season comes from the sheets' Control tab: while it says 26, a player returns in 2027 only with YER ≥ 2; at 27 the rule becomes YER ≥ 1.

After every sync, each offer's room is compared with its last snapshot. New players, status changes, rating moves of 0.5+, departures, coaching changes and predictor moves of 10+ points create an alert in the admin and an email to the Depth Lead. Each player's admin page also has **Written updates**: an editable initial look (top 4 schools, main competition, departures, staff, distance, NIL, things to watch) and a 1-2 line note for every room change, ready to copy to the agent or player. The note is also in the Depth Lead's alert email. Recruiting stars (R-Star) show for every player. Once an offer is marked Signed, the Dossier and alerts track only that school.

## Layout

```
public/       web root (index.php router, .htaccess)
src/          app code (Db, Sheets, Sync, Predictor, Dossier, Alerts, Auth, Admin)
views/        Dossier page template
cron/sync.php sheet sync + alerts (every 15 minutes)
bin/          install.php (tables + first user), load_zips.php (US zip codes)
data/         ESPN logo ids for the 138 FBS schools
secrets/      Google service-account key (never committed)
```

## Deploy on SiteGround

Full click-by-click guide: "Decision Dossier: SiteGround setup guide" (Claude Doc). In short:

1. Site Tools: create subdomain `dossier`, Let's Encrypt SSL, PHP 8.2+, a MySQL database and user.
2. Google Cloud: enable the Sheets API, create a service account and a JSON key, and share the 12 sheets with it as Viewer.
3. Upload this repo to `www/dossier.cfbdepth.com/` and move `public/index.php` and `public/.htaccess` into `public_html/`.
4. Copy `config.sample.php` to `config.php` and fill it in, including a temporary `setup_key`. Put the key at `secrets/google-service-account.json`.
5. Open `/setup?key=<setup_key>` to create the tables and the first admin, load zip codes and run the first sync. Then delete `setup_key`.
6. Cron, every 15 minutes: `php /home/customer/www/dossier.cfbdepth.com/cron/sync.php >> /home/customer/www/dossier.cfbdepth.com/sync.log 2>&1`

## Local test

```
cp config.sample.php config.php   # set dsn to sqlite:/tmp/dossier.db
php bin/install.php "Test" test@example.com
php -S 127.0.0.1:8080 -t public public/index.php
```

Zip data: GeoNames (CC BY 4.0). Logos: ESPN CDN, the same source cfbdepth.com uses.
