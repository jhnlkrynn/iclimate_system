# Test case changes

Changes to `docs/iClimate-Test-Cases.md` so it matches the Association Chairman and MAO Head roles. Text is Scenario / Steps / Expected.

Not changed: TC-USR-001 barangay filter; TC-DEL-005 restore limit; TC-ALR-001, TC-NTF-002 and TC-ARV-005; TC-SRV-009, TC-SRV-010 and TC-RPT-020 (no matching page now; BLOCKED in Phase 2).

| TC ID | Change type | Old | New |
|---|---|---|---|
| Section 2, MAO Staff | role | Municipal Agriculture Office personnel; manages users, data, advisories, predictions | Municipal Agriculture Office personnel; approves farmer accounts and manages records, advisories and predictions, within assigned barangays if any |
| Section 2, MAO Head | role | MAO Staff with head privileges (approvals, personnel, settings) | MAO Staff with user management, personnel, password resets, account deletion/restore and all activity logs |
| TC-DEL-004 | role | MAO deletes a user with a reason / MAO selects user, reason "Other" with explanation / User deleted; reason stored; action logged | MAO Head deletes a user with a reason / As MAO Head: select user, reason "Other" with explanation / User deleted; reason stored; action logged |
| TC-DEL-005 | role | MAO restores a deleted user / MAO restores account / Account active again; user can log in | MAO Head restores a deleted user / As MAO Head: restore the account / Account active again; user can log in |
| TC-MDB-006 | role | Switch assigned / municipal view / MAO with assigned barangays switches view / Data filtered to assigned barangays or whole municipality | Switch assigned / municipal view / MAO Staff with assigned barangays switches view / Data filtered to assigned barangays or whole municipality |
| TC-USR-001 | role | List users with filters and sorting / Filter by role, status, barangay; sort by name / Correct filtered and sorted list | List users with filters and sorting / As MAO Head: Filter by role, status, barangay; sort by name / Correct filtered and sorted list |
| TC-USR-002 | role | Edit user / Change barangay / Saved | Edit user / As MAO Head: Change barangay / Saved |
| TC-USR-003 | role | Delete user without typing name / Confirm name wrong / Error; not deleted | Delete user without typing name / As MAO Head: Confirm name wrong / Error; not deleted |
| TC-USR-004 | role | Delete user with reason and correct name / Reason; matching name / User deleted; logged | Delete user with reason and correct name / As MAO Head: Reason; matching name / User deleted; logged |
| TC-MPS-001 | role | MAO Head adds personnel / Name; position; station Municipal; email / Account created | MAO Head adds personnel / As MAO Head: Name; position; station Municipal; email / Account created; must change password at first sign-in |
| TC-MPS-002 | role | Duplicate email / Existing email / Unique error | Duplicate email / As MAO Head: Existing email / Unique error |
| TC-MPS-003 | role | Invalid station type / "Barangay" / Invalid selection | Invalid station type / As MAO Head: "Barangay" / Invalid selection |
| TC-MPS-004 | role | Deactivate personnel / Status Inactive / Staff cannot log in | Deactivate personnel / As MAO Head: Status Inactive / Staff cannot log in |
| TC-MPS-005 | role | Reset personnel password / Click Reset / New temporary password; must change at next login | Reset personnel password / As MAO Head: Click Reset / New temporary password; must change at next login |
| TC-MPS-006 | role | Regular staff manages personnel / Non-head MAO / Manage buttons hidden; action denied | Regular MAO Staff manages personnel / As MAO Staff: open Personnel, then send the add request / List visible, buttons hidden, request returns 403 |
| TC-USR-005 | expected | Non-head MAO opens user management / Regular MAO staff / Access limited / denied | Non-head MAO opens user management / As MAO Staff: open user management / 403 |
| TC-WPR-003 | expected | Municipal yield status endpoint for farmer / Farmer calls the status URL / 403 | Municipal yield status endpoint for farmer / Farmer calls the status URL / Redirected to the Farmer dashboard |
| TC-FED-001 | expected | MAO creates a post / Title; body; category Training; visibility All Farmers / Post appears at top of feed for farmers | MAO creates a post / Title; body; category Training; visibility All Farmers / Post appears at top of feed for MAO; farmers see it under Announcements |
| TC-FED-009 | expected | Farmer tries to create a post / Farmer posts to feed URL / 403 | Farmer tries to create a post / Farmer posts to feed URL / Not created; redirected to Announcements |
| TC-SEC-002 | expected | MAO opens farmer-only pages / MAO visits /farmer/my-farm / Redirected to MAO dashboard or 403 | MAO opens farmer-only pages / MAO visits /farmer/my-farm / 403 |
| TC-RPT-016 | expected | Farmer registration export privacy / Export farmer registration / Only permitted fields; no passwords or sensitive data | Farmer registration export privacy / As MAO Staff: export farmer registration / Contact and RSBSA numbers masked; no passwords |
| TC-ASC-007 | expected | Accept invitation / Open link, password 12+ chars, confirmed / Chairman account activated and linked to the association | Accept invitation / Open link, password 12+ chars, confirmed / Password set; told that MAO must approve the account and activate the assignment |
| TC-ASC-010 | expected | Assign existing farmer as chairman / Select farmer / Farmer becomes chairman; gets chairman dashboard | Assign existing farmer as chairman / Select an approved farmer from the same barangay as the association / Farmer becomes chairman; gets chairman dashboard; a farmer from another barangay is refused |
| TC-ASC-005 | expected | Invite a chairman / Name; new email / Invitation email sent with a link | Invite a chairman / Name; new email / One-time link shown for MAO to share |
| TC-FED-013 | expected | Comment on a post / Farmer comments "Salamat po" / Comment shown under post | Comment on a post / MAO Staff comments 'Salamat po' / Comment shown |
| TC-FED-014 | role | Blank comment / Empty / Required error | Blank comment / As MAO Staff: Empty / Required error |
| TC-FED-015 | role | Comment over 2000 characters / 2001 chars / Max length error | Comment over 2000 characters / As MAO Staff: 2001 chars / Max length error |
| TC-FED-016 | role | Comment on archived post / Archived post / 403 | Comment on archived post / As MAO Staff: Archived post / 403 |
| TC-FED-017 | role | React to post / Choose Helpful / Reaction count increases; one reaction per user | React to post / As MAO Staff: Choose Helpful / Reaction count increases; one reaction per user |
| TC-FED-018 | role | Invalid reaction / "Angry" / Invalid selection | Invalid reaction / As MAO Staff: "Angry" / Invalid selection |
| TC-AUTH-018 | new | – | Chairman logs in / chairman@test.local and correct password / Farmer dashboard opens; chairman page is available |
| TC-AUTH-019 | new | – | MAO Head logs in / maohead@test.local and correct password / MAO dashboard opens; User Management shown in the menu |
| TC-DEL-006 | new | – | MAO Staff tries to delete a user / As MAO Staff: send the delete request / 403; user not deleted |
| TC-DEL-007 | new | – | MAO Staff tries to restore a user / As MAO Staff: send the restore request / 403; user still deleted |
| TC-FVR-005 | new | – | MAO Staff verifies a farm outside assigned barangays / As MAO Staff with assigned barangays: approve the farm / 403 |
| TC-ASC-011 | new | – | Farmer or Chairman creates a reporting period / As Farmer, then as Chairman: post to the MAO URL / 403 |
| TC-ASC-012 | new | – | MAO Staff assigns a chairman outside assigned barangays / As MAO Staff with assigned barangays: assign / 403 |
| TC-AYR-014 | new | – | Regular farmer opens the chairman page / As Farmer (not a chairman): open /association-chairman / 403 |
| TC-AYR-015 | new | – | Regular farmer submits an association report / As Farmer (not a chairman): post a report / 403; nothing saved |
| TC-AYR-016 | new | – | MAO opens the chairman page / As MAO Staff: open /association-chairman / 403 |
| TC-AYR-017 | new | – | Chairman edits a submitted report / As Chairman: open or post the submitted report again / 403; report unchanged |
| TC-ARV-007 | new | – | MAO Staff reviews a report outside assigned barangays / As MAO Staff with assigned barangays: accept / 403 |
| TC-MDB-007 | new | – | MAO Head switches view / As MAO Head: send the view request / 403; MAO Head always sees the whole municipality |
| TC-APR-011 | new | – | MAO Staff approves a farmer in own barangay / As MAO Staff: approve a pending farmer from an assigned barangay / Status Approved |
| TC-APR-012 | new | – | MAO Head approves a farmer in any barangay / As MAO Head: approve a pending farmer / Status Approved |
| TC-APR-013 | new | – | Farmer opens account requests / As Farmer: open the MAO account requests URL / 403 |
| TC-USR-006 | new | – | MAO Staff creates or edits a user / As MAO Staff: send the create and edit requests / 403 |
| TC-USR-007 | new | – | MAO Head deletes own or last MAO Head account / As MAO Head: delete / Refused with a message |
| TC-USR-008 | new | – | MAO Head makes another MAO user the Head / As MAO Head: edit a MAO user, tick MAO Head / New Head set; previous Head loses Head access |
| TC-USR-009 | new | – | MAO Head resets a user's password / As MAO Head: reset another user's password / Temporary password shown once |
| TC-USR-010 | new | – | MAO Staff resets a user's password / As MAO Staff: send the reset request / 403; password unchanged |
| TC-MPS-007 | new | – | MAO Staff views personnel / As MAO Staff: open Personnel / List shown, read-only |
| TC-MPS-008 | new | – | Farmer opens personnel / As Farmer: open /mao/personnel / 403 |
| TC-LOG-004 | new | – | Farmer opens the activity log / As Farmer: open /mao/activity-log / 403 |
| TC-RPT-021 | new | – | MAO Head exports farmer registration / As MAO Head: export farmer registration / Contact and RSBSA numbers not masked; no passwords |
| TC-SEC-027 | new | – | MAO Staff opens MAO Head-only actions / As MAO Staff: user management, personnel changes, password resets / 403 for each |
| TC-SEC-028 | new | – | Chairman opens MAO pages / As Chairman: visit each /mao/* URL / 403 or redirect for every page |
| TC-SEC-029 | new | – | Guest sends requests directly / Logged out: POST to a protected URL, and a JSON request / Redirected to login / 401 for JSON; nothing saved |
| TC-FED-020 | new | – | Farmer tries to comment on an MAO post / As Farmer: post a comment to the comment URL / Not saved; redirected to Announcements |
| Section 18, row 3 | total | 43 | 45 |
| Section 18, row 4 | total | 41 | 43 |
| Section 18, row 6 | total | 34 | 35 |
| Section 18, row 12 | total | 40 | 47 |
| Section 18, row 14 | total | 66 | 78 |
| Section 18, row 15 | total | 20 | 21 |
| Section 18, row 16 | total | 26 | 29 |
| Section 18, row 13 | total | 50 | 51 |
| Section 18, Total row | total | 540 | 569 |
| Section 18, sentence | total | 540 test cases | 569 test cases |
