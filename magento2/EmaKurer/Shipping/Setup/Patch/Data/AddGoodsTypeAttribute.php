<?php
/**
 * Product attribute used to keep chilled and frozen goods off evening delivery.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Setup\Patch\Data;

use EmaKurer\Shipping\Lib\Goods;
use EmaKurer\Shipping\Model\Config\Source\GoodsType;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class AddGoodsTypeAttribute implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory
    ) {
    }

    public function apply(): self
    {
        $this->moduleDataSetup->getConnection()->startSetup();
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
        $eavSetup->addAttribute(
            Product::ENTITY,
            Goods::ATTRIBUTE_CODE,
            [
                'type' => 'varchar',
                'label' => 'EMA Kurer Goods Type',
                'input' => 'select',
                'source' => GoodsType::class,
                'required' => false,
                'user_defined' => true,
                'default' => Goods::DRY,
                'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                'visible' => true,
                'searchable' => false,
                'filterable' => false,
                'comparable' => false,
                'visible_on_front' => false,
                'used_in_product_listing' => true,
                'unique' => false,
                'group' => 'General',
            ]
        );
        $this->moduleDataSetup->getConnection()->endSetup();
        return $this;
    }

    /**
     * @return list<string>
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function getAliases(): array
    {
        return [];
    }
}
