# Plan limits: what is free, what a plan allows

What a plan includes is set under Platform → Plans & add-ons (PLANS_AND_CHECKOUT.md). What people can use **without** a plan is set in
`config/platform_billing.php` under `free`. `App\Services\Billing\PlanLimits` reads both and is asked wherever
something is added. Assistants, AI credits and the calendar have their own limits in `App\Services\Ai\AiPlans`.

## Which number counts

1. An exception the platform owner gave this workspace (`billing_admin_overrides`), until it runs out.
2. The current plan, plus the add-ons bought with it. An empty limit means unlimited, a feature that is off means not
   included.
3. What is free.

- A plan version from before a feature existed (`FeatureCatalog::LATER`) does not limit it. To set a limit, edit
  the plan; the form starts with those features on and unlimited. `branding.remove` is the exception: it has to be given
  (`PlanLimits::grants`).
- Workspaces of a super admin have no limits. Template workspaces belong to one too.

| Limit | Free | Counted | Checked in |
|---|---|---|---|
| `products.count` | 20 | products of the site, drafts and samples too | `SiteProductService::create` |
| `storage.media_bytes` | 250 MB | pictures in the library, their largest size only | `SiteMediaService::store` |
| `staff.seats` | 1 | members, the owner and open invitations included | `WorkspaceInvitationService` |
| `inventory.marketplaces` | 0 | connected marketplaces, by file too; own stores are free | `Inventory\Channels` |
| `inventory.orders` | 0 | counted marketplace orders in a calendar month | only stops another marketplace |
| `inventory.places` | 1 | places to keep stock | `Inventory\Places::add` |
| `inventory.purchases` | off | on or off | `Inventory\Purchases::save`, new ones only |
| `mcp.connect` | on | on or off | `McpKeys::check` and the middleware `McpKey` at every use |
| `domains.custom` | no limit | connected domains, each once however many addresses it has, and addresses added to one site without their domain | `WorkspaceDomains::connect`, `SiteDomains::add` |
| `sites` (config only) | 1 | sites of one person without a plan | `TenantService::createTenant` |

Video meeting minutes (`calendar.video`) are the one calendar limit that is counted by month. 0 without a plan, checked in
`Calendar\Video\VideoMinutes`:

- Everybody in a meeting counts, because that is what the video server charges: 30 minutes with 2 people are 60.
- `calendar:video-minutes` asks the server every minute how many people are in the open meetings (`ListRooms`) and writes it
  to `cal_video_usage`, one row for each booking and month. It needs the scheduler, not the webhooks.
- A meeting that has started always goes on, and its people can come back. At the limit the next one cannot start: the
  host reads why and gets a button to the plans, guests only read that it cannot start. Booking stays possible, because
  the next month may have minutes again.
- From 80% on the owner gets a warning in the bell, but only while video meetings are booked for this month.
- The add-on also switches video on in a plan without it. Plans that had video before this limit keep it without a limit.
- While no video server is connected (`LIVEKIT_*`), buyers see neither the limit nor the add-on (`ToolSwitches::hidesFeature`).

A plan belongs to one site, but the stock of all stores of one person is kept together. So for `inventory.*` the best
plan among the owner's sites counts, and marketplaces and orders are counted over all of them.

## Rules

- Only adding is stopped. When a plan gets smaller or ends, everything that is there stays and keeps working,
  marketplaces included. Connect AI is the exception: it stops, and works again with the next plan.
- Marketplace orders are always written down, whatever the plan says. Leaving one out would make the stock wrong and
  sell things twice. Above the limit the owner sees a warning, and no marketplace can be added.
- Say it before someone fills in a form: pass `PlanLimits::missing()` to `<x-needs>`. The owner gets a button to the
  plans, others only the reason.
- Use `adding()` when something is saved. It locks the workspace, so two requests cannot both take the last room.

## Not done

- Pictures of projects on business websites are stored outside the library and are not counted.
- `domains.custom`, `database.storage_bytes`, `backups.frequency`, `exports.enabled` and the SEO, analytics and builder
  features can be ticked in a plan but nothing reads them. Do not sell them yet.

Tests: `tests/Feature/Inventory/PlanLimitsTest.php` (SQLite) and `tests/Feature/PlanLimitsSiteTest.php` (PostgreSQL).
Video minutes: `tests/Feature/Calendar/VideoMeetingTest.php`.
`tests/TestCase.php` switches the free limits off for all other tests.
