---
name: catalog-search
description: "Search the {{store_name}} catalog by keyword, category or price, and get names, SKUs, prices, stock and product page URLs. Use when a shopper asks what this store sells or looks for a product here."
---

# Search the {{store_name}} catalog

Send every request as `POST {{graphql_url}}` with the headers `Content-Type: application/json` and
`Store: {{store_code}}`, and a JSON body `{"query": "...", "variables": {...}}`. No login is needed.

## Search

```graphql
query ($search: String!, $page: Int = 1) {
  products(search: $search, pageSize: 20, currentPage: $page) {
    total_count
    page_info { current_page total_pages }
    items {
      name
      sku
      url_key
      url_suffix
      stock_status
      price_range { minimum_price { final_price { value currency } } }
    }
  }
}
```

- The product page is `{{base_url}}` + `url_key` + `url_suffix`.
- Narrow the result with `filter`, for example `filter: { price: { from: "10", to: "50" } }`, or
  `filter: { category_uid: { eq: "<uid>" } }` for one category.
- Sort with `sort: { price: ASC }` or `sort: { name: ASC }`; without `sort`, the most relevant come first.

## Categories

Find a category's `uid` by its name:

```graphql
query ($name: String!) {
  categories(filters: { name: { match: $name } }) {
    items { uid name url_path children { uid name } }
  }
}
```

For the full details of one product, and the options to choose before buying, use the `product-details` skill.
