<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Model;

/**
 * Turns a before/after pair of one account into plain text lines a store owner can read.
 */
class ChangeFormatter
{
    public const ACTION_CREATED = 'created';
    public const ACTION_UPDATED = 'updated';
    public const ACTION_DELETED = 'deleted';

    private const LIST_LIMIT = 10;

    /** @var array<int, array{name: string, all: bool}> */
    private $roleInfo = [];

    /**
     * Role names and full-access flags used to describe a user's role. Current values win over snapshot values.
     *
     * @param array<string, array<string, mixed>> $snapshot
     * @param array<string, array<string, mixed>> $current
     */
    public function setRoleContext(array $snapshot, array $current): void
    {
        $this->roleInfo = [];
        foreach ([$snapshot, $current] as $set) {
            foreach ($set as $entry) {
                if (($entry['type'] ?? '') === StateReader::TYPE_ROLE) {
                    $this->roleInfo[(int)$entry['id']] = [
                        'name' => (string)($entry['state']['name'] ?? ''),
                        'all' => !empty($entry['state']['all']),
                    ];
                }
            }
        }
    }

    /**
     * @param array<string, mixed>|null $before snapshot entry
     * @param array<string, mixed>|null $after current entry
     * @param bool $ignorePassword skip a password-only fingerprint change (Magento hash upgrade at login)
     * @return array{action: string, lines: string[], full_access: bool}|null null when nothing to report
     */
    public function describe(?array $before, ?array $after, bool $ignorePassword = false): ?array
    {
        $entry = $after ?? $before;
        if ($entry === null) {
            return null;
        }
        $type = (string)$entry['type'];
        if ($before === null) {
            return [
                'action' => self::ACTION_CREATED,
                'lines' => [$this->describeNew($type, $after['state'])],
                'full_access' => $this->hasFullAccess($type, $after['state']),
            ];
        }
        if ($after === null) {
            return [
                'action' => self::ACTION_DELETED,
                'lines' => [$this->describeRemoved($type, $before['state'])],
                'full_access' => false,
            ];
        }

        $old = $before['state'];
        $new = $after['state'];
        $lines = [];
        foreach ($new as $field => $value) {
            $oldValue = $old[$field] ?? null;
            if ($field === 'resources' || $field === 'all' || $oldValue === $value) {
                continue;
            }
            if ($field === 'password') {
                if (!$ignorePassword) {
                    $lines[] = 'Password changed';
                }
                continue;
            }
            if ($field === 'roles') {
                $lines[] = sprintf('Role: %s -> %s', $this->roleNames((string)$oldValue), $this->roleNames((string)$value));
                continue;
            }
            $lines[] = sprintf('%s: %s -> %s', $this->fieldLabel($type, $field), $this->value($type, $field, $oldValue), $this->value($type, $field, $value));
        }
        if (array_key_exists('all', $new)) {
            $lines = array_merge($lines, $this->accessLines($old, $new));
        }
        if (!$lines) {
            return null;
        }
        return [
            'action' => self::ACTION_UPDATED,
            'lines' => $lines,
            'full_access' => $this->hasFullAccess($type, $new) && !$this->hasFullAccess($type, $old),
        ];
    }

