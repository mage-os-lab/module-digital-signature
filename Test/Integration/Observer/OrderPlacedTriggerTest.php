<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Test\Integration\Observer;

use MageOS\DigitalSignature\Api\Data\TemplateInterface;
use MageOS\DigitalSignature\Api\DocumentRepositoryInterface;
use MageOS\DigitalSignature\Api\TemplateRepositoryInterface;
use MageOS\DigitalSignature\Model\TemplateFactory;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\DigitalSignature\Test\Integration\EnsuresCacheTagsDirectory;
use PHPUnit\Framework\TestCase;

/**
 * Exercises the real wiring behind the "order placed" trigger: etc/events.xml
 * binding sales_model_service_quote_submit_success to Observer\OrderPlaced,
 * which calls the real (not mocked) TriggerHandler against a real database.
 * TriggerHandler's branching logic itself is already covered by
 * Test/Unit/Model/Service/TriggerHandlerTest.php; this only checks what a
 * unit test cannot: that the event actually reaches the handler and that a
 * real mageos_digitalsignature_template row results in a real
 * mageos_digitalsignature_document row.
 *
 * @magentoDbIsolation enabled
 */
class OrderPlacedTriggerTest extends TestCase
{
    use EnsuresCacheTagsDirectory;


    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     * @magentoConfigFixture current_store digital_signature/general/enabled 1
     * @magentoConfigFixture current_store digital_signature/general/default_trigger order_placed
     * @magentoConfigFixture current_store digital_signature/general/provider dummy
     * @magentoConfigFixture current_store digital_signature/audit_trail/data_collection 0
     */
    public function testMandatoryTemplateCreatesDocumentOnOrderPlaced(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $this->loadOrder();

        $template = $this->createCartTemplate(mandatory: true, triggerCode: null);

        $this->dispatchOrderPlaced($order);

        $documents = $this->getDocumentsForOrder((int)$order->getEntityId());
        self::assertCount(1, $documents, 'Exactly one document should be created for the mandatory template.');

        $document = reset($documents);
        self::assertNotFalse($document);
        self::assertSame($template->getTemplateId(), $document->getTemplateId());
        self::assertSame('dummy', $document->getProviderCode());
        self::assertSame('order_placed', $document->getTriggerCode());
        self::assertTrue($document->getIsActive());
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     * @magentoConfigFixture current_store digital_signature/general/enabled 1
     * @magentoConfigFixture current_store digital_signature/general/default_trigger order_placed
     * @magentoConfigFixture current_store digital_signature/general/provider dummy
     * @magentoConfigFixture current_store digital_signature/audit_trail/data_collection 0
     */
    public function testOptionalTemplateSkippedWithoutCustomerOptIn(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $this->loadOrder();
        // The order.php fixture never touches digitalsignature_requested: it stays NULL,
        // i.e. "the customer never expressed a choice" (see etc/db_schema.xml comment).

        $this->createCartTemplate(mandatory: false, triggerCode: null);

        $this->dispatchOrderPlaced($order);

        self::assertCount(
            0,
            $this->getDocumentsForOrder((int)$order->getEntityId()),
            'An optional template must not generate a document when the customer never opted in.'
        );
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     * @magentoConfigFixture current_store digital_signature/general/enabled 1
     * @magentoConfigFixture current_store digital_signature/general/default_trigger order_placed
     * @magentoConfigFixture current_store digital_signature/general/provider dummy
     * @magentoConfigFixture current_store digital_signature/audit_trail/data_collection 0
     */
    public function testOptionalTemplateCreatedWhenCustomerOptedIn(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $this->loadOrder();
        $order->setData('digitalsignature_requested', 1);
        $objectManager->get(OrderRepositoryInterface::class)->save($order);

        $this->createCartTemplate(mandatory: false, triggerCode: null);

        $this->dispatchOrderPlaced($order);

        self::assertCount(
            1,
            $this->getDocumentsForOrder((int)$order->getEntityId()),
            'An optional template must generate a document once the customer opted in on the real order column.'
        );
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     * @magentoConfigFixture current_store digital_signature/general/enabled 0
     * @magentoConfigFixture current_store digital_signature/general/default_trigger order_placed
     * @magentoConfigFixture current_store digital_signature/general/provider dummy
     */
    public function testNothingIsCreatedWhenModuleDisabled(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $this->loadOrder();

        $this->createCartTemplate(mandatory: true, triggerCode: null);

        $this->dispatchOrderPlaced($order);

        self::assertCount(
            0,
            $this->getDocumentsForOrder((int)$order->getEntityId()),
            'Disabling the module at store scope must stop document creation even with a matching mandatory template.'
        );
    }

    /**
     * Dispatches the real event with both 'order' and 'quote': the latter is only there
     * because this event is shared with core's ReindexQuoteInventoryObserver, which reads
     * $event->getData('quote')->getAllItems() unconditionally. A freshly instantiated,
     * unsaved Quote returns an empty item list, which is enough to not break that unrelated
     * observer while keeping the event dispatch itself faithful to etc/events.xml.
     */
    private function dispatchOrderPlaced(\Magento\Sales\Api\Data\OrderInterface $order): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(EventManagerInterface::class)->dispatch(
            'sales_model_service_quote_submit_success',
            ['order' => $order, 'quote' => $objectManager->create(Quote::class)]
        );
    }

    private function loadOrder(): \Magento\Sales\Api\Data\OrderInterface
    {
        $objectManager = Bootstrap::getObjectManager();

        return $objectManager->get(OrderInterfaceFactory::class)->create()->loadByIncrementId('100000001');
    }

    private function createCartTemplate(bool $mandatory, ?string $triggerCode): TemplateInterface
    {
        $objectManager = Bootstrap::getObjectManager();
        /** @var TemplateInterface $template */
        $template = $objectManager->get(TemplateFactory::class)->create();
        $template->setName('Integration test cart template')
            ->setIsActive(true)
            ->setIsRequired($mandatory)
            ->setScope(TemplateInterface::SCOPE_CART)
            ->setTriggerCode($triggerCode);

        return $objectManager->get(TemplateRepositoryInterface::class)->save($template);
    }

    /**
     * @return \MageOS\DigitalSignature\Api\Data\DocumentInterface[]
     */
    private function getDocumentsForOrder(int $orderId): array
    {
        $objectManager = Bootstrap::getObjectManager();
        $searchCriteria = $objectManager->get(SearchCriteriaBuilder::class)
            ->addFilter('order_id', $orderId)
            ->create();

        return $objectManager->get(DocumentRepositoryInterface::class)
            ->getList($searchCriteria)
            ->getItems();
    }
}
