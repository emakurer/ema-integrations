<?php
/**
 * Stream the EMA Kurer label to a shop administrator.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Controller\Adminhtml\Order;

use EmaKurer\Shipping\Model\Service\ParcelService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Sales\Api\OrderRepositoryInterface;

class Label extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'EmaKurer_Shipping::label';

    public function __construct(
        Context $context,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly ParcelService $parcelService,
        private readonly RawFactory $rawFactory,
        private readonly FileFactory $fileFactory
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $orderId = (int) $this->getRequest()->getParam('order_id');
        $format = (string) $this->getRequest()->getParam('format', 'pdf');
        if ($format !== 'zpl') {
            $format = 'pdf';
        }
        try {
            $order = $this->orderRepository->get($orderId);
        } catch (\Throwable $err) {
            $this->messageManager->addErrorMessage(__('The order was not found.'));
            return $this->resultRedirectFactory->create()->setPath('sales/order/index');
        }

        $label = $this->parcelService->downloadLabel($order, $format);
        if (!$label['ok']) {
            $this->messageManager->addErrorMessage($label['error'] !== '' ? $label['error'] : __('The label could not be downloaded.'));
            return $this->resultRedirectFactory->create()->setPath('sales/order/view', ['order_id' => $orderId]);
        }

        $filename = 'ema-kurer-' . $order->getData('ema_kurer_tracking_number') . '.' . $format;
        if ($format === 'pdf') {
            return $this->fileFactory->create(
                $filename,
                $label['body'],
                DirectoryList::VAR_DIR,
                'application/pdf'
            );
        }

        $result = $this->rawFactory->create();
        $result->setHeader('Content-Type', 'text/plain; charset=utf-8', true);
        $result->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"', true);
        $result->setContents($label['body']);
        return $result;
    }
}
