# Analysis Center

A Laravel application that shows, for one league and one day (US Eastern
time), every game with the information you need before you decide which games
to follow. It does not place bets and it does not predict results.

For each team in a game it shows:

- **Condition**: home or away.
- **At stake**: how much this game matters to the team (high / medium / low /
  nothing), from a seeded simulation of the rest of the season.
- **Elo rank**: the team's place in our Elo model (rank only, never the rating).
- **Record**, the record at home or on the road, the **streak**, and the
  **last 5** results.
- Points (goals) **for and against** per game, and the difference.
- The most important **injury** (soccer: the most important regular starter
  missing from the published lineup).
- **Rest**: days since the last game.

The **Analyze** button opens the detail of one game: what is at stake (the
chance now, if the team wins, and if it loses), rest, weather (football),
earlier meetings, all injuries (with the last game played, games missed and
the team's record without the player), and the average points per period
(season, last 5, today's condition).

## Leagues

| Family             | Leagues                                                                                                                                                                                                                                                                                          | History read |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------ |
| Football (by week) | NFL, college football (FBS)                                                                                                                                                                                                                                                                      | 3 seasons    |
| Daily              | NBA, NHL, men's college basketball (Division I)                                                                                                                                                                                                                                                  | 2 seasons    |
| Soccer (by month)  | 35 domestic leagues: England 1–3, Spain 1–2, Germany 1–2, Italy 1–2, France, Netherlands, Portugal, Belgium, Scotland, Switzerland, Turkey, Greece, Czechia, Sweden, Norway, MLS, NWSL, USL, Liga MX, Brazil 1–2, Argentina, Colombia, Peru, Chile, Uruguay, Ecuador, Saudi Arabia, Japan, China | 2 seasons    |

Every league lives in `config/analysis.php` (ESPN path, label, periods, Elo
settings, stakes rule, season dates). Add or remove a league there.

### Soccer: what is different

- **Elo** includes draws (a draw counts 0.5) and is computed per league.
- **At stake** simulates the league table with 3-1-0 points. The zones come
  from the ESPN standings notes (title, Champions League, Europa League,
  relegation, …). The card shows the zone this game moves the most.
- **Injuries**: ESPN publishes no injury report and no weather for soccer.
  Instead, a _regular starter_ (3 or more starts in the last 5 games) who is
  not in the published starting lineup shows as an absence (4 or more starts =
  high importance). Before the lineup is published, the detail lists the
  regular starters.
- Records are wins-draws-losses, and the streak uses **D** (Spanish **E**) for
  a draw. The period table shows the two halves (extra time excluded).

## Data flow

```
ESPN public API ──► HistorySync (queued job, every 2 h) ──► games, team_ratings
                    BoxStore (finished box scores, read once) ──► espn_boxes
ESPN scoreboard / summary / depth chart / standings (cached) ──┐
games + team_ratings + espn_boxes ─────────────────────────────┴► AnalysisCenter ──► JSON ──► React page
```

- `app/Analysis/History/HistorySync.php` reads finished games (football by
  week, daily leagues by day, soccer by month) into `games`, then rebuilds the
  Elo ranks in `team_ratings`. A period that is final is never read again
  (`history_syncs`).
- `app/Analysis/AnalysisCenter.php` builds the list and the detail. ESPN reads
  are cached in the database cache (scoreboard 2 min, summaries 15 min,
  standings and stakes 10 min, depth charts 6 h) and fail open: a failed read
  shows less data, never an error page.
- Favorites (★) are kept per user, with the day of the game, in the
  `game_marks` table. Each user adds and removes only their own star; the
  **Favorites** page (`app/Analysis/Favorites.php`) shows everyone the games
  any user starred, of every league, with the names of who starred them.
- **Kalshi bets**: starring a game opens a window with every open bet Kalshi has
  on it (`app/Analysis/Kalshi`), with the price of each side. The bet the user
  picks is saved with their star and shown first on its Favorites card. The window
  reads Kalshi's public data, without a key: the user places the bet on Kalshi.
  `config/kalshi.php` holds the Kalshi series of each league and the team codes
  that differ from ESPN, taken from SignalForgeMarket. A game that cannot be
  matched for certain shows no bets instead of the bets of another game.
- **Export**: `app/Analysis/Export.php` puts one day in a JSON file for an AI,
  with the Kalshi prices of each game (`app/Analysis/Kalshi/Market.php`: every
  bet about the game or a team, with decimal odds and the break-even after the
  fee). Player bets are left out. The page has the prompt that asks the AI to
  pick the games first, from the statistics, and then always three bets of 60¢
  or less, each with a grade (A, B or C) that tells how much value it has.

## Access

Standard Laravel authentication (Fortify: registration, email verification,
two-factor, passkeys). The Analysis Center is for **administrators only**:
a signed-in user without the admin role gets `403`.

```bash
php artisan analysis:admin someone@example.com           # give the admin role
php artisan analysis:admin someone@example.com --revoke  # remove it
```

## Interface

- English and Spanish (the **EN / ES** switch on the page; kept in the
  browser).
- Light theme by default; each user can pick dark or system in the starter
  kit's Appearance setting (kept in the browser). The page keeps
  the original dark palette and remaps it for the light theme in
  `resources/css/app.css` (`.analysis-center`).

## Local setup

Requirements: PHP 8.5, Composer, Node with npm, PostgreSQL (or SQLite for a
quick local run).

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
php artisan migrate --seed      # seeds the admin test@example.com / password
php artisan analysis:sync --now # first fill of the history (takes a few minutes)
composer run dev                # php artisan dev: the local dev processes
```

For a quick run without PostgreSQL, set `DB_CONNECTION=sqlite` in `.env` and
create `database/database.sqlite`.

`analysis:sync` takes league keys to sync only some of them:

```bash
php artisan analysis:sync football/nfl soccer/eng.1 --now
```

Without `--now` it queues one job per league.

College football favorites starred before the list was filtered by day can
hold the wrong day. Correct them once, from the date ESPN gives each game:

```bash
php artisan analysis:fix-favorite-days --dry-run # only show the changes
php artisan analysis:fix-favorite-days
```

## Laravel Cloud

1. Create the application from this repository and attach a **PostgreSQL**
   database. Redis is not needed: the cache and the queue use the database
   (`CACHE_STORE=database`, `QUEUE_CONNECTION=database`).
2. Build commands (Settings → Deployments → Build commands):

    ```bash
    composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
    npm ci
    npm run build
    ```

    `npm run build` writes `public/build` (ignored by git); without it every
    page fails with `ViteManifestNotFoundException`.

3. Deploy command: `php artisan migrate --force`.
4. Enable the **scheduler** (it dispatches the history sync every two hours)
   and add a **queue worker** (`php artisan queue:work --timeout=1800`; one
   league can take a few minutes on its first sync).
5. After the first deploy, run `php artisan analysis:sync` once and give the
   admin role with `php artisan analysis:admin`.

## Quality checks

```bash
php artisan test --coverage --min=100   # Pest, 100% coverage, ESPN always faked
vendor/bin/pint --test                  # code style
vendor/bin/phpstan analyse              # Larastan level 7
npm run types:check && npm run check && npm run build
```
