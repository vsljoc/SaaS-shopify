# Design system

Use Blade components, Vite 7 and Tailwind 4. The project declares Instrument Sans in resources/css/app.css. Prefer a local face with system-ui fallback. The existing layouts/app view includes CDN Tailwind and Bootstrap. Migrate dependent views before retiring those assets. Put platform tokens in one Vite theme layer, include module Blade sources in content discovery, and load tenant renderer styles separately.

## Foundation tokens

| Role | Value | Application |
|---|---|---|
| canvas / surface / ink | #F5F6F4 / #FFFFFF / #172321 | Page ground, form panels, titles and body |
| muted / divider / control border | #4B5A57 / #D7DFDC / #6D7976 | Metadata, decorative rules, identifiable input boundaries |
| action / hover / on-action | #075B50 / #06483F / #FFFFFF | One primary action per decision, selected item underline |
| focus | #1759A8 | 3px outline, 2px contrasting offset, including on dark chrome |
| success | #14532D on #DCFCE7 | Check icon and “Published” |
| warning | #713F12 on #FEF3C7 | Clock icon and “Payment pending” |
| danger | #991B1B on #FEE2E2 | Error icon and specific failure text |
| info | #1E3A8A on #DBEAFE | Informational status or active support session |

Use rem sizing with a 16px reference. Body 16/24, control and table 14/20, metadata 12/18, section title 20/28, page title 32/40, marketing hero 48/54 (32/38 on phones). Use weights 400, 500 and 650. Right-align comparable numeric values with tabular numerals. Wrap long names and allow localized dates and currencies. Show timezone on event timelines and separate INR and USD series.

Spacing steps are 4, 8, 12, 16, 24, 32, 48 and 64px. Forms group related fields with 16px gaps and sections with 32px gaps. Use 1px rules, 6px controls, 10px panels and restrained elevation for floating overlays. Reserve a 44px target for touch controls. Buttons support default, hover, focused, pressed, pending and disabled-with-reason states.

## Layout by task

| Surface | Desktop composition | Narrow layout |
|---|---|---|
| Public / onboarding | 1200px content maximum, solution links across header. Wizard in a 680px reading column with step label and review aside | Compact header, one column, order summary before checkout |
| Central account / site admin | 240px grouped sidebar, site switcher, publication badge, actions beside title. 1440px maximum work area | Drawer below 1024px, one-column forms below 768px. Keep selected site visible |
| Operations | Charcoal navigation, environment name in persistent header, compact tables and dated metrics | Lead with alerts and scope. Move secondary columns into row details |
| Editor | Library 240px, fluid canvas, inspector 320px when all three fit | Switch between canvas, library and settings. Keep save state and accessible move actions visible |
| Tenant public site | Inherit manifest typography, density, image ratios and content width | Reflow blocks in reading order, keep navigation and purchase/enquiry reachable |

Use 16px gutters on phones, 24px on tablets and 32px on wide screens. Tables paginate on the server. At narrow widths prefer labelled records, with contained scrolling for comparisons. Chart headers include metric, unit, source, period and legend. Include a textual summary and equivalent values.

## Interaction decisions

Primary buttons use a verb and object. Secondary actions use an outline. Reserve danger styling for the final destructive action. Confirm the target, impact and affected count for deletes, refunds, unpublish, domain/staff removal, cancellation and restore. Put initial focus on the safe choice.

Keep labels visible, name required fields, explain format and limits before entry. On validation failure preserve safe values and link a focused summary to inline errors. Pending writes disable repeat submission. Announce completion only after persistence. Keep draft save, private preview and publish visually distinct. Support reduced motion and keep status messages readable without animation. Use a visible end-session control throughout impersonation.

Customer brand overrides live under the preview/storefront root. Validate palette pairs and fall back to legible defaults. Use local optimized responsive images with intrinsic dimensions, useful alt text and a single consistent icon family. Load public assets independently of admin tables, charts and editor code.
