<?php
/**
 * Unit tests for the pure EMA Kurer PrestaShop helpers.
 *
 * Run: php tests/run.php
 *
 * @author EMA Kurer ApS
 */

$root = dirname(__DIR__);

require $root . '/classes/EmaKurerCoverage.php';
require $root . '/classes/EmaKurerCutoff.php';
require $root . '/classes/EmaKurerPrice.php';
require $root . '/classes/EmaKurerPayload.php';
require $root . '/classes/EmaKurerRating.php';
require $root . '/classes/EmaKurerHttpTransport.php';
require $root . '/classes/EmaKurerCurlTransport.php';
require $root . '/classes/EmaKurerApiClient.php';
require $root . '/classes/EmaKurerShipmentStore.php';
require $root . '/classes/EmaKurerMemoryStore.php';
require $root . '/classes/EmaKurerShipment.php';
require __DIR__ . '/FakeTransport.php';

$failures = 0;

/**
 * @param bool   $condition
 * @param string $message
 */
function emakurer_assert($condition, $message)
{
    global $failures;
    if ($condition) {
        echo "ok  {$message}\n";

        return;
    }
    ++$failures;
    fwrite(STDERR, "FAIL {$message}\n");
}

$cph = new DateTimeZone('Europe/Copenhagen');
$before = new DateTimeImmutable('2026-12-08 14:59:00', $cph);
$at = new DateTimeImmutable('2026-12-08 15:00:00', $cph);
$after = new DateTimeImmutable('2026-12-08 15:01:00', $cph);

emakurer_assert(EmaKurerCutoff::normalize('9:05') === '09:05', 'cutoff pads hours');
emakurer_assert(EmaKurerCutoff::normalize('25:00') === '15:00', 'invalid cutoff falls back to 15:00');
emakurer_assert(EmaKurerCutoff::isBefore('15:00', $before), '14:59 is before 15:00');
emakurer_assert(!EmaKurerCutoff::isBefore('15:00', $at), '15:00 is not before cut-off');
emakurer_assert(!EmaKurerCutoff::isBefore('15:00', $after), '15:01 is after cut-off');

$utcStillOpen = new DateTimeImmutable('2026-12-08 13:59:00', new DateTimeZone('UTC'));
$utcClosed = new DateTimeImmutable('2026-12-08 14:00:00', new DateTimeZone('UTC'));
emakurer_assert(EmaKurerCutoff::isBefore('15:00', $utcStillOpen), 'UTC converts to Copenhagen before cut-off');
emakurer_assert(!EmaKurerCutoff::isBefore('15:00', $utcClosed), 'UTC converts to Copenhagen at cut-off');

$open = array('2100', 'DK-4600', '3699', '4000', '4780', '4793', '1000');
foreach ($open as $postcode) {
    emakurer_assert(
        EmaKurerCoverage::isEveningPostcode('DK', $postcode),
        "{$postcode} is Zealand evening delivery"
    );
}

$closed = array('3700', '3760', '3800', '3900', '4244', '4245', '4305', '4592', '4800', '5000', '8000', '0999', '');
foreach ($closed as $postcode) {
    emakurer_assert(
        !EmaKurerCoverage::isEveningPostcode('DK', $postcode),
        "'{$postcode}' is not Zealand evening delivery"
    );
}

emakurer_assert(!EmaKurerCoverage::isEveningPostcode('SE', '2100'), 'Sweden is excluded');
emakurer_assert(EmaKurerCoverage::normalizePostcode(' dk 2100 ') === 2100, 'postcode prefix and spaces are ignored');

emakurer_assert(
    '2026-12-08' === EmaKurerCutoff::deliveryDay('15:00', $before)->format('Y-m-d'),
    'weekday before cut-off delivers the same evening'
);
emakurer_assert(
    'Aftenlevering i dag kl. 18:15–22:30' === EmaKurerCutoff::windowLabel('15:00', $before),
    'same-day window label matches checkout copy'
);
emakurer_assert(
    'EMA Kurer – levering i aften' === EmaKurerCutoff::checkoutLabel('15:00', $before),
    'weekday before cut-off says levering i aften'
);
emakurer_assert(
    '2026-12-09' === EmaKurerCutoff::deliveryDay('15:00', $after)->format('Y-m-d'),
    'weekday after cut-off moves to the next weekday'
);
emakurer_assert(
    'Aftenlevering onsdag aften kl. 18:15–22:30' === EmaKurerCutoff::windowLabel('15:00', $after),
    'after cut-off window names Wednesday evening'
);
emakurer_assert(
    'Levering onsdag aften kl. 18:15–22:30.' === EmaKurerCutoff::deliverySentence('15:00', $after),
    'after cut-off delivery sentence names Wednesday evening'
);

