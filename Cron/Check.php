<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Cron;

use Mconnect\AdminAccountAlert\Model\AlertSender;
use Mconnect\AdminAccountAlert\Model\Config;
use Mconnect\AdminAccountAlert\Model\Scanner;
use Psr\Log\LoggerInterface;

/**
 * Every 5 minutes: compare the account tables with the snapshot, then email new changes.
 */
class Check
{
    /** @var Config */
    private $config;

    /** @var Scanner */
    private $scanner;

    /** @var AlertSender */
    private $alertSender;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(Config $config, Scanner $scanner, AlertSender $alertSender, LoggerInterface $logger)
    {
        $this->config = $config;
        $this->scanner = $scanner;
        $this->alertSender = $alertSender;
        $this->logger = $logger;
    }

    public function execute(): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }
        if ($this->config->isScanEnabled()) {
            try {
                $this->scanner->scan(null, 30);
            } catch (\Throwable $e) {
                $this->logger->error('Scheduled check failed: ' . $e->getMessage());
            }
        }
        if ($this->config->isEmailEnabled()) {
            try {
                $this->alertSender->sendPending();
            } catch (\Throwable $e) {
                $this->logger->error('Sending alerts failed: ' . $e->getMessage());
            }
        }
    }
}
