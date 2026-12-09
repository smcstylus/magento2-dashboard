# Changelog

## [1.16.3] - 2026-12-09

### Changed

- Author identity and contact details (name Mihai-Călin SIMION, smcstylus@gmail.com, www.smcstylus.com); single author.

## [1.16.2] - 2026-11-24

### Changed
- Traffic card, Unassigned tab: the last two days are marked provisional (Google Analytics still assigns their sessions) and left out of the averages and insights; the share is coloured green under 10 %, yellow up to 25 % and red above; the list is taller; a line chart of the share per day, week or month (following the Day / Week / Month switch) sits under the list, with a short legend.

## [1.16.1] - 2026-11-24

### Fixed
- Customers to help, with the block policy for customers not subscribed to the newsletter: the automatic check no longer shows their city and postcode (only the country) nor e-mail addresses inside a mail server error, and the pop-up and page no longer show their city; in the grid, searching or filtering by name, e-mail or phone (and the keyword search) only looks at subscribers, and sorting by those columns is ignored, so the hidden details cannot be guessed.

## [1.16.0] - 2026-11-24

### Added
- Customers to help page (Dashboard > Customers to help, and a See all link in the To do card): every alert in a grid with filters on each column, keyword search (name, e-mail, phone), sorting, paging and column choice, quick filters (Not resolved, New, Contacted, Resolved, All) and, above it, the counts of new and contacted alerts and of the alerts resolved in the last 30 days (helped by us and ordered on their own, with their amounts). It follows the To do card's permissions (Customers to help to see, Mark alerts as contacted or resolved to mark) and the newsletter policy (contact details masked under Block). There is no export, so the contact details stay in the admin.
- Automatic check on every alert (pop-up and page), so customer care does not have to look on the server: whether the customer ordered since (or an order attempt was canceled or is still waiting for payment, with a link); for card payments, what Braintree saw around that time, with the bank's answer explained (for example "not enough money on the card", "the bank wants the customer to call it", "the 3D Secure check was not passed"), or that no payment reached the bank; for a missing delivery price, which delivery prices exist now for the cart's address and what the delivery methods answer; for an unsent confirmation, whether order e-mails are off, the mail server's error (SMCstylus MailManager) or a stalled sending job. Read-only; results are kept 10 minutes.
- The page is also under Sales > Operations, like the return requests, when Stores > Configuration > SMCstylus > Main Core > Show in Magento's menus > Dashboard is on.
- A click on an alert opens it in a pop-up, both in the To do card and on the new page; the icon beside each alert opens it on its own page. The alert shows what the customer had in the cart (or ordered): product with a link to it, SKU, quantity, price and row total, so the shop can talk about the actual products.

### Changed
- How to help: the texts now tell customer care what to say and offer (bank transfer, proforma invoice, another card, the delivery price) and point to the automatic check, instead of asking them to check logs or settings.
- Alerts store when they happened (the cart's last activity or the order's creation) in their own column, so the page can sort and filter by it; alerts saved before are filled in by setup:upgrade.

## [1.15.1] - 2026-11-24