$friday = new DateTimeImmutable('2026-12-11 14:59:00', $cph);
$fridayLate = new DateTimeImmutable('2026-12-11 15:01:00', $cph);
$saturday = new DateTimeImmutable('2026-12-19 10:23:00', $cph);
$sunday = new DateTimeImmutable('2026-12-20 10:00:00', $cph);
emakurer_assert(EmaKurerCutoff::isWeekday($friday), 'Friday is a delivery day');
emakurer_assert(!EmaKurerCutoff::isWeekday($saturday), 'Saturday is not a delivery day');
emakurer_assert(!EmaKurerCutoff::isWeekday($sunday), 'Sunday is not a delivery day');
emakurer_assert(
    'Aftenlevering i dag kl. 18:15–22:30' === EmaKurerCutoff::windowLabel('15:00', $friday),
    'Friday before cut-off says today'
);
emakurer_assert(
    '2026-12-14' === EmaKurerCutoff::deliveryDay('15:00', $fridayLate)->format('Y-m-d'),
    'Friday after cut-off delivers Monday'
);
emakurer_assert(
    'Aftenlevering mandag aften kl. 18:15–22:30' === EmaKurerCutoff::windowLabel('15:00', $saturday),
    'Saturday checkout names Monday evening'
);
emakurer_assert(
    '2026-12-21' === EmaKurerCutoff::deliveryDay('15:00', $sunday)->format('Y-m-d'),
    'Sunday checkout delivers Monday'
);

emakurer_assert(EmaKurerPrice::parse('49') === '49.00', 'integer price');
emakurer_assert(EmaKurerPrice::parse('49,50') === '49.50', 'Danish decimal comma');
emakurer_assert(EmaKurerPrice::parse('0') === '0.00', 'free shipping is explicit zero');
emakurer_assert(null === EmaKurerPrice::parse(''), 'empty price is not configured');
emakurer_assert(null === EmaKurerPrice::parse('-5'), 'negative price is rejected');

$quote = EmaKurerRating::quote('DK', '4600', '49,00', '15:00', $before, 1.2, 'ema_test_key');
emakurer_assert($quote['available'] && '49.00' === $quote['price'], 'Zealand quote returns the DKK price');
emakurer_assert('Aftenlevering i dag kl. 18:15–22:30' === $quote['window'], 'quote includes the same-day window');
emakurer_assert(!EmaKurerRating::quote('DK', '8000', '49.00', '15:00', $before, 1.2, 'ema_test_key')['available'], 'Aarhus is not quoted');
emakurer_assert(!EmaKurerRating::quote('DK', '2100', '49.00', '15:00', $before, 12, 'ema_test_key')['available'], 'weight above 11 kg is refused');
emakurer_assert(!EmaKurerRating::quote('DK', '2100', '49.00', '15:00', $before, 1, '')['available'], 'missing API key hides the carrier');
emakurer_assert(
    EmaKurerRating::quote('DK', '2100', '49.00', '15:00', $saturday, 1, 'ema_test_key')['available'],
    'Saturday checkout still offers EMA Kurer'
);

$payload = EmaKurerPayload::build(array(
    'orderReference' => ' PS-ABC123 ',
    'recipientName' => 'Anna Jensen',
    'recipientPhone' => '+4522334455',
    'recipientEmail' => 'anna@example.dk',
    'recipientCompany' => 'Butik ApS',
    'deliveryAddress' => 'Diget 5',
    'deliveryAddress2' => '2. tv',
    'deliveryCity' => 'Køge',
    'deliveryPostal' => '4600',
    'weightKg' => '1.25',
));
emakurer_assert('PS-ABC123' === $payload['orderReference'], 'order reference is trimmed');
emakurer_assert('SAME_DAY_EVENING' === $payload['serviceType'], 'service is evening delivery');
emakurer_assert('api_v1' === $payload['source'], 'source is api_v1');
emakurer_assert(1.25 === $payload['weightKg'], 'weight is kept when it is within 11 kg');
emakurer_assert('2. tv' === $payload['deliveryAddress2'], 'floor is sent as deliveryAddress2');
emakurer_assert(EmaKurerPayload::isComplete($payload), 'complete payload is accepted');
emakurer_assert('PS-ABC123' === EmaKurerPayload::orderReference('ABC123', 42), 'order reference is prefixed');
emakurer_assert('PS-42' === EmaKurerPayload::orderReference('', 42), 'missing reference falls back to order id');

