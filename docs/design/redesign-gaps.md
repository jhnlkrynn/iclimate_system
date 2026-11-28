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
| 3 | "Menu" heading over the items | The heading text is the existing section label, hard-coded English ("Menu") in both EN and FIL | There is no `lang/` key for it, and this pass adds no translations | A `farmer.nav.menu` key (EN "Menu", FIL e.g. "Menu"/"Talaan") | Open |
| 4 | Brand row with a round leaf mark | The drawer shows the round leaf mark; the iClimate logo image is no longer in the drawer (it is still in the top bar) | none: markup only | Revert `layouts/partials/sidebar-brand.blade.php` if you prefer the logo image | Kept (design) |
| 5 | Design greys and reds: muted `#68736b`, danger `#c95a3d`, pending `#9b6e20`, risk pill `#c95e40` | Darkened to `#626d65`, `#b5503a`, `#8a611a`, `#b5512f` | They were below 4.5:1 contrast on their backgrounds (accessibility wins over the design) | none | Kept |
| 6 | Design text sizes of 7-11px (labels, legends, table heads) | Set to at least 12px (labels) and 14px (body) | Accessibility rule | none | Kept |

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
