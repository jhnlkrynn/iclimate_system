# Rice-yield model search with PSA Batangas data (leave-one-season-out), 2026-12-06

PSA OpenSTAT palay, Batangas, by ecosystem and semester (78 seasons, WS 1987 – DS 2025-26), joined with ERA5 growing-season weather. Sources: `research/data/SOURCES.md`.

**Bar (not lowered):** R² > 0 and MAE below both 5-season averages, held-out seasons only. **Deployable** only if the
model also passes on Lian's own held-out seasons (section B).

## A. Batangas (PSA) level

| Series | Model | Before planting? | Seasons | MAE | RMSE | R² | Passes |
|---|---|---|---:|---:|---:|---:|---|
| Irrigated Palay | *5-season average* | yes | 78 | 0.3436 | 0.4253 | 0.4891 | baseline |
| Irrigated Palay | *5-season average, same type* | yes | 78 | 0.3882 | 0.4573 | 0.4094 | baseline |
| Irrigated Palay | P1 Season-type average | yes | 78 | 0.4685 | 0.6105 | -0.0528 | no |
| Irrigated Palay | P2 10-season same-type average | yes | 78 | 0.4417 | 0.5394 | 0.1780 | no |
| Irrigated Palay | P3 Ridge: season type + year trend | yes | 78 | 0.4335 | 0.5614 | 0.1098 | no |
| Irrigated Palay | P4 Ridge: season type + previous same-type yield | yes | 78 | 0.2925 | 0.3955 | 0.5581 | **yes** |
| Irrigated Palay | P5 Ridge: season type + year trend + growing-season weather | no (season weather) | 78 | 0.4124 | 0.5469 | 0.1550 | no |
| Irrigated Palay | P6 Ridge: season type + previous yield + year trend + weather | no (season weather) | 78 | 0.2591 | 0.3718 | 0.6095 | **yes** |
| Irrigated Palay | P7 Shallow RF (depth 3): season type + year + weather | no (season weather) | 78 | 0.2756 | 0.3605 | 0.6330 | **yes** |
| Irrigated Palay | P8 Ridge pooled over irrigated + rainfed: ecosystem + season type + year + weather | no (season weather) | 78 | 0.4341 | 0.5615 | 0.1094 | no |
| Irrigated Palay | P9 Ridge: season type + year trend, last 15 years only | yes | 78 | 0.3691 | 0.4786 | 0.3529 | no |
| Rainfed Palay | *5-season average* | yes | 70 | 0.4278 | 0.5169 | 0.4851 | baseline |
| Rainfed Palay | *5-season average, same type* | yes | 70 | 0.4404 | 0.5409 | 0.4362 | baseline |
| Rainfed Palay | P1 Season-type average | yes | 70 | 0.6126 | 0.7393 | -0.0532 | no |
| Rainfed Palay | P2 10-season same-type average | yes | 70 | 0.4830 | 0.6023 | 0.3008 | no |
| Rainfed Palay | P3 Ridge: season type + year trend | yes | 70 | 0.4258 | 0.5328 | 0.4529 | **yes** |
| Rainfed Palay | P4 Ridge: season type + previous same-type yield | yes | 70 | 0.3920 | 0.4979 | 0.5223 | **yes** |
| Rainfed Palay | P5 Ridge: season type + year trend + growing-season weather | no (season weather) | 70 | 0.4391 | 0.5537 | 0.4092 | no |
| Rainfed Palay | P6 Ridge: season type + previous yield + year trend + weather | no (season weather) | 70 | 0.3736 | 0.4690 | 0.5761 | **yes** |
| Rainfed Palay | P7 Shallow RF (depth 3): season type + year + weather | no (season weather) | 70 | 0.3767 | 0.4788 | 0.5583 | **yes** |
| Rainfed Palay | P8 Ridge pooled over irrigated + rainfed: ecosystem + season type + year + weather | no (season weather) | 70 | 0.4499 | 0.5782 | 0.3557 | no |
| Rainfed Palay | P9 Ridge: season type + year trend, last 15 years only | yes | 70 | 0.4323 | 0.5456 | 0.4264 | no |
| Palay | *5-season average* | yes | 78 | 0.5166 | 0.6206 | 0.2700 | baseline |
| Palay | *5-season average, same type* | yes | 78 | 0.3566 | 0.4440 | 0.6264 | baseline |
| Palay | P1 Season-type average | yes | 78 | 0.5026 | 0.6398 | 0.2243 | no |
| Palay | P2 10-season same-type average | yes | 78 | 0.4099 | 0.5368 | 0.4539 | no |
| Palay | P3 Ridge: season type + year trend | yes | 78 | 0.4331 | 0.5525 | 0.4214 | no |
| Palay | P4 Ridge: season type + previous same-type yield | yes | 78 | 0.2884 | 0.3764 | 0.7315 | **yes** |
| Palay | P5 Ridge: season type + year trend + growing-season weather | no (season weather) | 78 | 0.4258 | 0.5455 | 0.4360 | no |
| Palay | P6 Ridge: season type + previous yield + year trend + weather | no (season weather) | 78 | 0.2712 | 0.3639 | 0.7490 | **yes** |
| Palay | P7 Shallow RF (depth 3): season type + year + weather | no (season weather) | 78 | 0.2894 | 0.3552 | 0.7609 | **yes** |
| Palay | P9 Ridge: season type + year trend, last 15 years only | yes | 78 | 0.3655 | 0.4802 | 0.5630 | no |

