# Shipping

Written 2027-01-02. B2C parcels inside India only. Money is integer paise.

## 0. What is built: the seller's own couriers

Sellers connect their own account, send orders from the order page or several at once, refresh, print, cancel and read the log.
Our own courier, **BharatShip**, is described in section 0b. Sections 1 to 12 are the older plan for it; where they differ, 0b is what is built.

- **Couriers** (`app/Platform/CourierCatalog.php`, one class each in `app/Services/Shipping/Carriers`): Delhivery, Shiprocket, NimbusPost,
  iThink, Shadowfax; off until tried with a real account: Ekart, Blue Dart, DTDC. All were written from documentation and tested with faked
  answers only. Before offering one: connect a real account, send one parcel, follow it, cancel one.
- **Still to confirm with a real parcel**: iThink reads the weight as kg; Blue Dart's COD sub-product is "C"; Delhivery's answers for a new
  number and for a cancellation are undocumented and read defensively.
- **Fee** (`ShipFees`): one for prepaid and one for COD orders, 0 until set, another one per person. Taken in the transaction that makes the
  parcel; back once when it is not booked or is cancelled before pickup. Below zero only as far as `ship_terms.credit_minor`. No GST is added
  or shown for it yet.
- **No double booking** (`ParcelWork`): a unique key allows one live parcel per order, and a booking is claimed in the database before the
  courier is asked. No clear answer means "checking": it is looked up, and only booked again where the courier can't make two
  (`Carrier::repeats()`). Else the seller says what they see in their courier account.
- **News**: `parcels:follow` every 5 minutes asks about what is due (every 30 minutes to 3 hours by state). Webhooks are never believed; they
  only make us ask sooner. The order moves by itself; COD is not marked as paid by itself.
- **Logs** (`ParcelLog`): sellers see them until 60 days after the order was placed, the platform owner until day 90, then
  `parcels:prune-logs` deletes them (daily). The parcel, its number and last status stay. No buyer details and no keys are in them.
- **Screens**: store → Parcels, Courier accounts, the Shipping panel of an order. Platform → Parcels: overview, all, people, fee, couriers.
  Switches: `parcels` and its options in Sidebar & tools, each courier under Platform → Parcels → Couriers.
- **Live server**: needs the scheduler and a worker for the `default` queue, both already there. `DB_QUEUE_RETRY_AFTER` must stay above 150.

## 0b. What is built: our own courier, BharatShip

One account of the platform, for every store (`OwnCourier`, `Carriers/BharatShip`). Written from BharatShip's documentation and tested with
faked answers only. Both switches, `parcels.studio` and `parcels.studio-cod`, are off until set.

- **Name**: stores and shoppers only ever see **Studio Courier** (`CourierCatalog::OURS_NAME`) and the courier that carries the parcel. Texts from
  BharatShip go through `CourierCatalog::veil()`, and its labels are handed on as files. Only Platform → Parcels names BharatShip. What it prints on
  the label and the messages it sends to shoppers itself are set in the BharatShip account.

- **Account**: Platform → Parcels → BharatShip. Tried, then stored encrypted. A store only gives its pickup address, which is registered there.
- **Price**: asked at BharatShip at the moment of booking, plus our percent and a fixed amount (standard, or per person). Never below the cost.
  Refused when it is higher than what the store saw. Stores never see the cost. Without a choice (several orders at once) the cheapest is taken.
- **Wallet**: price and the money held for a return are taken before BharatShip is asked. The held part comes back on delivery, is used when the
  parcel returns; all of it comes back when nothing is booked or it is cancelled before pickup.
- **No clear answer**: BharatShip has no search, so only the platform owner settles it, on the page of the parcel. Never booked again by itself.
- **Cash on delivery**: after delivery the cash is "waiting"; it goes into the wallet when the owner ticks it under Cash collected.
  Get legal and accounting advice before switching it on.
- **Extra weight**: BharatShip doesn't report it in the API. The owner compares the bill and corrects the price on the page of the parcel.
- **Still to confirm with a real parcel**: weight is in kg; status 7 "RTO" means "on its way back" until a return status came before it; couriers
  in the price list are matched to codes by name; a cancelled parcel is refunded. Orders of ₹50,000 and more are refused (e-way bill).
- **Not built**: prices by kind of goods, returns from the buyer, automatic reading of the bill.

## 1. Two ways to ship

| | Our courier | Own courier |
|---|---|---|
| Courier account and key | The platform's | The seller's |
| Who the courier bills | The platform | The seller |
| What the seller pays us | Our rate (freight, COD fee, return, extra weight) + GST | A fixed fee per order + GST |
| Who gets COD cash from the courier | The platform, which passes it on | The seller, directly |
| Risk for the platform | Real: prepaid wallet, reserves and COD rules below | Only the fee |

