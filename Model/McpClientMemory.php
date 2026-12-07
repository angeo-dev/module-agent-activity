<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AgentActivity\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * Remembers which MCP client opened a session, so the calls that follow it
 * are named too.
 *
 * Up to MCP 2025-11-25 a client sends its name (clientInfo) only with
 * "initialize". The tools/list and tools/call requests that follow carry no
 * name, so they showed as "unknown". The name is kept in the application
 * cache for 30 minutes under a key made from the Mcp-Session-Id header or,
 * when the server issues no session id, from the client IP and User-Agent.
 *
 * The key is an HMAC with the deployment key: the cache holds neither the
 * IP address nor the session id in readable form, and nothing of the key
 * reaches the database.
 */
class McpClientMemory
{
    /** Seconds a client name is kept after "initialize". */
    public const LIFETIME = 1800;

    private const CACHE_PREFIX = 'angeo_agent_activity_mcp_';

    /**
     * @param CacheInterface $cache
     * @param EncryptorInterface $encryptor
     * @param SerializerInterface $serializer
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly EncryptorInterface $encryptor,
        private readonly SerializerInterface $serializer
    ) {
    }

    /**
     * Cache key for a session, or null when there is nothing to link by.
     *
     * @param string $sessionId Mcp-Session-Id header (request, or response to "initialize")
     * @param string $remoteIp client address
     * @param string $userAgent User-Agent header
     * @return string|null
     */
    public function key(string $sessionId, string $remoteIp, string $userAgent): ?string
    {
        $sessionId = trim($sessionId);
        if ($sessionId !== '') {
            $source = 'sid|' . $sessionId;
        } elseif (trim($remoteIp) !== '' && trim($userAgent) !== '') {
            $source = 'ip|' . trim($remoteIp) . '|' . trim($userAgent);
        } else {
            return null;
        }
        try {
            return self::CACHE_PREFIX . substr((string) $this->encryptor->hash($source), 0, 40);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Keep the client of a session.
     *
     * @param string $key from key()
     * @param array $client name, operator, category, client, client_version, protocol (strings or null)
     * @return void
     */
    public function remember(string $key, array $client): void
    {
        $this->cache->save((string) $this->serializer->serialize($client), $key, [], self::LIFETIME);
    }

    /**
     * The client kept for a session, or null.
     *
     * @param string $key from key()
     * @return array{name: string, operator: string, category: string, client: ?string,
     *     client_version: ?string, protocol: ?string}|null
     */
    public function recall(string $key): ?array
    {
        $cached = $this->cache->load($key);
        if (!is_string($cached) || $cached === '') {
            return null;
        }
        $data = $this->serializer->unserialize($cached);
        if (!is_array($data) || !is_string($data['name'] ?? null) || $data['name'] === '') {
            return null;
        }
        $text = static fn ($value): ?string => is_string($value) && $value !== '' ? $value : null;
        return [
            'name'           => $data['name'],
            'operator'       => (string) ($data['operator'] ?? ''),
            'category'       => (string) ($data['category'] ?? ''),
            'client'         => $text($data['client'] ?? null),
            'client_version' => $text($data['client_version'] ?? null),
            'protocol'       => $text($data['protocol'] ?? null),
        ];
    }
}
