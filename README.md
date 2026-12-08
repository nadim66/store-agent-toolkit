# Stockvane – Stock Forecast & Sales Insights for WooCommerce

[![CI](https://github.com/nadim66/stockvane/actions/workflows/ci.yml/badge.svg)](https://github.com/nadim66/stockvane/actions/workflows/ci.yml)

A store insights dashboard for WooCommerce that answers the questions the built-in reports don't, plus read-only abilities that AI assistants (Claude or any MCP client) can use to ask them for you.

## Features

| Feature | What it does |
|---|---|
| **Stock run-out forecast** | Days of stock left per product from real sales speed, estimated stock-out date, suggested reorder quantity |
| **Best sellers** | By quantity and by revenue, any period, variations listed separately |
| **Slow movers** | In-stock products with no sales in 30 / 60 / 90 / 180 days |
| **Orders needing attention** | Pending too long, failed, on hold, paid but not shipped |
| **Sales overview** | Net sales, orders, AOV, items, refunds, customers vs. the previous period |
| **Email reports** | Weekly summary + daily stock alert, toggled with a switch, sent via Action Scheduler (no server cron) |
| **Dashboard widget** | Last 7 days and stock alerts on the WP dashboard |
| **CSV export** | Every report, formula-injection safe |
| **AI activity log** | Every ability call: time, insight, user, source |
| **AI connect guide** | Step-by-step guide (read-only role, core application passwords, MCP Adapter) and config templates for Claude Desktop / Claude Code. The plugin never installs plugins or creates users or passwords |

All insights are **read-only**, permission-checked (`view_woocommerce_reports`) and individually switchable.

## How it works

- Insights are registered as [WordPress Abilities](https://developer.wordpress.org/apis/abilities-api/) (WordPress 6.9+) in the `store-insights` category, with `readonly` annotations and `meta.public` / `meta.mcp.public` so the official [MCP Adapter](https://github.com/WordPress/mcp-adapter) exposes them.
- Sales data is read from the WooCommerce Analytics lookup tables (`wc_order_stats`, `wc_order_product_lookup`), so queries stay fast on large stores.
- HPOS compatible. No external requests. No custom tables.

### Abilities

| Ability | Purpose |
|---|---|
| `stockvane/sales-summary` | Period summary with previous-period comparison |
| `stockvane/stock-forecast` | Products running out soon, with reorder suggestion |
| `stockvane/top-products` | Best sellers by quantity or revenue |
| `stockvane/slow-movers` | In-stock products with no recent sales |
| `stockvane/orders-needing-attention` | Grouped orders that need action |

## Development

```bash
composer install      # coding standards tools
composer run lint     # WordPress Coding Standards
php tests/run.php     # unit tests (no WordPress needed)
```

CI runs PHP 7.4–8.4 syntax checks, unit tests, WPCS and the official WordPress.org Plugin Check on every push.

### Releasing

1. Bump the version in `stockvane.php` (header and `STOCKVANE_VERSION`) and `Stable tag` in `readme.txt`, add a changelog entry.
2. Push a tag such as `1.0.1`.
3. The Release workflow builds the zip, creates a GitHub release and, when the `SVN_USERNAME` / `SVN_PASSWORD` secrets are set, deploys to WordPress.org.

## License

GPL-2.0-or-later.

Built by [Nadim Hossen](https://nadim66.github.io/portfolio/), WordPress & WooCommerce developer, available for contract work.
