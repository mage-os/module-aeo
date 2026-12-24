/**
 * Tests for the storefront's WebMCP script (view/frontend/web/js/webmcp.js).
 *
 * Run with `node --test Test/Js/*.test.js`. No packages needed: the script runs in a bare context with
 * stand-ins for the few browser objects it uses.
 */
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');
const vm = require('node:vm');

const SCRIPT = path.join(__dirname, '../../view/frontend/web/js/webmcp.js');

const CONFIG = {
    storeCode: 'de',
    baseUrl: 'https://shop.example/de/',
    graphqlUrl: 'https://shop.example/graphql',
    configurableProducts: true,
    groupedProducts: true,
    store: { name: 'Example Shop' }
};

/**
 * Load the script the way a page does.
 *
 * @param {Object} body What the GraphQL API answers with.
 * @returns {{tools: Object, requests: Array}} The registered tools by name, and the requests they send.
 */
const load = (body) => {
    const tools = {};
    const requests = [];

    vm.runInNewContext(fs.readFileSync(SCRIPT, 'utf8'), {
        URL,
        document: {
            currentScript: { dataset: { config: JSON.stringify(CONFIG) } },
            modelContext: { registerTool: (tool) => { tools[tool.name] = tool; } }
        },
        navigator: {},
        window: { location: { href: 'https://shop.example/de/some-page.html' } },
        fetch: async (url, options) => {
            requests.push({ url: new URL(url), options });

            return { ok: true, status: 200, json: async () => body };
        }
    }, { filename: SCRIPT });

    return { tools, requests };
};

for (const [name, input] of [['search_products', { query: 'bag' }], ['get_product', { sku: '24-MB01' }]]) {
    // With the shopper's cookies, GraphQL answers for their session, e.g. with a logged-in customer's
    // group prices instead of a guest's.
    test(`${name} asks the store view's GraphQL API as a guest`, async () => {
        const { tools, requests } = load({ data: { products: { total_count: 0, items: [] } } });

        await tools[name].execute(input);

        assert.equal(requests.length, 1);
        const [{ url, options }] = requests;
        assert.equal(url.origin + url.pathname, CONFIG.graphqlUrl);
        assert.equal(options.method ?? 'GET', 'GET');
        assert.equal(options.credentials, 'omit');
        assert.equal(options.headers.Store, 'de');
        assert.equal(options.headers.Authorization, undefined);
    });
}
