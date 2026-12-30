<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Model;

use Magento\Framework\Acl\RootResource;
use Magento\Framework\App\ResourceConnection;

/**
 * Reads the current state of every watched account straight from the core tables
 * (admin_user, authorization_role, authorization_rule, integration). Read only.
 *
 * Returned format: entity_key => ['type' => ..., 'id' => int, 'label' => string, 'state' => array]
 */
class StateReader
{
    public const TYPE_USER = 'admin_user';
    public const TYPE_ROLE = 'role';
    public const TYPE_INTEGRATION = 'integration';

    /** authorization_role.user_type values, see Magento\Authorization\Model\UserContextInterface */
    private const USER_TYPE_INTEGRATION = '1';
    private const USER_TYPE_ADMIN = '2';

    /** @var ResourceConnection */
    private $resource;

    /** @var RootResource */
    private $rootResource;

    public function __construct(ResourceConnection $resource, RootResource $rootResource)
    {
        $this->resource = $resource;
        $this->rootResource = $rootResource;
    }

    public static function key(string $type, int $id): string
    {
        return $type . ':' . $id;
    }

    public static function passwordFingerprint(string $passwordHash): string
    {
        return substr(hash('sha256', $passwordHash), 0, 32);
    }

    /**
     * @return array<string, array{type: string, id: int, label: string, state: array<string, mixed>}>
     */
    public function read(): array
    {
        $connection = $this->resource->getConnection();
        $roleTable = $this->resource->getTableName('authorization_role');
        $ruleTable = $this->resource->getTableName('authorization_rule');
        $root = (string)$this->rootResource->getId();

        $roles = $connection->fetchAll(
            $connection->select()->from($roleTable, ['role_id', 'parent_id', 'role_type', 'user_id', 'user_type', 'role_name'])
        );

        $allowed = [];
        foreach ($connection->fetchAll(
            $connection->select()
                ->from($ruleTable, ['role_id', 'resource_id'])
                ->where('permission = ?', 'allow')
        ) as $row) {
            $allowed[(int)$row['role_id']][] = (string)$row['resource_id'];
        }

        $result = [];
        $userRoles = [];
        $integrationRole = [];
        foreach ($roles as $role) {
            $roleId = (int)$role['role_id'];
            $roleType = (string)$role['role_type'];
            $userType = (string)$role['user_type'];
            if ($roleType === 'G') {
                $result[self::key(self::TYPE_ROLE, $roleId)] = [
                    'type' => self::TYPE_ROLE,
                    'id' => $roleId,
                    'label' => (string)$role['role_name'],
                    'state' => array_merge(
                        ['name' => (string)$role['role_name']],
                        $this->access($allowed[$roleId] ?? [], $root)
                    ),
                ];
            } elseif ($roleType === 'U' && $userType === self::USER_TYPE_ADMIN) {
                $userRoles[(int)$role['user_id']][] = (int)$role['parent_id'];
            } elseif ($roleType === 'U' && $userType === self::USER_TYPE_INTEGRATION) {
                $integrationRole[(int)$role['user_id']] = $roleId;
            }
        }

        $users = $connection->fetchAll(
            $connection->select()->from(
                $this->resource->getTableName('admin_user'),
                ['user_id', 'username', 'email', 'firstname', 'lastname', 'is_active', 'password']
            )
        );
        foreach ($users as $user) {
            $userId = (int)$user['user_id'];
            $parents = array_values(array_unique($userRoles[$userId] ?? []));
            sort($parents);
            $result[self::key(self::TYPE_USER, $userId)] = [
                'type' => self::TYPE_USER,
                'id' => $userId,
                'label' => (string)$user['username'],
                'state' => [
                    'username' => (string)$user['username'],
                    'email' => (string)$user['email'],
                    'firstname' => (string)$user['firstname'],
                    'lastname' => (string)$user['lastname'],
                    'is_active' => (int)$user['is_active'],
                    'roles' => implode(',', $parents),
                    // Only a fingerprint of the stored hash, never the hash itself.
                    'password' => self::passwordFingerprint((string)$user['password']),
                ],
            ];
        }

        $integrations = $connection->fetchAll(
            $connection->select()->from(
                $this->resource->getTableName('integration'),
                ['integration_id', 'name', 'email', 'endpoint', 'status', 'setup_type']
            )
        );
        foreach ($integrations as $integration) {
            $id = (int)$integration['integration_id'];
            $roleId = $integrationRole[$id] ?? 0;
            $result[self::key(self::TYPE_INTEGRATION, $id)] = [
                'type' => self::TYPE_INTEGRATION,
                'id' => $id,
                'label' => (string)$integration['name'],
                'state' => array_merge(
                    [
                        'name' => (string)$integration['name'],
                        'email' => (string)$integration['email'],
                        'endpoint' => (string)$integration['endpoint'],
                        'status' => (int)$integration['status'],
                        'setup_type' => (int)$integration['setup_type'],
                    ],
                    $this->access($roleId ? ($allowed[$roleId] ?? []) : [], $root)
                ),
            ];
        }

        ksort($result);
        return $result;
    }

    /**
     * Role row for a role id, or null. Used to map a saveRel() call to the account it belongs to.
     *
     * @return array<string, mixed>|null
     */
    public function getRoleRow(int $roleId): ?array
    {
        $connection = $this->resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->resource->getTableName('authorization_role'), ['role_id', 'role_type', 'user_id', 'user_type'])
                ->where('role_id = ?', $roleId)
        );
        return $row ?: null;
    }

    public function getAdminUsername(int $userId): string
    {
        $connection = $this->resource->getConnection();
        return (string)$connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName('admin_user'), ['username'])
                ->where('user_id = ?', $userId)
        );
    }

    public function getIntegrationName(int $integrationId): string
    {
        $connection = $this->resource->getConnection();
        return (string)$connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName('integration'), ['name'])
                ->where('integration_id = ?', $integrationId)
        );
    }

    /**
     * @param string[] $resources
     * @return array{all: bool, resources: string[]}
     */
    private function access(array $resources, string $root): array
    {
        $resources = array_values(array_unique($resources));
        if (in_array($root, $resources, true)) {
            return ['all' => true, 'resources' => []];
        }
        sort($resources);
        return ['all' => false, 'resources' => $resources];
    }
}
