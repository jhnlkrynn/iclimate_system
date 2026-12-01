# Rice-Yield Model Verification Report

- **Generated at:** 2026-12-02T00:16:09+08:00
- **Result:** **PENDING**
- **Model artifact:** `/Users/johnlukereynon/iclimate_system/storage/models/rice_yield_model_final.pkl`
- **Model SHA-256:** `f3a54e12ecf85e66340475e2c49ce5c15d9c58efd82213435015a275734b777c`
- **Evaluation protocol:** `research/evaluation_protocol.json`
- **Observations source:** `research/independent_yield_observations.csv` (0 valid, 0 skipped)
- **Environment flags mutated:** None (`ICLIMATE_YIELD_GATE` and `ICLIMATE_YIELD_ACCURACY_VERIFIED` remain unchanged).

## Summary & Metrics

> **Status: PENDING** — No independent MAO observations found in the CSV yet; populate observations before verifying accuracy.

### Protocol Pass Thresholds

| Criterion | Threshold |
|---|---|
| Minimum observations | 10 |
| Max MAE | 0.5 t/ha |
| Max RMSE | 0.65 t/ha |
| Min R² | 0 |

## Scope & Farm-Level Extrapolation Caveat

- The deployed model (`rice_yield_model_final.pkl`) was trained on **municipal-level data (12–258 ha)**.
- Individual farm-level (small-area) estimates fall outside this training area envelope and are therefore **extrapolations**.
- **Recommendation:** Even after municipal/seasonal accuracy verification passes and `ICLIMATE_YIELD_ACCURACY_VERIFIED` is reviewed by the project owner, keep a softer advisory note on farm-level estimates indicating that small-area farm outputs extrapolate from municipal-scale training data.
