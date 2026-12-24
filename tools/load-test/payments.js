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
    'non_2xx': ['count<1000000'],
    'page_limited': ['count<1000000'],
  },
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'max'],
  discardResponseBodies: false,
};

const created = new Counter('payments_created');
const statusByCode = new Counter('non_2xx');
// The payment page allows 60 opens a minute per IP (anti-abuse). All load comes from one IP, so a 429
// there is expected and counted apart; real customers each come from their own address.
const pageLimited = new Counter('page_limited');
const pageOk = http.expectedStatuses(200, 429);

export default function () {
  const key = KEYS[(__VU + __ITER) % KEYS.length];
  const headers = { Authorization: `Bearer ${key}`, 'Content-Type': 'application/json' };
  const r = http.post(`${BASE}/payments`, JSON.stringify({ amount_jpy: 1000 + (__ITER % 100) }), { headers, tags: { kind: 'create' } });
  if (!check(r, { 'created': (x) => x.status === 201 })) { statusByCode.add(1, { code: String(r.status) }); return; }
  created.add(1);
  const p = r.json();
  const page = http.get(p.checkout_url, { tags: { kind: 'page' }, responseCallback: pageOk });
  if (page.status === 429) pageLimited.add(1);
  else if (page.status !== 200) statusByCode.add(1, { code: String(page.status) });
  for (let i = 0; i < 3; i++) {
    sleep(1);
    const s = http.get(`${BASE}/payments/${p.id}`, { headers, tags: { kind: 'status' } });
    if (s.status !== 200) statusByCode.add(1, { code: String(s.status) });
  }
}
