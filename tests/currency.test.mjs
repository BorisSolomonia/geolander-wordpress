import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
const source = readFileSync(new URL('../wp-content/plugins/geolander-core/assets/currency.js', import.meta.url), 'utf8');
function price(amount, currency) {
  return { textContent: '', getAttribute: key => key === 'data-glc-money' ? String(amount) : currency };
}
async function display(context, { failure = false, locale = 'en', elements = [] } = {}) {
  const calls = [];
  const window = { glcCurrencyConfig: { endpoint: '/currency', base: 'EUR', locale } };
  vm.runInNewContext(source, { window, document: { querySelectorAll: () => elements }, Intl, Number, AbortController, setTimeout, clearTimeout,
    fetch: async (url, options) => { calls.push({ url, options }); if (failure) throw new Error('offline'); return { ok: true, json: async () => context }; } });
  const selected = await window.glcCurrency.ready;
  return { ...window.glcCurrency, selected, calls };
}
const fx = { rate: 1.18, date: '2026-12-14' }; // Test fixture only; never used by production code.
test('EUR 20 displays as USD 23.60; repeated hydration always starts from EUR 20', async () => {
  const element = price(20, 'EUR');
  const d = await display({ base: 'EUR', currency: 'USD', token: 'signed', fx }, { elements: [element] });
  assert.equal(element.textContent, '$23.60');
  d.hydrate(); d.hydrate(); assert.equal(element.textContent, '$23.60');
  assert.equal(element.getAttribute('data-glc-money'), '20');
  assert.equal(d.calls[0].options.cache, 'no-store');
  assert.equal(d.calls[0].options.credentials, 'same-origin');
});
test('EUR visitor sees unchanged numbers; explicit USD delivery fees are separately converted', async () => {
  const car = price(20, 'EUR'), fee = price(20, 'USD');
  await display({ base: 'EUR', currency: 'EUR', token: 'signed', fx }, { elements: [car, fee] });
  assert.equal(car.textContent, '\u20ac20'); assert.equal(fee.textContent, '\u20ac16.95');
});
test('USD fees are not multiplied as if they were EUR; GEL insurance limits are preserved', async () => {
  const fee = price(20, 'USD'), liability = price(30000, 'GEL');
  const d = await display({ base: 'EUR', currency: 'USD', token: 'signed', fx }, { elements: [fee, liability] });
  assert.equal(fee.textContent, '$20'); assert.match(liability.textContent, /30,000/);
  assert.equal(d.convert(30000, 'GEL', 'USD', fx), null);
});
test('a currency endpoint failure leaves canonical EUR and explicitly denominated USD fees', async () => {
  const car = price(20, 'EUR'), fee = price(20, 'USD');
  const d = await display(null, { failure: true, elements: [car, fee] });
  assert.equal(d.selected.currency, 'EUR'); assert.equal(car.textContent, '\u20ac20'); assert.equal(fee.textContent, '$20');
});
test('a successful EUR fallback without a rate cannot invent a fee conversion', async () => {
  const fee = price(20, 'USD');
  const d = await display({ base: 'EUR', currency: 'EUR', token: 'signed', fx: null }, { elements: [fee] });
  assert.equal(d.convert(20, 'USD', 'EUR', null), null); assert.equal(fee.textContent, '$20');
});
test('converted promotional/tier prices retain relative savings and cents', async () => {
  const d = await display({ base: 'EUR', currency: 'USD', token: 'signed', fx });
  assert.equal(d.convert(45, 'EUR', 'USD', fx), 53.1);
  assert.equal(d.convert(36, 'EUR', 'USD', fx), 42.48);
  assert.equal(d.convert(20 * 7, 'EUR', 'USD', fx), 165.2);
  assert.equal(d.format(53.1, 'USD'), '$53.10');
});
test('locale formatting includes currency and fractional cents correctly', async () => {
  const element = price(20, 'EUR');
  const d = await display({ base: 'EUR', currency: 'USD', token: 'signed', fx }, { locale: 'fr', elements: [element] });
  assert.match(element.textContent, /23,60/); assert.match(element.textContent, /\$/);
  assert.equal(d.format(20, 'EUR').replace(/\s/g, ''), '20\u20ac');
});
test('invalid response cannot relabel canonical EUR as another currency', async () => {
  const car = price(20, 'EUR');
  await display({ base: 'USD', currency: 'USD', token: 'signed', fx }, { elements: [car] });
  assert.equal(car.textContent, '\u20ac20');
});
test('vendored CLDR covers required countries and Caribbean territories by geographic ancestry', () => {
  const data = JSON.parse(readFileSync(new URL('../wp-content/plugins/geolander-core/data/territory-containment.json', import.meta.url), 'utf8'));
  assert.match(data.source, /unicode-org\/cldr-json/);
  const groups = data.supplemental.territoryContainment;
  const countries = new Set();
  function visit(region) { for (const child of groups[region]._contains) /^\d+$/.test(child) ? visit(child) : countries.add(child); }
  visit('019');
  for (const country of ['US', 'CA', 'BR', 'MX', 'BZ', 'CR', 'AR', 'PR', 'BQ', 'CW', 'SX', 'MF', 'GP', 'VI', 'GL', 'GF', 'FK', 'BM']) assert.ok(countries.has(country), country);
  for (const country of ['GE', 'DE', 'FR', 'CN', 'AU', 'XX', 'T1', '', 'ZZ', 'UM']) assert.equal(countries.has(country), false, country);
  assert.equal(countries.size, 57);
});
test('all seven catalogues expose the same currency disclosures and amount placeholders', () => {
  for (const locale of ['en', 'ka', 'ru', 'uk', 'ar', 'zh', 'fr']) {
    const strings = readFileSync(new URL(`../wp-content/themes/geolander/inc/strings-${locale}.php`, import.meta.url), 'utf8');
    for (const key of ['currency_due', 'currency_estimate', 'currency_refresh', 'currency_booking_note']) {
      const line = strings.split('\n').find(s => s.includes(`'${key}'`));
      assert.ok(line, `${locale}: ${key}`);
      assert.equal((line.match(/%s/g) || []).length, key === 'currency_due' ? 4 : 0);
    }
  }
});
