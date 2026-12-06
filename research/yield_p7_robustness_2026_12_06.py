"""Robustness of the one PSA model that passed on Lian (P7: shallow RF on season type + year + growing-season
weather, trained on PSA Batangas all-palay), 2026-12-06.

Same LOSO evaluation and the same bar; only the random forest's random seed changes (0-19). A pass that depends on
one seed is not a reliable pass. Also scores the gate protocol's 19 independent observations (WS 2025, DS 2025-26).
"""

from __future__ import annotations

import json
import sys
from pathlib import Path

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parent))
import yield_model_search_psa_2026_12_06 as psa_search  # noqa: E402
from sklearn.compose import ColumnTransformer  # noqa: E402
from sklearn.ensemble import RandomForestRegressor  # noqa: E402
from sklearn.pipeline import Pipeline  # noqa: E402
from sklearn.preprocessing import OneHotEncoder  # noqa: E402

COLS = ["Season", "YEAR"] + psa_search.WX


def rf_seed(seed: int):
    return lambda: Pipeline([("pre", ColumnTransformer([("cat", OneHotEncoder(handle_unknown="ignore"), ["Season"]), ("num", "passthrough", ["YEAR"] + psa_search.WX)])),
                             ("model", RandomForestRegressor(n_estimators=300, max_depth=3, min_samples_leaf=3, random_state=seed))])


def main() -> None:
    monthly_df = psa_search.era5_monthly()
    monthly = {(int(r.YEAR), int(r.MONTH)): {"RAINFALL": r.RAINFALL, "TMAX": r.TMAX, "TMIN": r.TMIN, "RH": r.RH} for r in monthly_df.itertuples()}
    psa = psa_search.load_psa(monthly)
    rows = []
    for seed in range(20):
        t = psa_search.lian_transfer(psa, "Palay", "P7", rf_seed(seed), COLS)
        rows.append({"seed": seed, **{f"m_{k}": v for k, v in t["municipal"].items()}, **{f"b_{k}": v for k, v in t["barangay"].items()}})
        print(f"seed {seed:2d}: municipal MAE {t['municipal']['mae']:.4f} R2 {t['municipal']['r2']:+.4f} {'PASS' if t['municipal']['passes'] else 'fail'} | "
              f"barangay MAE {t['barangay']['mae']:.4f} R2 {t['barangay']['r2']:+.4f} {'PASS' if t['barangay']['passes'] else 'fail'}")
    both = sum(1 for r in rows if r["m_passes"] and r["b_passes"])
    print(f"passes at both Lian levels in {both} of {len(rows)} seeds; municipal R2 range {min(r['m_r2'] for r in rows):+.4f} to {max(r['m_r2'] for r in rows):+.4f}; "
          f"barangay R2 range {min(r['b_r2'] for r in rows):+.4f} to {max(r['b_r2'] for r in rows):+.4f}")
    Path(__file__).with_suffix(".json").write_text(json.dumps({"rows": rows, "passes_both": both, "seeds": len(rows)}, indent=1), encoding="utf-8")


if __name__ == "__main__":
    main()
