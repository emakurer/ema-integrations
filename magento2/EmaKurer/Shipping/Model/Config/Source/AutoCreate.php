<?php
/**
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class AutoCreate implements OptionSourceInterface
{
    public const ORDER = 'order';

    public const INVOICE = 'invoice';

    public const SHIPMENT = 'shipment';

    public const NONE = 'none';

    /**
     * @return list<array{value:string,label:string}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::ORDER, 'label' => (string) __('On order')],
            ['value' => self::INVOICE, 'label' => (string) __('On invoice')],
            ['value' => self::SHIPMENT, 'label' => (string) __('On shipment')],
            ['value' => self::NONE, 'label' => (string) __('Disabled')],
        ];
    }
}