### Fixed
- To do card, Customers to help: the list showed when the alert was detected, so every alert appeared as a few minutes old after the first detector run. It now shows when it happened (the cart's last activity, or when the order was placed), and the alert's pop-up shows both Last activity and Detected. Alerts saved before this version get the time at the detector's next run.

## [1.15.0] - 2026-11-23

### Added
- To do card: a Customers to help tab with the customers who got stuck and may need a call or an e-mail. Five rules find them: a cart stuck at the payment step (address, delivery and payment method chosen, no order), a cart stuck at shipping (address entered but no delivery price for it), an order placement that started and failed, an order whose confirmation e-mail did not leave, and an online payment still not confirmed (payment methods that are paid later, such as bank transfer, are left out). One alert per customer e-mail for carts, one per order for orders. Each alert shows what happened, the probable cause, how to help, the customer's name, e-mail, phone and newsletter status, and a summary of the cart (checkout step, methods, coupon, items, amount) or a link to the order.
- Alerts can be marked contacted, then resolved with an outcome (paid with another method or card, ordered on their own, gave up, could not be reached, no action needed, other) and a note (required for Other). An alert closes by itself when the customer orders alone, when the confirmation e-mail leaves or when the payment arrives; an alert still open or contacted closes by itself as No action needed after 14 days without the detector seeing the problem again (the clock runs from the last time it saw the case), and resolved ones are deleted after 180 days (never sooner than the days of carts checked). A Not resolved / All switch and a summary of the last 30 days (cases, helped by us, ordered on their own, with their amounts) sit above the list.
- New settings group Stores > Configuration > SMCstylus > Dashboard > Customers to Help: detection on or off, what to do with customers not subscribed to the newsletter (warn only, or block: the customer's name, e-mail and phone masked and Mark as contacted refused), the minutes after which each rule fires, the payment methods paid later, how many days of carts to check, and when alerts close or are deleted.
- Two permissions under To do: Customers to help (see the tab and the count) and Mark alerts as contacted or resolved. The two new permissions are NOT granted automatically (customers' contact details are personal data): administrators see the tab, other roles are granted `Customers to help` (and `Mark alerts as contacted or resolved`) in System > Permissions > User Roles.
- A cron job every 15 minutes finds and updates the alerts, and the command `bin/magento smcdashboard:alerts` runs it at once (`--dry-run` only prints how many alerts each rule would raise).
- Now card: a Customers to help count of the new alerts; a click opens the tab in the To do card.
- Target card, Monthly tab: the year line and the 12-month chart of target against sales (for the stores chosen at the top) beside the ring.

### Changed
- Card redesign: the cards are bigger, with room for more rows: lists show up to 20 rows instead of 10 (the Details card, Catalog, Money, Reviews, Audience, Stock, To do and Search Console; the Traffic, Cloudflare and Reports lists stay at 10).
- The cards of a row have the same height and every row fills the width: no gaps between cards, also when cards are hidden or reordered (a card next to a gap is widened to fill it).
- The default order and widths follow the new layout (totals; sales beside target and KPIs; order flow; Now and insights; Money and To do; sales map and details; then the other cards). Users with a saved card order keep it and must press Reset order (Customise > Reset the card order) to see the new default order.
- Charts (sales, details, Target, Cloudflare, Reports) and the sales map grow with their card; the map shows the whole region and lists up to 10 countries.
- Target card: two halves (ring and texts on the left, the chart on the right; one above the other in a narrow card), a 150 px ring on every tab, the store picker in the title row and no inner scrollbar.
- Customise > Visible rows is now the minimum height of the Now and Money › Today lists: the lists grow with the card and scroll beyond it.
- Card rows no longer have a fixed 118 px minimum and cards are no longer packed out of order: each card has a minimum height (320 or 420 px) and the cards keep their order.

## [1.14.0] - 2026-11-23

### Added
- Traffic card: an Unassigned tab with the share of Google Analytics sessions whose channel is Unassigned: per row the Unassigned sessions, all sessions and the percentage, newest first. A Day / Week / Month switch groups the rows by day, by week (Monday to Sunday) or by month; the period that is still running is marked “in progress”. Under the table: the share of the last 7 complete days and the day with the highest share.
- New optional setting Stores > Configuration > SMCstylus > Dashboard > Google Analytics and Cloudflare > Unassigned reference date (YYYY-MM-DD, shown when Google Analytics is on): the date something changed in the tracking. When it falls inside the period shown, the table gets a “Reference date” line at that point, the last-7-days line adds the share before that date, and a line says whether the share went down, up or stayed the same since then (with both percentages, once there are at least 3 complete days on each side).
- When the SMCstylus GoogleTagManager diagnostics table has rows for those days, the Day view gets one more column: the share of pages without a hit that opens a session. Without that data the column does not appear.
- Google Analytics sessions with the source `smctest` (test traffic) are left out of this tab.

## [1.13.1] - 2026-11-16

### Fixed
- Target card, the Now list and Money › Today: the figures no longer touch the scrollbar; the scrolling area keeps room for it and a small gap on the right.

## [1.13.0] - 2026-11-16

### Added
- Target card: a refresh button in the header, like the Now card's. It recalculates today's statistics at once and draws the card again (the answer is never taken from the card cache), instead of waiting for the next 15-minute cron run.
- Target card, By store tab: a chart under the year line with every month of the year, the target set (outlined bar) and the sales reached (filled bar, green once the target is met), with the amounts and the percentage on hover.
- Periods 90 days and 180 days in the top bar, after 30 days (by day, compared with the 90 or 180 days before). Google Analytics and Cloudflare cards use their 30-day range for 90 days and their 12-month range for 180 days.
- New setting Stores, Carts and Live › Update Sales on Every Order, on by default. Each saved order (new, changed, refunded; storefront, admin, API or cron) recalculates the statistics of its day right after it is saved; a failure there is only logged and never affects the order (the 15-minute cron catches the day up). While it is on, the Target card asks again at the live refresh interval and redraws only when its figures changed. Off: the statistics follow the cron, or the refresh button.

## [1.12.0] - 2026-11-16

### Added
- Search Console card, shown only when SMCstylus SeoLite is enabled and the user may open SeoLite's Search Console page (and has the new card permission). It reads what SeoLite last pulled from Google (the 28 days ending 3 days before the pull): clicks, impressions, CTR and average position (weighted by impressions), then three tabs — Pages (top 10 by clicks, with the type and an Opportunity badge), Opportunities (position 5 to 20 with a CTR under SeoLite's limit, by impressions; the count is on the tab) and Top searches (summed over all pages).
- The card has its own store view choice, All store views or one (only store views with SeoLite's Search Console switch on); it is kept with the tab per user. The dashboard's period and store filter do not apply, the card says which dates it shows.
- “Open Search Console” in the card header and “All pages in Search Console” under the list open SeoLite's Search Console page; without data the card links to SeoLite's settings.
- Upgrading grants the new card to the roles that already see the dashboard (same rule as the earlier card grants).

## [1.11.0] - 2026-11-13

### Changed
- Google Analytics 4 uses the one Google service-account key that every SMCstylus module shares, in Stores > Configuration > SMCstylus > Main Core > Google (MainCore 1.28.0). The Dashboard settings no longer have their own key field; GA4 keeps its switch, property ID and Test connection button, which now tests the property with that key.
- Upgrading moves a key saved in the Dashboard to Main Core when Main Core has none yet (copied as stored, still encrypted): the default value, or when that is empty the first website or store view value. The default, empty and copied old settings are removed; other store-scoped values are kept.
- The access token comes from MainCore's `ServiceAccountToken`; the Dashboard's own JWT code is gone. Saving the key in Main Core drops the cached tokens.
- Requires SMCstylus Main Core 1.28.0 or later.

## [1.10.0] - 2026-11-04

### Added
- Money card: a Today tab, first and the default — every product sold today (the store day, from midnight) in the chosen stores, newest first: country of the shipping address (billing for virtual orders) with its flag, the buyer (first name and the initial of the last name, linked to the customer in the admin; “Guest” without an account) with the order number below linking to the order, customer group, product (shop page, pencil to edit it in the admin) with its SKU, quantity and amount (row total with tax minus the discount, in the dashboard currency; hover for the order currency). A configurable or bundle product counts once; canceled orders are left out.
- Money > Today: the subtotal of the whole day under the list (amount, quantity, number of orders), not only of the rows loaded.

### Changed
- Money > Today uses the same per-user list settings as the Now list (visible rows 8, 15 or 20; maximum 8, 20, 50, 100 or All, at most 1,000) with the same behaviour: the list shows that many rows and scrolls, Load more brings the next ones, the footer says “N of M”. Customise names the section “Lists: visible rows / maximum” (Now events and Money › Today); “Maximum events” is now “Maximum rows”.
- The Money card is loaded in its own request; its Today tab is never cached (it changes with every order and is paged).

## [1.9.1] - 2026-11-04

### Fixed
- Review pop-up: it listed every active rating (Quality, Value, Price) although the shop shows only the ratings assigned to the review's store views. It now shows the same ratings as the product page, plus any rating the review already has a vote for.

## [1.9.0] - 2026-11-04

### Added
- Now card: the list of events holds every event of the last 24 hours, not only the last 8. It shows 8, 15 or 20 rows and scrolls beyond them; Load more brings the next ones, up to a maximum of 8, 20, 50, 100 or all of them (at most 1,000). Both are set per admin user in Customise > Now: list of events (8 rows and 50 events by default).
- Now card: chips above the list filter by type (all, orders, failed payments, new customers, abandoned carts, reviews) with the number of each in the last 24 hours, and the list sorts newest or oldest first; the choice is remembered per admin user.
- Now card: a new review opens in the review pop-up (for users who may edit reviews).

### Changed
- Now card: new events still appear at the top while the newest come first and match the chosen type; with the oldest first a “new” button shows how many arrived and reloads the list. The list never holds more than the maximum.

## [1.8.0] - 2026-11-04

### Added
- Now card: the Active carts number opens the carts in a pop-up: on the left the carts with products of the chosen stores (last 30 minutes like the number, or 24 hours, 7 or 30 days), newest first, with a search by name or e-mail and more on demand; on the right the chosen cart with its products, totals, customer account or guest, addresses (phone shown by its last three digits), shipping and payment methods, coupon and how far the checkout went. Own permission, Active carts, under the Live activity card.
- Reviews card: To approve lists the reviews waiting; a click opens a pop-up to change status, store views, nickname, summary, text and star ratings, approve or delete; an icon at the end opens the Magento review page. With SMCstylus Reviews installed the pop-up also edits the shop reply (with “notify the author”) and shows the verified mark, helpful votes and photos, which can be deleted. Scores per store: average stars, 1 to 5 spread, approved and waiting reviews and the last review date per store view, plus the shares with a shop reply, photos and verified buyers when SMCstylus Reviews is installed.
- Money card: Exchange rates tab — the rate per 1 EUR the dashboard uses for each store currency, its day and source (a manual rate is marked), the change in 30 days and a line of those days.
- Product lists (bestsellers, most viewed, no sales): the name opens the product on the shop (the chosen store view, else the default store view of the product's website); a pencil on the right opens it in the admin.
- No sales in 90 days: the last sale of each product and the days since, with a chart of those days.

### Changed
- Target card, By store: the chosen store is drawn like the Monthly tab (ring, target, sales, days left and forecast), with its year below.
- Top categories and No sales in 90 days are tabs of the lists card, after Most viewed, each with a chart under the list.
- The Now card's refresh icon sits in the middle of its button in every theme.
- A long row of tabs scrolls to keep the chosen tab in view.

### Removed
- The Catalog card. Its tabs moved (see above); roles that had it get the Reviews card and the lists card, roles with the Live card get Active carts (data patch). A saved card order, hidden list or tab that named it is cleaned when read.

## [1.7.0] - 2026-11-02

### Added
- Live card: a new order or a payment canceled before it went through links to the order page ("New order #… · RON 1,286").
- Live card: each page in "Pages being read now" opens that page of the shop (address from Google Analytics, last 7 days; a new hourly report maps titles to addresses).
- Live card: hovering "Visitors now" shows the countries of the visitors and how many from each.

## [1.6.1] - 2026-11-02

### Fixed
- Bar and line charts with many days (Cloudflare traffic and cache, reports): the dates under the chart ran into each other; when they do not fit side by side they are now turned 45 degrees, or 90 when the bars are very narrow.

## [1.6.0] - 2026-11-02

### Added
- Order Flow > Paid, Not Shipped: Ignore Orders Older Than (days), default 0 (no limit). Older paid orders, usually shipped without a status change, leave the list and are only counted under it.

### Changed
- Target card, By store tab: the stores it offers are chosen in the configuration (Stores in the By Store Tab: the whole shop and any store views); the card shows one at a time, picked with buttons like the store selector at the top, or a list when there are more than five. The choice is remembered per admin user. The tick boxes in the card are gone.
- The Target card keeps its height: a long tab (Annual) scrolls inside the card.
- To do card, Paid, not shipped: the column shows the payment date and the whole days since ("Paid, not shipped for"), instead of "invoiced N days ago".

## [1.5.0] - 2026-11-02

### Added
- Every card shows where its data comes from: a small Magento, Google Analytics or Cloudflare icon in its bottom corner, with the name on hover.
- Traffic card (Google Analytics): a conversion column (purchases per session) for channels and campaigns, and a Products tab — views, added to cart, bought, view-to-purchase share and revenue per product.
- Cloudflare card, URLs tab: the most requested addresses, the top addresses answered 404 and those answered 5xx (at most the last 30 days, the span Cloudflare keeps).

## [1.4.1] - 2026-11-02

### Fixed
- Orders and average order card: a message in it ("could not be loaded", no data) sat against the card's edge; it now has the card's usual padding.

## [1.4.0] - 2026-11-02

### Added
- Target card, By store tab: every store view with its target, sales and percentage for this month and this year, and a tick box per store view to choose which ones are shown (saved per admin user).
- Targets can be set per store view (the configuration's scope switcher); a store view without its own targets uses those of its website, then the default ones.

### Fixed
- The tab chosen on a tabbed card was not remembered for an admin user who had never saved a tab before.

## [1.3.0] - 2026-11-02

### Added
- Targets by month: a grid in the settings with one row per year and a target for each month; a month without its own target uses the default monthly target.
- Target card: Monthly and Annual tabs; Annual shows every month of the year with its target, its sales, the percentage reached and the forecast of the running month.
- Arrange cards: drag the cards into the order you want; the order is saved per admin user, like the theme, and Customise > Reset the card order brings back the default.
- A chart at the bottom of the lists card: amounts of the last orders, bestsellers and top/new customers, conversion of the most viewed products, results of the search terms.
- Setting "Statuses That Need No Shipping" (Order Flow): orders in these statuses leave "Paid, not shipped", for shops that move orders through statuses instead of Magento shipments.
- Country flags (flag-icons, MIT) next to the countries and cities of the map, Audience, Traffic and Cloudflare cards; Google Analytics countries now carry their ISO code.
- Icons in front of the payment methods; a refresh button on the Now card; a title above the tabs of every tabbed card.
- Critical stock shows the quantity in the sources and the quantity reserved by open orders under each product, and explains a negative number.

### Changed
- Saving the dashboard settings clears the cached card answers, so a new target or status list shows at once instead of after up to 5 minutes.
- Funnels say which share of the step above went on ("60% of “Opened the cart”") instead of "−40% from the previous step".
- "Paid, not shipped" shows how long ago the order was invoiced ("425 days ago").

### Fixed
- Customer groups counted every guest order of a group as one customer; guests are now told apart by their e-mail address.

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
