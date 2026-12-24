/**
 * WebMCP tools for the storefront (MageOS_Aeo).
 *
 * Registers read-only tools with document.modelContext (https://webmachinelearning.github.io/webmcp/)
 * when the browser supports it, so an agent in the shopper's browser can search the catalog, read a
 * product and get the store's details without reading the page.
 *
 * Plain JavaScript with no dependencies, loaded as a static file: it runs on Luma and Hyvä alike and
 * needs no inline script. Its settings come from the data-config attribute of its own script tag
 * (ViewModel\WebMcp).
 */
(() => {
    'use strict';

    const script = document.currentScript;
    const modelContext = document.modelContext || navigator.modelContext;

    if (!script || !modelContext || typeof modelContext.registerTool !== 'function') {
        return;
    }

    let config;
    try {
        config = JSON.parse(script.dataset.config || '');
    } catch (e) {
        return;
    }

    const MAX_RESULTS = 20;
    const MAX_DESCRIPTION_LENGTH = 4000;
    const MAX_IMAGES = 5;
    const MAX_VARIANTS = 100;
    const MAX_GROUP_ITEMS = 100;

    // The products a grouped product consists of, each with its own price, while
    // Magento_GroupedProductGraphQl puts them in the schema. Its price_range can't replace them:
    // Magento gives the cheapest item's price as the maximum too.
    const groupedFields = (productFields) => (config.groupedProducts ? `
                ... on GroupedProduct {
                    items {
                        product {
                            ${productFields}
                            price_range { minimum_price { final_price { value currency } } }
                        }
                    }
                }` : '');

    const SEARCH_QUERY = `query MageOsAeoSearchProducts($search: String!, $pageSize: Int!) {
        products(search: $search, pageSize: $pageSize) {
            total_count
            items {
                __typename name sku url_key url_suffix stock_status
                price_range {
                    minimum_price { final_price { value currency } }
                    maximum_price { final_price { value currency } }
                }${groupedFields('')}
            }
        }
    }`;

    // A configurable product's options and variants, while Magento_ConfigurableProductGraphQl puts
    // them in the schema: without it, the fragment would fail the whole query.
    const CONFIGURABLE_FIELDS = config.configurableProducts ? `
                ... on ConfigurableProduct {
                    configurable_options { attribute_code label values { label } }
                    variants { product { sku stock_status } attributes { code label } }
                }` : '';

    const PRODUCT_QUERY = `query MageOsAeoGetProduct($sku: String!) {
        products(filter: { sku: { eq: $sku } }, pageSize: 1) {
            items {
                __typename name sku url_key url_suffix stock_status
                short_description { html }
                description { html }
                price_range {
                    minimum_price {
                        regular_price { value currency }
                        final_price { value currency }
                    }
                    maximum_price { final_price { value currency } }
                }
                media_gallery { url label }${CONFIGURABLE_FIELDS}${groupedFields('name sku stock_status')}
            }
        }
    }`;

    /**
     * Whether an error only means the API couldn't return one of the products, which it then leaves
     * empty in the list. That happens with product types that have no GraphQL support, e.g. the gift
     * cards of some extensions, and the rest of the list is still good.
     */
    const isMissingProduct = (error, data) => {
        const [field, list, index] = error.path || [];

        return field === 'products' && list === 'items' && data?.products?.items?.[index] === null;
    };

    /**
     * Run a query against the store's GraphQL API, as a GET so shared caches can answer it.
     *
     * It goes out without the shopper's cookies, so the API answers as it would to any guest. With
     * them it would answer for their session, e.g. with a customer group's prices.
     *
     * A product the API couldn't return is null in the result. Any other error fails the call.
     */
    const graphql = async (query, variables, signal) => {
        const url = new URL(config.graphqlUrl, window.location.href);
        url.searchParams.set('query', query.replace(/\s+/g, ' ').trim());
        url.searchParams.set('variables', JSON.stringify(variables));

        const response = await fetch(url, {
            headers: { Accept: 'application/json', Store: config.storeCode },
            credentials: 'omit',
            signal
        });
        if (!response.ok) {
            throw new Error(`The store's GraphQL API answered with HTTP ${response.status}.`);
        }

        const body = await response.json();
        const errors = (body.errors || []).filter((error) => !isMissingProduct(error, body.data));
        if (errors.length > 0) {
            throw new Error(errors.map((error) => error.message).join(' '));
        }

        return body.data || {};
    };

    const productUrl = (item) => (item.url_key ? config.baseUrl + item.url_key + (item.url_suffix || '') : null);

    const productType = (typename) => String(typename || '').replace(/Product$/, '').toLowerCase() || null;

    const money = (price) => (price && price.value !== null && price.value !== undefined
        ? { value: price.value, currency: price.currency }
        : null);

    /**
     * Readable text from an HTML description: no markup, styles or scripts, whitespace collapsed.
     */
    const text = (html, maxLength) => {
        if (!html) {
            return '';
        }
        const doc = new DOMParser().parseFromString(String(html), 'text/html');
        doc.querySelectorAll('script, style, template, noscript').forEach((node) => node.remove());
        const plain = (doc.body.textContent || '').replace(/\s+/g, ' ').trim();

        return plain.length > maxLength ? `${plain.slice(0, maxLength - 1)}…` : plain;
    };

    /**
     * A grouped product's items. The API leaves out those the store view doesn't offer, e.g. disabled
     * ones; its schema also allows an item without a product, which says nothing to the agent.
     */
    const groupItems = (item) => (item.items || [])
        .filter((entry) => entry && entry.product)
        .map(({ product }) => ({
            name: product.name,
            sku: product.sku,
            in_stock: product.stock_status === 'IN_STOCK',
            price: money(product.price_range?.minimum_price?.final_price)
        }));

    /**
     * The highest price: a grouped product's most expensive item, or the API's maximum for the rest.
     *
     * Null when a grouped product's items are missing, as its highest price isn't known then. In
     * production mode Magento only reports a response's first error, so there may be no error for it.
     */
    const maximumPrice = (item) => {
        if (item.items === null) {
            return null;
        }

        return groupItems(item)
            .map((groupItem) => groupItem.price)
            .filter(Boolean)
            .reduce(
                (highest, price) => (highest && highest.value >= price.value ? highest : price),
                money(item.price_range?.maximum_price?.final_price)
            );
    };

    const summary = (item) => ({
        name: item.name,
        sku: item.sku,
        type: productType(item.__typename),
        url: productUrl(item),
        in_stock: item.stock_status === 'IN_STOCK',
        price: {
            from: money(item.price_range?.minimum_price?.final_price),
            to: maximumPrice(item)
        }
    });

    const details = (item) => {
        const product = summary(item);
        product.price.regular = money(item.price_range?.minimum_price?.regular_price);
        product.short_description = text(item.short_description?.html, MAX_DESCRIPTION_LENGTH);
        product.description = text(item.description?.html, MAX_DESCRIPTION_LENGTH);
        product.images = (item.media_gallery || [])
            .filter((image) => image && image.url)
            .slice(0, MAX_IMAGES)
            .map((image) => ({ url: image.url, label: image.label || '' }));

        if (Array.isArray(item.configurable_options)) {
            product.options = item.configurable_options.map((option) => ({
                code: option.attribute_code,
                label: option.label,
                values: (option.values || []).map((value) => value.label)
            }));
            product.variants = (item.variants || []).slice(0, MAX_VARIANTS).map((variant) => ({
                sku: variant.product?.sku,
                in_stock: variant.product?.stock_status === 'IN_STOCK',
                options: Object.fromEntries((variant.attributes || []).map((a) => [a.code, a.label]))
            }));
        }
        if (Array.isArray(item.items)) {
            product.items = groupItems(item).slice(0, MAX_GROUP_ITEMS);
        }

        return product;
    };

    /**
     * Register a tool whose failures reach the agent as `{ error }` results.
     *
     * The browser passes a rejected execute() on as nothing but "Tool execution failed", so a reason
     * the agent can act on (no such SKU, no search term, the API's own message) is returned instead.
     * An aborted call still rejects: whoever cancelled it isn't waiting for an answer.
     */
    const register = (tool) => {
        const execute = tool.execute;
        tool.execute = async (input, options) => {
            try {
                return await execute(input || {}, options || {});
            } catch (e) {
                if (e && e.name === 'AbortError') {
                    throw e;
                }
                return { error: (e && e.message) || 'The tool failed.' };
            }
        };

        try {
            Promise.resolve(modelContext.registerTool(tool)).catch(() => {});
        } catch (e) {
            // Registration is refused, e.g. by a Permissions-Policy without "tools": nothing to offer.
        }
    };

    if (config.graphqlUrl) {
        register({
            name: 'search_products',
            title: 'Search products',
            description: 'Searches this store\'s catalog by keyword and returns the matching products with '
                + 'their name, SKU, page URL, price range and whether they are in stock. Pass a SKU from '
                + 'the results to get_product for the full details. omitted_count, when present, is how many '
                + 'of the requested matches exist but could not be returned.',
            inputSchema: {
                type: 'object',
                properties: {
                    query: { type: 'string', description: 'What to search for, e.g. "yoga pants".' },
                    limit: {
                        type: 'integer',
                        description: `How many products to return, 1 to ${MAX_RESULTS}. Default 5.`,
                        minimum: 1,
                        maximum: MAX_RESULTS
                    }
                },
                required: ['query']
            },
            annotations: { readOnlyHint: true },
            async execute(input, options) {
                const query = String(input.query ?? '').trim();
                if (query === '') {
                    throw new Error('Pass a search term as "query".');
                }
                const limit = Math.min(Math.max(parseInt(input.limit, 10) || 5, 1), MAX_RESULTS);
                const data = await graphql(SEARCH_QUERY, { search: query, pageSize: limit }, options.signal);
                const result = data.products || {};
                const items = result.items || [];
                const products = items.filter(Boolean).map(summary);
                const omitted = items.length - products.length;

                return {
                    total_count: result.total_count || 0,
                    products,
                    ...(omitted > 0 ? { omitted_count: omitted } : {})
                };
            }
        });

        register({
            name: 'get_product',
            title: 'Get product details',
            description: 'Returns one product of this store by its SKU: name, page URL, prices, stock, '
                + 'description and images. For products with options such as size or color, also the options '
                + 'and the SKU and stock of each variant. For products sold as a group of items, such as '
                + 'one drink in several bottle sizes, also the name, SKU, price and stock of each item.',
            inputSchema: {
                type: 'object',
                properties: {
                    sku: { type: 'string', description: 'The product\'s SKU, e.g. from search_products.' }
                },
                required: ['sku']
            },
            annotations: { readOnlyHint: true },
            async execute(input, options) {
                const sku = String(input.sku ?? '').trim();
                if (sku === '') {
                    throw new Error('Pass the product\'s SKU as "sku".');
                }
                const data = await graphql(PRODUCT_QUERY, { sku }, options.signal);
                const item = (data.products?.items || [])[0];
                if (item === null) {
                    throw new Error(`This store has a product with the SKU "${sku}", but can't return its details.`);
                }
                if (!item) {
                    throw new Error(`This store has no product with the SKU "${sku}".`);
                }

                return details(item);
            }
        });
    }

    register({
        name: 'get_store_info',
        title: 'Get store information',
        description: 'Returns this store\'s name, address on the web, language and currency, and links to '
            + 'its search results, contact form and llms.txt summary where the store offers them.',
        inputSchema: { type: 'object', properties: {} },
        annotations: { readOnlyHint: true },
        async execute() {
            return config.store || {};
        }
    });
})();
