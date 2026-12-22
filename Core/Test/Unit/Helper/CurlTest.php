<?php

namespace ActiveCampaign\Core\Test\Unit\Helper;

use ActiveCampaign\Core\Helper\Curl;
use ActiveCampaign\Core\Helper\Data as ActiveCampaignHelper;
use ActiveCampaign\Core\Helper\Redactor;
use ActiveCampaign\Core\Logger\Logger;
use ActiveCampaign\SyncLog\Helper\Data as SyncLogHelper;
use ActiveCampaign\SyncLog\Model\SyncLog;
use ActiveCampaign\SyncLog\Model\ResourceModel\SyncLog as SyncLogResource;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\RequestOptions;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

class CurlTest extends TestCase
{
    private const TOKEN = 'not-a-real-token-curl';

    /**
     * @var array|null Options passed to the HTTP client
     */
    private $sentOptions;

    /**
     * @var string|null sync_log.request at the moment the row is saved
     */
    private $storedRequest;

    /**
     * @var array Context of each logger->info() call, by message
     */
    private $logged = [];

    public function testSendsTheRealTokenButStoresAndLogsTheMask(): void
    {
        $this->createCurl(true)->getAllConnections('GET', 'connections');

        $this->assertSame(self::TOKEN, $this->sentOptions[RequestOptions::HEADERS]['Api-Token']);

        $this->assertNotNull($this->storedRequest);
        $this->assertStringNotContainsString(self::TOKEN, $this->storedRequest);
        $stored = json_decode($this->storedRequest, true);
        $this->assertSame(Redactor::MASK, $stored['HEADERS']['Api-Token']);
        $this->assertSame('application/json', $stored['HEADERS']['Content-Type']);

        $this->assertArrayHasKey('REQUEST', $this->logged);
        $this->assertSame(Redactor::MASK, $this->logged['REQUEST']['HEADERS']['Api-Token']);
        $this->assertStringNotContainsString(self::TOKEN, json_encode($this->logged));
    }

    public function testDoesNotLogTheRequestWhenDebugIsOff(): void
    {
        $this->createCurl(false)->getAllConnections('GET', 'connections');

        $this->assertSame(self::TOKEN, $this->sentOptions[RequestOptions::HEADERS]['Api-Token']);
        $this->assertArrayNotHasKey('REQUEST', $this->logged);
        $this->assertStringNotContainsString(self::TOKEN, (string)$this->storedRequest);
    }

    private function createCurl(bool $debug): Curl
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn('{"connections":[]}');
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getBody')->willReturn($stream);
        $response->method('getStatusCode')->willReturn(200);

        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())
            ->method('request')
            ->willReturnCallback(function ($method, $uri, array $options = []) use ($response) {
                $this->sentOptions = $options;
                return $response;
            });

        $helper = $this->createMock(ActiveCampaignHelper::class);
        $helper->method('getApiUrl')->willReturn('https://example.invalid');
        $helper->method('getApiKey')->willReturn(self::TOKEN);
        $helper->method('isDebugEnabled')->willReturn($debug);

        $logger = $this->createMock(Logger::class);
        $logger->method('info')->willReturnCallback(function ($message, array $context = []) {
            $this->logged[$message] = $context;
        });

        $syncLog = $this->getMockBuilder(SyncLog::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save'])
            ->getMock();

        $syncLogResource = $this->createMock(SyncLogResource::class);
        $syncLogResource->method('save')->willReturnCallback(function ($model) {
            $this->storedRequest = $model->getData('request');
            return $model;
        });

        $syncLogHelper = $this->createMock(SyncLogHelper::class);
        $syncLogHelper->method('isLogError')->willReturn(false);

        return new Curl(
            $this->createMock(Context::class),
            new Json(),
            $logger,
            $helper,
            $syncLog,
            $syncLogResource,
            $syncLogHelper,
            $client
        );
    }
}
