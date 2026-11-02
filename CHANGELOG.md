# Changelog

## [1.2.1] - 2026-11-02

### Fixed

- Google Analytics and Cloudflare settings: the browser no longer fills the property id, site tag, key or token with the administrator's saved login. Needs SMCstylus Main Core 1.21.0.

## [1.2.0] - 2026-11-02

### Added
- Optional Google Analytics 4 connection (service-account key, stored encrypted): a Traffic card with sources and campaigns, pages and landing pages, the shop funnel from visit to purchase, devices and browsers, countries and cities; visitors and pages right now on the Live card.
- Optional Cloudflare connection (API token with Analytics Read, stored encrypted): a Cloudflare card with traffic and cache, security events, real-user speed (Web Vitals) and errors; cache and 5xx share on the Health card.
- A "Test connection" button for each service; data is fetched by cron once an hour (realtime visitors every minute at most), never when the dashboard opens, and secrets never reach logs or the browser.
- A permission for each new card, granted at installation to the roles that already see the dashboard.

### Changed
- Funnel bars show their number beside the bar when it is too short to hold it.

## [1.1.0] - 2026-11-01

### Added
- Advanced reports card (its own permission): sales by store, categories with change vs the previous range, new vs returning customers, payments with canceled-before-payment share, cart-to-order funnel (last 30 days), retention by first-order month, refunds and cancellations, delivery times — over 6 months, 12 months or 3 years (quarters).

### Changed
- Classic theme chart colours reordered for colour-blind readability.

## [1.0.0] - 2026-11-01

### Added
- A dashboard that replaces the Magento dashboard and becomes the admin start page; the Magento dashboard returns with one setting.
- Everything the Magento dashboard showed: lifetime sales, average order, revenue, tax, shipping, quantity, the orders / amounts chart (24 h – 2 years), last orders (each in its own currency), bestsellers, most viewed, new and top customers, last and top search terms, the Release Notification and Admin Usage pop-ups and any block other modules add to the dashboard.
- Conversion of every amount into one display currency at the rate of the order day (European Central Bank history, Magento rates or a manual list); currency buttons per user.
- Cards: monthly target with forecast, automatic insights, order flow by status, sales map (world or a continent, zoom and drag), critical stock, buying hours, live activity, store health, and Money, Catalog, Audience and To do with tabs.
- Five themes (Aurora, Vision, Mono, Classic, Clear — the default), frame or full-screen layout, animations, live feed and a switch per card, saved per admin user.
- A permission per card; roles that could see the Magento dashboard get every card at installation.
- Daily statistics kept by cron and `bin/magento smcdashboard:rebuild` (resumable, `--rates` for the exchange-rate history).
- Translations: en, ro, fr, de, it.
