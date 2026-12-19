<?php
/**
 * In-memory shipment store for unit tests.
 *
 * @author EMA Kurer ApS
 */

class EmaKurerMemoryStore implements EmaKurerShipmentStore
{
    /** @var array<int,array<string,mixed>> */
    private $rows = array();

    /**
     * {@inheritdoc}
     */
    public function find($orderId)
    {
        $id = (int) $orderId;

        return isset($this->rows[$id]) ? $this->rows[$id] : null;
    }

    /**
     * {@inheritdoc}
     */
    public function save($orderId, array $row)
    {
        $this->rows[(int) $orderId] = $row;
    }
}
