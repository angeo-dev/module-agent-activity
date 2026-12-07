<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AgentActivity\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Settings under angeo_agent_activity/* (global scope).
 */
class Config
{
    public const MODULE_VERSION = '1.5.0';

    private const PATH_ENABLED = 'angeo_agent_activity/general/enabled';
    private const PATH_LOG_CRAWLERS = 'angeo_agent_activity/general/log_crawlers';
    private const PATH_LOG_SEARCH_ENGINES = 'angeo_agent_activity/general/log_search_engines';
    private const PATH_VERIFY_IP = 'angeo_agent_activity/general/verify_ip';
    private const PATH_IGNORE_AGENTS = 'angeo_agent_activity/general/ignore_agents';

    /** At most this many names in "Do Not Record These Agents". */
    private const MAX_IGNORED = 50;
    private const PATH_RAW_DAYS = 'angeo_agent_activity/retention/raw_days';
    private const PATH_DAILY_DAYS = 'angeo_agent_activity/retention/daily_days';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH_ENABLED);
    }

    public function logCrawlers(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH_LOG_CRAWLERS);
    }

    public function logSearchEngines(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH_LOG_SEARCH_ENGINES);
    }

    public function verifyIp(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH_VERIFY_IP);
    }

    /**
     * Agent names not to record, lower case. Each entry matches as a prefix:
     * "angeo-" covers "angeo-probe" and "angeo-agentic-scan".
     *
     * @return array<int, string>
     */
    public function ignoredAgents(): array
    {
        $value = strtolower((string) $this->scopeConfig->getValue(self::PATH_IGNORE_AGENTS));
        $names = preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $names = array_map(static fn (string $name): string => mb_substr($name, 0, 64), $names);
        return array_slice(array_values(array_unique($names)), 0, self::MAX_IGNORED);
    }

    /**
     * Whether an agent name is on the "Do Not Record These Agents" list.
     */
    public function isIgnored(string $agent): bool
    {
        $agent = strtolower($agent);
        foreach ($this->ignoredAgents() as $prefix) {
            if (str_starts_with($agent, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Days to keep single events (the event log).
     */
    public function getRawRetentionDays(): int
    {
        return $this->days(self::PATH_RAW_DAYS, 90, 365);
    }

    /**
     * Days to keep daily totals (the report).
     */
    public function getDailyRetentionDays(): int
    {
        return $this->days(self::PATH_DAILY_DAYS, 730, 3650);
    }

    private function days(string $path, int $default, int $max): int
    {
        $days = (int) $this->scopeConfig->getValue($path);
        return $days >= 1 ? min($days, $max) : $default;
    }
}
