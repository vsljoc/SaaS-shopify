# Site forms and Leads

Visitors reach a site's owner through four kinds of form. Each message is kept in the site's own
schema and emailed to the owner, who reads it under **Leads** in the dashboard.

| Section | Kind | Asks for | Turned on by |
|---|---|---|---|
| Contact | `contact` | name, email, phone (optional, `form_phone`), message (`form_message`) | `form` |
| Sign-up | `signup` | email, name (optional, `ask_name`) | always |
| Stay enquiry | `enquiry` | name, email, phone and message (both optional), plus the searched stay | `form`, once a stay was searched |
| Custom form | `form` | the owner's own questions (the section's items) | always |

`form` defaults to **off** on Contact and Stay enquiry, so sections saved before forms existed keep their
look. A new section from the builder and every template switch it on.

## How a message travels

1. The page renders `partials/lead-form` with `action = RenderContext::leadAction(section id)`:
   `POST /forms/{pageId}/{sectionId}` (route `tenant.leads.store`). Only a live published page has an
   action. In the editor, previews and template demos the form is `data-sf-inert` and sends nothing.
2. `LeadController` → `LeadService::locate()` finds the **published, visible** section of a
   `CollectsLeads` type on a published page. Anything else is a 404. The fields, the thank-you line and
   the recipient come from that section's saved settings, never from the request.
3. `LeadService::capture()` checks the following:
   - The hidden `website` field must be empty.
   - The `_t` token (`FormToken`, the encrypted render time) must be at least 3 s old.
   - Bots and repeats (same section, visitor, email and message within 10 minutes) get the normal
     thank-you, but nothing is stored.
   - The visitor's values are validated; a mistake returns a 422 or the `lead_<section id>` error bag.
   - Limits: 5 posts a minute per visitor (route throttle) and 60 a site per hour.
4. The `site_leads` row stores kind, page, section, form title, name, email, phone, message, `fields`
   (extra values, e.g. a stay's Where/When/Who), source path, status `new|read|archived`, and
   `ip_hash`, an HMAC of the IP with the app key. The IP itself is never stored.
5. `NewLead` is sent **after the response** (`defer`), not queued: the queue's connection follows the
   tenant connection, and the tenant schema has no jobs table.
   - The recipient is the section's `notify_email`; for a stay enquiry, then its `email`; else the site
     owner's account email.
   - Reply-To is the visitor.
   - Visitor text is escaped for Markdown (`NewLead::plain`) and HTML.
6. The response:
   - Without script, a redirect back to the page at the section's anchor, with the session flash
     `lead_sent`. The form gives way to its thank-you line.
   - With script, `storefront.js` (`[data-sf-lead-form]`) posts with fetch and gets JSON:
     - `{ok, message}` on success;
     - `422 {errors}` shown under each field;
     - 419, 429 and network errors as one line.

## Where messages go

Every form has `deliver` ("Where messages go", `LeadForm::DELIVER`):
- `both` (default): kept under Leads and emailed.
- `inbox`: kept under Leads, no email. While the Leads tool is switched off they are emailed too, or nobody would see them.
- `email`: emailed and not kept; a photo is attached to the email and then deleted. When the email cannot be sent
  (mail switched off for the site, a broken mail server) the message is kept under Leads after all.

## Custom forms

The section `custom-form` can stand anywhere on a page, more than once. Its items are the questions (`App\Site\Leads\Question`):
name, email, phone, short and long answer, number, date, pick one (list or buttons), pick several, tick box and photo. Each
has its words, "Must be answered", a small text and most a width. Answers arrive as `f_<item id>` and are checked against the
published section. Name, email and phone fill the lead's own columns; the rest go to `fields` under the question's words, in
the form's order (`fields` is `json`, not `jsonb`, which would sort them). A custom form need not ask for an email or phone.
The editor shows the questions in one list in the form's order, with a button per kind (`SectionType::blockList`); other
sections keep one list per kind of item.

## The inbox

`/sites/{tenantId}/leads` (`SiteLeadController`, `SiteLeadService`, gate `manage`):
- **List:** the Inbox (new and read), New and Archived tabs, a search box and a form filter.
- **Message:** opening one marks it read. It has buttons to reply by email or on WhatsApp, archive it,
  mark it as new, or delete it.
- **CSV download:** follows the filters. Cells that start with `= + - @` are written as text.

A site whose schema has no `site_leads` yet (`sites:migrate` not run) shows "almost ready" instead of
failing.

## Templates

Every template's Contact sections have the form on, with their own button and thank-you text. Noir
Reserve's waitlist is a Sign-up section, and Hotel 2's enquiry page has the enquiry form.

Pack sample emails use `@….example`, so `SitePresets` replaces them with the owner's email on a new site.

`tests/Feature/TemplateFormsTest.php` checks every template in two ways.
- **Demo:** it shows the forms but never sends.
- **New site from the template:**
  - No sample email is left.
  - Every link opens a page or section that exists.
  - Every form stores a lead and emails the owner.

On a new, empty site, links to a products or projects section (`#shop`, `#work`, `#collection`) have no
target until the owner adds products or projects, because those sections are hidden while empty. The
test allows these links and prints them.

## What a message is about

A Contact form opened with `?about=…` (a property's button, a room, a class) starts with it: when the words are one
of the form's choices, that choice is picked; otherwise the form shows them in a line the visitor can remove, sends
them as `about` and the lead keeps them in `fields` as "Asked about" (plain text, 160 characters at most). The page
scrolls to the form. The same visitor sending the same words about another thing is a new message, not a repeat.

## Choices, a date and a photo

A Contact form can offer the owner's choices (`form_choices`, one per line) and a date (`form_date`).
A second list (`form_choices2`, `form_choice2_label`; sent as `option`) works the same way.
All are optional for the visitor, are validated against the section, and are stored in the lead's
`fields` under their labels. The date is written like "14 Feb 2027";
`form_date_past` lets visitors pick a past one (a date of birth).

`form_phone_required` makes the phone number a must (off by default): for owners who reply by
calling, such as a repair service.

With `form_photo` on, the visitor may attach a picture:
- **Limits:** JPG, PNG or WebP of 200–9000 px. The size limit is 8 MB, or less when PHP's
  `upload_max_filesize` / `post_max_size` is lower (`LeadForm::photoMaxKb()`); the form shows the
  real limit.
- **Storage:** `ImageProcessor` decodes the picture and saves it again, which drops any hidden data,
  on the site's private `local` disk under `leads/`. The path is kept in `site_leads.attachment`.
- **Access:** only the inbox serves it (`/sites/{id}/leads/{lead}/photo`, gate `manage`, with
  `?download=1` to download), inside the site's tenant context.
- **Email:** the owner's email says a photo is attached.
- **Deleting:** deleting the message deletes the file.
