<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Model;

use Psr\Log\LoggerInterface;

/**
 * Entry point for observers and plugins. Never throws: a failure here must not break
 * an admin save, an API call or setup:upgrade.
 */
class Trigger
{
    private const LOCK_WAIT = 3;

    /** @var Config */
    private $config;

    /** @var Scanner */
    private $scanner;

    /** @var ActorContext */
    private $actorContext;

    /** @var StateReader */
    private $stateReader;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        Config $config,
        Scanner $scanner,
        ActorContext $actorContext,
        StateReader $stateReader,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->scanner = $scanner;
        $this->actorContext = $actorContext;
        $this->stateReader = $stateReader;
        $this->logger = $logger;
    }

    /**
     * @param int $userId
     * @param string $upgradedFrom fingerprint of the old hash when Magento only upgraded its format, else ''
     */
    public function userSaved(int $userId, string $upgradedFrom): void
    {
        $key = StateReader::key(StateReader::TYPE_USER, $userId);
        $this->run([$key], [], $upgradedFrom !== '' ? [$key => $upgradedFrom] : []);
    }

    public function userDeleted(int $userId): void
    {
        $this->run([StateReader::key(StateReader::TYPE_USER, $userId)]);
    }

    public function integrationChanged(int $integrationId): void
    {
        $this->run([StateReader::key(StateReader::TYPE_INTEGRATION, $integrationId)]);
    }

    /**
     * @param array<string, mixed> $role role_id, role_type, user_id, user_type of an authorization_role row
     */
    public function roleChanged(array $role): void
    {
        if (!$this->config->isTrackEnabled()) {
            return;
        }
        try {
            $roleId = (int)($role['role_id'] ?? 0);
            $roleType = (string)($role['role_type'] ?? '');
            $userType = (string)($role['user_type'] ?? '');
            $userId = (int)($role['user_id'] ?? 0);
            if ($roleType === 'U' && $userType === '2' && $userId > 0) {
                $this->run([StateReader::key(StateReader::TYPE_USER, $userId)]);
            } elseif ($roleType === 'U' && $userType === '1' && $userId > 0) {
                $this->run([StateReader::key(StateReader::TYPE_INTEGRATION, $userId)]);
            } elseif ($roleId > 0) {
                $this->run([StateReader::key(StateReader::TYPE_ROLE, $roleId)], [$roleId]);
            }
        } catch (\Throwable $e) {
            $this->logError($e);
        }
    }

    public function rulesSaved(int $roleId): void
    {
        if (!$this->config->isTrackEnabled() || $roleId <= 0) {
            return;
        }
        try {
            $row = $this->stateReader->getRoleRow($roleId);
            $this->roleChanged($row ?? ['role_id' => $roleId, 'role_type' => 'G']);
        } catch (\Throwable $e) {
            $this->logError($e);
        }
    }

    /**
     * @param string[] $keys
     * @param int[] $roleIds
     * @param array<string, string> $ignorePassword key => fingerprint before a hash upgrade
     */
    private function run(array $keys, array $roleIds = [], array $ignorePassword = []): void
    {
        if (!$this->config->isTrackEnabled()) {
            return;
        }
        try {
            $trigger = $this->actorContext->resolve();
            $trigger['keys'] = $keys;
            $trigger['role_ids'] = $roleIds;
            $trigger['ignore_password'] = $ignorePassword;
            $this->scanner->scan($trigger, self::LOCK_WAIT);
        } catch (\Throwable $e) {
            $this->logError($e);
        }
    }

    private function logError(\Throwable $e): void
    {
        try {
            $this->logger->error('Recording an account change failed: ' . $e->getMessage());
        } catch (\Throwable $ignored) {
            // Never break the caller.
        }
    }
}
