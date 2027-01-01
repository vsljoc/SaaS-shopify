# Inventory: one stock for every store and marketplace

**Goal.** A seller keeps one number per product here. Their own stores and their marketplaces follow it, and a
sale anywhere lowers it everywhere. Nobody types stock into five panels again.

**Switches.** Platform → Sidebar & tools has a switch for the whole tool. It starts **off** for everybody until the platform
owner switches it on. Each marketplace has its switch under Platform → Marketplace access (see "Which marketplaces customers may
use"). These parts have a switch of their own:

| Switch | While it is off |
|---|---|
| Analytics and reorder | the numbers are still kept, so nothing is missing later |
| Purchase orders | the screens are gone and pieces on their way no longer count when we say what to order |
| Bundles and packs | nobody can make or change one; those that exist go on selling |
| Several warehouses | every screen shows one number; where the pieces are is still kept |
| Low-stock email | nothing is sent |
| Prices | no price is sent or taken over, and the screens are gone; every rule stays for later |

## Phases

| Phase | What the seller gets | State |
|---|---|---|
| 1. Shared stock | Product list with one stock number, stock changes with a reason, full history, own stores connected | built |
| 2. Marketplaces | Connect Amazon, Flipkart, Shopify and WooCommerce; compare numbers first, then send stock | built, needs a trial with real seller accounts |
| 3. Orders | Marketplace orders lower the shared stock, cancellations put it back | built, same trial |
| 4. By file | Meesho, Myntra and others: fill in their stock sheet, read their order file | built (CSV and Excel) |
| 5. Analytics | Sales by channel and product, days of stock left, when to reorder and how many, slow and fast sellers, profit | built |
| 6. More control | Several warehouses, bundles and packs, purchase orders, low-stock emails, XLSX sheets | built |
| 7. More direct connections | Sellers sign in at eBay, Etsy and Walmart instead of copying keys | built; by file until the platform owner's app is approved there, then a trial |
| 8. Prices from one place | One price per product here, with a rule for each store and marketplace; compare, then start | built, needs the same trial |
| Later | Meesho, Myntra and others | once they grant API access |

## Which marketplaces connect how (checked 31 December 2026)

| Marketplace | How | What the seller needs |
|---|---|---|
| Shopify | API (GraphQL 2026-10) | Our app from the Shopify App Store, once it is approved (see "Shopify through our own app"). Until then an app from Shopify's Dev Dashboard in the same organisation (client ID and secret), or an older admin token. New admin tokens can no longer be made. |
| WooCommerce | API (REST v3) | A read/write key from WooCommerce → Settings → Advanced → REST API |
| Amazon | API (Listings Items 2021-08-01, Orders 2026-01-01) | A private app in Seller Central: seller ID, client ID, secret, refresh token. The old Orders v0 is removed on 27 March 2027, so it is not used. |
| Flipkart | API (Marketplace Seller v3) | App ID and secret from Seller Dashboard → Manage Profile → Developer Access |
| Meesho, JioMart, AJIO, Nykaa, Tata CLiQ | File | No open seller API found |
| Myntra, Snapdeal | File | An API exists for approved partners only |
| eBay | API (GraphQL Listing API, Fulfillment API), sign-in | Only their eBay account. The platform owner's app must be approved first. Until then by file. |
| Etsy | API (Open API v3), sign-in | The same, with their Etsy account |
| Walmart (US) | API (Marketplace), sign-in | The same, with their Seller Center account |

Not stated in the official pages, so the first real trial must confirm it: the host of Flipkart's listing calls
(set in `config/inventory.php`), and Amazon's `DEFAULT` channel for ordinary merchant stock. For eBay, Etsy and Walmart see
"To confirm in the first trial" below.

## Which marketplaces customers may use (checked 1 January 2027)

Platform → Marketplace access has one switch for each (`inventory.<kind>` in `ToolCatalog`, groups by `MarketplaceCatalog::approval()`).
**Off means off for customers.** The platform owner can still connect an account of their own, and only accounts they connected are
kept in step meanwhile (`ChannelSync::allowed()` and `runs()`). Customers' accounts wait and go on when it is on again.

| | Marketplaces | Why |
|---|---|---|
| Ready now | WooCommerce, Meesho, Myntra, AJIO, Nykaa, Snapdeal, JioMart, Tata CLiQ, any other | WooCommerce's guide tells shop owners to enter a key in the app that asks for it. Files need nobody's yes. |
| Ready now, easier once our app is approved | Shopify with the seller's own keys; eBay, Etsy, Walmart by file | Shopify's API terms (2.1.5) let a merchant share keys with a service provider that works for them |
| Only after approval, start off | Amazon, Flipkart | see below |

- **Amazon.** Its Acceptable Use Policy (section 3, Account access) forbids asking for or taking a seller's keys, and wants every seller to
  allow the tool through Amazon's own sign-in. That takes a public app that Amazon has approved.
- **Flipkart.** Its API guide (Application Registration) says sellers must not share the details of their own application with a partner, and
  that accounts are closed for it. Partners register in the Partner Dashboard (checked within 72 hours) and sellers allow their app.
- Both are built with the seller's own keys, which is fine for an account of the platform owner. **Still to do:** the sign-in through an app
  of ours (`SignInConnector`, as for eBay). Until then they stay off for customers.
- Where a customer had connected one of the two before this rule came, the update left it on.

## Rules that keep the numbers right

1. **One truth.** `inv_items.on_hand` is what the seller owns. Channels are offered `on_hand - buffer`, never below 0.
2. **Every change is a line in `inv_movements`** with the balance after it. Lines are only added, never edited.
3. **Nothing is sent before the seller compared.** A new connection starts in *review*: it shows both numbers and
   waits for "Start". The seller chooses which side wins.
4. **Orders count from the start of the connection.** Older ones are kept for analytics but do not touch stock.
5. **Selling the same last piece twice is still possible** for the short time between two updates. The number then
   goes below zero and the product shows as oversold. A buffer lowers the risk.
6. **Returns are not put back by themselves**, because the piece may be damaged. The seller adds them.
   Shopify is the exception: it says for each refunded piece whether it was put back, and we follow that.
7. **No buyer data.** Names, addresses and phone numbers of marketplace buyers are never asked for or stored.

## More control

**Places** (`Places`, `inv_places`, `inv_place_stock`)

- A seller without places sees nothing of it. The first one they add asks what to call the place they have now: that is the main place.
- `inv_items.on_hand` stays the one truth. `inv_place_stock` only holds the other places; the main place has the rest, so the parts always add up.
- Every channel is offered the total, wherever the pieces are.
- A sale is taken from the place its channel ships from, then from where there are most. An order can come from two places. Pieces
  that are not there are owed by the place it ships from. A cancelled order goes back where it was taken from.
- Moving pieces is one history line with quantity 0 and the number in `moved`; no channel hears of it.
- With pieces at several places, a count is for one of them, and the form says which numbers it saw: a sale in between is not overwritten.

**Bundles** (`Bundles`, `inv_item_parts`)

- A bundle has no stock. It can be sold as often as its parts allow, worked out in SQL and in PHP (`Item::AVAILABLE_SQL`, `available()`; a test compares the two).
- A sale takes the parts. The order line remembers what was in it (`inv_line_parts`), so a cancelled order gives back the right pieces after the bundle changed.
- A bundle cannot be in a bundle, and needs two products or two pieces of one.
- An ordinary product can become a bundle. The number counted for it goes, with a line in the history.
- Reorder counts the parts, sold alone or in a bundle. Analytics shows the bundle as what was sold, with the cost of its parts.

**Purchase orders** (`Purchases`, `inv_suppliers`, `inv_purchases`, `inv_purchase_lines`)

- Draft → ordered → arrived (in parts, if it comes in parts) → closed. Stock changes only when pieces are booked in.
- Nothing is sent to a supplier by us. The seller downloads the list or writes the email.
- The form that books pieces in says what it saw, so the same box cannot be booked in twice from two screens.
- What is on its way is taken off "how many to order". A late order is said on Home.
- Its prices become the cost of the products only when the seller ticks that.

**Low-stock email** (`LowStock`, `inventory:low-stock`, 8:00 in India)

- Off until the seller switches it on and says who gets it: owners and admins with a confirmed address.
- A product is told once when it runs low and once when it is sold out, and again only after it had enough in between.

**Excel** (`App\Support\XlsxFile`, `XlsxWriter`, no package needed)

- A marketplace's own sheet comes back with only the stock numbers changed. Colours, dates, formulas and other sheets stay as they are.
  A stock column made of formulas is refused with words, and so are old .xls files, broken files and files with outside references.
- Our lists are written as text and numbers, never as formulas.
- Checked with Excel 2010: it opens both kinds without repairing anything.

## Marketplaces where the seller signs in

eBay, Etsy and Walmart give no keys to sellers. One app of the platform works for all of them, and each seller allows it once.

**The platform owner's side** (`MarketplaceApps`, Platform → Marketplace access, "Your apps")

- The page holds the steps to get each app approved, the addresses to copy, and the keys. Keys are stored encrypted and never shown.
  eBay's and Etsy's are tried before they are saved; Walmart has no way to try them alone.
- No keys: the marketplace works by file, as before. "Only me": only the platform owner can connect, to try it. "All my customers": everybody.
- The switch at the top of the page comes first: while it is off, customers do not see the marketplace at all, also when its app is open.
- When a marketplace refuses the app itself, the sellers' connections wait and the page says it. It is not the sellers' fault, so they are not asked to sign in again.

| | Approval | Until then |
|---|---|---|
| eBay | Developer account, Production keys. They work only after eBay could reach our address for closed accounts. Later "Application Growth Check" for more calls a day. | nothing works |
| Etsy | The app is approved by hand, then "Commercial Access" for other sellers | the owner's own shop |
| Walmart | Solution provider: form, contract (about 3 to 5 weeks), app in the Solution Provider Center, a demo | nothing works |

**The seller's side** (`InventorySignInController`, `SignInConnector`)

- They go to the marketplace, sign in and agree, and come back to "Compare, then start". We never see a password.
- A sign-in is good for 20 minutes, in the browser it was started in, and only once. Signing in again must be with the same account.
- Who keeps the same marketplace by file is told what to do first. An order counted there is not counted a second time.

**What is special at each**

| | |
|---|---|
| eBay | Fixed-price listings only; each may be changed 250 times a day. Without its "out-of-stock" setting eBay **ends** a sold-out listing, so a connection cannot start before it is on (one button). Listings made through the Inventory API are changed there. A hidden sold-out listing is kept for 90 days. |
| Etsy | No 0 for a whole listing: we take it off sale and put it back when there is stock. A listing that sold out at Etsy itself is not put back, because Etsy takes a fee for that. Each refresh token works once. The trademark sentence has to be seen. |
| Walmart | One warehouse is set. Its number includes pieces ordered but not shipped yet, so those are added. Items Walmart ships itself (WFS) are left alone. Stock at other warehouses is only pointed out. |

**Closed eBay accounts** (`EbayNotices`, `/webhooks/ebay-account-deletion`): eBay tells every app, and wants the data deleted. The signature is
checked; the connection and the name of the account go. The verification token comes from `APP_KEY`: with a new `APP_KEY` enter the new token at eBay.

**To confirm in the first trial** (the official pages do not say)

- eBay: are sold-out listings still in the list; two variation listings with the same SKU; do we get all the rights we ask for.
- Etsy: is 0 taken for one variation while others have stock; is the price in an order for one piece.
- Walmart: does the number drop when an order ships; is the charge for one piece or the whole line; what WFS answers for a seller who is not in it.

## Shopify through our own app

Shopify wants one public app for a tool that many stores use. Sellers then need no keys and no developer account. Their own keys go on
working beside it, and a store with keys changes over by installing the app: same connection, same listings.

**Shopify's rules that shaped it** (App Store requirements, read on 1 January 2027)

- An installation starts at Shopify. We never ask for a store address, and Shopify's "Agree" page comes before any page of ours.
  So `/inventory/shopify` (the App URL) is public, checks Shopify's signature and goes straight on to "Agree".
- Who is not signed in here signs in or signs up after that. Until then only the name of the store is kept, in the session, and no
  access to it. Then the way through Shopify is taken once more. Who has several inventories chooses one.
- Access lives one hour and is renewed with a refresh token of 90 days. Each renewal gives a new refresh token and ends the older ones, so
  only one process at a time may renew (`Shopify::alone`), and it looks first whether somebody else has done it.
- Shopify lets the app in only from the addresses on its IP allowlist. A 403 is therefore our fault, not the seller's.

**Notices** (`/webhooks/shopify`, `ShopifyNotices`, done by the job `HandleShopifyNotice`): the signature is checked, the answer goes out at once.

| Notice | What happens |
|---|---|
| `app/uninstalled` | We ask Shopify first: it may be installed again already. If not, the keys go and the seller is told. |
| `shop/redact` (48 hours later) | Listings, orders, name and address of the store go, also when it was disconnected here before. So do the prices sent there and seen there. The seller's products, stock and its steps stay, without order, price and note. |
| `customers/redact` | We keep nothing about buyers. The number of the named orders becomes "Erased". Shopify's ID of the order stays, or a changed order would be counted twice. |
| `customers/data_request` | The owners and admins get an email with what we keep about those orders, to answer the buyer. |

**"Open" means something else here:** it decides only what our own pages show, the App Store or the form for keys. Who may install the app is
decided by Shopify, so a store that comes from there is let in before that too (development stores, and Shopify's reviewers).

**Still to do:** billing through Shopify. Shopify requires it for stores that come through its App Store and pay, so it has to be there before the
app is sent in with paid plans. Also open: a review may ask for an embedded app (inside the Shopify admin); ours opens on our own site.

**To confirm in the first trial** (the official pages do not say)

- Shopify: what exactly it sends to the App URL after an installation; whether "Agree" is skipped the second time; whether the command that sends the
  settings file works in a folder with nothing else in it.

## Prices

One price per product here (`inv_items.price_minor`). Every store and marketplace makes its own from it with a rule: a percentage, a fixed
amount, an exchange rate where the money is another one, and an ending such as 9 or .99. Example: Amazon +12%, ending in 9.

**Rules that keep prices right**

1. **Nothing is sent before the seller compared and pressed Start.** What they saw is signed (`Prices::mark`): when a price changed meanwhile, nothing
   starts. A changed rule stops the sending, and the seller compares again.
2. **Unusual prices wait for a yes** to exactly that price: more than double or less than half of the one there, below the cost, or nothing to
   compare with. The same yes does not count for another price. What a marketplace would refuse (above the MRP, no MRP at Flipkart) is
   said before the start, not after it.
3. **A price never stops the stock.** Trouble with prices has its own message and its own retry (`PriceSync`); stock goes on.
4. **What is special there stays:** a sale price (WooCommerce), the price before a sale (Shopify), the MRP (Flipkart, Amazon India).
5. **Exceptions are for one listing:** a price of its own, or left alone.
6. **Every price is a line** in `inv_price_changes`: changed here, sent there, seen there, with time and person. That is for later reports too.

**Own stores** are different in one way: a price somebody changes in the store is meant, so it counts. With the rule "the same price"
it becomes the price here; with any other rule the listing keeps it as a price of its own.

**By file** (Meesho, Myntra and others): the rule and the money it sells in, a price list to download, and their own sheet back with the price column filled in.
Nothing is sent there, so nothing waits for a yes; prices below the cost are marked in the list.

| Marketplace | How its price is changed | Good to know |
|---|---|---|
| Amazon | the same listing call as stock (`purchasable_offer`) | only the price for everybody; business prices and sales stay |
| Flipkart | `/listings/v3/update/price`, 10 at a time | whole rupees, never above the MRP, and the MRP must be there |
| Shopify | `productVariantsBulkUpdate` | the right `write_products`. An app of a seller's own needs it too |
| WooCommerce | `regular_price`, 100 at a time | products whose variations share one stock line are left alone |
| eBay | `bulkUpdateInventory`; listings of the Inventory API there | counts as one of the 250 changes a day |
| Etsy | the listing's inventory, all prices of a listing in one call | only listings that are on sale, or that we paused |
| Walmart | one call per product | about 100 an hour, and a few minutes until buyers see it |

**To confirm in the first trial** (the official pages do not say)

- Flipkart: `selling_price` or `flipkart_selling_price` in its answer. Shopify: how many variants one call takes. Etsy: its lowest price.
- Walmart and eBay: what happens to a price change during a promotion. eBay: whether `fixedPrice` is a number or text.

## Own stores

A store keeps its stock in its own schema, because checkout must lock it. The two sides cannot share one
database transaction, so they talk through a small table in the store, `stock_changes`:

- Checkout, cancellation and the product form add a row in the same transaction as the stock itself.
- `SiteStock` takes rows over exactly once (`inv_absorbed` remembers which), moves the shared stock, and then
  corrects the other stores by the **difference**, so a sale happening at that moment is not lost.
- Its own corrections are rows too (`sync`), so a crash between the two sides repairs itself on the next run.
- Every store writes these rows, connected or not. That gives analytics a history from day one.

## Data kept for analytics

| Table | One row is | Useful for |
|---|---|---|
| `inv_movements` | one stock change: reason, pieces, balance, price, cost, channel, time | stock on any past day, losses, turnover |
| `inv_orders` | one order from any channel, own stores included | sales by channel, day and month |
| `inv_order_lines` | one product in an order: pieces, cancelled pieces, price | best sellers, cancellation rate |
| `inv_items` | one product with its cost | profit |
| `inv_price_changes` | one price: changed here, sent to or seen at a channel, by whom | how sales follow prices |
| `inv_settings` | how long deliveries take, how long an order should last, who gets the low-stock email | when to reorder |
| `inv_purchases`, `inv_purchase_lines` | one order at a supplier: pieces, price, when it should and did arrive | how reliable a supplier is, how costs change |
| `inv_place_stock` | pieces of one product at one place | where stock lies unused |

All of them carry `workspace_id`, so one seller's data never mixes with another's. A disconnected channel keeps its
row (without keys), so old sales still know where they came from.

## How the analytics count

**Sales** (`SalesReport`, Inventory → Analytics)

- A piece is sold on the day of its order. Orders not paid yet, cancelled pieces and orders sent back are no sales.
- Orders from before a connection count, because they were sales; they never touched the stock.
- Sales are the prices of the products: without shipping, before marketplace fees and tax. The screen says so.
- Profit uses the cost saved with the sale (`inv_movements.unit_cost_minor`), or today's cost when none was saved. Pieces
  without any cost are left out, and the screen says how many are in it. A cost in another currency is not used.
  A missing cost is filled in right in the list (`inventory.items.cost`).
- Two currencies are never added up: the screen shows one at a time.
- "Before" is the same length of time just before, up to the same time of day. It is only shown when orders are known
  from that whole time; otherwise "twice as much" would only mean "connected later".
- Days are Indian days (`Days`), not the UTC days the times are stored in.

**Reorder** (`ReorderReport`, Inventory → Reorder)

| Number | How |
|---|---|
| Sold a day | pieces sold in the last 30 (or 90) days ÷ days the product could be bought, at least 7 |
| Lasts | pieces offered (after the ones kept back) ÷ sold a day |
| Order by | the day it runs out − the days new stock takes (7 unless the seller sets it, for all products or for one) |
| How many | enough for 30 days (the seller sets it) − what is still there when it arrives − what is on its way + pieces already sold twice |

Days without stock are left out, or a product that was sold out for weeks would look slow. With less than a week to go by
there is no estimate. Seasons and sales are not foreseen, and the screen says that too.

**Own stores** bring what the reports need and the stock does not (`StoreHistory`): up to two years of orders from before
the connection, once and in parts, and whether an order was shipped, cancelled or sent back. It never changes stock.

## Where it lives

| Part | File |
|---|---|
| Marketplaces: names, fields, help, limits | `app/Platform/MarketplaceCatalog.php` |
| Shared stock and history | `app/Services/Inventory/StockBook.php` |
| Orders → stock | `app/Services/Inventory/OrderBook.php` |
| Own stores | `app/Services/Inventory/SiteStock.php`, `app/Repositories/StockChangeRepository.php` |
| Connections, sending, order pickup, retries | `app/Services/Inventory/ChannelSync.php`, `Channels.php` |
| One class per marketplace API | `app/Services/Inventory/Connectors/` |
| The platform's own apps and their keys | `app/Services/Inventory/MarketplaceApps.php`, `app/Http/Controllers/PlatformMarketplacesController.php` |
| Signing in at a marketplace | `app/Http/Controllers/InventorySignInController.php` |
| Notices of closed eBay accounts | `app/Services/Inventory/EbayNotices.php` |
| Installing our Shopify app, and Shopify's notices | `app/Http/Controllers/ShopifySignInController.php`, `app/Services/Inventory/ShopifyNotices.php` |
| Prices: the rule, what waits for a yes, sending | `app/Services/Inventory/PriceRule.php`, `PriceBook.php`, `PriceSync.php`, `Prices.php` |
| Stock and order files | `app/Services/Inventory/StockFiles.php`, `app/Support/XlsxFile.php` |
| Downloads as Excel or CSV | `app/Services/Inventory/SheetDownload.php`, `app/Support/XlsxWriter.php` |
| Places, bundles, purchase orders | `app/Services/Inventory/Places.php`, `Bundles.php`, `Purchases.php` |
| The morning email | `app/Services/Inventory/LowStock.php`, `app/Mail/LowStockMail.php` |
| What sells where, when to reorder | `app/Services/Inventory/SalesReport.php`, `ReorderReport.php` |
| Older orders and returns of own stores | `app/Services/Inventory/StoreHistory.php` |
| Every five minutes, and every morning | `inventory:sync`, `inventory:low-stock` in `routes/console.php` |

**Adding a marketplace:** add it to `MarketplaceCatalog`, add its switch `inventory.<kind>` to `ToolCatalog`, and for
a direct connection write one `Connector` (a `SignInConnector` where sellers sign in; then also its fields in `MarketplaceApps` and its
steps on the page "Marketplace access"). If its rules forbid sellers' own keys, mark it `approved_only`, and its switch `starts_off`. A test fails while one of the first two is missing.
