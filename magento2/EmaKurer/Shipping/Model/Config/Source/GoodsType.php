<?php
/**
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Model\Config\Source;

use EmaKurer\Shipping\Lib\Goods;
use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;

class GoodsType extends AbstractSource
{
    /**
     * @return list<array{value:string,label:string}>
     */
    public function getAllOptions(): array
    {
        if ($this->_options === null) {
            $this->_options = [
                ['value' => Goods::DRY, 'label' => (string) __('Dry / standard')],
                ['value' => Goods::CHILLED, 'label' => (string) __('Chilled')],
                ['value' => Goods::FROZEN, 'label' => (string) __('Frozen')],
            ];
        }
        return $this->_options;
    }
}
