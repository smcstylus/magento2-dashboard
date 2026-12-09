<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="media/readme/logo-light.svg">
  <img src="media/readme/logo.svg" alt="SMCstylus" width="72">
</picture>

# Dashboard

**A modern admin dashboard for Magento 2 that replaces the standard one: everything it showed, plus target, insights, order flow, sales map, stock, buying hours, live activity and store health — in one currency, with five themes and settings per admin user.**

[![Magento](https://img.shields.io/badge/Magento-2.4.6%20–%202.4.7-EE672F?logo=magento&logoColor=white)](#requirements)
[![PHP](https://img.shields.io/badge/PHP-8.1%20–%208.2-777BB4?logo=php&logoColor=white)](#requirements)
[![License: MIT](https://img.shields.io/badge/License-MIT-2ea44f)](LICENSE)
![Languages](https://img.shields.io/badge/i18n-en%20·%20ro%20·%20fr%20·%20de%20·%20it-0a7bbb)

[Why](#why) · [What it does](#what-it-does) · [Requirements](#requirements) · [Install](#install) · [Configuration](#configuration)

<br>

<a href="media/readme/dashboard.png"><img src="media/readme/dashboard.png" alt="The dashboard in the Clear theme: totals, sales chart against the previous period, monthly target, insights, order flow and sales map" width="900"></a>

<sub>The dashboard in the Clear theme (demo data).</sub>

</div>

---

## Why

The standard Magento dashboard shows a few totals, a small chart and five short lists, adds
amounts of stores with different base currencies together, and says nothing about orders that
are stuck, stock that is running out or whether cron still runs. This module keeps everything
it showed and turns the page into the place where an admin learns, at a glance, what needs
attention today.

## What it does

| | |
| --- | --- |
| 📊 **Everything the old dashboard had** | Lifetime sales, average order, revenue, tax, shipping and quantity, the orders / amounts chart (24 h to 2 years), last orders, bestsellers, most viewed, new and top customers, last and top search terms — plus top categories and products without sales in 90 days; product names open the product on the shop, a pencil opens it in the admin. |
| 💱 **One currency** | Stores with different base currencies are converted at the rate of the order day (European Central Bank history, Magento rates or your own list); each user picks the currency to read. An Exchange rates tab shows the rate in use, its day and source, the change in 30 days and a trend line. |
| 🧭 **What needs attention** | Targets by month with a monthly view, forecast and a 12-month chart of target against sales (updated with every order, or with the card's refresh button), a year view month by month and each store drawn like the monthly view, automatic insights (stuck orders, searches with no result, stock running out, products taking off, abandoned carts), order flow by status, paid orders not shipped. |
| 🤝 **Customers to help** | Every 15 minutes the cron looks for customers who got stuck: a cart stuck at payment or at shipping (no delivery price for the address), an order placement that started and failed, an order whose confirmation e-mail did not leave, an online payment still not confirmed. Each case appears in the To do card's Customers to help tab, and its count on the Now card, with what happened, the probable cause, how to help, the customer's contact and newsletter status and a summary of the cart or a link to the order. Mark it contacted, then resolved with an outcome and a note; a case closes by itself when the customer orders alone. Nothing is ever sent to the customer automatically. |
| 🗺️ **Where and when** | Today's sales item by item (country, buyer as first name and initial, group, product, quantity, amount) with the day's subtotal, sales map (zoom and drag), buying hours by weekday, top cities, new vs returning customers, coupons, refunds, payment and shipping methods, customer groups, categories. |
| ⭐ **Reviews** | Reviews to approve, edited in a pop-up (status, store views, texts, star ratings; approve or delete in one click), and scores per store: average stars, 1–5 spread, approved and waiting; with SMCstylus Reviews also the shop reply, verified buyers, helpful votes and photos. |
| 📈 **Advanced reports** | Sales by store, categories, new vs returning customers, payments, cart-to-order funnel, retention by month, refunds and delivery times over 6 months, 12 months or 3 years. |
| 🌐 **Traffic and edge (optional)** | Connect Google Analytics 4 for sources and campaigns with their conversion, pages, products viewed / added to cart / bought, the visit-to-purchase funnel, devices, countries, the share of Unassigned sessions by day, week or month (with an optional reference date to compare before and after a tracking change) and visitors right now; connect Cloudflare for traffic, the most requested URLs and those answered 404 or 5xx, cache, security events, real-user speed and errors. With [SMCstylus SeoLite](https://github.com/smcstylus/magento2-seo-lite) installed, a Search Console card shows Google clicks, impressions, CTR and position, the top pages, the opportunities and the top searches, for all store views or one, with a link to SeoLite's Search Console page. |
| ⚡ **Live and health** | Logged-in customers, active carts (open them to see each cart: products, customer or guest, addresses with masked phone, methods, coupon and how far the checkout went) and orders today, every event of the last 24 hours in a scrolling list with type filters and counts, newest or oldest first and Load more, plus cron, indexers, cache and error reports at a glance. |
| 🎨 **Made for each user** | Five themes (Aurora, Vision, Mono, Classic, Clear), frame or full screen, animations on or off, a switch per card and the cards in the order you drag them into — saved per admin user. The cards of a row always have the same height and every row fills the width, also with cards hidden or reordered; charts and the sales map grow with their card, and most lists show 20 rows. An icon on each card says where its data comes from (Magento, Google Analytics, Search Console or Cloudflare). Roles decide which cards each user may see. |

**Themes**

<a href="media/readme/themes.png"><img src="media/readme/themes.png" alt="The same dashboard in the Aurora dark glass theme with the Customise panel open: five themes, layout, animations and a switch per card" width="900"></a>

<sub>Aurora theme with the Customise panel: theme, layout, animations and the cards to show.</sub>

**More cards**

<a href="media/readme/cards.png"><img src="media/readme/cards.png" alt="Four cards with demo data: Money on its Exchange rates tab (rate per 1 EUR, day, source, 30-day change and trend), Reviews on Scores per store (average stars, 1 to 5 spread, approved, pending, shop replies, photos, verified buyers), Audience and To do" width="900"></a>

<sub>Money on Exchange rates, Reviews on Scores per store, Audience and To do, each with its own tabs (demo data).</sub>

**Targets, month by month**

<a href="media/readme/target-annual.png"><img src="media/readme/target-annual.png" alt="The Target card on its Annual tab: every month of 2026 with its target, the sales achieved and the percentage, the running month with its forecast (demo data)" width="313"></a>

<sub>Annual tab: target, sales and percentage for every month; the running month shows its forecast (demo data).</sub>

<a href="media/readme/target-stores.png"><img src="media/readme/target-stores.png" alt="The Target card on its By store tab: buttons for all stores, FR, DE and RO, with France picked and drawn like the Monthly tab — a ring at 39%, the month's sales against its target and the forecast — and the year below (demo data)" width="313"></a>

<sub>By store tab: the whole shop or one store view, drawn like the Monthly tab, with its year below; the configuration chooses which ones are offered (demo data).</sub>

**Lists with a chart**

<a href="media/readme/lists.png"><img src="media/readme/lists.png" alt="The lists card on Last orders: orders with customer, items, status and total, and a column chart of the order totals at the bottom (demo data)" width="748"></a>

<sub>Last orders, bestsellers, most viewed, top categories, products without sales, customers and search terms each end with a chart of their values (demo data).</sub>

<a href="media/readme/lists-tabs.png"><img src="media/readme/lists-tabs.png" alt="The lists card on No sales in 90 days: products with their stock, last sale and days since, a pencil on each row to open the product in the admin, and a column chart of the days without a sale (demo data)" width="748"></a>

<sub>Top categories and No sales in 90 days are tabs of the lists card; a product name opens it on the shop, the pencil opens it in the admin (demo data).</sub>

**Active carts**

<a href="media/readme/active-carts.png"><img src="media/readme/active-carts.png" alt="The Active carts pop-up: on the left three carts with customer or guest, store, items and value; on the right the chosen customer's cart with checkout progress, account, addresses with the phone masked, shipping method, coupon, products and totals (demo data)" width="900"></a>

<sub>Click Active carts on the Now card: every cart of the chosen stores, and for each one the products, the customer or guest and how far the checkout went (demo data).</sub>

**Reviews**

<a href="media/readme/review-popup.png"><img src="media/readme/review-popup.png" alt="The review pop-up: product, status, store views, nickname, summary, text and star ratings, plus the SMCstylus Reviews fields — verified buyer, helpful votes, shop reply with notify the author, and photos with delete — and the Delete, Approve and Save buttons (demo data)" width="600"></a>

<sub>A review to approve opens in a pop-up: edit, approve or delete it; with SMCstylus Reviews also the shop reply, verified mark, helpful votes and photos (demo data).</sub>

## Requirements

- Magento Open Source / Adobe Commerce 2.4.6 or 2.4.7 (tested on 2.4.6-p15)
- PHP 8.1 – 8.2 (tested on 8.1)
- [SMCstylus_MainCore](https://github.com/smcstylus/magento2-main-core) 1.20.3 or later
- A browser from the last two years (the page uses CSS `:has()` and `color-mix()`)
- Optional: outbound HTTPS to `www.ecb.europa.eu` for exchange rates, to `oauth2.googleapis.com` and `analyticsdata.googleapis.com` for Google Analytics, to `api.cloudflare.com` for Cloudflare; SMCstylus Cron Manager, JsGuard, Product Feed and RMA add rows when they are installed.

## Install

```bash
composer require smcstylus/module-dashboard
bin/magento module:enable SMCstylus_Dashboard
bin/magento setup:upgrade
bin/magento setup:di:compile   # production mode
bin/magento setup:static-content:deploy <your admin locales>   # production mode
bin/magento smcdashboard:rebuild --rates   # exchange-rate history + daily statistics, once
bin/magento cache:flush
```

After that the admin start page is the new dashboard. Roles that could see the Magento dashboard
see every card; restrict a role under **System → Permissions → User Roles → SMCstylus Modules →
Dashboard**. Customers to help has two permissions under To do: **Customers to help** (see the list and the
count on the Now card) and **Mark alerts as contacted or resolved**. Neither is granted automatically, not even to
roles that see the To do card: administrators see the tab, and nobody else sees customers' contact details until
an administrator ticks **Customers to help** (and, to mark alerts, **Mark alerts as contacted or resolved**) for
their role under To do in **Role Resources**.

**Update:** `composer update smcstylus/module-dashboard`, then the same `bin/magento` commands without `module:enable` and the rebuild; cron keeps the statistics current (every 15 minutes,
plus a nightly pass).

## Configuration

**Stores → Configuration → SMCstylus → Dashboard**

| Setting | Default |
| --- | --- |
| Replace the Magento Dashboard | Yes |
| Store Selector | Automatic (buttons up to 6 store views, then a searchable list) |
| Map Region | Whole world (or fit the countries with orders, or one continent) |
| Card Cache (seconds) | 300 |
| Default Display Currency | the base currency |
| Exchange Rates From | European Central Bank (or Magento rates, or a manual list) |
| Targets by Month (one row per year) / Default Monthly Target | empty (global, per website or per store view) |
| Order Flow: statuses, stuck after (days), per status, statuses that need no shipping, delivered status | the statuses of new, pending payment, payment review, processing and on hold; 7 days; none |
| Critical stock at or below / stock lasts less than (days) | 5 / 10 |
| Cart abandoned after (minutes) / live refresh (seconds) | 60 / 30 |
| Update Sales on Every Order | Yes (a saved order recalculates its day at once and the Target card refreshes by itself; No: every 15 minutes or with the card's refresh button) |

**Google Analytics and Cloudflare** (same page, optional)

| Setting | What to enter |
| --- | --- |
| GA4 Property ID | the number from GA4 Admin → Property details |
| Unassigned reference date | optional, YYYY-MM-DD: the date your tracking changed; Traffic › Unassigned then marks it and compares before and after |
| Service Account Key (JSON) | not here: one key for every SMCstylus module, in Stores → Configuration → SMCstylus → Main Core → Google (MainCore 1.28.0 or later). Add the service account as Viewer on the property and enable the Google Analytics Data API |
| Cloudflare Zone ID | from the zone overview page |
| Cloudflare API Token | a token with Zone → Analytics → Read for that zone |
| Account ID / Web Analytics Site Tag | only for Web Vitals (real-user speed); empty hides them |

Save, then press **Test connection**. Keys are stored encrypted and never shown again. Cron fetches
the data once an hour; the first figures appear after the next run. On the Cloudflare Free plan
some reports (security events, longer ranges) are not available and the card says so.

**Customers to Help** (same page)

| Setting | Default |
| --- | --- |
| Detect Customers to Help | Yes (the cron checks every 15 minutes; No stops the detection, the tab says it is turned off and the Now card shows no count) |
| Customers Not Subscribed to the Newsletter | Warn only (a Not subscribed badge; Block masks their name, e-mail and phone and refuses Mark as contacted) |
| Cart Stuck at Payment or Shipping After (minutes) | 20 |
| Failed Order Placement After (minutes) | 10 |
| Order Confirmation Not Sent After (minutes) | 10 |
| Payment Still Pending After (minutes) | 30 |
| Payment Methods Paid Later | checkmo, banktransfer, cashondelivery, purchaseorder (their orders wait for payment on purpose and raise no alert) |
| Check Carts Changed in the Last (days) | 7 (also how far back the first run looks) |
| Close Untouched Alerts After (days) | 14 (an alert still open or contacted is closed as No action needed after this many days without the detector seeing the problem again; the clock runs from the last time it saw the case) |
| Delete Resolved Alerts After (days) | 180 (never fewer than the days of carts checked) |

The alert table keeps a copy of the customer's contact details (name, e-mail, phone) for as long as the alert lives, up to
the retention settings above (default: resolved alerts 180 days), and deleting the customer in Magento does not remove it;
lower Delete Resolved Alerts After to keep less (never below the days of carts checked; the module enforces that).

Each admin user sets theme, layout, animations, live feed, the minimum rows and the maximum of the lists (the Now card's
events and Money › Today; the lists grow with the card and scroll beyond it) and the cards to show under **Customise** on the dashboard. A setting changed with `bin/magento config:set` reaches the menu
after `bin/magento cache:clean config block_html`.

## What it does not do

It does not count visitors itself (connect Google Analytics for that), does not change orders,
does not write to customers (Customers to help only shows who to contact) and does not replace Magento's Reports menu.
On Adobe Commerce it does not apply role scopes (AdminGws): a role limited to some websites sees all stores.

## Uninstall

```bash
bin/magento module:disable SMCstylus_Dashboard
composer remove smcstylus/module-dashboard
bin/magento setup:upgrade
```

The Magento dashboard is back as soon as the module is disabled (or with **Replace the Magento
Dashboard** set to No). Left behind: the tables `smcstylus_dashboard_daily`,
`smcstylus_dashboard_rate`, `smcstylus_dashboard_user_pref` and `smcstylus_dashboard_alert`, two indexes on `quote.updated_at`
and `customer_entity.created_at`, and the settings under `smc_dashboard/*`.

## Where things are

- **Dashboard** (the admin start page) and **SMCstylus Tools → Dashboard** — Open Dashboard, Configuration, Help, About
- **Stores → Configuration → SMCstylus → Dashboard**
- **System → Permissions → User Roles → SMCstylus Modules → Dashboard** — one permission per card, plus Active carts under Live activity and Customers to help / Mark alerts as contacted or resolved under To do; the review pop-up also needs Magento's **Marketing → All Reviews**
- CLI: `bin/magento smcdashboard:rebuild [--from=Y-m-d] [--to=Y-m-d] [--resume] [--rates]`
- CLI: `bin/magento smcdashboard:alerts [--dry-run]` — look for customers to help now (`--dry-run` only prints how many each rule would raise)
- Log: `var/log/smcstylus_dashboard.log`

## Links

- Repository: <https://github.com/smcstylus/magento2-dashboard>
- Changelog: [CHANGELOG.md](CHANGELOG.md)
- Issues: <https://github.com/smcstylus/magento2-dashboard/issues>
- Packagist: <https://packagist.org/packages/smcstylus/module-dashboard>

## License

MIT. See [LICENSE](LICENSE), and [NOTICE](NOTICE) for the parts that come from others.

© Mihai-Călin SIMION · smcstylus@gmail.com · [www.smcstylus.com](https://www.smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
