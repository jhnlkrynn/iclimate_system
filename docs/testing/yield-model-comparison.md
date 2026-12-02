# Yield model comparison: old model vs RF v2

Read-only check, 2026-12-02. No model, setting, or prediction was changed.

## Short answer

- RF v2 **as deployed** scores better than the old model **as it was trained** (MAE 0.436 vs 0.484), but R² is about the same: −0.094 vs −0.081. The two did not learn from the same seasons.
- When **both** models skip the same two bad seasons (WS 2022 and WS 2024), **the old model scores better** than RF v2 (MAE 0.421 vs 0.436, R² +0.064 vs −0.094).
- When **both** models learn from every season, the old model also scores better (MAE 0.484 vs 0.554).
- So the improvement in the original report comes from leaving out the two seasons, not from the new model design.
- All of these scores are weak. R² near 0 means "about as good as always answering the average yield"; below 0 means worse than that. Please do not call either model accurate.

## How it was tested

- Data: `research/original_training_dataset.csv`, 60 monthly rows for Lian, 11 seasons (WS 2020 to WS 2025). Average yield 3.82 t/ha, lowest 1.76, highest 4.70.
- Method: leave one season out. Train on the other seasons, predict the hidden season, repeat for all 11. The same method and code (`research/compare_models_loso.py`, functions only) were used for every line.
- Testing: all 60 rows are scored once, always by a model that did not see that season.
- Old model: 12 inputs and the settings inside the saved `rice_yield_model_final.pkl` (depth 10, `max_features=sqrt`, `min_samples_split=10`). RF v2: 6 inputs, depth 4, at least 2 rows per leaf (as in `rice_yield_model_v2.pkl`).

## Results on all 60 rows

| Model | Seasons left out of training | Training rows per round | Rows tested | MAE (t/ha) | RMSE (t/ha) | R² |
|---|---|---:|---:|---:|---:|---:|
| Always the average (baseline) | none | 54–55 | 60 | 0.496 | 0.711 | −0.160 |
| Always the average (baseline) | WS 2022, WS 2024 | 44–50 | 60 | 0.463 | 0.701 | −0.129 |
| Old model | none | 54–55 | 60 | 0.484 | 0.686 | −0.081 |
| Old model | WS 2022, WS 2024 | 44–50 | 60 | **0.421** | **0.638** | **+0.064** |
| RF v2 | none | 54–55 | 60 | 0.554 | 0.765 | −0.345 |
| RF v2 (as deployed) | WS 2022, WS 2024 | 44–50 | 60 | 0.436 | 0.690 | −0.094 |

In every row, the season being tested is also left out. MAE and RMSE: lower is better. R²: higher is better.

The order stayed the same with five different random seeds (both models skipping the two seasons): old R² +0.08 to +0.09, RF v2 R² −0.09 to −0.08.

Numbers here can differ from `docs/model/model-comparison.md` in two ways. That report's "current RF" used settings different from the saved old model (it gets R² −0.199 there, −0.194 here; small library differences explain the rest). It also never tested the old model with the two seasons left out.

## Results on the other 9 seasons (50 rows)

This shows normal seasons, without the two hard ones.

| Model (both skip WS 2022 and WS 2024) | MAE | RMSE | R² |
|---|---:|---:|---:|
| Always the average | 0.287 | 0.357 | −0.060 |
| Old model | 0.268 | 0.350 | −0.021 |
| RF v2 | 0.271 | 0.364 | −0.103 |

On normal seasons, both models are almost the same as answering the average.

## Things to discuss

1. **WS 2024 is missed by both.** The real average was 2.01 t/ha. The old model is off by about 1.8 t/ha and RF v2 by about 2.0. Neither can warn of a season like that.
2. **Leaving out WS 2022 and WS 2024 makes the model expect good years.** Are those two seasons wrong records, or real bad seasons (for example, a typhoon)? If they are real, leaving them out hides risk from farmers. This is the most important question.
3. **The old model's data has bad values.** `Rainfall_6M`, `Temp_6M`, `Seasonal_Rainfall` and `Seasonal_Temp` contain impossible negative numbers (for example −176.96 for a temperature), from missing readings saved as −999. RF v2 does not use those columns. The old model's score above may therefore not repeat on clean data.
4. **RF v2 has an advantage that is not accuracy:** it needs only six inputs and no farm area, so it can give a result more often.
5. **The "80% range" comes from the same 60 rows it is checked on**, so it fits them by design (80% inside). It has not been tested on new harvests. It is also used around averages (barangay, MAO), where it is not a true 80% range.
6. **The data is town-level and small:** 60 monthly rows, 5.7–250 ha. A single farm's estimate is outside what the models were taught.
7. `docs/model/model-comparison.md` still says production was unchanged, but RF v2 is now the configured model.

## Suggested next step (a team decision; nothing was switched)

Find out whether WS 2022 and WS 2024 are real, clean the −999 values, then compare again and check against new observed harvests. Until then, keep the estimate labelled as unvalidated.
