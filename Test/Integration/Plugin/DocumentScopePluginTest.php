<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Test\Integration\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\DigitalSignature\Api\ApiConsumerRepositoryInterface;
use MageOS\DigitalSignature\Api\Data\ApiConsumerInterface;
use MageOS\DigitalSignature\Api\Data\DocumentInterface;
use MageOS\DigitalSignature\Api\DocumentRepositoryInterface;
use MageOS\DigitalSignature\Model\Service\ApiConsumerScope;
use MageOS\DigitalSignature\Plugin\Webapi\DocumentScopePlugin;
use MageOS\DigitalSignature\Test\Integration\EnsuresCacheTagsDirectory;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Exercises the real wiring behind the API consumer store-scoping feature: the
 * plugin on DocumentRepositoryInterface (see etc/di.xml) that makes
 * ApiConsumerScope apply to every API read, masking an out-of-scope document as
 * a 404 (afterGetById) and fail-closed filtering the list query at the
 * SearchCriteria level before it reaches the database (beforeGetList, so
 * pagination/total_count stay correct). Had 0 unit or integration tests before
 * this.
 *
 * ApiConsumerScope itself depends on the real webapi auth context
 * (UserContextInterface), which only a complete authenticated REST request
 * produces; there is no document to fake that from a bare integration test
 * (see the equivalent note on PaymentSignaturePreferenceTest for the same
 * problem on the checkout side). Rather than fight that, each test builds a
 * real ApiConsumerScope with the one collaborator that needs to vary
 * (UserContextInterface) supplied as a constructor argument, and a real
 * DocumentScopePlugin wrapping it - every other collaborator (the API consumer
 * repository, the document repository, the real database) is the genuine
 * DI-resolved instance. This proves the plugin's actual logic against real
 * mageos_digitalsignature_api_consumer(_store) and
 * mageos_digitalsignature_document rows, which a pure unit test with a mocked
 * repository cannot.
 *
 * @magentoDbIsolation enabled
 */
