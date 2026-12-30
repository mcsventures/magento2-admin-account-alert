<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Model;

use Magento\Framework\Lock\LockManagerInterface;
use Mconnect\AdminAccountAlert\Model\ResourceModel\Event as EventResource;
use Mconnect\AdminAccountAlert\Model\ResourceModel\Snapshot as SnapshotResource;
use Psr\Log\LoggerInterface;

/**
 * Compares the current admin accounts with the stored snapshot, records every difference
 * in the change list and moves the snapshot forward.
 *
 * A trigger (observer or plugin) passes the accounts it knows it touched, plus who did it.
 * Differences outside that set, and every difference found by the cron run, are recorded
 * as "found by scheduled check" without an actor.
 */
class Scanner
{
    private const LOCK_NAME = 'mconnect_admin_account_alert';

    /** @var StateReader */
    private $stateReader;

    /** @var ChangeFormatter */
    private $formatter;

    /** @var SnapshotResource */
    private $snapshot;

    /** @var EventResource */
    private $events;

    /** @var LockManagerInterface */
    private $lockManager;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        StateReader $stateReader,
        ChangeFormatter $formatter,
        SnapshotResource $snapshot,
        EventResource $events,
        LockManagerInterface $lockManager,
        LoggerInterface $logger
    ) {
        $this->stateReader = $stateReader;
        $this->formatter = $formatter;
        $this->snapshot = $snapshot;
        $this->events = $events;
        $this->lockManager = $lockManager;
        $this->logger = $logger;
    }

    /**
     * @param array{keys?: string[], role_ids?: int[], ignore_password?: array<string, string>, source?: string, actor?: string, ip?: string}|null $trigger
     * @param int $lockTimeout seconds to wait for a parallel run
     * @return array{ran: bool, baseline: bool, events: array<int, array<string, mixed>>}
     */
    public function scan(?array $trigger = null, int $lockTimeout = 30): array
    {
        $result = ['ran' => false, 'baseline' => false, 'events' => []];
        $locked = $this->lock($lockTimeout);
        if ($locked === false) {
            $this->logger->info('Check skipped, another check is running');
            return $result;
        }
        try {
            $current = $this->stateReader->read();
            $nowUtc = gmdate('Y-m-d H:i:s');
            $result['ran'] = true;

            if ($this->snapshot->isEmpty()) {
                foreach ($current as $key => $entry) {
                    $this->snapshot->store($key, $entry, $this->hash($entry), $nowUtc);
                }
                $result['baseline'] = true;
                $this->logger->info('Baseline stored', ['accounts' => count($current)]);
                return $result;
            }

            $stored = $this->snapshot->loadAll();
            $this->formatter->setRoleContext($stored, $current);
            $keys = $trigger['keys'] ?? [];
            $roleIds = $trigger['role_ids'] ?? [];
            $ignorePassword = $trigger['ignore_password'] ?? [];

            foreach ($this->allKeys($stored, $current) as $key) {
                $before = $stored[$key] ?? null;
                $after = $current[$key] ?? null;
                $hash = $after !== null ? $this->hash($after) : '';
                if ($before !== null && $after !== null && $before['hash'] === $hash) {
                    continue;
                }
                // Skip a hash upgrade only when it started from the password we know. Otherwise the
                // password was changed behind our back (plain SQL) before that login.
                $isUpgrade = isset($ignorePassword[$key])
                    && ($before['state']['password'] ?? '') === $ignorePassword[$key];
                $change = $this->formatter->describe($before, $after, $isUpgrade);
                if ($change !== null) {
                    $touched = $trigger !== null && $this->isTouched($key, $before, $after, $keys, $roleIds);
                    $entry = $after ?? $before;
                    $event = [
                        'created_at' => $nowUtc,
                        'entity_type' => (string)$entry['type'],
                        'entity_id' => (int)$entry['id'],
                        'entity_label' => mb_substr((string)$entry['label'], 0, 255),
                        'action' => $change['action'],
                        'changes' => implode("\n", $change['lines']),
                        'full_access' => $change['full_access'] ? 1 : 0,
                        'source' => $touched ? (string)($trigger['source'] ?? ActorContext::SOURCE_CLI) : ActorContext::SOURCE_SCAN,
                        'actor' => $touched ? mb_substr((string)($trigger['actor'] ?? ''), 0, 255) : '',
                        'ip' => $touched ? (string)($trigger['ip'] ?? '') : '',
                        'emailed' => 0,
                    ];
                    $event['event_id'] = $this->events->addEvent($event);
                    $result['events'][] = $event;
                }
                if ($after !== null) {
                    $this->snapshot->store($key, $after, $hash, $nowUtc);
                } else {
                    $this->snapshot->remove($key);
                }
            }
            if ($result['events']) {
                $this->logger->info('Account changes recorded', ['count' => count($result['events'])]);
            }
            return $result;
        } finally {
            if ($locked === true) {
                $this->unlock();
            }
        }
    }

    /**
     * Accept the current state as the new baseline. The differences accepted are listed in one
     * "baseline" event, so the reset itself is reported.
     *
     * @param array{source: string, actor: string, ip: string} $context
     * @return int number of differences accepted
     */
    public function acceptBaseline(array $context): int
    {
        $locked = $this->lock(30);
        if ($locked === false) {
            throw new \RuntimeException('Another check is running. Try again in a minute.');
        }
        try {
            $current = $this->stateReader->read();
            $stored = $this->snapshot->loadAll();
            $this->formatter->setRoleContext($stored, $current);
            $lines = [];
            foreach ($this->allKeys($stored, $current) as $key) {
                $before = $stored[$key] ?? null;
                $after = $current[$key] ?? null;
                if ($before !== null && $after !== null && $before['hash'] === $this->hash($after)) {
                    continue;
                }
                $change = $this->formatter->describe($before, $after);
                if ($change !== null) {
                    $entry = $after ?? $before;
                    $lines[] = sprintf(
                        '%s "%s": %s',
                        $this->formatter->typeLabel((string)$entry['type']),
                        $entry['label'],
                        implode('; ', $change['lines'])
                    );
                }
            }
            $nowUtc = gmdate('Y-m-d H:i:s');
            $this->snapshot->clear();
            foreach ($current as $key => $entry) {
                $this->snapshot->store($key, $entry, $this->hash($entry), $nowUtc);
            }
            $this->events->addEvent([
                'created_at' => $nowUtc,
                'entity_type' => 'baseline',
                'entity_id' => null,
                'entity_label' => sprintf('%d accounts', count($current)),
                'action' => 'baseline',
                'changes' => $lines
                    ? "Baseline reset. Differences accepted without separate alerts:\n" . implode("\n", $lines)
                    : 'Baseline reset. No differences.',
                'full_access' => 0,
                'source' => $context['source'],
                'actor' => mb_substr($context['actor'], 0, 255),
                'ip' => $context['ip'],
                'emailed' => 0,
            ]);
            $this->logger->info('Baseline reset', ['differences' => count($lines), 'by' => $context['actor']]);
            return count($lines);
        } finally {
            if ($locked === true) {
                $this->unlock();
            }
        }
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     * @param string[] $keys
     * @param int[] $roleIds
     */
    private function isTouched(string $key, ?array $before, ?array $after, array $keys, array $roleIds): bool
    {
        if (in_array($key, $keys, true)) {
            return true;
        }
        if (!$roleIds) {
            return false;
        }
        $entry = $after ?? $before;
        if (($entry['type'] ?? '') !== StateReader::TYPE_USER) {
            return false;
        }
        // A role was saved or deleted: users that had or have that role were touched by the same action.
        foreach ([$before, $after] as $side) {
            if ($side === null) {
                continue;
            }
            foreach (explode(',', (string)($side['state']['roles'] ?? '')) as $id) {
                if ((int)$id > 0 && in_array((int)$id, $roleIds, true)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $stored
     * @param array<string, mixed> $current
     * @return string[]
     */
    private function allKeys(array $stored, array $current): array
    {
        $keys = array_unique(array_merge(array_keys($stored), array_keys($current)));
        sort($keys);
        return $keys;
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function hash(array $entry): string
    {
        return hash('sha256', (string)json_encode($entry['state']));
    }

    /**
     * @return bool|null true locked, false busy, null lock backend failed (run without lock)
     */
    private function lock(int $timeout): ?bool
    {
        try {
            return $this->lockManager->lock(self::LOCK_NAME, $timeout);
        } catch (\Throwable $e) {
            $this->logger->warning('Lock not available, running without it: ' . $e->getMessage());
            return null;
        }
    }

    private function unlock(): void
    {
        try {
            $this->lockManager->unlock(self::LOCK_NAME);
        } catch (\Throwable $e) {
            $this->logger->warning('Unlock failed: ' . $e->getMessage());
        }
    }
}
