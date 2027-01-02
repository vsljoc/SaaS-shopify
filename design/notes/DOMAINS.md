# Domains of customers

A customer connects a domain **once**, under *Domains*, and then uses it for any site, store or booking page.

| What | Where |
|---|---|
| The domain and its one proof (TXT `_site-check`) | table `workspace_domains`, `App\Services\WorkspaceDomains` |
| Each address and what it opens | table `site_domains`: `tenant_id` or `booking_page_id`, never both; `App\Services\SiteDomains` |
| The screen with the steps | `DomainsController`, `resources/views/domains/index.blade.php` |
| A booking page on its own domain | `App\Services\Calendar\OwnAddress`, asked by `EnsureCentralDomain` and `PublicSiteController` |
| Certificates | `deploy/hosterdaddy/site-domains.sh`, README section 11 |

## Many domains at once

- Each address has its own turn (`next_check_at`): every 10 minutes at first, then hourly, then every 6 hours, and once a
  day when it works. The turn is used up before the look, so one that breaks goes to the back of the line.
- A working address is given up only after it was missed 3 times in a row (`missed`). Name servers that do not answer at
  all are never counted.
- `site-domains.sh` tries each name by itself, waits longer after each failure, and sends a word about it to
  `domains:certificates`. The owner reads it in plain words: `SiteDomains::PROBLEMS`.
- When Studio does not answer, its list is cut short, or Nginx has trouble of another project, the script changes nothing.

## Rules

- An address answers only after the domain above it was proved, or the address itself (`workspace_domain_id` empty: added
  under *Address and publishing* of one site before, which still works). Two unique indexes make sure that a name has one owner.
- With the record for `*` every later address works without another visit to the DNS settings.
- On its own domain a booking page opens only itself, its own bookings and its own meetings. Everything else of the tool
  is 404 there: no sign-in and no dashboard. `/` is the page, `/{slug}` leads to a meeting type.
- The first address that works becomes the main one. Links in emails, calendar files, payments and chats use it. When it
  stops working, a booking page goes back to another address or to the platform's own; the first address always works.
- Always make public booking links with `OwnAddress::link()`, and links into the tool with `OwnAddress::platform()`: an email
  may be written while somebody books on a customer's domain.
- The plan limit `domains.custom` counts a domain once, not its addresses.
- A site that is handed over takes its addresses along; the domain stays with the account that proved it.
