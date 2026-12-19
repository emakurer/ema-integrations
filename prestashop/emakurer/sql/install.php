<?php
/**
 * Create the EMA Kurer order table.
 *
 * @author EMA Kurer ApS
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

$sql = array();

$sql[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'emakurer_order` (
    `id_emakurer_order` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_order` INT UNSIGNED NOT NULL,
    `id_shop` INT UNSIGNED NOT NULL DEFAULT 1,
    `tracking_number` VARCHAR(64) NOT NULL DEFAULT \'\',
    `tracking_url` VARCHAR(255) NOT NULL DEFAULT \'\',
    `label_url` VARCHAR(255) NOT NULL DEFAULT \'\',
    `parcel_id` VARCHAR(64) NOT NULL DEFAULT \'\',
    `order_reference` VARCHAR(64) NOT NULL DEFAULT \'\',
    `last_error` TEXT NULL,
    `date_add` DATETIME NOT NULL,
    `date_upd` DATETIME NOT NULL,
    PRIMARY KEY (`id_emakurer_order`),
    UNIQUE KEY `uniq_emakurer_order` (`id_order`)
) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;';

foreach ($sql as $query) {
    if (!Db::getInstance()->execute($query)) {
        return false;
    }
}

return true;
