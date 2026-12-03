<?php

namespace ActiveCampaign\Product\Model;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Media\Config as MediaConfig;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Framework\UrlInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable as ConfigurableType;
use Magento\GroupedProduct\Model\Product\Type\Grouped as GroupedType;
use Magento\Catalog\Api\ProductRepositoryInterface;

class CatalogProductProvider
{
    private $productCollectionFactory;
    private $storeManager;
    private $mediaConfig;
    private $scopeConfig;
    private $stockRegistry;
    private $configurableType;
    private $groupedType;
    private $productRepository;

    public function __construct(
        CollectionFactory $productCollectionFactory,
        StoreManagerInterface $storeManager,
        MediaConfig $mediaConfig,
        ScopeConfigInterface $scopeConfig,
        StockRegistryInterface $stockRegistry,
        ConfigurableType $configurableType,
        GroupedType $groupedType,
        ProductRepositoryInterface $productRepository
    ) {
        $this->productCollectionFactory = $productCollectionFactory;
        $this->storeManager = $storeManager;
        $this->mediaConfig = $mediaConfig;
        $this->scopeConfig = $scopeConfig;
        $this->stockRegistry = $stockRegistry;
        $this->configurableType = $configurableType;
        $this->groupedType = $groupedType;
        $this->productRepository = $productRepository;
    }

    /**
     * @param int $storeId
     * @param int|null $limit
     * @param array|null $entityIds
     * @return array
     */
    public function buildProducts(int $storeId, $limit = null, $entityIds = null): array
    {
        $collection = $this->productCollectionFactory->create();
        $collection->addAttributeToSelect(
            ['name', 'sku', 'price', 'description', 'short_description', 'url_key', 'image', 'weight', 'status', 'manufacturer']
        );
        $collection->addStoreFilter($storeId);
        if ($limit !== null && $limit > 0) {
            $collection->setPageSize($limit);
        }
        if (!empty($entityIds)) {
            $collection->addFieldToFilter('entity_id', ['in' => $entityIds]);
        }
        $currency = (string)$this->scopeConfig->getValue('currency/options/base', ScopeInterface::SCOPE_STORES, $storeId);
        $store = $this->storeManager->getStore($storeId);
        $storeBaseUrl = rtrim((string)$store->getBaseUrl(UrlInterface::URL_TYPE_LINK), '/');
        $products = [];

        foreach ($collection as $product) {
            $typeId = (string)$product->getTypeId();
            $sku = (string)$product->getSku();
            $name = (string)$product->getName();
            $price = (float)$product->getFinalPrice();
            if ($typeId === 'configurable' && $price <= 0) {
                try {
                    $price = (float)$product->getPriceInfo()->getPrice('final_price')->getMinimalPrice()->getValue();
                } catch (\Throwable $e) {
                }
            }
            $weight = $product->getWeight();
            $weightVal = is_null($weight) ? null : (float)$weight;
            $description = (string)$product->getData('short_description');
            if ($description === '') {
                $description = (string)$product->getData('description');
            }
            $urlKeyAttr = $product->getCustomAttribute('url_key');
            $urlKey = $urlKeyAttr ? (string)$urlKeyAttr->getValue() : null;
            $url = $this->buildFrontendProductUrl($product, $storeId, $storeBaseUrl, $urlKey);
            $image = (string)$product->getImage();
            $imageUrl = '';
            if ($image && $image !== 'no_selection') {
                $imageUrl = (string)$this->mediaConfig->getMediaUrl($image);
            } else {
                $parentIds = $this->configurableType->getParentIdsByChild((int)$product->getId());
                if (empty($parentIds)) {
                    $parentIds = $this->groupedType->getParentIdsByChild((int)$product->getId());
                }
                if (!empty($parentIds)) {
                    try {
                        $parent = $this->productRepository->getById((int)$parentIds[0], false, $storeId);
                        $parentImageAttr = $parent->getCustomAttribute('image');
                        $parentImage = $parentImageAttr ? (string)$parentImageAttr->getValue() : '';
                        if ($parentImage !== '' && $parentImage !== 'no_selection') {
                            $imageUrl = (string)$this->mediaConfig->getMediaUrl($parentImage);
                        }
                    } catch (\Throwable $e) {
                    }
                }
            }
            $createdIso = $this->toUtcIso((string)$product->getCreatedAt());
            $updatedIso = $this->toUtcIso((string)$product->getUpdatedAt());
            $categoryNames = [];
            try {
                $catCollection = $product->getCategoryCollection()->addAttributeToSelect('name');
                foreach ($catCollection as $cat) {
                    $catName = (string)$cat->getName();
                    if ($catName !== '') {
                        $categoryNames[] = $catName;
                    }
                }
            } catch (\Exception $e) {
            }
            $categoriesArr = $categoryNames ? array_values($categoryNames) : null;
            $tagsArr = null;
            $tagsAttr = $product->getData('tags');
            if ($tagsAttr) {
                $tagsParts = array_values(array_filter(
                    array_map('trim', explode(',', (string)$tagsAttr)),
                    static function ($v) {
                        return $v !== '';
                    }
                ));
                $tagsArr = $tagsParts ?: null;
            }
            $isNotVisible = $product->getVisibility() === Visibility::VISIBILITY_NOT_VISIBLE;
            if ($isNotVisible) {
                $parentIds = $this->configurableType->getParentIdsByChild((int)$product->getId());
                if (empty($parentIds)) {
                    $parentIds = $this->groupedType->getParentIdsByChild((int)$product->getId());
                }
                if (!empty($parentIds)) {
                    try {
                        $parent = $this->productRepository->getById((int)$parentIds[0], false, $storeId);
                        $parentUrlKeyAttr = $parent->getCustomAttribute('url_key');
                        $parentUrlKey = $parentUrlKeyAttr ? (string)$parentUrlKeyAttr->getValue() : '';
                        $parentUrl = $this->buildFrontendProductUrl($parent, $storeId, $storeBaseUrl, $parentUrlKey);
                        $url = $parentUrl ?: $url;
                        $urlKey = $parentUrlKey ?: $urlKey;
                    } catch (\Throwable $e) {
                    }
                }
            }
            $websiteId = (int)$this->storeManager->getStore($storeId)->getWebsiteId();
            $inStock = false;
            try {
                $stockItem = $this->stockRegistry->getStockItemBySku($sku, $websiteId);
                if ($stockItem) {
                    $inStock = (bool)$stockItem->getIsInStock();
                }
            } catch (\Throwable $e) {
                $inStock = false;
            }
            $enabled = (int)$product->getStatus() === Status::STATUS_ENABLED;
            $regularPrice = (float)$product->getPrice();
            $isOnSale = $regularPrice > 0 && $price > 0 && $price < $regularPrice;
            $isVirtual = in_array($typeId, ['virtual', 'downloadable'], true);
            $isDownloadable = $typeId === 'downloadable';

            $products[] = $this->normalizePayload([
                'storePrimaryId' => $sku,
                'storeBaseProductId' => (string)$product->getId(),
                'baseProductName' => $name,
                'baseProductDescription' => $description ?: null,
                'baseProductStoreCreatedDate' => $createdIso,
                'baseProductStoreModifiedDate' => $updatedIso,
                'categories' => $categoriesArr,
                'tags' => $tagsArr,
                'brand' => $this->resolveBrand($product),
                'baseProductImages' => $imageUrl ? [['url' => $imageUrl]] : null,
                'baseProductUrl' => $url ?: null,
                'baseProductUrlSlug' => $urlKey ?: null,
                'baseProductWeight' => $weightVal,
                'type' => ($isVirtual || $isDownloadable) ? 'digital' : 'physical',
                'status' => $enabled ? 'published' : 'hidden',
                'isVisible' => $enabled && !$isNotVisible,
                'isVirtual' => $isVirtual,
                'isDownloadable' => $isDownloadable,
                'stockStatus' => $inStock ? 'IN_STOCK' : 'OUT_OF_STOCK',
                'variantSku' => $sku,
                'variantName' => $name,
                'variantDescription' => $description ?: null,
                'variantUrl' => $url ?: null,
                'variantUrlSlug' => $urlKey ?: null,
                'variantPriceCurrency' => $currency,
                'variantPriceAmount' => $price,
                'isOnSale' => $isOnSale,
            ]);
        }
        return $products;
    }

