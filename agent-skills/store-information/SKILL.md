---
name: store-information
description: "Find out about {{store_name}} itself: language, currency, contact, and pages such as shipping, returns and privacy. Use when a shopper asks about the store rather than a product."
---

# About {{store_name}}

The website is {{base_url}}.
<!-- graphql -->

## Store settings

Send the request as `POST {{graphql_url}}` with the headers `Content-Type: application/json` and
`Store: {{store_code}}`. No login is needed.

```graphql
query {
  storeConfig {
    store_name
    locale
    timezone
    base_currency_code
    default_display_currency_code
  }
}
```
<!-- /graphql -->

## Pages

{{store_pages}}
<!-- graphql -->
- A content page, by the path after {{base_url}} (for example `privacy-policy`), with the same request:
  `query { cmsPage(identifier: "<path>") { title content } }`
<!-- /graphql -->
