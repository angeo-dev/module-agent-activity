# Angeo AI Agent Activity for Magento 2

[![CI](https://github.com/angeo-dev/module-agent-activity/actions/workflows/ci.yml/badge.svg)](https://github.com/angeo-dev/module-agent-activity/actions/workflows/ci.yml)
[![Packagist Version](https://img.shields.io/packagist/v/angeo/module-agent-activity)](https://packagist.org/packages/angeo/module-agent-activity)
[![PHP](https://img.shields.io/badge/PHP-8.1%20%E2%80%93%208.5-777bb4)](composer.json)
[![Magento](https://img.shields.io/badge/Magento-2.4.6%20%E2%80%93%202.4.9-f26322)](composer.json)
[![License: MIT](https://img.shields.io/badge/license-MIT-green)](LICENSE)

**See what AI agents do in your store — and what they bring.**

Which agents come, what they fetch, which calls fail, which "bots" are fake,
and how many agent-built carts turn into orders. One report with charts, one
event log, no IP addresses stored.

## What it counts

| Channel | What is counted |
|---|---|
| **UCP** | `/.well-known/ucp`, UCP catalog, checkout and order calls, `continue_url` opens |
| **MCP** | Calls to the store MCP endpoint `/mcp` (or `/ucp/mcp`, used by `qoliber/ucp-mcp`), by JSON-RPC method and tool |
| **WebMCP** | Tool calls from an agent in the shopper's browser ([`angeo/module-webmcp`](https://github.com/angeo-dev/module-webmcp) 1.0.1+ tags them by tool) |
| **Web pages** | Storefront pages fetched by known AI crawlers and agents |
| **Orders** | Orders whose cart an agent built: UCP checkout, MCP cart or WebMCP add to cart — with revenue |

Every agent has a **type**, so you can tell why it came:

| Type | Examples |
|---|---|
| Agent platform | A UCP platform (named by its profile host), an MCP client, a browser agent using WebMCP |
| Browsing agent | Google-Agent, ChatGPT agent (Web Bot Auth), GrokAgent |
| User-triggered fetch | ChatGPT-User, Claude-User, Perplexity-User, MistralAI-User, DuckAssistBot |
| AI search | OAI-SearchBot, Claude-SearchBot, PerplexityBot, Applebot, Amzn-SearchBot |
| Training crawler | GPTBot, ClaudeBot, Meta-ExternalAgent, Amazonbot, CCBot, Bytespider |
| Search engine | Googlebot, Bingbot — off by default |
| Other signed bot | A bot with a Web Bot Auth signature that is not a known AI agent |
| Unknown client | Nothing in the request said who sent it (no UCP-Agent, user agent or `clientInfo`) |

## Is that bot real?

Anyone can send `User-Agent: GPTBot`. When the setting is on, the module
checks requests from OpenAI, Anthropic, Perplexity, Google (Googlebot,
GoogleOther, Google-Agent, NotebookLM) and Bingbot against the IP ranges
these vendors publish and marks them **verified** or **spoofed**. When
Magento sees a private address (a proxy or load balancer without trusted
forwarding headers), the call is marked **behind proxy** instead, and the
report tells you to fix the forwarding. The lists are downloaded once a day by cron; the client IP is
used for the check and never stored. If cron does not run, the report says
so, and **Refresh now** downloads the lists once.

Requests signed with **Web Bot Auth** (`Signature-Agent` +
`tag="web-bot-auth"`) are marked as *signed*, and agents that browse with an
ordinary Chrome user agent (ChatGPT agent, Google-Agent) are named by their
signer. The signature itself is not verified here; do that at your CDN.

## The report

*Reports → Marketing → AI Agent Activity*

- Period: last 7 / 30 / 90 days or a custom range; one store view or all
- **Findings**: plain-language checks with a level (critical, warning,
  note, good), for example
  - fake bots (user agent outside the vendor IP ranges)
  - IP check blocked by a proxy, or IP lists not downloaded
  - MCP clients that discover the server but never call a tool, carts that
    never reach checkout, checkouts that never become orders
  - JSON-RPC errors that a web server log shows as HTTP 200
  - AI crawlers that read robots.txt but no pages
  - nobody reads llms.txt
  - crawlers wasting visits on account, cart, checkout and search pages
  - URLs without a URL rewrite (`/catalog/category/view/id/21`)
  - many URLs with filters or tracking parameters, with the parameter names
  - robots.txt answered with a redirect
  - slow pages for crawlers, with the page cache hit rate
  - error pages served to agents
- Summary: agent calls, distinct agents, agent-built orders and revenue,
  error rate, MCP tool calls, page cache hit rate for crawlers, spoofed bot
  calls — with the change versus the previous period
- Charts: calls per day by channel, calls by agent type, top 10 agents,
  responses by status, **MCP funnel** (discovery → lists → tool calls →
  cart tools → checkout tools → orders), UCP checkout funnel
- Tables: agents (company, type, errors, IP check, average time, last seen),
  **MCP clients** (named from `clientInfo`, also in stateless MCP
  2026-07-28) with client and protocol versions, **tool calls** by tool,
  **what agents read** (page type × agent type, with speed, cache hits,
  query strings and errors), agent-built orders, operations, most fetched
  pages (login URLs show the page they came from)
- Findings are sorted by level, then by the number of calls they affect.
  One-off events (a single error, a single tool call) are not reported as
  a pattern. Calls from test and audit tools (`angeo-agentic-scan`, MCP
  Inspector) are logged but never raise an error finding.
- **Export**: the whole report as CSV (starting with a *Report* block:
  period, store and the first day with data), each section as its own CSV
  table, every section as plain CSV files in one ZIP, or everything with
  the findings as JSON. **Refresh now** rebuilds the totals

Charts use the Chart.js that ships with Magento (3.9 in 2.4.6, 4.x in
2.4.7+): no CDN, no inline JavaScript. Every chart has a table with the same
numbers.

*Reports → Marketing → AI Agent Events* is the event log: a standard admin
grid with filters, column controls and CSV/XML export.

**CLI**

```bash
bin/magento angeo:agents:report --days=30            # or --from=2026-10-01 --to=2026-10-15
bin/magento angeo:agents:report --store=1 --format=json
bin/magento angeo:agents:report --fail-on=warning    # exit 1 on a warning: for CI or monitoring
bin/magento angeo:agents:aggregate --days=2          # rebuild the totals now
bin/magento angeo:agents:refresh-ranges              # download the bot IP lists now
```

### Reading the report and the AI assistant (1.3.0)

Every section has a one-line "how to read this" under its heading: what the
numbers count, what they leave out, and what a problem usually looks like.

Install [`angeo/module-ai-assist`](https://github.com/angeo-dev/module-ai-assist)
to add an "Ask the AI assistant" panel under the report. It explains the
numbers for the filters on the page and suggests fixes, with your own
Claude, OpenAI or Gemini key. It gets aggregates only: no IP addresses,
customers or orders. Off by default.

## Install

```bash
composer require angeo/module-agent-activity
bin/magento module:enable Angeo_AgentActivity
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode
bin/magento setup:static-content:deploy   # production mode
bin/magento cache:flush
```

Logging starts at once. Make sure Magento cron runs: it builds the totals
every hour and downloads the IP lists once a day. To see numbers right
after install, press **Refresh now** in the report.

## Settings

*Stores → Configuration → Angeo → AI Agent Activity*

| Setting | Default | |
|---|---|---|
| Log Agent Activity | Yes | Master switch |
| Log AI Crawler and Agent Page Visits | Yes | Storefront pages fetched by AI crawlers and agents |
| Also Log Googlebot and Bingbot | No | Classic search engines would dominate the numbers |
| Check Bots Against Published IP Ranges | Yes | Verified / spoofed marks |
| Do Not Record These Agents | (empty) | Your own test tools and monitors, e.g. `claude-code, angeo-`. A name also covers longer names that start with it |
| Keep Single Events (days) | 90 | The event log |
| Keep Daily Totals (days) | 730 | What the report reads |

## Privacy

No IP address, no full user agent, no request body, no query string
values (only parameter names), no customer data. An agent is a short name (`chatgpt-user`) or the host of its
UCP platform profile. See [SECURITY.md](SECURITY.md) for exactly what is
stored.

Older MCP clients (protocol up to 2025-11-25) send their name only with
`initialize`. To name the calls that follow, the module keeps the client
name in the application cache for 30 minutes. The cache key is an HMAC
(with the deployment key) of the `Mcp-Session-Id` header or, when the
server sends no session id, of the client IP and User-Agent. The cache
holds neither in readable form, and none of it reaches the database.

## How it works

```
storefront request ──▶ controller_front_send_response_before
                         ├─ AgentDetector: UCP-Agent → Signature-Agent → user agent
                         ├─ RequestClassifier: ucp / mcp / webmcp / web page, or ignore
                         ├─ IpVerifier: vendor IP list (local copy) → verified / spoofed
                         └─ one INSERT into angeo_agent_event
order placed ──▶ checkout_submit_all_after → UCP session / MCP cart / WebMCP cart?
cron hourly  ──▶ Aggregator → angeo_agent_event_daily, angeo_agent_path_daily
admin report ──▶ reads the daily totals
```

Ordinary shoppers cost a few header reads. Each agent request costs one
INSERT. The report never scans the event log.

## When the report looks empty or old

The report reads daily totals that cron rebuilds every hour. If Magento
cron stops, new events are still logged, but the report stops at the last
run. Since 1.5.0 the report then shows **The report is out of date** at the
top, with the number of missing events and when cron last ran. Press
**Refresh now** or run `bin/magento angeo:agents:aggregate`, then fix cron.

## Good to know

- The path is the URL the crawler asked for (`/women/tops-women.html`), also
  when Magento routes it to `/catalog/category/view/id/21`. Page cache hits
  get their page type from the URL rewrite table.
- Only requests that reach Magento are counted. Pages served from Varnish,
  LiteSpeed cache or a CDN are not, so web page numbers are a lower bound.
  UCP, MCP and WebMCP endpoints are not cached and are always counted.
- Behind a load balancer or CDN, set up Magento's trusted proxy headers so
  the IP check sees the client address. If Magento only sees a private
  address, the check gives no verdict.
- Days and the report range are UTC.
- Works without the other Angeo modules. With
  [`module-ucp-checkout`](https://github.com/angeo-dev/module-ucp-checkout),
  [`module-mcp-checkout`](https://github.com/angeo-dev/module-mcp-checkout)
  and [`module-webmcp`](https://github.com/angeo-dev/module-webmcp) it also
  attributes orders and shows the UCP funnel.
- Works with other UCP and MCP modules too. With
  [`qoliber/ai-readiness-suite`](https://github.com/qoliber/ai-readiness-suite)
  it counts `/.well-known/ucp`, the UCP catalog calls (`/ucp/catalog/*`) and
  MCP calls on `/ucp/mcp`.

## Requirements

Magento Open Source, Mage-OS or Adobe Commerce 2.4.6 – 2.4.9, PHP 8.1 – 8.5.
Luma and Hyvä storefronts (the module has no storefront code).

On Mage-OS 4.0 it also counts the AI features that ship with it: `/llms.txt`,
`/llms-full.txt` and `/llms.jsonl` from `mage-os/module-aeo`, and the UCP
profile at `/.well-known/ucp`.

## License

MIT. Made by [angeo.dev](https://angeo.dev).
