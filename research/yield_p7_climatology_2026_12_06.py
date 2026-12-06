"""P7 without knowing the season's weather, 2026-12-06.

P7 passed on Lian using the OBSERVED weather of the held-out season ("perfect forecast"). Before planting, the app does
not know that weather. This scores the same P7 (seed 42, same LOSO, same bar) when the held-out season's weather is
replaced by the average weather of the same season type in the training seasons (climatology: no forecast skill).
The truth for the app lies between this and the perfect-forecast result, depending on how good the season forecast is.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parent))
import yield_model_search_2026_12_06 as lian  # noqa: E402
import yield_model_search_psa_2026_12_06 as ps  # noqa: E402

COLS = ["Season", "YEAR"] + ps.WX


def main() -> None:
    monthly_df = ps.era5_monthly()
    monthly = {(int(r.YEAR), int(r.MONTH)): {"RAINFALL": r.RAINFALL, "TMAX": r.TMAX, "TMIN": r.TMIN, "RH": r.RH} for r in monthly_df.itertuples()}
    psa = ps.load_psa(monthly)
    sub = psa[psa["ECO"] == "Palay"].reset_index(drop=True)
    by_season = sub.set_index("SEASON_LABEL")

    def pred(s: str) -> float:
        train = sub[sub["SEASON_LABEL"] != s]
        model = ps.rf(["Season"], ["YEAR"] + ps.WX).fit(train[COLS], train["AVERAGE_YIELD"].to_numpy(float))
        row = sub[sub["SEASON_LABEL"] == s][COLS].copy()
        same = train[train["Season"] == lian.season_type(s)]
        for col in ps.WX:
            row[col] = same[col].mean()   # climatology from the training seasons only
        return float(model.predict(row)[0])

    climate = lian.load_climate()
    muni = lian.load_municipal(climate)
    brgy = lian.load_barangay()
    muni_season = muni.groupby("SEASON_LABEL").apply(lambda g: np.average(g["AVERAGE_YIELD"], weights=g["Area"]), include_groups=False).to_dict()
    p_m = np.zeros(len(muni))
    for s in muni["SEASON_LABEL"].unique():
        others = [o for o in muni_season if o != s and o in by_season.index]
        p_m[(muni["SEASON_LABEL"] == s).to_numpy()] = pred(s) + float(np.mean([muni_season[o] - by_season.loc[o, "AVERAGE_YIELD"] for o in others]))
    level = brgy.groupby("SEASON_LABEL")["AVERAGE_YIELD"].mean().to_dict()
    p_b = np.zeros(len(brgy))
    for s in brgy["SEASON_LABEL"].unique():
        test = (brgy["SEASON_LABEL"] == s).to_numpy()
        train = brgy[~test]
        others = [o for o in level if o != s and o in by_season.index]
        lvl = train.groupby("SEASON_LABEL")["AVERAGE_YIELD"].transform("mean")
        off = (train["AVERAGE_YIELD"] - lvl).groupby(train["BARANGAY"]).mean()
        p_b[test] = pred(s) + float(np.mean([level[o] - by_season.loc[o, "AVERAGE_YIELD"] for o in others])) + brgy.loc[test, "BARANGAY"].map(off).fillna(0.0).to_numpy(float)
    hist = lian.season_means(muni)
    for name, df, p in (("municipal", muni, p_m), ("barangay", brgy, p_b)):
        y = df["AVERAGE_YIELD"].to_numpy(float)
        r = ps.metrics(y, p)
        b1 = ps.metrics(y, np.array([lian.five_season_average(s, hist, False) for s in df["SEASON_LABEL"]]))
        b2 = ps.metrics(y, np.array([lian.five_season_average(s, hist, True) for s in df["SEASON_LABEL"]]))
        print(f"P7 with climatology weather, Lian {name}: MAE {r['mae']:.4f} RMSE {r['rmse']:.4f} R2 {r['r2']:+.4f} -> {'PASS' if ps.passes(r, b1, b2) else 'fail'} "
              f"(baselines MAE {b1['mae']:.4f} / {b2['mae']:.4f})")


if __name__ == "__main__":
    main()
