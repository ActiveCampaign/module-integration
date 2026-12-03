<?php

namespace ActiveCampaign\Product\Observer;

use ActiveCampaign\Core\Helper\Data as CoreData;
use ActiveCampaign\Product\Helper\Data as ProductHelper;
use ActiveCampaign\Product\Model\ProductSync;
use ActiveCampaign\Product\Model\ProductSyncFlagRepository;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Propagates product deletions to ActiveCampaign by marking the product as deleted
 * on every store where it had been synced, then clearing its local flag row.
 */
class ProductDelete implements ObserverInterface
{
    private $coreData;
    private $helper;
    private $sync;
    private $flagRepository;
    private $storeManager;
    private $logger;

    public function __construct(
        CoreData $coreData,
        ProductHelper $helper,
        ProductSync $sync,
        ProductSyncFlagRepository $flagRepository,
        StoreManagerInterface $storeManager,
        LoggerInterface $logger
    ) {
        $this->coreData = $coreData;
        $this->helper = $helper;
        $this->sync = $sync;
        $this->flagRepository = $flagRepository;
        $this->storeManager = $storeManager;
        $this->logger = $logger;
    }

    public function execute(Observer $observer): void
    {
        $product = $observer->getEvent()->getProduct();
        if (!$product) {
            return;
        }
        $sku = (string)$product->getSku();
        $productId = (int)$product->getId();
        if ($sku === '' || $productId === 0) {
            return;
        }

        foreach ($this->storeManager->getStores() as $store) {
            $storeId = (int)$store->getId();
            if (!$this->helper->isProductSyncEnabled((string)$storeId)) {
                continue;
            }
            if (!$this->flagRepository->hasFlag($productId, $storeId)) {
                continue;
            }
            try {
                $connectionId = (int)($this->coreData->getConnectionId((string)$storeId) ?? 0);
                $result = $this->sync->bulkUpsertProducts(
                    [
                        [
                            'storePrimaryId' => $sku,
                            'isDeleted' => true
                        ]
                    ],
                    $connectionId ?: null
                );
                if (!empty($result['success'])) {
                    $this->flagRepository->deleteFlag($productId, $storeId);
                } else {
                    $this->logger->error(
                        'MODULE Product: delete sync failed for sku ' . $sku . ': ' . ($result['message'] ?? 'Unknown error')
                    );
                }
            } catch (\Throwable $e) {
                $this->logger->error('MODULE Product: delete sync failed for sku ' . $sku . ': ' . $e->getMessage());
            }
        }
    }
}
