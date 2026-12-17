# Decision Dossier

Private, passcode-protected Decision Dossiers for CFBDepth clients. Depth Leads manage players, offers, NIL and the Signed status in `/admin`; players and agents open their Dossier from a share link plus a 6-digit passcode.

- **Individual** account: one player. Share `/d/{link}` with the player's passcode.
- **Agent** account: many players. Share `/a/{link}` with the agent passcode; the Dossier has a player dropdown. Each player also keeps their own `/d/` link.

Data comes from the Google Sheets (position Player Databases and 700 MASTER), cached in MySQL every 15 minutes. The Playing Time Predictor follows the spec doc: 5,000 simulations per room, ranking on an adjusted rating that is never shown, with empirical FBS playing-time curves rebuilt on every sync. The season comes from the sheets' Control tab: while it says 26, a player returns in 2027 only with YER ≥ 2; at 27 the rule becomes YER ≥ 1.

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

1. **Subdomain.** Site Tools → Domain → Subdomains: create `dossier.cfbdepth.com`. Upload this repo to a folder outside `public_html` (for example `~/decision-dossier`) by SFTP or Git, then point the subdomain's document root to `~/decision-dossier/public`. Turn on the free SSL certificate for the subdomain.
2. **Database.** Site Tools → MySQL: create a database and user, give the user all privileges on it.
3. **Google access.** In Google Cloud, create a service account, enable the Google Sheets API, and download a JSON key. Upload it to `~/decision-dossier/secrets/google-service-account.json`. Share each Player Database sheet and 700 MASTER with the service account's email as **Viewer**.
4. **Config.** Copy `config.sample.php` to `config.php` and fill in the database and `base_url`.
5. **Install** (Site Tools → Devs → SSH, or ask SiteGround support to run it):
   ```
   cd ~/decision-dossier
   php bin/install.php "Your Name" you@cfbdepth.com
   php bin/load_zips.php
   php cron/sync.php
   ```
6. **Cron.** Site Tools → Devs → Cron Jobs, every 15 minutes: `php ~/decision-dossier/cron/sync.php >> ~/decision-dossier/sync.log 2>&1`
7. Sign in at `https://dossier.cfbdepth.com/admin`, add Jack and Ryan under **Team**, then create accounts.

## Local test

```
cp config.sample.php config.php   # set dsn to sqlite:/tmp/dossier.db
php bin/install.php "Test" test@example.com
php -S 127.0.0.1:8080 -t public public/index.php
```

Zip data: GeoNames (CC BY 4.0). Logos: ESPN CDN, the same source cfbdepth.com uses.
