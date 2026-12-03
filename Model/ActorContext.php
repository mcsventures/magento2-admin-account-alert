<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;

/**
 * Who made a change, from where: area, admin user or integration, IP address.
 */
class ActorContext
{
    public const SOURCE_ADMIN = 'admin';
    public const SOURCE_API = 'api';
    public const SOURCE_CLI = 'cli';
    public const SOURCE_CRON = 'cron';
    public const SOURCE_SCAN = 'scan';

    /** @var State */
    private $appState;

    /** @var UserContextInterface */
    private $userContext;

    /** @var RemoteAddress */
    private $remoteAddress;

    /** @var StateReader */
    private $stateReader;

    public function __construct(
        State $appState,
        UserContextInterface $userContext,
        RemoteAddress $remoteAddress,
        StateReader $stateReader
    ) {
        $this->appState = $appState;
        $this->userContext = $userContext;
        $this->remoteAddress = $remoteAddress;
        $this->stateReader = $stateReader;
    }

    /**
     * @return array{source: string, actor: string, ip: string}
     */
    public function resolve(): array
    {
        return [
            'source' => $this->getSource(),
            'actor' => $this->getActor(),
            'ip' => $this->getIp(),
        ];
    }

    public static function sourceLabel(string $source): string
    {
        switch ($source) {
            case self::SOURCE_ADMIN:
                return 'Admin panel';
            case self::SOURCE_API:
                return 'API (REST, SOAP or GraphQL)';
            case self::SOURCE_CLI:
                return 'Command line or PHP script';
            case self::SOURCE_CRON:
                return 'Cron job';
            case self::SOURCE_SCAN:
                return 'Found by scheduled check (no Magento user: written to the database directly, or changed while the module was off)';
        }
        return $source;
    }

    private function getSource(): string
    {
        try {
            $area = (string)$this->appState->getAreaCode();
        } catch (\Throwable $e) {
            // No area set: a bin/magento command or a PHP script that bootstraps Magento.
            return self::SOURCE_CLI;
        }
        switch ($area) {
            case Area::AREA_ADMINHTML:
                return self::SOURCE_ADMIN;
            case Area::AREA_WEBAPI_REST:
            case Area::AREA_WEBAPI_SOAP:
            case Area::AREA_GRAPHQL:
                return self::SOURCE_API;
            case Area::AREA_CRONTAB:
                return self::SOURCE_CRON;
        }
        return self::SOURCE_CLI;
    }

    private function getActor(): string
    {
        try {
            $userId = (int)$this->userContext->getUserId();
            $userType = (int)$this->userContext->getUserType();
            if ($userId <= 0) {
                return '';
            }
            if ($userType === UserContextInterface::USER_TYPE_ADMIN) {
                $name = $this->stateReader->getAdminUsername($userId);
                return sprintf('admin "%s" (ID %d)', $name !== '' ? $name : 'deleted', $userId);
            }
            if ($userType === UserContextInterface::USER_TYPE_INTEGRATION) {
                $name = $this->stateReader->getIntegrationName($userId);
                return sprintf('integration "%s" (ID %d)', $name !== '' ? $name : 'deleted', $userId);
            }
        } catch (\Throwable $e) {
            return '';
        }
        return '';
    }

    private function getIp(): string
    {
        try {
            $ip = $this->remoteAddress->getRemoteAddress();
        } catch (\Throwable $e) {
            return '';
        }
        return is_string($ip) ? substr($ip, 0, 45) : '';
    }
}
