# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Repository layout

- `platform/` — the Laravel server (admin / merchant / agent portals, payment pages, merchant API,
  terminal API). It has its own tests and CI (`platform-ci`, `platform-deploy`).
- `app/` — the Android terminal app for the ZCS Z108 (this file's sections below).
- `mockup/` — the screen mockup; it is the spec for both.
- `web/` — the みなペイ Crypto site (www.minapay-crypto.com, `web-deploy`).
- `ganecci/` — the GANECCI corporate site (ganecci.net on the Sakura rental server, `ganecci-deploy`; see `ganecci/README.md`).

## Android app: build

```bash
export ANDROID_HOME=/path/to/android-sdk     # platforms;android-37.0, build-tools;36.0.0

./gradlew assembleStagingDebug               # staging server, testnets; installs as com.minapay.pos.staging
./gradlew assembleProductionDebug            # production server
./gradlew assembleProductionRelease          # signed only when the signing env vars are set (see below)
./gradlew testStagingDebugUnitTest           # JVM tests (the server round trip is skipped unless configured)
```

CI (`.github/workflows/android.yml`) builds on every push that touches `app/**` and uploads the APKs
as a workflow artifact. Release signing uses these repository secrets, registered by the owner
(never committed, never pasted into chat): `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD`,
`ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`. Without them CI builds debug APKs only.
`VERSION_CODE` is 200 + the CI run number, so each CI build installs over the previous one.

The ZCS SDK files are in `app/libs/` (`SmartPos_2.1.2_R260917.aar`, `emv_2.0.2_R260309.aar`,
`core-3.2.1.jar`; the jar is not linked because it bundles an old zxing). The SDK is reached through
reflection (`device/ZcsSdk.kt`), so the app also runs where it is missing: printer and customer
display then do nothing.

### Server round trip test

`TerminalApiE2ETest` runs the API client against a real server (e.g. `php artisan serve` with a
merchant, wallets, rates and an activation key). It runs only when `MINAPAY_E2E_BASE`
(e.g. `http://127.0.0.1:8765/api/terminal/v1/`), `MINAPAY_E2E_KEY`, `MINAPAY_E2E_LOGIN` and
`MINAPAY_E2E_PASSWORD` are set.

## Android app: architecture

The server decides everything about a payment (fee, rate and markup, exact amount with its tail /
XRP tag / Solana Pay reference, the 15-minute rate lock) and watches the chains. The terminal only
asks, shows and prints. There is no local database and no on-device chain monitoring.

| Package | Purpose |
|---------|---------|
| `data/` | `TerminalApi` (OkHttp + Gson, `/terminal/v1`, errors as `ApiException(code, message)`), models, `Session` (token + last config in private prefs; the password is never stored) |
| `device/` | `ZcsSdk` (reflection), `DeviceInfo` (serial: SDK `getSN`, else `ANDROID-<id>`), `ReceiptPrinter`, `CustomerDisplay` (800×1280 bitmaps) |
| `ui/` | `AppViewModel` (single source of truth: `UiState` with a `Screen` enum) and Compose screens |
| `util/` | `Format` (yen, crypto, dates in Asia/Tokyo, status labels), `QrGenerator` |

Flow: login (merchant code + password) → activation key (typed or QR) → `POST activate` → ready →
amount + currency (live estimate from `GET quote`) → `POST payments` → QR with countdown, polling
`GET payments/{id}` every 3 s → received (`detected`) / done (`confirmed`, `overpaid`) / underpaid /
expired. 戻る・取消 calls `POST payments/{id}/cancel`; if money already arrived, the payment is shown
instead. A heartbeat every 5 minutes also refreshes the config. 401 → back to login; 403
`terminal_disabled` / `merchant_suspended` → blocked screen.

Self-update: the operator uploads a signed release APK in the admin portal (システム管理 → 端末アプリ配信,
`AppReleaseController`). The app checks `GET app-update` with each heartbeat and, while no payment is
open, shows 更新; `AppUpdater` downloads `app-update/{code}/apk`, checks SHA-256, package name and a
higher version code, then installs through `PackageInstaller` (Android 12+: no confirmation once the
app is its own installer). Every version must be signed with the same release key, or Android refuses.
Release builds are shrunk with R8 (`proguard-rules.pro`: keep the ZCS SDK and the Gson models) and
contain ARM libraries only.

Server base URLs come from the product flavor (`BuildConfig.API_BASE`):
staging `https://staging.minapay-crypto.com/api/terminal/v1/`, production `https://api.minapay-crypto.com/terminal/v1/`.

## Display rules (customer-facing output)

The customer display, the QR screen and printed receipts never show the merchant's receiving
amount, fee rates, wallet address text or operator information, and never the platform fee: when the
customer pays it, only the total (yen and the coin amount) is shown, with no breakdown. The fee is
shown in the admin and merchant portals only.

## Code Comments

All code comments must be written in English. When porting/migrating code from
another source (e.g. the parallel `minapay` repo), translate any Japanese
comments to English rather than copying them verbatim. UI strings that are
intentionally localized (e.g. the `"日本語"` language-switcher label) are not
comments and should be left as-is.

## Git Commit Messages

Do not include a `Co-Authored-By` trailer in commit messages.
