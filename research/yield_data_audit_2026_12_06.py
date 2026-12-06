"""Audit of the rice-yield data and of the leave-one-season-out evaluation (TC-ACC-001, 2026-12-06).

Read-only: prints findings; changes no data, model or setting.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

import numpy as np
import pandas as pd

sys.path.insert(0, str(Path(__file__).resolve().parent))
import yield_model_search_2026_12_06 as search  # noqa: E402

ROOT = Path(__file__).resolve().parent.parent
SUMMARY = ROOT / "database" / "seeders" / "data" / "mao-planting-summary-2020-2025.csv"


def main() -> None:
    climate = search.load_climate()
    raw = pd.read_csv(search.MUNI_PATH)
    summary = pd.read_csv(SUMMARY)
    brgy = search.load_barangay()
    text = search.BRGY_SOURCE.read_text(encoding="utf-8")
    pattern = re.compile(r"\['(WS|DS)', (\d{4}), '([^']+)', '([^']+)', (null|[\d.]+), (null|[\d.]+), (null|[\d.]+), '[^']*', \d+\]")
    brgy_raw = pd.DataFrame(pattern.findall(text), columns=["kind", "year", "label", "barangay", "area", "yield", "production"])

    print("== 1. Units ==")
    s = summary.copy()
    s["calc"] = s["production_t"] / s["area_ha"]
    s["diff"] = (s["calc"] - s["avg_yield"]).abs()
    print(f"municipal summary: {len(s)} rows; |production/area - avg_yield| max {s['diff'].max():.3f} t/ha; yield range {s['avg_yield'].min()}-{s['avg_yield'].max()}")
    print(s.loc[s["diff"] > 0.05, ["season_label", "month", "area_ha", "production_t", "avg_yield", "calc"]].to_string() or "  none off by > 0.05")
    b = brgy_raw[brgy_raw["yield"] != "null"].astype({"area": float, "yield": float, "production": float})
    b["calc"] = b["production"] / b["area"]
    b["diff"] = (b["calc"] - b["yield"]).abs()
    print(f"barangay workbook: {len(b)} rows with a yield; |production/area - yield| max {b['diff'].max():.3f}; yield range {b['yield'].min():.2f}-{b['yield'].max():.2f}")
    print(b.loc[b["diff"] > 0.05, ["label", "barangay", "area", "production", "yield", "calc"]].to_string() or "  none off by > 0.05")

    print("\n== 2. Training file vs MAO summary (same rows?) ==")
    raw["ym"] = raw["YEAR"].astype(str) + "-" + raw["MONTH"].astype(int).map("{:02d}".format)
    m = raw.merge(summary, left_on="ym", right_on="month", how="outer", indicator=True)
    print(m["_merge"].value_counts().to_string())
    both = m[m["_merge"] == "both"]
    print(f"yield differs in {(abs(both['AVERAGE_YIELD'] - both['avg_yield']) > 0.005).sum()} rows; area differs in {(abs(both['Area'] - both['area_ha']) > 0.005).sum()} rows; season label differs in {(both['SEASON_LABEL'] != both['season_label']).sum()} rows")
    rc = raw.merge(climate, on=["YEAR", "MONTH"], how="left", suffixes=("", "_clim"))
    print(f"RAINFALL in training file vs Ambulong file: differs in {(abs(rc['RAINFALL'] - rc['RAINFALL_clim']) > 0.05).sum()} of {len(rc)} rows")
    for col in ["Rainfall_6M", "Temp_6M", "Seasonal_Rainfall", "Seasonal_Temp"]:
        neg = (raw[col] < 0).sum()
        print(f"  {col}: {neg} negative values (min {raw[col].min():.2f})")

    print("\n== 3. Duplicates ==")
    print(f"municipal exact duplicate rows: {summary.duplicated().sum()}; duplicate months: {summary['month'].duplicated().sum()}")
    key = ["season_label", "area_ha", "avg_yield"]
    print(f"municipal rows sharing (season, area, yield): {summary.duplicated(key, keep=False).sum()}")
    print(summary[summary.duplicated(["area_ha", "avg_yield"], keep=False)].to_string() if summary.duplicated(["area_ha", "avg_yield"], keep=False).any() else "  no repeated (area, yield) pairs")
    print(f"barangay duplicate (barangay, season): {brgy.duplicated(['BARANGAY', 'SEASON_LABEL']).sum()}")
    rep = brgy[brgy.duplicated(["AREA", "AVERAGE_YIELD"], keep=False)]
    print(rep.to_string() if len(rep) else "  no repeated (area, yield) pairs")
    seasons_by_brgy = brgy.groupby("BARANGAY")["SEASON_LABEL"].count()
    print(f"seasons per barangay: {seasons_by_brgy.to_dict()}")

    print("\n== 4. Levels: municipal season totals vs sum of barangays ==")
    tot = summary.groupby("season_label").agg(area=("area_ha", "sum"), prod=("production_t", "sum"))
    tot["yield"] = tot["prod"] / tot["area"]
    bt = b.assign(season=b["label"].str.replace("DS 2024-2025", "DS 2024-25").str.replace("DS 2025-2026", "DS 2025-26")).groupby("season").agg(area=("area", "sum"), prod=("production", "sum"), n=("barangay", "count"))
    bt["yield"] = bt["prod"] / bt["area"]
    for season in ["WS 2024", "DS 2024-25", "WS 2025", "DS 2025-26"]:
        mu = tot.loc[season] if season in tot.index else None
        br = bt.loc[season]
        mtxt = f"municipal {mu['area']:.1f} ha, {mu['prod']:.1f} t, {mu['yield']:.2f} t/ha" if mu is not None else "municipal: not in summary"
        print(f"  {season}: {mtxt} | barangays ({int(br['n'])}) {br['area']:.1f} ha, {br['prod']:.1f} t, {br['yield']:.2f} t/ha")
    print("municipal season yields (area-weighted):")
    print(tot["yield"].round(2).to_string())

    print("\n== 5. Independent seasons and records ==")
    print(f"municipal: {summary['season_label'].nunique()} seasons, {len(summary)} monthly rows; per type: {summary.groupby('season')['season_label'].nunique().to_dict()}")
    print(f"barangay: {brgy['SEASON_LABEL'].nunique()} seasons, {len(brgy)} rows, {brgy['BARANGAY'].nunique()} barangays")
    print("farm type (irrigated / rainfed): neither file records it (no column), so 0 farm-typed harvest records")
    print("monthly rows per season (area-weighted cohort size):")
    print(summary.groupby("season_label").agg(rows=("month", "count"), min_area=("area_ha", "min"), max_area=("area_ha", "max")).to_string())


if __name__ == "__main__":
    main()
