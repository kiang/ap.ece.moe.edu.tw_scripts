# ap.ece.moe.edu.tw_scripts

Automation scripts for collecting, processing, and publishing preschool data from Taiwan's Ministry of Education (MOE) early childhood education management system ([ap.ece.moe.edu.tw](https://ap.ece.moe.edu.tw)).

Processed data is written to the sibling repository `ap.ece.moe.edu.tw`, which is served as a static site.

---

## Requirements

- PHP 8.1+
- Composer dependencies (see `composer.json`)
- Python 3 with PyTorch, torchvision, Pillow (for `game/` CAPTCHA solver)
- Tesseract OCR (`/usr/bin/tesseract`)
- ImageMagick (`convert`)
- Git (`/usr/bin/git`)

Install PHP dependencies:

```bash
composer install
```

---

## Repository Layout

```
ap.ece.moe.edu.tw_scripts/
├── config.php              # Shared configuration (paths, autoloader)
├── areas.json              # City/town codes for MOE map API
├── cron.php                # Main pipeline orchestrator
├── slip.php                # Fee slip processing pipeline
│
├── 01_crawler.php          # Scrape preschool basic info
├── 01_map_raw.php          # Fetch location data from MOE map API
├── 01_punish.php           # Full historical punishment scrape
├── 01_punish_daily.php     # Incremental daily punishment update
├── 01_kids_vehicle.php     # Fetch shuttle vehicle open data
│
├── 02_punish2json.php      # Convert raw HTML punishment pages → JSON
│
├── 03_geocoding.php        # Geocode addresses, generate GeoJSON
├── 03_punish_combine.php   # Merge punishment records into preschools data
│
├── 04_slip2data.php        # Parse HTML fee slips → structured JSON
│
├── 05_summary1.php         # Calculate monthly fees from slip data
├── 05_summary2.php         # Detailed fee comparison reports
├── 05_summary3.php         # Year-over-year fee change reports
│
├── 06_pre_public.php       # Process quasi-public (準公共化) preschool data
├── 07_missing.php          # Report missing/anomalous fee data
├── fix.php                 # Utility: sort and repair ID mapping file
│
└── game/                   # CAPTCHA solver for fee slip downloads
    ├── index.php               # Manual solving interface
    ├── fast.php                # Tesseract OCR automated solver
    ├── fast_pytorch.php        # PyTorch CNN automated solver
    ├── fast_with_custom_model.php  # Custom Tesseract model solver
    ├── select.php              # Review/correct failed predictions
    ├── prepare_training_data.php   # Prepare CAPTCHA training data
    ├── test_custom_model.php   # Benchmark OCR model accuracy
    ├── check_setup.php         # Verify PyTorch environment
    ├── debug_torch.php         # Debug PyTorch wrapper execution
    ├── predict_captcha.py      # PyTorch inference script
    ├── predict_safe.py         # Inference with graceful fallback
    ├── predict_wrapper.sh      # Shell wrapper for Python inference
    ├── train_pytorch_model.py  # Train PyTorch CNN model
    ├── train_simple.py         # Simplified training script
    ├── analyze_dataset.py      # Analyze CAPTCHA training dataset
    ├── check_cuda.py           # Check CUDA availability
    └── train_tesseract_model.sh    # Train custom Tesseract model
```

---

## Configuration

`config.php` is included by every script and provides:

| Variable | Value | Description |
|---|---|---|
| `$scriptsDir` | `__DIR__` | Absolute path to this scripts repo |
| `$dataRepo` | `$scriptsDir` with `_scripts` stripped | Absolute path to the data repo |

This means both repos must be siblings with the naming convention:

```
/some/path/ap.ece.moe.edu.tw           ← data repo
/some/path/ap.ece.moe.edu.tw_scripts   ← this repo
```

No hardcoded paths — deployment to a different directory works automatically.

---

## Data Pipeline

### Full pipeline (`cron.php`)

Run via cron to collect and publish all data:

