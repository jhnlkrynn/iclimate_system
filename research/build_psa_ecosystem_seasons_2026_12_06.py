"""Builds the app's copy of the PSA Batangas palay yields by ecosystem and season, 2026-12-06.

Input: the PSA OpenSTAT downloads in research/data/psa/ (see research/data/SOURCES.md).
Output: storage/datasets/external/psa-batangas-palay-ecosystem-seasons.csv, read by
App\\Services\\Prediction\\PsaFarmTypeRatio for the baseline estimate's farm-type adjustment (adviser-approved
fallback, 2026-12-06). Yield = production (t) / area harvested (ha) of each ecosystem in each semester.
Semester 2 of year Y = Wet season Y; Semester 1 of year Y = Dry season (Y-1)-Y.
"""

from __future__ import annotations

import sys
from pathlib import Path

import numpy as np
import pandas as pd

sys.path.insert(0, str(Path(__file__).resolve().parent))
import yield_model_search_psa_2026_12_06 as ps  # noqa: E402

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "storage" / "datasets" / "external" / "psa-batangas-palay-ecosystem-seasons.csv"
ECO = {"Irrigated Palay": "irrigated", "Rainfed Palay": "rainfed", "Palay": "all"}


def main() -> None:
    p = ps.psa_long(ps.PSA_DIR / "batangas_palay_production_1987_2026.csv")
    a = ps.psa_long(ps.PSA_DIR / "batangas_palay_area_harvested_1987_2026.csv")
    m = p.merge(a, on=["Ecosystem/Croptype", "Geolocation", "year", "per"], suffixes=("_t", "_ha"))
    m = m[m["per"].isin(["Semester 1", "Semester 2"])].copy()
    m["year"] = m["year"].astype(int)
    m["season"] = np.where(m["per"] == "Semester 2", "Wet", "Dry")
    m["start_year"] = np.where(m["per"] == "Semester 2", m["year"], m["year"] - 1)
    m["eco"] = m["Ecosystem/Croptype"].map(ECO)
    m = m.dropna(subset=["eco"])
    m["t_ha"] = m["v_t"] / m["v_ha"]
    wide = m.pivot_table(index=["season", "start_year"], columns="eco", values="t_ha", aggfunc="first").reset_index()
    wide["label"] = np.where(wide["season"] == "Wet", "WS " + wide["start_year"].astype(str),
                             "DS " + wide["start_year"].astype(str) + "-" + (wide["start_year"] + 1).astype(str).str[2:])
    wide = wide.sort_values(["start_year", "season"], ascending=[True, False])
    out = wide[["label", "season", "start_year", "irrigated", "rainfed", "all"]].rename(
        columns={"irrigated": "irrigated_t_ha", "rainfed": "rainfed_t_ha", "all": "all_palay_t_ha"})
    OUT.parent.mkdir(parents=True, exist_ok=True)
    with OUT.open("w", encoding="utf-8", newline="\n") as fh:
        fh.write("# PSA OpenSTAT, Batangas palay by ecosystem and semester (tables 2E4EVCP0 production, 2E4EAHC0 area harvested), "
                 "downloaded 2026-12-06; yield = production / area harvested. Source details: research/data/SOURCES.md\n")
        out.to_csv(fh, index=False, float_format="%.4f", lineterminator="\n")
    print(f"wrote {len(out)} seasons to {OUT.relative_to(ROOT)}")
    print(out.tail(12).to_string(index=False))


if __name__ == "__main__":
    main()
