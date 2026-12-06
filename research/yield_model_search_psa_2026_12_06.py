"""Rice-yield model search with public PSA data, 2026-12-06 (TC-ACC-001, owner request step 2).

Data (provenance in research/data/SOURCES.md):
  - PSA OpenSTAT palay production and area harvested, Batangas, by ecosystem and semester, 1987-2026
  - Open-Meteo ERA5 daily weather at the Ambulong station point, 1987-2026 (monthly sums / means)
  - Lian MAO records already in the repository (municipal monthly summary, barangay workbook)

Rules fixed before running (not changed after seeing results):
  1. Leave-one-season-out (LOSO): a season is predicted by a model fitted without that season. All ecosystems of the
     held-out season are left out together (they share the season's weather and shocks).
  2. Passing bar (owner, not lowered): R^2 > 0 AND MAE below BOTH 5-season averages (previous 5 seasons; previous 5
     same-type seasons), computed from held-out predictions only.
  3. A model is fit for deployment in iClimate only if it passes rule 2 on Lian's own held-out seasons too (the
     estimates the gate releases are for Lian farms and barangays). Province-level success alone is not enough.
  4. Weather over the growing season is the observed (ERA5) weather: a "perfect forecast" test. The column
     "before planting" says whether a model needs only inputs known before the season starts.
  5. Every model is reported.
Outputs: docs/model/model-search-psa-2026-12-06.md, research/yield_model_search_psa_2026_12_06.json
"""

from __future__ import annotations

import json
import re
import sys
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

sys.path.insert(0, str(Path(__file__).resolve().parent))
import yield_model_search_2026_12_06 as lian  # noqa: E402  (Lian loaders and the same baselines)

ROOT = Path(__file__).resolve().parent.parent
PSA_DIR = ROOT / "research" / "data" / "psa"
ERA5 = ROOT / "research" / "data" / "open-meteo" / "era5_daily_ambulong_1987_2026.json"
REPORT = ROOT / "docs" / "model" / "model-search-psa-2026-12-06.md"
OUT = ROOT / "research" / "yield_model_search_psa_2026_12_06.json"
ALPHAS = (0.1, 0.3, 1.0, 3.0, 10.0, 30.0, 100.0, 300.0)
WX = ["RAIN_GS", "RAIN_MAX", "RAIN_PLANT", "TMAX_GS", "TMIN_GS", "RH_GS"]
SERIES = ["Irrigated Palay", "Rainfed Palay", "Palay"]


# ----------------------------------------------------------------------------- data

def era5_monthly() -> pd.DataFrame:
    d = json.loads(ERA5.read_text(encoding="utf-8"))["daily"]
    df = pd.DataFrame(d)
    df["time"] = pd.to_datetime(df["time"])
    df["YEAR"], df["MONTH"] = df["time"].dt.year, df["time"].dt.month
    return df.groupby(["YEAR", "MONTH"]).agg(RAINFALL=("precipitation_sum", "sum"), TMAX=("temperature_2m_max", "mean"),
                                             TMIN=("temperature_2m_min", "mean"), RH=("relative_humidity_2m_mean", "mean")).reset_index()


def season_months(label: str) -> list[tuple[int, int]]:
    """Growing season: WS Y = May-Oct Y; DS Y-(Y+1) = Nov Y - Apr Y+1."""
    year = int(re.search(r"(\d{4})", label).group(1))
    if label.startswith("WS"):
        return [(year, m) for m in range(5, 11)]
    return [(year, 11), (year, 12)] + [(year + 1, m) for m in range(1, 5)]


def season_weather(label: str, monthly: dict) -> dict | None:
    months = season_months(label)
    if any(m not in monthly for m in months):
        return None
    rows = [monthly[m] for m in months]
    return {"RAIN_GS": sum(r["RAINFALL"] for r in rows), "RAIN_MAX": max(r["RAINFALL"] for r in rows),
            "RAIN_PLANT": rows[0]["RAINFALL"] + rows[1]["RAINFALL"], "TMAX_GS": float(np.mean([r["TMAX"] for r in rows])),
            "TMIN_GS": float(np.mean([r["TMIN"] for r in rows])), "RH_GS": float(np.mean([r["RH"] for r in rows]))}


def psa_long(path: Path) -> pd.DataFrame:
    df = pd.read_csv(path, encoding="latin-1")
    long = df.melt(id_vars=["Ecosystem/Croptype", "Geolocation"], var_name="period", value_name="v")
    long[["year", "per"]] = long["period"].str.extract(r"(\d{4}) (.+)")
    long["v"] = pd.to_numeric(long["v"], errors="coerce")
    return long


