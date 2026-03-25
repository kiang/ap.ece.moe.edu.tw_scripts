# CLAUDE.md — ap.ece.moe.edu.tw_scripts

## Project overview

This repo contains PHP and Python scripts that collect, process, and publish Taiwan MOE preschool data. Scripts write all output into the sibling data repo `ap.ece.moe.edu.tw`.

## Repo structure convention

Both repos must be siblings with the naming convention:
```
/some/path/ap.ece.moe.edu.tw           ← data repo
/some/path/ap.ece.moe.edu.tw_scripts   ← this repo
```
`config.php` derives `$dataRepo` by stripping `_scripts` from `__DIR__`. Never hardcode absolute paths.

## Key files

- `config.php` — single source of truth for `$dataRepo`, `$scriptsDir`, and `vendor/autoload.php`. Every script starts with `require __DIR__ . '/config.php'`.
- `cron.php` — main pipeline orchestrator, meant to be run by cron daily.
- `slip.php` — fee slip processing sub-pipeline, called by `cron.php`.
- `areas.json` — city/town area codes for the MOE map API.
- `game/` — CAPTCHA solver for fee slip downloads; see `game/` section below.

## SSL

All HTTP clients (Goutte/Symfony HttpClient) must disable SSL verification — the target server (`ap.ece.moe.edu.tw`) has a certificate that fails local CA verification:

```php
// top-level scripts
$client = new Client(HttpClient::create(['verify_peer' => false, 'verify_host' => false]));

// game/ scripts (use $httpClient variable, passed to Client constructor)
$httpClient = HttpClient::create(['verify_peer' => false, 'verify_host' => false]);
$client = new Client($httpClient, null, $cookieJar);

// plain file_get_contents
$ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
file_get_contents($url, false, $ctx);
```

Always apply this pattern when adding new HTTP calls. Do not attempt to fix the underlying certificate issue.

## game/ scripts

- `game/` scripts require `dirname(__DIR__) . '/config.php'` (one level deeper).
- The following paths are gitignored (local data, not tracked):
  - `game/base/`, `game/failed/`, `game/training/`
  - `game/cookies.json`, `game/task.json`
  - `game/captcha_model_best.pth`, `game/training_history.png`
  - `game/qq.png`, `game/qq.txt`, `game/qq_orig.png`

## Dependencies

- PHP 8.1+, Composer (`composer install`)
- `vendor/` is gitignored — always run `composer install` after cloning
- Python 3, PyTorch, Pillow (for `game/` AI solver)
- Tesseract OCR at `/usr/bin/tesseract`
- Git at `/usr/bin/git`

## Data repo (`_config.php`)

`ap.ece.moe.edu.tw/_config.php` holds TGOS geocoding API credentials (`APPID`, `APIKey`). This file is not tracked in the data repo. When geocoding fails or returns empty results, check that these credentials are set.

## What NOT to do

- Do not commit to the data repo (`ap.ece.moe.edu.tw`) directly from this repo — `cron.php` and `slip.php` handle git operations on the data repo.
- Do not add `$dataRepo` or absolute paths anywhere except `config.php`.
- Do not add SSL verification back — it will break all HTTP calls.
