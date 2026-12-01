"""Evaluate the deployed rice-yield model against independent MAO observations.

Read-only with respect to the model artifact and environment flags: this script
never retrains, modifies, or activates any model and never changes
ICLIMATE_YIELD_GATE or ICLIMATE_YIELD_ACCURACY_VERIFIED.
"""

from __future__ import annotations

import argparse
import csv
import hashlib
import json
import math
import re
import sys
import warnings
from pathlib import Path
from typing import Any

import joblib
import numpy as np

from rice_yield_service import install_sklearn_compatibility_shims, rice_features

REQUIRED_COLUMNS = ("season", "barangay", "farm_type", "area_ha", "actual_t_ha", "source")


def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def parse_season(raw_season: str) -> tuple[str, int | None]:
    text = (raw_season or "").strip()
    lower = text.lower()
    if lower.startswith("ws") or "wet" in lower:
        season_name = "Wet"
    elif lower.startswith("ds") or "dry" in lower:
        season_name = "Dry"
    else:
        season_name = "Wet"

    match = re.search(r"(20\d{2})", text)
    year = int(match.group(1)) if match else None
    return season_name, year


def load_climate_series(path: Path) -> dict[tuple[int, int], dict[str, float]]:
    series: dict[tuple[int, int], dict[str, float]] = {}
    if not path.is_file():
        return series

    with path.open(newline="", encoding="utf-8") as handle:
        for row in csv.DictReader(handle):
            try:
                year = int(row["YEAR"])
                month = int(row["MONTH"])
                tmax = float(row["TMAX"])
                tmin = float(row["TMIN"])
                rainfall = float(row["RAINFALL"])
            except (KeyError, TypeError, ValueError):
                continue
            series[(year, month)] = {
                "rainfall": rainfall,
                "temp_avg": (tmax + tmin) / 2.0,
                "temp_range": tmax - tmin,
            }
    return series


def prev_ym(year: int, month: int, back: int) -> tuple[int, int]:
    total = year * 12 + (month - 1) - back
    return divmod(total, 12)[0], divmod(total, 12)[1] + 1


def resolve_weather_features(
    row: dict[str, str],
    season_name: str,
    year: int | None,
    climate: dict[tuple[int, int], dict[str, float]],
) -> dict[str, Any]:
    # Target representative harvest month: Oct for Wet, Mar for Dry
    target_month = 10 if season_name == "Wet" else 3
    target_year = year or (max(y for y, _ in climate) if climate else 2025)
    if season_name == "Dry" and year is not None and "-" in (row.get("season") or ""):
        # e.g. DS 2025-26 harvests in 2026
        target_year = year + 1

    # Walk back until we have a target month present in climate series, or fall back to climatology
    anchor = (target_year, target_month)
    if anchor not in climate and climate:
        same_month = sorted((y, m) for y, m in climate if m == target_month)
        anchor = same_month[-1] if same_month else max(climate)

    cur = climate.get(anchor, {"rainfall": 150.0, "temp_avg": 27.8, "temp_range": 7.5})
    p1 = climate.get(prev_ym(anchor[0], anchor[1], 1), cur)
    r6 = [climate[prev_ym(anchor[0], anchor[1], k)]["rainfall"] for k in range(6) if prev_ym(anchor[0], anchor[1], k) in climate] or [cur["rainfall"]]
    t3 = [climate[prev_ym(anchor[0], anchor[1], k)]["temp_avg"] for k in range(3) if prev_ym(anchor[0], anchor[1], k) in climate] or [cur["temp_avg"]]
    t6 = [climate[prev_ym(anchor[0], anchor[1], k)]["temp_avg"] for k in range(6) if prev_ym(anchor[0], anchor[1], k) in climate] or [cur["temp_avg"]]
    sr = [climate[prev_ym(anchor[0], anchor[1], k)]["rainfall"] for k in range(5) if prev_ym(anchor[0], anchor[1], k) in climate] or [cur["rainfall"] * 5.0]
    st = [climate[prev_ym(anchor[0], anchor[1], k)]["temp_avg"] for k in range(5) if prev_ym(anchor[0], anchor[1], k) in climate] or [cur["temp_avg"]]

    def num(key: str, default: float) -> float:
        raw = row.get(key)
        if raw is not None and str(raw).strip() != "":
            return float(raw)
        return float(default)

    return {
        "rainfall": num("rainfall", cur["rainfall"]),
        "temp_avg": num("temp_avg", cur["temp_avg"]),
        "temp_range": num("temp_range", cur["temp_range"]),
        "area": float(row["area_ha"]),
        "previous_rainfall": num("previous_rainfall", p1["rainfall"]),
        "previous_temp": num("previous_temp", p1["temp_avg"]),
        "rainfall_6m": num("rainfall_6m", sum(r6) / len(r6)),
        "temp_3m": num("temp_3m", sum(t3) / len(t3)),
        "temp_6m": num("temp_6m", sum(t6) / len(t6)),
        "seasonal_rainfall": num("seasonal_rainfall", sum(sr)),
        "seasonal_temp": num("seasonal_temp", sum(st) / len(st)),
        "season": season_name,
    }