def load_psa(monthly: dict) -> pd.DataFrame:
    p = psa_long(PSA_DIR / "batangas_palay_production_1987_2026.csv")
    a = psa_long(PSA_DIR / "batangas_palay_area_harvested_1987_2026.csv")
    m = p.merge(a, on=["Ecosystem/Croptype", "Geolocation", "year", "per"], suffixes=("_t", "_ha"))
    m = m[m["per"].isin(["Semester 1", "Semester 2"])].copy()
    m["year"] = m["year"].astype(int)
    # Semester 2 of Y = WS Y; Semester 1 of Y = DS (Y-1)-Y.
    m["SEASON_LABEL"] = np.where(m["per"] == "Semester 2", "WS " + m["year"].astype(str),
                                 "DS " + (m["year"] - 1).astype(str) + "-" + m["year"].astype(str).str[2:])
    m["AVERAGE_YIELD"] = m["v_t"] / m["v_ha"]
    m = m.rename(columns={"Ecosystem/Croptype": "ECO"})[["ECO", "SEASON_LABEL", "AVERAGE_YIELD", "v_t", "v_ha"]]
    m = m.dropna(subset=["AVERAGE_YIELD"])
    wx = {s: season_weather(s, monthly) for s in m["SEASON_LABEL"].unique()}
    m = m[m["SEASON_LABEL"].map(lambda s: wx[s] is not None)].copy()   # DS 1986-87 has no weather for Nov-Dec 1986
    for col in WX:
        m[col] = m["SEASON_LABEL"].map(lambda s: wx[s][col])
    m["Season"] = m["SEASON_LABEL"].map(lian.season_type)
    m["YEAR"] = m["SEASON_LABEL"].map(lambda s: int(re.search(r"(\d{4})", s).group(1)))
    return m.sort_values(["ECO", "SEASON_LABEL"], key=lambda c: c.map(lian.season_key) if c.name == "SEASON_LABEL" else c).reset_index(drop=True)


# ----------------------------------------------------------------------------- models

def ridge(cat: list[str], num: list[str]) -> Pipeline:
    parts = [("num", StandardScaler(), num)]
    if cat:
        parts.insert(0, ("cat", OneHotEncoder(handle_unknown="ignore"), cat))
    return Pipeline([("pre", ColumnTransformer(parts)), ("model", RidgeCV(alphas=ALPHAS))])


def rf(cat: list[str], num: list[str]) -> Pipeline:
    parts = [("num", "passthrough", num)]
    if cat:
        parts.insert(0, ("cat", OneHotEncoder(handle_unknown="ignore"), cat))
    return Pipeline([("pre", ColumnTransformer(parts)), ("model", RandomForestRegressor(n_estimators=300, max_depth=3, min_samples_leaf=3, random_state=42))])


class SeasonAvg:
    def fit(self, X, y):
        self.m = pd.Series(y, index=X.index).groupby(X["Season"]).mean().to_dict()
        self.o = float(np.mean(y))
        return self

    def predict(self, X):
        return np.array([self.m.get(s, self.o) for s in X["Season"]], float)


class SameTypeRecent:
    """Average of the last N same-type seasons in the training data (a longer historical average)."""

    def __init__(self, n: int):
        self.n = n

    def fit(self, X, y):
        self.hist = pd.DataFrame({"Season": X["Season"].values, "YEAR": X["YEAR"].values, "y": y})
        return self

    def predict(self, X):
        out = []
        for s, yr in zip(X["Season"], X["YEAR"]):
            h = self.hist[(self.hist["Season"] == s)].copy()
            h["d"] = (h["YEAR"] - yr).abs()
            before = h[h["YEAR"] < yr].sort_values("YEAR").tail(self.n)
            use = before if len(before) else h.sort_values("d").head(self.n)
            out.append(float(use["y"].mean()))
        return np.array(out)


