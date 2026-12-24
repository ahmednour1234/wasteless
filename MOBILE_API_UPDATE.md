# API update for the mobile app — auth codes & push notifications

**Date:** 2026-12-24
**Base URL:** `https://wastelesslb.com/public/api/`
**Status:** merged in the backend repo; live once deployed (migration + Firebase key). We'll confirm when it's on production.

Everything below is new. All endpoints take and return JSON. Errors use the
usual shape:

```json
{ "message": "The code is invalid.", "errors": { "code": ["The code is invalid."] } }
```

---

## 1. Sign-up email verification (live automatically)

### `POST /user/register` — changed

Same request as before. The response no longer returns a token:

```json
HTTP 201
{
  "message": "We sent a 6-digit code to qa@example.com.",
  "requires_verification": true,
  "email": "qa@example.com"
}
```

Open the code screen on `requires_verification: true` (or empty `token`).

Login for an unverified account returns **403** with
`requires_verification: true` and automatically re-sends a code.

Customers that existed before this deploy are marked verified — nobody gets
locked out.

### `POST /user/verify-email`

```json
{ "email": "qa@example.com", "code": "482913" }
```

Success → `200` with the same payload as login (`message`, `token`,
`customer`). Wrong / expired / used code → `422`.

### `POST /user/resend-verification`

```json
{ "email": "qa@example.com" }
```

`200 {"message": "..."}`. Rate limited (see code rules below) — `429` when
exceeded, matching the app's 60-second resend timer.

---

## 2. Forgot / reset password

### `POST /user/forgot-password`

```json
{ "email": "qa@example.com" }
```

Always `200 {"message": "If this email has an account, we sent a 6-digit code."}`
(no account enumeration). `429` when rate limited.

### `POST /user/reset-password`

```json
{
  "email": "qa@example.com",
  "code": "482913",
  "password": "NewPass123",
  "password_confirmation": "NewPass123"
}
```

- Password rule: **min 8 characters** everywhere (register, reset & change).
- Success → `200 {"message": "Password updated."}` and **all tokens are
  revoked** (every device signed out). Send the customer to Login.

## 3. Change password (signed in)

### `POST /user/change-password` — `Authorization: Bearer <token>`

```json
{
  "current_password": "OldPass123",
  "password": "NewPass123",
  "password_confirmation": "NewPass123"
}
```

- `422` with `errors.current_password` if the current password is wrong.
- `422` if the new password equals the current one or is under 8 characters.
- Success → `200 {"message": "Password changed."}`. Other devices are signed
  out; **the current token stays valid**.

You can enable `FeatureFlags.passwordFlows` once this is on production.

### Code rules (verification & reset)

- 6 digits, valid **10 minutes**, single use; a new code cancels the old one.
- **5 wrong attempts** per code, then a new code is required (`422`).
- Sending: max **1 email / 60 s** and **5 / hour** per address → `429` with a
  user-friendly message.
- Codes are always random. A fixed `111111` exists only in the backend's
  automated tests; it is never active on a server.

---

## 4. Push notifications

### `POST /user/device-tokens` — `Bearer` auth

Call after login/register, on every app start, and on token refresh:

```json
{ "token": "fcm-token…", "platform": "android", "locale": "ar" }
```

- `platform`: `android` | `ios`; `locale`: `en` | `ar` (re-send on language
  switch — notification texts follow it).
- Upserts by token: a shared phone moves to the current customer.
- Response: `200 {"status": true}`.

### `DELETE /user/device-tokens` — `Bearer` auth

```json
{ "token": "fcm-token…" }
```

Call on logout.

### `GET` / `PUT /user/notification-settings` — `Bearer` auth

```json
{
  "order_updates": true,
  "collection_reminders": true,
  "new_bundles": true,
  "favourite_stores": true
}
```

All default to `true`. `PUT` accepts partial bodies and returns the full set.

### What gets sent (first release)

| Event | `data.type` | Extra `data` keys | Channel |
|---|---|---|---|
| Order paid/confirmed | `order_status` | `order_id`, `status` | `orders` (HIGH) |
| Order collected / cancelled / expired / refunded | `order_status` | `order_id`, `status` | `orders` (HIGH) |
| New bundle from a favourited store | `favourite_bundle` | `bundle_id` | `offers` |
| New bundle (general) | `new_bundle` | `bundle_id`, `company_id` | `offers` |

- All `data` values are strings. `status` uses the same values as
  `GET /user/orders`; a just-confirmed order comes as `"pending"`.
- Texts are EN/AR per the spec, chosen by the device's `locale`.
- Offer pushes: max 1/customer/day, never the same bundle twice, quiet hours
  22:00–09:00 Beirut (queued to 09:00).
- Not in this release: collection reminders (events 8–9), back-in-stock /
  last-chance (10–11), loyalty tier-up (12), "near me" targeting, and the
  merchant-app pushes. Ping us once product confirms them.

### QA

Backend can trigger any type on demand:

```
php artisan push:test {customer_id} {type}
# type: confirmed | collected | cancelled | expired | refunded | favourite_store | new_bundle
```

QA customer #26 works — register its device token first via the app. Every
send is logged server-side for 30 days (FCM message id or error), so tell us
the time of a missing push and we can look it up.
