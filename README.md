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
| 📊 **Everything the old dashboard had** | Lifetime sales, average order, revenue, tax, shipping and quantity, the orders / amounts chart (24 h to 2 years), last orders, bestsellers, most viewed, new and top customers, last and top search terms. |
| 💱 **One currency** | Stores with different base currencies are converted at the rate of the order day (European Central Bank history, Magento rates or your own list); each user picks the currency to read. |
| 🧭 **What needs attention** | Targets by month with a monthly view and forecast and a year view month by month, automatic insights (stuck orders, searches with no result, stock running out, products taking off, abandoned carts), order flow by status, paid orders not shipped. |
| 🗺️ **Where and when** | Sales map (zoom and drag), buying hours by weekday, top cities, new vs returning customers, coupons, refunds, payment and shipping methods, customer groups, categories. |
| 📈 **Advanced reports** | Sales by store, categories, new vs returning customers, payments, cart-to-order funnel, retention by month, refunds and delivery times over 6 months, 12 months or 3 years. |
| 🌐 **Traffic and edge (optional)** | Connect Google Analytics 4 for sources and campaigns with their conversion, pages, products viewed / added to cart / bought, the visit-to-purchase funnel, devices, countries and visitors right now; connect Cloudflare for traffic, the most requested URLs and those answered 404 or 5xx, cache, security events, real-user speed and errors. |
| ⚡ **Live and health** | Logged-in customers, active carts and orders today, a live feed, plus cron, indexers, cache and error reports at a glance. |
| 🎨 **Made for each user** | Five themes (Aurora, Vision, Mono, Classic, Clear), frame or full screen, animations on or off, a switch per card and the cards in the order you drag them into — saved per admin user. An icon on each card says where its data comes from (Magento, Google Analytics or Cloudflare). Roles decide which cards each user may see. |

**Themes**

<a href="media/readme/themes.png"><img src="media/readme/themes.png" alt="The same dashboard in the Aurora dark glass theme with the Customise panel open: five themes, layout, animations and a switch per card" width="900"></a>

<sub>Aurora theme with the Customise panel: theme, layout, animations and the cards to show.</sub>

**More cards**

<a href="media/readme/cards.png"><img src="media/readme/cards.png" alt="The Money, Catalog, Audience and To do cards with their tabs" width="900"></a>

<sub>Money, Catalog, Audience and To do, each with its own tabs.</sub>

**Targets, month by month**

<a href="media/readme/target-annual.png"><img src="media/readme/target-annual.png" alt="The Target card on its Annual tab: every month of 2026 with its target, the sales achieved and the percentage, the running month with its forecast (demo data)" width="313"></a>

<sub>Annual tab: target, sales and percentage for every month; the running month shows its forecast (demo data).</sub>

<a href="media/readme/target-stores.png"><img src="media/readme/target-stores.png" alt="The Target card on its By store tab: buttons for all stores and the store views chosen in the configuration, with France picked and its month and year against their targets (demo data)" width="313"></a>

<sub>By store tab: the whole shop or one store view against its own targets; the configuration chooses which ones are offered (demo data).</sub>

**Lists with a chart**

<a href="media/readme/lists.png"><img src="media/readme/lists.png" alt="The lists card on Last orders: ten orders with customer, items, status and total, and a column chart of the order totals at the bottom (demo data)" width="748"></a>

<sub>Last orders, bestsellers, most viewed, customers and search terms each end with a chart of their values (demo data).</sub>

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
Dashboard**.

**Update:** same commands without the rebuild; cron keeps the statistics current (every 15 minutes,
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

**Google Analytics and Cloudflare** (same page, optional)

| Setting | What to enter |
| --- | --- |
| GA4 Property ID | the number from GA4 Admin → Property details |
| Service Account Key (JSON) | the JSON key of a Google Cloud service account added as Viewer on the property (Google Analytics Data API enabled) |
| Cloudflare Zone ID | from the zone overview page |
| Cloudflare API Token | a token with Zone → Analytics → Read for that zone |
| Account ID / Web Analytics Site Tag | only for Web Vitals (real-user speed); empty hides them |

Save, then press **Test connection**. Keys are stored encrypted and never shown again. Cron fetches
the data once an hour; the first figures appear after the next run. On the Cloudflare Free plan
some reports (security events, longer ranges) are not available and the card says so.

Each admin user sets theme, layout, animations, live feed and the cards to show under
**Customise** on the dashboard. A setting changed with `bin/magento config:set` reaches the menu
after `bin/magento cache:clean config block_html`.

## What it does not do

It does not count visitors itself (connect Google Analytics for that), does not change orders
and does not replace Magento's Reports menu.
On Adobe Commerce it does not apply role scopes (AdminGws): a role limited to some websites sees all stores.

## Uninstall

```bash
bin/magento module:disable SMCstylus_Dashboard
composer remove smcstylus/module-dashboard
bin/magento setup:upgrade
```

The Magento dashboard is back as soon as the module is disabled (or with **Replace the Magento
Dashboard** set to No). Left behind: the tables `smcstylus_dashboard_daily`,
`smcstylus_dashboard_rate` and `smcstylus_dashboard_user_pref`, two indexes on `quote.updated_at`
and `customer_entity.created_at`, and the settings under `smc_dashboard/*`.

## Where things are

- **Dashboard** (the admin start page) and **SMCstylus Tools → Dashboard** — Open Dashboard, Configuration, Help, About
- **Stores → Configuration → SMCstylus → Dashboard**
- CLI: `bin/magento smcdashboard:rebuild [--from=Y-m-d] [--to=Y-m-d] [--resume] [--rates]`
- Log: `var/log/smcstylus_dashboard.log`

## Links

- Repository: <https://github.com/smcstylus/magento2-dashboard>
- Changelog: [CHANGELOG.md](CHANGELOG.md)
- Issues: <https://github.com/smcstylus/magento2-dashboard/issues>

## License

MIT. See [LICENSE](LICENSE), and [NOTICE](NOTICE) for the parts that come from others.

© Mihai Calin Simion · [simion.mihai.calin@gmail.com](mailto:simion.mihai.calin@gmail.com) · [smcstylus.com](https://smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
