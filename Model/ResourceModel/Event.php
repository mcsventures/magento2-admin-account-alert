<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Change list. All dates are UTC ("Y-m-d H:i:s"), written with an explicit value.
 */
class Event extends AbstractDb
{
    public const TABLE = 'mconnect_admin_account_event';

    protected function _construct()
    {
        $this->_init(self::TABLE, 'event_id');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function addEvent(array $data): int
    {
        $connection = $this->getConnection();
        $connection->insert($this->getMainTable(), $data);
        return (int)$connection->lastInsertId($this->getMainTable());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPending(string $sinceUtc, int $limit): array
    {
        $connection = $this->getConnection();
        return $connection->fetchAll(
            $connection->select()
                ->from($this->getMainTable())
                ->where('emailed = ?', 0)
                ->where('created_at >= ?', $sinceUtc)
                ->order('event_id ASC')
                ->limit($limit)
        );
    }

    /**
     * @param int[] $ids
     */
    public function markEmailed(array $ids): void
    {
        if ($ids) {
            $this->getConnection()->update($this->getMainTable(), ['emailed' => 1], ['event_id IN (?)' => $ids]);
        }
    }

    /**
     * Delete rows older than the cutoff in batches. Returns the number of deleted rows.
     */
    public function deleteOlderThan(string $beforeUtc, int $batchSize = 1000, int $maxBatches = 1000): int
    {
        $connection = $this->getConnection();
        $table = $this->getMainTable();
        $deleted = 0;
        for ($i = 0; $i < $maxBatches; $i++) {
            $ids = $connection->fetchCol(
                $connection->select()
                    ->from($table, ['event_id'])
                    ->where('created_at < ?', $beforeUtc)
                    ->order('event_id ASC')
                    ->limit($batchSize)
            );
            if (!$ids) {
                break;
            }
            $deleted += (int)$connection->delete($table, ['event_id IN (?)' => $ids]);
            if (count($ids) < $batchSize) {
                break;
            }
        }
        return $deleted;
    }
}
