# Inventory: one stock for every store and marketplace

**Goal.** A seller keeps one number per product here. Their own stores and their marketplaces follow it, and a
sale anywhere lowers it everywhere. Nobody types stock into five panels again.

**Switches.** Platform → Sidebar & tools has a switch for the whole tool and one for each marketplace. The tool
starts **off** for everybody until the platform owner switches it on.

## Phases

| Phase | What the seller gets | State |
|---|---|---|
| 1. Shared stock | Product list with one stock number, stock changes with a reason, full history, own stores connected | built |
| 2. Marketplaces | Connect Amazon, Flipkart, Shopify and WooCommerce; compare numbers first, then send stock | built, needs a trial with real seller accounts |
| 3. Orders | Marketplace orders lower the shared stock, cancellations put it back | built, same trial |
| 4. By file | Meesho, Myntra and others: fill in their stock sheet, read their order file | built (CSV) |
| 5. Analytics | Sales by channel and product, days of stock left, slow and fast sellers, profit | next; its data is already being kept |
| 6. More control | Several warehouses, bundles and packs, purchase orders, low-stock emails, XLSX sheets | later |
| 7. More direct connections | eBay, Etsy, Walmart; Meesho, Myntra and others once they grant API access | later, each needs its own approval |

## Which marketplaces connect how (checked 31 December 2026)

| Marketplace | How | What the seller needs |
|---|---|---|
| Shopify | API (GraphQL 2026-10) | An app from Shopify's Dev Dashboard in the same organisation (client ID and secret), or an older admin token. New admin tokens can no longer be made. |
| WooCommerce | API (REST v3) | A read/write key from WooCommerce → Settings → Advanced → REST API |
| Amazon | API (Listings Items 2021-08-01, Orders 2026-01-01) | A private app in Seller Central: seller ID, client ID, secret, refresh token. The old Orders v0 is removed on 27 March 2027, so it is not used. |
| Flipkart | API (Marketplace Seller v3) | App ID and secret from Seller Dashboard → Manage Profile → Developer Access |
| Meesho, JioMart, AJIO, Nykaa, Tata CLiQ | File | No open seller API found |
| Myntra, Snapdeal | File | An API exists for approved partners only |
| eBay, Etsy, Walmart | File for now | APIs exist; Etsy reviews apps that serve several sellers by hand |

Not stated in the official pages, so the first real trial must confirm it: the host of Flipkart's listing calls
(set in `config/inventory.php`), and Amazon's `DEFAULT` channel for ordinary merchant stock.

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

All of them carry `workspace_id`, so one seller's data never mixes with another's. A disconnected channel keeps its
row (without keys), so old sales still know where they came from.

## Where it lives

| Part | File |
|---|---|
| Marketplaces: names, fields, help, limits | `app/Platform/MarketplaceCatalog.php` |
| Shared stock and history | `app/Services/Inventory/StockBook.php` |
| Orders → stock | `app/Services/Inventory/OrderBook.php` |
| Own stores | `app/Services/Inventory/SiteStock.php`, `app/Repositories/StockChangeRepository.php` |
| Connections, sending, order pickup, retries | `app/Services/Inventory/ChannelSync.php`, `Channels.php` |
| One class per marketplace API | `app/Services/Inventory/Connectors/` |
| Stock and order files | `app/Services/Inventory/StockFiles.php` |
| Every five minutes | `inventory:sync` in `routes/console.php` |

**Adding a marketplace:** add it to `MarketplaceCatalog`, add its switch `inventory.<kind>` to `ToolCatalog`, and for
a direct connection write one `Connector`. A test fails while one of the first two is missing.
