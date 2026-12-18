<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Test\Integration\Observer;

use MageOS\DigitalSignature\Api\Data\TemplateInterface;
use MageOS\DigitalSignature\Api\DocumentRepositoryInterface;
use MageOS\DigitalSignature\Api\TemplateRepositoryInterface;
use MageOS\DigitalSignature\Model\TemplateFactory;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\Sales\Api\InvoiceManagementInterface;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\DigitalSignature\Test\Integration\EnsuresCacheTagsDirectory;
use PHPUnit\Framework\TestCase;

/**
 * Exercises etc/events.xml binding sales_order_invoice_save_after to
 * Observer\InvoiceCreated, in particular the "only on first creation" guard
 * (isObjectNew() / getOrigData('entity_id')): a unit test can assert that
 * guard in isolation, but only a real save-then-save-again against the
 * database proves it holds through Magento's actual persistence lifecycle.
 *
 * @magentoDbIsolation enabled
 */
class InvoiceCreatedTriggerTest extends TestCase
{
    use EnsuresCacheTagsDirectory;


    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     * @magentoConfigFixture current_store digital_signature/general/enabled 1
     * @magentoConfigFixture current_store digital_signature/general/default_trigger invoice_created
     * @magentoConfigFixture current_store digital_signature/general/provider dummy
     * @magentoConfigFixture current_store digital_signature/audit_trail/data_collection 0
     */
    public function testDocumentIsCreatedOnceOnInvoiceCreationNotOnSubsequentSaves(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $objectManager->get(OrderInterfaceFactory::class)->create()->loadByIncrementId('100000001');

        $template = $objectManager->get(TemplateFactory::class)->create();
        $template->setName('Integration test invoice template')
            ->setIsActive(true)
            ->setIsRequired(true)
            ->setScope(TemplateInterface::SCOPE_CART)
            ->setTriggerCode(null);
        $objectManager->get(TemplateRepositoryInterface::class)->save($template);

        $invoiceRepository = $objectManager->get(InvoiceRepositoryInterface::class);
        $invoice = $objectManager->get(InvoiceManagementInterface::class)->prepareInvoice($order);
        $invoice->register();
        $invoiceRepository->save($invoice);

        $orderId = (int)$order->getEntityId();
        $searchCriteria = $objectManager->get(SearchCriteriaBuilder::class)
            ->addFilter('order_id', $orderId)
            ->create();
        $documentRepository = $objectManager->get(DocumentRepositoryInterface::class);

        self::assertCount(
            1,
            $documentRepository->getList($searchCriteria)->getItems(),
            'Registering and saving a new invoice must create exactly one document.'
        );

        // Reload so the entity is no longer "new" and getOrigData('entity_id') is set,
        // mirroring any later update to the same invoice (e.g. a comment or status change).
        $invoice = $invoiceRepository->get($invoice->getEntityId());
        $invoiceRepository->save($invoice);

        self::assertCount(
            1,
            $documentRepository->getList($searchCriteria)->getItems(),
            'Saving the same invoice again must not create a second document.'
        );
    }
}