    private function resolveBrand($product): ?string
    {
        try {
            $attribute = $product->getResource()->getAttribute('manufacturer');
            if (!$attribute) {
                return null;
            }
            $value = $attribute->usesSource()
                ? $product->getAttributeText('manufacturer')
                : $product->getData('manufacturer');
            if ($value === false || $value === null || $value === '') {
                return null;
            }
            return (string)$value;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function toUtcIso(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        try {
            return (new \DateTime($value, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Normalize empty strings to null so ActiveCampaign clears the field (patch semantics),
     * while keeping booleans (false) and numeric zero values intact.
     */
    private function normalizePayload(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if ($value === '') {
                $payload[$key] = null;
            }
        }
        return $payload;
    }

    private function buildFrontendProductUrl(
        \Magento\Catalog\Api\Data\ProductInterface $product,
        int $storeId,
        string $storeBaseUrl,
        ?string $fallbackUrlKey
    ): string {
        $requestPath = null;
        try {
            $store = $this->storeManager->getStore($storeId);
            $rewrite = $product->getUrlModel()->getUrlRewrite();
            if ($rewrite && method_exists($rewrite, 'getRequestPath')) {
                $requestPath = (string)$rewrite->getRequestPath();
            }
        } catch (\Throwable $e) {
        }
        if (!$requestPath) {
            $urlSuffix = (string)$this->scopeConfig->getValue(
                'catalog/seo/product_url_suffix',
                ScopeInterface::SCOPE_STORES,
                $storeId
            ) ?: '';
            $requestPath = trim((string)$fallbackUrlKey ?? '', '/');
            if ($requestPath !== '' && $urlSuffix !== '' && strpos($requestPath, $urlSuffix) === false) {
                $requestPath .= $urlSuffix;
            }
        }
        $requestPath = ltrim($requestPath, '/');
        if ($requestPath === '') {
            return '';
        }
        return $storeBaseUrl . '/' . $requestPath;
    }
}