def evaluate(args: argparse.Namespace) -> dict[str, Any]:
    model_path = Path(args.model)
    obs_path = Path(args.observations)
    protocol_path = Path(args.protocol)
    climate_path = Path(args.climate)

    if not protocol_path.is_file():
        raise FileNotFoundError(f"Evaluation protocol not found: {protocol_path}")
    if not obs_path.is_file():
        raise FileNotFoundError(f"Observations CSV not found: {obs_path}")
    if not model_path.is_file():
        raise FileNotFoundError(f"Model artifact not found: {model_path}")

    protocol = json.loads(protocol_path.read_text(encoding="utf-8"))
    thresholds = protocol.get("evaluation", {}).get("pass_thresholds", {})
    excluded_sources = {s.strip().lower() for s in protocol.get("evaluation", {}).get("exclude_sources", [])}

    with obs_path.open(newline="", encoding="utf-8") as handle:
        reader = csv.DictReader(handle)
        fieldnames = reader.fieldnames or []
        missing_cols = [c for c in REQUIRED_COLUMNS if c not in fieldnames]
        if missing_cols:
            raise ValueError(f"Observations CSV is missing required columns: {', '.join(missing_cols)}")
        raw_rows = list(reader)

    valid_rows = []
    skipped_rows = []
    for idx, row in enumerate(raw_rows, start=2):
        source = (row.get("source") or "").strip().lower()
        if source in excluded_sources:
            skipped_rows.append({"line": idx, "reason": f"excluded source '{row.get('source')}'"})
            continue
        try:
            area = float(row["area_ha"])
            actual = float(row["actual_t_ha"])
        except (TypeError, ValueError):
            skipped_rows.append({"line": idx, "reason": "non-numeric area_ha or actual_t_ha"})
            continue
        if area <= 0 or actual <= 0:
            skipped_rows.append({"line": idx, "reason": "area_ha and actual_t_ha must be positive"})
            continue
        valid_rows.append(row)

    model_sha = sha256_file(model_path)

    if not valid_rows:
        return {
            "status": "PENDING",
            "passed": False,
            "observation_count": 0,
            "skipped_count": len(skipped_rows),
            "skipped_rows": skipped_rows,
            "model": {"path": str(model_path), "sha256": model_sha},
            "thresholds": thresholds,
            "metrics": None,
            "checks": [],
            "predictions": [],
            "message": "No independent MAO observations found in the CSV yet; populate observations before verifying accuracy.",
        }

    warnings.filterwarnings("ignore")
    install_sklearn_compatibility_shims()
    model = joblib.load(model_path)
    climate = load_climate_series(climate_path)

    predictions = []
    actuals = []
    preds = []
    small_area_count = 0

    for row in valid_rows:
        season_name, year = parse_season(row["season"])
        features = resolve_weather_features(row, season_name, year, climate)
        df = rice_features(features)
        pred = float(model.predict(df)[0])
        actual = float(row["actual_t_ha"])
        area = float(row["area_ha"])
        if area < 12.0 or area > 258.0:
            small_area_count += 1

        actuals.append(actual)
        preds.append(pred)
        predictions.append({
            "season": row["season"].strip(),
            "barangay": row["barangay"].strip(),
            "farm_type": row["farm_type"].strip(),
            "area_ha": round(area, 4),
            "actual_t_ha": round(actual, 4),
            "predicted_t_ha": round(pred, 4),
            "error_t_ha": round(pred - actual, 4),
            "abs_error_t_ha": round(abs(pred - actual), 4),
            "source": row["source"].strip(),
        })

    y_true = np.array(actuals, dtype=float)
    y_pred = np.array(preds, dtype=float)
    errors = y_pred - y_true
    rmse = float(np.sqrt(np.mean(errors ** 2)))
    mae = float(np.mean(np.abs(errors)))
    ss_tot = float(np.sum((y_true - np.mean(y_true)) ** 2))
    r2 = float(1.0 - np.sum(errors ** 2) / ss_tot) if ss_tot > 0 else None

    min_obs = int(thresholds.get("min_observations", 1))
    max_mae = thresholds.get("max_mae_t_ha")
    max_rmse = thresholds.get("max_rmse_t_ha")
    min_r2 = thresholds.get("min_r2")

    checks = [
        {
            "name": "min_observations",
            "actual": len(valid_rows),
            "threshold": min_obs,
            "passed": len(valid_rows) >= min_obs,
        }
    ]
    if max_mae is not None:
        checks.append({"name": "max_mae_t_ha", "actual": round(mae, 4), "threshold": float(max_mae), "passed": mae <= float(max_mae)})
    if max_rmse is not None:
        checks.append({"name": "max_rmse_t_ha", "actual": round(rmse, 4), "threshold": float(max_rmse), "passed": rmse <= float(max_rmse)})
    if min_r2 is not None:
        checks.append({
            "name": "min_r2",
            "actual": round(r2, 4) if r2 is not None else None,
            "threshold": float(min_r2),
            "passed": r2 is not None and r2 >= float(min_r2),
        })

    passed = all(c["passed"] for c in checks)

    return {
        "status": "PASS" if passed else "FAIL",
        "passed": passed,
        "observation_count": len(valid_rows),
        "small_area_extrapolation_count": small_area_count,
        "skipped_count": len(skipped_rows),
        "skipped_rows": skipped_rows,
        "model": {"path": str(model_path), "sha256": model_sha},
        "thresholds": thresholds,
        "metrics": {
            "rmse": round(rmse, 4),
            "mae": round(mae, 4),
            "r2": round(r2, 4) if r2 is not None else None,
        },
        "checks": checks,
        "predictions": predictions,
        "message": "Model meets all evaluation protocol thresholds." if passed else "Model failed one or more evaluation protocol thresholds.",
    }


def main() -> int:
    parser = argparse.ArgumentParser(description="Verify deployed rice-yield model against independent observations.")
    parser.add_argument("--model", required=True)
    parser.add_argument("--observations", required=True)
    parser.add_argument("--protocol", required=True)
    parser.add_argument("--climate", required=True)
    args = parser.parse_args()

    try:
        result = evaluate(args)
    except Exception as exc:
        print(json.dumps({"status": "ERROR", "message": str(exc)}))
        return 2

    print(json.dumps(result, indent=2))
    return 0


if __name__ == "__main__":
    sys.exit(main())
