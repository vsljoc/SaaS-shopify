# Sidebar & tools: what the platform owner switches on and off

Screen: Platform → **Sidebar & tools** (`/platform/tools`, super admins only). Every sidebar item and its
options have a switch. A switch applies to everybody, super admins included. What one customer may use stays
with their plan.

## What a switch does

- The tool leaves the sidebar, and links to it leave every other screen and email.
- Its pages and background requests answer 404 with a short explanation (`errors/switched-off`). It is not a
  403, because `AdminSecurityAlerts` emails super admins about those.
- Nothing is deleted. An option that was off stays off when its tool comes back.
- Things people already have keep working: bookings and their video rooms, reminders, calendar feeds, refunds,
  placed orders, payment confirmations, plan renewals and published sites.
- "Your sites", "Account settings" and the Platform menu have no switch, so nobody can lock themselves out.
- If the setting cannot be read, everything counts as on (except tools that start off) and the error is reported.

## Where it lives

| Part | File |
|---|---|
| The list: names, texts, routes, options, plan features | `app/Platform/ToolCatalog.php` |
| Reading and saving (`platform_settings`, key `tools`, only what is off; tools with `starts_off` are listed under `on` once they are switched on) | `app/Services/ToolSwitches.php` |
| Blocking pages by route name | `app/Http/Middleware/BlockSwitchedOffTools.php` |
| The screen | `PlatformToolsController`, `resources/views/platform/tools.blade.php` |

In a view: `@tool('calendar') … @else … @endtool`. In PHP: `app(ToolSwitches::class)->on('calendar')`.
`on()` is also false when the parent tool is off, and throws on a key that does not exist.

## Adding a screen

1. Put its route name in a tool of `ToolCatalog`, or in `ALWAYS_ON` of `tests/Unit/ToolCatalogTest.php`. That
   test fails until you do one of the two.
   Not ready for everybody? Add `'starts_off' => true`: it stays off, also after a deploy, until the platform owner switches it on.
2. Wrap links to it in `@tool`. `tests/Feature/ToolSwitchesSiteTest.php` switches off each tool in turn and
   lists every link that still leads to it.
3. Forms that hide a field while a related tool is off must send the old value along, or saving wipes it.
4. If the tool also works outside its own pages (a button on a site, a job, an API), check `on()` there too.
