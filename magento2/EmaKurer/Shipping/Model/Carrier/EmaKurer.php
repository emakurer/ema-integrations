<?php
/**
 * Magento shipping carrier for EMA Kurer evening delivery.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Model\Carrier;

use DateTimeImmutable;
use DateTimeZone;
use EmaKurer\Shipping\Lib\Cutoff;
use EmaKurer\Shipping\Lib\Goods;
use EmaKurer\Shipping\Lib\Payload;
use EmaKurer\Shipping\Lib\Rating;
use EmaKurer\Shipping\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Shipping\Model\Carrier\AbstractCarrier;
use Magento\Shipping\Model\Carrier\CarrierInterface;
use Magento\Shipping\Model\Rate\ResultFactory;
use Psr\Log\LoggerInterface;

class EmaKurer extends AbstractCarrier implements CarrierInterface
{
    protected $_code = Config::CARRIER_CODE;

    protected $_isFixed = true;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ErrorFactory $rateErrorFactory,
        LoggerInterface $logger,
        private readonly ResultFactory $rateResultFactory,
        private readonly MethodFactory $rateMethodFactory,
        private readonly Config $emaConfig,
        private readonly ResolverInterface $localeResolver,
        array $data = []
    ) {
        parent::__construct($scopeConfig, $rateErrorFactory, $logger, $data);
    }

    /**
     * @return \Magento\Shipping\Model\Rate\Result|bool
     */
    public function collectRates(RateRequest $request)
    {
        if (!$this->getConfigFlag('active')) {
            return false;
        }

        $storeId = $request->getStoreId() !== null ? (int) $request->getStoreId() : null;
        if (!$this->emaConfig->isReady($storeId)) {
            return $this->notApplicable($request, (string) __('EMA Kurer is not configured. Enter the API key and shipping price.'));
        }

        $now = new DateTimeImmutable('now', new DateTimeZone(Cutoff::TIMEZONE));
        $weightKg = Payload::toKilograms($request->getPackageWeight(), $this->emaConfig->weightUnit($storeId));
        $rated = Rating::rateDestination(
            $request->getDestCountryId(),
            $request->getDestPostcode(),
            $this->emaConfig->price($storeId),
            $this->emaConfig->cutoff($storeId),
            $now,
            $weightKg > 0 ? $weightKg : null,
            $this->quoteCurrency($request),
            $this->goodsTypes($request),
            $this->language()
        );

        if (!$rated['success']) {
            return $this->notApplicable($request, $rated['error_message']);
        }

        $result = $this->rateResultFactory->create();
        $method = $this->rateMethodFactory->create();
        $method->setCarrier($this->_code);
        $method->setCarrierTitle($this->emaConfig->title($storeId));
        $method->setMethod(Config::METHOD_CODE);
        $method->setMethodTitle($rated['method_title']);
        $method->setMethodDescription($rated['method_description']);
        $method->setPrice($rated['price']);
        $method->setCost($rated['price']);
        $result->append($method);
        return $result;
    }

    /**
     * @return array<string, string>
     */
    public function getAllowedMethods(): array
    {
        return [Config::METHOD_CODE => (string) $this->getConfigData('name')];
    }

    public function isTrackingAvailable(): bool
    {
        return true;
    }

    /**
     * @return \Magento\Shipping\Model\Rate\Result|bool
     */
    private function notApplicable(RateRequest $request, string $message)
    {
        if (!$this->getConfigFlag('showmethod')) {
            return false;
        }
        $error = $this->_rateErrorFactory->create();
        $error->setCarrier($this->_code);
        $error->setCarrierTitle($this->emaConfig->title($request->getStoreId() !== null ? (int) $request->getStoreId() : null));
        $error->setErrorMessage($message !== '' ? $message : $this->getConfigData('specificerrmsg'));
        $result = $this->rateResultFactory->create();
        $result->append($error);
        return $result;
    }

    private function quoteCurrency(RateRequest $request): string
    {
        $currency = $request->getBaseCurrency() ?: $request->getPackageCurrency();
        if (is_object($currency) && method_exists($currency, 'getCode')) {
            return (string) $currency->getCode();
        }
        if (is_string($currency) && $currency !== '') {
            return $currency;
        }
        return 'DKK';
    }

    /**
     * @return list<string>
     */
    private function goodsTypes(RateRequest $request): array
    {
        $types = [];
        $items = $request->getAllItems();
        if (!is_array($items)) {
            return $types;
        }
        foreach ($items as $item) {
            if (!is_object($item) || (method_exists($item, 'getParentItem') && $item->getParentItem())) {
                continue;
            }
            $product = method_exists($item, 'getProduct') ? $item->getProduct() : null;
            $raw = '';
            if (is_object($product) && method_exists($product, 'getAttributeText')) {
                $text = $product->getAttributeText(Goods::ATTRIBUTE_CODE);
                $raw = is_array($text) ? implode(' ', $text) : (string) $text;
            }
            if ($raw === '' && is_object($product) && method_exists($product, 'getData')) {
                $raw = (string) $product->getData(Goods::ATTRIBUTE_CODE);
            }
            if ($raw === '' && method_exists($item, 'getData')) {
                $raw = (string) $item->getData(Goods::ATTRIBUTE_CODE);
            }
            $types[] = $raw;
        }
        return $types;
    }

    private function language(): string
    {
        $locale = strtolower((string) $this->localeResolver->getLocale());
        return str_starts_with($locale, 'en') ? 'en' : 'da';
    }
}
