<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Admin accounts are global, so every value is read at default scope.
 */
class Config
{
    private const PREFIX = 'mconnect_admin_account_alert/';
    private const XML_PATH_GENERAL_EMAIL = 'trans_email/ident_general/email';
    private const XML_PATH_BASE_URL = 'web/unsecure/base_url';

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function isEnabled(): bool
    {
        return $this->flag('general/enabled');
    }

    public function isTrackEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('track/enabled');
    }

    public function isScanEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('scan/enabled');
    }

    public function isEmailEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('email/enabled');
    }

    public function getRetentionDays(): int
    {
        $value = (int)$this->scopeConfig->getValue(self::PREFIX . 'log/retention_days');
        return $value > 0 ? $value : 180;
    }

    public function getSenderIdentity(): string
    {
        $value = trim((string)$this->scopeConfig->getValue(self::PREFIX . 'general/sender'));
        return $value !== '' ? $value : 'general';
    }

    public function getBaseUrl(): string
    {
        return trim((string)$this->scopeConfig->getValue(self::XML_PATH_BASE_URL));
    }

    /**
     * @return string[]
     */
    public function getRecipients(): array
    {
        $result = [];
        foreach (explode(',', (string)$this->scopeConfig->getValue(self::PREFIX . 'general/recipients')) as $email) {
            $email = trim($email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $result[] = $email;
            }
        }
        if (!$result) {
            $fallback = trim((string)$this->scopeConfig->getValue(self::XML_PATH_GENERAL_EMAIL));
            if ($fallback !== '' && filter_var($fallback, FILTER_VALIDATE_EMAIL)) {
                $result[] = $fallback;
            }
        }
        return array_values(array_unique($result));
    }

    private function flag(string $path): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . $path);
    }
}
