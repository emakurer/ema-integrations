<?php
/**
 * Manual parcel create from the admin order view.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Controller\Adminhtml\Order;

use EmaKurer\Shipping\Model\Service\ParcelService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Sales\Api\OrderRepositoryInterface;

class Create extends Action
{
    public const ADMIN_RESOURCE = 'Magento_Sales::sales_order';

    public function __construct(
        Context $context,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly ParcelService $parcelService
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $orderId = (int) $this->getRequest()->getParam('order_id');
        try {
            $order = $this->orderRepository->get($orderId);
        } catch (\Throwable $err) {
            $this->messageManager->addErrorMessage(__('The order was not found.'));
            return $this->resultRedirectFactory->create()->setPath('sales/order/index');
        }

        $result = $this->parcelService->ensureParcel($order);
        if ($result['ok']) {
            $this->messageManager->addSuccessMessage(__('EMA Kurer parcel %1 is ready.', $result['tracking']));
        } else {
            $this->messageManager->addErrorMessage($result['error'] !== '' ? $result['error'] : __('The EMA Kurer parcel could not be created.'));
        }
        return $this->resultRedirectFactory->create()->setPath('sales/order/view', ['order_id' => $orderId]);
    }
}
