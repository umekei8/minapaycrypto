// One step of the night-time load test (see .github/workflows/load-test.yml).
// Each iteration is what an online checkout does: create a payment with a test key, open the
// payment page once, then poll the status three times a second apart (as a shop or terminal does).
// RATE new payments start every second for DURATION. Test-mode payments never ask a blockchain.
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Trend, Counter } from 'k6/metrics';

const BASE = __ENV.BASE;                       // e.g. https://staging.minapay-crypto.com/api/v1
const KEYS = (__ENV.LT_KEYS || '').split(',').filter(Boolean);
const RATE = Number(__ENV.RATE || 1);

export const options = {
  scenarios: {
    checkout: {
      executor: 'constant-arrival-rate', rate: RATE, timeUnit: '1s', duration: __ENV.DURATION || '40s',
      preAllocatedVUs: Math.max(5, RATE * 6), maxVUs: Math.max(20, RATE * 15),
    },
  },
  thresholds: {
    'http_req_failed': ['rate<0.05'],
    'http_req_duration{kind:create}': ['p(95)<3000'],
    'http_req_duration{kind:status}': ['p(95)<3000'],
    'http_req_duration{kind:page}': ['p(95)<3000'],
  },
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'max'],
  discardResponseBodies: false,
};

const created = new Counter('payments_created');
const statusByCode = new Counter('non_2xx');

export default function () {
  const key = KEYS[(__VU + __ITER) % KEYS.length];
  const headers = { Authorization: `Bearer ${key}`, 'Content-Type': 'application/json' };
  const r = http.post(`${BASE}/payments`, JSON.stringify({ amount_jpy: 1000 + (__ITER % 100) }), { headers, tags: { kind: 'create' } });
  if (!check(r, { 'created': (x) => x.status === 201 })) { statusByCode.add(1, { code: String(r.status) }); return; }
  created.add(1);
  const p = r.json();
  const page = http.get(p.checkout_url, { tags: { kind: 'page' } });
  if (page.status !== 200) statusByCode.add(1, { code: String(page.status) });
  for (let i = 0; i < 3; i++) {
    sleep(1);
    const s = http.get(`${BASE}/payments/${p.id}`, { headers, tags: { kind: 'status' } });
    if (s.status !== 200) statusByCode.add(1, { code: String(s.status) });
  }
}
