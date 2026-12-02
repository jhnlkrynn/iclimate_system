# Phase 0: project map

Read-only study of `main` on 3 December 2026, for the people writing and running the tests. No code was changed.

## 1. Setup

| Item | Value |
|---|---|
| Laravel / PHP | Laravel 12.73; PHP 8.2 or newer in `composer.json`, 8.5 on this PC, 8.4 on GitHub |
| PHP tests | PHPUnit 11 (not Pest): 1,794 test methods in `tests/Feature` and `tests/Unit`; in-memory SQLite (`phpunit.xml`) |
| Browser tests | Playwright, desktop 1280 px and phone 375 px; own throwaway SQLite database (`tests/Browser/serve.mjs`) |
| JS tests | `npm run test:js` |
| Routes | 294, of them 12 API routes; `routes/web.php`, `manuscript.php`, `panel.php`, `auth.php`, `api.php` |
| Migrations | 116 files in `database/migrations` |

**Route groups.** Public: landing, login card, registration, privacy notice, contact, chairman invitation, public weather and risk API, mobile API. Signed in: `auth` + `verified`. By role: `role:farmer`, `role:mao` or both. Forms carry `throttle:` limits.

**Web middleware.** SecurityHeaders, EnsureAccountIsActive, TrackUserActivity, ReadPreparedPredictionsOnly, SystemMaintenanceMode, CheckModuleAccess, EnsurePasswordChanged, EnsurePrivacyAgreed, SetFarmerLanguage. A test user therefore needs an allowed status, accepted privacy notice and no forced password change.

**Validation** is mostly inside controllers; `app/Http/Requests` has only login, profile and two prediction requests. The only policy is `RiceVarietyPolicy`.

### Roles

The database has two roles, `farmer` and `mao`.

| Role | How it is decided |
|---|---|
| Guest | Not signed in: redirected to the sign-in card, or 401 for JSON |
| Farmer | `role = farmer` |
| Association Chairman | A farmer with an active row in `association_chairman_assignments` (`User::isAssociationChairman()`) |
| MAO Staff | `role = mao`; may be limited to barangays (`mao_user_barangays`, `MaoScope`) |
| MAO Head | `role = mao` and `is_mao_head` (`User::isMaoHead()`) |

### Account statuses

| Status | Meaning |
|---|---|
| Pending | Waiting for approval; cannot sign in |
| Active, Approved | Can use the app. `UserBuilder` makes a query for Active match both |
| Rejected | Cannot sign in; may resubmit |
| Inactive | Cannot sign in; an open session ends |
| Deleted | Closed, kept in the table; hidden unless `User::withDeleted()` |

## 2. Test document sections and the code