```
git pull (data repo)
    ↓
01_crawler.php       → docs/data/*.csv
01_map_raw.php       → raw/map/*.json
01_punish_daily.php  → docs/data/punish/*/*.json
    ↓
slip.php pipeline (see below)
    ↓
03_punish_combine.php → docs/punish_all.json
    ↓
git add -A && git commit && git push (data repo)
```

### Fee slip pipeline (`slip.php`)

Run as part of `cron.php`, or standalone after new slips are downloaded:

```
04_slip2data.php   → docs/data/slip114/*/*.json
05_summary1.php    → docs/data/summary1/*/*.csv
03_geocoding.php   → docs/preschools.json, docs/data/features/*.json
01_kids_vehicle.php → docs/kids_vehicles.json
    ↓
git add -A && git commit && git push (data repo)
```

### Data flow diagram

```
MOE website ─────────────────────────────────────────┐
  pubSearch.aspx  →  01_crawler.php  →  docs/data/*.csv
  punishSearch.aspx → 01_punish_daily.php → docs/data/punish/
  map API         →  01_map_raw.php  →  raw/map/*.json
  fee slip pages  →  game/*.php      →  raw/slip114/
  (with CAPTCHA)

Open data ────────────────────────────────────────────┐
  thb.gov.tw (vehicles) → 01_kids_vehicle.php → docs/kids_vehicles.json

Processing ───────────────────────────────────────────┐
  raw/slip114/    →  04_slip2data.php  →  docs/data/slip114/
  docs/data/slip114/ → 05_summary1.php → docs/data/summary1/
  docs/data/      →  03_geocoding.php  →  docs/preschools.json
  docs/data/punish/ → 03_punish_combine.php → docs/punish_all.json
```

---

## Scheduled Execution

Add to crontab:

```cron
0 19 * * * /usr/bin/php -q /path/to/ap.ece.moe.edu.tw_scripts/cron.php
```

`cron.php` handles git pull, all data collection, and git push automatically.

---

## Script Reference

### `01_crawler.php`

Scrapes all preschool basic information from the MOE public search page, paginating through all results (~690 pages).

**Output:** `docs/data/{city}.csv` — one file per city with fields:

| Field | Description |
|---|---|
| reg_no | Registration certificate number |
| reg_docno | Registration document number |
| reg_date | Approval date |
| title | Preschool name |
| owner | Principal/director |
| city | City |
| town | District/town |
| type | Type (public / private / quasi-public / non-profit) |
| address | Street address |
| floor | Floors used |
| size / size_in / size_out | Total / indoor / outdoor area |
| tel | Phone number |
| url | Preschool website |
| count_approved | Approved enrollment capacity |
| shuttle | Shuttle bus availability |
| pre_public | Quasi-public status |
| is_free5 | 5-year-old subsidy eligibility |
| is_after | After-school care offered |
| penalty | Has penalty record (有/無) |
| has_slip | Has fee slip in current year (yes/no) |

---

### `01_map_raw.php`

Fetches JSON location data for each city/town area from the MOE map API using codes in `areas.json`.

**Output:** `raw/map/{code}.json` — array of preschool location entries with `lat`, `lng`, `sid`, `name`, `type`.

---

### `01_punish.php`

Full historical scrape of all punishment records from the MOE website, city by city. Use for initial data collection or full refresh. For daily updates, use `01_punish_daily.php` instead.

**Output:**
- `raw/punish/{city}/` — raw HTML pages
- `docs/data/punish/{city}/{school}.json` — structured punishment records

---

### `01_punish_daily.php`

Incremental scrape of punishment records. Fetches current records and merges with existing data, avoiding duplicates. Used in the daily cron pipeline.

**Output:** `docs/data/punish/{city}/{school}.json`

Each record: `[date, case_number, law_article, violation_description, person, penalty, school_name]`

---

### `01_kids_vehicle.php`

Downloads open data from the Highway Bureau (thb.gov.tw) and matches shuttle vehicles to preschools.

**Output:** `docs/kids_vehicles.json` — map of preschool ID → vehicle details.

---

### `02_punish2json.php`

Parses raw HTML punishment detail pages (from `01_punish.php`) into JSON format. Not needed when using `01_punish_daily.php`.

**Input:** `raw/punish/*/item_*.html`
**Output:** `docs/data/punish/{city}/{school}.json`

