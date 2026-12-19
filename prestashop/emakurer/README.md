# EMA Kurer for PrestaShop 8 and 9

Installable PrestaShop carrier module for **EMA Kurer** evening delivery on Zealand.
A Danish webshop installs the module, enters its own API key from
[portal.emakurer.dk](https://portal.emakurer.dk), and offers evening delivery
(18:15–22:30) without a third-party shipping hub.

Author: EMA Kurer ApS  
Website: [https://emakurer.dk](https://emakurer.dk)  
Support: [kontakt@emakurer.dk](mailto:kontakt@emakurer.dk)

This module is free.

## What the module does

- Registers the carrier **EMA Kurer** on install and removes it on uninstall.
- Quotes a merchant-configured DKK price (default **49.00**) for Danish Zealand
  postcodes, using the same coverage list as the Shopify, WooCommerce and Odoo
  integrations.
- Respects the shop cut-off in **Europe/Copenhagen** (default **15:00**). After
  cut-off, and on Saturday or Sunday, checkout names the next weekday evening.
- Shows the delivery window at checkout: **Aftenlevering i dag kl. 18:15–22:30**,
  or the next delivery evening.
- Creates the parcel when the order reaches the configured status (default:
  Payment accepted), stores the tracking number and label download, and shows
  an admin order panel with **Opret pakke hos EMA Kurer** and **Download fragtlabel**.
- Never creates a second parcel for the same order. The customer API also
  returns the original parcel when the same `orderReference` is sent again.

Dry parcels only. Maximum weight is 11 kg, matching the customer API.
Chilled and frozen goods are not accepted.

## Limitations

- Delivery is evening service on road-connected Zealand only.
- Accepted Danish postcodes: **1000–3699** and **4000–4799**, except Bornholm
  **3700–3799** and ferry islands **4244**, **4245**, **4305**, **4592**.
- A Zealand postcode still needs an active EMA hub. The API then returns HTTP 422
  `NO_HUB_COVERAGE` or `HUB_NOT_ACTIVE`.
- The module does not quote chilled or frozen products. The shop must keep those
  products off this carrier.
- Checkout uses the shop cut-off. `POST /parcels` uses the hub cut-off.

## Get an API key

1. Sign in at [https://portal.emakurer.dk](https://portal.emakurer.dk).
2. Open **Opsætning & Vejledning**.
3. Create a webshop API key. The key is shown once. A test key starts with
   `ema_test_`. A live key starts with `ema_live_`.

The customer API must be enabled on the EMA side (`FEATURE_CUSTOMER_API_V1`).
If it is off, `/api/v1/*` returns HTTP 404.

## Install

1. Build the upload zip:

   ```bash
   make -C integrations/prestashop/emakurer package
   ```

   That writes `integrations/prestashop/emakurer/emakurer.zip`.

2. In PrestaShop Back Office: **Modules → Module Manager → Upload a module**,
   and choose `emakurer.zip`.
3. Open **Configure** on **EMA Kurer**.
4. Paste the API key, leave the API URL as `https://api.emakurer.dk` unless
   EMA Kurer has given you another host, set the DKK price and cut-off, choose
   the order status that should create the parcel, and optionally enable the
   tracking email.
5. Use **Test forbindelse**.
6. Place a test order with a Zealand postcode. After the configured status,
   the order panel shows the tracking number and **Download fragtlabel**.

The same zip is the package for PrestaShop Addons. The archive root is the
`emakurer/` folder.

## Configure

| Field | Default | Meaning |
| --- | --- | --- |
| API key | empty | `X-EMA-API-Key` from the portal. Stored on the server. |
| API URL | `https://api.emakurer.dk` | Host only. `/api/v1` is added by the client. |
| Price | `49.00` | Checkout price in DKK. |
| Cut-off | `15:00` | Danish local time. |
| Auto-create status | Payment accepted | Parcel is created when the order reaches this status. `0` disables automatic creation. |
| Tracking email | off | Optional customer mail with the tracking link. |

## Live EMA API endpoints used

Base: `https://api.emakurer.dk/api/v1`  
Auth header: `X-EMA-API-Key`

| Method | Path | Use |
| --- | --- | --- |
| `GET` | `/health` | Test connection |
| `GET` | `/parcels?orderReference=` | Idempotent lookup before create |
| `POST` | `/parcels` | Create shipment |
| `GET` | `/parcels/{trackingNumber}/label.pdf` | Download shipping label |

Create body fields: `orderReference` (`PS-` plus the PrestaShop order reference),
`recipientName`, `recipientPhone`, `recipientEmail`, `recipientCompany`,
`deliveryAddress`, `deliveryAddress2`, `deliveryCity`, `deliveryPostal`,
`serviceType` (`SAME_DAY_EVENING`), `source` (`api_v1`), optional `weightKg`
(greater than 0 and at most 11).

The API stores `source` as `api_v1`, `woocommerce` or `shopify`. This module
sends `api_v1`.

The tracking URL is `parcel.trackingUrl` from the create response, on
`https://portal.emakurer.dk/track/{publicTrackingToken}`.

## Tests

Pure PHP tests do not need a PrestaShop database:

```bash
php integrations/prestashop/emakurer/tests/run.php
```

## Dansk quick-start

1. Pak `emakurer.zip` (`make -C integrations/prestashop/emakurer package`).
2. Upload zip-filen under **Moduler → Module Manager**.
3. Opret en API-nøgle på [portal.emakurer.dk](https://portal.emakurer.dk) under
   **Opsætning & Vejledning**.
4. Åbn modulets konfiguration. Indsæt API-nøglen, sæt fragtpris i DKK og cut-off
   (dansk tid, standard 15:00). Vælg hvornår pakken skal oprettes, typisk
   **Betaling accepteret**.
5. Checkout viser EMA Kurer for sjællandske adresser. Før cut-off på en hverdag
   står der **Aftenlevering i dag kl. 18:15–22:30**. Efter cut-off og i weekenden
   står næste hverdagsaften.
6. På ordren: **Opret pakke hos EMA Kurer** hvis pakken mangler, og
   **Download fragtlabel** når trackingnummeret er gemt.

Kun tørre pakker på Sjælland. Køle- og frostvarer sendes ikke med EMA Kurer.
Support: [kontakt@emakurer.dk](mailto:kontakt@emakurer.dk).