| Section | Controllers | Main routes | Models and services |
|---|---|---|---|
| 3 Authentication | `Auth\*`, `FarmerApprovalController` (recovery code), `Api\MobileAuthController` | `login`, `register`, `password.*`, `registration/resubmit`, `captcha.image`, `account.deleted` | User, FarmerAccountReview; `CaptchaService`, `AccountRecovery` |
| 4 Privacy, profile, password | `PrivacyConsentController`, `FirstPasswordController`, `CompleteProfileController`, `ProfileController`, `UserManagementController` | `privacy.*`, `password.first-change*`, `farmer.complete-profile.*`, `profile.*`, `users.destroy`, `users.restore` | User, FarmerProfile; `AccountDeletion` |
| 5 Farmer Dashboard | `DashboardController`, `FarmerDashboardSetupController`, `FarmAssociationPromptController` | `farmer.dashboard*`, `farmer.association-prompt.*` | FarmerProfile, Farm; `FarmerDashboardService`, `FarmerHomeKpis` |
| 6 My Farm and map | `FarmController`, `FarmerMyFarmController`, `Mao\FarmVerificationController` | `farmer.my-farm`, `farmer.farms.*`, `mao.farm-verification.*` | Farm, FarmBoundary; `FarmService`, `FarmBoundaryMeasurementService` |
| 7 Planting, activities, surveys | `FarmerPlantingScheduleController`, `FarmerActivityController`, `CalendarController`, `FarmerForecastSurveyController`, `FarmerSurveyController` | `farmer.planting-schedules.*`, `farmer.activities.store`, `farmer.yield-survey.store`, `calendar.index`, `farmer.survey.*` | FarmerPlantingSchedule, YieldPredictionFeedback, WeatherForecastFeedback, FarmerSurveyResponse |
| 8 Yield and predictions | `YieldPredictionController`, `WeatherPredictionController`, `ModelEvaluationController`, `AnalyticsRunController` | `analysis.yield*`, `analysis.forecast*`, `weather-predictions.*`, `model-evaluation.index` | YieldPredictionRequest, YieldPrediction, MonthlyWeatherPrediction, AnalyticsRun; `RiceYieldPredictionService`, `PredictionEngine`, `YieldModelGate` |
| 9 Weather and heat map | `DashboardController` (heat map), `Api\HeatMapController`, `Api\Barangay*`, `Api\Lian*`, `BarangayProfileController` | `heat-map.*`, `api.heat-map`, `mao.barangays.*`, `/api/*` | HeatmapArea, ExternalWeatherData, WeatherFetchLog, BarangayProfile; `LianBarangayWeatherService`, `BarangayRiskMapService`, `BarangayWeekRiskService` |
| 10 Alerts and advisories | `AdvisoryAlertController`, `PlantingAdvisoryController` | `mao.alerts.*`, `planting-advisories.*`, `management.advisories.*`, `advisory-feedback.respond` | PlantingAdvisory, AdvisoryFeedback, AdvisoryRule; `AdvisoryAlertService`, `AdvisoryPublishedNotifier`, `PagasaAdvisoryService` |
| 11 Climora AI | `AIChatController`, `Mao\AiFeedbackController` | `ai-chat.*`, `mao.climora-feedback.index` | AIChat, AiModerationEvent, KnowledgeBase; `AIOrchestratorService`, `PredictionService`, `GroqChatService` |
| 12 Associations | `AssociationChairmanController`, `AssociationInvitationController`, `MaoAssociationReportController`, `FarmAssociation*Controller`, `MaoAssociationFarmTypeController` | `association-chairman.*`, `mao.association-reports.*`, `mao.farm-associations.*`, `mao.associations.*` | FarmerOrganization, AssociationChairmanAssignment, AssociationYieldReport, AssociationReportingPeriod |
| 13 Feed, messages, notifications | `CommunityFeedController`, `MessagingController`, `NotificationController`, `ContactMessageController` | `community-feed.*`, `messages.*`, `notifications.*`, `contact.send` | FeedPost, FeedComment, Conversation, ConversationMessage, Notification |
| 14 MAO Administration | `DashboardController`, `FarmerApprovalController`, `UserManagementController`, `MaoPersonnelController`, `ClimateRecordController`, `RiceProductionController`, `RecordImportController`, `RecordValidationController`, `RiceVarietyController`, `MaoPlannerController`, `MaoActivityLogController` | `mao.*`, `users.*`, `climate-records.*`, `rice-productions.*`, `records.*`, `rice-varieties.*` | User, ClimateRecord, RiceProduction, RiceVariety, MaoActivity, MaoActivityLog; `MaoHomeService` |
| 15 Reports | `ReportController`, `ReportExtrasController`, `FarmerReportController` | `reports.*`, `farmer.reports.*` | Report; `ManuscriptReportBuilder` |
| 16 Security | Middleware above, `routes/channels.php`, `Api\*` | All | `SystemAuditLogger`, SystemLog |
| 17 Non-functional | Console commands | `iclimate:backup-database`, `iclimate:backup-offsite`, `iclimate:verify-backup`, `iclimate:health`, `iclimate:verify-yield-model` | BackupVerification, ScheduledTaskRun |

## 3. Missing factories and test helpers

**Factories that exist (15):** AdvisoryFeedback, Announcement, ClimateRecord, FarmBoundary, FarmerProfile, HeatmapArea, Notification, PlantingAdvisory, Report, RiceProduction, RiceVariety, SystemLog, UsabilitySurveyResponse, User (`farmer()`, `maoPersonnel()`, `maoHead()`, `unverified()`), WeatherForecastFeedback.

**Most useful ones missing:** Farm, FarmerPlantingSchedule, FarmerOrganization, AssociationChairmanAssignment, AssociationChairmanInvitation, AssociationReportingPeriod, AssociationYieldReport, YieldPredictionRequest, YieldPrediction, MonthlyWeatherPrediction, MaoUserBarangay, Conversation, ConversationMessage, FeedPost, FeedComment, AIChat, FarmerSurveyResponse, YieldPredictionFeedback, MaoActivity, HistoricalRiceProduction.

**User states missing:** pending, rejected, inactive, deleted, approved, chairman, MAO Staff with assigned barangays.

**Helpers that exist** in `tests/Concerns`: PreparesPredictions, FakesBarangayWeather, ComputesRiskRatings, RunsProjectPython.

**Helpers worth adding:** captcha session (copied in several tests), approved farm for a farmer, chairman with an association and open period, fake weather for one barangay, CSV and upload builders, text of exact length.

**Not covered by a tool here:** load tests (TC-PER), Firefox and Edge, real phones, SUS survey.

## 4. Test cases with no matching feature

