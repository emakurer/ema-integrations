<?php
/**
 * Admin order view panel for EMA Kurer tracking and labels.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Block\Adminhtml\Order\View;

use EmaKurer\Shipping\Model\Service\ParcelService;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
use Magento\Sales\Model\Order;

class Info extends Template
{
    public function __construct(
        Context $context,
        private readonly Registry $registry,
        private readonly ParcelService $parcelService,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getOrder(): ?Order
    {
        $order = $this->registry->registry('current_order');
        return $order instanceof Order ? $order : null;
    }

    public function canShow(): bool
    {
        $order = $this->getOrder();
        if ($order === null) {
            return false;
        }
        return $this->parcelService->usesMethod($order)
            || trim((string) $order->getData('ema_kurer_tracking_number')) !== '';
    }

    public function getTrackingNumber(): string
    {
        $order = $this->getOrder();
        return $order ? trim((string) $order->getData('ema_kurer_tracking_number')) : '';
    }

    public function getTrackingUrl(): string
    {
        $order = $this->getOrder();
        return $order ? trim((string) $order->getData('ema_kurer_tracking_url')) : '';
    }

    public function getStoredLabelUrl(): string
    {
        $order = $this->getOrder();
        return $order ? trim((string) $order->getData('ema_kurer_label_url')) : '';
    }

    public function getError(): string
    {
        $order = $this->getOrder();
        return $order ? trim((string) $order->getData('ema_kurer_error')) : '';
    }

    public function getCreateUrl(): string
    {
        $order = $this->getOrder();
        return $order ? $this->getUrl('emakurer/order/create', ['order_id' => $order->getId()]) : '';
    }

    public function getLabelUrl(string $format = 'pdf'): string
    {
        $order = $this->getOrder();
        if ($order === null) {
            return '';
        }
        return $this->getUrl('emakurer/order/label', [
            'order_id' => $order->getId(),
            'format' => $format === 'zpl' ? 'zpl' : 'pdf',
        ]);
    }
}
