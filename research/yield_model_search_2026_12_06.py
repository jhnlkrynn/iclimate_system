"""Rice-yield model search, 2026-12-06 (TC-ACC-001, owner decision: option B).

Tries simpler models that suit small data and scores every one with leave-one-season-out (LOSO): each season is
predicted by a model fitted WITHOUT that season, and only those held-out predictions are scored.

Passing bar (owner, 2026-12-06; not to be lowered): R^2 > 0 AND a lower MAE than the 5-season average.
"The 5-season average" is read strictly: a model must beat BOTH versions of it,
  - the average yield of the 5 seasons before the held-out season, and
  - the average yield of the 5 seasons of the same type (Wet or Dry) before it,
using fewer seasons when fewer exist and, for the very first season(s), the 5 that follow (no earlier history exists).

Two data levels, both real MAO records already in the repository:
  A. Municipal monthly rows   research/original_training_dataset.csv  (60 rows, 11 seasons, WS 2020 - WS 2025)
  B. Barangay season rows     database/migrations/2026_10_31_000001_create_historical_rice_productions_table.php
                              (RICE-PRODUCTION (LIAN).xlsx: 10 barangays x WS 2024 - DS 2025-26, 38 rows with a yield)
Weather: database/data/Ambulong Monthly Data.csv (to 2025-12).

The list of models is fixed in this file before it is run; every model is reported, passing or not.
Nothing here changes a deployed model, a config value or an environment flag. Output:
  docs/model/model-search-2026-12-06.md and research/yield_model_search_2026_12_06.json
"""

from __future__ import annotations

import json
import re
from pathlib import Path
from typing import Callable

import numpy as np
import pandas as pd
from sklearn.compose import ColumnTransformer
from sklearn.ensemble import RandomForestRegressor
from sklearn.linear_model import RidgeCV
from sklearn.metrics import mean_absolute_error, mean_squared_error, r2_score
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder, StandardScaler

ROOT = Path(__file__).resolve().parent.parent
MUNI_PATH = ROOT / "research" / "original_training_dataset.csv"
BRGY_SOURCE = ROOT / "database" / "migrations" / "2026_10_31_000001_create_historical_rice_productions_table.php"
CLIMATE_PATH = ROOT / "database" / "data" / "Ambulong Monthly Data.csv"
REPORT_PATH = ROOT / "docs" / "model" / "model-search-2026-12-06.md"
JSON_PATH = ROOT / "research" / "yield_model_search_2026_12_06.json"

ALPHAS = (0.1, 0.3, 1.0, 3.0, 10.0, 30.0, 100.0, 300.0)
V2_EXCLUDED = {"WS 2022", "WS 2024"}   # the deployed v2 recipe leaves these out of training
WX = ["RAINFALL", "TMAX", "TMIN", "RH"]
GS = ["GS_RAIN", "GS_RAIN_MAX", "GS_TMAX", "GS_TMIN", "GS_RH"]


# ----------------------------------------------------------------------------- data

def season_key(label: str) -> tuple[int, int]:
    """Chronological order: WS Y comes before DS Y-(Y+1)."""
    kind, year = label.split()[0], int(re.search(r"(20\d{2})", label).group(1))
    return (year, 0 if kind == "WS" else 1)


def season_type(label: str) -> str:
    return "Wet" if label.startswith("WS") else "Dry"


def load_climate() -> pd.DataFrame:
    return pd.read_csv(CLIMATE_PATH)[["YEAR", "MONTH", "RAINFALL", "TMAX", "TMIN", "RH"]]


