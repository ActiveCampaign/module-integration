<?php

namespace ActiveCampaign\SyncLog\Setup\Patch\Data;

use ActiveCampaign\Core\Helper\Redactor;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\NonTransactionableInterface;

/**
 * Masks the API token in sync_log.request rows written before the token was redacted at write time.
 *
 * Reads in id order, one batch at a time, so a large log never loads into memory at once. Each batch
 * commits on its own: the patch is non-transactionable, so the patch applier does not wrap the whole
 * scrub in one transaction that a large table could push past binlog or writeset limits. Rows already
 * masked are left untouched, so a run that stops part way can simply be run again.
 */
class RedactApiTokenInSyncLogRequest implements DataPatchInterface, NonTransactionableInterface
{
    private const TABLE = 'sync_log';

    private const BATCH_SIZE = 200;

    /**
     * @var ModuleDataSetupInterface
     */
    private $moduleDataSetup;

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     */
    public function __construct(ModuleDataSetupInterface $moduleDataSetup)
    {
        $this->moduleDataSetup = $moduleDataSetup;
    }

    /**
     * {@inheritdoc}
     */
    public function apply()
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable(self::TABLE);

        if (!$connection->isTableExists($table)) {
            return $this;
        }

        $lastId = 0;
        do {
            $select = $connection->select()
                ->from($table, ['id', 'request'])
                ->where('id > ?', $lastId)
                ->where('request LIKE ?', '%Api-Token%')
                ->order('id ASC')
                ->limit(self::BATCH_SIZE);
            $rows = $connection->fetchPairs($select);

            $connection->beginTransaction();
            try {
                foreach ($rows as $id => $request) {
                    $lastId = (int)$id;
                    $redacted = Redactor::redactSerialized((string)$request);
                    if ($redacted !== $request) {
                        $connection->update($table, ['request' => $redacted], ['id = ?' => $lastId]);
                    }
                }
                $connection->commit();
            } catch (\Exception $e) {
                $connection->rollBack();
                throw $e;
            }
        } while (count($rows) === self::BATCH_SIZE);

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * {@inheritdoc}
     */
    public function getAliases()
    {
        return [];
    }
}
