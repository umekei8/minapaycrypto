import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { MinaPay, MinaPayError, MinaPaySignatureError, Webhook } from '../src/index.js';

/** A fetch that answers from `replies` (one per call: [status, headers, body] or an Error) and records requests. */
function stub(replies) {
  const sent = [];
  const fetch = async (url, init) => {
    sent.push({ url, ...init });
    const r = replies.shift();
    if (r instanceof Error) throw r;
    const [status, headers, body] = r;
    return new Response(body, { status, headers });
  };
  return { sent, mp: new MinaPay('sk_test_abc', { baseUrl: 'https://api.example.test', fetch }) };
}

test('create sends JSON with an idempotency key', async () => {
  const { sent, mp } = stub([[201, {}, '{"id":"pay_1","object":"payment"}']]);
  const p = await mp.payments.create({ amount_jpy: 5500 }, { idempotencyKey: 'order-10023' });
  assert.equal(p.id, 'pay_1');
  assert.equal(sent[0].url, 'https://api.example.test/v1/payments');
  assert.equal(sent[0].headers.Authorization, 'Bearer sk_test_abc');
  assert.equal(sent[0].headers['Idempotency-Key'], 'order-10023');
  assert.deepEqual(JSON.parse(sent[0].body), { amount_jpy: 5500 });
  assert.equal(mp.livemode, false);
});

test('errors carry type, code, param and request id', async () => {
  const { sent, mp } = stub([[400, { 'request-id': 'req_9' }, '{"error":{"type":"invalid_request_error","code":"parameter_invalid","message":"bad","param":"amount_jpy"}}']]);
  await assert.rejects(mp.payments.all({ status: 'confirmed', 'created[gte]': '2026-12-01' }), (e) => {
    assert.ok(e instanceof MinaPayError);
    assert.deepEqual([e.status, e.type, e.code, e.param, e.requestId, e.message], [400, 'invalid_request_error', 'parameter_invalid', 'amount_jpy', 'req_9', 'bad']);
    return true;
  });
  assert.equal(sent[0].url, 'https://api.example.test/v1/payments?status=confirmed&created%5Bgte%5D=2026-12-01');
});

test('retries keep the same idempotency key', async () => {
  const { sent, mp } = stub([new TypeError('fetch failed'), [503, {}, '{}'], [200, {}, '{"id":"pay_1"}']]);
  mp.backoff = () => 0;
  assert.equal((await mp.payments.cancel('pay_1')).id, 'pay_1');
  assert.equal(sent.length, 3);
  assert.equal(sent[0].headers['Idempotency-Key'], sent[2].headers['Idempotency-Key']);
});

test('pagination follows starting_after', async () => {
  const { sent, mp } = stub([
    [200, {}, '{"object":"list","data":[{"id":"pay_3"},{"id":"pay_2"}],"has_more":true}'],
    [200, {}, '{"object":"list","data":[{"id":"pay_1"}],"has_more":false}'],
  ]);
  const ids = [];
  for await (const p of mp.payments.each({ limit: 2 })) ids.push(p.id);
  assert.deepEqual(ids, ['pay_3', 'pay_2', 'pay_1']);
  assert.ok(sent[1].url.endsWith('limit=2&starting_after=pay_2'));
});

test('qr returns svg text', async () => {
  const { mp } = stub([[200, { 'content-type': 'image/svg+xml' }, '<svg/>']]);
  assert.equal(await mp.payments.qrSvg('pay_1'), '<svg/>');
});

test('webhook signature', () => {
  const body = '{"id":"evt_1","object":"event","type":"payment.confirmed","data":{"object":{"id":"pay_1"}}}';
  const t = 1800000000;
  const sig = (s) => createHmac('sha256', s).update(`${t}.${body}`).digest('hex');
  const header = `t=${t},v1=${sig('whsec_old')},v1=${sig('whsec_new')}`;
  assert.equal(Webhook.constructEvent(Buffer.from(body), header, 'whsec_new', { now: t + 10 }).type, 'payment.confirmed');
  Webhook.verify(body, header, 'whsec_old', { now: t });
  for (const [h, secret, now] of [[header, 'whsec_other', t], [header, 'whsec_new', t + 301], [`v1=${sig('whsec_new')}`, 'whsec_new', t], ['', 'whsec_new', t], [`t=${t},v1=zz`, 'whsec_new', t]]) {
    assert.throws(() => Webhook.verify(body, h, secret, { now }), MinaPaySignatureError);
  }
  assert.throws(() => Webhook.verify(body + ' ', header, 'whsec_new', { now: t }), MinaPaySignatureError);
});
