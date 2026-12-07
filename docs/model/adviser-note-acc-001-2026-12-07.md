# Note for the adviser: rice-yield accuracy (TC-ACC-001), 2026-12-07

## The finding

Test case ACC-001 asks that the rice-yield model's accuracy be checked on seasons it was not trained on. The model now
deployed (shallow random forest, 6 weather inputs) scores **R² = −0.09** on those held-out seasons (MAE 0.44 t/ha,
RMSE 0.69 t/ha; `docs/model/model-search-2026-12-06.md`, row M1). A negative R² means it does worse than simply using
the average yield. **ACC-001 fails, and the figure has not been changed.**

## What was tried to improve it

The results below were re-run on 2026-12-07 with `research/yield_model_search_psa_2026_12_06.py`. They match the
2026-12-06 results to 15 decimal places.

| Tried | Result |
|---|---|
| Other model types and inputs on Lian's own records (11 seasons, 60 municipal rows) | No model beats the 5-season average (`model-search-2026-12-06.md`). |
| More data: 78 PSA Batangas seasons (1987–2025) plus ERA5 growing-season weather, 9 models | 5 models beat the average for Batangas as a whole, but only 1 (P7) also beats it on Lian's held-out seasons (`model-search-psa-2026-12-06.md`). |
| P7 checked in depth (20 random seeds; season weather unknown) | Passes, but narrowly (barangay R² 0.02–0.07). It can't tell irrigated from rainfed farms, and it fails the gate's own verification on the seasons set aside for it. Not deployed (`yield-audit-and-psa-2026-12-06.md`, section 3). |

**Why:** Lian has only 11 seasons of municipal yield records and 4 seasons of barangay records, and none of them say
whether the farm is irrigated or rainfed. That is too little to learn how weather affects yield in Lian.

## Proposal (already approved 2026-12-06, now in place)

1. Show the **labelled baseline estimate**: the average of the past 5 seasons of the same type, with its range. It is
   always labelled "Based on the average of past N seasons, not a model prediction". Its own held-out error for all of
   Lian is MAE 0.38 t/ha. Farmers read this as "usually off by about 0.52 t/ha", the error at barangay level.
2. Keep the accuracy gate unchanged. A model is shown again automatically only after a real run on held-out Lian
   seasons gives R² > 0 and an MAE below the baseline's.
3. To make a working model possible: collect **farm-level harvest records with farm type (irrigated or rainfed) and
   planting date** through My Farm and My Reports, for at least 3 more seasons, then re-run the search above.

## Effect on other test cases

MYP-007 depends on a model that passes ACC-001, so it stays blocked until step 3 gives a passing run.
