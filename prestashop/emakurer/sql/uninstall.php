<?php
/**
 * Drop the EMA Kurer order table.
 *
 * @author EMA Kurer ApS
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

return Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'emakurer_order`');
