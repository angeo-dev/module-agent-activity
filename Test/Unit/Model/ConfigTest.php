<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AgentActivity\Test\Unit\Model;

use Angeo\AgentActivity\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    private function config(?string $ignore): Config
    {
        $scope = $this->createMock(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(
            static fn (string $path) => $path === 'angeo_agent_activity/general/ignore_agents' ? $ignore : null
        );
        return new Config($scope);
    }

    public function testIgnoreListAcceptsLinesAndCommas(): void
    {
        $config = $this->config("Claude-Code\nangeo-, anthropic-claudeai;;\n\nclaude-code");

        self::assertSame(['claude-code', 'angeo-', 'anthropic-claudeai'], $config->ignoredAgents());
        self::assertTrue($config->isIgnored('angeo-agentic-scan'), 'prefix match');
        self::assertTrue($config->isIgnored('Claude-Code'), 'case does not matter');
        self::assertFalse($config->isIgnored('claude-user'));
    }

    public function testEmptyIgnoreListIgnoresNobody(): void
    {
        $config = $this->config(null);

        self::assertSame([], $config->ignoredAgents());
        self::assertFalse($config->isIgnored('bytedance'));
    }
}
