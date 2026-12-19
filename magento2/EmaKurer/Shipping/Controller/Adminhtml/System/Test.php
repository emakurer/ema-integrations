<?php
/**
 * Admin connection test against GET /api/v1/health.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Controller\Adminhtml\System;

use EmaKurer\Shipping\Model\Service\ParcelService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;

class Test extends Action
{
    public const ADMIN_RESOURCE = 'EmaKurer_Shipping::config';

    public function __construct(
        Context $context,
        private readonly ParcelService $parcelService,
        private readonly JsonFactory $jsonFactory
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $storeId = $this->getRequest()->getParam('store');
        $store = $storeId !== null && $storeId !== '' ? (int) $storeId : null;
        $result = $this->parcelService->testConnection($store);
        $json = $this->jsonFactory->create();
        if ($result['ok']) {
            $mode = $result['test'] ? 'test' : 'live';
            return $json->setData([
                'ok' => true,
                'message' => (string) __('Connection succeeded. The API key is a %1 key.', $mode),
            ]);
        }
        return $json->setData([
            'ok' => false,
            'message' => $result['error'] !== '' ? $result['error'] : (string) __('The connection failed.'),
        ]);
    }
}
