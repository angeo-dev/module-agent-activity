# Changelog

All notable changes to `angeo/module-agent-activity` are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).
Versioning follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.5.0] - 2026-12-07

Numbers you can trust when cron stops, and less noise from your own tools.
Found on the demo store: cron stopped on 20 November, and the report showed
zeros for 17 days while 38,925 events were logged.

### Added

- **"The report is out of date"** (critical finding, shown first). When the
  daily totals are more than 2 hours old and newer events exist, the report,
  the CLI and the exports say how many events are missing, since when, and
  why: cron does not run, cron last ran at a given time, or cron runs but
  the hourly update failed. The hourly job now records a heartbeat
  (`Aggregator::markCronRun()`), so a manual Refresh no longer hides a
  stopped cron.
- **MCP calls after `initialize` are named.** Clients on MCP 2025-11-25 and
  older send their name only with `initialize`; the calls that follow
  showed as "unknown". The client is now kept for 30 minutes in the cache,
  under an HMAC of the `Mcp-Session-Id` header, or of the client IP and
  User-Agent when the server issues no session id
  (`Model\McpClientMemory`). Nothing of it is stored in the database.
- **Do Not Record These Agents** setting: your own test tools and monitors
  (for example `claude-code`, `angeo-`) are not logged, and orders they
  place are not counted. Prefix match, case-insensitive. New events only.
- **"Bot IP check is off"** note when the check is switched off, instead of
  the "IP lists are missing" warning.

### Changed

- The "IP lists are missing" warning now says whether cron runs: "has not
  run yet" when cron is fine, "Magento cron does not run this module's
  jobs" when it does not.
- "Many crawler calls carry a query string" now gives the exact rules, two
  per parameter (`/*?name=` and `/*&name=`; `/*?*name=` also matched longer
  names), and points to angeo/module-robots-txt-aeo 4.3, which writes them
  for every layered navigation attribute.
- `Model\Insights` takes `Aggregator` and `Config`, and `Observer\RecordRequest`
  takes `McpClientMemory`, as new last constructor arguments (not `@api`).

### Fixed

- `Config::MODULE_VERSION` said 1.1.0.
- Report template: the escaped help texts are marked `@noEscape`, so the
  Magento coding standard no longer reports them.
- CI: `bitexpert/phpstan-magento` ^0.45. With current PHPStan, 0.43 found no
  generated factories and the PHPStan job failed.

## [1.4.0] - 2026-12-01

Works with other UCP and MCP modules, not only Angeo's.

### Added

- **MCP calls on `/ucp/mcp` are counted.** This is the endpoint of
  `qoliber/ucp-mcp` (part of `qoliber/ai-readiness-suite`). Calls get the
  same method, tool and client details as calls to `/mcp`, and show up in
  the MCP funnel, the MCP clients table and the error findings. The path is
  compared in lower case, as the MCP routers do.
- Tests for the `qoliber/ucp` catalog paths (`/ucp/catalog/search`,
  `lookup`, `product`). They were already counted as UCP catalog calls.

### Fixed

- README: the report "Summary" was listed twice.
- CHANGELOG: 1.3.0 had the wrong date.

## [1.3.0] - 2026-11-19

### Added

- **"How to read this"** line under every section of the report: what the
  numbers count, what they leave out, and what a typical problem looks like.
  Texts in `Model/Report/Help` (@api), translatable.
- **Optional AI assistant.** With `angeo/module-ai-assist` installed and on,
  the report gets an "Ask the AI assistant" panel. This module answers its
  `angeo_ai_assist_context` event with the report's aggregates for the
  filters on the page, after checking `Angeo_AgentActivity::report`. Only
  aggregates are sent: no IP addresses, customers or order details. No
  dependency in either direction.
- `FilterResolver::fromValues()`: the same filter rules from plain values.

### Changed

- `Block\Adminhtml\Report` takes `Help` as an optional last constructor
  argument, so subclasses using the 1.2 constructor keep working.

## [1.2.1] - 2026-11-18

### Fixed

- PHPStan failed on `Report::robotsRedirects()`: the query was passed to
  `fetchAll()` as a `Zend_Db_Select`. It is now built as a Magento `Select`
  first. No change in behaviour.

## [1.2.0] - 2026-10-24

