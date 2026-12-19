# EMA Kurer Shipping for Magento 2.4 and Adobe Commerce

Composer-installable Magento 2 carrier module for **EMA Kurer** evening parcel delivery on Zealand.
A Danish webshop installs `emakurer/module-shipping`, enters its own API key from
[portal.emakurer.dk](https://portal.emakurer.dk), and offers evening delivery
(**18:15–22:30**) without a third-party shipping hub.

Author: EMA Kurer ApS  
Website: [https://emakurer.dk](https://emakurer.dk)  
Support: [kontakt@emakurer.dk](mailto:kontakt@emakurer.dk)

The module is free to install and use. The merchant pays EMA Kurer for the parcels created with the shop's API key.

## What the module does

- Adds **EMA Kurer** under Stores → Configuration → Sales → Delivery Methods.
- Quotes a merchant-configured DKK price (default **49.00**) for Danish Zealand postcodes, using the same coverage list as the Shopify, WooCommerce and Odoo integrations.
- Respects the shop cut-off in **Europe/Copenhagen** (default **15:00**). After cut-off, and on Saturday or Sunday, checkout names the next weekday evening.
- Creates the parcel automatically on order, invoice or shipment, stores the tracking number, writes Magento shipment tracking, and keeps the label URL for the admin order view.
- Accepts **standard dry parcels only**. Chilled and frozen goods are refused. Maximum weight is 11 kg, matching the customer API.

## Dry-parcel Zealand scope

Accepted Danish postcodes: **1000–3699** and **4000–4799**, except:

- Bornholm **3700–3799**
- Ferry islands **4244**, **4245**, **4305**, **4592**

A Zealand postcode still needs an active EMA hub. The API then returns HTTP 422 `NO_HUB_COVERAGE` or `HUB_NOT_ACTIVE`.

Set product attribute **EMA Kurer Goods Type** to Chilled or Frozen to hide the method for that cart. Empty or Dry / standard is treated as a dry parcel.

## Get an API key

1. Sign in at [https://portal.emakurer.dk](https://portal.emakurer.dk).
2. Open **Opsætning & Vejledning**.
3. Create a webshop API key. The key is shown once. A test key starts with `ema_test_`. A live key starts with `ema_live_`.

The customer API must be enabled on the EMA side (`FEATURE_CUSTOMER_API_V1`). If it is off, `/api/v1/*` returns HTTP 404.

## Composer installation

From the Magento root:

```bash
composer config repositories.ema-kurer path /path/to/EMA-OS-/integrations/magento2/EmaKurer/Shipping
composer require emakurer/module-shipping:@dev
bin/magento module:enable EmaKurer_Shipping
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

On a copy install, place the module at `app/code/EmaKurer/Shipping` and run the same `module:enable`, `setup:upgrade`, compile and cache commands.

Magento 2.4+ and PHP 8.1+ are required.

## Configuration

Open **Stores → Configuration → Sales → Delivery Methods → EMA Kurer**.

| Field | Default | Meaning |
| --- | --- | --- |
| Enabled | No | Show the method at checkout when the rest of the settings are ready. |
| API Key | empty | `X-EMA-API-Key` from portal.emakurer.dk. Stored encrypted / obscured. |
| API Base URL | `https://api.emakurer.dk` | Host only. `/api/v1` is added by the client. |
| Shipping Price (DKK) | `49.00` | Checkout price in DKK. |
| Cut-off Time | `15:00` | Danish local time, Europe/Copenhagen. |
| Auto-create Parcel | On order | Create the parcel on order, invoice, shipment, or not at all. |
| Debug Logging | No | Write status lines to `var/log/ema_kurer.log`. The API key is never logged. |

Use **Test Connection** after saving the API key.

The store currency must be DKK. Restrict the API key field to administrators who can edit configuration.

## Live EMA API endpoints used

Base: `https://api.emakurer.dk/api/v1`  
Auth header: `X-EMA-API-Key`

| Method | Path | Use |
| --- | --- | --- |
| `GET` | `/health` | Test connection |
| `POST` | `/parcels` | Create shipment |
| `GET` | `/parcels/{trackingNumber}` | Read tracking |
| `GET` | `/parcels/{trackingNumber}/label.pdf` | Admin PDF label |
| `GET` | `/parcels/{trackingNumber}/label.zpl` | Admin ZPL label |

Create body fields: `orderReference` (`MG-{incrementId}`), `recipientName`, `recipientPhone`, `recipientEmail`, `recipientCompany`, `deliveryAddress`, `deliveryAddress2`, `deliveryCity`, `deliveryPostal`, `serviceType` (`SAME_DAY_EVENING`), `source` (`api_v1`), optional `weightKg` (greater than 0 and at most 11).

The API stores `source` as `api_v1`, `woocommerce` or `shopify`. This module sends `api_v1`.

Idempotency is the pair (business customer, `orderReference`). A repeat create returns HTTP 200 with `duplicate: true` and the original tracking number. Magento also stores the tracking number on the order so a second observer run does not create another parcel.

The tracking URL is `parcel.trackingUrl` from the create response, on `https://portal.emakurer.dk/track/{publicTrackingToken}`. The admin order view links to that URL and to the stored label URL through a Magento download action, so the API key stays on the server.

## Tests

Unit tests do not need a Magento installation:

```bash
php integrations/magento2/EmaKurer/Shipping/tests/run.php
```

---

# EMA Kurer fragt til Magento 2.4 og Adobe Commerce

Magento 2-modul til **EMA Kurer** aftenlevering på Sjælland.
Webshoppen installerer `emakurer/module-shipping`, indsætter sin egen API-nøgle fra
[portal.emakurer.dk](https://portal.emakurer.dk) og tilbyder aftenlevering
(**18:15–22:30**) uden en tredjeparts fragthub.

Udgiver: EMA Kurer ApS  
Web: [https://emakurer.dk](https://emakurer.dk)  
Support: [kontakt@emakurer.dk](mailto:kontakt@emakurer.dk)

Modulet er gratis at installere. Shoppen betaler EMA Kurer for de pakker, der oprettes med shoppens API-nøgle.

## Hvad modulet gør

- Tilføjer **EMA Kurer** under Butikker → Konfiguration → Salg → Leveringsmetoder.
- Viser en fragtpris i DKK, som shoppen selv sætter (standard **49,00**), for danske sjællandske postnumre. Dækningslisten er den samme som i Shopify-, WooCommerce- og Odoo-integrationerne.
- Bruger shoppens cut-off i **Europe/Copenhagen** (standard **15:00**). Efter cut-off, og lørdag eller søndag, står der hvilken hverdagsaften pakken leveres.
- Opretter pakken automatisk ved ordre, faktura eller forsendelse, gemmer trackingnummeret, skriver Magento-forsendelsessporing og gemmer label-URL til ordreoversigten i admin.
- Tager kun **tørre standardpakker**. Køl og frost afvises. Højeste vægt er 11 kg, som i kunde-API'et.

## Tørre pakker på Sjælland

Tilladte danske postnumre: **1000–3699** og **4000–4799**, undtagen:

- Bornholm **3700–3799**
- Øer uden bro **4244**, **4245**, **4305**, **4592**

Et sjællandsk postnummer skal stadig dækkes af en aktiv EMA-hub. Ellers svarer API'et HTTP 422 `NO_HUB_COVERAGE` eller `HUB_NOT_ACTIVE`.

Sæt produktattributten **EMA Kurer Goods Type** til Chilled eller Frozen for at skjule metoden for den kurv. Tom eller Dry / standard tæller som tør pakke.

## Hent en API-nøgle

1. Log ind på [https://portal.emakurer.dk](https://portal.emakurer.dk).
2. Åbn **Opsætning & Vejledning**.
3. Opret en API-nøgle til webshoppen. Nøglen vises kun én gang. En testnøgle starter med `ema_test_`. En live-nøgle starter med `ema_live_`.

Kunde-API'et skal være slået til hos EMA (`FEATURE_CUSTOMER_API_V1`). Hvis det er slået fra, svarer `/api/v1/*` med HTTP 404.

## Installation med Composer

Fra Magento-roden:

```bash
composer config repositories.ema-kurer path /sti/til/EMA-OS-/integrations/magento2/EmaKurer/Shipping
composer require emakurer/module-shipping:@dev
bin/magento module:enable EmaKurer_Shipping
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

Ved kopi-installation lægges modulet i `app/code/EmaKurer/Shipping`. Kør derefter de samme kommandoer til enable, upgrade, compile og cache.

Kræver Magento 2.4+ og PHP 8.1+.

## Opsætning

Åbn **Butikker → Konfiguration → Salg → Leveringsmetoder → EMA Kurer**.

| Felt | Standard | Betydning |
| --- | --- | --- |
| Aktiv | Nej | Vis metoden i checkout, når resten af felterne er udfyldt. |
| API-nøgle | tom | `X-EMA-API-Key` fra portal.emakurer.dk. Gemmes krypteret / skjult. |
| API-adresse | `https://api.emakurer.dk` | Kun værten. Klienten tilføjer `/api/v1`. |
| Fragtpris (DKK) | `49.00` | Beløbet kunden betaler. |
| Cut-off | `15:00` | Dansk tid, Europe/Copenhagen. |
| Opret pakke automatisk | Ved ordre | Opret pakken ved ordre, faktura, forsendelse eller slet ikke. |
| Fejlfindingslog | Nej | Skriv statuslinjer til `var/log/ema_kurer.log`. API-nøglen logges aldrig. |

Brug **Test forbindelse**, når API-nøglen er gemt.

Shoppens valuta skal være DKK.

## Tests

Enhedstestene kræver ikke en Magento-installation:

```bash
php integrations/magento2/EmaKurer/Shipping/tests/run.php
```