| TC ID | Reason |
|---|---|
| TC-CAL-004 | The calendar shows no weather (CalendarController comment; CalendarPageTest) |
| TC-SRV-009 | No Survey Results page with averages and comments per subject; the MAO dashboard only has forecast and yield survey sections |
| TC-SRV-010 | The usability survey URL only redirects to the dashboard |
| TC-RPT-020 | Harvest Training and its export only redirect to the MAO dashboard |
| TC-BRG-001 | BarangayInsightController has no route; the Heat Map panel has no farmers, farm area or yield history |

### The feature exists, but differs from the document

| TC ID | Difference |
|---|---|
| TC-CAL-001 | Advisories are not shown on the calendar |
| TC-BRG-003 | Editing exists (Barangays), but there is no insight page to show it on |
| TC-FDB-023 | The association prompt is on My Farm, not the dashboard |
| TC-PAD-008 | Approving publishes at once; there is no Approved status |
| TC-SEC-022 | Mobile login gives no token (MobileAuthController: "there are no app tokens") |
| TC-USR-001 | The user list has no barangay filter |
| TC-DEL-001 | Farmers with review history cannot delete their own account |
| TC-FDB-020 | The app says "No data yet", not "weather unavailable" |

Only differences found while mapping are listed. Other cases may still fail.

## 5. External services tests must fake

| Service | Used by | How to fake |
|---|---|---|
| FastAPI (8010 live; 19999 in tests, where nothing listens) | `PythonService`, `PythonAnalyticsClient`, `RuntimeModelClient` | `Http::fake()` for `/predict`, `/forecast/monthly-weather`, `/analytics/*`; a thrown `ConnectionException` for "service off" |
| Local Python | `RiceYieldPredictionService` fallback, some ML tests | Project `.venv`; mock the service otherwise |
| Open-Meteo forecast and archive | `LianBarangayWeatherService`, `OpenMeteoService`, `WeatherApiService`, `OpenMeteoArchiveMonthly`, `RecentRainService` | `Http::fake()`; `FakesBarangayWeather`; `TestCase` already replaces `RecentRainService` |
| WeatherAPI | `FarmerDashboardWeatherService` | `Http::fake()` |
| PAGASA | `PagasaAdvisoryService` | `Http::fake()` |
| Groq | `GroqChatService` | Off by `GROQ_ENABLED=false`; a test that needs it sets its own config and fake |
| Mail | Account and farm emails, password reset | `Mail::fake()` or `Notification::fake()` |
| Reverb | Broadcast events | `BROADCAST_CONNECTION=null`; `Event::fake()` |
| Queue | Jobs in `app/Jobs` | `sync` by default; `Queue::fake()` |
| Files | Photos, attachments, reports | `Storage::fake()` |

`TestCase` blocks real HTTP calls with `Http::preventStrayRequests()`. A test that does `Http::swap()` must block them again.

## 6. Existing test coverage

Full list: `docs/testing/existing-coverage.csv`. **Fully** means one or more existing tests check the same scenario and the expected result in the document. Every "fully" test body was read. **Partly** means something important is missing or differs; "by name" in the note means it was matched by test name and the body was not read in full. **No** means no match was found, so a missed match is possible.

| Section | Fully | Partly | No | Total |
|---|---:|---:|---:|---:|
| 3. Authentication and Account Management | 17 | 15 | 13 | 45 |
| 4. Privacy Consent, Profile and Password | 15 | 8 | 20 | 43 |
| 5. Farmer Dashboard | 10 | 16 | 3 | 29 |
| 6. My Farm and Farm Boundary Map | 5 | 6 | 24 | 35 |
| 7. Planting Schedule, Activities and Surveys | 13 | 6 | 21 | 40 |
| 8. Yield Estimate and Predictions | 6 | 13 | 9 | 28 |
| 9. Weather, Forecasts and Heat Map | 2 | 17 | 5 | 24 |
| 10. Advisory Alerts and Planting Advisories | 11 | 11 | 21 | 43 |
| 11. Climora AI Farming Assistant | 3 | 12 | 9 | 24 |
| 12. Farm Associations and Yield Reporting | 9 | 12 | 26 | 47 |
| 13. Community Feed, Messaging and Notifications | 16 | 13 | 22 | 51 |
| 14. MAO Administration | 31 | 23 | 24 | 78 |
| 15. Reports and Printing | 1 | 14 | 6 | 21 |
| 16. Security and Authorization | 5 | 19 | 5 | 29 |
| 17. Non-Functional Testing | 0 | 22 | 10 | 32 |
| **Total** | **144** | **207** | **218** | **569** |

"CONFLICT" in the note marks an existing test that expects something different from the document. Nothing is marked fully covered in Section 17: those cases need real measurements or a real run.
