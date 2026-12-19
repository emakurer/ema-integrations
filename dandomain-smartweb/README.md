# EMA Kurer connector for Dandomain Webshop and SmartWeb / HostedShop

Self-hostable connector that any Danish **Dandomain Webshop** or **SmartWeb / HostedShop** (Team.blue) merchant can run. It reads qualifying webshop orders, creates an EMA Kurer evening parcel, and writes the tracking number back to the order.

Author: **EMA Kurer ApS**  
Website: [https://emakurer.dk](https://emakurer.dk)  
Support: [kontakt@emakurer.dk](mailto:kontakt@emakurer.dk)

Evening delivery is **18:15–22:30** Europe/Copenhagen, Monday–Friday, for **standard dry parcels only**. Chilled and frozen goods are refused. Maximum weight is 11 kg.

---

## Dansk

### Hvad connectoren gør

Dandomain og SmartWeb er hostede shops. De har ikke et PHP-plugin. Denne tjeneste kører hos shoppen (Docker eller Node.js) og taler med shoppens REST-, GraphQL- eller SOAP-API plus webhooks.

1. Kunden vælger fragtmetoden **EMA Kurer – levering i aften** i checkout.
2. Connectoren henter ordren via webhook eller polling.
3. Ordren oprettes som pakke på `https://api.emakurer.dk/api/v1/parcels` med `X-EMA-API-Key`.
4. Trackingnummeret skrives tilbage til ordren, når shop-API'et understøtter det.
5. Status og labels vises på `/admin`. `/health` bruges til driftstjek.

Samme ordre oprettes aldrig to gange. Connectoren gemmer tracking i `data/orders.json`, og EMA-API'et returnerer den eksisterende pakke, hvis `orderReference` allerede findes.

### 1. Hent en EMA Kurer API-nøgle

1. Log ind på [https://portal.emakurer.dk](https://portal.emakurer.dk).
2. Åbn **Opsætning & Vejledning**.
3. Opret en webshop API-nøgle. Nøglen vises kun én gang.
   - Testnøgle starter med `ema_test_`
   - Live-nøgle starter med `ema_live_`

Kundens API skal være slået til hos EMA (`FEATURE_CUSTOMER_API_V1`). Ellers svarer `/api/v1/*` med HTTP 404.

### 2. Opret fragtmetoden i shoppen

**Dandomain Webshop / HostedShop / SmartWeb (samme hosted admin):**

1. Gå til **Indstillinger → Fragt**.
2. Klik **Opsætning af forsendelse**.
3. Navn: `EMA Kurer – levering i aften`.
4. Beskrivelse: `Hjemmelevering i aften kl. 18:15–22:30. Kun tørre standardpakker.`
5. Transportør: **Normal** (manuel fragt).
6. Fanen **Priser**: sæt shoppens pris i DKK.
7. Fanen **Tilgængelighed**: kun Danmark. Begræns gerne til sjællandske postnumre, hvis shoppen kan det.
8. Gem. Uden leveringsland vises metoden ikke i checkout.

**Dandomain Webshop Classic:** opret den samme manuelle fragtmetode under shoppens fragtindstillinger, med præcis det navn connectoren matcher.

Sæt `SHIPPING_METHOD_NAME` til metodens navn. Sæt `SHIPPING_METHOD_ID`, hvis du kender id'et.

### 3. Forbind shoppens API

**Dandomain Webshop Classic (REST):**

1. **Indstillinger → Integration**: opret en API-nøgle.
2. Sæt `DANDOMAIN_SHOP_URL` og `DANDOMAIN_API_KEY`.
3. **Indstillinger → Webhooks**: opret webhook **Ordre oprettet** (`orders/created`) mod `https://din-connector/webhooks/dandomain`.
4. Kopiér webhook-**Token** til `DANDOMAIN_WEBHOOK_TOKEN`.

**Dandomain Webshop, SmartWeb og HostedShop (GraphQL + SOAP):**

1. **Indstillinger → API**: opret en OAuth-klient. Sæt `GRAPHQL_TENANT` (fx `shop99999`), `GRAPHQL_CLIENT_ID` og `GRAPHQL_CLIENT_SECRET`.
2. Slå **API: SOAP** til, opret en API-bruger under **Medarbejdere**, og sæt `SMARTWEB_SOAP_USERNAME` / `SMARTWEB_SOAP_PASSWORD`. SOAP bruges til polling og til at skrive trackingnummeret med `Order_UpdateTrackingCode`.
3. Peg et ordre-webhook mod `https://din-connector/webhooks/smartweb`, hvis shoppen kan sende webhooks. Ellers poller connectoren.

### 4. Start connectoren

```bash
cd integrations/dandomain-smartweb
cp .env.example .env
# udfyld .env
docker compose up --build
```

Uden Docker:

```bash
npm ci
npm test
npm start
```

Åbn `http://localhost:3080/admin?token=ADMIN_TOKEN`. Health: `http://localhost:3080/health`.

### Dækning og cut-off

Accepterede danske postnumre: **1000–3699** og **4000–4799**, undtagen:

- Bornholm **3700–3799**
- Færgeøerne **4244**, **4245**, **4305**, **4592**

Cut-off er som standard **15:00** Europe/Copenhagen. Efter cut-off, og i weekenden, flytter EMA-API'et leveringen til næste hverdagsaften. Checkout-vinduet er stadig 18:15–22:30.

---

## English

### What the connector does

Dandomain Webshop and SmartWeb / HostedShop are hosted Danish SaaS shops. They integrate through REST, GraphQL, SOAP and webhooks. This Node.js service is the merchant-side connector:

- Ingests orders from Dandomain REST/webhooks and from SmartWeb / HostedShop SOAP, GraphQL and webhooks.
- Creates a parcel only when the shipping method matches the configured EMA Kurer name or id **and** the delivery address is a Danish Zealand postcode.
- Calls `POST https://api.emakurer.dk/api/v1/parcels` with header `X-EMA-API-Key`.
- Uses a local JSON store so the same shop order is never created twice. The EMA API is also idempotent on `orderReference`.
- Writes the tracking number back to the shop order where the API allows it.
- Serves `/health` and an admin status page with label links.

`source` is sent as `api_v1`, because the customer API stores only `api_v1`, `woocommerce` or `shopify`.

### Setup summary

1. Create an API key at [portal.emakurer.dk](https://portal.emakurer.dk) under **Opsætning & Vejledning**.
2. Create checkout method **EMA Kurer – levering i aften** in the shop.
3. Add the shop API credentials and webhook URL to `.env`.
4. Run `docker compose up --build` or `npm start`.

### Live EMA endpoints

| Method | Path | Use |
| --- | --- | --- |
| `GET` | `/health` | Connector health |
| `GET` | `/api/v1/health` | EMA key check |
| `POST` | `/api/v1/parcels` | Create shipment |
| `GET` | `/api/v1/parcels/{trackingNumber}/label.pdf` | PDF label |
| `GET` | `/api/v1/parcels/{trackingNumber}/label.zpl` | ZPL label |

Create body: `orderReference`, `recipientName`, `deliveryAddress`, `deliveryPostal`, optional phone/email/city/weight, `serviceType: SAME_DAY_EVENING`, `source: api_v1`.

### Tests

```bash
cd integrations/dandomain-smartweb
npm ci
npm test
npm run typecheck
npm run build
```

The unit tests mock Dandomain, SmartWeb and EMA Kurer. They cover order mapping, Zealand postcodes, Danish cut-off, dry-goods rules, idempotency and webhook HMAC.