def add_growing_season(df: pd.DataFrame, climate: pd.DataFrame) -> pd.DataFrame:
    """Weather over the planting month and the 3 months after it (the crop's growing season)."""
    lookup = {(int(r.YEAR), int(r.MONTH)): r for r in climate.itertuples()}
    rows = []
    for r in df.itertuples():
        months = []
        for k in range(4):
            total = int(r.YEAR) * 12 + int(r.MONTH) - 1 + k
            ym = (total // 12, total % 12 + 1)
            if ym in lookup:
                months.append(lookup[ym])
        rows.append({
            "GS_RAIN": float(np.sum([m.RAINFALL for m in months])) if months else np.nan,
            "GS_RAIN_MAX": float(np.max([m.RAINFALL for m in months])) if months else np.nan,
            "GS_TMAX": float(np.mean([m.TMAX for m in months])) if months else np.nan,
            "GS_TMIN": float(np.mean([m.TMIN for m in months])) if months else np.nan,
            "GS_RH": float(np.mean([m.RH for m in months])) if months else np.nan,
            "GS_MONTHS": len(months),
        })
    return pd.concat([df.reset_index(drop=True), pd.DataFrame(rows)], axis=1)


def load_municipal(climate: pd.DataFrame) -> pd.DataFrame:
    df = pd.read_csv(MUNI_PATH)
    df = df.drop(columns=[c for c in ("RAINFALL",) if c in df.columns]).merge(climate, on=["YEAR", "MONTH"], how="left", validate="many_to_one")
    if df[WX].isna().any().any():
        raise RuntimeError("missing weather for a municipal row")
    df["MONTH"] = df["MONTH"].astype(int)
    return add_growing_season(df, climate)


def load_barangay() -> pd.DataFrame:
    text = BRGY_SOURCE.read_text(encoding="utf-8")
    pattern = re.compile(r"\['(WS|DS)', (\d{4}), '([^']+)', '([^']+)', (null|[\d.]+), (null|[\d.]+), (null|[\d.]+), '[^']*', \d+\]")
    rows = []
    for kind, year, label, brgy, area, yld, _prod in pattern.findall(text):
        if yld == "null" or area == "null":
            continue
        year = int(year)
        rows.append({
            "SEASON_LABEL": f"WS {year}" if kind == "WS" else f"DS {year}-{str(year + 1)[2:]}",
            "BARANGAY": brgy, "AREA": float(area), "AVERAGE_YIELD": float(yld),
        })
    df = pd.DataFrame(rows)
    if len(df) != 38:
        raise RuntimeError(f"expected 38 barangay rows with a yield, found {len(df)}")
    return df


# ----------------------------------------------------------------------------- baselines

def season_means(df: pd.DataFrame) -> dict[str, float]:
    return df.groupby("SEASON_LABEL")["AVERAGE_YIELD"].mean().to_dict()


def five_season_average(target: str, history: dict[str, float], same_type: bool) -> float:
    """Average of the (up to) 5 seasons before `target`; the first season(s) use the 5 after it."""
    labels = sorted((s for s in history if s != target and (not same_type or season_type(s) == season_type(target))), key=season_key)
    before = [s for s in labels if season_key(s) < season_key(target)][-5:]
    chosen = before if before else [s for s in labels if season_key(s) > season_key(target)][:5]
    return float(np.mean([history[s] for s in chosen]))


# ----------------------------------------------------------------------------- model builders

def ridge(cat: list[str], num: list[str]) -> Pipeline:
    parts = [("num", StandardScaler(), num)]
    if cat:
        parts.insert(0, ("cat", OneHotEncoder(categories=[["Dry", "Wet"]], handle_unknown="ignore"), cat))
    return Pipeline([("pre", ColumnTransformer(parts)), ("model", RidgeCV(alphas=ALPHAS))])


def rf(cat: list[str], num: list[str], depth: int) -> Pipeline:
    parts = [("num", "passthrough", num)]
    if cat:
        parts.insert(0, ("cat", OneHotEncoder(categories=[["Dry", "Wet"]], handle_unknown="ignore"), cat))
    return Pipeline([("pre", ColumnTransformer(parts)), ("model", RandomForestRegressor(n_estimators=300, max_depth=depth, min_samples_leaf=2, random_state=42))])


class SeasonAverage:
    """Training mean per season type (Wet / Dry)."""

    def fit(self, X: pd.DataFrame, y: np.ndarray):
        self.means = pd.Series(y, index=X.index).groupby(X["Season"]).mean().to_dict()
        self.overall = float(np.mean(y))
        return self

    def predict(self, X: pd.DataFrame) -> np.ndarray:
        return np.array([self.means.get(s, self.overall) for s in X["Season"]], dtype=float)


class SeasonAveragePlusWeather:
    """Season-type mean plus a ridge adjustment fitted on what the season mean leaves unexplained."""

    def __init__(self, num: list[str]):
        self.num = num

    def fit(self, X: pd.DataFrame, y: np.ndarray):
        self.base = SeasonAverage().fit(X, y)
        self.adj = Pipeline([("sc", StandardScaler()), ("model", RidgeCV(alphas=ALPHAS))]).fit(X[self.num], y - self.base.predict(X))
        return self

    def predict(self, X: pd.DataFrame) -> np.ndarray:
        return self.base.predict(X) + self.adj.predict(X[self.num])


def add_lag_yield(df: pd.DataFrame, history: dict[str, float], fallback: dict[str, float]) -> pd.DataFrame:
    """The previous same-type season's average yield (known before the season starts)."""
    out = df.copy()
    lags = []
    for label in out["SEASON_LABEL"]:
        earlier = sorted((s for s in history if season_type(s) == season_type(label) and season_key(s) < season_key(label)), key=season_key)
        lags.append(history[earlier[-1]] if earlier else fallback[season_type(label)])
    out["LAG_YIELD"] = lags
    return out


# ----------------------------------------------------------------------------- LOSO

def metrics(y: np.ndarray, p: np.ndarray) -> dict[str, float]:
    return {"mae": float(mean_absolute_error(y, p)), "rmse": float(np.sqrt(mean_squared_error(y, p))), "r2": float(r2_score(y, p))}


def loso_municipal(df: pd.DataFrame, name: str, make: Callable[[], object] | None, cols: list[str], exclude: set[str] = frozenset(), lag: bool = False) -> np.ndarray:
    seasons = sorted(df["SEASON_LABEL"].unique(), key=season_key)
    y = df["AVERAGE_YIELD"].to_numpy(float)
    preds = np.zeros(len(df))
    for s in seasons:
        test = (df["SEASON_LABEL"] == s).to_numpy()
        train = (~df["SEASON_LABEL"].isin(set(exclude) | {s})).to_numpy()
        frame = df
        if lag:
            hist = season_means(df[~(df["SEASON_LABEL"] == s)])
            fb = df[train].groupby("Season")["AVERAGE_YIELD"].mean().to_dict()
            frame = add_lag_yield(df, hist, fb)
        model = make().fit(frame.loc[train, cols], y[train])
        preds[test] = model.predict(frame.loc[test, cols])
    return preds


def main() -> None:
    climate = load_climate()
    muni = load_municipal(climate)
    brgy = load_barangay()
    y_m = muni["AVERAGE_YIELD"].to_numpy(float)
    muni_history = season_means(muni)

    # ---- A. municipal level
    results_a: dict[str, dict] = {}
    preds_a: dict[str, np.ndarray] = {}

    def add_a(key: str, label: str, p: np.ndarray, kind: str):
        preds_a[key] = p
        results_a[key] = {"label": label, "kind": kind, **metrics(y_m, p)}

    add_a("B1", "5-season average (previous 5 seasons)", np.array([five_season_average(s, muni_history, False) for s in muni["SEASON_LABEL"]]), "baseline")
    add_a("B2", "5-season average (previous 5 same-type seasons)", np.array([five_season_average(s, muni_history, True) for s in muni["SEASON_LABEL"]]), "baseline")
    add_a("B3", "Training mean (LOSO)", loso_municipal(muni, "mean", lambda: type("M", (), {"fit": lambda self, X, y: setattr(self, "m", float(np.mean(y))) or self, "predict": lambda self, X: np.full(len(X), self.m)})(), ["Season"]), "baseline")
    v2_cols = ["Season", "RAINFALL", "TMAX", "TMIN", "RH", "MONTH"]
    add_a("M1", "Deployed v2 recipe: shallow RF depth 4, 6 weather features, without WS 2022/2024", loso_municipal(muni, "v2", lambda: rf(["Season"], ["RAINFALL", "TMAX", "TMIN", "RH", "MONTH"], 4), v2_cols, V2_EXCLUDED), "model")
    add_a("M2", "Shallow RF depth 3, same 6 features, all seasons", loso_municipal(muni, "rf3", lambda: rf(["Season"], ["RAINFALL", "TMAX", "TMIN", "RH", "MONTH"], 3), v2_cols), "model")
    add_a("M3", "Ridge regression, same 6 features", loso_municipal(muni, "ridge6", lambda: ridge(["Season"], ["RAINFALL", "TMAX", "TMIN", "RH", "MONTH"]), v2_cols), "model")
    add_a("M4", "Season-type average (Wet / Dry)", loso_municipal(muni, "season", SeasonAverage, ["Season"]), "model")
    add_a("M5", "Season-type average + ridge weather adjustment (planting-month rain, Tmax, Tmin, RH)", loso_municipal(muni, "season_wx", lambda: SeasonAveragePlusWeather(WX), ["Season"] + WX), "model")
    add_a("M6", "Ridge regression on growing-season weather (planting month + 3 months)", loso_municipal(muni, "ridge_gs", lambda: ridge(["Season"], GS), ["Season"] + GS), "model")
    add_a("M7", "Season-type average + ridge growing-season weather adjustment", loso_municipal(muni, "season_gs", lambda: SeasonAveragePlusWeather(GS), ["Season"] + GS), "model")
    add_a("M8", "Ridge: season + previous same-type season yield + planting-month weather", loso_municipal(muni, "lag", lambda: ridge(["Season"], ["LAG_YIELD"] + WX), ["Season", "LAG_YIELD"] + WX, lag=True), "model")
    add_a("M9", "Shallow RF depth 3 on growing-season weather", loso_municipal(muni, "rf_gs", lambda: rf(["Season"], GS, 3), ["Season"] + GS), "model")

    # ---- B. barangay level (4 seasons; the gate's independent observations are WS 2025 and DS 2025-26)
    y_b = brgy["AVERAGE_YIELD"].to_numpy(float)
    b_seasons = sorted(brgy["SEASON_LABEL"].unique(), key=season_key)
    results_b: dict[str, dict] = {}
    preds_b: dict[str, np.ndarray] = {}

    def add_b(key: str, label: str, p: np.ndarray, kind: str):
        preds_b[key] = p
        results_b[key] = {"label": label, "kind": kind, **metrics(y_b, p)}

    # Municipal season-level history (WS 2020 - WS 2025) for the 5-season averages a barangay row would otherwise get.
    add_b("BB1", "5-season average (municipal, previous 5 seasons)", np.array([five_season_average(s, muni_history, False) for s in brgy["SEASON_LABEL"]]), "baseline")
    add_b("BB2", "5-season average (municipal, previous 5 same-type seasons)", np.array([five_season_average(s, muni_history, True) for s in brgy["SEASON_LABEL"]]), "baseline")

    def per_fold(fn: Callable[[pd.DataFrame, pd.DataFrame, str], np.ndarray]) -> np.ndarray:
        out = np.zeros(len(brgy))
        for s in b_seasons:
            test = (brgy["SEASON_LABEL"] == s).to_numpy()
            out[test] = fn(brgy[~test], brgy[test], s)
        return out

    def brgy_avg(train: pd.DataFrame, test: pd.DataFrame, s: str) -> np.ndarray:
        means = train.groupby("BARANGAY")["AVERAGE_YIELD"].mean()
        return test["BARANGAY"].map(means).fillna(train["AVERAGE_YIELD"].mean()).to_numpy(float)

    def offsets(train: pd.DataFrame) -> pd.Series:
        level = train.groupby("SEASON_LABEL")["AVERAGE_YIELD"].transform("mean")
        return (train["AVERAGE_YIELD"] - level).groupby(train["BARANGAY"]).mean()

    def brgy_avg_type(train: pd.DataFrame, test: pd.DataFrame, s: str) -> np.ndarray:
        same = train[train["SEASON_LABEL"].map(season_type) == season_type(s)]
        level = same["AVERAGE_YIELD"].mean() if len(same) else train["AVERAGE_YIELD"].mean()
        return (level + test["BARANGAY"].map(offsets(train)).fillna(0.0)).to_numpy(float)

    def muni_level(make: Callable[[], object], cols: list[str], exclude: set[str] = frozenset()) -> Callable[[str], float]:
        """A municipal model's season-level prediction, fitted without the held-out season: the mean of its monthly
        predictions over the season's planting months that have weather (Jan-Mar 2026 have none yet)."""
        def level(s: str) -> float:
            train = ~muni["SEASON_LABEL"].isin(set(exclude) | {s})
            model = make().fit(muni.loc[train, cols], y_m[train.to_numpy()])
            kind = season_type(s)
            year = int(re.search(r"(20\d{2})", s).group(1))
            months = [(year, m) for m in (5, 6, 7, 8, 9)] if kind == "Wet" else [(year, 10), (year, 11), (year, 12), (year + 1, 1), (year + 1, 2), (year + 1, 3)]
            frame = pd.DataFrame([{"YEAR": yy, "MONTH": mm, "Season": kind} for yy, mm in months]).merge(climate, on=["YEAR", "MONTH"], how="inner")
            frame = add_growing_season(frame, climate)
            return float(np.mean(model.predict(frame[cols])))
        return level

    add_b("BM1", "Barangay average (its other seasons)", per_fold(brgy_avg), "model")
    add_b("BM2", "Barangay average + season-type level (barangay offset on the same-type season mean)", per_fold(brgy_avg_type), "model")
    lv_v2 = muni_level(lambda: rf(["Season"], ["RAINFALL", "TMAX", "TMIN", "RH", "MONTH"], 4), v2_cols, V2_EXCLUDED)
    lv_wx = muni_level(lambda: SeasonAveragePlusWeather(WX), ["Season"] + WX)
    lv_gs = muni_level(lambda: SeasonAveragePlusWeather(GS), ["Season"] + GS)
    cache: dict[tuple[str, str], float] = {}

    def lv(name: str, fn: Callable[[str], float], s: str) -> float:
        if (name, s) not in cache:
            cache[(name, s)] = fn(s)
        return cache[(name, s)]

    add_b("BM3", "Deployed v2 recipe, season-level (what every barangay gets today)", per_fold(lambda tr, te, s: np.full(len(te), lv("v2", lv_v2, s))), "model")
    add_b("BM4", "Deployed v2 recipe + barangay offset", per_fold(lambda tr, te, s: lv("v2", lv_v2, s) + te["BARANGAY"].map(offsets(tr)).fillna(0.0).to_numpy(float)), "model")
    add_b("BM5", "Season-type average + weather adjustment (M5) + barangay offset", per_fold(lambda tr, te, s: lv("wx", lv_wx, s) + te["BARANGAY"].map(offsets(tr)).fillna(0.0).to_numpy(float)), "model")
    add_b("BM6", "Season-type average + growing-season weather adjustment (M7) + barangay offset", per_fold(lambda tr, te, s: lv("gs", lv_gs, s) + te["BARANGAY"].map(offsets(tr)).fillna(0.0).to_numpy(float)), "model")
    add_b("BM7", "5-season average (municipal) + barangay offset", per_fold(lambda tr, te, s: five_season_average(s, muni_history, False) + te["BARANGAY"].map(offsets(tr)).fillna(0.0).to_numpy(float)), "model")

    # Gate subset: the protocol's independent hold-out seasons WS 2025 and DS 2025-26 (19 rows).
    gate_mask = brgy["SEASON_LABEL"].isin(["WS 2025", "DS 2025-26"]).to_numpy()
    for key, p in preds_b.items():
        results_b[key]["gate_subset"] = metrics(y_b[gate_mask], p[gate_mask])

    # ---- verdicts
    def passes(res: dict, base: dict[str, dict], subset: str | None = None) -> dict:
        r = res[subset] if subset else res
        bases = {k: (v[subset] if subset else v)["mae"] for k, v in base.items() if v["kind"] == "baseline" and k[-1] in "12"}
        ok = r["r2"] > 0 and all(r["mae"] < m for m in bases.values())
        return {"r2_above_0": r["r2"] > 0, "mae_below_5_season_averages": all(r["mae"] < m for m in bases.values()), "passes": ok}

    for k, r in results_a.items():
        if r["kind"] == "model":
            r["verdict"] = passes(r, results_a)
    for k, r in results_b.items():
        if r["kind"] == "model":
            r["verdict"] = passes(r, results_b)
            r["verdict_gate_subset"] = passes(r, results_b, "gate_subset")

    out = {
        "generated": "2026-12-06",
        "bar": "R2 > 0 AND MAE below BOTH 5-season averages (previous 5 seasons; previous 5 same-type seasons), held-out LOSO predictions only",
        "municipal": {"rows": len(muni), "seasons": len(muni_history), "results": results_a,
                      "per_season": {k: {s: metrics(y_m[(muni["SEASON_LABEL"] == s).to_numpy()], p[(muni["SEASON_LABEL"] == s).to_numpy()])["mae"] for s in sorted(muni_history, key=season_key)} for k, p in preds_a.items()}},
        "barangay": {"rows": len(brgy), "seasons": b_seasons, "results": results_b,
                     "predictions": [{"season": s, "barangay": b, "actual": round(a, 3), **{k: round(float(p[i]), 3) for k, p in preds_b.items()}} for i, (s, b, a) in enumerate(zip(brgy["SEASON_LABEL"], brgy["BARANGAY"], y_b))]},
    }
    JSON_PATH.write_text(json.dumps(out, indent=1), encoding="utf-8")

    def table(results: dict, gate: bool = False) -> list[str]:
        head = "| ID | Model | MAE | RMSE | R² | Passes |" + (" Gate seasons (19 rows) MAE / RMSE / R² |" if gate else "")
        lines = [head, "|---|---|---:|---:|---:|---|" + ("---|" if gate else "")]
        for k, r in results.items():
            mark = "baseline" if r["kind"] == "baseline" else ("**yes**" if r["verdict"]["passes"] else "no")
            row = f"| {k} | {r['label']} | {r['mae']:.4f} | {r['rmse']:.4f} | {r['r2']:.4f} | {mark} |"
            if gate:
                g = r["gate_subset"]
                row += f" {g['mae']:.4f} / {g['rmse']:.4f} / {g['r2']:.4f} |"
            lines.append(row)
        return lines

    md = ["# Rice-yield model search (leave-one-season-out), 2026-12-06", "",
          "Owner decision for TC-ACC-001 (option B): try simpler models that suit small data, scored on held-out seasons only.", "",
          "**Passing bar (not lowered):** R² > 0 **and** a lower MAE than the 5-season average, read strictly: below **both** the",
          "previous-5-seasons average and the previous-5-same-type-seasons average.", "",
          f"## A. Municipal monthly rows ({len(muni)} rows, {len(muni_history)} seasons, LOSO)", ""] + table(results_a) + [
          "", f"## B. Barangay season rows ({len(brgy)} rows, {len(b_seasons)} seasons: {', '.join(b_seasons)}; LOSO)", "",
          "Barangay averages and offsets are learned only from the other seasons. The last column scores the gate protocol's",
          "independent hold-out seasons alone (WS 2025, DS 2025-26).", ""] + table(results_b, gate=True) + ["",
          "Generated by `research/yield_model_search_2026_12_06.py`; full numbers and per-row predictions in `research/yield_model_search_2026_12_06.json`."]
    REPORT_PATH.write_text("\n".join(md) + "\n", encoding="utf-8")
    print("\n".join(md))


if __name__ == "__main__":
    main()