---

### `03_geocoding.php`

Core processing script. Geocodes all preschools and produces the final GeoJSON used by the frontend map.

**Process:**
1. Loads existing preschool features and assigns UUIDs to new ones
2. Matches addresses against map API data (`raw/map/`)
3. Falls back to NLSC Taiwan geocoding API for unmatched addresses
4. Attaches fee summary data from `docs/data/summary1/`
5. Writes individual feature files and the combined `preschools.json`

**Output:**
- `docs/data/features/{uuid}.json` — one GeoJSON Feature per preschool
- `docs/preschools.json` — GeoJSON FeatureCollection of all preschools

---

### `03_punish_combine.php`

Merges punishment JSON records with the preschools dataset.

**Output:** `docs/punish_all.json` — all punishment records indexed by person name, with school IDs attached.

---

### `04_slip2data.php`

Parses downloaded HTML fee slip pages into structured JSON.

**Input:** `raw/slip114/{city}/{school}.html`
**Output:** `docs/data/slip114/{city}/{school}.json`

JSON structure:
```json
{
  "meta": { "school_name": "...", "city": "..." },
  "slip": {
    "{age}": {
      "{semester}": {
        "{class_type}": [
          { "item": "學費", "amount": 12000 }
        ]
      }
    }
  }
}
```

---

### `05_summary1.php`

Calculates monthly fee rates from slip data for display on the map.

**Output:** `docs/data/summary1/{city}/{age}.csv`

Columns: `point` (school ID), `area`, `type`, `months`, `total1`, `total2`, `monthly1` (monthly tuition), `monthly2` (monthly supplementary fees), `total3`.

---

### `05_summary2.php` / `05_summary3.php`

Generate supplementary fee reports for analysis:
- `05_summary2.php` — detailed breakdown per school/age/class
- `05_summary3.php` — year-over-year fee changes

---

### `06_pre_public.php`

Processes quasi-public (準公共化) preschool features from the `git_preschools/` data source.

---

### `07_missing.php`

Diagnostic script. Reports quasi-public preschools with unusually high supplementary fees (>4500 NTD/month). Output to stdout only.

---

### `fix.php`

Utility script. Re-sorts the `docs/data/id/id.csv` ID mapping file. Run manually when needed.

---

## game/ — CAPTCHA Solver

Fee slips require solving a CAPTCHA before the page can be downloaded. The `game/` directory implements a progressive CAPTCHA-solving system.

### Approach

| Script | Method | Notes |
|---|---|---|
| `index.php` | Human manual | Fallback; builds `base/` training dataset |
| `fast.php` | Tesseract OCR | Default automated solver |
| `fast_with_custom_model.php` | Custom Tesseract | Uses trained `.traineddata` |
| `fast_pytorch.php` | PyTorch CNN | Highest accuracy; requires trained model |

### Workflow

1. Run `fast_pytorch.php` (or `fast.php`) to download fee slips automatically
2. Failed CAPTCHAs are saved to `game/failed/` for review
3. Use `select.php` to review and correct failed predictions
4. Corrected images are moved to `game/base/`
5. Use `prepare_training_data.php` → `train_pytorch_model.py` to retrain the model

### Training the PyTorch model

```bash
php prepare_training_data.php
python3 train_pytorch_model.py
```

Model is saved as `game/captcha_model_best.pth`.

### Checking setup

```bash
php game/check_setup.php
```

### Gitignored game files

The following are not tracked in git (local data only):

| Path | Contents |
|---|---|
| `game/base/` | Solved CAPTCHA images (training data) |
| `game/failed/` | Failed predictions for review |
| `game/training/` | Tesseract training output |
| `game/cookies.json` | Session cookies |
| `game/captcha_model_best.pth` | Trained PyTorch model weights |
| `game/training_history.png` | Training loss/accuracy chart |

---

## Related Repositories

| Repo | Purpose |
|---|---|
| `ap.ece.moe.edu.tw` | Data repo — raw data, processed JSON/CSV, static site |
| `ap.ece.moe.edu.tw_scripts` | This repo — collection and processing scripts |
