# Data sources for the rice-yield research (TC-ACC-001)

Every file here was downloaded as-is; nothing in it was edited by hand. The scripts in `research/` read these
files directly.

## PSA OpenSTAT: palay production and area harvested, Batangas

| File | Table | Selection |
|---|---|---|
| `psa/batangas_palay_production_1987_2026.csv` | `0012E4EVCP0.px`: "Palay and Corn: Volume of Production in Metric Tons by Ecosystem/Croptype, Quarter, Semester, Region and Province, 1987-2026" (table updated 2026-10-29) | Irrigated Palay, Rainfed Palay, Palay; Batangas; 1987–2026; Quarters 1–4, Semesters 1–2, Annual |
| `psa/batangas_palay_area_harvested_1987_2026.csv` | `0022E4EAHC0.px`: "Palay and Corn: Area Harvested in Hectares by Ecosystem/Croptype, Quarter, Semester, Region and Province, 1987-2026" (table updated 2026-10-29) | same selection |

- Publisher: Philippine Statistics Authority (PSA), OpenSTAT, https://openstat.psa.gov.ph
- Downloaded 2026-12-06 through the PX-Web API: `https://openstat.psa.gov.ph/PXWeb/api/v1/en/DB/2E/CS/<table>`
  (POST query, `"response": {"format": "csv"}`). Geolocation code 28 = Batangas.
- Units: production in metric tons, area harvested in hectares. Yield (t/ha) = production ÷ area harvested,
  computed in the scripts.
- Season mapping (PSA reports by harvest period): Semester 1 (January–June harvests) = dry-season crop,
  Semester 2 (July–December harvests) = wet-season crop. In iClimate labels, `WS Y` = Semester 2 of year Y and
  `DS Y-(Y+1)` = Semester 1 of year Y+1.
- Level: province (all of Batangas), not Lian. Rainfed values are missing for 8 semesters.

## Open-Meteo historical weather (ERA5 reanalysis)

| File | Request |
|---|---|
| `open-meteo/era5_daily_ambulong_1987_2026.json` | `https://archive-api.open-meteo.com/v1/archive?latitude=14.0886&longitude=121.0553&start_date=1987-01-01&end_date=2026-06-30&daily=temperature_2m_max,temperature_2m_min,precipitation_sum,relative_humidity_2m_mean&timezone=Asia/Manila` |

- Publisher: Open-Meteo (https://open-meteo.com), ERA5 / ERA5-Land reanalysis by ECMWF / Copernicus Climate Change Service.
- Downloaded 2026-12-06. Point: the PAGASA Ambulong station coordinates the app already uses for the same archive
  (`config('services.open_meteo.archive_latitude/longitude')`); the grid cell returned is 14.0949 N, 121.0517 E.
- 14,426 days, no missing values. The scripts sum precipitation and average temperature and humidity per month.
- Reanalysis is modelled weather, not a station record: it is used here because the Ambulong station file
  (`database/data/Ambulong Monthly Data.csv`) starts in 2015.

## Already in the repository (MAO records)

- `database/seeders/data/mao-planting-summary-2020-2025.csv`: Lian municipal planting summary by month (MAO).
- `database/migrations/2026_10_31_000001_create_historical_rice_productions_table.php`: Lian barangay yields,
  WS 2024 – DS 2025-26, from `RICE-PRODUCTION (LIAN).xlsx` (MAO).
- `database/data/Ambulong Monthly Data.csv`: PAGASA Ambulong station, monthly, 2015–2025.

## App copy (baseline estimate, 2026-12-06)

`storage/datasets/external/psa-batangas-palay-ecosystem-seasons.csv` is built from the two PSA files above by
`research/build_psa_ecosystem_seasons_2026_12_06.py` (yield = production / area harvested per ecosystem and season,
same semester-to-season mapping). The app reads it for the baseline estimate's farm-type adjustment
(`App\Services\Prediction\PsaFarmTypeRatio`).

