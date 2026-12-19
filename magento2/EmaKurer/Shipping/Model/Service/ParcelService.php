<?php
/**
 * Create the EMA Kurer parcel, store tracking on the order, and attach it to shipments.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Model\Service;

use EmaKurer\Shipping\Lib\ApiClient;
use EmaKurer\Shipping\Lib\ApiException;
use EmaKurer\Shipping\Lib\Coverage;
use EmaKurer\Shipping\Lib\Goods;
use EmaKurer\Shipping\Lib\HttpClientInterface;
use EmaKurer\Shipping\Lib\Idempotency;
use EmaKurer\Shipping\Lib\Payload;
use EmaKurer\Shipping\Model\Config;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Shipment;
use Magento\Sales\Model\Order\Shipment\TrackFactory;

class ParcelService
{
    public function __construct(
        private readonly Config $config,
        private readonly HttpClientInterface $http,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly TrackFactory $trackFactory,
        private readonly DebugLogger $debugLogger
    ) {
    }

    public function usesMethod(OrderInterface $order): bool
    {
        $method = (string) $order->getShippingMethod();
        return $method === Config::CARRIER_CODE . '_' . Config::METHOD_CODE;
    }

    public function shouldAutoCreate(OrderInterface $order, string $trigger): bool
    {
        $storeId = $order->getStoreId() !== null ? (int) $order->getStoreId() : null;
        return $this->usesMethod($order) && $this->config->autoCreate($storeId) === $trigger;
    }

    /**
     * Create the parcel when it does not exist yet. Safe to call more than once.
     *
     * @return array{ok:bool,tracking:string,duplicate:bool,error:string}
     */
    public function ensureParcel(OrderInterface $order): array
    {
        $storeId = $order->getStoreId() !== null ? (int) $order->getStoreId() : null;
        $existing = trim((string) $order->getData('ema_kurer_tracking_number'));
        $reference = Payload::orderReference((string) $order->getIncrementId());
        $decision = Idempotency::decide($existing, $reference);
        if (!$decision['create']) {
            if ($decision['reason'] === 'local_tracking') {
                $this->attachTrackingToShipments($order, $existing);
                return ['ok' => true, 'tracking' => $existing, 'duplicate' => true, 'error' => ''];
            }
            return ['ok' => false, 'tracking' => '', 'duplicate' => false, 'error' => 'Order reference is missing.'];
        }

        if (!$this->usesMethod($order)) {
            return ['ok' => false, 'tracking' => '', 'duplicate' => false, 'error' => 'Order does not use EMA Kurer.'];
        }

        $fields = $this->fieldsFromOrder($order);
        if ($fields === null) {
            $message = 'The order is missing a name, street or postcode.';
            $this->rememberError($order, $message);
            return ['ok' => false, 'tracking' => '', 'duplicate' => false, 'error' => $message];
        }

        if (!Coverage::offersEveningDelivery('DK', $fields['deliveryPostal'])) {
            $message = 'EMA Kurer evening delivery covers Zealand only.';
            $this->rememberError($order, $message);
            return ['ok' => false, 'tracking' => '', 'duplicate' => false, 'error' => $message];
        }

        if (!Goods::cartIsDry($this->goodsTypes($order))) {
            $message = 'EMA Kurer evening delivery accepts standard dry parcels only.';
            $this->rememberError($order, $message);
            return ['ok' => false, 'tracking' => '', 'duplicate' => false, 'error' => $message];
        }

        $payload = Payload::build($fields);
        if (!Payload::isComplete($payload)) {
            $message = 'The order is missing a name, street or postcode.';
            $this->rememberError($order, $message);
            return ['ok' => false, 'tracking' => '', 'duplicate' => false, 'error' => $message];
        }
        if (!Payload::weightIsAllowed($fields['weightKg'] ?? null)) {
            $message = 'EMA Kurer accepts dry parcels of at most 11 kg.';
            $this->rememberError($order, $message);
            return ['ok' => false, 'tracking' => '', 'duplicate' => false, 'error' => $message];
        }

        try {
            $created = $this->client($storeId)->createShipment($payload);
        } catch (ApiException $err) {
            $message = ApiClient::redactSecret($err->getMessage(), $this->config->apiKey($storeId));
            $this->debugLogger->warning('EMA Kurer parcel create failed', [
                'order' => $order->getIncrementId(),
                'status' => $err->status,
                'code' => $err->errorCode,
                'error' => $message,
            ], $storeId);
            $this->rememberError($order, $message);
            return ['ok' => false, 'tracking' => '', 'duplicate' => false, 'error' => $message];
        }

        $parcel = $created['parcel'];
        $tracking = Idempotency::trackingFromParcel($parcel);
        $trackingUrl = trim((string) ($parcel['trackingUrl'] ?? ''));
        $parcelId = trim((string) ($parcel['id'] ?? ''));
        $labelUrl = $this->client($storeId)->labelUrl($tracking, 'pdf');

        $order->setData('ema_kurer_tracking_number', $tracking);
        $order->setData('ema_kurer_tracking_url', $trackingUrl);
        $order->setData('ema_kurer_label_url', $labelUrl);
        $order->setData('ema_kurer_parcel_id', $parcelId);
        $order->setData('ema_kurer_error', null);
        if ($order instanceof Order) {
            $order->addCommentToStatusHistory(
                $created['duplicate']
                    ? (string) __('EMA Kurer parcel %1 already existed for this order.', $tracking)
                    : (string) __('EMA Kurer parcel %1 created.', $tracking)
            );
        }
        $this->orderRepository->save($order);
        $this->attachTrackingToShipments($order, $tracking);
        $this->debugLogger->debug('EMA Kurer parcel stored', [
            'order' => $order->getIncrementId(),
            'tracking' => $tracking,
            'duplicate' => $created['duplicate'] ? '1' : '0',
        ], $storeId);

        return [
            'ok' => true,
            'tracking' => $tracking,
            'duplicate' => $created['duplicate'],
            'error' => '',
        ];
    }

    public function attachTrackingToShipment(Shipment $shipment): void
    {
        $order = $shipment->getOrder();
        if (!$order instanceof OrderInterface) {
            return;
        }
        $tracking = trim((string) $order->getData('ema_kurer_tracking_number'));
        if ($tracking === '') {
            return;
        }
        $this->addTrack($shipment, $tracking);
    }

    /**
     * @return array{ok:bool,status:int,body:string,content_type:string,error:string}
     */
    public function downloadLabel(OrderInterface $order, string $format = 'pdf'): array
    {
        $storeId = $order->getStoreId() !== null ? (int) $order->getStoreId() : null;
        $tracking = trim((string) $order->getData('ema_kurer_tracking_number'));
        if ($tracking === '') {
            return ['ok' => false, 'status' => 0, 'body' => '', 'content_type' => '', 'error' => 'The order has no EMA Kurer parcel yet.'];
        }
        try {
            $label = $this->client($storeId)->label($tracking, $format);
            return [
                'ok' => true,
                'status' => $label['status'],
                'body' => $label['body'],
                'content_type' => $label['content_type'],
                'error' => '',
            ];
        } catch (ApiException $err) {
            return [
                'ok' => false,
                'status' => $err->status,
                'body' => '',
                'content_type' => '',
                'error' => ApiClient::redactSecret($err->getMessage(), $this->config->apiKey($storeId)),
            ];
        }
    }

    /**
     * @return array{ok:bool,test:bool,error:string}
     */
    public function testConnection(?int $storeId = null): array
    {
        try {
            $health = $this->client($storeId)->health();
            return ['ok' => true, 'test' => $health['test'], 'error' => ''];
        } catch (ApiException $err) {
            return [
                'ok' => false,
                'test' => false,
                'error' => ApiClient::redactSecret($err->getMessage(), $this->config->apiKey($storeId)),
            ];
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fieldsFromOrder(OrderInterface $order): ?array
    {
        $address = $order->getShippingAddress() ?: $order->getBillingAddress();
        if ($address === null) {
            return null;
        }
        $street = $address->getStreet();
        $line1 = '';
        $line2 = '';
        if (is_array($street)) {
            $line1 = trim((string) ($street[0] ?? ''));
            $line2 = trim((string) ($street[1] ?? ''));
            if (isset($street[2]) && trim((string) $street[2]) !== '') {
                $line2 = trim($line2 . ' ' . $street[2]);
            }
        } else {
            $line1 = trim((string) $street);
        }
        $name = trim((string) $address->getFirstname() . ' ' . (string) $address->getLastname());
        $postal = trim((string) $address->getPostcode());
        if ($name === '' || $line1 === '' || $postal === '') {
            return null;
        }

        $weightKg = Payload::toKilograms(
            $order->getWeight(),
            $this->config->weightUnit($order->getStoreId() !== null ? (int) $order->getStoreId() : null)
        );

        return [
            'orderReference' => Payload::orderReference((string) $order->getIncrementId()),
            'recipientName' => $name,
            'recipientPhone' => (string) $address->getTelephone(),
            'recipientEmail' => (string) ($order->getCustomerEmail() ?: $address->getEmail()),
            'recipientCompany' => (string) $address->getCompany(),
            'deliveryAddress' => $line1,
            'deliveryAddress2' => $line2,
            'deliveryCity' => (string) $address->getCity(),
            'deliveryPostal' => $postal,
            'weightKg' => $weightKg > 0 ? $weightKg : null,
        ];
    }

    private function client(?int $storeId): ApiClient
    {
        $key = $this->config->apiKey($storeId);
        if ($key === '') {
            throw new ApiException('EMA Kurer API key is missing.', 401, 'MISSING_API_KEY');
        }
        return new ApiClient($key, $this->config->apiBaseUrl($storeId), $this->http);
    }

    private function rememberError(OrderInterface $order, string $message): void
    {
        $order->setData('ema_kurer_error', $message);
        if ($order instanceof Order) {
            $order->addCommentToStatusHistory((string) __('EMA Kurer: %1', $message));
        }
        try {
            $this->orderRepository->save($order);
        } catch (LocalizedException $err) {
            $this->debugLogger->warning('EMA Kurer could not save the order error', [
                'error' => $err->getMessage(),
            ], $order->getStoreId() !== null ? (int) $order->getStoreId() : null);
        }
    }

    private function attachTrackingToShipments(OrderInterface $order, string $tracking): void
    {
        if (!$order instanceof Order) {
            return;
        }
        foreach ($order->getShipmentsCollection() as $shipment) {
            if ($shipment instanceof Shipment) {
                $this->addTrack($shipment, $tracking);
            }
        }
    }

    private function addTrack(Shipment $shipment, string $tracking): void
    {
        foreach ($shipment->getAllTracks() as $track) {
            if ((string) $track->getNumber() === $tracking) {
                return;
            }
        }
        $track = $this->trackFactory->create();
        $track->setNumber($tracking);
        $track->setCarrierCode(Config::CARRIER_CODE);
        $track->setTitle('EMA Kurer');
        $shipment->addTrack($track);
        $shipment->save();
    }

    /**
     * @return list<string>
     */
    private function goodsTypes(OrderInterface $order): array
    {
        $types = [];
        foreach ($order->getAllItems() as $item) {
            if (method_exists($item, 'getParentItem') && $item->getParentItem()) {
                continue;
            }
            $product = method_exists($item, 'getProduct') ? $item->getProduct() : null;
            $raw = '';
            if (is_object($product) && method_exists($product, 'getAttributeText')) {
                $text = $product->getAttributeText(Goods::ATTRIBUTE_CODE);
                $raw = is_array($text) ? implode(' ', $text) : (string) $text;
            }
            if ($raw === '' && is_object($product) && method_exists($product, 'getData')) {
                $raw = (string) $product->getData(Goods::ATTRIBUTE_CODE);
            }
            $types[] = $raw;
        }
        return $types;
    }
}
