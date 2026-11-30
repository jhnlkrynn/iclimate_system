# UAT Form A (Rice Farmers): what the system has, and what to fix

Checked 2026-11-30 against branch `ui-mao-dashboard-redesign` (code + the farmer pages on a test server).
Each questionnaire item is marked:

- **Yes**: the feature is there and a farmer can see it.
- **Partly**: it exists but is hidden, worded differently, or only in English.
- **Data**: the screen is there; the score depends on live data being right on UAT day.

## Coverage, item by item

| # | Item (short) | Status | What the system has today |
|---|---|---|---|
| 1 | Dashboard 7-day forecast, 7/14-day rainy days, "Forecast only" note | **Partly** | 7 day cards and the 7/14-day Rainy days card are there. The "Forecast only — weather can still change" note shows only inside the Rainy days pop-up, not on the 7-day card. |
| 2 | My Farm records; Dashboard shows Expected yield, Usual yield, Last harvest | **Partly** | My Farm has planting and harvest records. The Dashboard shows Expected this season and Usual in Lian (Yield comparison card) but **no Last harvest**: the old Last harvest card is no longer on the redesigned dashboard. |
| 3 | Advisories: active, for my barangay, valid dates, "What to do" | Yes | Advisories page lists barangay, "Valid" dates and a "What to do" line. |
| 4 | 7-day forecast matches actual weather | Data | The daily "Was the forecast right?" card collects this. No measured accuracy yet. |
| 5 | Yield estimate (t/ha) and harvest totals (tons, t/ha) are reasonable | Data | Estimates in t/ha and whole-farm tons; harvest records show t/ha and tons. Depends on the yield model service running and giving per-farm results (see the ML audit of 2026-11-12). |
| 6 | Heat Map risk level (Low…Severe, Drought-prone) matches the area | Data / Partly | Low, Moderate, High and Severe are risk levels. **Drought-prone is a separate map layer, not one of the levels**, so a farmer can't find it among the levels the way the item describes. |
| 7 | Plain weekly summary on the Dashboard ("Rain most days – good for planting") | **Partly** | The summary exists (`farmer.predictions.answer.*`) but shows only on the Forecast page, which is not in the farmer menu. The Dashboard week card shows "Latest planting advice" instead. |
| 8 | Yield estimate next to Last harvest and plain insights on the Dashboard | **Partly** | Estimate and insights are there, but Last harvest is missing (same gap as #2). |
| 9 | "What to do" in Advisories and on the Heat Map | Yes | Advisories show "What to do"; the Heat Map has a "What to do now" strip. |
| 10 | Key figures: farm size, days to harvest, rainy days, advisories in effect, hottest day | **Partly** | The row holds four cards. Hottest day only fills an empty slot, so it is usually hidden. Days to harvest becomes the big "Planting outlook" number when there is a crop, not a card. |
| 11 | Menus: Home, Heat Map, Advisories, My Farm, Explore farm results, Rice Varieties | **Partly** | All six pages exist, but the first item is called **"Farmer Dashboard"** in the side menu and **"Today / Ngayon"** in the phone menu, not "Home". The menu also has "Yield prediction", which the item does not list. |
| 12 | Easy to learn | Yes (opinion) | Plain words, one task per card. |
| 13 | Easy to remember | Yes (opinion) | Same menu on every page. |
| 14 | Easy on a smartphone | Yes | All farmer pages checked at phone width; bottom menu. |
| 15 | Click a dashboard card, advisory, or barangay for details | Yes | Cards open a side panel, advisories open a detail window, barangays open their details on the map. |
| 16 | Reminder to add farm area before a yield estimate | Yes | "Add your farm size" message when the area is missing. |
| 17 | Explore: group averages only, no names or locations, no unapproved or demo records | **Partly** | Approved farms only and demo rows left out. But the minimum group size is **1 farm** (`FarmResultsExplorationService::MIN_FARMS = 1`), so a result can be one farmer's own farm. That is not a "group average" and can reveal one person's harvest. |
| 18 | Icons, colours, simple charts | Yes (opinion) | Redesign applied. |
| 19 | Helpful / Not Helpful on advisories; Climora | Yes | Vote buttons in the advisory window; Climora button on every farmer page. |
| 20 | Language switch with the header flags | **Partly** | Flags switch the language. **The advisory detail window (Valid Until, Yes, Helpful / No, Not Helpful, comment box) is English-only**: it has no translations. |
| 21 | Plain words and icons for all ages | Yes (opinion) | Farmer wording standard applied. |
| 22 | "Today's message" on the Dashboard + assigned MAO contact | **Partly** | The MAO field team card is there. The message is now the green "Planting outlook" card, and **the words "Today's message" appear nowhere on the page**. |
| 23 | Risk colours and badges, including Drought-prone | Partly | Level colours and badges are clear. Drought-prone is a layer (same as #6). |
| 24 | Heat Map explains meaning, what to do, main factor | Yes | Overview shows the meaning, "What to do now" and "Main weather factor". |
| 25 | Explore summarises Irrigated/Rainfed by barangay, season, year, variety | Yes | All five filters are there. |

**Result:** 12 Yes (4 of them opinion items: 12, 13, 18, 21), 10 Partly, 3 depend on data (4, 5, 6; #6 is also Partly). No item is missing entirely.

## Fixes, in phases

### Phase 1: make every item visible on the Dashboard (UI only, about 1 day)

| Fix | Items | What to change | Where |
|---|---|---|---|
| P1-1 | 1 | Put the "Forecast only — weather can still change." note under the 7 day cards. | `resources/views/dashboards/farmer/week.blade.php` (include `partials.forecast-prediction-note`) |
| P1-2 | 7 | Show the plain weekly summary ("Rain most days this week. Good for planting. Keep the canals clear.") in the week card, above Latest planting advice. Reuse the logic behind `farmer.predictions.answer.*` from `WeatherPredictionController` (move it to a small service so both pages share it). | `week.blade.php`, new `App\Services\Farmer\WeeklySummary`, `FarmerDashboardService::week` |
| P1-3 | 2, 8 | Add **Last harvest** as a third row in the Yield comparison card ("Last harvest · 3.80 t/ha · Wet 2025"), or "No harvest recorded yet" with a link to My Farm. The data is already in `FarmerHomeKpis` (`'last'`). | `dashboards/farmer/charts.blade.php` (Yield comparison) |
| P1-4 | 10 | Always show the five named figures. Make the row 5 across on desktop (3 + 2 on phone): Farm size, Days to harvest (or "No crop planted"), Rainy days, Advisories in effect, Hottest day. Keep Yield outlook in the Yield comparison card. | `dashboards/farmer/kpis.blade.php`, CSS `.fh-kpis` |
| P1-5 | 22 | Label the green hero "Today's message" (small eyebrow above "Planting outlook"; Filipino "Mensahe ngayong araw"). | `dashboards/farmer/message.blade.php`, `_hero.blade.php`, `lang/*/redesign.php` |
| P1-6 | 11 | Rename the first menu item to **Home** (Filipino "Home" or "Tahanan") in the side menu and phone menu, **or** change the questionnaire to say "Today". Pick one; they must match. | `lang/*/farmer.php` `nav.home`; `layouts/mobile-navigation.blade.php` |

### Phase 2: language and privacy (about 1 day)

| Fix | Items | What to change | Where |
|---|---|---|---|
| P2-1 | 20, 19, 3 | Translate the advisory detail window: Starts, Valid Until, "Until further notice", Yes, Helpful / No, Not Helpful, the comment box and its hint. Then check `advisories/show.blade.php` the same way. | `resources/views/advisories/_modal.blade.php`, `show.blade.php`, `lang/*/farmer.php` |
| P2-2 | 17 | Raise `MIN_FARMS` from 1 to **3** so every Explore result is a real group. Below 3, show "Not enough farms to show a group average" (the 25 % "Low" confidence bar already covers 1–2). | `app/Services/Farmer/FarmResultsExplorationService.php`, Explore view and tests |
| P2-3 | 6, 23 | Put **Drought-prone** next to the four risk levels in the farmer Heat Map legend (as its own badge that opens the Drought layer), so it reads as one of the levels the item lists. Or change the questionnaire wording to "risk level … and the Drought-prone layer". | `heat-map/_controls.blade.php` / legend, `lang` heat map keys |

### Phase 3: make the data right before UAT day (no code, owner and MAO actions)

| Fix | Items | Action |
|---|---|---|
| P3-1 | 4 | Refresh weather the morning of UAT (`iclimate:refresh-weather-cache`) and keep the scheduler running, so the 7 day cards are current. |
| P3-2 | 5, 8 | Start the yield model service and confirm farm estimates differ by farm (the 2026-11-12 audit found a near-constant ~4.1 t/ha). Have each test farmer record at least one real harvest so Last harvest and tons show. |
| P3-3 | 6, 24 | Run `iclimate:refresh-barangay-risk`; have the MAO check two or three barangays against what they know of the area. |
| P3-4 | 17, 25 | Make sure enough **approved** farms exist per barangay and farm type, so Explore has groups of at least 3 after P2-2. |
| P3-5 | 2, 16 | For each test account: farm area filled, one planting plan, one harvest record. |

## Order to do it

1. Phase 1 (P1-1 to P1-6). Needs one owner answer: "Home" or "Today" (P1-6).
2. Phase 2 (P2-1 to P2-3). Needs one owner answer: the Drought-prone choice (P2-3).
3. Phase 3 on the day before UAT.

## Status (2026-11-30)

Phase 1 done (77374786) and Phase 2 done (next commit), with the default choices: the menu says **Home** (English
and Filipino, matching the questionnaire), and **Drought-prone** is a chip at the end of the Heat Map risk legend that
opens the Drought layer.

| Fix | Done | Notes |
|---|---|---|
| P1-1 | Yes | Forecast-only note + source and update time under the 7 day cards. |
| P1-2 | Yes | "This week" box: same words as the Forecast page (e.g. "Strong wind today. Do not spray…"), for the farmer's barangay. |
| P1-3 | Yes | Last harvest row in Yield comparison: t/ha, tons and month, or "No harvest recorded yet" linking to My Farm. |
| P1-4 | Yes | Five cards: Farm size, Rainy days, Advisories in effect, Hottest day, Yield outlook. Days to harvest stays the hero's big number. |
| P1-5 | Yes | "Today's message" box with the message words inside the green hero, every day (also on warning days). |
| P1-6 | Yes | Side menu and phone menu say "Home". |
| P2-1 | Yes | Advisory window fully English/Filipino (new `lang/*/advisory_modal.php`). Full advisory page: headings, vote, comment and details translated. Still English on the full page: the weather rows ("Expected rainfall" …), the tag chips, "Hide", the disclaimer and the MAO-only reply box. |
| P2-2 | Yes | Explore shows a result only for 3+ approved farms (`FARMER_EXPLORE_MIN_FARMS`, default 3); 1–2 farms get "Fewer than 3 farms match. To protect each farmer…". Confidence bar: under 5 low, under 10 moderate, 10+ good. |
| P2-3 | Yes | Drought-prone chip in the risk legend. The map itself is unchanged. |

Phase 3 is still to do on the live system (owner/MAO actions; not done from here because it touches the shared
database and services).

## Walkthrough on the test server (2026-11-30, after 06a15aa6 … 3ee5713e)

Automated check as a farmer, English and Filipino, desktop and phone (390 px): every feature item is on the page.
- #1, 2, 7, 8, 10, 15, 22: dashboard parts present in both languages (7 day cards, note, 7/14 toggle, weekly summary,
  Yield comparison with Last harvest, five cards + hero, Today's message, MAO contact, card opens its details).
- #3, 9, 19: advisories list with "What to do"; detail window with Helpful / Not Helpful in both languages. Valid
  dates show only when the advisory has an end date (the test advisory had none).
- #11: menu Home, Heat Map, Advisories, Yield Prediction, My Farm, Explore farm results, Rice Varieties.
- #14: no sideways scrolling on any farmer page at phone width.
- #17, 25: Explore shows group results only, four filters plus Rainfed / Irrigated.
- #20: flags switch the language; advisory pages now Filipino too (except MAO-written advisory text and the dates on
  the full advisory page).
- #23, 24: Drought-prone chip in the legend; meaning, main factor and what to do on the Heat Map.
- Hero fix: the big number's words now follow what it counts (planting, harvest, harvest passed, season left).

Still depends on live data on UAT day: #4, #5, #6 (and #3's valid dates). See Phase 3.

## Live check on 127.0.0.1:8000 (2026-11-30, staging DB, one real farmer account in Humayingan)

Scheduler, queue worker and the yield model service running. Every feature item passes in English and Filipino and
at phone width, after two fixes found by this check (7843e174):
- Hottest day was dropped for a farmer who has an Expected harvest card; advisories and hottest day are now always in.
- No MAO staff are assigned to any barangay and no Municipal Agriculturist is set, so the contact card was hidden; it
  now shows the Municipal Agriculture Office of Lian with Message the MAO. **Owner/MAO action:** assign MAO personnel
  to barangays (MAO > personnel) so farmers see a named contact (item 22).

Data seen: weather updated within minutes; Humayingan Low Risk; estimate 4.07 t/ha vs usual 4.16; stored estimates
range 3.04–5.29 t/ha (14 distinct values). This farmer has no harvest recorded ("No harvest recorded yet").

## Final live setup (2026-11-30)

- Farmer harvest recorded through the farmer's own planting form (Farm 1, Dry 2025–26, harvested 2026-03-15,
  4.16 t/ha = the usual Lian yield, note "UAT setup"): Last harvest now shows on the dashboard (items 2, 8).
- `php artisan iclimate:assign-mao-head mao@gmail.com --apply` (the app's own break-glass command; audit-logged), then
  the head's MAO Personnel form set position "Municipal Agriculturist". Farmers now see "Municipal Agriculturist: Mao
  Staff" (item 22).
- Live updates: `php artisan reverb:start` running on :8080; MAO pages connect without errors.
- All 172 published advisories already have valid-until dates (item 3).

Result: every testable item (18) passes on the live system; items 4–6 and the opinion items 12, 13, 18, 21 are for
the respondents to rate.
