<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AgentActivity\Test\Unit\Observer;

use Angeo\AgentActivity\Model\Agent\Catalog;
use Angeo\AgentActivity\Model\AgentDetector;
use Angeo\AgentActivity\Model\Config;
use Angeo\AgentActivity\Model\EventRepository;
use Angeo\AgentActivity\Model\McpClientMemory;
use Angeo\AgentActivity\Model\PageCacheState;
use Angeo\AgentActivity\Model\PageTypeResolver;
use Angeo\AgentActivity\Model\RequestClassifier;
use Angeo\AgentActivity\Model\Verify\IpVerifier;
use Angeo\AgentActivity\Observer\RecordRequest;
use Laminas\Http\Header\GenericHeader;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class RecordRequestTest extends TestCase
{
    private const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    /** @var array<int, array<int, mixed>> */
    private array $added = [];

    /** @var array<string, string> shared cache of McpClientMemory, survives observer instances */
    private array $cache = [];

    /** @var array<int, string> "Do Not Record These Agents" */
    private array $ignored = [];

    private PageTypeResolver&MockObject $pageTypes;

    private function observer(): RecordRequest
    {
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $config->method('logCrawlers')->willReturn(true);
        $config->method('logSearchEngines')->willReturn(true);
        $config->method('verifyIp')->willReturn(false);
        $config->method('isIgnored')->willReturnCallback(function (string $agent): bool {
            foreach ($this->ignored as $prefix) {
                if (str_starts_with(strtolower($agent), $prefix)) {
                    return true;
                }
            }
            return false;
        });

        $events = $this->createMock(EventRepository::class);
        $events->method('add')->willReturnCallback(function (...$args): void {
            $this->added[] = $args;
        });

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $stores = $this->createMock(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);

        $remote = $this->createMock(RemoteAddress::class);
        $remote->method('getRemoteAddress')->willReturn('203.0.113.7');

        $this->pageTypes = $this->createMock(PageTypeResolver::class);

        return new RecordRequest(
            $config,
            new RequestClassifier(),
            new AgentDetector(new Catalog()),
            $this->createMock(IpVerifier::class),
            $events,
            $stores,
            $remote,
            $this->createMock(CheckoutSession::class),
            new Catalog(),
            new PageCacheState(),
            new NullLogger(),
            $this->pageTypes,
            $this->memory()
        );
    }

    private function memory(): McpClientMemory
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturnCallback(fn (string $id) => $this->cache[$id] ?? false);
        $cache->method('save')->willReturnCallback(function ($data, string $id): bool {
            $this->cache[$id] = (string) $data;
            return true;
        });
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(static fn (string $data): string => hash('sha256', $data));
        return new McpClientMemory($cache, $encryptor, new Json());
    }

    private function fire(RecordRequest $observer, string $uri, string $original, string $pathInfo, string $action): void
    {
        $request = $this->createMock(HttpRequest::class);
        $request->method('getHeader')->willReturnCallback(
            static fn (string $name) => $name === 'User-Agent' ? self::GOOGLEBOT : false
        );
        $request->method('getRequestUri')->willReturn($uri);
        $request->method('getOriginalPathInfo')->willReturn($original);
        $request->method('getPathInfo')->willReturn($pathInfo);
        $request->method('getFullActionName')->willReturn($action);
        $request->method('getMethod')->willReturn('GET');

        $event = new Event(['request' => $request, 'response' => null]);
        $observer->execute(new Observer(['event' => $event]));
    }

    /**
     * POST an MCP JSON-RPC call to /mcp.
     *
     * @param array<string, string> $headers request headers
     * @param string|null $responseSessionId Mcp-Session-Id the server answers with
     */
    private function fireMcp(
        RecordRequest $observer,
        string $body,
        array $headers = [],
        ?string $responseSessionId = null
    ): void {
        $headers += ['User-Agent' => 'node'];
        $request = $this->createMock(HttpRequest::class);
        $request->method('getHeader')->willReturnCallback(
            static fn (string $name) => $headers[$name] ?? false
        );
        $request->method('getRequestUri')->willReturn('/mcp');
        $request->method('getOriginalPathInfo')->willReturn('/mcp');
        $request->method('getPathInfo')->willReturn('/mcp');
        $request->method('getFullActionName')->willReturn('');
        $request->method('getMethod')->willReturn('POST');
        $request->method('getContent')->willReturn($body);

        $response = $this->createMock(HttpResponse::class);
        $response->method('getHttpResponseCode')->willReturn(200);
        $response->method('getContent')->willReturn('{"jsonrpc":"2.0","id":1,"result":{}}');
        $response->method('getHeader')->willReturnCallback(
            static fn (string $name) => $name === 'Mcp-Session-Id' && $responseSessionId !== null
                ? new GenericHeader('Mcp-Session-Id', $responseSessionId) : false
        );

        $event = new Event(['request' => $request, 'response' => $response]);
        $observer->execute(new Observer(['event' => $event]));
    }

    private static function initialize(string $client): string
    {
        return (string) json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-11-25', 'clientInfo' => ['name' => $client, 'version' => '1.0.0']],
        ]);
    }

    public function testRoutedPageKeepsTheRequestedUrl(): void
    {
        $observer = $this->observer();
        $this->fire(
            $observer,
            '/women/tops-women.html?climate=205&price=50-60',
            '/women/tops-women.html',
            '/catalog/category/view/id/21',
            'catalog_category_view'
        );

        self::assertCount(1, $this->added);
        [$event, , , , , , , $facts] = $this->added[0];
        self::assertSame('category', $event['operation']);
        self::assertSame('/women/tops-women.html', $event['path'], 'not the rewrite target');
        self::assertSame('climate,price', $facts['query_keys']);
        self::assertTrue($facts['has_query']);
    }

    public function testCacheHitIsTypedThroughUrlRewrites(): void
    {
        $observer = $this->observer();
        $this->pageTypes->method('actionFor')->with('/hero-hoodie.html', 1)->willReturn('catalog_product_view');
        $this->fire($observer, '/hero-hoodie.html', '/hero-hoodie.html', '/hero-hoodie.html', '__');

        [$event] = $this->added[0];
        self::assertSame('product', $event['operation']);
    }

    public function testLegacyMcpCallsAfterInitializeAreNamedByTheirClient(): void
    {
        $this->fireMcp($this->observer(), self::initialize('glama'));
        // A later request of the same client: no clientInfo, as in MCP 2025-11-25.
        $this->fireMcp($this->observer(), '{"jsonrpc":"2.0","id":2,"method":"tools/list"}');

        self::assertCount(2, $this->added);
        self::assertSame('glama', $this->added[0][1]->name);
        [$event, $identity] = $this->added[1];
        self::assertSame('tools/list', $event['operation']);
        self::assertSame('glama', $identity->name, 'named from the initialize call');
        self::assertSame('glama', $event['mcp']['client']);
        self::assertSame('2025-11-25', $event['mcp']['protocol']);
    }

    public function testMcpSessionIdLinksCallsAcrossAddresses(): void
    {
        $this->fireMcp($this->observer(), self::initialize('Claude Code'), [], 'abc-123');
        $this->fireMcp(
            $this->observer(),
            '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"search_products"}}',
            ['Mcp-Session-Id' => 'abc-123', 'User-Agent' => 'another-agent']
        );

        [$event, $identity] = $this->added[1];
        self::assertSame('tools/call:search_products', $event['operation']);
        self::assertSame('claude-code', $identity->name);
    }

    public function testAnotherClientIsNotNamedFromAForeignSession(): void
    {
        $this->fireMcp($this->observer(), self::initialize('glama'));
        $this->fireMcp(
            $this->observer(),
            '{"jsonrpc":"2.0","id":2,"method":"tools/list"}',
            ['User-Agent' => 'python-httpx/0.28']
        );

        self::assertSame('unknown', $this->added[1][1]->name, 'different User-Agent, no session id');
    }

    public function testIgnoredAgentsAreNotRecorded(): void
    {
        $this->ignored = ['googlebot', 'glama'];
        $observer = $this->observer();
        $this->fire($observer, '/hero-hoodie.html', '/hero-hoodie.html', '/hero-hoodie.html', 'catalog_product_view');
        $this->fireMcp($observer, self::initialize('glama'));
        $this->fireMcp($observer, '{"jsonrpc":"2.0","id":2,"method":"tools/list"}');

        self::assertSame([], $this->added, 'follow-up calls of an ignored client are skipped too');
    }
}