Numbers you can trust. Found on the demo store: most "system URL" fetches
were the module's own mistake, and several findings were noise.

### Fixed

- **Crawler paths are the URLs crawlers asked for.** The path was read from
  `getPathInfo()`, which after URL rewrite routing holds the target
  (`/catalog/category/view/id/21`) instead of the requested URL
  (`/women/tops-women.html`). Every routed category and product page looked
  like a system URL and raised the "URLs without a URL rewrite" warning.
  The path now comes from `getOriginalPathInfo()`. The raw URL check counts
  only days after the upgrade.
- **Page type on a full page cache hit.** A hit is answered before routing,
  so product and category pages were logged as `page`. The type now comes
  from the URL rewrite table (one indexed lookup, only for known crawlers).
- **Unknown callers are no longer "Agent platform".** A request that names
  nobody gets the new type *Unknown client*.
- **Stored events are made consistent** (data patch): old `page` rows for
  `/catalog/…/view/` become `category` / `product`, unknown callers move to
  *Unknown client*, and the daily totals are rebuilt.
- **Finding order.** Findings were sorted by their number, so "1080 ms" put
  slow pages first. They are now sorted by the calls they affect.
- **No findings from one event.** Error and MCP funnel findings need at
  least 3 events. Errors from test and audit tools (`angeo-agentic-scan`,
  MCP Inspector) never count.
- The agent table said "No vendor IP list" for Googlebot and others whose
  list was simply not downloaded yet. It now says "Not checked: IP list
  missing".
- The event grid exported the store view with the padding of the nested
  core store list. The column now uses flat "Website / Store / View" names.

### Added

- **Query parameter names** for crawler pages (`climate,price`; never the
  values). New report table, CSV/JSON section and grid column; the
  query-string finding names the busiest parameters and becomes a warning
  above 30% of crawler calls.
- **robots.txt redirect** finding: robots.txt answered with 3xx.
- **IP list status.** The refresh job records its last run. The "IP lists
  missing" finding says whether the download never ran (cron) or failed
  (with the error). **Refresh now** downloads the lists once when none is
  stored.
- **ZIP export**: every section as its own plain CSV, plus `report.csv`
  with the period facts. The whole-report CSV now starts with a *Report*
  block (`from`, `to`, `store`, `data_from`, `generated_at`), so days before
  tracking started are not mistaken for zero traffic.
- Exa (`crawler.exa.ai`, Web Bot Auth) is named as AI search.

### Changed

- Requires `magento/module-url-rewrite`.
- The crawl waste finding explains that a bot with its own robots.txt group
  ignores `User-agent: *`, and points to Crawl Hygiene in
  `angeo/module-robots-txt-aeo` 4.1.

## [1.1.0] - 2026-10-19

More data per call and a report that explains itself.

### Added

- **Findings** in the report, the CLI and the exports: plain-language checks
  with a level and a stable code — fake bots, IP check behind a proxy,
  missing IP lists, MCP clients that never call a tool, MCP carts and
  checkouts that do not finish, JSON-RPC errors, AI crawlers that read only
  robots.txt, no llms.txt reads, crawl waste on account/cart/checkout/search
  pages, URLs without a rewrite, query-string URLs, slow pages, error pages,
  no user-triggered fetches, young data.
- **MCP client names** from `clientInfo` (`initialize`) and from
  `params._meta["io.modelcontextprotocol/clientInfo"]` (stateless MCP
  2026-07-28); client version and protocol version are stored too. Calls
  that were "unknown" now show the client (`claude-ai`, `cursor` …) with its
  company. `Mcp-Method` / `Mcp-Name` headers fill in when the body has no
  method. Agent-built MCP orders are named the same way.
- **JSON-RPC errors**: MCP responses with an `error` or a tool result with
  `isError: true` count as errors, although the HTTP status is 200.
- **MCP funnel** chart and tables: MCP clients (discovery, lists, tool
  calls, errors, speed), tool calls by tool (MCP and WebMCP), client and
  protocol versions.
- **What agents read**: crawler fetches by page type (product, category,
  cms, home, search, account, cart, checkout, not found …, from the Magento
  route rather than the URL) and agent type, with average time, page cache
  hit rate, query strings and errors.
