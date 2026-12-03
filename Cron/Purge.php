<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Cron;

use Mconnect\AdminAccountAlert\Model\Config;
use Mconnect\AdminAccountAlert\Model\ResourceModel\Event as EventResource;
use Psr\Log\LoggerInterface;

class Purge
{
    /** @var Config */
    private $config;

    /** @var EventResource */
    private $events;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(Config $config, EventResource $events, LoggerInterface $logger)
    {
        $this->config = $config;
        $this->events = $events;
        $this->logger = $logger;
    }

    public function execute(): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }
        try {
            $beforeUtc = gmdate('Y-m-d H:i:s', time() - $this->config->getRetentionDays() * 86400);
            $deleted = $this->events->deleteOlderThan($beforeUtc);
            if ($deleted > 0) {
                $this->logger->info('Old account changes removed', ['rows' => $deleted, 'before_utc' => $beforeUtc]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Change list cleanup failed: ' . $e->getMessage());
        }
    }
}