A store can use both. Typing in a tracking number by hand, as today, stays possible.

## 2. What exists and what has to change

- `WalletService` has row locks, paise and a ledger unique on (`source_type`, `source_id`). Reuse it.
- `unsignedBigInteger` adds no check in PostgreSQL, so the database does not stop a negative balance. Add CHECK constraints.
- `PlatformWalletController::review` writes the balance and ledger itself. Route it through the wallet service.
- `spendable()` knows the hold (`security_fee_minor`) only. It must also subtract reservations and add the credit limit.
- `PlatformShipping` is one card with two zones and no cost price. It becomes the first default rate card.
- `QuoteCalculator` keeps deciding what the shopper pays. What the seller pays us is a separate number.
- One worker serves `--queue=default`. Shipping gets its own queue and worker, so a bulk run never delays emails.
- `retry_after` defaults to 90 s and the worker timeout is 150 s: a long job can be started twice. Check the live value; it must exceed the timeout.
- Products have a weight but no box size. Add length, width, height and a handling category.

## 3. Money rules

Available to book = balance - hold - reserved + credit limit. The credit limit is 0 unless the owner grants one to that user.

1. Quote: our sell price and our cost, both stored on the parcel. Later price changes never touch it.
2. Reserve in one locked transaction: freight + COD fee + return freight + GST. Not enough money: no courier call is made.
3. Book at the courier, outside the transaction.
4. AWB received: freight and COD fee become a charge. The return part stays reserved.
5. Refused by the courier: everything is released.
6. Delivered: the return part is released. Returned: it is charged; whether the COD fee goes back is a setting.
7. Cancelled before pickup: refunded once the courier confirms the cancellation.

Example with made-up prices: freight 60 + COD 40 + return 50 = 150, GST 18% = 27, reserved 177.
Delivered: 118 charged, 59 released. Returned with the COD fee given back: 110 + 19.80 = 129.80 charged, 47.20 released.

Late charges (extra weight, late return bills) can be more than what is left. The balance still never passes the limit: the
missing part becomes a **due**. Dues stop new bookings and withdrawals, and are taken first from the next deposit or COD money.

### Guards
- Every movement has a unique source, so a repeated job, click or webhook can't charge twice.
- CHECK: reserved >= 0, and balance >= -credit limit. Lowering a limit below what is used is refused.
- Ledger lines can't be updated or deleted (database trigger). Corrections are new lines with a reason.
- Every night: ledger sum = balance, open reservations = reserved. A difference stops bookings for that wallet and alerts the owner.
- A sell price below cost + minimum margin is refused, unless the owner confirms it for that user.
- If the courier's live cost at booking is above our price, the parcel stops in Problems.
- A withdrawal needs: no dues, and only money that is not reserved. A wallet can't close with open parcels.
- Daily parcel and COD value limits for new users. Identity and bank details are checked before "our courier" opens.

## 4. COD (our courier)

