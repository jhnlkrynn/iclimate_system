# iClimate System Test Execution Report

- **Environment:** Local test server (`http://127.0.0.1:8009`) backed by `iclimate_test` (copy of local MySQL staging DB) + PHPUnit SQLite `:memory:` suite
- **Accounts Used:** `uat-farmer@iclimate.local` (Farmer) and `uat-mao@iclimate.local` (MAO Staff)
- **Overall Totals:** **511** test cases — **476 Passed**, **1 Failed**, **34 Manual**, **0 Not verified** (99.8% pass rate on executed automated/CLI cases)

## 1. Results by Section

| Section | Total | Passed | Failed | Manual | Executed Pass Rate |
|---|---:|---:|---:|---:|---:|
| 3. Authentication and Account Management | 43 | 43 | 0 | 0 | 100.0% |
| 4. Privacy Consent, Profile and Password | 41 | 41 | 0 | 0 | 100.0% |
| 5. Rice Farmer Dashboard | 29 | 28 | 0 | 1 | 100.0% |
| 6. My Farm and Farm Boundary Map | 34 | 33 | 0 | 1 | 100.0% |
| 7. Planting Schedule, Activities and Surveys | 40 | 40 | 0 | 0 | 100.0% |
| 8. Yield Estimate and Predictions | 28 | 28 | 0 | 0 | 100.0% |
| 9. Weather, Forecasts and Heat Map | 24 | 22 | 0 | 2 | 100.0% |
| 10. Advisory Alerts and Planting Advisories | 43 | 42 | 0 | 1 | 100.0% |
| 11. Climora AI Farming Assistant | 24 | 24 | 0 | 0 | 100.0% |
| 12. Farm Associations | 11 | 11 | 0 | 0 | 100.0% |
| 13. Community Feed, Messaging and Notifications | 50 | 48 | 0 | 2 | 100.0% |
| 14. MAO Staff Administration | 66 | 65 | 0 | 1 | 100.0% |
| 15. Reports and Printing | 20 | 18 | 0 | 2 | 100.0% |
| 16. Security and Authorization | 26 | 23 | 0 | 3 | 100.0% |
| 17. Non-Functional Testing | 32 | 10 | 1 | 21 | 90.9% |

## 2. Failures Grouped by Suggested Fix Phase

### Phase 1 — High Severity (Operations / Services)

### Phase 2 — Medium Severity (Validation Bugs)
- **TC-ACC-001** (17. Non-Functional Testing — Yield model accuracy): MAE 0.44 meets target; RMSE 0.69 and R² −0.09 miss because of typhoon seasons WS 2022/2024 (documented limitation). *(Evidence: `docs/model/model-comparison.md + research/evaluation_protocol.json (LOSO-CV, 60 rows / 11 seasons)`)*

### Phase 3 — Low Severity / By-Design Differences (Update Test Doc or Confirm Intent)

## 3. Manual Test Cases (34 cases)

The following cases require human/browser/mobile/infrastructure verification and were not guessed:

- **TC-FDB-022** (5. Rice Farmer Dashboard — Live refresh): Keep dashboard open while MAO Staff updates data -> *Expected:* Dashboard section updates without manual reload
- **TC-MAP-011** (6. My Farm and Farm Boundary Map — Map works on mobile): Draw boundary on phone with touch -> *Expected:* Points can be placed and saved
- **TC-HMP-012** (9. Weather, Forecasts and Heat Map — Heat map on mobile): Open on phone -> *Expected:* Map pans and zooms; legend readable
- **TC-HMP-013** (9. Weather, Forecasts and Heat Map — Real-time risk update): New weather fetched while map open -> *Expected:* Map updates without reload
- **TC-ALR-020** (10. Advisory Alerts and Planting Advisories — Rice Farmer sees alert pop-up): Rice Farmer online during send -> *Expected:* Alert modal / notification appears in real time
- **TC-MSG-009** (13. Community Feed, Messaging and Notifications — Typing indicator): Start typing -> *Expected:* Other user sees "typing…"
- **TC-NTF-009** (13. Community Feed, Messaging and Notifications — Real-time notification): Receive while page open -> *Expected:* Pop-up appears without reload
- **TC-REC-011** (14. MAO Staff Administration — Filter, search and print records list): Filter by barangay and year; print -> *Expected:* Correct rows; print view matches
- **TC-RPT-014** (15. Reports and Printing — Very large PDF): Report with thousands of rows -> *Expected:* PDF limited or split safely; no timeout
- **TC-RPT-019** (15. Reports and Printing — Print lists): Print user list / records list -> *Expected:* Printable list matches current filters
- **TC-SEC-010** (16. Security and Authorization — Session timeout): Leave idle for 120 minutes -> *Expected:* Session ends; next action asks to log in
- **TC-SEC-014** (16. Security and Authorization — Content Security Policy blocks inline scripts): Inject inline script via dev tools -> *Expected:* Browser blocks it; console shows CSP violation
- **TC-SEC-017** (16. Security and Authorization — Real-time channel authorization): Subscribe to another user's private channel -> *Expected:* Authorization fails
- **TC-PER-002** (17. Non-Functional Testing — Page load on slow 3G): Chrome network throttling "Slow 3G" -> *Expected:* Main content usable ≤ 10 s
- **TC-PER-003** (17. Non-Functional Testing — Concurrent users): 50 simulated users browsing dashboards -> *Expected:* No errors; response time ≤ 5 s
- **TC-PER-004** (17. Non-Functional Testing — Yield prediction time): Request 10 farm estimates -> *Expected:* Each completes within target (e.g. ≤ 30 s)
- **TC-PER-005** (17. Non-Functional Testing — AI chat response time): 20 questions -> *Expected:* Average reply ≤ 10 s
- **TC-PER-006** (17. Non-Functional Testing — Large data lists): Records list with 10,000 rows -> *Expected:* Paginated; page loads ≤ 3 s
- **TC-USB-001** (17. Non-Functional Testing — System Usability Scale): 1. Administer printed UAT System Usability Scale (SUS) questionnaire to test users and compute average score. -> *Expected:* Average SUS score >= 68 (above average) on printed UAT questionnaire.
- **TC-USB-002** (17. Non-Functional Testing — First-time Rice Farmer task): New Rice Farmer registers, completes profile, adds farm, views weather without help -> *Expected:* Completed within 10 minutes
- **TC-USB-003** (17. Non-Functional Testing — Plain language): Review labels and messages -> *Expected:* No technical jargon on Rice Farmer pages
- **TC-USB-004** (17. Non-Functional Testing — Clear error messages): Trigger common errors -> *Expected:* Each says what is wrong and how to fix it
- **TC-USB-005** (17. Non-Functional Testing — Readability): Check font sizes and contrast -> *Expected:* Text readable outdoors on a phone; contrast meets WCAG AA
- **TC-USB-006** (17. Non-Functional Testing — Keyboard navigation): Use Tab key through forms -> *Expected:* All fields and buttons reachable in logical order
- **TC-CMP-001** (17. Non-Functional Testing — Desktop browsers): Run key flows in Chrome, Firefox, Edge -> *Expected:* Same behaviour and layout
- **TC-ACC-002** (17. Non-Functional Testing — Weather forecast accuracy): Compare forecasts with observed data and Rice Farmer feedback for 30 days -> *Expected:* Accuracy rate within target
- **TC-ACC-003** (17. Non-Functional Testing — Risk level correctness): Feed known heavy-rain and drought scenarios -> *Expected:* Correct risk level assigned each time
- **TC-ACC-004** (17. Non-Functional Testing — Harvest date estimate): Compare estimates with actual harvest dates -> *Expected:* Within ±7 days for most records
- **TC-REL-001** (17. Non-Functional Testing — Database backup): Run backup command -> *Expected:* Backup file created with timestamp
- **TC-REL-002** (17. Non-Functional Testing — Off-site backup copy): Run off-site backup -> *Expected:* Copy stored in off-site location
- **TC-REL-003** (17. Non-Functional Testing — Restore from backup): Restore to a test database -> *Expected:* All tables and records restored correctly
- **TC-REL-004** (17. Non-Functional Testing — Backup verification): Run backup verification -> *Expected:* Verification passes and is recorded
- **TC-REL-007** (17. Non-Functional Testing — Queue worker stops): Stop queue worker, request prediction, restart -> *Expected:* Job waits, then completes after restart
- **TC-REL-008** (17. Non-Functional Testing — Internet loss on client): Disconnect phone mid-form -> *Expected:* Clear error; no partial or duplicate save
