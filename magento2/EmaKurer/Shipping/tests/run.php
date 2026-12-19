<?php
/**
 * Unit tests for the Magento 2 EMA Kurer module.
 *
 * These tests load the framework-agnostic Lib classes only. Magento is not required.
 *
 * Run: php tests/run.php
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/FakeHttpClient.php';

use EmaKurer\Shipping\Lib\ApiClient;
use EmaKurer\Shipping\Lib\ApiException;
use EmaKurer\Shipping\Lib\Coverage;
use EmaKurer\Shipping\Lib\Cutoff;
use EmaKurer\Shipping\Lib\Goods;
use EmaKurer\Shipping\Lib\HttpResponse;
use EmaKurer\Shipping\Lib\Idempotency;
use EmaKurer\Shipping\Lib\Payload;
use EmaKurer\Shipping\Lib\Price;
use EmaKurer\Shipping\Lib\Rating;
use EmaKurer\Shipping\Test\FakeHttpClient;

$failures = 0;

function ema_assert(bool $condition, string $message): void
{
    global $failures;
    if ($condition) {
        echo "ok  {$message}\n";
        return;
    }
    $failures++;
    fwrite(STDERR, "FAIL {$message}\n");
}

$cph = new DateTimeZone('Europe/Copenhagen');
$before = new DateTimeImmutable('2026-12-08 14:59:00', $cph);
$at = new DateTimeImmutable('2026-12-08 15:00:00', $cph);
$after = new DateTimeImmutable('2026-12-08 15:01:00', $cph);

ema_assert(Cutoff::normalize('9:05') === '09:05', 'cutoff pads hours');
ema_assert(Cutoff::normalize('25:00') === '15:00', 'invalid cutoff falls back to 15:00');
ema_assert(Cutoff::isBefore('15:00', $before), '14:59 is before 15:00');
ema_assert(!Cutoff::isBefore('15:00', $at), '15:00 is not before cut-off');
ema_assert(!Cutoff::isBefore('15:00', $after), '15:01 is after cut-off');

$utcStillOpen = new DateTimeImmutable('2026-12-08 13:59:00', new DateTimeZone('UTC'));
$utcClosed = new DateTimeImmutable('2026-12-08 14:00:00', new DateTimeZone('UTC'));
ema_assert(Cutoff::isBefore('15:00', $utcStillOpen), 'UTC converts to Copenhagen before cut-off');
ema_assert(!Cutoff::isBefore('15:00', $utcClosed), 'UTC converts to Copenhagen at cut-off');

$open = ['2100', 'DK-4600', '3699', '4000', '4780', '4793', '1000'];
foreach ($open as $postcode) {
    ema_assert(Coverage::offersEveningDelivery('DK', $postcode), "{$postcode} is offered");
}

$closed = ['3700', '3760', '3800', '3900', '4244', '4245', '4305', '4592', '4800', '5000', '8000', '0999', ''];
foreach ($closed as $postcode) {
    ema_assert(!Coverage::offersEveningDelivery('DK', $postcode), "'{$postcode}' is not Zealand evening delivery");
}

ema_assert(!Coverage::offersEveningDelivery('SE', '2100'), 'Sweden is excluded');
ema_assert(Coverage::offersEveningDelivery('DK', '2100'), 'Zealand after cut-off is still a covered postcode');
ema_assert(Coverage::normalizePostcode(' dk 2100 ') === 2100, 'postcode prefix and spaces are ignored');
ema_assert(Coverage::isDenmark('DNK') && Coverage::isDenmark('Danmark'), 'Denmark aliases are accepted');

ema_assert(
    Cutoff::deliveryDay('15:00', $before)->format('Y-m-d') === '2026-12-08',
    'weekday before cut-off delivers the same evening'
);
ema_assert(
    Cutoff::checkoutLabel('15:00', $before) === 'EMA Kurer – levering i aften',
    'weekday before cut-off says levering i aften'
);
ema_assert(
    Cutoff::deliveryDay('15:00', $after)->format('Y-m-d') === '2026-12-09',
    'weekday after cut-off moves to the next weekday'
);
ema_assert(
    Cutoff::checkoutLabel('15:00', $after) === 'EMA Kurer – levering onsdag aften',
    'weekday after cut-off names the next weekday evening'
);
ema_assert(
    Cutoff::deliverySentence('15:00', $after) === 'Levering onsdag aften kl. 18:15–22:30.',
    'after cut-off delivery sentence names Wednesday evening'
);

$friday = new DateTimeImmutable('2026-12-11 14:59:00', $cph);
$fridayLate = new DateTimeImmutable('2026-12-11 15:01:00', $cph);
$saturday = new DateTimeImmutable('2026-12-19 10:23:00', $cph);
$sunday = new DateTimeImmutable('2026-12-20 10:00:00', $cph);
ema_assert(Cutoff::isWeekday($friday), 'Friday is a delivery day');
ema_assert(!Cutoff::isWeekday($saturday), 'Saturday is not a delivery day');
ema_assert(!Cutoff::isWeekday($sunday), 'Sunday is not a delivery day');
ema_assert(
    Cutoff::checkoutLabel('15:00', $friday) === 'EMA Kurer – levering i aften',
    'Friday before cut-off says levering i aften'
);
ema_assert(
    Cutoff::deliveryDay('15:00', $fridayLate)->format('Y-m-d') === '2026-12-14',
    'Friday after cut-off delivers Monday'
);
ema_assert(
    Cutoff::checkoutLabel('15:00', $saturday) === 'EMA Kurer – levering mandag aften',
    'Saturday checkout says mandag aften'
);
ema_assert(
    Cutoff::deliverySentence('15:00', $saturday) === 'Levering mandag aften kl. 18:15–22:30.',
    'Saturday delivery sentence says mandag aften'
);
ema_assert(
    Cutoff::checkoutLabel('15:00', $sunday, 'en') === 'EMA Kurer – delivery Monday evening',
    'English Sunday checkout names Monday evening'
);

ema_assert(Price::parse('49') === '49.00', 'integer price');
ema_assert(Price::parse('49,50') === '49.50', 'Danish decimal comma');
ema_assert(Price::parse('0') === '0.00', 'free shipping is explicit zero');
ema_assert(Price::parse('') === null, 'empty price is not configured');
ema_assert(Price::parse('-5') === null, 'negative price is rejected');

$payload = Payload::build([
    'orderReference' => ' MG-100000123 ',
    'recipientName' => 'Anna Jensen',
    'recipientPhone' => '+4522334455',
    'recipientEmail' => 'anna@example.dk',
    'recipientCompany' => 'Butik ApS',
    'deliveryAddress' => 'Diget 5',
    'deliveryAddress2' => '2. tv',
    'deliveryCity' => 'Køge',
    'deliveryPostal' => '4600',
    'weightKg' => '1.25',
]);
ema_assert($payload['orderReference'] === 'MG-100000123', 'order reference is trimmed');
ema_assert($payload['serviceType'] === 'SAME_DAY_EVENING', 'service is evening delivery');
ema_assert($payload['source'] === 'api_v1', 'source is api_v1');
ema_assert($payload['weightKg'] === 1.25, 'weight is kept when it is within 11 kg');
ema_assert($payload['deliveryAddress2'] === '2. tv', 'floor is sent as deliveryAddress2');
ema_assert(Payload::isComplete($payload), 'required payload fields are present');
ema_assert(Payload::orderReference('100000123') === 'MG-100000123', 'Magento increment id is prefixed');

$heavy = Payload::build([
    'orderReference' => 'MG-9',
    'recipientName' => 'Anna',
    'deliveryAddress' => 'Diget 5',
    'deliveryCity' => 'Køge',
    'deliveryPostal' => '4600',
    'weightKg' => 12,
]);
ema_assert(!isset($heavy['weightKg']), 'weight above 11 kg is omitted');
ema_assert(!isset($heavy['recipientPhone']), 'empty phone is omitted');
ema_assert(Payload::weightIsAllowed(11), '11 kg is allowed');
ema_assert(!Payload::weightIsAllowed(11.01), 'over 11 kg is refused');
ema_assert(Payload::toKilograms(2.2, 'lbs') === 0.998, 'pounds convert to kilograms');

ema_assert(Goods::cartIsDry(['', 'dry', 'Dry / standard']), 'empty and dry goods stay eligible');
ema_assert(!Goods::cartIsDry(['dry', 'chilled']), 'chilled goods are refused');
ema_assert(!Goods::cartIsDry(['Frozen']), 'frozen goods are refused');
ema_assert(Goods::normalize('køl') === Goods::CHILLED, 'Danish chilled alias is recognised');

$rated = Rating::rateDestination('DK', '4600', '49,00', '15:00', $before, 2.0, 'DKK', ['dry'], 'da');
ema_assert($rated['success'] === true, 'Zealand dry cart is rated');
ema_assert($rated['price'] === 49.0, 'rated price is the merchant DKK amount');
ema_assert(str_contains($rated['method_description'], '18:15–22:30'), 'rate description names the evening window');

$aarhus = Rating::rateDestination('DK', '8000', 49, '15:00', $before, 1, 'DKK', [], 'en');
ema_assert($aarhus['success'] === false && str_contains($aarhus['error_message'], 'Zealand'), 'Aarhus is refused');
$euro = Rating::rateDestination('DK', '2100', 49, '15:00', $before, 1, 'EUR', [], 'en');
ema_assert($euro['success'] === false, 'foreign currency is refused');
$chilled = Rating::rateDestination('DK', '2100', 49, '15:00', $before, 1, 'DKK', ['chilled'], 'en');
ema_assert($chilled['success'] === false && str_contains($chilled['error_message'], 'Chilled'), 'chilled cart is refused');
$weekend = Rating::rateDestination('DK', '2100', 49, '15:00', $saturday, 1, 'DKK', [], 'da');
ema_assert($weekend['success'] === true, 'Saturday checkout still offers EMA Kurer');
ema_assert($weekend['method_title'] === 'EMA Kurer – levering mandag aften', 'Saturday title names Monday evening');

ema_assert(ApiClient::normalizeBaseUrl('https://api.emakurer.dk/api/v1/') === 'https://api.emakurer.dk', 'base URL strips /api/v1');
ema_assert(ApiClient::normalizeBaseUrl('') === 'https://api.emakurer.dk', 'empty base URL uses the default host');
ema_assert(ApiClient::redactSecret('key=abc', 'abc') === 'key=***', 'API key is redacted');

$healthClientHttp = new FakeHttpClient(static function (string $method, string $url, array $headers): HttpResponse {
    ema_assert($method === 'GET', 'health uses GET');
    ema_assert($url === 'https://api.emakurer.dk/api/v1/health', 'health hits /api/v1/health');
    ema_assert(($headers['X-EMA-API-Key'] ?? '') === 'ema_test_secret', 'health sends X-EMA-API-Key');
    return new HttpResponse(200, json_encode(['ok' => true, 'version' => 'v1', 'feature' => 'CUSTOMER_API_V1', 'test' => true], JSON_THROW_ON_ERROR), 'application/json');
});
$health = (new ApiClient('ema_test_secret', 'https://api.emakurer.dk', $healthClientHttp))->health();
ema_assert($health['ok'] === true && $health['test'] === true, 'health reports a test key');

$createHttp = new FakeHttpClient(static function (string $method, string $url, array $headers, ?string $body): HttpResponse {
    if (str_ends_with($url, '/parcels') && $method === 'POST') {
        $decoded = json_decode((string) $body, true);
        ema_assert(is_array($decoded) && ($decoded['serviceType'] ?? '') === 'SAME_DAY_EVENING', 'create body uses SAME_DAY_EVENING');
        ema_assert(($decoded['source'] ?? '') === 'api_v1', 'create body uses source api_v1');
        ema_assert(($headers['Content-Type'] ?? '') === 'application/json', 'create sends JSON content type');
        return new HttpResponse(201, json_encode([
            'parcel' => [
                'id' => 'p1',
                'trackingNumber' => 'EMA261208A1B2C3',
                'status' => 'CREATED',
                'trackingUrl' => 'https://portal.emakurer.dk/track/tok',
            ],
        ], JSON_THROW_ON_ERROR), 'application/json');
    }
    if (str_ends_with($url, '/label.pdf')) {
        return new HttpResponse(200, '%PDF-label', 'application/pdf');
    }
    throw new RuntimeException('unexpected ' . $url);
});
$createClient = new ApiClient('ema_live_secret', 'https://api.emakurer.dk/api/v1', $createHttp);
$created = $createClient->createShipment($payload);
ema_assert($created['parcel']['trackingNumber'] === 'EMA261208A1B2C3', 'create returns the tracking number');
ema_assert($created['duplicate'] === false, 'first create is not a duplicate');
$label = $createClient->label('EMA261208A1B2C3', 'pdf');
ema_assert(str_starts_with($label['body'], '%PDF'), 'PDF label body is returned');
ema_assert(
    $createClient->labelUrl('EMA261208A1B2C3') === 'https://api.emakurer.dk/api/v1/parcels/EMA261208A1B2C3/label.pdf',
    'label URL uses the customer API path'
);

$duplicateHttp = new FakeHttpClient(static function (): HttpResponse {
    return new HttpResponse(200, json_encode([
        'duplicate' => true,
        'parcel' => ['id' => 'p1', 'trackingNumber' => 'EMA1'],
    ], JSON_THROW_ON_ERROR), 'application/json');
});
$duplicate = (new ApiClient('ema_live_secret', ApiClient::DEFAULT_BASE_URL, $duplicateHttp))->createShipment(['orderReference' => 'MG-1']);
ema_assert($duplicate['duplicate'] === true, 'repeat orderReference is treated as a duplicate');
ema_assert($duplicate['parcel']['trackingNumber'] === 'EMA1', 'duplicate response keeps the original tracking number');

$secret = 'ema_live_super_secret_key';
$errorHttp = new FakeHttpClient(static function () use ($secret): HttpResponse {
    return new HttpResponse(401, json_encode(['error' => 'bad key ' . $secret, 'code' => 'INVALID_API_KEY'], JSON_THROW_ON_ERROR), 'application/json');
});
try {
    (new ApiClient($secret, ApiClient::DEFAULT_BASE_URL, $errorHttp))->health();
    ema_assert(false, 'invalid key throws');
} catch (ApiException $err) {
    ema_assert(!str_contains($err->getMessage(), $secret), 'error text never includes the API key');
    ema_assert($err->status === 401, 'invalid key keeps HTTP 401');
}

$coverageHttp = new FakeHttpClient(static function (): HttpResponse {
    return new HttpResponse(422, json_encode([
        'error' => 'Postnummeret er uden for EMA Kurers område på Sjælland',
        'code' => 'OUTSIDE_COVERAGE',
    ], JSON_THROW_ON_ERROR), 'application/json');
});
try {
    (new ApiClient('ema_live_x', ApiClient::DEFAULT_BASE_URL, $coverageHttp))->createShipment($payload);
    ema_assert(false, 'outside coverage throws');
} catch (ApiException $err) {
    ema_assert($err->errorCode === 'OUTSIDE_COVERAGE', 'outside coverage keeps the API code');
}

ema_assert(Idempotency::alreadyCreated('EMA1'), 'stored tracking skips a second create');
ema_assert(!Idempotency::alreadyCreated(''), 'empty tracking still creates');
ema_assert(Idempotency::decide('EMA1', 'MG-1')['create'] === false, 'local tracking is idempotent');
ema_assert(Idempotency::decide('', 'MG-1')['create'] === true, 'missing local tracking creates');
ema_assert(Idempotency::decide('', '')['reason'] === 'missing_reference', 'missing order reference does not create');
ema_assert(Idempotency::isDuplicateResponse(['duplicate' => true]), 'duplicate flag is recognised');
ema_assert(Idempotency::trackingFromParcel(['trackingNumber' => ' EMA9 ']) === 'EMA9', 'tracking number is trimmed');

$root = dirname(__DIR__);
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if (!$file->isFile()) {
        continue;
    }
    $relative = substr($file->getPathname(), strlen($root) + 1);
    $normalized = str_replace('\\', '/', $relative);
    $contents = (string) file_get_contents($file->getPathname());
    $lower = strtolower($contents);
    ema_assert(!str_contains($lower, 'b' . 'urd'), "{$normalized} omits a forbidden brand token");
    ema_assert(!str_contains($lower, 'f' . 'irat'), "{$normalized} omits a personal name");
    ema_assert(!preg_match('/ema_live_[a-f0-9]{16,}/i', $contents), "{$normalized} has no live API key");
    if (str_ends_with($normalized, '.php') && !str_starts_with($normalized, 'tests/')) {
        ema_assert(str_starts_with($contents, "<?php\n"), "{$normalized} uses a full PHP open tag");
        ema_assert(!preg_match('/\beval\s*\(/', $contents), "{$normalized} does not call eval");
    }
}

$readme = (string) file_get_contents($root . '/README.md');
ema_assert(str_contains($readme, 'bin/magento setup:upgrade'), 'README documents setup:upgrade');
ema_assert(str_contains($readme, 'Composer installation'), 'README has an English install section');
ema_assert(str_contains($readme, 'Installation med Composer'), 'README has a Danish install section');
ema_assert(str_contains($readme, '18:15–22:30'), 'README names the evening window');
ema_assert(str_contains($readme, 'dry parcels only') || str_contains($readme, 'standard dry parcels only'), 'README states dry-parcel scope');
ema_assert(!str_contains(strtolower($readme), 'b' . 'urd'), 'README omits a forbidden brand token');

$composer = json_decode((string) file_get_contents($root . '/composer.json'), true);
ema_assert(is_array($composer) && ($composer['name'] ?? '') === 'emakurer/module-shipping', 'composer package name is emakurer/module-shipping');
ema_assert(($composer['authors'][0]['name'] ?? '') === 'EMA Kurer ApS', 'composer author is EMA Kurer ApS');

if ($failures > 0) {
    fwrite(STDERR, "{$failures} failed\n");
    exit(1);
}

echo "All Magento module tests passed\n";
