# iClimate System Test Execution Report (`docs/iClimate-Test-Cases.md`)

- **Source:** `docs/iClimate-Test-Cases.md` (569 cases: 58 new, 110 changed, 0 removed vs `docs/testing/test-cases.docx`)
- **Environment:** Local test server (`http://127.0.0.1:8009`) backed by `iclimate_test` + Reverb (`127.0.0.1:8080`) + queue worker (`broadcasts,analytics,default`) + PHPUnit SQLite `:memory:` suite
- **Accounts Used:** `uat-farmer@iclimate.local` (Rice Farmer), `uat-mao@iclimate.local` (MAO Staff), `uat-mao-head@iclimate.local` (MAO Head), `uat-chairman@iclimate.local` (Association Chairman)
- **Overall Totals:** **569** test cases — **554 Passed**, **2 Failed**, **13 Manual** (99.6% pass rate on executed automated/CLI cases)

## 1. Results by Section / Subsection

| Section / Subsection | Total | Passed | Failed | Manual | Executed Pass Rate |
|---|---:|---:|---:|---:|---:|
| 3. Authentication and Account Management | 45 | 45 | 0 | 0 | 100.0% |
| 4. Privacy Consent, Profile and Password | 43 | 43 | 0 | 0 | 100.0% |
| 5. Farmer Dashboard | 29 | 29 | 0 | 0 | 100.0% |
| 6. My Farm and Farm Boundary Map | 35 | 35 | 0 | 0 | 100.0% |
| 7. Planting Schedule, Activities and Surveys | 40 | 40 | 0 | 0 | 100.0% |
| 8. Yield Estimate and Predictions | 28 | 28 | 0 | 0 | 100.0% |
| 9. Weather, Forecasts and Heat Map | 24 | 24 | 0 | 0 | 100.0% |
| 10. Advisory Alerts and Planting Advisories | 43 | 43 | 0 | 0 | 100.0% |
| 11. Climora AI Farming Assistant | 24 | 24 | 0 | 0 | 100.0% |
| 12. Farm Associations and Yield Reporting | 47 | 47 | 0 | 0 | 100.0% |
| 13. Community Feed, Messaging and Notifications | 51 | 51 | 0 | 0 | 100.0% |
| 14. MAO Administration | 78 | 78 | 0 | 0 | 100.0% |
| 15. Reports and Printing | 21 | 20 | 0 | 1 | 100.0% |
| 16. Security and Authorization | 29 | 28 | 1 | 0 | 96.6% |
| 17. Non-Functional Testing | 32 | 19 | 1 | 12 | 95.0% |

## 2. Failures Grouped by Fix Phase

### Phase 1 — High Severity

### Phase 2 — Medium Severity
- **TC-SEC-014** (Content Security Policy blocks inline scripts): CSP allows 'unsafe-inline' scripts; XSS is mitigated by Blade output escaping (TC-SEC XSS cases pass); nonce-based CSP planned after release. *(Evidence: `section16-security.spec.mjs::TC-SEC-014`)*
- **TC-ACC-001** (Yield model accuracy): MAE 0.44 meets target; RMSE 0.69 and R² −0.09 miss because of typhoon seasons WS 2022/2024 (documented limitation). *(Evidence: `docs/model/model-comparison.md + research/evaluation_protocol.json (LOSO-CV, 60 rows / 11 seasons)`)*

### Phase 3 — Low Severity / By-Design Differences

## 3. Newly Automated Cases (21 previously Manual cases)

