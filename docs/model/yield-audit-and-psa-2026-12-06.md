# Rice-yield model: data audit and PSA experiment (TC-ACC-001), 2026-12-06

Owner request: audit the data and the evaluation, add PSA OpenSTAT data, retrain, and deploy only a model that passes
**R² > 0 and a lower MAE than the 5-season average on held-out seasons (leave-one-season-out)**. The bar was not
changed. Nothing was deployed: the gate, the model files and the accuracy flags are unchanged.

## 1. Audit findings

| Check | Finding |
|---|---|
| Units | All yields are t/ha. Lian municipal: production ÷ area = recorded yield in all 60 rows (largest gap 0.005). Lian barangays: production ÷ area = yield in all 38 rows. PSA: yield computed as tons ÷ hectares. |
| Duplicates | None: no repeated months, no repeated (barangay, season), no repeated (area, yield) pairs. |
| Training file vs MAO summary | `research/original_training_dataset.csv` matches `mao-planting-summary-2020-2025.csv` row for row (yield, area, season) and its rainfall matches the Ambulong file. |
| Broken columns | `Rainfall_6M`, `Temp_6M`, `Seasonal_Rainfall`, `Seasonal_Temp` in `original_training_dataset.csv` have impossible negative values (e.g. −849.4 mm). Only the old `rice_yield_model_final.pkl` uses them; the deployed v2 model and every model tried here do not. |
| **Two MAO sources disagree** | **WS 2024:** municipal summary 724.6 ha, 1,376.8 t = **1.90 t/ha**; barangay workbook 678.9 ha, 2,351.6 t = **3.46 t/ha** (almost the same area, 975 t more). **DS 2024-25:** same 676.5 ha, 2,604.4 t (3.85) vs 2,867.1 t (4.24). WS 2025 agrees (3.80 vs 3.71). PSA Batangas also shows a dip in WS 2024 (irrigated 2.85 t/ha), consistent with the typhoon damage of October 2024, but the MAO should confirm which Lian figure is right. Not changed in the data. |
| Levels | Each model was trained and scored at one level at a time (municipal monthly rows, barangay seasons, PSA province semesters). The gate's verification protocol scores a municipal model on barangay rows, which mixes levels. |
| LOSO split | No leakage found: the held-out season never enters training, barangay averages and offsets come from other seasons only, the "previous yield" input is taken from earlier seasons only. One bug fixed: the season-sorting helper read only years 20xx (no effect on the 16 Lian models, whose numbers are identical after the fix; it mattered only for PSA years 1987–1999). |
| Seasons and farm type | Lian municipal: 11 seasons (6 wet, 5 dry), 60 monthly rows. Lian barangays: 4 seasons, 38 rows, 10 barangays (Matabungkay has 2). **No Lian record has a farm type** (irrigated / rainfed), so no Lian farm-type model can be tested. PSA Batangas: 78 seasons with irrigated and all-palay yields, 70 with rainfed. |

## 2. Models tried

- **16 models on Lian data** (9 municipal, 7 barangay): `docs/model/model-search-2026-12-06.md`. None passes.
- **9 models on PSA Batangas** × 3 series, then **16 transfers to Lian** (PSA model + Lian level offset from the other
  seasons): `docs/model/model-search-psa-2026-12-06.md`. At the Batangas level several models pass. On Lian, one
  passes at both levels:

| Model | Data | Lian municipal (60 rows, 11 seasons) MAE / RMSE / R² | Lian barangays (38 rows, 4 seasons) MAE / RMSE / R² |
|---|---|---|---|
| 5-season average (baseline) | Lian | 0.4766 / 0.7083 / −0.1526 | 0.6613 / 0.7503 / −0.3686 |
| 5-season average, same type (baseline) | Lian | 0.4453 / 0.6432 / 0.0496 | 0.5186 / 0.6992 / −0.1888 |
| **P7** shallow random forest: season type + year + growing-season weather, trained on PSA all-palay | PSA 78 seasons + ERA5 | **0.3999 / 0.6196 / 0.1180** | **0.4808 / 0.6267 / 0.0451** |

## 3. Checks on P7 before any deployment

| Check | Result |
|---|---|
| Random seed (20 seeds, `research/yield_p7_robustness_2026_12_06.py`) | Passes at both Lian levels with all 20 seeds; municipal R² 0.117 to 0.141, barangay R² 0.020 to 0.066. |
| Without knowing the season's weather (climatology, `research/yield_p7_climatology_2026_12_06.py`) | Still passes, more narrowly: municipal MAE 0.4228, R² 0.057; barangay MAE 0.4854, R² 0.012. Most of its skill comes from the Batangas trend and Lian's own level, not the season weather. |
| **Gate protocol** (`research/evaluation_protocol.json`: the 19 independent observations of WS 2025 and DS 2025-26; MAE ≤ 0.5, RMSE ≤ 0.65, R² ≥ 0) | **Fails R²:** MAE 0.3913, RMSE 0.5437, **R² −0.2867** (−0.3116 without season weather). It predicts WS 2025 at 3.32 t/ha against an actual 3.71. |
| Farm type | Not supported: the PSA irrigated-only model fails on Lian, and Lian has no farm-typed records, so P7 gives the same estimate for irrigated and rainfed farms. |
| Selection | P7 is 1 of 16 Lian transfers tried; its barangay margin (R² 0.045) is thin. |