$heavy = EmaKurerPayload::build(array(
    'orderReference' => 'PS-9',
    'recipientName' => 'Anna',
    'deliveryAddress' => 'Diget 5',
    'deliveryCity' => 'Køge',
    'deliveryPostal' => '4600',
    'weightKg' => 12,
));
emakurer_assert(!isset($heavy['weightKg']), 'weight above 11 kg is omitted');
emakurer_assert(!isset($heavy['recipientPhone']), 'empty phone is omitted');
emakurer_assert(!EmaKurerPayload::weightIsAllowed(12), '12 kg is not allowed');
emakurer_assert(EmaKurerPayload::weightIsAllowed(0), 'zero weight is allowed');

emakurer_assert(
    'https://api.emakurer.dk' === EmaKurerApiClient::normalizeBaseUrl('https://api.emakurer.dk/api/v1/'),
    'base URL strips /api/v1'
);
emakurer_assert(
    'https://api.emakurer.dk' === EmaKurerApiClient::normalizeBaseUrl(''),
    'empty base URL falls back to production'
);

$healthTransport = new EmaKurerFakeTransport(function ($method, $url, $headers, $body) {
    emakurer_assert('GET' === $method, 'health uses GET');
    emakurer_assert('https://api.emakurer.dk/api/v1/health' === $url, 'health hits /api/v1/health');
    emakurer_assert(isset($headers['X-EMA-API-Key']) && 'ema_test_secret' === $headers['X-EMA-API-Key'], 'health sends X-EMA-API-Key');
    unset($body);

    return array(
        'status' => 200,
        'body' => json_encode(array('ok' => true, 'version' => 'v1', 'test' => true)),
        'content_type' => 'application/json',
        'error' => '',
    );
});
$healthClient = new EmaKurerApiClient('ema_test_secret', 'https://api.emakurer.dk', $healthTransport);
$health = $healthClient->health();
emakurer_assert($health['ok'] && $health['test'], 'health reports a test key');

$createTransport = new EmaKurerFakeTransport(function ($method, $url, $headers, $body) {
    if ('POST' === $method && false !== strpos($url, '/parcels') && false === strpos($url, 'orderReference')) {
        $decoded = json_decode((string) $body, true);
        emakurer_assert(is_array($decoded) && 'SAME_DAY_EVENING' === $decoded['serviceType'], 'create sends evening service');
        emakurer_assert('application/json; charset=utf-8' === $headers['Content-Type'], 'create sends JSON');

        return array(
            'status' => 201,
            'body' => json_encode(array(
                'parcel' => array(
                    'id' => 'p1',
                    'trackingNumber' => 'EMA261208A1B2C3',
                    'status' => 'CREATED',
                    'trackingUrl' => 'https://portal.emakurer.dk/track/tok',
                ),
            )),
            'content_type' => 'application/json',
            'error' => '',
        );
    }
    if (false !== strpos($url, '/label.pdf')) {
        return array(
            'status' => 200,
            'body' => '%PDF-label',
            'content_type' => 'application/pdf',
            'error' => '',
        );
    }
    if (false !== strpos($url, 'orderReference=')) {
        return array(
            'status' => 200,
            'body' => json_encode(array('parcels' => array())),
            'content_type' => 'application/json',
            'error' => '',
        );
    }

    return array('status' => 500, 'body' => '', 'content_type' => '', 'error' => 'unexpected ' . $url);
});
$createClient = new EmaKurerApiClient('ema_live_secret', 'https://api.emakurer.dk', $createTransport);
$created = $createClient->createShipment($payload);
emakurer_assert($created['ok'] && 'EMA261208A1B2C3' === $created['parcel']['trackingNumber'], 'create returns tracking number');
$label = $createClient->label('EMA261208A1B2C3', 'pdf');
emakurer_assert($label['ok'] && 0 === strpos($label['body'], '%PDF'), 'label download returns PDF bytes');

