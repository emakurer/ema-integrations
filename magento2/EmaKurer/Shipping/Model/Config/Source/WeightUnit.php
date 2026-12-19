<?php
/**
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class WeightUnit implements OptionSourceInterface
{
    /**
     * @return list<array{value:string,label:string}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'kg', 'label' => (string) __('Kilograms')],
            ['value' => 'lbs', 'label' => (string) __('Pounds')],
        ];
    }
}
