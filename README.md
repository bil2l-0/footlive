# FootLive

FootLive is an Arabic-first, right-to-left football fixtures and live-match website built with Laravel 12.

## Main features

- Daily fixtures grouped by competition, with team crests, kickoff times and match status.
- Match pages with scores, events, lineups, statistics and an embedded match player.
- Admin tools for managing competitions, teams, matches and pending imports.
- SirTV fixture import and removal monitoring.
- KoraFor match-data synchronization through the scheduled Laravel command.
- Clean Player embed URLs are stored by FootLive's stream synchronization bot. The Clean Player application is maintained separately.

## Match-data update flow

- `footlive:update-korafor` runs every minute through the Laravel scheduler.
- Scores and match status are refreshed on each successful KoraFor update.
- Match-level statistics are cached for 15 minutes to reduce repeated provider requests.
- Match pages and the homepage render the stored provider score without writing to the database during visitor requests.
- A match is marked finished after KoraFor confirms full-time and the three-minute player grace period expires. Extra-time and an ongoing penalty shootout are treated as active match states; final after-extra-time/after-penalties statuses can finish normally.

## Admin security

The admin login is limited to five failed attempts per email/IP pair per 60-second window. Successful authentication clears the rate-limit counter. Admin routes remain protected by the admin middleware.

## Development

Requirements: PHP 8.2+, Composer, Node.js and npm.

```powershell
composer install
npm ci
php artisan key:generate
php artisan migrate
php artisan test --testsuite=Unit
```

Copy `.env.example` to `.env` and configure the database and provider credentials locally. Never commit `.env`, API keys, bot tokens or production credentials.

## Deployment

The production website is deployed separately from Clean Player. FootLive code changes must not be used to replace or modify the Clean Player application. Confirm the deployment workflow and live-site behavior after pushing changes.
