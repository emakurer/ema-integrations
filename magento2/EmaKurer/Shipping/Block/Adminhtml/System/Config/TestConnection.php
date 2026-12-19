<?php
/**
 * Test connection button on Stores → Configuration → Sales → Delivery Methods.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Backend\Block\Widget\Button;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class TestConnection extends Field
{
    public function __construct(
        Context $context,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _getElementHtml(AbstractElement $element)
    {
        $url = $this->getUrl('emakurer/system/test');
        $button = $this->getLayout()->createBlock(Button::class)->setData([
            'id' => 'ema_kurer_test_connection',
            'label' => __('Test Connection'),
        ]);
        $html = $button->toHtml();
        $html .= '<script>
require(["jquery"], function ($) {
    $("#ema_kurer_test_connection").on("click", function () {
        var message = $("#ema_kurer_test_connection_message");
        message.text("' . $this->escapeJs((string) __('Testing…')) . '");
        $.ajax({
            url: "' . $this->escapeUrl($url) . '",
            type: "GET",
            dataType: "json",
            showLoader: true
        }).done(function (response) {
            message.text(response && response.message ? response.message : "");
            message.css("color", response && response.ok ? "#006400" : "#8a1f11");
        }).fail(function () {
            message.text("' . $this->escapeJs((string) __('The connection failed.')) . '");
            message.css("color", "#8a1f11");
        });
    });
});
</script>';
        $html .= '<p id="ema_kurer_test_connection_message" class="note"></p>';
        return $html;
    }
}