- **Page cache hit or miss** for crawler pages (built-in full page cache).
- **Query string flag** for crawler pages (yes/no; the query is not stored).
- **IP check for Googlebot, GoogleOther, NotebookLM and Bingbot**
  (Google's new `developers.google.com/static/crawling/ipranges/` lists,
  `bing.com/toolbox/bingbot.json`).
- **Behind proxy** IP state: a bot with a vendor list seen from a private
  address is no longer silently "not checked".
- Export: each section as its own CSV table (`?section=agents`), and the
  whole report with findings and their facts as JSON (`?format=json`).
- Report shows when tracking started; login URLs in "Most fetched pages"
  show the page they came from (decoded `referer`); system URLs are tagged
  "no rewrite"; search engine and other columns added.
- CLI `angeo:agents:report`: findings, MCP clients, tool calls, page types,
  JSON with findings, `--fail-on=critical|warning`.
- Event log grid: MCP client, client version, protocol, JSON-RPC error,
  page cache and query string columns; IP check filter has "Behind proxy".

### Changed

- Web Bot Auth signers that are not known AI agents (ad verification,
  monitoring, e.g. `crawler-key.proximic.com`) get the new type *Other
  signed bot* instead of *Browsing agent*; their operator is the domain.
- Error counts include JSON-RPC errors.

### Fixed

- Event log grid: **CSV and Excel XML export failed** with "Invalid Form
  Key". The grid had no selections column, so the export button sent an
  empty POST body and the admin ajax setup lost the form key. The grid now
  has a selections column; export uses the shown filters, or only the
  ticked rows.
- Event log grid: removed the keyword search box. The log has no full-text
  index, so a search failed with a server error.
- "Back to Report" button in the event log uses a full route, so it also
  works after the grid reloads.

### Upgrade

`bin/magento setup:upgrade`, then `bin/magento angeo:agents:refresh-ranges`
to download the new Google and Bing lists. Events from before the upgrade
have no client, cache or query data; the report treats them as unknown.

## [1.0.0] - 2026-10-16

First release.

### Added

- **Event log** `angeo_agent_event`: channel, agent, company, agent type,
  operation, HTTP status, duration, IP check result, signature flag, page
  path (crawlers) and order number and total. No IP, user agent string,
  body or customer data.
- **Request observer** (`controller_front_send_response_before`, frontend)
  for UCP, MCP and WebMCP calls and for storefront pages fetched by AI
  crawlers and agents.
- **Agent catalogue** of about 35 crawlers and agents with company and type
  (training, AI search, user-triggered fetch, browsing agent), checked
  against vendor documentation in October 2026. Includes Google-Agent,
  Claude-SearchBot, Perplexity-User, GrokAgent and Amzn-SearchBot.
  Robots.txt-only tokens (Google-Extended, Applebot-Extended) are not
  treated as agents, because they never send requests.
- **Web Bot Auth**: requests with `Signature-Agent` and
  `tag="web-bot-auth"` are marked as signed; agents that browse with a normal
  browser user agent (ChatGPT agent, Google-Agent) are named by the signer.
- **IP check** against the published ranges of OpenAI, Anthropic,
  Perplexity and Google-Agent; lists downloaded daily by cron; the address
  is not stored.
- **Order attribution** for UCP checkout sessions
  (`angeo/module-ucp-checkout`), MCP carts (`angeo/module-mcp-checkout`) and
  WebMCP add to cart (`angeo/module-webmcp`).
- **Daily totals** (`angeo_agent_event_daily`, `angeo_agent_path_daily`),
  rebuilt every hour by cron, by *Refresh now* in the report, or by
  `bin/magento angeo:agents:aggregate`. Separate retention for events
  (default 90 days) and daily totals (default 730 days).
- **Admin report** (Reports → Marketing → AI Agent Activity): period presets
  and custom range, store view filter, summary tiles with change versus the
  previous period, charts (calls per day by channel, calls by agent type,
  top agents, responses by status, UCP checkout funnel) using the Chart.js
  that ships with Magento, tables for agents, orders, operations and most
  fetched pages, and CSV export.
- **Event log grid** (Reports → Marketing → AI Agent Events) with filters,
  column controls and CSV/XML export.
- CLI: `angeo:agents:report` (`--days`, `--from`, `--to`, `--store`,
  `--format=json`), `angeo:agents:aggregate`, `angeo:agents:refresh-ranges`.
- ACL resources for report, refresh, event log and settings.
