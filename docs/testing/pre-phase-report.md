# Pre-Phase testing report

Date: 3 December 2026. Branch: `main`. Code tested: `2ec2bd91` (merge of PR #77). Later commits on `main` changed documents only.

**Result:** the code on `main` is green and the environment checks pass. The open items at the end do not stop Phase 0.

## 1. Fixed in PR #77

| Area | Fix |
|---|---|
| Security | Symfony packages updated; `composer audit` finds no advisories |
| `iclimate:verify-yield-model` | Works with Windows paths |
| Browser tests | Personal screenshot path removed; server starts reliably on Windows (views compiled under the names pages look for) |
| JS test, favicon | JS test fixed; favicon is the iClimate logo |
| Build | `npm run build` works in cmd |
| Python | Project `.venv` set up |
| Yield page | 500 error fixed (`$isFil` was not defined) |
| Forecast page | Single value and range, e.g. `4.50 t/ha (80% range 3.61–4.89)` |
| Labels | "80% range" / "80% saklaw" instead of "(preliminary)" |
| RF v2, no farm area | t/ha result with no total; chat works for a farmer with no farm size; a barangay's area is never used as the farm's |
| Missing-climate message | Checks only the inputs RF v2 needs |
| Last harvest | `5.50 t/ha (16.50 tons from 3 ha)` with the area saved with that harvest; only t/ha when none was saved |
| Tests strengthened | `FarmerYieldEstimateTest`, `FarmerHomeTest` (yield card; rain in Today's card only), `FarmerNaicelFeaturesTest`, `FarmerYieldAndExploreFeaturesTest` |
| Tests updated or added | `AiPredictionReadOnlyTest`, `PredictionsPageTest`, `SystemHealthTest`; new `YieldWithoutFarmAreaTest` |
| Test isolation | `GROQ_ENABLED=false`, real requests blocked, service calls faked in 19 test files |
| GitHub checks | Install was blocked by the database guard; CI now uses `APP_ENV=local`, and `BACKUP_DB_DATABASE` in `.env.example` is blank |

## 2. Final check results on main

| Check | Passed | Failed | Skipped |
|---|---:|---:|---:|
| composer install, composer audit | no advisories | 0 | – |
| php artisan test | 1,848 | 0 | 15 |
| iclimate:verify-yield-model | ran; result PENDING | 0 | – |
| npm ci, npm run build (cmd) | built | 0 | – |
| JS tests | 31 | 0 | 0 |
| Browser tests (desktop and phone) | 190 | 0 | 18 |
| GitHub Check and Browser tests | green on `2ec2bd91` and `a027cf7e` | 0 | – |

The totals match the last green run on `ui`. These ran on 2 December, before Avast was removed; the code has not changed since.

## 3. Skipped tests

All 33 were skipped before this work: the skip lines were added between 4 October and 22 November 2026.

### PHP (15)

| File | Test | Reason | Related TC |
|---|---|---|---|
| DatabaseBackupTest | backup files and folder are readable only by their owner | POSIX file modes only | TC-REL-001 |
| DatabaseBackupTest | a new backup folder is created owner only | POSIX file modes only | TC-REL-001 |
| OffsiteBackupTest | the newest backup is encrypted verified copied and recorded | Windows ignores chmod 600 | TC-REL-002 |
| OffsiteBackupTest | old copies are pruned but the newest is kept | Windows ignores chmod 600 | TC-REL-002 |
| OffsiteBackupTest | a target inside the backup directory is refused | Windows ignores chmod 600 | TC-REL-002 |
| PythonChatDeadlineTest | slow local inference cannot exceed the remaining chat budget | needs a POSIX executable | TC-AI-016 |
| PythonRuntimeTest | the candidate prediction controller runs the python that python runtime resolves | needs a POSIX shell script | – |
| PythonRuntimeTest | a python outside the project virtualenvs never inherits an activated virtualenv (3 data sets) | needs a POSIX shell script | – |
| TimestampRefreshMigrationTest | no triggers are created and the columns refresh natively | needs MySQL/MariaDB | – |
| TimestampRefreshMigrationTest | planting advisory metadata has no json check left on either engine | needs MySQL/MariaDB | – |
| TimestampRefreshMigrationTest | json columns keep the written text on every engine | needs MySQL/MariaDB | – |
| TimestampRefreshMigrationTest | an explicit fetch time written by the application is kept | needs MySQL/MariaDB | – |
| TimestampRefreshMigrationTest | the migration removes triggers left by its first version without touching rows | needs MySQL/MariaDB | – |

### Browser (18)

| Skipped on | File | Test | Reason | Related TC |
|---|---|---|---|---|
| Desktop | crud-mobile | mao CRUD lists render compact mobile cards | phone layout only | TC-CMP-002 |
| Desktop | landing | N12 mobile drawer; N13 Tab stays in the drawer; N14 drawer Log in (3 tests) | drawer is on phones only | TC-CMP-004 |
| Desktop | mobile-navigation | farmer; mao (2 tests) | phone navigation only | TC-CMP-004 |
| Desktop and phone | prediction-trace | prediction request persists and renders a safe result (2 skips) | needs a separate ML acceptance service | Section 8 |
| Phone | landing | N7; N16; N17; K6; K7; S3; G2 at 1280x800; G2 at 1440x900; G2 at every size; X2 (10 tests) | desktop layout, or the test sets its own sizes and runs once on desktop | TC-CMP-002 |

## 4. Test case changes: 540 to 569

- `docs/iClimate-Test-Cases.md` was converted from the Word document (540 cases), then aligned with the Association Chairman and MAO Head roles.
- 29 cases were added. Every original TC ID was kept. All changes are listed in `docs/testing/test-case-changes.md`.
- TC-SRV-009, TC-SRV-010 and TC-RPT-020 have no matching page now and will be BLOCKED in Phase 2.

## 5. Database changes

No account or record was changed by hand. All six account decisions are "skip for now". The approved queue test row was removed when the job ran; after the backup, the 6 waiting jobs and the scheduler updated weather, forecast and risk data as designed.

## 6. Environment check (3 December 2026)

| Check | Result |
|---|---|
| Open-Meteo from PHP, SSL verification on | HTTP 200, certificate verified |
| FastAPI on 8010 with the project `.venv` | RF v2 loaded; test request 4.21 t/ha (80% range 3.32–4.60) |
| Queue | Test job ran and its row was removed; `analytics` queue stayed at 6, failed jobs at 6 |
| Scheduler | 26 tasks; `schedule:work` running |
| Services | FastAPI 8010, website 8001, Reverb 8080, queue worker and scheduler all running from this project |
| Deleted files | None |
| Windows Defender and Firewall | On; no detections found. The project folder is an exclusion, so Defender does not scan it |
| Downloads copy | Nothing running; ports 8000 and 8010 were free before the services started |

### Antivirus problem and fix

Avast detected `tests/Feature/AIChatTest.php` and `bootstrap/app.php` as `IDP.Generic`, a behavior detection, and moved them to quarantine. They are unchanged project files, so the detections are treated as false positives. Avast's HTTPS scanning also broke PHP's certificate check. The owner removed Avast and uses Windows Defender. Both files are back and match git. SSL verification was never turned off.

### Second copy of the project

The copy in the Downloads folder was using ports 8000 and 8010. Its "iClimate Services" scheduled task is now disabled.

### Waiting and failed jobs (read only; not run or deleted)

| Jobs | What | Note |
|---|---|---|
| Waiting 322, 323, 325, 326, 327 | `RefreshBarangayRiskMap` (1 December) | Refreshes barangay risk |
| Waiting 324 | `GenerateMonthlyWeatherForecast` for March 2027 (1 December) | Prepares one month's weather forecast |
| Failed 4, 5 | `PrepareFarmerYieldEstimate` (7 October) | `PageCache::userVersion()` did not exist then; it does now |
| Failed 6, 7, 8, 9 | `RunPythonAnalytics` (15 October) | FastAPI on 8010 could not be reached. The errors name the Downloads copy |

The table shows the state before the queue worker started. Result on 3 December (00:34 to 00:35): all 6 waiting jobs ran, the queue is empty and there is no new failed job. The March 2027 forecast is ready and barangay risk was refreshed.

## 7. Still open

- **Yield model decision:** old model or RF v2 (see `docs/testing/yield-model-comparison.md`). On equal terms the old model scores better; both are weak.
- `iclimate:verify-yield-model` still checks the old model file by default.
- `YieldModelGate` still uses the old model's input ranges.
- The farmer dashboard card still asks for a farm size even though RF v2 does not need one.
- `iclimate:verify-yield-model` result is PENDING (no independent harvest records yet).
- The six account decisions (accounts 6, 11, 12; barangay of user 10, staff 24 and 25) are skipped for now.
- Decide whether to clear the 6 old failed jobs. The 6 waiting jobs ran with no new failure (section 6).
- `iclimate:backup-database` fails with "Access denied" for the `iclimate_backup` MySQL account on this PC. TC-REL-001 (and possibly TC-REL-002 and TC-REL-004) and the nightly scheduled backup will fail here until that account is set up. Manual backup made with mysqldump: `iclimate_laravel_2026-12-03_002326.sql` (203,355,903 bytes, SHA-256 `ca2f653e733ad3fcb2110fd5535bf6e89be8536b24fef2fce68fb95bbaf19fae`), copied to the owner's OneDrive folder `iclimate-backups`; size and SHA-256 match.
- `iclimate:health` reports FAIL for backup (above) and, right after start, for the scheduler (last weather fetch was about 47 days ago). It also warns that off-site backup is not set up, the shared-password lockdown is off and 8 of 18 forecast months are missing (first 2027-10).
- The log shows "Dashboard preparation failed" for `mao-operations` ("Array to string conversion") and "weather model failed" in the drought risk refresh, which then used the stored forecast. Not investigated yet.
- October's failed jobs name the Downloads copy, so it has used the `iclimate_laravel` database. Keep it stopped during testing.
- `ApprovedFarmerNotificationsTest` (4 tests) is new and passes (`052bda5e`). It found no bug: approved farmers get advisory alerts, farmer notifications and chairman reminders.
- TC-PAD-008 expects the status "Approved", but approving an advisory publishes it at once. Expect this gap in testing.
- GitHub warns that its actions target Node.js 20.
- Why GitHub checks failed from 31 October to 18 November is unknown.
