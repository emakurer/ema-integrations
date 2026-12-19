<?php
/**
 * Idempotent parcel creation for one PrestaShop order.
 *
 * Local tracking is checked first. If the shop has no tracking yet, the API is
 * asked for the order reference, then a create is attempted. The customer API
 * returns the original parcel when the same orderReference is sent again.
 *
 * This file has no PrestaShop dependency so unit tests can load it directly.
 *
 * @author EMA Kurer ApS
 */

class EmaKurerShipment
{
    /** @var EmaKurerApiClient */
    private $client;

    /** @var EmaKurerShipmentStore */
    private $store;

    /**
     * @param EmaKurerApiClient     $client
     * @param EmaKurerShipmentStore $store
     */
    public function __construct(EmaKurerApiClient $client, EmaKurerShipmentStore $store)
    {
        $this->client = $client;
        $this->store = $store;
    }

    /**
     * @param int                 $orderId
     * @param array<string,mixed> $fields
     *
     * @return array{ok:bool,duplicate:bool,error:string,parcel:array<string,mixed>|null,record:array<string,mixed>|null}
     */
    public function ensure($orderId, array $fields)
    {
        $orderId = (int) $orderId;
        $existing = $this->store->find($orderId);
        if (is_array($existing) && '' !== trim((string) (isset($existing['tracking_number']) ? $existing['tracking_number'] : ''))) {
            return array(
                'ok' => true,
                'duplicate' => true,
                'error' => '',
                'parcel' => array(
                    'id' => isset($existing['parcel_id']) ? (string) $existing['parcel_id'] : '',
                    'trackingNumber' => (string) $existing['tracking_number'],
                    'trackingUrl' => isset($existing['tracking_url']) ? (string) $existing['tracking_url'] : '',
                ),
                'record' => $existing,
            );
        }

        $payload = EmaKurerPayload::build($fields);
        if (!EmaKurerPayload::isComplete($payload)) {
            $error = 'Ordren mangler navn, leveringsadresse eller postnummer.';
            $this->rememberError($orderId, $fields, $error);

            return array(
                'ok' => false,
                'duplicate' => false,
                'error' => $error,
                'parcel' => null,
                'record' => $this->store->find($orderId),
            );
        }
        if (!EmaKurerPayload::weightIsAllowed(isset($fields['weightKg']) ? $fields['weightKg'] : null)) {
            $error = 'EMA Kurer tager kun tørre pakker på højst 11 kg.';
            $this->rememberError($orderId, $fields, $error);

            return array(
                'ok' => false,
                'duplicate' => false,
                'error' => $error,
                'parcel' => null,
                'record' => $this->store->find($orderId),
            );
        }

        $listed = $this->client->listByOrderReference($payload['orderReference']);
        if ($listed['ok']) {
            $found = $this->firstTrackedParcel($listed['parcels']);
            if (null !== $found) {
                $record = $this->persistParcel($orderId, $fields, $found);

                return array(
                    'ok' => true,
                    'duplicate' => true,
                    'error' => '',
                    'parcel' => $found,
                    'record' => $record,
                );
            }
        }

        $created = $this->client->createShipment($payload);
        if (!$created['ok'] || !is_array($created['parcel'])) {
            $error = '' !== $created['error'] ? $created['error'] : 'Pakken kunne ikke oprettes hos EMA Kurer.';
            $this->rememberError($orderId, $fields, $error);

            return array(
                'ok' => false,
                'duplicate' => false,
                'error' => $error,
                'parcel' => null,
                'record' => $this->store->find($orderId),
            );
        }

        $record = $this->persistParcel($orderId, $fields, $created['parcel']);

        return array(
            'ok' => true,
            'duplicate' => (bool) $created['duplicate'],
            'error' => '',
            'parcel' => $created['parcel'],
            'record' => $record,
        );
    }

    /**
     * @param array<int,array<string,mixed>> $parcels
     *
     * @return array<string,mixed>|null
     */
    private function firstTrackedParcel(array $parcels)
    {
        foreach ($parcels as $parcel) {
            if (is_array($parcel) && !empty($parcel['trackingNumber'])) {
                return $parcel;
            }
        }

        return null;
    }

    /**
     * @param int                 $orderId
     * @param array<string,mixed> $fields
     * @param array<string,mixed> $parcel
     *
     * @return array<string,mixed>
     */
    private function persistParcel($orderId, array $fields, array $parcel)
    {
        $tracking = trim((string) $parcel['trackingNumber']);
        $record = array(
            'id_order' => (int) $orderId,
            'tracking_number' => $tracking,
            'tracking_url' => isset($parcel['trackingUrl']) ? (string) $parcel['trackingUrl'] : '',
            'label_url' => isset($fields['labelUrl']) ? (string) $fields['labelUrl'] : '',
            'parcel_id' => isset($parcel['id']) ? (string) $parcel['id'] : '',
            'order_reference' => isset($fields['orderReference']) ? (string) $fields['orderReference'] : '',
            'last_error' => '',
        );
        $this->store->save($orderId, $record);

        return $record;
    }

    /**
     * @param int                 $orderId
     * @param array<string,mixed> $fields
     * @param string              $error
     *
     * @return void
     */
    private function rememberError($orderId, array $fields, $error)
    {
        $existing = $this->store->find($orderId);
        $record = is_array($existing) ? $existing : array();
        $record['id_order'] = (int) $orderId;
        $record['order_reference'] = isset($fields['orderReference']) ? (string) $fields['orderReference'] : '';
        $record['last_error'] = $error;
        if (!isset($record['tracking_number'])) {
            $record['tracking_number'] = '';
        }
        $this->store->save($orderId, $record);
    }
}
