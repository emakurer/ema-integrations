<?php
/**
 * PrestaShop table store for EMA Kurer parcels.
 *
 * @author EMA Kurer ApS
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class EmaKurerPrestaShopStore implements EmaKurerShipmentStore
{
    /**
     * {@inheritdoc}
     */
    public function find($orderId)
    {
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'emakurer_order` WHERE `id_order` = ' . (int) $orderId
        );

        return is_array($row) ? $row : null;
    }

    /**
     * {@inheritdoc}
     */
    public function save($orderId, array $row)
    {
        $now = date('Y-m-d H:i:s');
        $existing = $this->find($orderId);
        $data = array(
            'id_order' => (int) $orderId,
            'id_shop' => isset($row['id_shop']) ? (int) $row['id_shop'] : (int) Context::getContext()->shop->id,
            'tracking_number' => pSQL(isset($row['tracking_number']) ? (string) $row['tracking_number'] : ''),
            'tracking_url' => pSQL(isset($row['tracking_url']) ? (string) $row['tracking_url'] : ''),
            'label_url' => pSQL(isset($row['label_url']) ? (string) $row['label_url'] : ''),
            'parcel_id' => pSQL(isset($row['parcel_id']) ? (string) $row['parcel_id'] : ''),
            'order_reference' => pSQL(isset($row['order_reference']) ? (string) $row['order_reference'] : ''),
            'last_error' => pSQL(isset($row['last_error']) ? (string) $row['last_error'] : '', true),
            'date_upd' => $now,
        );

        if (is_array($existing)) {
            Db::getInstance()->update('emakurer_order', $data, '`id_order` = ' . (int) $orderId);

            return;
        }

        $data['date_add'] = $now;
        Db::getInstance()->insert('emakurer_order', $data);
    }
}
