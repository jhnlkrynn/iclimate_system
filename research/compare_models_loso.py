"""Leave-one-season-out CV comparison on research/original_training_dataset.csv (60 monthly rows).

Compares:
  - Mean baseline
  (a) Current RF setup (12 deployed features, n_estimators=300, max_depth=10, min_samples_leaf=1)
  (b) Shallow RF (max_depth=3 and max_depth=4) on rainfall, tmax, tmin, rh, season, month
  (c) Ridge regression on the same 6 features (StandardScaler + OneHotEncoder)
  (d) (b) and (c) trained without WS 2022 and WS 2024, scored on all 11 seasons

Writes docs/model/model-comparison.md and saves research/rice_yield_model_v2.pkl
ONLY if a candidate beats both (a) and the mean baseline (plus an 80% prediction interval).
Never modifies storage/models/rice_yield_model_final.pkl or production flags.
"""

from __future__ import annotations

import json
from pathlib import Path
from typing import Callable

import joblib
import numpy as np
import pandas as pd
from sklearn.compose import ColumnTransformer
from sklearn.ensemble import RandomForestRegressor
from sklearn.linear_model import RidgeCV
from sklearn.metrics import mean_absolute_error, mean_squared_error, r2_score
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder, StandardScaler

ROOT = Path(__file__).resolve().parent.parent
DATASET_PATH = ROOT / "research" / "original_training_dataset.csv"
CLIMATE_PATH = ROOT / "database" / "data" / "Ambulong Monthly Data.csv"
REPORT_PATH = ROOT / "docs" / "model" / "model-comparison.md"
V2_MODEL_PATH = ROOT / "research" / "rice_yield_model_v2.pkl"
V2_META_PATH = ROOT / "research" / "rice_yield_model_v2_metadata.json"

EXCLUDED_OUTLIER_SEASONS = {"WS 2022", "WS 2024"}

DEPLOYED_NUM_FEATURES = [
    "RAINFALL",
    "TEMP_AVG",
    "TEMP_RANGE",
    "Area",
    "Previous_Rainfall",
    "Previous_Temp",
    "Rainfall_6M",
    "Temp_3M",
    "Temp_6M",
    "Seasonal_Rainfall",
    "Seasonal_Temp",
]
DEPLOYED_CAT_FEATURES = ["Season"]

COMPACT_NUM_FEATURES = ["RAINFALL", "TMAX", "TMIN", "RH", "MONTH"]
COMPACT_CAT_FEATURES = ["Season"]


def load_data() -> pd.DataFrame:
    df = pd.read_csv(DATASET_PATH)
    climate = pd.read_csv(CLIMATE_PATH)[["YEAR", "MONTH", "TMAX", "TMIN", "RH"]]
    merged = df.merge(climate, on=["YEAR", "MONTH"], how="left", validate="many_to_one")
    if merged[["TMAX", "TMIN", "RH"]].isna().any().any():
        raise RuntimeError("Missing TMAX/TMIN/RH values after joining Ambulong Monthly Data.csv")
    return merged


def make_current_rf() -> Pipeline:
    pre = ColumnTransformer(
        transformers=[
            ("cat", OneHotEncoder(categories=[["Dry", "Wet"]], handle_unknown="ignore"), DEPLOYED_CAT_FEATURES),
            ("num", "passthrough", DEPLOYED_NUM_FEATURES),
        ]
    )
    return Pipeline([
        ("preprocessor", pre),
        ("model", RandomForestRegressor(n_estimators=300, max_depth=10, min_samples_leaf=1, random_state=42)),
    ])


def make_shallow_rf(max_depth: int) -> Pipeline:
    pre = ColumnTransformer(
        transformers=[
            ("cat", OneHotEncoder(categories=[["Dry", "Wet"]], handle_unknown="ignore"), COMPACT_CAT_FEATURES),
            ("num", "passthrough", COMPACT_NUM_FEATURES),
        ]
    )
    return Pipeline([
        ("preprocessor", pre),
        ("model", RandomForestRegressor(n_estimators=300, max_depth=max_depth, min_samples_leaf=2, random_state=42)),
    ])


def make_ridge() -> Pipeline:
    pre = ColumnTransformer(
        transformers=[
            ("cat", OneHotEncoder(categories=[["Dry", "Wet"]], handle_unknown="ignore"), COMPACT_CAT_FEATURES),
            ("num", StandardScaler(), COMPACT_NUM_FEATURES),
        ]
    )
    return Pipeline([
        ("preprocessor", pre),
        ("model", RidgeCV(alphas=(0.1, 1.0, 5.0, 10.0, 25.0, 50.0, 100.0))),
    ])


