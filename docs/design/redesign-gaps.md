# 2026-11 redesign: gaps and decisions for the owner

This redesign is a UI-only port of the "Dashboard Redesign" design into the Blade views and CSS. Anything in the design
that would need new data, new logic, or a change to something marked as keep-unchanged is listed here instead of built.
Each item says what the design shows, what the app does now, and what is needed to close the gap.

Status key: **Open** = waiting for your decision. **Kept** = deliberately left as it is (reason given).

## P1: tokens, components, menu drawer

| # | Design | Now | Why not built | Needed to close | Status |
|---|--------|-----|---------------|-----------------|--------|
| 1 | Menu drawer opens from a menu button at every size, phones included | On phones (<768px) the top bar hides its menu button; phones use the bottom tab bar and its "More" sheet. The drawer is restyled for 360/375px (full width minus 32px) but nothing opens it on a phone | Showing the button means changing the top bar, which must stay unchanged | Either (a) show the top bar's menu button on phones, or (b) keep the bottom tab bar and "More" sheet as the phone menu | Open |
| 2 | Drawer footer has a red "Log out" for every user | Only farmers have Log out in the drawer. MAO log out from the account menu in the top bar | `tests/Feature/LogoutPlacementTest.php` asserts MAO and IT drawers have no Log out (a placement rule, not just markup) | Your decision; if yes, the test's rule changes too | Kept |
| 3 | "Menu" heading over the items | The heading text is the existing section label, hard-coded English ("Menu") in both EN and FIL | There is no `lang/` key for it yet (new P2 words are in `lang/{en,fil}/redesign.php`; the drawer label was left for your decision) | A `farmer.nav.menu` key (EN "Menu", FIL e.g. "Menu"/"Talaan") | Open |
| 4 | Brand row with a round leaf mark | The drawer shows the round leaf mark; the iClimate logo image is no longer in the drawer (it is still in the top bar) | none: markup only | Revert `layouts/partials/sidebar-brand.blade.php` if you prefer the logo image | Kept (design) |
| 5 | Design greys and reds: muted `#68736b`, danger `#c95a3d`, pending `#9b6e20`, risk pill `#c95e40` | Darkened to `#626d65`, `#b5503a`, `#8a611a`, `#b5512f` | They were below 4.5:1 contrast on their backgrounds (accessibility wins over the design) | none | Kept |
| 6 | Design text sizes of 7-11px (labels, legends, table heads) | Set to at least 12px (labels) and 14px (body) | Accessibility rule | none | Kept |

## P2: Farmer Dashboard