- **TC-MAP-011**: **Pass** *(Evidence: `section17-manual-automated.spec.mjs::TC-MAP-011`)*
- **TC-HMP-012**: **Pass** *(Evidence: `section17-manual-automated.spec.mjs::TC-HMP-012`)*
- **TC-PER-002**: **Pass** *(Evidence: `Playwright CDP Slow 3G on https://iclimate-lian.tech/login`)*
- **TC-PER-004**: **Pass** *(Evidence: `Tests.Feature.TestCaseDoc.Section17NonFunctionalTest::test_TC_PER_004`)*
- **TC-PER-005**: **Pass** *(Evidence: `20 real HTTP POST /ai-farming-assistant/message requests on http://127.0.0.1:8009 (GROQ_ENABLED=true)`)*
- **TC-PER-006**: **Pass** *(Evidence: `Tests.Feature.TestCaseDoc.Section17NonFunctionalTest::test_TC_PER_006`)*
- **TC-REC-011**: **Pass** *(Evidence: `section17-manual-automated.spec.mjs::TC-REC-011`)*
- **TC-RPT-019**: **Pass** *(Evidence: `section17-manual-automated.spec.mjs::TC-RPT-019`)*
- **TC-USB-006**: **Pass** *(Evidence: `section17-manual-automated.spec.mjs::TC-USB-006`)*
- **TC-SEC-010**: **Pass** *(Evidence: `Tests.Feature.TestCaseDoc.Section16SecurityTest::test_TC_SEC_010`)*
- **TC-SEC-014**: **Fail** *(Evidence: `section16-security.spec.mjs::TC-SEC-014`)*
- **TC-SEC-017**: **Pass** *(Evidence: `section17-manual-automated.spec.mjs::TC-SEC-017`)*
- **TC-NTF-009**: **Pass** *(Evidence: `section17-manual-automated.spec.mjs::TC-NTF-009`)*
- **TC-ALR-020**: **Pass** *(Evidence: `section17-manual-automated.spec.mjs::TC-ALR-020`)*
- **TC-MSG-009**: **Pass** *(Evidence: `section17-manual-automated.spec.mjs::TC-MSG-009`)*
- **TC-FDB-022**: **Pass** *(Evidence: `section17-manual-automated.spec.mjs::TC-FDB-022`)*
- **TC-HMP-013**: **Pass** *(Evidence: `section17-manual-automated.spec.mjs::TC-HMP-013`)*
- **TC-REL-001**: **Pass** *(Evidence: `mysqldump -h 127.0.0.1 -u root --single-transaction iclimate_test | gzip`)*
- **TC-REL-003**: **Pass** *(Evidence: `gunzip -c /tmp/iclimate_test_rel_bak.sql.gz | mysql iclimate_scratch_restore`)*
- **TC-REL-004**: **Pass** *(Evidence: `Row count comparison iclimate_test vs iclimate_scratch_restore`)*
- **TC-REL-007**: **Pass** *(Evidence: `RefreshBarangayRiskMap::dispatch() + queue:work --queue=broadcasts,analytics,default --stop-when-empty`)*

## 4. Remaining Manual Test Cases (13 cases)

- **TC-RPT-014** (Very large PDF): Report with thousands of rows -> *Expected:* PDF limited or split safely; no timeout
- **TC-PER-003** (Concurrent users): 50 simulated users browsing dashboards -> *Expected:* No errors; response time ≤ 5 s
- **TC-USB-001** (System Usability Scale): At least 10 farmers and 5 MAO staff complete the SUS survey -> *Expected:* Average SUS score ≥ 68 (above average)
- **TC-USB-002** (First-time farmer task): New farmer registers, completes profile, adds farm, views weather without help -> *Expected:* Completed within 10 minutes
- **TC-USB-003** (Plain language): Review labels and messages -> *Expected:* No technical jargon on farmer pages
- **TC-USB-004** (Clear error messages): Trigger common errors -> *Expected:* Each says what is wrong and how to fix it
- **TC-USB-005** (Readability): Check font sizes and contrast -> *Expected:* Text readable outdoors on a phone; contrast meets WCAG AA
- **TC-CMP-001** (Desktop browsers): Run key flows in Chrome, Firefox, Edge -> *Expected:* Same behaviour and layout
- **TC-ACC-002** (Weather forecast accuracy): Compare forecasts with observed data and farmer feedback for 30 days -> *Expected:* Accuracy rate within target
- **TC-ACC-003** (Risk level correctness): Feed known heavy-rain and drought scenarios -> *Expected:* Correct risk level assigned each time
- **TC-ACC-004** (Harvest date estimate): Compare estimates with actual harvest dates -> *Expected:* Within ±7 days for most records
- **TC-REL-002** (Off-site backup copy): Run off-site backup -> *Expected:* Copy stored in off-site location
- **TC-REL-008** (Internet loss on client): Disconnect phone mid-form -> *Expected:* Clear error; no partial or duplicate save
