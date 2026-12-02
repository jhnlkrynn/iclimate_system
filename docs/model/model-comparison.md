# Rice-Yield Model Comparison (Leave-One-Season-Out CV)

- **Dataset:** `research/original_training_dataset.csv` (**60** monthly rows across **11** seasons, joined with `TMAX`, `TMIN`, `RH` from `database/data/Ambulong Monthly Data.csv`).
- **Validation method:** Leave-one-season-out cross-validation (`SEASON_LABEL`). For `(d)`, `WS 2022` and `WS 2024` are excluded from every training fold and scored out-of-sample on all 11 seasons.
- **Production status:** Unchanged (`storage/models/rice_yield_model_final.pkl` remains active).

## Overall Performance (All 60 Rows / 11 Seasons)

| Model | MAE (t/ha) | RMSE (t/ha) | R² | 80% Residual PI (t/ha) |
|---|---:|---:|---:|---|
| Mean baseline | 0.4956 | 0.7105 | -0.1597 | [-0.625, +0.662] (±0.662) |
| (a) Current RF (12 features, depth=10) | 0.5036 | 0.7224 | -0.1989 | [-0.832, +0.553] (±0.780) |
| (b1) Shallow RF (6 features, depth=3) | 0.5503 | 0.7556 | -0.3113 | [-0.790, +0.815] (±0.818) |
| (b2) Shallow RF (6 features, depth=4) | 0.5555 | 0.7653 | -0.3454 | [-0.794, +0.851] (±0.856) |
| (c) Ridge Regression (6 features) | 0.5144 | 0.7059 | -0.1447 | [-0.610, +0.663] (±0.651) |
| (d1) Shallow RF depth=3 (no WS 2022/2024) | 0.4401 | 0.6899 | -0.0935 | [-0.878, +0.398] (±0.638) |
| (d2) Shallow RF depth=4 (no WS 2022/2024) | 0.4362 | 0.6901 | -0.0939 | [-0.889, +0.389] (±0.607) |
| (d3) Ridge Regression (no WS 2022/2024) | 0.4477 | 0.6842 | -0.0752 | [-0.965, +0.459] (±0.593) |

## Per-Season MAE and RMSE (t/ha)

| Season | n | Actual Mean | Mean baseline MAE / RMSE | (a) Current RF (12 features, depth=10) MAE / RMSE | (b1) Shallow RF (6 features, depth=3) MAE / RMSE | (b2) Shallow RF (6 features, depth=4) MAE / RMSE | (c) Ridge Regression (6 features) MAE / RMSE | (d1) Shallow RF depth=3 (no WS 2022/2024) MAE / RMSE | (d2) Shallow RF depth=4 (no WS 2022/2024) MAE / RMSE | (d3) Ridge Regression (no WS 2022/2024) MAE / RMSE |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| WS 2020 | 5 | 3.85 | 0.429 / 0.497 | 0.924 / 1.091 | 0.612 / 0.685 | 0.615 / 0.689 | 0.580 / 0.659 | 0.394 / 0.484 | 0.388 / 0.479 | 0.430 / 0.529 |
| DS 2020-21 | 6 | 4.12 | 0.434 / 0.452 | 0.338 / 0.437 | 0.285 / 0.358 | 0.274 / 0.349 | 0.303 / 0.368 | 0.245 / 0.336 | 0.255 / 0.340 | 0.274 / 0.333 |
| WS 2021 | 5 | 3.89 | 0.088 / 0.111 | 0.133 / 0.144 | 0.354 / 0.502 | 0.377 / 0.508 | 0.336 / 0.357 | 0.130 / 0.168 | 0.130 / 0.170 | 0.117 / 0.139 |
| DS 2021-22 | 6 | 4.18 | 0.415 / 0.508 | 0.355 / 0.400 | 0.347 / 0.405 | 0.343 / 0.406 | 0.349 / 0.433 | 0.318 / 0.365 | 0.306 / 0.357 | 0.304 / 0.346 |
| WS 2022 | 5 | 3.39 | 0.471 / 0.488 | 0.628 / 0.652 | 0.522 / 0.549 | 0.529 / 0.562 | 0.363 / 0.383 | 0.536 / 0.577 | 0.523 / 0.569 | 0.609 / 0.623 |
| DS 2022-23 | 6 | 4.36 | 0.602 / 0.646 | 0.357 / 0.448 | 0.362 / 0.464 | 0.347 / 0.451 | 0.402 / 0.498 | 0.307 / 0.382 | 0.289 / 0.367 | 0.352 / 0.425 |
| WS 2023 | 5 | 3.99 | 0.187 / 0.222 | 0.283 / 0.293 | 0.651 / 0.717 | 0.692 / 0.758 | 0.599 / 0.621 | 0.160 / 0.169 | 0.173 / 0.185 | 0.087 / 0.116 |
| DS 2023-24 | 6 | 4.11 | 0.322 / 0.393 | 0.221 / 0.280 | 0.197 / 0.235 | 0.188 / 0.223 | 0.244 / 0.288 | 0.202 / 0.236 | 0.200 / 0.233 | 0.215 / 0.251 |
| WS 2024 | 5 | 2.01 | 1.970 / 1.984 | 1.821 / 1.850 | 1.920 / 1.934 | 1.946 / 1.961 | 1.886 / 1.898 | 1.996 / 2.010 | 2.000 / 2.016 | 1.970 / 1.983 |
| DS 2024-25 | 6 | 3.93 | 0.416 / 0.491 | 0.420 / 0.504 | 0.462 / 0.580 | 0.449 / 0.587 | 0.381 / 0.452 | 0.491 / 0.618 | 0.479 / 0.623 | 0.462 / 0.540 |
| WS 2025 | 5 | 3.86 | 0.175 / 0.208 | 0.225 / 0.241 | 0.561 / 0.702 | 0.587 / 0.707 | 0.394 / 0.503 | 0.190 / 0.225 | 0.186 / 0.219 | 0.232 / 0.257 |

## Best Candidate & Artifact Decision

- **Best candidate:** **(d3) Ridge Regression (no WS 2022/2024)** (`MAE=0.4477 t/ha`, `RMSE=0.6842 t/ha`, `R²=-0.0752`).
- **Beats `(a)` Current RF (`MAE=0.5036`, `RMSE=0.7224`):** Yes
- **Beats Mean baseline (`MAE=0.4956`, `RMSE=0.7105`):** Yes
- **80% prediction interval (empirical LOSO residuals):** `[y_hat -0.965, y_hat +0.459]` t/ha (symmetric `±0.593 t/ha`).
- **Saved `research/rice_yield_model_v2.pkl`:** Yes (`research/rice_yield_model_v2.pkl` + `research/rice_yield_model_v2_metadata.json`)

## Interpretation & Recommendation

- `WS 2022` and `WS 2024` show lower/more volatile yields than the other 9 seasons; training without them (`d`) reduces sensitivity to those outlier wet seasons on normal seasons, while scoring all 11 seasons keeps the comparison honest.
- Because the underlying dataset has 60 municipal-level monthly rows (area 5.70–250.20 ha), farm-level (small-area) estimates remain extrapolations regardless of which model is selected.
- Production was **not** switched; review the per-season table above before deciding whether to promote `rice_yield_model_v2.pkl`.
