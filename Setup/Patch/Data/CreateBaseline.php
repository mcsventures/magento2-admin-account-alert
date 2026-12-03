<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Setup\Patch\Data;

use Magento\Framework\Setup\Patch\DataPatchInterface;
use Mconnect\AdminAccountAlert\Model\Scanner;
use Psr\Log\LoggerInterface;

/**
 * Stores the first snapshot at setup:upgrade, so the first check has something to compare with
 * and existing accounts are not reported as new. Never fails the upgrade.
 */
class CreateBaseline implements DataPatchInterface
{
    /** @var Scanner */
    private $scanner;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(Scanner $scanner, LoggerInterface $logger)
    {
        $this->scanner = $scanner;
        $this->logger = $logger;
    }

    /**
     * @return $this
     */
    public function apply()
    {
        try {
            // On an empty snapshot scan() stores a baseline and records nothing.
            $this->scanner->scan(null, 10);
        } catch (\Throwable $e) {
            $this->logger->error('Baseline at install failed, the first cron run will create it: ' . $e->getMessage());
        }
        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * @return string[]
     */
    public function getAliases()
    {
        return [];
    }
}