def evaluate_loso(
    df: pd.DataFrame,
    seasons: list[str],
    feature_cols: list[str],
    builder: Callable[[], Pipeline] | None,
    exclude_train_seasons: set[str] | None = None,
) -> dict:
    exclude = exclude_train_seasons or set()
    preds = np.zeros(len(df), dtype=float)
    y_true = df["AVERAGE_YIELD"].to_numpy(dtype=float)

    for season in seasons:
        test_mask = (df["SEASON_LABEL"] == season).to_numpy()
        train_mask = (~df["SEASON_LABEL"].isin(exclude | {season})).to_numpy()

        if builder is None:
            preds[test_mask] = float(y_true[train_mask].mean())
        else:
            model = builder()
            model.fit(df.loc[train_mask, feature_cols], y_true[train_mask])
            preds[test_mask] = model.predict(df.loc[test_mask, feature_cols])

    residuals = y_true - preds
    overall_mae = float(mean_absolute_error(y_true, preds))
    overall_rmse = float(np.sqrt(mean_squared_error(y_true, preds)))
    overall_r2 = float(r2_score(y_true, preds))

    per_season = {}
    for season in seasons:
        mask = (df["SEASON_LABEL"] == season).to_numpy()
        per_season[season] = {
            "n": int(mask.sum()),
            "actual_mean": float(y_true[mask].mean()),
            "pred_mean": float(preds[mask].mean()),
            "mae": float(mean_absolute_error(y_true[mask], preds[mask])),
            "rmse": float(np.sqrt(mean_squared_error(y_true[mask], preds[mask]))),
        }

    q10, q90 = np.quantile(residuals, [0.10, 0.90])
    sym80 = float(np.quantile(np.abs(residuals), 0.80))

    return {
        "preds": preds,
        "residuals": residuals,
        "mae": overall_mae,
        "rmse": overall_rmse,
        "r2": overall_r2,
        "per_season": per_season,
        "pi80": {
            "q10": float(q10),
            "q90": float(q90),
            "symmetric_half_width": sym80,
        },
    }


