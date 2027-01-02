# The look of the tool ("Calm"): left menu, side jobs, alerts and strict forms

Every signed-in screen uses `layouts/admin`. The rule behind all of it: **nobody meets an error later that could have
been said earlier**. What a job needs is said before it starts, each answer is checked while it is typed, and the
server is asked before anything is saved.

## Where it lives

| Part | File |
| --- | --- |
| List of screens: menu, "Find anything", names, the line at the foot | `app/Platform/Screens.php` |
| Menu and top bar | `layouts/admin.blade.php`, `app/View/Composers/AdminShellComposer.php` |
| What needs a look: bell, marks in the menu, Home, line on top of a screen | `app/Services/Attention.php` |
| Home, all sites, search | `HomeController`, `FindController` |
| Jobs from the side, steps, checks of answers, notes, popups | `resources/js/tool.js` (its first comment lists every attribute) |
| Styles | `resources/css/parts/calm.css` |
| "Would you accept this?" before saving | `app/Http/Middleware/CheckBeforeSaving.php` |
| Limits per form instead of one for everything | `app/Http/Middleware/ThrottlePerRoute.php` |

## Adding something

- **A screen:** add it to `Screens`. With a tool of `ToolCatalog` it leaves the menu when that tool is off.
- **A setup guide:** an entry in `app/Platform/Guides.php` under the key of its screen: title, what to have ready, and
  steps with a link and a fact. `app/Services/SetupGuides.php` reads the facts from the real data, so a step ticks itself.
- **A list:** ten rows, `<x-filters>` on top, `{{ $rows->links() }}` below, and `<x-open>` for the name of a record: its
  page opens in a new tab, and the list reads itself again after something was saved there. A short list that is not
  paged by the server gets `data-short="Find a …"`: the browser then shows ten rows with a search.
- **A long screen:** `<x-pages :of="['who' => 'Who delivers', …]" />` and `data-page="who"` on each part. One form may
  reach over all of them. A tab without a part on the screen leaves by itself; one that depends on a right must still
  be left out in Blade. `<x-overview>` as first page says what is set now.
- **A job:** `<section id="new-room" data-job="Add a room"><form>…</form></section>` and a link to `#new-room`.
  A page of its own opens from the side with `data-job-link` on the link and `data-job-page` on that page. Parts with
  `data-step="Name"` open one after the other and end with "Check and confirm". Without scripts it is a normal page.
- **Something that has to be in order first:** `<x-needs :items="…">` on top of the job. It stays locked until then.
- **A form that saves:** give each field its limits in HTML and say in `data-miss` / `data-wrong` what to do. Put the
  rules in a form request: they are then asked for by themselves. A route that uses `$request->validate()` is asked
  only when it is in `CheckBeforeSaving::INLINE`; list it there only when nothing is written before that call.
- **A rule that only the save knows** (a name that is taken, a room that is full) belongs into the form request too,
  with the same words, so it is said at the field and not after the save. The save keeps its own check: two people
  can save at the same moment.
- **Something that can't be taken back or that many people notice:** `data-confirm="…"` on the form.
- **An alert:** an `item()` in `Attention`, worst first (`bad`, `warn`, `info`), with the button that solves it.
  Alerts are kept for 60 seconds per person and are read again as soon as that person changes something.

## Good to know

- `CheckBeforeSaving` must run after the session and the sign-in. It must not extend Laravel's
  `HandlePrecognitiveRequests`, because Laravel moves that class to the front. `ToolShellTest` checks the order.
- A question of somebody who is not signed in is answered 204 without looking, so nobody can find out who has an account.
- HTML `pattern` runs with the `v` flag: write `\-` and `\/` inside brackets.
- Tests: `tests/Feature/ToolShellTest.php`, and the "said before saving" cases in the tests of each tool.