def add_lag(df: pd.DataFrame, hist: pd.DataFrame) -> pd.DataFrame:
    """Previous same-type season's yield of the same series, from `hist` (which never holds the held-out season)."""
    out = df.copy()
    lags = []
    for eco, label in zip(out["ECO"], out["SEASON_LABEL"]):
        h = hist[(hist["ECO"] == eco) & (hist["Season"] == lian.season_type(label))]
        h = h[h["SEASON_LABEL"].map(lian.season_key) < lian.season_key(label)]
        if len(h):
            lags.append(float(h.loc[h["SEASON_LABEL"].map(lian.season_key).idxmax(), "AVERAGE_YIELD"]))
        else:
            lags.append(float(hist[(hist["ECO"] == eco) & (hist["Season"] == lian.season_type(label))]["AVERAGE_YIELD"].mean()))
    out["LAG"] = lags
    return out


MODELS: list[tuple[str, str, bool, bool, Callable[[], object], list[str]]] = [
    # key, label, before planting?, pooled across ecosystems?, builder, columns
    ("P1", "Season-type average", True, False, SeasonAvg, ["Season"]),
    ("P2", "10-season same-type average", True, False, lambda: SameTypeRecent(10), ["Season", "YEAR"]),
    ("P3", "Ridge: season type + year trend", True, False, lambda: ridge(["Season"], ["YEAR"]), ["Season", "YEAR"]),
    ("P4", "Ridge: season type + previous same-type yield", True, False, lambda: ridge(["Season"], ["LAG"]), ["Season", "LAG"]),
    ("P5", "Ridge: season type + year trend + growing-season weather", False, False, lambda: ridge(["Season"], ["YEAR"] + WX), ["Season", "YEAR"] + WX),
    ("P6", "Ridge: season type + previous yield + year trend + weather", False, False, lambda: ridge(["Season"], ["LAG", "YEAR"] + WX), ["Season", "LAG", "YEAR"] + WX),
    ("P7", "Shallow RF (depth 3): season type + year + weather", False, False, lambda: rf(["Season"], ["YEAR"] + WX), ["Season", "YEAR"] + WX),
    ("P8", "Ridge pooled over irrigated + rainfed: ecosystem + season type + year + weather", False, True, lambda: ridge(["ECO", "Season"], ["YEAR"] + WX), ["ECO", "Season", "YEAR"] + WX),
    ("P9", "Ridge: season type + year trend, last 15 years only", True, False, lambda: ridge(["Season"], ["YEAR"]), ["Season", "YEAR"]),
]


def metrics(y, p) -> dict:
    return {"mae": float(mean_absolute_error(y, p)), "rmse": float(np.sqrt(mean_squared_error(y, p))), "r2": float(r2_score(y, p)), "n": int(len(y))}


def loso(df: pd.DataFrame, key: str, builder, cols: list[str], pooled: bool) -> np.ndarray:
    preds = np.full(len(df), np.nan)
    seasons = df["SEASON_LABEL"].unique()
    for s in seasons:
        test = (df["SEASON_LABEL"] == s).to_numpy()
        train_all = df[~test]
        frame = add_lag(df, train_all) if "LAG" in cols else df
        if key == "P9":
            year = int(re.search(r"(\d{4})", s).group(1))
            train_all = train_all[(train_all["YEAR"] >= year - 15) & (train_all["YEAR"] <= year + 15)]
        groups = [None] if pooled else df["ECO"].unique()
        for eco in groups:
            tr = frame.loc[train_all.index] if eco is None else frame.loc[train_all.index][frame.loc[train_all.index, "ECO"] == eco]
            te_mask = test & ((df["ECO"] == eco).to_numpy() if eco is not None else (df["ECO"] != "Palay").to_numpy())
            if pooled:
                tr = tr[tr["ECO"] != "Palay"]
            if te_mask.sum() == 0 or len(tr) < 4:
                continue
            model = builder().fit(tr[cols], tr["AVERAGE_YIELD"].to_numpy(float))
            preds[te_mask] = model.predict(frame.loc[te_mask, cols])
    return preds


def baselines(df: pd.DataFrame) -> tuple[np.ndarray, np.ndarray]:
    b1 = np.zeros(len(df))
    b2 = np.zeros(len(df))
    for eco in df["ECO"].unique():
        mask = (df["ECO"] == eco).to_numpy()
        hist = df[mask].set_index("SEASON_LABEL")["AVERAGE_YIELD"].to_dict()
        b1[mask] = [lian.five_season_average(s, hist, False) for s in df.loc[mask, "SEASON_LABEL"]]
        b2[mask] = [lian.five_season_average(s, hist, True) for s in df.loc[mask, "SEASON_LABEL"]]
    return b1, b2


def passes(r: dict, b1: dict, b2: dict) -> bool:
    return r["r2"] > 0 and r["mae"] < b1["mae"] and r["mae"] < b2["mae"]