$secret = 'ema_live_super_secret_key';
$errorTransport = new EmaKurerFakeTransport(function ($method, $url, $headers, $body) use ($secret) {
    unset($method, $url, $headers, $body);

    return array(
        'status' => 401,
        'body' => json_encode(array('error' => 'bad key ' . $secret, 'code' => 'INVALID_API_KEY')),
        'content_type' => 'application/json',
        'error' => '',
    );
});
$errorClient = new EmaKurerApiClient($secret, 'https://api.emakurer.dk', $errorTransport);
$failedHealth = $errorClient->health();
emakurer_assert(!$failedHealth['ok'], 'invalid key fails health');
emakurer_assert(false === strpos($failedHealth['error'], $secret), 'error text never includes the API key');

$store = new EmaKurerMemoryStore();
$createCalls = 0;
$listCalls = 0;
$idempotentTransport = new EmaKurerFakeTransport(function ($method, $url, $headers, $body) use (&$createCalls, &$listCalls) {
    unset($headers, $body);
    if ('GET' === $method && false !== strpos($url, 'orderReference=')) {
        ++$listCalls;

        return array(
            'status' => 200,
            'body' => json_encode(array('parcels' => array())),
            'content_type' => 'application/json',
            'error' => '',
        );
    }
    if ('POST' === $method) {
        ++$createCalls;

        return array(
            'status' => 201,
            'body' => json_encode(array(
                'parcel' => array(
                    'id' => 'p9',
                    'trackingNumber' => 'EMA261208ZZZZZZ',
                    'trackingUrl' => 'https://portal.emakurer.dk/track/abc',
                ),
            )),
            'content_type' => 'application/json',
            'error' => '',
        );
    }

    return array('status' => 500, 'body' => '', 'content_type' => '', 'error' => 'unexpected');
});
$service = new EmaKurerShipment(
    new EmaKurerApiClient('ema_test_key', 'https://api.emakurer.dk', $idempotentTransport),
    $store
);
$fields = array(
    'orderReference' => 'PS-ORDER1',
    'recipientName' => 'Anna Jensen',
    'deliveryAddress' => 'Diget 5',
    'deliveryCity' => 'Køge',
    'deliveryPostal' => '4600',
    'labelUrl' => 'https://shop.example/admin/label',
);
$first = $service->ensure(101, $fields);
$second = $service->ensure(101, $fields);
emakurer_assert($first['ok'] && !$first['duplicate'], 'first ensure creates a parcel');
emakurer_assert($second['ok'] && $second['duplicate'], 'second ensure is idempotent');
emakurer_assert(1 === $createCalls, 'second ensure does not POST another parcel');
emakurer_assert('EMA261208ZZZZZZ' === $store->find(101)['tracking_number'], 'tracking number is stored on the order');
emakurer_assert('https://shop.example/admin/label' === $store->find(101)['label_url'], 'label URL is stored on the order');

$lookupStore = new EmaKurerMemoryStore();
$lookupCreates = 0;
$lookupTransport = new EmaKurerFakeTransport(function ($method, $url, $headers, $body) use (&$lookupCreates) {
    unset($headers, $body);
    if ('GET' === $method && false !== strpos($url, 'orderReference=')) {
        return array(
            'status' => 200,
            'body' => json_encode(array(
                'parcels' => array(
                    array(
                        'id' => 'existing',
                        'trackingNumber' => 'EMAEXISTING1',
                        'trackingUrl' => 'https://portal.emakurer.dk/track/existing',
                    ),
                ),
            )),
            'content_type' => 'application/json',
            'error' => '',
        );
    }
    if ('POST' === $method) {
        ++$lookupCreates;
    }

    return array('status' => 500, 'body' => '', 'content_type' => '', 'error' => 'should not create');
});
$lookup = new EmaKurerShipment(
    new EmaKurerApiClient('ema_test_key', 'https://api.emakurer.dk', $lookupTransport),
    $lookupStore
);
$found = $lookup->ensure(202, $fields);
emakurer_assert($found['ok'] && $found['duplicate'], 'existing API parcel is reused');
emakurer_assert(0 === $lookupCreates, 'lookup by order reference skips create');
emakurer_assert('EMAEXISTING1' === $lookupStore->find(202)['tracking_number'], 'looked-up tracking is stored');

