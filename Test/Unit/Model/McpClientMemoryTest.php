<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AgentActivity\Test\Unit\Model;

use Angeo\AgentActivity\Model\McpClientMemory;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;

class McpClientMemoryTest extends TestCase
{
    /** @var array<string, array{data: string, lifetime: mixed}> */
    private array $saved = [];

    private function memory(bool $withKey = true): McpClientMemory
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturnCallback(fn (string $id) => $this->saved[$id]['data'] ?? false);
        $cache->method('save')->willReturnCallback(function ($data, string $id, $tags = [], $lifetime = null): bool {
            $this->saved[$id] = ['data' => (string) $data, 'lifetime' => $lifetime];
            return true;
        });
        $encryptor = $this->createMock(EncryptorInterface::class);
        if ($withKey) {
            $encryptor->method('hash')->willReturnCallback(static fn (string $data): string => hash('sha256', $data));
        } else {
            $encryptor->method('hash')->willThrowException(new \RuntimeException('No key available'));
        }
        return new McpClientMemory($cache, $encryptor, new Json());
    }

    public function testKeyNeverHoldsTheAddressOrSessionId(): void
    {
        $memory = $this->memory();
        $byIp = (string) $memory->key('', '203.0.113.7', 'node');
        $bySession = (string) $memory->key('abc-123', '203.0.113.7', 'node');

        self::assertStringNotContainsString('203.0.113.7', $byIp);
        self::assertStringNotContainsString('abc-123', $bySession);
        self::assertNotSame($byIp, $bySession, 'a session id wins over the address');
        self::assertSame($bySession, $memory->key('abc-123', '198.51.100.9', 'other'), 'same session, any address');
    }

    public function testNoKeyWithoutSomethingToLinkBy(): void
    {
        self::assertNull($this->memory()->key('', '203.0.113.7', ''));
        self::assertNull($this->memory()->key('', '', 'node'));
        self::assertNull($this->memory(false)->key('abc', '203.0.113.7', 'node'), 'no deployment key');
    }

    public function testRememberedClientIsRecalledForHalfAnHour(): void
    {
        $memory = $this->memory();
        $key = (string) $memory->key('', '203.0.113.7', 'node');
        $memory->remember($key, [
            'name' => 'glama', 'operator' => '', 'category' => 'platform',
            'client' => 'glama', 'client_version' => '1.0.0', 'protocol' => '2025-11-25',
        ]);

        self::assertSame(McpClientMemory::LIFETIME, $this->saved[$key]['lifetime']);
        $client = $memory->recall($key);
        self::assertSame('glama', $client['name'] ?? null);
        self::assertSame('2025-11-25', $client['protocol'] ?? null);
        self::assertNull($memory->recall('angeo_agent_activity_mcp_unknown'));
    }
}