# ----------------------------------------------------------------------------- Lian transfer

def lian_transfer(psa: pd.DataFrame, series: str, key: str, builder, cols: list[str]) -> dict:
    """Train on PSA `series` without the held-out season, predict that season's Batangas yield, then add Lian's own
    level offset (Lian minus Batangas, from the OTHER seasons) and, for barangay rows, the barangay offset."""
    climate = lian.load_climate()
    muni = lian.load_municipal(climate)
    brgy = lian.load_barangay()
    sub = psa[psa["ECO"] == series].reset_index(drop=True)
    by_season = sub.set_index("SEASON_LABEL")

    def batangas_pred(s: str) -> float:
        train = sub[sub["SEASON_LABEL"] != s]
        frame = add_lag(sub, train) if "LAG" in cols else sub
        if key == "P9":
            year = int(re.search(r"(\d{4})", s).group(1))
            train = train[(train["YEAR"] >= year - 15) & (train["YEAR"] <= year + 15)]
        model = builder().fit(frame.loc[train.index, cols], train["AVERAGE_YIELD"].to_numpy(float))
        return float(model.predict(frame[frame["SEASON_LABEL"] == s][cols])[0])

    muni_season = muni.groupby("SEASON_LABEL").apply(lambda g: np.average(g["AVERAGE_YIELD"], weights=g["Area"]), include_groups=False).to_dict()
    # Municipal monthly rows: one season-level value per row, scored on the same 60 rows as before.
    p_muni = np.zeros(len(muni))
    for s in muni["SEASON_LABEL"].unique():
        others = [o for o in muni_season if o != s and o in by_season.index]
        offset = float(np.mean([muni_season[o] - by_season.loc[o, "AVERAGE_YIELD"] for o in others]))
        p_muni[(muni["SEASON_LABEL"] == s).to_numpy()] = batangas_pred(s) + offset
    # Barangay rows.
    brgy_level = brgy.groupby("SEASON_LABEL")["AVERAGE_YIELD"].mean().to_dict()
    p_b = np.zeros(len(brgy))
    for s in brgy["SEASON_LABEL"].unique():
        test = (brgy["SEASON_LABEL"] == s).to_numpy()
        train = brgy[~test]
        others = [o for o in brgy_level if o != s and o in by_season.index]
        offset = float(np.mean([brgy_level[o] - by_season.loc[o, "AVERAGE_YIELD"] for o in others]))
        lvl = train.groupby("SEASON_LABEL")["AVERAGE_YIELD"].transform("mean")
        b_off = (train["AVERAGE_YIELD"] - lvl).groupby(train["BARANGAY"]).mean()
        p_b[test] = batangas_pred(s) + offset + brgy.loc[test, "BARANGAY"].map(b_off).fillna(0.0).to_numpy(float)
    y_m = muni["AVERAGE_YIELD"].to_numpy(float)
    y_b = brgy["AVERAGE_YIELD"].to_numpy(float)
    hist = lian.season_means(muni)
    m_b1 = np.array([lian.five_season_average(s, hist, False) for s in muni["SEASON_LABEL"]])
    m_b2 = np.array([lian.five_season_average(s, hist, True) for s in muni["SEASON_LABEL"]])
    b_b1 = np.array([lian.five_season_average(s, hist, False) for s in brgy["SEASON_LABEL"]])
    b_b2 = np.array([lian.five_season_average(s, hist, True) for s in brgy["SEASON_LABEL"]])
    rm, rb = metrics(y_m, p_muni), metrics(y_b, p_b)
    return {"municipal": {**rm, "passes": passes(rm, metrics(y_m, m_b1), metrics(y_m, m_b2))},
            "barangay": {**rb, "passes": passes(rb, metrics(y_b, b_b1), metrics(y_b, b_b2))}}


