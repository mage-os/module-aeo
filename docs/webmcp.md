# Browser Agent Tools (WebMCP)

[WebMCP](https://webmachinelearning.github.io/webmcp/) lets a web page offer tools to an AI agent
working in the visitor's browser. The agent calls a tool and gets structured data back, instead of
reading and clicking through the page. With this setting on, every storefront page registers three
read-only tools for the store view.

---

## The tools

| Tool | Input | Returns |
| --- | --- | --- |
| `search_products` | `query` (required), `limit` (1–20, default 5) | `total_count`, and for each product: `name`, `sku`, `type`, `url`, `in_stock`, `price` (`from`, `to`). `omitted_count` when some matches can't be returned |
| `get_product` | `sku` (required) | The above, plus the regular price, the short description and description as plain text (up to 4,000 characters), up to 5 images, for a configurable product its `options` and up to 100 `variants` (SKU, stock, option values), and for a grouped product up to 100 `items` (name, SKU, stock, price) |
| `get_store_info` | none | `name`, `url`, `locale`, `currency`, `description`, and `links`: `search_url_template`, `contact`, `llms_txt` |

- **Read-only.** Every tool is marked `readOnlyHint`. None changes the cart, the account or
  anything else.
- **What a guest sees.** The product tools ask the store's GraphQL API, from the browser, as an
  anonymous visitor would: products enabled and visible in the store view, at the prices a guest
  gets. They send no cookies, so a logged-in shopper's agent gets the guest prices too, not those of
  their customer group. The queries are sent as `GET`, so Varnish or Fastly can answer them like any
  other GraphQL query.
- **Grouped products** have a price per item. `price` runs from the cheapest item to the most
  expensive one, in both product tools. Magento's own `price_range` gives the cheapest item's price
  as the maximum too, so the tools read the items' prices instead. An item the store view doesn't
  offer, e.g. a disabled one, is left out.
- **Errors are results.** A tool that can't answer returns `{ "error": "…" }`, e.g. for an unknown
  SKU. WebMCP hides the reason of a failed call from the agent, so a thrown error would only reach it
  as "Tool execution failed".
- `get_store_info` takes the name and description from MageOS_Seo's Organization record, else the
  store view's name. `contact` is offered while the contact form is enabled, and `llms_txt` while
  `/llms.txt` is on.
- The product tools need `Magento_CatalogGraphQl`, `Magento_CatalogInventoryGraphQl` and
  `Magento_CatalogUrlRewriteGraphQl`. While one of them is disabled, only `get_store_info` is
  registered.
- The queries only ask for `options` and `variants` while `Magento_ConfigurableProductGraphQl` is
  enabled, and for `items` while `Magento_GroupedProductGraphQl` is.
- **Product types without GraphQL support**, such as the gift cards of some extensions, can't be
  returned by Magento's API. `search_products` leaves them out, returns the other matches and gives
  the number left out as `omitted_count`. `get_product` answers with an error. To have them returned,
  the product type needs its own GraphQL module.

---

## Switching it on

**Stores → Configuration → MageOS SEO → AI Information & Crawlers → Browser Agent Tools (WebMCP)**,
per store view:

| Setting | Path | Default |
| --- | --- | --- |
| Register WebMCP Tools | `mageos_aeo/webmcp/enabled` | No |
| Origin Trial Tokens | `mageos_aeo/webmcp/origin_trial_tokens` | *(empty)* |

```bash
bin/magento config:set --scope=stores --scope-code=default mageos_aeo/webmcp/enabled 1
bin/magento cache:flush
```

### Browser support and Origin Trial tokens

The tools are only registered in browsers that implement WebMCP; everywhere else the script does
nothing. Chrome and Edge offer WebMCP only to sites taking part in their
[Origin Trial](https://developer.chrome.com/docs/web-platform/origin-trials). Register the store's
origin for the WebMCP trial and paste the token into **Origin Trial Tokens**, one per line for
several origins or browsers. Each is added to the head as `<meta http-equiv="origin-trial">`. A line
that isn't a token (base64) is left out. A browser that ships WebMCP without a trial needs no token.

---

## How it works

- The layout handle `default` adds the block `mageos_aeo.webmcp` to `head.additional`, with
  `ifconfig="mageos_aeo/webmcp/enabled"`.
- It renders the tokens and one `<script defer>` tag for `MageOS_Aeo::js/webmcp.js`, a static file
  with no dependencies. The script reads its settings (store code, URLs, store details) from its own
  `data-config` attribute, so the page needs no inline script. It works on Luma and Hyvä alike, and
  under Magento's Content Security Policy as it ships: the script comes from the store's static
  files and only calls the store's own `/graphql`.
- The settings are the store view's, never the visitor's, so pages stay in the full page cache.
- The script registers the tools with `document.modelContext.registerTool()` (or
  `navigator.modelContext` in earlier implementations). A registration the browser refuses, e.g.
  under a `Permissions-Policy` that doesn't allow it, is skipped.

On a store behind HTTP Basic authentication, such as a staging site, the browser leaves out that
login too. The product tools then answer with an HTTP 401 error, unless the web server lets
`/graphql` through.

To check a store, [isitagentready.com](https://isitagentready.com)'s WebMCP check loads its home page
in a browser and lists the tools it finds.