States: to collect -> collected (courier says delivered) -> received (money in our bank, matched to the courier's statement)
-> available -> paid out. A return ends it.

- COD is a separate pocket, shown beside the prepaid balance and never mixed with it.
- It becomes available only at **received**. "Delivered" alone pays nothing.
- Dues and return charges are taken first. The seller can move available COD to prepaid, or have it paid to the bank.
- The owner uploads the courier's remittance statement. It is matched on AWB and amount; differences go to Problems.
- Payouts are made in batches: one action prepares, a second with two-step sign-in approves.

Open legal point: whether taking in COD and passing it on needs RBI authorisation. The 2025 payment aggregator directions define
COD, and summaries say escrow may not be used for it, but we could not settle this case from the text. RBI's closed-wallet rule
says no cash withdrawal, while today's wallet can be withdrawn. Ask a CA or fintech lawyer before part 4 goes live.

## 5. Prices

Order: this user + courier -> this user -> default + courier -> default. The first one found wins.

- Zones: same city, same state, metro to metro, rest of India, north-east and J&K.
- Weight: the higher of real weight and L x W x H / divisor (per courier), rounded up to the slab.
- Per card: freight per zone and slab, extra slab, return, COD fee (fixed or %, whichever is higher), minimum margin, GST.
- Own courier: fee per order, per user editable, optional free orders per month.
- Handling categories with a surcharge or a block: normal, fragile, liquid, battery, high value, not allowed.
- Cards have versions and a start date. Each change is in the audit log.

## 6. Booking without doubles

States: draft, queued, reserved, booking, **checking**, booked, pickup asked, picked up, in transit, out for delivery,
delivered, not delivered, returning, returned, lost, cancelled, failed.

A timeout means we don't know whether a parcel exists. It goes to **checking**: never rebooked and never refunded until the
courier has been asked.
- Delhivery: take the waybill number first and send it along. A used order ID is refused as a duplicate.
- Shiprocket: the same `order_id` returns the existing order, and a second AWB request is refused.
- Still unknown after 30 minutes: Problems, for a person to decide.

Bulk: check all rows first and show count, total and failures. Then one batch, one job and one transaction per parcel.
Money runs out: the rest wait and can be resumed. The batch can be paused; one bad row never stops the others. The owner can
pause a courier or everything.

## 7. Status

- Webhook: the secret is checked, the event is stored once, and the status is then read from the courier. A webhook alone never moves money.
- Scheduled reading of open parcels, because Shiprocket does not resend missed webhooks.
- Refresh on each order, at most once a minute per parcel, and Refresh selected. Both show when it was last checked.
- Older events never overwrite newer ones. The order in the store follows, and the shopper sees it.

## 8. Couriers

| Courier | Found on 2027-01-02 | Plan |
|---|---|---|
| Delhivery | Public docs, staging, 30 AWBs per tracking call, 750 calls / 5 min / IP, rate estimate 40 / min, push set up by their team | First; both modes |
| Shiprocket | Public docs, **no sandbox**, 360 calls / min, 50 AWBs per call, token about 10 days, webhook without retry | First; own courier. Ours only with written permission |
| iThink | Public docs: order, cancel, track, label, pincode, rate | Second |
| NimbusPost | Postman page exists; content not readable | After their docs |
| Ekart, Xpressbees, Blue Dart, DTDC, Shadowfax | No readable public docs | After a contract and docs; meanwhile through Shiprocket |
| Ecom Express | Bought by Delhivery in 2025 | Not built |

One `CourierConnector` contract (like `Inventory/Connectors`): check key, serviceability, cost, create, find by reference, label,
pickup, cancel, track many, not-delivered action, read webhook. A courier that lacks one says so and the screen hides it.

Delhivery's label API returns data, not a PDF, so we draw that label ourselves.

## 9. Screens

Owner (Platform -> Shipping), one page each: Overview, Parcels, Users, One user, Couriers, Rate cards, Fees & categories, Wallets &
limits, COD & payouts, Weight differences, Not delivered & returns, Bulk runs, Problems, Reports, Switches.

Seller (Sell -> Shipping), one page each: Overview, Orders to ship, Parcels, One parcel, Bulk runs, Not delivered, Returns,
Weight differences, COD, Charges, Couriers, Courier rules, Pickup addresses, Price calculator.

Lists filter by date, user, store, courier, mode, status, payment, zone, weight, batch and money state; saved filters; CSV export.

Overview for the owner: parcels, income, courier cost, profit, return %, delivery days, COD outstanding, dues, loss-making users
and couriers.

Switches (`ToolCatalog`, all `starts_off`): shipping, our courier, own courier, COD, bulk, automatic booking, not-delivered actions,
weight disputes, payouts, each courier. Each also per user. Off stops new work only; parcels on their way keep updating.

## 10. Data

Central, because money and owner reports cross stores: `ship_couriers`, `ship_accounts` (encrypted keys), `ship_rate_cards`,
`ship_rate_lines`, `ship_user_settings`, `ship_pickups`, `ship_parcels`, `ship_events`, `ship_batches`, `ship_charges`,
`ship_cod`, `ship_remittances`, `ship_payouts`, `ship_weight_cases`, `ship_webhooks`, `wallet_reservations`, `wallet_dues`.
`ship_parcels` holds site id and order id. One live parcel per order, guarded by a unique index.

## 11. Security

Keys encrypted and never shown again. Each query is limited to the seller's own sites. Courier addresses are fixed in code, so a
seller can't make the server call another address. Limits on wallet, booking and refresh. Two-step sign-in for prices, limits,
payouts and corrections. Audit log for each. Addresses and phones are hidden in logs and deleted from events after a set time.

## 12. Parts, each tested and switched on by itself

1. Wallet: reservations, limits, dues, guards, nightly check.
2. Own courier: Delhivery and Shiprocket, parcels, labels, tracking, Refresh, fee per order.
3. Bulk runs, courier rules, pickup addresses.
4. Our courier, prepaid orders: rate cards, per-user prices, profit guard.
5. COD: statements, pocket, payouts. After legal advice.
6. Not delivered, returns, weight differences, reports.
7. iThink, then others as contracts arrive.

Must be tested: 50 bookings at once on a wallet with money for 10; the same job twice; a timeout after the courier accepted; a
webhook twice and out of order; a return after the wallet was emptied; one seller opening another's parcel.