**Decision: not deployed.** P7 meets the owner's leave-one-season-out bar but fails the gate's own verification
protocol on the seasons the protocol sets aside for it. Opening the gate would bypass that check. This is for the owner
(and adviser) to decide.

## 4. Option for the adviser: a labelled "baseline estimate" (not built)

Instead of a predicted number, show the **historical average yield** for the farm's season type (and farm type where
data exists), with a range, labelled plainly as an average of past seasons, not a prediction.

- **What it shows:** e.g. with Lian's last 5 dry seasons on record (DS 2020-21 to DS 2024-25: 4.15, 4.20, 4.35, 4.12, 3.85 t/ha), "Usual dry-season yield in Lian: 4.1 t/ha (range 3.85 to 4.35, from the last 5 dry seasons).
  This is an average of past harvests, not a forecast for this season."
- **Data:** Lian MAO municipal seasons (by season type); barangay seasons where a barangay has records; for farm type,
  PSA Batangas irrigated vs rainfed averages (province level, labelled as such) until Lian records carry a farm type.
- **Range:** the lowest-to-highest (or 10th–90th percentile) of the seasons averaged.
- **How it would be tested (held-out seasons, same LOSO):** MAE of the average against the actual held-out season, and
  how often the actual falls inside the range (coverage), reported per season type. It does not need R² > 0 because it
  claims to be an average, not a prediction; that is the point to agree with the adviser.
- **Gate:** it would be shown as an average with its own label, separate from the model estimate, which stays withheld
  until a model passes.
- The app already shows a similar line on the season comparison ("Usual 4.5 t/ha, avg last 2 wet seasons").

## 5. Baseline estimate: implemented (adviser-approved, 2026-12-06)

The adviser approved section 4 as the fallback while no yield model passes the gate. P7 and every other model that
fails the gate's own check on Lian data stay undeployed, and the gate is not weakened: under the default `withhold` a
model estimate now needs `accuracy_verified` **and** a held-out Lian result that beats the baseline.

| Rule | Implementation |
|---|---|
| t/ha | Average actual yield of the last 5 seasons of the same type (Wet/Dry) before the season asked for, for the barangay; all of Lian when the barangay has fewer than 3 such seasons (today every barangay has at most 2, so all of Lian is used). `App\Services\Prediction\YieldBaselineEstimate` |
| Season yields | All of Lian: MAO municipal planting summary 2020-2025 (production / area per season), then the MAO barangay workbook's season totals (DS 2025-26), then validated MAO Rice Production records. Barangay: the workbook, then validated records. WS 2024 uses the summary's 1.90 t/ha (the workbook says 3.46; the MAO should confirm which is right). |
| Range | Lowest to highest of the seasons averaged |
| Tons | t/ha x farm area (the typed-in area when the farm has no recorded size) |
| Farm type | x Batangas (PSA OpenSTAT) farm-type yield / all-palay yield over the same seasons (`PsaFarmTypeRatio`, `storage/datasets/external/psa-batangas-palay-ecosystem-seasons.csv`). Wet 2026: irrigated x1.12, rainfed x0.80. Province figures, not measured in Lian. |
| Label | "Based on the average of past [N] [season] seasons, not a model prediction." (English and Filipino) |
| Provenance | Method, seasons used (with each yield), data dates and sources, range, farm-type factor with the PSA irrigated and rainfed figures, held-out MAE / RMSE |
| Where | Farmer yield request, season comparison, MAO municipal and barangay forecasts (all through the queued job, queued > running > done), heat map Expected yield layer, Climora |
| Switch | `YieldModelGate::usesBaseline()`: a model is used again automatically once `accuracy_verified` is true and its metadata carries a `lian_held_out` block with R² > 0 and an MAE below the baseline's own held-out MAE on all of Lian |

Held-out check of the baseline (each past season worked out only from the seasons before it; no farm-type factor,
because no Lian record has a farm type to check it against):

| Level | Seasons / rows | MAE | RMSE |
|---|---|---|---|
| All of Lian | 10 seasons (WS 2021 - DS 2025-26) | 0.3813 | 0.6433 |
| Barangay records | 38 rows (WS 2024 - DS 2025-26) | 0.5175 | 0.7021 |

Current figures: Wet 2026 3.38 t/ha (range 1.90-3.95; irrigated 3.78, rainfed 2.69); Dry 2026-27 4.15 t/ha
(range 3.85-4.35; irrigated 4.35, rainfed 3.33). Tests: `tests/Feature/YieldBaselineEstimateTest.php`,
`tests/Feature/YieldBaselineFallbackTest.php`.

## Files

Scripts: `research/build_psa_ecosystem_seasons_2026_12_06.py` (the app's PSA table), `research/yield_data_audit_2026_12_06.py`, `research/yield_model_search_2026_12_06.py`,
`research/yield_model_search_psa_2026_12_06.py`, `research/yield_p7_robustness_2026_12_06.py`,
`research/yield_p7_climatology_2026_12_06.py`. Data and sources: `research/data/` (`SOURCES.md`).
