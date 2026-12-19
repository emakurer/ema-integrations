<?php
/**
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Observer;

use EmaKurer\Shipping\Model\Config\Source\AutoCreate;
use EmaKurer\Shipping\Model\Service\ParcelService;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order\Shipment;

class CreateParcelOnShipment implements ObserverInterface
{
    public function __construct(private readonly ParcelService $parcelService)
    {
    }

    public function execute(Observer $observer): void
    {
        $shipment = $observer->getEvent()->getShipment();
        if (!$shipment instanceof Shipment) {
            return;
        }
        $order = $shipment->getOrder();
        if (!$order instanceof OrderInterface) {
            return;
        }
        if ($this->parcelService->shouldAutoCreate($order, AutoCreate::SHIPMENT)) {
            $this->parcelService->ensureParcel($order);
        }
        $this->parcelService->attachTrackingToShipment($shipment);
    }
}
