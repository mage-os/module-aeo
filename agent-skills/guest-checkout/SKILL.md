---
name: guest-checkout
description: "Put products in a guest cart at {{store_name}}, set the email, address, shipping and payment, and place the order. Use when a shopper wants to buy here and has confirmed what to order."
---

# Guest checkout at {{store_name}}

Send every request as `POST {{graphql_url}}` with the headers `Content-Type: application/json` and
`Store: {{store_code}}`, and a JSON body `{"query": "...", "variables": {...}}`. No login is needed. Check
`errors` and `user_errors` in every answer before the next step.

## Steps

1. Create the cart and keep its `id`:
   `mutation { createGuestCart { cart { id } } }`
2. Add products:
   ```graphql
   mutation ($cartId: String!) {
     addProductsToCart(cartId: $cartId, cartItems: [{ sku: "<sku>", quantity: 1 }]) {
       cart { is_virtual total_quantity prices { grand_total { value currency } } }
       user_errors { code message }
     }
   }
   ```
   For a configurable product, use its own SKU and the variant's option `uid`s:
   `{ sku: "<sku>", quantity: 1, selected_options: ["<uid>", "<uid>"] }` (see the `product-details` skill).
   If `is_virtual` is `true`, the cart has nothing to ship: skip steps 4 and 5, and in step 6 send the billing
   address itself, `billing_address: { address: { ... } }`, with the same fields as in step 4.
3. Set the email: `setGuestEmailOnCart(input: { cart_id: $cartId, email: "<email>" }) { cart { email } }`
4. Set the shipping address and read the shipping methods:
   ```graphql
   mutation ($cartId: String!) {
     setShippingAddressesOnCart(input: {
       cart_id: $cartId
       shipping_addresses: [{ address: {
         firstname: "<first name>", lastname: "<last name>", street: ["<street and number>"],
         city: "<city>", postcode: "<postcode>", country_code: "<ISO code, e.g. DE>",
         telephone: "<phone>", save_in_address_book: false
       } }]
     }) {
       cart { shipping_addresses { available_shipping_methods {
         carrier_code method_code carrier_title method_title amount { value currency }
       } } }
     }
   }
   ```
   Add `region: "<region code>"` when the country needs a state or region.
5. Choose a shipping method:
   `setShippingMethodsOnCart(input: { cart_id: $cartId, shipping_methods: [{ carrier_code: "<carrier_code>", method_code: "<method_code>" }] }) { cart { id } }`
6. Use the shipping address for billing:
   `setBillingAddressOnCart(input: { cart_id: $cartId, billing_address: { same_as_shipping: true } }) { cart { id } }`
7. Read the payment methods and the total, then choose one:
   `query { cart(cart_id: "<id>") { available_payment_methods { code title } prices { grand_total { value currency } } } }`
   `setPaymentMethodOnCart(input: { cart_id: $cartId, payment_method: { code: "<code>" } }) { cart { id } }`
8. Read the store's terms and conditions. An empty list means the store has none:
   `query { checkoutAgreements { name content checkbox_text mode } }`
9. Place the order:
   `placeOrder(input: { cart_id: $cartId }) { orderV2 { number } errors { code message } }`

## Rules

- Place the order only after the shopper has confirmed the items, the total, the address, the shipping
  method and the payment method. If step 8 lists terms and conditions, show them to the shopper, and place
  the order only after the shopper has accepted them.
- Use only the data the shopper gave. Never make up an email address, a name or an address.
- Payment methods that need a card form or a redirect cannot be finished here. Then tell the shopper to
  order on {{base_url}}.
- If step 9 answers `ReCaptcha validation failed`, the order cannot be finished here. Then tell the shopper
  to order on {{base_url}}.
