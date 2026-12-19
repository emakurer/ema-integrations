<?php
/**
 * Persistence for EMA Kurer parcels keyed by PrestaShop order id.
 *
 * @author EMA Kurer ApS
 */

interface EmaKurerShipmentStore
{
    /**
     * @param int $orderId
     *
     * @return array<string,mixed>|null
     */
    public function find($orderId);

    /**
     * @param int                 $orderId
     * @param array<string,mixed> $row
     *
     * @return void
     */
    public function save($orderId, array $row);
}