| # | Design | Now | Why not built | Needed to close | Status |
|---|--------|-----|---------------|-----------------|--------|
| D1 | Hero "Your next planting window begins in 40 days … plant around January 7" | Hero shows the farmer's real crop figure: days to harvest (or "Harvest date passed … days ago"), or days left in the season when there is no planting, plus today's advice | No "next planting window" date exists in the data | A planting-window date from the advisory or forecast service | Open |
| D2 | Weather now: "Feels 32°", rain %, wind km/h, humidity % | Temperature, condition, all-day rain and wind in words | The dashboard payload has no feels-like, humidity, rain % or wind speed number (the service turns them into words) | Add those numbers to `FarmerDashboardService::weather()` | Open |
| D3 | Barangay risk chips: Flood / Heat / Wind with their own levels | The one overall rating (ring) and its meaning | No per-hazard levels in the farmer payload (flood and drought layers exist on the Heat Map only) | Per-hazard levels in the farmer payload | Open |
| D4 | Forecast day cards with the high temperature (29°…32°) and rain % | Day, date, icon, condition, rain in words | Daily temperature and rain % are not in `$f['week']` (they are in the 14-day chart data) | Add them to `week()` | Open |
| D5 | 7 days / 14 days toggle on the forecast strip | 7 days only (the 14-day view stays in the "Next 14 days" chart and the Rainy days tile toggle) | The strip has no 14-day data | Same as D4 for 14 days | Open |
| D6 | "Best field-work window: Sunday morning" | That strip shows the latest planting advice for the farmer's area (real) | No field-work-window calculation exists | A field-work-window rule | Open |
| D7 | KPI "Yield outlook 95% of usual" | The yield card (estimate, or Lian's usual yield for the month) sits in that slot | No "% of usual" figure on the dashboard payload | `compare` data per farm in the tile list | Open |
| D8 | Risk ring 58px | 96px ring | The Filipino labels ("Katamtamang Panganib") must fit at 12px or more | none | Kept |
| D9 | Figure cards 2 across at 375px | 1 across below 400px | Filipino labels wrap into 4-5 lines at half width | none | Kept |
| D10 | Hero always present | On a warning day the hero shows only the figure and the plan button; today's advice is in the red weather alert pop-up, as before (`WeatherAlertModalTest`) | Keeps the alert behaviour unchanged | none | Kept |
| D11 | Topbar "My farm" switcher and the footer line | Unchanged top bar (keep-unchanged rule); no footer added | Top bar is out of scope | none | Kept |

## P2: Heat Map (the Leaflet map itself unchanged)

| # | Design | Now | Why not built | Needed to close | Status |
|---|--------|-----|---------------|-----------------|--------|
| H1 | Hero metrics: Expected rain 49 mm · Peak wind 18 km/h · High temp 32°C | The hero's right side shows the barangay's "Main weather factor" sentence (it already contains the rain in mm when rain is the factor) | The page has no separate rain / wind / temperature numbers per barangay | Add them to the heat-map ranges payload | Open |
| H2 | "Selected barangay" floating card on the map | A tap opens the barangay's details in the side panel, as before | That would change heat-map.js behaviour | Your decision | Kept |
| H3 | Title block and green hero for staff (MAO) too | Staff keep the map-first page with the hidden title | `HeatMapPageTest` pins "nothing visible above the map" for staff (an earlier accepted layout) | Decide in P3 | Open |
| H4 | Panel 330px wide; ring 58px | Panel 360px, ring 108px | Filipino barangay labels and "Katamtamang Panganib" at 12px or more | none | Kept |
| H5 | Panel header inside the summary (title + "19 areas") | Eyebrow and "19 areas" chip in a fixed header above the summary | heat-map.js redraws the summary HTML from the map data; that JS was not changed | none | Kept |

## P2: Advisories

| # | Design | Now | Why not built | Needed to close | Status |
|---|--------|-----|---------------|-----------------|--------|
| A1 | Filter pills "All · Weather · Planting · Announcements" | The existing type pills (one per advisory type that has advisories); announcements are their own section below | An "All" view and an announcements filter would change the controller's type filter | Your decision | Open |
| A2 | Advisory data boxes: rainfall 0-25 mm, humidity 60-98%, coverage Region 4A | Not shown | The advisory record has no rainfall / humidity / coverage fields | Fields on the advisory | Open |
| A3 | Announcement category ("General", "Weather", "Safety") and a ">" open button | The author line and posting date; no per-post page for farmers | Feed posts have no category; farmers have no post page | Categories on feed posts; a read-only post page | Open |
| A4 | "Showing guidance for Farm 1 · Humayingan" | Not shown | Advisories are by barangay, not by farm | none | Kept |
| A5 | Title block and hero for MAO / IT on this page | Staff keep the existing header with New Advisory / Send Alert | MAO pages are P3 | P3 | Open |

## P2: Yield Prediction

| # | Design | Now | Why not built | Needed to close | Status |
|---|--------|-----|---------------|-----------------|--------|
| Y1 | "22% below the usual yield" (a percentage) | The stored sentence "Below Lian's usual 4.10 t/ha" and the outlook badge | A new percentage is a calculation the page does not have | A stored "% vs usual" on the request | Open |
| Y2 | "Protect your estimate: check field drainage…" action | The stored notes on what the estimate is based on | No per-estimate action text exists | Action text per outlook | Open |
| Y3 | Season chip "-22% vs usual yield" on the comparison card | The comparison's own chip (estimate vs usual, or "no past records") | Same as Y1 | Same as Y1 | Open |
| Y4 | "View all records" link on the history card | Not shown | There is no full-history page for farmers | A history page | Open |
| Y5 | The benchmark bar | Drawn from the stored estimate and stored usual yield (widths only; no new figures) | none | none | Kept |

Screenshot note: in the review images the result hero shows test-fixture values (3.8 t/ha, 9.5 t, usual 4.10) set in the
throwaway screenshot database, because the yield model cannot build its inputs on that test server. They are not a
model result; on the real app the hero shows the stored estimate.

## P2: My Farm

| # | Design | Now | Why not built | Needed to close | Status |
|---|--------|-----|---------------|-----------------|--------|
| M1 | Profile alert with a "2 of 4 complete" progress bar | The amber alert with what is missing | No completion count is exposed to the page | A completed/total count from `FarmerProfileCompletion` | Open |
| M2 | Farm card facts row (farm size · farm type · association) and "View schedule" | Size, barangay and association lines; Edit / Remove; the Schedule tab holds the schedule | Farm type is not in the farm-card data; no per-farm schedule link | Farm type in the card data | Open |
| M3 | Association question and Archived farms side by side | Stacked (each only appears when it applies) | Layout follows what is on the page | none | Kept |
| M4 | Calendar cell 72px | 72-84px (the old calendar rule still sets the height in places) | Minor | none | Kept |
| M5 | Tabs | Overview / Schedule / Records tabs added with a visual-only script; without scripts and on paper every section shows; a link to #activity, #harvests or #yield-survey opens its tab | none | none | Kept |

## P2: Explore farm results

| # | Design | Now | Why not built | Needed to close | Status |
|---|--------|-----|---------------|-----------------|--------|
| E1 | "Low data confidence" bar and "Data quality" card (sample size, result type, last updated) | The page's own "Based on N farms · few farms" line and the estimate's updated time | No confidence score; the card would repeat the same facts | A confidence measure | Open |
| E2 | Planting-month bars with month numbers and a note | Bars drawn from the real month counts (widths only) | none | none | Kept |
| E3 | Hero "About 96.17 tons across the approved area" | The page's real insight sentence | No separate area-total sentence | none | Kept |

## P2: Rice Varieties

| # | Design | Now | Why not built | Needed to close | Status |
|---|--------|-----|---------------|-----------------|--------|
| V1 | Hero right side "Good to know: shorter maturity can reduce exposure to late-season weather" | The hero is the existing "Which rice did you plant?" prompt (or My planted variety) | No such tip in the data or language files | A tip text you approve | Open |
| V2 | All / Hybrid / Inbred toggle in the toolbar | The existing toolbar (search, sort, Filters with type inside) | Moving the type filter changes the toolbar's form | Your decision | Open |
| V3 | Count chip "526 NSIC varieties" | The toolbar's own "N varieties" line | Same number, already shown | none | Kept |
| V4 | Title block and green hero for MAO on this page | MAO see the same title block (shared page); the prompt hero is farmer-only | — | none | Kept |

## Found along the way (already like this before the redesign, not changed)

- MAO "Farmers & Approvals" drawer item never shows its pending-count badge: `layouts/sidebar.blade.php` reads
  `$navCounts`, but `layouts/app.blade.php` includes the sidebar before `layouts/navigation.blade.php`, which is where
  `$navCounts` is set. Fixing it means moving or adding a count query (logic), so it is left for you.
- Filipino drawer: the farmer's first item reads "Farmer Dashboard" and the MAO's "Heat Map" stays English. That is
  what the existing `lang/fil` keys say; no translations were changed.

## Notes

- New stylesheet: `resources/css/redesign.css`, loaded last for Farmer and MAO accounts (`body[data-ui="rd"]`).
  Adding it meant one new entry in the `vite.config.js` input list (build tooling, not app config).
- The top bar and the phone tab bar are untouched. P1 screenshots of the top bar match the pre-redesign ones
  pixel for pixel (desktop and phone, EN and FIL, Farmer and MAO).
- Manrope is loaded in the same Google Fonts `<link>` as Inter (a plain stylesheet link, CSP-safe, `display=swap`).
  The body font is still Inter, so the top bar's text does not change. Only the page content, the drawer and dialogs use Manrope.
- The Heat Map map (`.leaflet-container` and everything in it) is excluded from the font and component rules.

## Tests changed (P2)

- `tests/Feature/FarmerHomeTest.php` `test_home_has_exactly_the_five_parts_in_reading_order`: the expected HTML order of
  the live slots changed from message, typhoon, kpis, weather, risk, harvest, week to typhoon, message, weather, risk,
  kpis, harvest, week. Reason: the page now follows the design's order, and the HTML order is kept equal to what is on
  screen so keyboard and screen-reader order match (a CSS-only reorder would have left the old test passing but made
  focus jump around). What the test checks otherwise (all seven slots, typhoon hidden, section titles) is unchanged.

## Second design version (2026-11-29): P-A farmer screens

The owner's new export (`Dashboard Redesign.zip`, 2026-11-29 20:09) supersedes the first design. P-A ports the farmer
screens to it. Rows above that are still true stay as they are; this section lists what changed and what is new.

### Changes made (UI only)

- **Type scale (all farmer pages).** `accessibility.css` sets a 20px body and 19px controls for the whole app; the
  design uses 13-15px. Inside the page content of farmer pages (`.page-shell`, `body[data-ui="rd"][data-user-role="farmer"]`)
  the size variables now follow the design within the accessibility floor: body 15px, labels/helper 13-14px, small labels
  12px, controls 15px (16px on phones so iOS does not zoom a focused field). The top bar, phone tab bar and drawer are
  outside `.page-shell` and keep their sizes. MAO pages get the same scale in P-B.
- **Chart labels** (`resources/js/farmer-home-charts.js`): Chart.js font 18px → 13px (visual setting only).
- **Dashboard:** the "Weather outlook · Plan your week around the rain" card is back (7 day cards, latest planting
  advice in the design's "field-work window" row, See all). It had been removed from the dashboard on 2026-11-29
  morning (fcccc559); the new design has it, so it returns. The same days stay in the Rainy days pop-up. Rain-this-week
  bars are solid rounded bars (likely / possible / unlikely shades) and scroll sideways on phones instead of shrinking
  labels; "My harvest per season" with no records shows the empty-chart visual and a "Record a harvest" button (My Farm,
  Records); MAO personnel show as cards with initials.
- **Advisories:** announcements are one joined two-column grid like the design: icon + category (the post's own
  category) + date, title, text, footer "Municipal Agriculture Office · Posted …" and Read more (long posts only). The
  Upcoming / Past group headings, the date tiles, the New / Upcoming / Past badges and the count chip were removed (the
  design has none). Upcoming posts are still listed before past ones; an event date shows as "Date: …" top right.
- **My Farm:** farm cards follow the design (icon tile + tags, "Approved farm / Submitted farm / Farm not approved"
  eyebrow, name, place, facts row Farm size / Farm type / Association, pending "Review in progress" note, actions under a
  line). The association question and Archived farms sit side by side when both apply. The separate "Farm 1" details
  panel under the cards is shown only when the farms feature is off (its facts are now on the current farm's card).
- **Explore farm results:** Rainfed / Irrigated toggle (Rainfed first, with icons), corner icons on the figure cards,
  month bars with the month and count on the right, "Learn about rice varieties" link under the empty varieties card.
- **Rice Varieties:** source chip with "Official source", "Your planting plan" eyebrow on the prompt, variety line in
  brackets on its own line under the name, toolbar controls at the design size.
- **Heat Map:** panel row level on the same line as the name (the map and heat-map.js unchanged).
- New EN/FIL words in `lang/{en,fil}/redesign.php` only.

### Gaps (design shows something we do not have)

| # | Design | Now | Why not built | Needed to close | Status |
|---|--------|-----|---------------|-----------------|--------|
| PA1 | Day cards with the high temperature (29°…32°) and "92% rain" | Day, date, icon, condition, rain in words | Same as D4: no per-day temperature / rain % in `week()` | Add them to `week()` | Open |
| PA2 | "Best field-work window: Sunday morning" + "See detailed forecast" | Latest planting advice + "See all" (to Advisories) | Same as D6 | A field-work-window rule | Open |
| PA3 | "Yesterday's forecast · Was the cloudy forecast right?" card always on the page | Shown only when `WeatherFeedbackService` has a pending prompt (unchanged) | Behaviour | none | Kept |
| PA4 | Yield comparison card (expected vs usual bars) in Season insights | Shown only when the page has two or more figures (`compare`), unchanged | Data | none | Kept |
| PA5 | Footer line "iClimate · Municipal Agriculture Office of Lian · Forecast data updated 8:32 AM" | Not added | The "updated" time per page would be new data on the footer | Your decision | Open |
| PA6 | Advisories "Updated Nov 25 · 11:10 PM" chip and the All / Weather / Planting / Announcements pills with counts | The type pills only when there is more than one type; no page-level updated chip | Same as A1; the page has no single "updated" time | Your decision | Open |
| PA7 | Explore "Low data confidence" bar and the Data quality card | Unchanged (E1) | No confidence measure | A confidence measure | Open |
| PA8 | Explore month bars with a number tile on the left | No tile (the design's tile shows the month number, which adds nothing) | none | none | Kept |
| PA9 | Varieties hero "Good to know" panel, All / Hybrid / Inbred toggle, "526 NSIC varieties" chip | Unchanged (V1-V3) | Same as before | Same as before | Open |
| PA10 | Yield "Your predictions" as a list of rows with an outlook pill | The existing table (same facts) | Restyling the table into rows is possible; left as a table for this phase | Your decision | Open |
| PA11 | My Farm farm card "View schedule" and the "2 of 4 complete" bar | Not shown (M1, M2) | Same as before | Same as before | Open |

### Flagged, not changed (outside UI-only scope)

- **Heat Map:** on the screenshot server the farmer hero said "Humayingan — Low Risk" while the map tinted Humayingan
  moderate. The two come from different services; check on real data.
- **Dashboard hero:** "Your next planting window begins in N days … Plan to plant around <date>" is built from the
  crop tile (days to the next planting, or to harvest) plus a fixed sentence about rain (2026-11-29 morning commits). If
  the tile is "days to harvest", the label and date read as a planting date. Please confirm the wording.

### Tests

No test was changed in P-A. Full PHPUnit before P-A (HEAD d812502b): 35 failed, 7 skipped, 1795 passed; the failures
were already there (FarmerHomeTest, FarmerHomeKpisTest, FarmerYieldEstimateTest, advisory source tests, …). After P-A:
34 failed, 5 skipped, 1798 passed: the same failures minus one chatbot test that passed this run; none new.
Playwright after P-A: 182 passed, 18 skipped, 6 failed. The same 6 fail on HEAD d812502b, unrelated to P-A:
`live-clock.spec.mjs` (both roles, both sizes) stops on `ReferenceError: width is not defined` in the spec itself, and
`farmer-kpi-modal.spec.mjs` clicks the first `[data-panel]` card, which is the crop tile the Planting outlook hero hides.

## Second design version: P-B MAO screens (all MAO pages)

### Changes made (UI only)

- **Type scale** now also covers MAO page content (same values as farmers).
- **One staff layer for every MAO page**, in or out of the prototype, through the shared markup the pages already use
  (no per-page rewrite): the header bands (`.page-hero` in `crud/*` and forms, `<x-shared.page-header>` / `.mfd-header`
  on 22 staff pages, the dashboard's `.mtd-header`, Model evaluation's `.me-hero`) become the prototype's deep-green
  staff hero (eyebrow, white title, description, chips, light buttons; the main action white). `.ic-tabs` and
  `.itp-subtabs` become underline tabs. Cards, section headings (20px), tables (flush, #f6f8f5 head, 14px rows), filter
  panels, form fields (44px), pagination and empty states follow the tokens. Pages not in the prototype use the closest
  pattern: lists and records → Records & Reports; approvals, verification, associations, alerts, Climora feedback,
  personnel, activity log → Farmers & Approvals; planner, announcements, every create/edit form, profile → Advisories &
  Planner; messages and notifications → the same cards and hero.
- Staff pages use the full content width (the prototype has no narrower column).
- **Model evaluation:** its section tabs moved under the page hero (markup order), as on the other staff pages.
- **Rice Varieties (staff):** "Manage varieties" is a normal button, not a full-width bar.
- **Wide record tables:** `ui-enhancements.js` first tightens a too-wide table (`.ic-table-compact`), then falls back
  to the card list. The new cell padding had blocked the tightening (Rice Production fell back to cards at 1280);
  compact mode now overrides it again.
- **Fixed in passing (existing bug, CSS only):** on Farmer Profile create/edit, the organization tick list was squeezed
  to 0px beside the floated `<legend>` and spilled out of the card; it now spans the card.

### Gaps and decisions (MAO)

| # | Design | Now | Why not built | Needed to close | Status |
|---|--------|-----|---------------|-----------------|--------|
| PB1 | Staff Heat Map with title block, green overview hero and the farmer-style layout | Map-first page with the screen-reader title only (styled with the tokens) | `HeatMapPageTest::test_the_map_opens_first_with_nothing_above_it…` pins "nothing visible above the map" for staff; that is a layout assertion, not a selector, so it was not changed (same as H3) | Your decision; if yes, that test's rule changes | Open |
| PB2 | Dashboard: 8 KPI tiles (area planted, expected yield, rice production …) | The tiles the dashboard service returns (6 with the test data) | Data | none | Kept |
| PB3 | Dashboard "Weather impact on yield": blue (wet) / green (dry) bars | Bars draw black: the colour array is empty when the chart's data is filled by another update path | Chart data logic (existing bug, also on HEAD) | Fix the update so colours are set with the data | Open |
| PB4 | Forecast hero "Now in Lian 29°C · Feels like 32°" on the right, chips "All barangays / Updated …" | The page header (title, description) | The page has no current-reading block in the header | Your decision | Open |
| PB5 | Forecast "Selected day" detail and "Field-work window: Wednesday morning · Prepare guidance" | Day cards only | No field-work-window rule (same as D6) | A rule | Open |
| PB6 | Records summary tiles (Total records, Months covered, Date range, Primary source) and "Showing N sample rows" | Filters card + records card with "Showing x–y of z" | Counts per tab are not on the crud page | Counts in the crud controller | Open |
| PB7 | Farmers & Approvals summary tiles ("Waiting / Approved this session / Rejected this session") | Waiting / Approved / Rejected sub-tabs with the waiting count | "This session" counts do not exist | none | Kept |
| PB8 | Advisories & Planner: "18 advisories need approval" queue cards with Review | The existing To approve tab list | Same data, existing layout kept | none | Kept |
| PB9 | Staff Rice Varieties "Catalog management" hero with metrics (526 / 214 / 312 / 8 locally recommended) and "Publish record" | Title block, Manage varieties, catalog | No "locally recommended" or publish state | Data + feature | Open |
| PB10 | Model evaluation "Validation readiness 0 of 30" bar | The existing insufficient-data notice and counts | Same facts, no bar | Your decision | Open |
| PB11 | Workspace chip "MAO Staff" in the top bar | Top bar unchanged | Keep-unchanged rule | none | Kept |

### Tests (P-B)

No test was changed in P-B.
Full PHPUnit after P-B: 34 failed, 5 skipped, 1798 passed, all failures already on HEAD d812502b, none new.
Playwright after P-B: 182 passed, 18 skipped, 6 failed (the same 6 as on HEAD, see P-A). During P-B one more spec
failed (`critical-workflows.spec.mjs`, assign chairman): the larger cell padding made the association table use
pinned action cells, and the next row's cell covered the open chairman list. Fixed in CSS (the cell with an open list
is raised); the spec was not changed and passes again.
- Found, not changed: the MAO dashboard "Weather impact" bars draw black (PB3).

## MAO Figma pass, Forecast module (2026-11-30, branch ui-mao-dashboard-redesign)

Done (MAO only; farmer and IT views unchanged, pixel-checked for farmers): the Forecast-module hero on all five tabs
(chips, "Now in Lian" from the stored current reading, read only), Figma tabs, card headings with eyebrows, the
Forecast guidance panel and daily-outlook cards, the Weather analysis range panel, the Impact analysis result
(headline, three tiles, plain reading, r bars, pills), Yield forecast form/history/follow-up with empty states, and the
Model evaluation report card, readiness bar, stat icons and "Evaluation use" column.

Left out on purpose (no data or feature behind them; owner decision: leave out and list):
- Forecast tab "Selected day" detail and "Field-work window / Prepare guidance": no day-selection or field-window logic.
- Weather analysis notes card: added on owner request (2026-11-30). Wettest = the six months in a row with the most
  rain in the charts' series, with their share of the year's rain; warmest = the two months in a row with the highest
  average temperature; shown only when 10+ months have values. The planning note is fixed text.
- Yield forecast "Weather-informed model" badge: a claim about the model the page does not verify.
- Model evaluation "Deployed model" tiles with Version/Trained dates and the "Active" badge: the page shows the model
  file and its saved date only.
- "Now in Lian" shows "Feels like" only when the stored reading has it; otherwise humidity.
- PB3 (dashboard weather-impact bars black) was fixed in 95f0ff46.

## MAO Figma pass, Records & Reports (2026-11-30)

Done (MAO only; other lists on crud.index unchanged): Figma records hero with a count chip, summary cards, an open
filter card, "Database / Records" card with status pills on Climate records and Rice production; Barangay records hero,
icon KPI cards and a "Directory" list (edit stays inline); Reports hero, five source tiles and the Report builder card.

Figures: Climate = all rows, distinct year-months, year range, most common source. Rice = rows, and for the latest year
the total harvest, planted area and tons ÷ area from ONE source only (the published dataset when it has totals for that
year, else the MAO-entered rows) — the two describe the same harvests and would double-count if summed.

Left out (no data or feature behind them):
- Barangays "Coverage map" (Figma shows sample polygons; this page has no map). The Heat Map is the map.
- Barangays Figma "High-risk areas" uses the MAO classification ("Classified High risk"), not the weekly forecast.
- Reports "About this report" card: no per-report description text exists.

## MAO Figma pass, Farmers & Approvals (2026-11-30)

Done (MAO only): registry heroes with count chips on all five tabs; waiting counts on the Account Requests and Farm
Verification tabs; one panel per queue with summary tiles, status pills + search, and rows (initials avatar on
account requests); "Registry structure / Farmers by association" card; Association reports section headings.

Changed from Figma, on purpose: "Approved / Rejected this session" and "Linked this session" have no data — the tiles
show all-time Approved / Rejected totals instead (same MAO scope as the list), and Association requests shows Waiting
+ Associations available only. Farm verification tiles: Pending, Approved, Reported area pending (sum of known
hectares of pending farms), Missing map pins (pending farms with no pin and no boundary).
Not changed: the requests stay a table (Figma shows label/value row cards); the Association reports period list and
association table keep their current layout under the new headings.

## MAO Figma pass, Rice Varieties (2026-11-30)

Done (MAO only; farmer page pixel-identical): Figma title copy, "Catalog management" banner (Manage varieties, Add
variety record), four summary cards from one grouped count of active varieties by type, "Catalog records" heading
with "Showing N of M".
Left out: "Print catalog" (no print route) and "Locally recommended" (no recommendation data) — the fourth card shows
"Other types" (traditional / unlisted) instead. The All / Hybrid / Inbred toggle stays inside the existing Filters panel.

## Farmer dashboard, Figma follow-up (2026-11-30, owner choices)

Applied: "Weather now" card (icon tile, temperature + Feels, condition, rain % / wind km/h / humidity row from the stored
reading; words when a number is missing — FarmerDashboardService::weather now also returns feels_like, humidity,
wind_kmh, rain_chance); KPI row ordered Farm size, Expected harvest, Rainy days, Yield outlook with place figures only
filling the row to four (FarmerHomeKpisTest expectation updated); Yield comparison card (estimate vs Lian's usual,
bars + difference line, only when both exist; otherwise the old comparison chart); page footer with the reading time.
Not applied (owner choice): day cards with temperature / rain % and moving the 7 / 14 days toggle.
The "Yesterday's forecast" card already exists; it shows only when the farmer has a forecast question waiting.

## Farmer pages + staff Heat Map, Figma batch (2026-11-30)

Checked against the Figma screens with a farm and saved estimates (throwaway DB): Yield prediction, My farm, Explore
results and Rice varieties already follow the design (ported in P-A); the yield page's "Your estimate vs Usual in
Lian" scale, gap tile and Normal / At risk pills appear whenever an estimate has a usual-yield value.
Added: Rice varieties "Good to know" tip beside "Which rice did you plant?", catalog count chip and All / Hybrid /
Inbred switch (same "type" filter as the Filters panel); Explore "data confidence" bar (2 or fewer farms = low, same rule
as the service's "Few farms" note; 3–9 moderate; 10+ good — the 10 is a design choice).
Not changed: staff Heat Map title stays "Heat Map" (not "Lian crop risk map": HeatMapTerminologyTest forbids "Risk
Map" on pages); its overview banner and toolbar were done in fbe8570d. My farm keeps Edit / Remove Farm (Figma shows
Edit farm / View schedule; Schedule is the tab). Season comparison "−22% vs usual yield" chip and "forecast wetter than
the last five" note not added (no per-season rain forecast to compare).

## Farmer dashboard, "Was the forecast right?" card (2026-11-30)

Done (UI only, farmer dashboard only; the Forecast page keeps its plain survey): the "Yesterday's forecast" label moved
inside the card (so "Skip for now" no longer leaves an empty box), the forecast in the question ("Was the cloudy
forecast right?"), full date, Figma answer words, square answer cards with a green dot, a line above "What really
happened?" with a hint and an icon per weather, "Send feedback" pale until an answer is picked (still clickable; the
browser asks for an answer), "Takes less than 10 seconds". Answer values, the save and the skip are unchanged.
Filipino keeps the tested words "Tama / Medyo tama / Mali" and "Laktawan muna".

Not changed: the 7-day strip's rain percentages (owner declined day-card numbers) and "Best field-work window" (D6).

## Farmer dashboard, Season insights + Local support (2026-11-30)

Done (UI only): sentence-case card titles at the Figma size with a line under each ("Chance of rain this week ·
Daily chance of rain · <place>", "My harvest per season · Your recorded harvests", "Next 14 days · Temperature and
chance of rain · <place>"), "No records yet" at the top right of an empty harvest card, "Learn more" at the top right,
"Your MAO field team" with contact cards (name first, then role and phone; no colon on the dashboard only; the profile
page keeps "Your MAO personnel"). English and Filipino.

Not changed: the "Stable" chip on the rain chart (no rule says what "stable" means), the place stays the forecast
location (Lian) instead of the farmer's barangay (the forecast is for Lian, not per barangay), the 14-day chart's
drawing and second axis, and "Help us improve" (kept; not in Figma). Yield comparison shows only with a current-season
estimate (unchanged from 8754f090).

Follow-up (owner: "make sure to implement this"): the Yield comparison card is now always shown when Lian's usual yield
is known, so "Next 14 days" and "Yield comparison" share a row as in Figma. With no estimate for this season the
Expected row shows "—" with an empty bar and the note reads "No estimate for this season yet. Get an estimate on Yield
prediction…" (no made-up number). "Learn more" on the card opens the Yield prediction page.

Follow-up 2 (owner asked for all three):
- "Stable" chip on "Chance of rain this week". Rule (chosen here, change if wanted): average chance of rain of the last
  three days minus the first three days; +15 points or more = "Getting wetter", −15 or less = "Getting drier", else
  "Stable". Needs at least 6 days. Hover text explains it.
- Next 14 days: Figma line style (smooth solid temperature #b5582a, dashed rain #4a7088, line legend), one temperature
  axis; the right rain axis is hidden (rain still drawn on 0–100 %, the tooltip gives the % per day).
- "Learn more" without the ⓘ on the farmer dashboard charts: chart-explainer.js gained data-chart-info-style="text" +
  data-chart-info-label; every other chart keeps "ⓘ Learn More".