$dupStore = new EmaKurerMemoryStore();
$dupTransport = new EmaKurerFakeTransport(function ($method, $url, $headers, $body) {
    unset($headers, $body);
    if ('GET' === $method && false !== strpos($url, 'orderReference=')) {
        return array(
            'status' => 200,
            'body' => json_encode(array('parcels' => array())),
            'content_type' => 'application/json',
            'error' => '',
        );
    }

    return array(
        'status' => 200,
        'body' => json_encode(array(
            'duplicate' => true,
            'parcel' => array(
                'id' => 'p-dup',
                'trackingNumber' => 'EMADUP123',
                'trackingUrl' => 'https://portal.emakurer.dk/track/dup',
            ),
        )),
        'content_type' => 'application/json',
        'error' => '',
    );
});
$dupService = new EmaKurerShipment(
    new EmaKurerApiClient('ema_test_key', 'https://api.emakurer.dk', $dupTransport),
    $dupStore
);
$dup = $dupService->ensure(303, $fields);
emakurer_assert($dup['ok'] && $dup['duplicate'] && 'EMADUP123' === $dup['parcel']['trackingNumber'], 'API duplicate response is stored');

$incomplete = $service->ensure(404, array(
    'orderReference' => 'PS-MISSING',
    'recipientName' => '',
    'deliveryAddress' => '',
    'deliveryPostal' => '',
));
emakurer_assert(!$incomplete['ok'], 'incomplete address does not create a parcel');

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if (!$file->isFile()) {
        continue;
    }
    $relative = substr($file->getPathname(), strlen($root) + 1);
    $relative = str_replace('\\', '/', $relative);
    if (0 === strpos($relative, 'dist/') || 'emakurer.zip' === $relative) {
        continue;
    }
    $ext = strtolower($file->getExtension());
    if (in_array($ext, array('png', 'jpg', 'zip'), true)) {
        continue;
    }
    $contents = file_get_contents($file->getPathname());
    emakurer_assert(is_string($contents), "{$relative} is readable");
    emakurer_assert(false === stripos((string) $contents, 'b' . 'urd'), "{$relative} omits a forbidden brand name");
    emakurer_assert(false === stripos((string) $contents, 'f' . 'irat'), "{$relative} omits a personal name");
    emakurer_assert(!preg_match('/ema_live_[a-f0-9]{16,}/i', (string) $contents), "{$relative} has no live API key");
    if ('php' === $ext) {
        emakurer_assert(is_string($contents) && 0 === strpos($contents, "<?php\n"), "{$relative} uses a full PHP open tag");
        emakurer_assert(!preg_match('/\beval\s*\(/', (string) $contents), "{$relative} does not call eval");
    }
}

$config = file_get_contents($root . '/config.xml');
emakurer_assert(is_string($config) && false !== strpos($config, 'EMA Kurer ApS'), 'config.xml names EMA Kurer ApS');
$readme = file_get_contents($root . '/README.md');
emakurer_assert(is_string($readme) && false !== strpos($readme, 'portal.emakurer.dk'), 'README explains the portal API key');
emakurer_assert(is_string($readme) && false !== strpos($readme, 'Dansk quick-start'), 'README includes a Danish quick-start');
emakurer_assert(is_string($readme) && false !== strpos($readme, 'Chilled and frozen'), 'README states the chilled and frozen limitation');

$module = file_get_contents($root . '/emakurer.php');
emakurer_assert(is_string($module) && false !== strpos($module, "this->author = 'EMA Kurer ApS'"), 'module author is EMA Kurer ApS');
emakurer_assert(is_string($module) && false !== strpos($module, 'function getOrderShippingCost'), 'module implements getOrderShippingCost');
emakurer_assert(is_string($module) && false !== strpos($module, 'function getOrderShippingCostExternal'), 'module implements getOrderShippingCostExternal');
emakurer_assert(is_string($module) && false !== strpos($module, 'actionOrderStatusPostUpdate'), 'module hooks order status updates');
emakurer_assert(is_string($module) && false !== strpos($module, 'actionValidateOrder'), 'module hooks order validation');

if ($failures > 0) {
    fwrite(STDERR, "{$failures} failed\n");
    exit(1);
}

echo "All PrestaShop module tests passed\n";
