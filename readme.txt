=== Stockvane – Stock Forecast & Sales Insights for WooCommerce ===
Contributors: nadimwpdev
Tags: woocommerce, inventory, stock forecast, sales report, ai
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Know what will run out, what sells and what needs attention. Stock forecasts, sales insights, email reports and optional read-only AI assistant access for WooCommerce.

== Description ==

**Stockvane** gives WooCommerce store owners the answers the normal reports do not: *When will this product run out? How many should I reorder? What has not sold in months? Which orders did I forget?*

Everything works with clicks. No code, no server setup, no cron jobs, no API keys to buy.

= What you get =

**📦 Stock run-out forecast**
See how many days of stock each product has left, based on how fast it really sells. Get the estimated stock-out date and a suggested reorder quantity. Out-of-stock and soon-to-run-out products are colour coded.

**🏆 Best sellers**
Top products by quantity and by revenue for any period: today, yesterday, last 7 or 30 days, this month, last month or custom dates. Variations are listed separately, so you can see which size or colour sells.

**🐢 Slow movers**
In-stock products that have not sold in 30, 60, 90 or 180 days. Great for planning discounts, bundles and clearance sales.

**⚠️ Orders that need attention**
One list of the orders that are easy to forget: payments pending too long, recent failed payments, orders on hold, and paid orders that are still not shipped after a few days.

**📈 Sales overview with comparison**
Net sales, orders, average order value, items sold, refunds and customers, each compared with the previous period of the same length.

**📧 Email reports (on/off switch)**
* Weekly store summary every Monday morning.
* Daily stock alert, only on days when something is about to run out.
* "Send test email" buttons so you can see them right away.
* Runs in the background with WooCommerce's own scheduler. No server cron needed.
* Quiet site? A step-by-step guide with pictures shows where to paste a ready-made cron command in cPanel (or Hostinger, Plesk, DirectAdmin), with Copy buttons. The plugin then checks it for you and shows "Server cron is working".

**🖥️ Dashboard widget**
Your last 7 days of sales and the products running out, right on the WordPress dashboard.

**⬇️ CSV export**
Download every report as a CSV file for Excel or Google Sheets.

**🤖 Optional AI assistant access (read-only)**
Ask Claude or any MCP-compatible assistant questions like *"Which products will run out in the next two weeks?"* or *"How were sales this week compared with last week?"*.

The plugin registers its five insights as read-only abilities with the WordPress Abilities API. It does not install other plugins, create users or create passwords. The Connect AI page explains the standard WordPress steps you take yourself:

1. Check that WordPress is 6.9 or newer.
2. Install and activate the MCP Adapter plugin from the Plugins screen.
3. Add a separate user with the "Stockvane Insights Viewer" role. The plugin adds this role; it can only view WooCommerce reports.
4. Create an application password for that user on its profile page (a standard WordPress feature).
5. Copy a settings template for Claude Desktop or Claude Code and fill in the username and application password.

An AI app has the same permissions as the user whose application password it uses, so never give it an administrator's password. It also includes ready-made questions you can copy.

**🔒 Safe by design**
* Every insight is **read-only**. The insights never change products, orders, customers or settings.
* Only users who can view WooCommerce reports can use them.
* The plugin never creates users, application passwords or keys, never installs plugins and offers no remote administration.
* Choose exactly which insights AI assistants may see.
* Orders show the customer's first name only, never email, phone or address.
* **AI activity log:** see every request: when, which insight, which user and from where.

= Built on WordPress standards =

The AI part uses the official WordPress **Abilities API** (WordPress 6.9+) and the official **MCP Adapter**. Sales data comes from WooCommerce Analytics tables, so reports stay fast on large stores. Compatible with High-Performance Order Storage (HPOS).

= Requirements =

* WordPress 6.9 or newer
* WooCommerce 8.0 or newer, with WooCommerce Analytics enabled (it is on by default)
* For AI assistants (optional): the MCP Adapter plugin, which you install yourself, and HTTPS for application passwords

== Installation ==

1. Go to **Plugins > Add New**, search for "Stockvane" and click **Install Now**, then **Activate**.
2. Open **WooCommerce > Store Insights**. Your reports are ready.
3. Optional: open the **Settings** tab and switch on the email reports.
4. Optional: open the **Connect AI** tab and follow the steps to give an AI assistant read-only access.

== Frequently Asked Questions ==

= Do I need to pay for an AI service? =

No. The reports, emails and CSV exports work without any AI. To ask questions in plain language, use the AI assistant you already have (for example Claude or ChatGPT). This plugin does not send your data to any AI service itself.

= Does this plugin change my products or orders? =

No. The reports, emails, CSV exports and AI insights only read store data. The plugin itself writes only its own settings, its activity log and its scheduled email events. On activation it adds one user role, "Stockvane Insights Viewer", which you can use for AI connections; it removes that role when you delete the plugin.

= Does the plugin install plugins or create users or passwords? =

No. The Connect AI page only links to the normal WordPress screens (Plugins, Add New User, user profile) where you do these steps yourself if you want to connect an AI assistant.

= Do I need to set up a cron job? =

No. Emails are scheduled with WooCommerce's built-in background scheduler, which runs on normal site traffic. If your site gets very few visitors, the Settings tab has a 3-minute guide: open cPanel with one click, copy the ready-made command for your site, paste it, done. The plugin detects the new cron job and shows a green "working" message. There is also a ready-to-send message for your hosting support if you prefer they do it.

= The reports say Analytics data is not available. =

The sales reports use WooCommerce Analytics data. Make sure Analytics is enabled under WooCommerce > Settings > Advanced > Features, and that its historical data import has finished under WooCommerce > Analytics > Settings.

= How is the stock forecast calculated? =

Average units sold per day over the last 30 days (you can change this to 14, 60 or 90 days), divided into the current stock. Only products with "Manage stock" turned on are included. The suggested reorder quantity covers the same number of days as the sales window.

= Which data does an AI assistant see? =

Only the insights you leave switched on in Settings, and only when it connects as a WordPress user who is allowed to view WooCommerce reports. Keep in mind that an application password gives the AI app all the permissions of its user in the WordPress REST API, which is why you should use a separate user with the read-only "Stockvane Insights Viewer" role. You can revoke the application password at any time on that user's profile.

= Does this plugin connect to external services? =

No. The plugin itself makes no outgoing requests. If you connect a desktop AI app, the settings shown on the Connect AI page tell that app to use the open-source `@automattic/mcp-wordpress-remote` connector on your own computer; that runs outside your website.

== Changelog ==

= 1.0.0 =
* First release: stock forecast, best sellers, slow movers, orders needing attention, sales overview, email reports, dashboard widget, CSV export, AI activity log and read-only AI assistant abilities.

== Upgrade Notice ==

= 1.0.0 =
First release.
