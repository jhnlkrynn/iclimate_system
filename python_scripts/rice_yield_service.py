"""
Consolidated rice-yield + weather-label prediction logic, in-process. This
is the contract PredictionEngine.php's primary path —
PythonService::farmingAssistant() — sends requests to, importable directly
by the FastAPI service instead of requiring a separate process and an HTTP
round-trip on the same machine.

Feature schema matches PredictionEngine::buildModelInput() (PHP) exactly —
see FEATURE_MAP / WEATHER_FEATURE_MAP below. This is the DEPLOYED schema
(12 lag/rolling features) described in app/Services/Prediction/
FeatureCatalog.php — that file is the canonical source for what each
variable means, why it's included, and its expected effect on yield. Do not
change the column names in rice_features() below without retraining
storage/models/rice_yield_model_final.pkl to match; see the schema
reconciliation note at the top of FeatureCatalog.php for the migration plan
away from this schema.
"""

import hashlib
import math
import os
import threading
import warnings
from datetime import datetime, timezone

import joblib
import pandas as pd

BASE_DIR = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
MODEL_DIR = os.path.join(BASE_DIR, "storage", "models")
WEATHER_MODEL_PATH = os.path.join(MODEL_DIR, "weather_model.pkl")
FALLBACK_RICE_MODEL_PATH = os.path.join(MODEL_DIR, "rice_yield_model_final.pkl")
V2_METADATA_PATH = os.path.join(MODEL_DIR, "rice_yield_model_v2_metadata.json")
# Same override as Laravel's RICE_YIELD_MODEL_PATH; read once at process start.
RICE_MODEL_PATH = os.path.join(
    BASE_DIR,
    os.environ.get("RICE_YIELD_MODEL_PATH") or os.path.join("storage", "models", "rice_yield_model_v2.pkl"),
)

_models: dict = {}
_explainers: dict = {}
_usual_weather_cache: dict | None = None
_swap_lock = threading.Lock()

# What the rice model currently in memory is. Filled by load_models() and
# switch_rice_model(); reported by model_info().
_rice_state: dict = {}


def install_sklearn_compatibility_shims() -> None:
    """Allow models saved with older sklearn internals to load on this machine."""
    try:
        import sklearn.compose._column_transformer as column_transformer
    except Exception:
        return

    if not hasattr(column_transformer, "_RemainderColsList"):
        class _RemainderColsList(list):
            pass

        column_transformer._RemainderColsList = _RemainderColsList


