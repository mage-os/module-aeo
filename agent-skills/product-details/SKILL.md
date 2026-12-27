---
name: product-details
description: "Get the full details of one {{store_name}} product, by SKU or by its page URL: description, images, price, stock and the options to choose, such as size or colour. Use before recommending a product or adding it to a cart."
---

# Product details at {{store_name}}

Send every request as `POST {{graphql_url}}` with the headers `Content-Type: application/json` and
`Store: {{store_code}}`, and a JSON body `{"query": "...", "variables": {...}}`. No login is needed.

## By SKU

```graphql
query ($sku: String!) {
  products(filter: { sku: { eq: $sku } }) {
    items {
      __typename
      name
      sku
      url_key
      url_suffix
      stock_status
      description { html }
      media_gallery { url label }
      price_range {
        minimum_price { regular_price { value currency } final_price { value currency } }
      }
      ... on ConfigurableProduct {
        configurable_options { attribute_code label values { uid label } }
        variants { attributes { code label uid } product { sku stock_status } }
      }
    }
  }
}
```

## By page URL

Pass the path after `{{base_url}}`, for example `blue-shirt.html`:

```graphql
query ($url: String!) {
  route(url: $url) {
    __typename
    ... on ProductInterface { sku name }
  }
}
```

Then look the product up by its SKU as above.

## Options

A `ConfigurableProduct` is bought as one of its `variants`. Pick the variant the shopper wants, check its
`stock_status`, and keep the `uid` of each of its `attributes`: they are the `selected_options` when the
product is added to a cart (see the `guest-checkout` skill).

A `BundleProduct`, or a product the cart refuses because a required option is missing, cannot be bought
with these skills. Send the shopper to its page instead: {{base_url}} followed by its `url_key` and
`url_suffix`.