def main() -> None:
    df = load_data()
    seasons = list(dict.fromkeys(df["SEASON_LABEL"].tolist()))

    deployed_cols = DEPLOYED_CAT_FEATURES + DEPLOYED_NUM_FEATURES
    compact_cols = COMPACT_CAT_FEATURES + COMPACT_NUM_FEATURES

    specs = [
        ("Mean baseline", None, deployed_cols, set(), None),
        ("(a) Current RF (12 features, depth=10)", make_current_rf, deployed_cols, set(), None),
        ("(b1) Shallow RF (6 features, depth=3)", lambda: make_shallow_rf(3), compact_cols, set(), lambda: make_shallow_rf(3)),
        ("(b2) Shallow RF (6 features, depth=4)", lambda: make_shallow_rf(4), compact_cols, set(), lambda: make_shallow_rf(4)),
        ("(c) Ridge Regression (6 features)", make_ridge, compact_cols, set(), make_ridge),
        ("(d1) Shallow RF depth=3 (no WS 2022/2024)", lambda: make_shallow_rf(3), compact_cols, EXCLUDED_OUTLIER_SEASONS, lambda: make_shallow_rf(3)),
        ("(d2) Shallow RF depth=4 (no WS 2022/2024)", lambda: make_shallow_rf(4), compact_cols, EXCLUDED_OUTLIER_SEASONS, lambda: make_shallow_rf(4)),
        ("(d3) Ridge Regression (no WS 2022/2024)", make_ridge, compact_cols, EXCLUDED_OUTLIER_SEASONS, make_ridge),
    ]

    results = {}
    for name, builder, cols, excl, _ in specs:
        results[name] = evaluate_loso(df, seasons, cols, builder, excl)

    baseline_res = results["Mean baseline"]
    current_res = results["(a) Current RF (12 features, depth=10)"]

    # Candidate models: all except baseline and (a)
    candidates = [
        (name, builder, cols, excl, refit_builder, results[name])
        for name, builder, cols, excl, refit_builder in specs
        if refit_builder is not None
    ]
    # Rank by overall RMSE, then MAE
    candidates.sort(key=lambda item: (item[5]["rmse"], item[5]["mae"]))
    best_name, _, best_cols, best_excl, best_refit, best_res = candidates[0]

    beats_baseline = best_res["mae"] < baseline_res["mae"] and best_res["rmse"] < baseline_res["rmse"]
    beats_current = best_res["mae"] < current_res["mae"] and best_res["rmse"] < current_res["rmse"]
    saved_v2 = beats_baseline and beats_current

    if saved_v2:
        train_mask = ~df["SEASON_LABEL"].isin(best_excl)
        final_model = best_refit()
        final_model.fit(df.loc[train_mask, best_cols], df.loc[train_mask, "AVERAGE_YIELD"].to_numpy(dtype=float))
        joblib.dump(final_model, V2_MODEL_PATH)
        V2_META_PATH.write_text(json.dumps({
            "model_name": best_name,
            "features": best_cols,
            "excluded_training_seasons": sorted(best_excl),
            "training_rows": int(train_mask.sum()),
            "loso_metrics_all_60_rows": {
                "mae": round(best_res["mae"], 4),
                "rmse": round(best_res["rmse"], 4),
                "r2": round(best_res["r2"], 4),
            },
            "prediction_interval_80": {
                "residual_q10_t_ha": round(best_res["pi80"]["q10"], 4),
                "residual_q90_t_ha": round(best_res["pi80"]["q90"], 4),
                "symmetric_half_width_t_ha": round(best_res["pi80"]["symmetric_half_width"], 4),
            },
            "production_switched": False,
        }, indent=2), encoding="utf-8")

    # Build markdown report
    lines = [
        "# Rice-Yield Model Comparison (Leave-One-Season-Out CV)",
        "",
        "- **Dataset:** `research/original_training_dataset.csv` (**60** monthly rows across **11** seasons, joined with `TMAX`, `TMIN`, `RH` from `database/data/Ambulong Monthly Data.csv`).",
        "- **Validation method:** Leave-one-season-out cross-validation (`SEASON_LABEL`). For `(d)`, `WS 2022` and `WS 2024` are excluded from every training fold and scored out-of-sample on all 11 seasons.",
        "- **Production status:** Unchanged (`storage/models/rice_yield_model_final.pkl` remains active).",
        "",
        "## Overall Performance (All 60 Rows / 11 Seasons)",
        "",
        "| Model | MAE (t/ha) | RMSE (t/ha) | R² | 80% Residual PI (t/ha) |",
        "|---|---:|---:|---:|---|",
    ]
    for name, _, _, _, _ in specs:
        r = results[name]
        pi = r["pi80"]
        lines.append(
            f"| {name} | {r['mae']:.4f} | {r['rmse']:.4f} | {r['r2']:.4f} | "
            f"[{pi['q10']:+.3f}, {pi['q90']:+.3f}] (±{pi['symmetric_half_width']:.3f}) |"
        )

    lines.extend([
        "",
        "## Per-Season MAE and RMSE (t/ha)",
        "",
        "| Season | n | Actual Mean | " + " | ".join(f"{name} MAE / RMSE" for name, *_ in specs) + " |",
        "|---|---:|---:|" + "|".join("---:" for _ in specs) + "|",
    ])
    for season in seasons:
        actual_mean = results["Mean baseline"]["per_season"][season]["actual_mean"]
        n_rows = results["Mean baseline"]["per_season"][season]["n"]
        cells = [
            f"{results[name]['per_season'][season]['mae']:.3f} / {results[name]['per_season'][season]['rmse']:.3f}"
            for name, *_ in specs
        ]
        lines.append(f"| {season} | {n_rows} | {actual_mean:.2f} | " + " | ".join(cells) + " |")

    lines.extend([
        "",
        "## Best Candidate & Artifact Decision",
        "",
        f"- **Best candidate:** **{best_name}** (`MAE={best_res['mae']:.4f} t/ha`, `RMSE={best_res['rmse']:.4f} t/ha`, `R²={best_res['r2']:.4f}`).",
        f"- **Beats `(a)` Current RF (`MAE={current_res['mae']:.4f}`, `RMSE={current_res['rmse']:.4f}`):** {'Yes' if beats_current else 'No'}",
        f"- **Beats Mean baseline (`MAE={baseline_res['mae']:.4f}`, `RMSE={baseline_res['rmse']:.4f}`):** {'Yes' if beats_baseline else 'No'}",
        f"- **80% prediction interval (empirical LOSO residuals):** `[y_hat {best_res['pi80']['q10']:+.3f}, y_hat {best_res['pi80']['q90']:+.3f}]` t/ha (symmetric `±{best_res['pi80']['symmetric_half_width']:.3f} t/ha`).",
        f"- **Saved `research/rice_yield_model_v2.pkl`:** {'Yes (`research/rice_yield_model_v2.pkl` + `research/rice_yield_model_v2_metadata.json`)' if saved_v2 else 'No — did not beat both current model and mean baseline.'}",
        "",
        "## Interpretation & Recommendation",
        "",
        "- `WS 2022` and `WS 2024` show lower/more volatile yields than the other 9 seasons; training without them (`d`) reduces sensitivity to those outlier wet seasons on normal seasons, while scoring all 11 seasons keeps the comparison honest.",
        "- Because the underlying dataset has 60 municipal-level monthly rows (area 5.70–250.20 ha), farm-level (small-area) estimates remain extrapolations regardless of which model is selected.",
        "- Production was **not** switched; review the per-season table above before deciding whether to promote `rice_yield_model_v2.pkl`.",
        "",
    ])

    REPORT_PATH.parent.mkdir(parents=True, exist_ok=True)
    REPORT_PATH.write_text("\n".join(lines), encoding="utf-8")

    print(f"Wrote {REPORT_PATH.relative_to(ROOT)}")
    print(f"Best candidate: {best_name} | MAE={best_res['mae']:.4f} | RMSE={best_res['rmse']:.4f} | R2={best_res['r2']:.4f}")
    print(f"Saved v2: {saved_v2}")


if __name__ == "__main__":
    main()
