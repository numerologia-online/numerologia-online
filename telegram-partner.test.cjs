const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(__dirname + '/account-browser.js', 'utf8');
const from = source.indexOf('  let telegramPartnerVisit;');
const to = source.indexOf('  async function request(', from);
assert.ok(from >= 0 && to > from);
function harness(start, search = '', fail = false) {
  const calls = [];
  const context = {window: {Telegram: {WebApp: {initDataUnsafe: {start_param: start}}}},
    location: {search}, URLSearchParams, AbortController, setTimeout, clearTimeout,
    fetch: async (url, opts) => { calls.push({url, body: JSON.parse(opts.body)}); if (fail) throw Error('network'); }};
  vm.createContext(context);
  vm.runInContext(source.slice(from, to) + '\nthis.prepare = prepareTelegramPartner;', context);
  return {calls, prepare: context.prepare};
}
test('Telegram visit is recorded before login and only once', async () => {
  const h = harness('p_752248');
  await Promise.all([h.prepare(), h.prepare()]);
  assert.equal(h.calls.length, 1);
  assert.equal(h.calls[0].url, '/api/numi-partners.php?action=visit');
  assert.equal(h.calls[0].body.id, '752248');
});
test('accepts Telegram launch query and ignores unrelated or malformed parameters', async () => {
  const h = harness('', '?tgWebAppStartParam=p_752248'); await h.prepare(); assert.equal(h.calls.length, 1);
  for (const value of ['p_123', 'p_752248evil', 'other_752248', '']) {
    const invalid = harness(value); await invalid.prepare(); assert.equal(invalid.calls.length, 0);
  }
});
test('failed attribution does not prevent Telegram login', async () => {
  const h = harness('p_752248', '', true); await assert.doesNotReject(h.prepare());
});
test('attribution is awaited before Telegram account request', () => {
  assert.match(source, /async function request\(action, payload=\{\}, signal=null\) \{\s*if \(action === 'telegram'\) await prepareTelegramPartner\(\);/);
});