def _sha256(path: str) -> str:
    digest = hashlib.sha256()
    with open(path, "rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def _record_rice_state(path: str, sha256: str, version) -> None:
    import sklearn

    _rice_state.clear()
    _rice_state.update({
        "filename": os.path.basename(path),
        "path": path,
        "sha256": sha256,
        "version": version,
        "sklearn_version": sklearn.__version__,
        "loaded_at": datetime.now(timezone.utc).isoformat(),
    })


def load_models(force: bool = False) -> dict:
    global RICE_MODEL_PATH
    if _models and not force:
        return _models

    warnings.filterwarnings("ignore")
    install_sklearn_compatibility_shims()
    _models["weather"] = joblib.load(WEATHER_MODEL_PATH)
    loaded_path = RICE_MODEL_PATH
    try:
        _models["rice"] = joblib.load(loaded_path)
    except Exception:
        if os.path.isfile(FALLBACK_RICE_MODEL_PATH) and loaded_path != FALLBACK_RICE_MODEL_PATH:
            loaded_path = FALLBACK_RICE_MODEL_PATH
            RICE_MODEL_PATH = loaded_path
            _models["rice"] = joblib.load(loaded_path)
        else:
            raise
    _record_rice_state(loaded_path, _sha256(loaded_path), os.environ.get("RICE_YIELD_MODEL_VERSION") or None)
    _explainers.clear()

    return _models


def model_info() -> dict:
    """Public, path-free description of the rice model in memory."""
    if not _rice_state:
        return {"loaded": False}

    return {
        "loaded": True,
        **{k: _rice_state[k] for k in ("filename", "sha256", "version", "sklearn_version", "loaded_at")},
    }


def resolve_model_path(requested: str) -> str:
    """Map a requested model file to an absolute path, only inside storage/models.

    Loading a pickle executes code, so this service never loads a file from
    anywhere else, and only .pkl files.
    """
    candidate = requested if os.path.isabs(requested) else os.path.join(BASE_DIR, requested)
    resolved = os.path.realpath(candidate)
    allowed = os.path.realpath(MODEL_DIR)

    if os.path.commonpath([resolved, allowed]) != allowed or not resolved.lower().endswith(".pkl"):
        raise ValueError("Model file must be a .pkl inside storage/models.")

    if not os.path.isfile(resolved):
        raise FileNotFoundError("Model file was not found.")

    return resolved


def switch_rice_model(requested_path: str, version=None, expected_sha256=None) -> dict:
    """Load the requested rice model and, only if that succeeds, swap it in.

    The new model is fully loaded and checked before the swap, so any failure
    leaves the previous model serving untouched.
    """
    global RICE_MODEL_PATH

    resolved = resolve_model_path(requested_path)
    actual_sha = _sha256(resolved)

    if expected_sha256 and actual_sha.lower() != expected_sha256.lower():
        raise ValueError("Model file does not match the expected checksum.")

    warnings.filterwarnings("ignore")
    install_sklearn_compatibility_shims()
    new_model = joblib.load(resolved)

    if not hasattr(new_model, "predict"):
        raise ValueError("Loaded object is not a usable model.")

    with _swap_lock:
        if not _models:
            _models["weather"] = joblib.load(WEATHER_MODEL_PATH)
        _models["rice"] = new_model
        RICE_MODEL_PATH = resolved
        _record_rice_state(resolved, actual_sha, version)
        _explainers.clear()

    return model_info()


_REQUIRED_WEATHER_FEATURES = {"previous_rainfall", "previous_temp", "previous_humidity", "previous_wind_speed", "month_num", "season"}
_REQUIRED_RICE_FEATURES = {
    "rainfall", "temp_avg", "temp_range", "area", "previous_rainfall", "previous_temp",
    "rainfall_6m", "temp_3m", "temp_6m", "seasonal_rainfall", "seasonal_temp", "season",
}


def _feature(features: dict, key: str, default=None, *, required: bool = False):
    """A required feature that is absent OR null is an error: a missing value is never turned into 0."""
    if required and features.get(key) is None:
        raise ValueError(f"Missing required feature: {key}")
    return features.get(key, default)


# Physically possible values (inclusive), NOT the training ranges: a value outside these is a data error (wrong unit,
# sign or sentinel) and is refused instead of producing a normal-looking prediction. Farm area must be positive.
# Rainfall_6M is the six-month MEAN (T-1..T-6) and Seasonal_Rainfall the whole-season SUM the application sends
# (YieldModelClimateWindow, 2026-11-18); the wide upper bounds only reject impossible values, not unusual ones.
PLAUSIBLE_RANGES = {
    "rainfall": (0.0, 3000.0), "previous_rainfall": (0.0, 3000.0),
    "rainfall_6m": (0.0, 20000.0), "seasonal_rainfall": (0.0, 20000.0),
    "temp_avg": (0.0, 45.0), "previous_temp": (0.0, 45.0), "temp_3m": (0.0, 45.0), "temp_6m": (0.0, 45.0), "seasonal_temp": (0.0, 45.0),
    "tmax": (-5.0, 55.0), "tmin": (-5.0, 50.0),
    "temp_range": (0.0, 40.0),
    "previous_humidity": (0.0, 100.0), "humidity": (0.0, 100.0), "rh": (0.0, 100.0),
    "previous_wind_speed": (0.0, 150.0), "wind_speed": (0.0, 150.0),
    "area": (0.0001, 100000.0),
    # month_num is checked by _month_feature (whole number 1-12, its own message).
}


def _numeric_feature(features: dict, key: str) -> float:
    """Return a finite, physically possible model input; never pass sentinels or NaN to sklearn."""
    value = _feature(features, key, required=True)
    if isinstance(value, bool):
        raise ValueError(f"Invalid numeric feature: {key}")
    try:
        number = float(value)
    except (TypeError, ValueError) as exc:
        raise ValueError(f"Invalid numeric feature: {key}") from exc

    if not math.isfinite(number) or number == -999.0:
        raise ValueError(f"Invalid numeric feature: {key}")

    low, high = PLAUSIBLE_RANGES.get(key, (-math.inf, math.inf))
    if not low <= number <= high:
        raise ValueError(f"Out-of-range numeric feature: {key} must be between {low:g} and {high:g}")

    return number


def validate_supplied_features(features: dict) -> None:
    """Validate known numeric inputs even when used only by advisory rules."""
    for key in PLAUSIBLE_RANGES:
        if key in features and features[key] is not None:
            _numeric_feature(features, key)


def _season_feature(features: dict) -> str:
    value = _feature(features, "season", required=True)
    season = str(value).strip()
    if season.lower() not in {"wet", "dry"}:
        raise ValueError("Invalid season feature")
    return season.title()


def _month_feature(features: dict) -> int:
    key = "month" if features.get("month") is not None else "month_num"
    value = _numeric_feature(features, key)
    month = int(value)
    if value != month or not 1 <= month <= 12:
        raise ValueError(f"Invalid {key} feature")
    return month


def _optional(features: dict, key: str):
    """float(features[key]) or None when missing / not numeric (no invented default)."""
    try:
        return float(features[key]) if features.get(key) is not None else None
    except (TypeError, ValueError):
        return None


def weather_features(features: dict) -> pd.DataFrame:
    return pd.DataFrame([{
        "Previous_Rainfall": _numeric_feature(features, "previous_rainfall"),
        "Previous_Temperature": _numeric_feature(features, "previous_temp"),
        "Previous_Humidity": _numeric_feature(features, "previous_humidity"),
        "Previous_Wind_Speed": _numeric_feature(features, "previous_wind_speed"),
        "Month_Num": _month_feature(features),
        "Season": _season_feature(features),
    }])


def rice_features(features: dict) -> pd.DataFrame:
    return pd.DataFrame([{
        "RAINFALL": _numeric_feature(features, "rainfall"),
        "TEMP_AVG": _numeric_feature(features, "temp_avg"),
        "TEMP_RANGE": _numeric_feature(features, "temp_range"),
        "Area": _numeric_feature(features, "area"),
        "Previous_Rainfall": _numeric_feature(features, "previous_rainfall"),
        "Previous_Temp": _numeric_feature(features, "previous_temp"),
        "Rainfall_6M": _numeric_feature(features, "rainfall_6m"),
        "Temp_3M": _numeric_feature(features, "temp_3m"),
        "Temp_6M": _numeric_feature(features, "temp_6m"),
        "Seasonal_Rainfall": _numeric_feature(features, "seasonal_rainfall"),
        "Seasonal_Temp": _numeric_feature(features, "seasonal_temp"),
        "Season": _season_feature(features),
    }])


def rice_features_v2(features: dict) -> pd.DataFrame:
    tmax = features.get("tmax")
    tmin = features.get("tmin")
    if tmax is None and features.get("temp_avg") is not None and features.get("temp_range") is not None:
        tmax = _numeric_feature(features, "temp_avg") + (_numeric_feature(features, "temp_range") / 2.0)
    else:
        tmax = _numeric_feature(features, "tmax")

    if tmin is None and features.get("temp_avg") is not None and features.get("temp_range") is not None:
        tmin = _numeric_feature(features, "temp_avg") - (_numeric_feature(features, "temp_range") / 2.0)
    else:
        tmin = _numeric_feature(features, "tmin")

    rh_key = "rh" if features.get("rh") is not None else "humidity"
    return pd.DataFrame([{
        "Season": _season_feature(features),
        "RAINFALL": _numeric_feature(features, "rainfall"),
        "TMAX": float(tmax),
        "TMIN": float(tmin),
        "RH": _numeric_feature(features, rh_key),
        "MONTH": _month_feature(features),
    }])


def _is_v2_model(model) -> bool:
    try:
        cols = set(model.named_steps["preprocessor"].feature_names_in_)
        return cols == {"Season", "RAINFALL", "TMAX", "TMIN", "RH", "MONTH"}
    except Exception:
        return False


def _is_p7_model(model) -> bool:
    try:
        pre = model.named_steps.get("pre") or model.named_steps.get("preprocessor")
        cols = set(pre.feature_names_in_)
        return cols == {"Season", "YEAR", "RAIN_GS", "RAIN_MAX", "RAIN_PLANT", "TMAX_GS", "TMIN_GS", "RH_GS"}
    except Exception:
        return False


def _v2_metadata() -> dict:
    import json

    if os.path.isfile(V2_METADATA_PATH):
        try:
            with open(V2_METADATA_PATH, encoding="utf-8") as handle:
                return json.load(handle)
        except Exception:
            pass
    return {}


def rice_features_p7(features: dict) -> pd.DataFrame:
    season = _season_feature(features)
    year = _optional(features, "year")
    year_val = int(year) if year is not None else datetime.now(timezone.utc).year
    rainfall = _numeric_feature(features, "rainfall")
    tmax = _optional(features, "tmax")
    tmin = _optional(features, "tmin")
    if tmax is None and features.get("temp_avg") is not None and features.get("temp_range") is not None:
        tmax = _numeric_feature(features, "temp_avg") + (_numeric_feature(features, "temp_range") / 2.0)
    if tmin is None and features.get("temp_avg") is not None and features.get("temp_range") is not None:
        tmin = _numeric_feature(features, "temp_avg") - (_numeric_feature(features, "temp_range") / 2.0)
    tmax = float(tmax) if tmax is not None else 31.0
    tmin = float(tmin) if tmin is not None else 24.0
    rh = _optional(features, "rh")
    if rh is None:
        rh = _optional(features, "humidity")
    rh_val = float(rh) if rh is not None else 80.0

    rain_gs = _optional(features, "rain_gs")
    if rain_gs is None:
        rain_gs = _optional(features, "seasonal_rainfall")
    rain_max = _optional(features, "rain_max")
    rain_plant = _optional(features, "rain_plant")
    tmax_gs = _optional(features, "tmax_gs")
    tmin_gs = _optional(features, "tmin_gs")
    rh_gs = _optional(features, "rh_gs")

    return pd.DataFrame([{
        "Season": season,
        "YEAR": year_val,
        "RAIN_GS": float(rain_gs) if rain_gs is not None else rainfall * 6.0,
        "RAIN_MAX": float(rain_max) if rain_max is not None else rainfall,
        "RAIN_PLANT": float(rain_plant) if rain_plant is not None else rainfall * 2.0,
        "TMAX_GS": float(tmax_gs) if tmax_gs is not None else tmax,
        "TMIN_GS": float(tmin_gs) if tmin_gs is not None else tmin,
        "RH_GS": float(rh_gs) if rh_gs is not None else rh_val,
    }])


def _v2_interval_bounds(predicted_yield: float) -> tuple[float, float, float, float]:
    pi = _v2_metadata().get("prediction_interval_80") or {}
    q10 = float(pi.get("residual_q10_t_ha", -0.8889))
    q90 = float(pi.get("residual_q90_t_ha", 0.3891))
    low = round(max(0.0, predicted_yield + q10), 2)
    high = round(max(low, predicted_yield + q90), 2)
    return low, high, q10, q90


_SHAP_WEATHER_FEATURES = {
    "num__RAINFALL": ("rainfall", "RAINFALL"),
    "num__TMAX": ("tmax", "TMAX"),
    "num__TMIN": ("tmin", "TMIN"),
    "num__RH": ("rh", "RH"),
}


def _load_usual_weather() -> dict:
    """Mean RAINFALL, TMAX, TMIN, RH per (Season, MONTH) from original_training_dataset.csv."""
    global _usual_weather_cache
    if _usual_weather_cache is not None:
        return _usual_weather_cache

    dataset_path = os.path.join(BASE_DIR, "research", "original_training_dataset.csv")
    climate_path = os.path.join(BASE_DIR, "database", "data", "Ambulong Monthly Data.csv")
    cache: dict = {"by_season_month": {}, "by_season": {}, "overall": {}}

    if os.path.isfile(dataset_path) and os.path.isfile(climate_path):
        try:
            df = pd.read_csv(dataset_path)
            climate = pd.read_csv(climate_path)[["YEAR", "MONTH", "TMAX", "TMIN", "RH"]]
            merged = df.merge(climate, on=["YEAR", "MONTH"], how="left")
            cols = ["RAINFALL", "TMAX", "TMIN", "RH"]

            for (season, month), grp in merged.groupby(["Season", "MONTH"]):
                means = grp[cols].mean(numeric_only=True)
                cache["by_season_month"][(str(season).title(), int(month))] = {
                    k.lower(): round(float(means[k]), 2) for k in cols if pd.notna(means[k])
                }
            for season, grp in merged.groupby("Season"):
                means = grp[cols].mean(numeric_only=True)
                cache["by_season"][str(season).title()] = {
                    k.lower(): round(float(means[k]), 2) for k in cols if pd.notna(means[k])
                }
            overall = merged[cols].mean(numeric_only=True)
            cache["overall"] = {k.lower(): round(float(overall[k]), 2) for k in cols if pd.notna(overall[k])}
        except Exception:
            pass

    _usual_weather_cache = cache
    return cache


def _usual_weather_for(season: str, month: int) -> dict[str, float]:
    cache = _load_usual_weather()
    return (
        cache["by_season_month"].get((season, month))
        or cache["by_season"].get(season)
        or cache["overall"]
        or {}
    )


def explain_v2_prediction(model, rice_input: pd.DataFrame, predicted_yield: float) -> dict:
    """Compute per-prediction SHAP TreeExplainer contributions for weather features only."""
    empty = {"reasons": [], "shap_contributions": {}, "expected_value": None}
    if not _is_v2_model(model):
        return empty

    regressor = getattr(model, "named_steps", {}).get("model") if hasattr(model, "named_steps") else None
    preprocessor = getattr(model, "named_steps", {}).get("preprocessor") if hasattr(model, "named_steps") else None
    if regressor is None or preprocessor is None:
        return empty

    try:
        import numpy as np
        import shap
    except Exception:
        return empty

    try:
        key = id(regressor)
        explainer = _explainers.get(key)
        if explainer is None:
            explainer = shap.TreeExplainer(regressor)
            _explainers[key] = explainer

        transformed = preprocessor.transform(rice_input)
        feature_names = list(preprocessor.get_feature_names_out())
        raw_shap = np.asarray(explainer.shap_values(transformed)).reshape(-1)
        expected_value = float(np.asarray(explainer.expected_value).reshape(-1)[0])
    except Exception:
        return empty

    season = str(rice_input.iloc[0]["Season"]).title()
    month = int(rice_input.iloc[0]["MONTH"])
    usual = _usual_weather_for(season, month)

    contributions: dict[str, dict] = {}
    for idx, fname in enumerate(feature_names):
        if fname not in _SHAP_WEATHER_FEATURES:
            continue
        weather_key, col_name = _SHAP_WEATHER_FEATURES[fname]
        input_val = float(rice_input.iloc[0][col_name])
        usual_val = usual.get(weather_key)
        diff_val = round(input_val - usual_val, 2) if usual_val is not None else None
        shap_val = float(raw_shap[idx])
        contributions[weather_key] = {
            "feature": weather_key,
            "shap": round(shap_val, 4),
            "input": round(input_val, 2),
            "usual": round(usual_val, 2) if usual_val is not None else None,
            "diff": diff_val,
            "direction": ("higher" if diff_val >= 0 else "lower") if diff_val is not None else ("higher" if shap_val >= 0 else "lower"),
        }

    target_sign = -1.0 if predicted_yield < expected_value else 1.0
    reasons = sorted(
        [c for c in contributions.values() if c["shap"] * target_sign > 0.05],
        key=lambda c: abs(c["shap"]),
        reverse=True,
    )[:2]

    return {
        "reasons": reasons,
        "shap_contributions": contributions,
        "expected_value": round(expected_value, 4),
    }


def explain_p7_prediction(model, rice_input: pd.DataFrame, predicted_yield: float) -> dict:
    """Compute per-prediction SHAP TreeExplainer contributions for P7 growing-season features."""
    empty = {"reasons": [], "shap_contributions": {}, "expected_value": None}
    if not _is_p7_model(model):
        return empty

    regressor = getattr(model, "named_steps", {}).get("model") if hasattr(model, "named_steps") else None
    preprocessor = getattr(model, "named_steps", {}).get("pre") if hasattr(model, "named_steps") else None
    if regressor is None or preprocessor is None:
        return empty

    try:
        import numpy as np
        import shap
    except Exception:
        return empty

    try:
        key = id(regressor)
        explainer = _explainers.get(key)
        if explainer is None:
            explainer = shap.TreeExplainer(regressor)
            _explainers[key] = explainer

        transformed = preprocessor.transform(rice_input)
        feature_names = list(preprocessor.get_feature_names_out())
        raw_shap = np.asarray(explainer.shap_values(transformed)).reshape(-1)
        expected_value = float(np.asarray(explainer.expected_value).reshape(-1)[0]) + float(_v2_metadata().get("lian_offset", 0.0))
    except Exception:
        return empty

    season = str(rice_input.iloc[0]["Season"]).title()
    usual = (_v2_metadata().get("usual_seasonal_weather") or {}).get(season, {})

    groups = {
        "rainfall": (["num__RAIN_GS", "num__RAIN_MAX", "num__RAIN_PLANT"], "RAIN_GS"),
        "tmax": (["num__TMAX_GS"], "TMAX_GS"),
        "tmin": (["num__TMIN_GS"], "TMIN_GS"),
        "rh": (["num__RH_GS"], "RH_GS"),
    }
    shap_by_name = {fname: float(raw_shap[idx]) for idx, fname in enumerate(feature_names)}

    contributions: dict[str, dict] = {}
    for weather_key, (fnames, col_name) in groups.items():
        shap_val = sum(shap_by_name.get(fn, 0.0) for fn in fnames)
        input_val = float(rice_input.iloc[0][col_name])
        usual_val = usual.get(col_name)
        diff_val = round(input_val - float(usual_val), 2) if usual_val is not None else None
        contributions[weather_key] = {
            "feature": weather_key,
            "shap": round(shap_val, 4),
            "input": round(input_val, 2),
            "usual": round(float(usual_val), 2) if usual_val is not None else None,
            "diff": diff_val,
            "direction": ("higher" if diff_val >= 0 else "lower") if diff_val is not None else ("higher" if shap_val >= 0 else "lower"),
        }

    target_sign = -1.0 if predicted_yield < expected_value else 1.0
    reasons = sorted(
        [c for c in contributions.values() if c["shap"] * target_sign > 0.05],
        key=lambda c: abs(c["shap"]),
        reverse=True,
    )[:2]

    return {
        "reasons": reasons,
        "shap_contributions": contributions,
        "expected_value": round(expected_value, 4),
    }


def weather_label(raw_value) -> str:
    """Keep these thresholds identical to WeatherLabeler::fromRainfall() in
    app/Services/Prediction/WeatherLabeler.php — see tests/Unit/WeatherLabelerTest.php."""
    try:
        rainfall = float(raw_value)
    except (TypeError, ValueError):
        return str(raw_value)

    if rainfall >= 300:
        return "Heavy Rain"
    if rainfall >= 120:
        return "Rain"
    if rainfall <= 70:
        return "Dry"
    return "Cloudy"


def confidence_for(weather_value, predicted_yield, yield_uncertainty=None) -> int:
    confidence = 78
    if predicted_yield is not None and predicted_yield >= 4:
        confidence += 7
    if weather_value in ("Heavy Rain", "Dry"):
        confidence -= 8
    if yield_uncertainty is not None:
        if yield_uncertainty <= 0.35:
            confidence += 6
        elif yield_uncertainty >= 0.9:
            confidence -= 12

    return max(45, min(95, confidence))


def rice_prediction_with_uncertainty(models: dict, features: pd.DataFrame):
    model = models["rice"]
    predicted_yield = float(model.predict(features)[0])
    regressor = getattr(model, "named_steps", {}).get("model") if hasattr(model, "named_steps") else None

    if not hasattr(regressor, "estimators_"):
        return predicted_yield, None

    try:
        pre = model.named_steps.get("preprocessor") or model.named_steps.get("pre")
        transformed = pre.transform(features)
        tree_predictions = [float(tree.predict(transformed)[0]) for tree in regressor.estimators_]
    except Exception:
        return predicted_yield, None

    if len(tree_predictions) < 2:
        return predicted_yield, None

    series = pd.Series(tree_predictions)

    return predicted_yield, float(series.std())


def warnings_for(features: dict, predicted_weather: str, predicted_yield) -> list[dict]:
    result = []
    # Each rule only fires on a value that was actually supplied; a missing humidity or
    # wind speed produces no warning (it is not treated as a measured 0 or a typical value).
    rainfall = _optional(features, "rainfall")
    temperature = _optional(features, "temp_avg")
    humidity = _optional(features, "humidity")
    wind_speed = _optional(features, "wind_speed")

    if (rainfall is not None and rainfall >= 300) or predicted_weather == "Heavy Rain":
        result.append({"title": "Heavy rainfall", "reason": "Rainfall is high enough to increase flood and waterlogging risk."})
    if rainfall is not None and rainfall >= 360:
        result.append({"title": "Flood risk", "reason": "Very high rainfall may overwhelm field drainage."})
    if wind_speed is not None and wind_speed >= 20:
        result.append({"title": "Strong winds", "reason": "Wind speed may increase lodging risk for rice."})
    if temperature is not None and temperature >= 34:
        result.append({"title": "High temperature", "reason": "Heat can stress rice, especially during flowering."})
    if humidity is not None and humidity <= 55:
        result.append({"title": "Low humidity", "reason": "Low humidity can dry soil and seedlings faster."})
    if rainfall is not None and rainfall <= 80:
        result.append({"title": "Drought", "reason": "Rainfall is below the safer range for rice establishment."})
    if rainfall is not None and rainfall <= 100 and str(_feature(features, "farm_type", "Rainfed")) == "Rainfed":
        result.append({"title": "Water shortage", "reason": "Rainfed fields may not have enough available water."})
    if predicted_yield is not None and predicted_yield < 3:
        result.append({"title": "Low yield outlook", "reason": "The rice yield model predicted below 3 tons per hectare."})

    return result


def recommendations(features: dict, predicted_weather: str, predicted_yield) -> dict:
    # rainfall and temp_avg (or tmax/tmin) are used here; humidity/rh is optional.
    rainfall = float(_feature(features, "rainfall", required=True))
    temp_avg = _optional(features, "temp_avg")
    if temp_avg is None:
        tmax = _optional(features, "tmax")
        tmin = _optional(features, "tmin")
        temp_avg = (tmax + tmin) / 2.0 if tmax is not None and tmin is not None else 27.5
    temperature = float(temp_avg)
    humidity = _optional(features, "rh")
    if humidity is None:
        humidity = _optional(features, "humidity")
    farm_type = str(_feature(features, "farm_type", "Rainfed"))

    if rainfall < 80:
        planting, planting_reason = "Delay planting", "Rainfall is too low for reliable rice establishment."
    elif rainfall > 330 or predicted_weather == "Heavy Rain":
        planting, planting_reason = "Wait for better weather", "Heavy rainfall may cause flooding or seedling damage."
    elif predicted_yield is not None and predicted_yield >= 4:
        planting, planting_reason = "Plant now", "Yield outlook and weather inputs are favorable."
    elif predicted_yield is not None and predicted_yield < 3:
        planting, planting_reason = "Prepare seedlings", "Yield outlook is low, so improve field preparation and inputs before transplanting."
    else:
        planting, planting_reason = "Prepare seedlings", "Conditions are workable but should still be monitored."

    if farm_type == "Rainfed" and rainfall < 120:
        irrigation = "Additional irrigation is recommended for rainfed fields because rainfall is insufficient."
    elif farm_type == "Irrigated" and rainfall > 280:
        irrigation = "Reduce irrigation and check drainage because rainfall is already high."
    elif temperature >= 34 or (humidity is not None and humidity <= 55):
        irrigation = "Irrigate early in the morning to reduce heat and moisture stress."
    else:
        irrigation = "Maintain normal irrigation monitoring."

    return {
        "planting_recommendation": {"action": planting, "explanation": planting_reason},
        "irrigation_recommendation": {"recommendation": irrigation, "farm_type": farm_type},
    }


def predict(features: dict) -> dict:
    """
    features: same shape as PredictionEngine::buildModelInput()'s $modelInput —
    rainfall, temp_avg, temp_range, area, previous_rainfall, previous_temp,
    previous_humidity, previous_wind_speed, rainfall_6m, temp_3m, temp_6m,
    seasonal_rainfall, seasonal_temp, humidity, wind_speed, season, farm_type,
    month_num.

    Returns the response shape for prediction_type="rice_yield" that
    PredictionEngine.php's parsing expects (data_get($apiResult,
    'rice_yield_prediction', $apiResult) etc.).
    """
    models = load_models()

    if all(features.get(k) is not None for k in _REQUIRED_WEATHER_FEATURES):
        raw_weather = models["weather"].predict(weather_features(features))[0]
        predicted_weather = weather_label(raw_weather)
        weather_explanation = "The weather model used previous rainfall, temperature, humidity, wind speed, month, and season."
    else:
        raw_weather = weather_label(features.get("rainfall"))
        predicted_weather = raw_weather
        weather_explanation = "Weather label derived from target-period rainfall."

    use_p7 = _is_p7_model(models["rice"])
    use_v2 = _is_v2_model(models["rice"])
    if use_p7:
        rice_input = rice_features_p7(features)
    elif use_v2:
        rice_input = rice_features_v2(features)
    else:
        rice_input = rice_features(features)

    predicted_yield, yield_uncertainty = rice_prediction_with_uncertainty(models, rice_input)
    if use_p7:
        predicted_yield = predicted_yield + float(_v2_metadata().get("lian_offset", 0.0))

    low, high, q10, q90 = _v2_interval_bounds(predicted_yield)
    if use_p7:
        shap_info = explain_p7_prediction(models["rice"], rice_input, predicted_yield)
    elif use_v2:
        shap_info = explain_v2_prediction(models["rice"], rice_input, predicted_yield)
    else:
        shap_info = {"reasons": [], "shap_contributions": {}, "expected_value": None}
    recs = recommendations(features, predicted_weather, predicted_yield)
    generated_warnings = warnings_for(features, predicted_weather, predicted_yield)
    confidence = confidence_for(predicted_weather, predicted_yield, yield_uncertainty)

    return {
        "weather_prediction": {
            "predicted_weather": predicted_weather,
            "raw_prediction": float(raw_weather) if str(raw_weather).replace(".", "", 1).isdigit() else str(raw_weather),
            "confidence": confidence,
            "explanation": weather_explanation,
            "source_type": "Trained Model API",
            "source_name": "Farming AI API weather model",
            "source_credit": "Weather output generated by the Farming AI API trained weather model.",
        },
        "rice_yield_prediction": {
            "predicted_yield": round(predicted_yield, 2),
            "low": low,
            "high": high,
            "interval_80": {"low": low, "high": high, "q10": q10, "q90": q90},
            "reasons": shap_info["reasons"],
            "shap_contributions": shap_info["shap_contributions"],
            "expected_value": shap_info["expected_value"],
            "unit": "tons/hectare",
            "uncertainty": round(yield_uncertainty, 3) if yield_uncertainty is not None else None,
            "explanation": (
                "The rice yield v2 model used rainfall, max/min temperature, relative humidity, month, and season."
                if use_v2
                else "The rice yield model used rainfall, temperature, farm area, recent weather memory, seasonal weather, and season."
            ),
            "source_type": "Trained Model API",
            "source_name": "Farming AI API trained rice yield model",
            "source_credit": "Rice yield output generated by the Farming AI API using the trained iClimate Random Forest model.",
        },
        **recs,
        "warnings": generated_warnings,
        "explanation": "Machine learning outputs were combined with decision-support rules for planting, irrigation, and climate warnings.",
        "source_type": "Trained Model API",
        "source_name": "Farming AI API trained iClimate models",
        "source_credit": "Prediction values came from trained iClimate models; recommendations came from iClimate decision-support rules.",
        "confidence_score": confidence,
    }
