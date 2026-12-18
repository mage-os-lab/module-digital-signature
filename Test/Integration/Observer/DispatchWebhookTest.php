<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Test\Integration\Observer;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\DigitalSignature\Api\Data\DocumentInterface;
use MageOS\DigitalSignature\Api\Data\WebhookSubscriptionInterface;
use MageOS\DigitalSignature\Api\DocumentRepositoryInterface;
use MageOS\DigitalSignature\Api\WebhookSubscriptionRepositoryInterface;
use MageOS\DigitalSignature\Model\ResourceModel\WebhookDelivery as WebhookDeliveryResource;
use MageOS\DigitalSignature\Test\Integration\EnsuresCacheTagsDirectory;
use PHPUnit\Framework\TestCase;

/**
 * Exercises the real wiring behind the webhook dispatch feature: etc/events.xml
 * binding mageos_digitalsignature_document_status_changed (dispatched by
 * DocumentRepository::addLog only for the 'status_change' log event) to
 * Observer\DispatchWebhook, which reads real WebhookSubscription rows scoped to
 * the document's store and, for each active one, writes a real
 * mageos_digitalsignature_webhook_delivery row with a JSON payload before
 * queuing it. Had 0 unit or integration tests before this: unlike the other
 * observers in this suite, DispatchWebhook's own logic (store scoping,
 * enabled/disabled short-circuits, the create-then-setPayload ordering) was
 * never exercised at all, only its collaborators individually.
 *
 * The queue publish itself (Publisher::publishWebhookDispatch, backed by a
 * db-connection MQ per etc/queue_consumer.xml) is allowed to run for real: it
 * only inserts a queue_message row, no network call, so there is no reason to
 * mock it here.
 *
 * @magentoDbIsolation enabled
 */
class DispatchWebhookTest extends TestCase
{
    use EnsuresCacheTagsDirectory;


    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     * @magentoConfigFixture current_store digital_signature/webhooks/enabled 1
     */
    public function testActiveGlobalSubscriptionReceivesADeliveryWithTheExpectedPayload(): void
    {
        $document = $this->createDocument(storeId: 1);
        $subscription = $this->createSubscription(storeId: null, enabled: true);

        $this->addStatusChangeLog($document, 'pending', 'signed');

        $deliveries = $this->getDeliveriesForDocument((int)$document->getDocumentId());
        self::assertCount(1, $deliveries, 'A global (store_id NULL) subscription must fire for any store.');

        $delivery = reset($deliveries);
        if (!is_array($delivery)) {
            self::fail('Expected a delivery row array.');
        }
        self::assertSame((int)$subscription->getSubscriptionId(), (int)$delivery['subscription_id']);
        self::assertSame('status_changed', $delivery['event_type']);
        self::assertSame(WebhookDeliveryResource::STATUS_PENDING, $delivery['status']);

        $payload = $this->json()->unserialize($delivery['payload']);
        if (!is_array($payload)) {
            self::fail('Expected an array payload.');
        }
        self::assertSame((int)$delivery['delivery_id'], $payload['delivery_id']);
        self::assertSame((int)$document->getDocumentId(), $payload['document_id']);
        self::assertSame('pending', $payload['status_from']);
        self::assertSame('signed', $payload['status_to']);
        self::assertSame('dummy', $payload['provider_code']);
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     * @magentoConfigFixture current_store digital_signature/webhooks/enabled 1
     */
    public function testSubscriptionScopedToAnotherStoreIsNotNotified(): void
    {
        $document = $this->createDocument(storeId: 1);
        $this->createSubscription(storeId: 999, enabled: true);

        $this->addStatusChangeLog($document, 'pending', 'signed');

        self::assertCount(
            0,
            $this->getDeliveriesForDocument((int)$document->getDocumentId()),
            'A subscription scoped to a different store must not fire.'
        );
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     * @magentoConfigFixture current_store digital_signature/webhooks/enabled 1
     */
    public function testDisabledSubscriptionIsNotNotified(): void
    {
        $document = $this->createDocument(storeId: 1);
        $this->createSubscription(storeId: 1, enabled: false);

        $this->addStatusChangeLog($document, 'pending', 'signed');

        self::assertCount(
            0,
            $this->getDeliveriesForDocument((int)$document->getDocumentId()),
            'A disabled subscription must not fire even when it matches the store.'
        );
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     * @magentoConfigFixture current_store digital_signature/webhooks/enabled 0
     */
    public function testNothingHappensWhenWebhooksAreDisabledGlobally(): void
    {
        $document = $this->createDocument(storeId: 1);
        $this->createSubscription(storeId: null, enabled: true);

        $this->addStatusChangeLog($document, 'pending', 'signed');

        self::assertCount(
            0,
            $this->getDeliveriesForDocument((int)$document->getDocumentId()),
            'digital_signature/webhooks/enabled must gate the whole observer, even with an active subscription.'
        );
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/order.php
     * @magentoConfigFixture current_store digital_signature/webhooks/enabled 1
     */
    public function testLogEventsOtherThanStatusChangeDoNotDispatchAWebhook(): void
    {
        $document = $this->createDocument(storeId: 1);
        $this->createSubscription(storeId: null, enabled: true);

        // 'callback' is a real log event (see Controller\Callback\Index) that is not
        // 'status_change' and must not reach DispatchWebhook at all.
        Bootstrap::getObjectManager()->get(DocumentRepositoryInterface::class)
            ->addLog($document, 'callback', null, null, 'Callback received from provider');

        self::assertCount(
            0,
            $this->getDeliveriesForDocument((int)$document->getDocumentId()),
            "DocumentRepository::addLog must only dispatch the webhook event for 'status_change'."
        );
    }

    private function addStatusChangeLog(DocumentInterface $document, string $statusFrom, string $statusTo): void
    {
        Bootstrap::getObjectManager()->get(DocumentRepositoryInterface::class)
            ->addLog($document, 'status_change', $statusFrom, $statusTo);
    }

    private function createDocument(?int $storeId): DocumentInterface
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $objectManager->get(OrderInterfaceFactory::class)->create()->loadByIncrementId('100000001');

        /** @var DocumentInterface $document */
        $document = $objectManager->create(DocumentInterface::class);
        $document->setOrderId((int)$order->getEntityId())
            ->setOrderItemId(0)
            ->setStoreId($storeId)
            ->setProviderCode('dummy')
            ->setStatus('pending')
            ->setIsActive(true)
            ->setTriggerCode('order_placed');

        return $objectManager->get(DocumentRepositoryInterface::class)->save($document);
    }

    private function createSubscription(?int $storeId, bool $enabled): WebhookSubscriptionInterface
    {
        $objectManager = Bootstrap::getObjectManager();
        /** @var WebhookSubscriptionInterface $subscription */
        $subscription = $objectManager->create(WebhookSubscriptionInterface::class);
        $subscription->setStoreId($storeId)
            ->setTargetUrl('https://example.test/webhook')
            ->setSecret('test-secret')
            ->setEnabled($enabled);

        return $objectManager->get(WebhookSubscriptionRepositoryInterface::class)->save($subscription);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getDeliveriesForDocument(int $documentId): array
    {
        $resource = Bootstrap::getObjectManager()->get(WebhookDeliveryResource::class);
        $connection = $resource->getConnection();
        $select = $connection->select()
            ->from($resource->getMainTable())
            ->where('document_id = ?', $documentId);

        return $connection->fetchAll($select);
    }

    private function json(): Json
    {
        return Bootstrap::getObjectManager()->get(Json::class);
    }
}
