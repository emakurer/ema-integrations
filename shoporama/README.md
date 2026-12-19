# EMA Kurer Shoporama connector

Self-hostable connector that turns Shoporama orders into EMA Kurer evening parcels.

Author: EMA Kurer ApS  
Website: [https://emakurer.dk](https://emakurer.dk)  
Support: [kontakt@emakurer.dk](mailto:kontakt@emakurer.dk)

Evening delivery is **18:15–22:30** on Zealand, Monday–Friday. The connector accepts **standard dry parcels only**. Chilled and frozen goods are refused. Maximum weight is 11 kg.

The customer API is `https://api.emakurer.dk/api/v1` with header `X-EMA-API-Key`. The Shoporama REST API is `{shop URL}/REST` with the shop token in `Authorization`.

---

## Dansk

### Hvad shoppen får

Connectoren kører hos shoppen (Docker eller Node.js). Den:

- modtager Shoporama-webhooks (`order_created`, `paid`) og verificerer `X-Webhook-Signature`
- kan også polle `GET /REST/order`
- opretter højst én EMA Kurer-pakke pr. Shoporama-ordre
- skriver trackingnummer og sporingslink tilbage på ordren, når Shoporama tillader det
- viser `/health` og en ordreoversigt med label-download

### 1. Tilføj EMA Kurer som fragtmetode

1. I Shoporama: **Webshop → Fragt** (eller tilsvarende fragtopsætning).
2. Opret en metode med navnet præcis `EMA Kurer – levering i aften`.
3. Sæt prisen i DKK. Begræns metoden til Danmark.
4. Tilføj postnumre for Sjælland, eller skriv i checkout-teksten, at levering kun gælder sjællandske adresser. Connectoren afviser selv postnumre uden for området.
5. Skriv i metodebeskrivelsen: `Hjemmelevering i aften kl. 18:15–22:30. Kun tørre standardpakker.`
6. Tilbyd ikke metoden til køl eller frost.

Shoporama kan ikke køre EMA Kurers cut-off i checkout. Efter cut-off (standard 15:00 dansk tid) og i weekenden flytter EMA leveringen til næste hverdagsaften. Det står på ordreoversigten.

### 2. Opret et Shoporama API-token

1. Log ind som en bruger med **Full access**.
2. Gå til **Integrations → API access**.
3. Opret et token med læse- og skriveadgang til ordrer.
4. Kopiér tokenet. Det sendes som `Authorization`-header.

### 3. Hent EMA Kurer API-nøglen

1. Log ind på [https://portal.emakurer.dk](https://portal.emakurer.dk).
2. Åbn **Opsætning & Vejledning**.
3. Opret en API-nøgle til webshoppen. Nøglen vises kun én gang.
4. En testnøgle starter med `ema_test_`. En live-nøgle starter med `ema_live_`.

### 4. Start connectoren

```bash
cd integrations/shoporama
cp .env.example .env
# udfyld SHOPORAMA_SHOP_URL, SHOPORAMA_API_TOKEN, SHOPORAMA_WEBHOOK_SECRET, EMA_API_KEY
docker compose up --build
```

Uden Docker:

```bash
npm ci
npm test
npm run build
npm start
```

Sæt `SHOPORAMA_SHIPPING_ID` til metodens id fra `GET /REST/shipping`, eller lad navnematch klare det.

### 5. Webhook

1. **Integrations → Webhooks → Create webhook**.
2. URL: `https://din-connector.example/webhooks/shoporama`
3. Events: `order_created` og `paid`.
4. Kopiér webhook-hemmeligheden til `SHOPORAMA_WEBHOOK_SECRET`.

Polling kører som reserve, når `POLL_INTERVAL_SECONDS` er større end 0.

### Dækning

Accepteret: **1000–3699** og **4000–4799**, undtagen Bornholm **3700–3799** og færgeøerne **4244**, **4245**, **4305**, **4592**.

Et sjællandsk postnummer kræver stadig en aktiv EMA-hub. Ellers svarer API'et HTTP 422.

### Idempotens

Samme Shoporama-ordre opretter ikke en ny pakke. Connectoren husker `order_id`, og EMA Kurer returnerer den eksisterende pakke, når `orderReference` sendes igen (`SHOPORAMA-{webshop_order_id}`).

---

## English

### What the shop gets

The connector runs on the shop's own host. It receives Shoporama webhooks, can poll `GET /REST/order`, creates at most one EMA Kurer parcel per Shoporama order, writes the tracking number and tracking link back when Shoporama accepts the update, and exposes `/health` plus an order and label lookup view.

### 1. Add EMA Kurer as a shipping method

1. In Shoporama, open the shipping methods screen.
2. Create a method named exactly `EMA Kurer – levering i aften`.
3. Set the DKK price and limit the method to Denmark.
4. Restrict Zealand postcodes in the shop if the shipping screen allows it. The connector still refuses postcodes outside the coverage list.
5. Describe the method as evening delivery **18:15–22:30**, dry parcels only.
6. Do not offer the method for chilled or frozen goods.

Shoporama checkout cannot evaluate the EMA cut-off. After the shop cut-off (default 15:00 Europe/Copenhagen), and on Saturday or Sunday, EMA moves delivery to the next weekday evening.

### 2. Create a Shoporama API token

1. Sign in as a user with the **Full access** role.
2. Open **Integrations → API access**.
3. Create a token that can read and update orders.
4. Put the token in `SHOPORAMA_API_TOKEN`. Calls send it in the `Authorization` header.

### 3. Connect the portal.emakurer.dk API key

1. Sign in at [https://portal.emakurer.dk](https://portal.emakurer.dk).
2. Open **Opsætning & Vejledning**.
3. Create a webshop API key. The key is shown once.
4. Put it in `EMA_API_KEY`. The connector sends `X-EMA-API-Key`.

### 4. Run the connector

Copy `.env.example` to `.env`, fill in the shop URL, Shoporama token, webhook secret and EMA key, then:

```bash
docker compose up --build
```

The process listens on port 3080. Point the Shoporama webhook at `/webhooks/shoporama`. Open `/` with `CONNECTOR_ADMIN_TOKEN` to see orders, tracking links and PDF/ZPL labels.

### Coverage, cut-off and goods

Zealand postcodes: 1000–3699 and 4000–4799, excluding Bornholm 3700–3799 and ferry islands 4244, 4245, 4305 and 4592.

A weekday order before cut-off is promised the same evening, 18:15–22:30. After cut-off, Friday evening after cut-off, Saturday and Sunday move to the next weekday evening.

Orders whose shipping name, comments or product names mention chilled or frozen goods are skipped.

### Idempotency

The connector stores the Shoporama `order_id` and never creates a second parcel for that id. The EMA create call uses `orderReference` `SHOPORAMA-{webshop_order_id}`. A repeated create returns the original parcel.

### Environment

| Variable | Meaning |
| --- | --- |
| `SHOPORAMA_SHOP_URL` | Shop origin, for example `https://dinshop.dk` |
| `SHOPORAMA_API_TOKEN` | Shoporama REST token |
| `SHOPORAMA_WEBHOOK_SECRET` | HMAC secret from the webhook |
| `SHOPORAMA_WEBHOOK_TOKEN` | Optional extra shared token |
| `SHOPORAMA_SHIPPING_ID` | Optional shipping method id |
| `EMA_API_KEY` | Key from portal.emakurer.dk |
| `CUTOFF_TIME` | Default `15:00` |
| `POLL_INTERVAL_SECONDS` | `0` disables polling |
| `CONNECTOR_ADMIN_TOKEN` | Protects the lookup view |

### Tests

```bash
cd integrations/shoporama
npm ci
npm test
npm run typecheck
```
