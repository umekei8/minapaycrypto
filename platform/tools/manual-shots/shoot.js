#!/usr/bin/env node
// Capture the screenshots of the in-app manuals (config/manuals.php) from a local demo server.
// Usage: node tools/manual-shots/shoot.js [portal]   (see README.md for the environment)
// Output: public/img/manual/{portal}/{key}.webp (viewport 1280x800, top of the page).
const { chromium } = require('playwright');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execSync, execFileSync } = require('child_process');

const PLATFORM = path.resolve(__dirname, '../..');
const DB = process.env.SHOTS_DB;
const BASE = (process.env.SHOTS_BASE || 'http://127.0.0.1:8790').replace(/\/$/, '');
const PASSWORD = process.env.SHOTS_PASSWORD || 'Demo-pass-2026!';
const OUT = path.join(PLATFORM, 'public/img/manual');
const USERS = { admin: 'demo-admin@example.com', merchant: 'demo-m-cafe@example.com', agent: 'demo-agent-p@example.com' };
// Shots that need another account (e.g. the cafe has a pending change, so its change form redirects).
const AS_USER = { 'merchant/profile-change': 'demo-m-hotel@example.com' };
const MODELS = { admin: 'App\\Models\\AdminUser', merchant: 'App\\Models\\MerchantUser', agent: 'App\\Models\\AgentUser' };

if (!DB) {
  console.error('Set SHOTS_DB to the demo sqlite database the local server uses (never a real database).');
  process.exit(1);
}
const ENV = { ...process.env, DB_CONNECTION: 'sqlite', DB_DATABASE: DB };

function tinker(code) {
  return execFileSync('php', ['artisan', 'tinker', '--execute', code], { cwd: PLATFORM, env: ENV, encoding: 'utf8' });
}

// Manual items with the page to capture: [{portal, key, path}].
function plan() {
  const json = tinker(`echo json_encode(collect(config('manuals'))->map(fn ($m) => collect($m['secs'])->flatMap(fn ($s) => $s[1])
    ->map(fn ($i) => ['key' => $i[3] ?? null, 'path' => $i[4] ?? ($i[1] ? route($i[1], [], false) : null)])->values()));`);
  const out = [];
  for (const [portal, items] of Object.entries(JSON.parse(json.trim().split('\n').pop()))) {
    for (const it of items) {
      if (!it.key || out.some((o) => o.portal === portal && o.key === it.key)) continue;
      // Paths from route() start with "/{portal}"; shot paths in the config are relative to the portal.
      const p = it.path.startsWith('@') || it.path.startsWith('/') ? it.path : `/${portal}/${it.path}`;
      out.push({ portal, key: it.key, path: p });
    }
  }
  return out;
}

let ratesAt = 0;
// Fresh rate snapshots, so screens show yen amounts instead of "レート取得待ち" (local demo DB only).
function freshRates() {
  if (Date.now() - ratesAt < 120000) return;
  tinker(`foreach (['BTC' => 15200000, 'ETH' => 520000, 'SOL' => 24000, 'XRP' => 360] as $c => $r) { foreach (['coingecko' => 1, 'bitflyer' => 1.002] as $s => $k) App\\Models\\RateSnapshot::create(['currency' => $c, 'source' => $s, 'rate_jpy' => round($r * $k, 2), 'fetched_at' => now()]); }`);
  ratesAt = Date.now();
}

async function save(page, portal, key) {
  const dir = path.join(OUT, portal);
  fs.mkdirSync(dir, { recursive: true });
  const png = path.join(os.tmpdir(), `manual-${portal}-${key}.png`);
  await page.screenshot({ path: png });
  const webp = path.join(dir, `${key}.webp`);
  try {
    execFileSync('cwebp', ['-quiet', '-q', '72', '-m', '6', png, '-o', webp]);
  } catch {
    execFileSync('convert', [png, '-quality', '72', '-define', 'webp:method=6', webp]);
  }
  fs.unlinkSync(png);
  return fs.statSync(webp).size;
}

async function login(browser, portal, email, shots) {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 }, deviceScaleFactor: 1, locale: 'ja-JP' });
  const page = await ctx.newPage();
  await page.goto(`${BASE}/${portal}/login`, { waitUntil: 'networkidle' });
  if (shots.has('@login')) await save(page, portal, shots.get('@login'));
  await page.fill('input[name=login]', email);
  await page.fill('input[name=password]', PASSWORD);
  await page.locator('button[type=submit]').first().click();
  await page.waitForURL((u) => !String(u).includes('/login'), { timeout: 15000 });
  if (page.url().includes('two-factor')) {
    if (shots.has('@two-factor')) await save(page, portal, shots.get('@two-factor'));
    // Local demo DB only: replace the mailed code with a known one.
    tinker(`$u = ${MODELS[portal]}::where('email', '${email}')->firstOrFail(); App\\Models\\LoginChallenge::where('user_type', $u::USER_TYPE)->where('user_id', $u->id)->update(['code_hash' => Illuminate\\Support\\Facades\\Hash::make('123456'), 'expires_at' => now()->addMinutes(10), 'consumed_at' => null, 'attempts' => 0]);`);
    await page.fill('input[name=code]', '123456');
    await page.locator('button[type=submit]').first().click();
    await page.waitForURL((u) => !String(u).includes('two-factor'), { timeout: 15000 });
  }
  return { ctx, page };
}

(async () => {
  const only = process.argv[2];
  // SHOTS_ONLY=key1,key2 captures only those images (e.g. after adding a manual item).
  const keys = (process.env.SHOTS_ONLY || '').split(',').filter(Boolean);
  const items = plan().filter((i) => (!only || i.portal === only) && (!keys.length || keys.includes(i.key)));
  const browser = await chromium.launch();
  let total = 0;
  const failed = [];
  for (const portal of [...new Set(items.map((i) => i.portal))]) {
    const mine = items.filter((i) => i.portal === portal);
    const special = new Map(mine.filter((i) => i.path.startsWith('@')).map((i) => [i.path, i.key]));
    const sessions = {};
    for (const it of mine) {
      if (it.path.startsWith('@')) continue;
      const email = AS_USER[`${portal}/${it.key}`] || USERS[portal];
      if (!sessions[email]) sessions[email] = await login(browser, portal, email, email === USERS[portal] ? special : new Map());
      const { page } = sessions[email];
      freshRates();
      const res = await page.goto(BASE + it.path, { waitUntil: 'networkidle' });
      const landed = new URL(page.url()).pathname;
      if (!res || res.status() >= 400 || landed !== new URL(BASE + it.path).pathname) {
        failed.push(`${portal}/${it.key} ${it.path} → ${res && res.status()} ${landed}`);
        continue;
      }
      const size = await save(page, portal, it.key);
      total += size;
      console.log(`${portal}/${it.key}.webp ${Math.round(size / 1024)}KB  ${it.path}`);
    }
    for (const s of Object.values(sessions)) await s.ctx.close();
  }
  await browser.close();
  console.log(`total of captured pages: ${(total / 1048576).toFixed(2)}MB`);
  if (failed.length) {
    console.error('not captured:\n' + failed.join('\n'));
    process.exit(1);
  }
})();
