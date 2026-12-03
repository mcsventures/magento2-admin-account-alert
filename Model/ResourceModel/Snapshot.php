<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Last known state of each watched account. Keyed by "type:id".
 */
class Snapshot extends AbstractDb
{
    public const TABLE = 'mconnect_admin_account_snapshot';

    /**
     * @var bool
     */
    protected $_isPkAutoIncrement = false;

    protected function _construct()
    {
        $this->_init(self::TABLE, 'entity_key');
    }

    public function isEmpty(): bool
    {
        $connection = $this->getConnection();
        return !$connection->fetchOne($connection->select()->from($this->getMainTable(), ['entity_key'])->limit(1));
    }

    /**
     * @return array<string, array{type: string, id: int, label: string, hash: string, state: array<string, mixed>}>
     */
    public function loadAll(): array
    {
        $connection = $this->getConnection();
        $result = [];
        foreach ($connection->fetchAll($connection->select()->from($this->getMainTable())) as $row) {
            $state = json_decode((string)$row['state'], true);
            $result[(string)$row['entity_key']] = [
                'type' => (string)$row['entity_type'],
                'id' => (int)$row['entity_id'],
                'label' => (string)$row['label'],
                'hash' => (string)$row['state_hash'],
                'state' => is_array($state) ? $state : [],
            ];
        }
        return $result;
    }

    /**
     * @param array<string, mixed> $entry
     */
    public function store(string $key, array $entry, string $hash, string $nowUtc): void
    {
        $this->getConnection()->insertOnDuplicate(
            $this->getMainTable(),
            [
                'entity_key' => $key,
                'entity_type' => (string)$entry['type'],
                'entity_id' => (int)$entry['id'],
                'label' => mb_substr((string)$entry['label'], 0, 255),
                'state_hash' => $hash,
                'state' => (string)json_encode($entry['state']),
                'updated_at' => $nowUtc,
            ],
            ['entity_type', 'entity_id', 'label', 'state_hash', 'state', 'updated_at']
        );
    }

    public function remove(string $key): void
    {
        $this->getConnection()->delete($this->getMainTable(), ['entity_key = ?' => $key]);
    }

    public function clear(): void
    {
        $this->getConnection()->delete($this->getMainTable());
    }
}
