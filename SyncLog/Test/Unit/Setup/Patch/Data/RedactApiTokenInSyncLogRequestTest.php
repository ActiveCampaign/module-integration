<?php

namespace ActiveCampaign\SyncLog\Test\Unit\Setup\Patch\Data;

use ActiveCampaign\Core\Helper\Redactor;
use ActiveCampaign\SyncLog\Setup\Patch\Data\RedactApiTokenInSyncLogRequest;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\NonTransactionableInterface;
use PHPUnit\Framework\TestCase;

class RedactApiTokenInSyncLogRequestTest extends TestCase
{
    /**
     * More rows than one batch of the patch holds, so finishing needs several batches
     */
    private const TOKEN_ROWS = 450;

    /**
     * @var array In-memory sync_log.request column, by id
     */
    private $rows = [];

    /**
     * @var array Conditions bound on the most recent select
     */
    private $where = [];

    /**
     * @var int|null Limit set on the most recent select
     */
    private $limit;

    /**
     * @var int
     */
    private $fetches = 0;

    /**
     * @var int
     */
    private $updates = 0;

    protected function setUp(): void
    {
        for ($id = 1; $id <= self::TOKEN_ROWS; $id++) {
            $this->rows[$id] = json_encode([
                'URL' => 'https://example.invalid/api/3/connections',
                'HEADERS' => ['Content-Type' => 'application/json', 'Api-Token' => 'not-a-real-token-' . $id],
                'BODY DATA' => ['n' => $id]
            ]);
        }
        $this->rows[self::TOKEN_ROWS + 1] = '{"HEADERS":{"Content-Type":"application/json"}}';
        $this->rows[self::TOKEN_ROWS + 2] = null;
    }

    public function testRunsOutsideThePatchAppliersTransaction(): void
    {
        $this->assertInstanceOf(NonTransactionableInterface::class, $this->createPatch());
    }

    public function testRedactsEveryRowAcrossSeveralBatches(): void
    {
        $this->createPatch()->apply();

        $this->assertGreaterThan(1, $this->fetches);
        $this->assertSame(self::TOKEN_ROWS, $this->updates);
        foreach ($this->rows as $id => $request) {
            $this->assertStringNotContainsString('not-a-real-token-', (string)$request, "row $id");
        }
        $first = json_decode($this->rows[1], true);
        $this->assertSame(Redactor::MASK, $first['HEADERS']['Api-Token']);
        $this->assertSame(['n' => 1], $first['BODY DATA']);
        $this->assertNull($this->rows[self::TOKEN_ROWS + 2]);
    }

    public function testSecondRunChangesNothing(): void
    {
        $this->createPatch()->apply();
        $afterFirst = $this->rows;
        $this->updates = 0;

        $this->createPatch()->apply();

        $this->assertSame(0, $this->updates);
        $this->assertSame($afterFirst, $this->rows);
    }

    public function testSkipsAMissingTable(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('isTableExists')->willReturn(false);
        $connection->expects($this->never())->method('fetchPairs');
        $setup = $this->createMock(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        (new RedactApiTokenInSyncLogRequest($setup))->apply();
    }

    private function createPatch(): RedactApiTokenInSyncLogRequest
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('order')->willReturnSelf();
        $select->method('where')->willReturnCallback(function ($condition, $value = null) use ($select) {
            $this->where[$condition] = $value;
            return $select;
        });
        $select->method('limit')->willReturnCallback(function ($count = null) use ($select) {
            $this->limit = $count;
            return $select;
        });

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('isTableExists')->willReturn(true);
        $connection->method('select')->willReturnCallback(function () use ($select) {
            $this->where = [];
            $this->limit = null;
            return $select;
        });
        $connection->method('fetchPairs')->willReturnCallback(function () {
            return $this->fetch();
        });
        $connection->method('update')->willReturnCallback(function ($table, array $bind, $where) {
            $this->updates++;
            $this->rows[$where['id = ?']] = $bind['request'];
            return 1;
        });

        $setup = $this->createMock(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        return new RedactApiTokenInSyncLogRequest($setup);
    }

    /**
     * Evaluates the patch's select against the in-memory rows, as MySQL would
     *
     * @return array
     */
    private function fetch(): array
    {
        $this->fetches++;
        $afterId = $this->where['id > ?'];
        $needle = strtolower(trim($this->where['request LIKE ?'], '%'));
        $result = [];
        ksort($this->rows);
        foreach ($this->rows as $id => $request) {
            if ($id > $afterId && $request !== null && strpos(strtolower($request), $needle) !== false) {
                $result[$id] = $request;
                if (count($result) === $this->limit) {
                    break;
                }
            }
        }

        return $result;
    }
}
