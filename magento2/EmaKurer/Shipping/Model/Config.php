<?php
/**
 * Store-scoped EMA Kurer carrier settings.
 *
 * @package EmaKurer_Shipping
 */

declare(strict_types=1);

namespace EmaKurer\Shipping\Model;

use EmaKurer\Shipping\Lib\ApiClient;
use EmaKurer\Shipping\Lib\Cutoff;
use EmaKurer\Shipping\Lib\Price;
use EmaKurer\Shipping\Model\Config\Source\AutoCreate;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public const CARRIER_CODE = 'emakurer';

    public const METHOD_CODE = 'evening';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function isActive(?int $storeId = null): bool
    {
        return $this->flag('active', $storeId);
    }

    public function apiKey(?int $storeId = null): string
    {
        $raw = trim((string) $this->value('api_key', $storeId));
        if ($raw === '') {
            return '';
        }
        $decrypted = trim((string) $this->encryptor->decrypt($raw));
        return $decrypted !== '' ? $decrypted : $raw;
    }

    public function apiBaseUrl(?int $storeId = null): string
    {
        return ApiClient::normalizeBaseUrl($this->value('api_base_url', $storeId) ?: ApiClient::DEFAULT_BASE_URL);
    }

    public function price(?int $storeId = null): ?string
    {
        return Price::parse($this->value('price', $storeId));
    }

    public function cutoff(?int $storeId = null): string
    {
        return Cutoff::normalize($this->value('cutoff', $storeId) ?: Cutoff::DEFAULT_TIME);
    }

    public function autoCreate(?int $storeId = null): string
    {
        $value = strtolower(trim((string) $this->value('auto_create', $storeId)));
        $allowed = [AutoCreate::ORDER, AutoCreate::INVOICE, AutoCreate::SHIPMENT, AutoCreate::NONE];
        return in_array($value, $allowed, true) ? $value : AutoCreate::ORDER;
    }

    public function weightUnit(?int $storeId = null): string
    {
        $value = strtolower(trim((string) $this->value('weight_unit', $storeId)));
        return $value === 'lbs' ? 'lbs' : 'kg';
    }

    public function debug(?int $storeId = null): bool
    {
        return $this->flag('debug', $storeId);
    }

    public function title(?int $storeId = null): string
    {
        $title = trim((string) $this->value('title', $storeId));
        return $title !== '' ? $title : 'EMA Kurer';
    }

    public function isReady(?int $storeId = null): bool
    {
        return $this->isActive($storeId) && $this->apiKey($storeId) !== '' && $this->price($storeId) !== null;
    }

    private function flag(string $field, ?int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(
            'carriers/' . self::CARRIER_CODE . '/' . $field,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    private function value(string $field, ?int $storeId): mixed
    {
        return $this->scopeConfig->getValue(
            'carriers/' . self::CARRIER_CODE . '/' . $field,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}
