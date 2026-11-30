<?php

namespace App\Services;

use Predis\Client;
use Throwable;

/**
 * Fast-path lock per worker in Redis: SET mrp:lock:worker:{id} <token> NX PX <ttl>.
 *
 * It only short-circuits obvious collisions before the database work starts.
 * Correctness never depends on it: if Redis is down or not configured, acquire()
 * returns true and the MySQL row locks plus UNIQUE(active_worker_id) still
 * guarantee one open transfer per worker.
 *
 * Config (.env): redis.host (empty = disabled), redis.port, redis.lockTtlMs.
 */
class WorkerLock
{
    private ?Client $redis = null;
    private bool $down     = false;
    private string $token;

    /** @var list<string> keys this instance holds */
    private array $held = [];

    public function __construct(?Client $redis = null)
    {
        $this->redis = $redis;
        $this->token = bin2hex(random_bytes(12));
    }

    /**
     * Tries to lock every worker. On collision releases what it took and returns the
     * ids that were already locked by someone else.
     *
     * @param list<int> $workerIds
     *
     * @return list<int> ids held by another request (empty = acquired, or Redis unavailable)
     */
    public function acquire(array $workerIds): array
    {
        $client = $this->client();
        if ($client === null) {
            return [];
        }

        sort($workerIds);
        $ttl   = (int) (env('redis.lockTtlMs') ?: 30000);
        $taken = [];

        try {
            foreach ($workerIds as $id) {
                $key = 'mrp:lock:worker:' . $id;
                if ($client->set($key, $this->token, 'PX', $ttl, 'NX')) {
                    $this->held[] = $key;
                } else {
                    $taken[] = (int) $id;
                }
            }
        } catch (Throwable $e) {
            $this->markDown($e);
            $this->held = [];

            return [];
        }

        if ($taken !== []) {
            $this->release();
        }

        return $taken;
    }

    /** Deletes only keys that still carry this instance's token. */
    public function release(): void
    {
        if ($this->held === [] || $this->client() === null) {
            $this->held = [];

            return;
        }

        $lua = "if redis.call('get', KEYS[1]) == ARGV[1] then return redis.call('del', KEYS[1]) else return 0 end";

        try {
            foreach ($this->held as $key) {
                $this->redis->eval($lua, 1, $key, $this->token);
            }
        } catch (Throwable $e) {
            $this->markDown($e); // keys expire on their own after the TTL
        }

        $this->held = [];
    }

    /** Whether Redis took part in this request (for logs and tests). */
    public function active(): bool
    {
        return $this->client() !== null;
    }

    private function client(): ?Client
    {
        if ($this->down) {
            return null;
        }
        if ($this->redis !== null) {
            return $this->redis;
        }

        $host = (string) (env('redis.host') ?? '');
        if ($host === '') {
            return null;
        }

        try {
            $this->redis = new Client(
                ['scheme' => 'tcp', 'host' => $host, 'port' => (int) (env('redis.port') ?: 6379), 'timeout' => 0.5, 'read_write_timeout' => 1.0]
            );
            $this->redis->ping();
        } catch (Throwable $e) {
            $this->markDown($e);

            return null;
        }

        return $this->redis;
    }

    private function markDown(Throwable $e): void
    {
        if (! $this->down) {
            log_message('warning', '[worker-lock] Redis unavailable, relying on database guard: ' . $e->getMessage());
        }
        $this->down  = true;
        $this->redis = null;
    }
}
