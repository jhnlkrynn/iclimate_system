# Error-Message Checklist (`TC-USB-004`)

**How to use:** Trigger each common mistake below and check that the error message:
1. Appears right next to the problem field (or at the top of the form),
2. Explains **what went wrong** in simple words, and
3. Tells the farmer **how to fix it** (no raw server error, no `500`, no technical field names like `area_hectares`).

| # | Page & Mistake to Trigger | What a Clear Message Must Say | Clear? | Actual Message Shown |
|---|---|---|---|---|
| 1 | **Sign Up:** Enter an already-used email | Say that email is already registered and suggest signing in or using another email. | [ ] Yes [ ] No | |
| 2 | **Sign Up / Password:** Enter a weak or short password (e.g., `1234`) | State the minimum length and character rules needed. | [ ] Yes [ ] No | |
| 3 | **Login:** Enter wrong password | Say the email or password is incorrect without crashing. | [ ] Yes [ ] No | |
| 4 | **Add Farm:** Enter `0` or negative farm size | Say farm size must be greater than 0 hectares. | [ ] Yes [ ] No | |
| 5 | **Planting Schedule:** Set harvest date earlier than planting date | Say harvest date must be on or after the planting date. | [ ] Yes [ ] No | |
| 6 | **Planting Schedule:** Enter actual yield above `15` t/ha | Say the yield is too high (maximum 15 t/ha) and ask to check the number. | [ ] Yes [ ] No | |
| 7 | **Yield Estimate:** Submit without picking a farm | Ask the farmer to choose a farm first. | [ ] Yes [ ] No | |
| 8 | **Profile Photo:** Upload a non-image file (e.g., `.txt` or `.pdf`) | Say only image files (JPG/PNG) are allowed. | [ ] Yes [ ] No | |
| 9 | **Climora AI:** Send an empty message | Ask the farmer to type a question first. | [ ] Yes [ ] No | |

**Overall Result:** [ ] All tested errors are clear and helpful (**Pass**)   [ ] Unclear or technical error found (**Fail**)