## B. Lian held-out seasons (Batangas model + Lian level offset learned from the other seasons)

| Model | PSA series | Lian municipal (60 rows, 11 seasons) MAE / RMSE / R² | Passes | Lian barangays (38 rows, 4 seasons) MAE / RMSE / R² | Passes |
|---|---|---|---|---|---|
| P1 Season-type average | Palay | 0.4738 / 0.6247 / 0.1034 | no | 0.5510 / 0.7210 / -0.2638 | no |
| P1 Season-type average | Irrigated Palay | 0.4724 / 0.7198 / -0.1903 | no | 0.5494 / 0.6935 / -0.1694 | no |
| P2 10-season same-type average | Palay | 0.4163 / 0.6351 / 0.0736 | **yes** | 0.5157 / 0.6589 / -0.0554 | no |
| P2 10-season same-type average | Irrigated Palay | 0.5256 / 0.7740 / -0.3761 | no | 0.5692 / 0.7221 / -0.2679 | no |
| P3 Ridge: season type + year trend | Palay | 0.5226 / 0.7704 / -0.3633 | no | 0.5930 / 0.7680 / -0.4339 | no |
| P3 Ridge: season type + year trend | Irrigated Palay | 0.5548 / 0.8483 / -0.6530 | no | 0.6786 / 0.8726 / -0.8514 | no |
| P4 Ridge: season type + previous same-type yield | Palay | 0.5251 / 0.7446 / -0.2737 | no | 0.6289 / 0.7574 / -0.3946 | no |
| P4 Ridge: season type + previous same-type yield | Irrigated Palay | 0.5480 / 0.7676 / -0.3533 | no | 0.6025 / 0.7338 / -0.3091 | no |
| P5 Ridge: season type + year trend + growing-season weather | Palay | 0.4324 / 0.6508 / 0.0272 | **yes** | 0.4862 / 0.6618 / -0.0649 | no |
| P5 Ridge: season type + year trend + growing-season weather | Irrigated Palay | 0.5233 / 0.7724 / -0.3706 | no | 0.6005 / 0.7723 / -0.4501 | no |
| P6 Ridge: season type + previous yield + year trend + weather | Palay | 0.4361 / 0.6758 / -0.0491 | no | 0.5529 / 0.6810 / -0.1277 | no |
| P6 Ridge: season type + previous yield + year trend + weather | Irrigated Palay | 0.4866 / 0.7070 / -0.1482 | no | 0.5347 / 0.6652 / -0.0759 | no |
| P7 Shallow RF (depth 3): season type + year + weather | Palay | 0.3999 / 0.6196 / 0.1180 | **yes** | 0.4808 / 0.6267 / 0.0451 | **yes** |
| P7 Shallow RF (depth 3): season type + year + weather | Irrigated Palay | 0.4674 / 0.6957 / -0.1118 | no | 0.5451 / 0.6772 / -0.1151 | no |
| P9 Ridge: season type + year trend, last 15 years only | Palay | 0.4507 / 0.6400 / 0.0592 | no | 0.5589 / 0.6818 / -0.1303 | no |
| P9 Ridge: season type + year trend, last 15 years only | Irrigated Palay | 0.5219 / 0.7413 / -0.2622 | no | 0.5826 / 0.6976 / -0.1831 | no |

Generated by `research/yield_model_search_psa_2026_12_06.py`.