class DocumentScopePluginTest extends TestCase
{
    use EnsuresCacheTagsDirectory;


    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     */
    public function testGetByIdReturnsTheDocumentWhenItsStoreIsAllowed(): void
    {
        $document = $this->createDocument(storeId: 1);
        $consumer = $this->createMappedConsumer(integrationId: 501, storeIds: [1, 2], enabled: true);
        $plugin = $this->buildPlugin($this->integrationUserContext($consumer->getIntegrationId()));

        $result = $plugin->afterGetById(
            Bootstrap::getObjectManager()->get(DocumentRepositoryInterface::class),
            $document
        );

        self::assertSame($document, $result);
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     */
    public function testGetByIdMasksAnOutOfScopeDocumentAsNotFound(): void
    {
        $document = $this->createDocument(storeId: 1);
        $consumer = $this->createMappedConsumer(integrationId: 502, storeIds: [2], enabled: true);
        $plugin = $this->buildPlugin($this->integrationUserContext($consumer->getIntegrationId()));

        $this->expectException(NoSuchEntityException::class);
        $this->expectExceptionMessageMatches('/does not exist/');

        $plugin->afterGetById(
            Bootstrap::getObjectManager()->get(DocumentRepositoryInterface::class),
            $document
        );
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     */
    public function testGetByIdFailsClosedForADisabledConsumerEvenWithAMatchingStore(): void
    {
        $document = $this->createDocument(storeId: 1);
        $consumer = $this->createMappedConsumer(integrationId: 503, storeIds: [1], enabled: false);
        $plugin = $this->buildPlugin($this->integrationUserContext($consumer->getIntegrationId()));

        $this->expectException(NoSuchEntityException::class);

        $plugin->afterGetById(
            Bootstrap::getObjectManager()->get(DocumentRepositoryInterface::class),
            $document
        );
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     */
    public function testGetByIdFailsClosedForAnIntegrationWithNoConsumerMapping(): void
    {
        $document = $this->createDocument(storeId: 1);
        $plugin = $this->buildPlugin($this->integrationUserContext(999999));

        $this->expectException(NoSuchEntityException::class);

        $plugin->afterGetById(
            Bootstrap::getObjectManager()->get(DocumentRepositoryInterface::class),
            $document
        );
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     */
    public function testGetByIdIsUnrestrictedForANonIntegrationCaller(): void
    {
        $document = $this->createDocument(storeId: 1);
        $plugin = $this->buildPlugin($this->nonIntegrationUserContext());

        $result = $plugin->afterGetById(
            Bootstrap::getObjectManager()->get(DocumentRepositoryInterface::class),
            $document
        );

        self::assertSame($document, $result);
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     */
    public function testGetListOnlyReturnsDocumentsFromTheMappedStores(): void
    {
        $order = $this->loadOrder();
        $allowedDocument = $this->createDocument(storeId: 1, orderItemId: 0);
        $otherStoreDocument = $this->createDocument(storeId: 2, orderItemId: 1);
        $consumer = $this->createMappedConsumer(integrationId: 504, storeIds: [1], enabled: true);
        $plugin = $this->buildPlugin($this->integrationUserContext($consumer->getIntegrationId()));

        $items = $this->searchDocumentsForOrder($plugin, (int)$order->getEntityId());

        $ids = array_map(static fn (DocumentInterface $document): int => (int)$document->getDocumentId(), $items);
        self::assertContains((int)$allowedDocument->getDocumentId(), $ids);
        self::assertNotContains((int)$otherStoreDocument->getDocumentId(), $ids);
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     */
    public function testGetListReturnsNothingForADisabledConsumerEvenWithRealDocumentsInScope(): void
    {
        $order = $this->loadOrder();
        $this->createDocument(storeId: 1, orderItemId: 0);
        $consumer = $this->createMappedConsumer(integrationId: 505, storeIds: [1], enabled: false);
        $plugin = $this->buildPlugin($this->integrationUserContext($consumer->getIntegrationId()));

        $items = $this->searchDocumentsForOrder($plugin, (int)$order->getEntityId());

        self::assertCount(0, $items, 'A disabled consumer must see zero documents, fail-closed.');
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     */
    public function testGetListIsUnrestrictedForANonIntegrationCaller(): void
    {
        $order = $this->loadOrder();
        $allowedDocument = $this->createDocument(storeId: 1, orderItemId: 0);
        $otherStoreDocument = $this->createDocument(storeId: 2, orderItemId: 1);
        $plugin = $this->buildPlugin($this->nonIntegrationUserContext());

        $items = $this->searchDocumentsForOrder($plugin, (int)$order->getEntityId());

        $ids = array_map(static fn (DocumentInterface $document): int => (int)$document->getDocumentId(), $items);
        self::assertContains((int)$allowedDocument->getDocumentId(), $ids);
        self::assertContains((int)$otherStoreDocument->getDocumentId(), $ids);
    }

    /**
     * @return DocumentInterface[]
     */
    private function searchDocumentsForOrder(DocumentScopePlugin $plugin, int $orderId): array
    {
        $objectManager = Bootstrap::getObjectManager();
        $repository = $objectManager->get(DocumentRepositoryInterface::class);

        $criteria = $objectManager->create(SearchCriteriaBuilder::class)
            ->addFilter(DocumentInterface::ORDER_ID, $orderId)
            ->create();

        [$scopedCriteria] = $plugin->beforeGetList($repository, $criteria);

        return $repository->getList($scopedCriteria)->getItems();
    }

    private function buildPlugin(UserContextInterface $userContext): DocumentScopePlugin
    {
        $objectManager = Bootstrap::getObjectManager();
        /** @var ApiConsumerScope $scope */
        $scope = $objectManager->create(ApiConsumerScope::class, ['userContext' => $userContext]);

        return $objectManager->create(DocumentScopePlugin::class, ['apiConsumerScope' => $scope]);
    }

    /**
     * @return UserContextInterface&Stub
     */
    private function integrationUserContext(int $integrationId): UserContextInterface
    {
        $userContext = $this->createStub(UserContextInterface::class);
        $userContext->method('getUserType')->willReturn(UserContextInterface::USER_TYPE_INTEGRATION);
        $userContext->method('getUserId')->willReturn($integrationId);

        return $userContext;
    }

    /**
     * @return UserContextInterface&Stub
     */
    private function nonIntegrationUserContext(): UserContextInterface
    {
        $userContext = $this->createStub(UserContextInterface::class);
        $userContext->method('getUserType')->willReturn(UserContextInterface::USER_TYPE_ADMIN);

        return $userContext;
    }

    /**
     * @param int[] $storeIds
     */
    private function createMappedConsumer(int $integrationId, array $storeIds, bool $enabled): ApiConsumerInterface
    {
        $objectManager = Bootstrap::getObjectManager();
        /** @var ApiConsumerInterface $consumer */
        $consumer = $objectManager->create(ApiConsumerInterface::class);
        $consumer->setIntegrationId($integrationId)
            ->setName('Test consumer ' . $integrationId)
            ->setEnabled($enabled);

        $repository = $objectManager->get(ApiConsumerRepositoryInterface::class);
        $consumer = $repository->save($consumer);
        $repository->saveStoreIds((int)$consumer->getConsumerId(), $storeIds);

        return $consumer;
    }

    private function loadOrder(): \Magento\Sales\Api\Data\OrderInterface
    {
        $objectManager = Bootstrap::getObjectManager();

        return $objectManager->get(OrderInterfaceFactory::class)->create()->loadByIncrementId('100000001');
    }

    private function createDocument(?int $storeId, int $orderItemId = 0): DocumentInterface
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $this->loadOrder();

        /** @var DocumentInterface $document */
        $document = $objectManager->create(DocumentInterface::class);
        $document->setOrderId((int)$order->getEntityId())
            ->setOrderItemId($orderItemId)
            ->setStoreId($storeId)
            ->setProviderCode('dummy')
            ->setStatus('pending')
            ->setIsActive(true)
            ->setTriggerCode('order_placed');

        return $objectManager->get(DocumentRepositoryInterface::class)->save($document);
    }
}