    public function typeLabel(string $type): string
    {
        switch ($type) {
            case StateReader::TYPE_USER:
                return 'Admin user';
            case StateReader::TYPE_ROLE:
                return 'User role';
            case StateReader::TYPE_INTEGRATION:
                return 'Integration';
            case 'baseline':
                return 'Baseline';
        }
        return $type;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function describeNew(string $type, array $state): string
    {
        if ($type === StateReader::TYPE_USER) {
            return sprintf(
                'New admin user "%s" (email %s, name %s, role %s, %s)%s',
                $state['username'],
                $state['email'] !== '' ? $state['email'] : '(none)',
                trim($state['firstname'] . ' ' . $state['lastname']),
                $this->roleNames((string)$state['roles']),
                (int)$state['is_active'] ? 'active' : 'inactive',
                $this->hasFullAccess($type, $state) ? '. Full access.' : ''
            );
        }
        if ($type === StateReader::TYPE_ROLE) {
            return sprintf('New user role "%s" with %s', $state['name'], $this->accessText($state));
        }
        return sprintf(
            'New integration "%s" (email %s, status %s) with %s',
            $state['name'],
            $state['email'] !== '' ? $state['email'] : '(none)',
            $this->value($type, 'status', $state['status']),
            $this->accessText($state)
        );
    }

    /**
     * @param array<string, mixed> $state
     */
    private function describeRemoved(string $type, array $state): string
    {
        if ($type === StateReader::TYPE_USER) {
            return sprintf('Admin user "%s" removed (email %s)', $state['username'], $state['email']);
        }
        if ($type === StateReader::TYPE_ROLE) {
            return sprintf('User role "%s" removed', $state['name']);
        }
        return sprintf('Integration "%s" removed', $state['name']);
    }

    /**
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     * @return string[]
     */
    private function accessLines(array $old, array $new): array
    {
        $oldAll = !empty($old['all']);
        $newAll = !empty($new['all']);
        $oldRes = isset($old['resources']) && is_array($old['resources']) ? $old['resources'] : [];
        $newRes = isset($new['resources']) && is_array($new['resources']) ? $new['resources'] : [];
        if ($oldAll === $newAll && $oldRes === $newRes) {
            return [];
        }
        $lines = [sprintf('Access: %s -> %s', $this->accessText($old), $this->accessText($new))];
        if (!$oldAll && !$newAll) {
            $added = array_values(array_diff($newRes, $oldRes));
            $removed = array_values(array_diff($oldRes, $newRes));
            if ($added) {
                $lines[] = 'Resources added: ' . $this->shortList($added);
            }
            if ($removed) {
                $lines[] = 'Resources removed: ' . $this->shortList($removed);
            }
        }
        return $lines;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function accessText(array $state): string
    {
        if (!empty($state['all'])) {
            return 'all resources (full access)';
        }
        $count = isset($state['resources']) && is_array($state['resources']) ? count($state['resources']) : 0;
        return $count === 0 ? 'no resources' : sprintf('%d resources', $count);
    }

    /**
     * @param array<string, mixed> $state
     */
    private function hasFullAccess(string $type, array $state): bool
    {
        if ($type === StateReader::TYPE_USER) {
            foreach ($this->roleIds((string)($state['roles'] ?? '')) as $roleId) {
                if (!empty($this->roleInfo[$roleId]['all'])) {
                    return true;
                }
            }
            return false;
        }
        return !empty($state['all']);
    }

    private function roleNames(string $roles): string
    {
        $ids = $this->roleIds($roles);
        if (!$ids) {
            return '(none)';
        }
        $names = [];
        foreach ($ids as $id) {
            $name = isset($this->roleInfo[$id]) ? $this->roleInfo[$id]['name'] : 'unknown role';
            $names[] = sprintf('%s (%d)', $name, $id);
        }
        return implode(', ', $names);
    }

    /**
     * @return int[]
     */
    private function roleIds(string $roles): array
    {
        $ids = [];
        foreach (explode(',', $roles) as $id) {
            if ((int)$id > 0) {
                $ids[] = (int)$id;
            }
        }
        return $ids;
    }

    /**
     * @param string[] $items
     */
    private function shortList(array $items): string
    {
        $shown = array_slice($items, 0, self::LIST_LIMIT);
        $text = implode(', ', $shown);
        if (count($items) > self::LIST_LIMIT) {
            $text .= sprintf(' (and %d more)', count($items) - self::LIST_LIMIT);
        }
        return $text;
    }

    private function fieldLabel(string $type, string $field): string
    {
        $labels = [
            'username' => 'Username',
            'email' => 'Email',
            'firstname' => 'First name',
            'lastname' => 'Last name',
            'is_active' => 'Active',
            'name' => 'Name',
            'endpoint' => 'Endpoint',
            'status' => 'Status',
            'setup_type' => 'Setup type',
        ];
        return $labels[$field] ?? $field;
    }

    /**
     * @param mixed $value
     */
    private function value(string $type, string $field, $value): string
    {
        if ($field === 'is_active') {
            return (int)$value ? 'Yes' : 'No';
        }
        if ($field === 'status' && $type === StateReader::TYPE_INTEGRATION) {
            // Magento\Integration\Model\Integration::STATUS_INACTIVE / STATUS_ACTIVE / STATUS_RECREATED
            $map = [0 => 'Inactive', 1 => 'Active', 2 => 'Reset'];
            return $map[(int)$value] ?? (string)$value;
        }
        if ($field === 'setup_type') {
            // Integration::TYPE_MANUAL / TYPE_CONFIG
            return (int)$value === 1 ? 'From config file' : 'Manual';
        }
        $value = (string)$value;
        return $value === '' ? '(empty)' : $value;
    }
}