def main() -> None:
    monthly_df = era5_monthly()
    monthly = {(int(r.YEAR), int(r.MONTH)): {"RAINFALL": r.RAINFALL, "TMAX": r.TMAX, "TMIN": r.TMIN, "RH": r.RH} for r in monthly_df.itertuples()}
    psa = load_psa(monthly)
    y = psa["AVERAGE_YIELD"].to_numpy(float)
    b1, b2 = baselines(psa)

    results: dict = {}
    for key, label, before, pooled, builder, cols in MODELS:
        p = loso(psa, key, builder, cols, pooled)
        per = {}
        for eco in SERIES:
            mask = (psa["ECO"] == eco).to_numpy() & ~np.isnan(p)
            if mask.sum() == 0:
                continue
            r = metrics(y[mask], p[mask])
            rb1, rb2 = metrics(y[mask], b1[mask]), metrics(y[mask], b2[mask])
            per[eco] = {**r, "passes": passes(r, rb1, rb2), "seasons": int(psa.loc[mask, "SEASON_LABEL"].nunique())}
        results[key] = {"label": label, "before_planting": before, "pooled": pooled, "series": per}
    base = {}
    for eco in SERIES:
        mask = (psa["ECO"] == eco).to_numpy()
        base[eco] = {"B1": metrics(y[mask], b1[mask]), "B2": metrics(y[mask], b2[mask]), "seasons": int(psa.loc[mask, "SEASON_LABEL"].nunique())}

    # Lian transfer for every model that is not pooled, on the two series that fit Lian (all palay, irrigated).
    transfer = {}
    for key, label, before, pooled, builder, cols in MODELS:
        if pooled:
            continue
        for series in ("Palay", "Irrigated Palay"):
            transfer[f"{key}|{series}"] = {"label": label, "series": series, **lian_transfer(psa, series, key, builder, cols)}

    OUT.write_text(json.dumps({"generated": "2026-12-06", "psa_rows": len(psa), "psa_seasons": int(psa["SEASON_LABEL"].nunique()),
                               "baselines": base, "results": results, "lian_transfer": transfer}, indent=1), encoding="utf-8")

    lines = ["# Rice-yield model search with PSA Batangas data (leave-one-season-out), 2026-12-06", "",
             f"PSA OpenSTAT palay, Batangas, by ecosystem and semester ({psa['SEASON_LABEL'].nunique()} seasons, "
             f"{psa['SEASON_LABEL'].iloc[0] if False else min(psa['SEASON_LABEL'], key=lian.season_key)} – {max(psa['SEASON_LABEL'], key=lian.season_key)}), "
             "joined with ERA5 growing-season weather. Sources: `research/data/SOURCES.md`.", "",
             "**Bar (not lowered):** R² > 0 and MAE below both 5-season averages, held-out seasons only. **Deployable** only if the",
             "model also passes on Lian's own held-out seasons (section B).", "",
             "## A. Batangas (PSA) level", "", "| Series | Model | Before planting? | Seasons | MAE | RMSE | R² | Passes |", "|---|---|---|---:|---:|---:|---:|---|"]
    for eco in SERIES:
        lines.append(f"| {eco} | *5-season average* | yes | {base[eco]['seasons']} | {base[eco]['B1']['mae']:.4f} | {base[eco]['B1']['rmse']:.4f} | {base[eco]['B1']['r2']:.4f} | baseline |")
        lines.append(f"| {eco} | *5-season average, same type* | yes | {base[eco]['seasons']} | {base[eco]['B2']['mae']:.4f} | {base[eco]['B2']['rmse']:.4f} | {base[eco]['B2']['r2']:.4f} | baseline |")
        for key, r in results.items():
            if eco in r["series"]:
                s = r["series"][eco]
                lines.append(f"| {eco} | {key} {r['label']} | {'yes' if r['before_planting'] else 'no (season weather)'} | {s['seasons']} | {s['mae']:.4f} | {s['rmse']:.4f} | {s['r2']:.4f} | {'**yes**' if s['passes'] else 'no'} |")
    lines += ["", "## B. Lian held-out seasons (Batangas model + Lian level offset learned from the other seasons)", "",
              "| Model | PSA series | Lian municipal (60 rows, 11 seasons) MAE / RMSE / R² | Passes | Lian barangays (38 rows, 4 seasons) MAE / RMSE / R² | Passes |", "|---|---|---|---|---|---|"]
    for k, t in transfer.items():
        m, b = t["municipal"], t["barangay"]
        lines.append(f"| {k.split('|')[0]} {t['label']} | {t['series']} | {m['mae']:.4f} / {m['rmse']:.4f} / {m['r2']:.4f} | {'**yes**' if m['passes'] else 'no'} | {b['mae']:.4f} / {b['rmse']:.4f} / {b['r2']:.4f} | {'**yes**' if b['passes'] else 'no'} |")
    lines += ["", "Generated by `research/yield_model_search_psa_2026_12_06.py`."]
    REPORT.write_text("\n".join(lines) + "\n", encoding="utf-8")
    print("\n".join(lines))


if __name__ == "__main__":
    main()
