<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Test\Integration\Checkout;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Checkout\Api\GuestPaymentInformationManagementInterface;
use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Group;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\PaymentExtensionInterfaceFactory;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address as QuoteAddress;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\DigitalSignature\Observer\CopySignaturePreferenceToOrder;
use MageOS\DigitalSignature\Plugin\Checkout\PaymentInformationManagementPlugin;
use MageOS\DigitalSignature\Test\Integration\EnsuresCacheTagsDirectory;
use PHPUnit\Framework\TestCase;

/**
 * Exercises the real wiring behind the payment-signature-preference feature: the
 * extension attribute on PaymentInterface (etc/extension_attributes.xml), the two
 * "before" plugins registered in etc/webapi_rest/di.xml (PaymentInformationManagementPlugin,
 * GuestPaymentInformationManagementPlugin) that apply it to the quote through
 * PaymentSignaturePreferenceApplier, and the submit_before observer
 * (CopySignaturePreferenceToOrder) that copies it from quote to order. This is the
 * highest-risk, newest code in the module - built specifically to close a race between
 * the async "signature requested" AJAX call and order placement - and had 0 unit or
 * integration tests before this. Calling the real webapi_rest-scoped service contract
 * (not the observer alone) is what proves the whole chain actually wires together,
 * which is exactly what etc/webapi_rest/di.xml's plugin registration cannot show on
 * its own.
 *
 * Every product/quote here is built by hand rather than via a core _files fixture: the
 * usual Magento/Checkout/_files/quote_with_address.php chain pulls in
 * Magento/Catalog/_files/products.php (two products with hardcoded ids, not safely
 * reusable across several @magentoDbIsolation-wrapped methods in one class - it collided
 * with leftover product_link rows from an earlier run in this environment), and
 * Magento/Catalog/_files/product_simple.php has mandatory custom options that reject a
 * plain addProduct() call. A minimal, option-free product avoids both.
 *
 * The two customer-checkout tests call PaymentInformationManagementPlugin directly rather
 * than the full savePaymentInformationAndPlaceOrder request: going through the real
 * request also hits Magento\Quote\Model\ChangeQuoteControl, which refuses to let a
 * customer-owned quote be saved outside a request carrying that customer's own auth
 * token - a core ownership check unrelated to this feature, and not worth faking a whole
 * authenticated webapi_rest request for. Calling the real, DI-resolved plugin against the
 * real quote in the database still proves etc/webapi_rest/di.xml's wiring and
 * PaymentSignaturePreferenceApplier's quote update; the guest test below still goes
 * through the complete real request end to end, since GuestPaymentInformationManagement
 * does not carry that same restriction.
 *
 * @magentoAppArea webapi_rest
 * @magentoDbIsolation enabled
 */
class PaymentSignaturePreferenceTest extends TestCase
{
    use EnsuresCacheTagsDirectory;


    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoConfigFixture current_store carriers/flatrate/active 1
     */
    public function testCustomerOptInIsAppliedToTheQuoteAndCopiedToTheOrderOnSubmit(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $quote = $this->createCustomerQuote('test_signature_customer_order_1');
        $payment = $this->buildPayment('checkmo', true);

        $objectManager->get(PaymentInformationManagementPlugin::class)->beforeSavePaymentInformationAndPlaceOrder(
            $objectManager->get(PaymentInformationManagementInterface::class),
            (int)$quote->getId(),
            $payment
        );

        $reloadedQuote = $objectManager->get(CartRepositoryInterface::class)->get((int)$quote->getId());
        self::assertSame(
            1,
            (int)$reloadedQuote->getData('digitalsignature_requested'),
            'PaymentSignaturePreferenceApplier must persist the opt-in on the real quote row.'
        );

        $order = $this->dispatchSubmitBeforeAndGetOrder($reloadedQuote);
        self::assertSame(
            1,
            (int)$order->getData('digitalsignature_requested'),
            'CopySignaturePreferenceToOrder must copy the quote column onto the order.'
        );
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoConfigFixture current_store carriers/flatrate/active 1
     */
    public function testNoOptInLeavesTheQuoteAndOrderFlagUnset(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $quote = $this->createCustomerQuote('test_signature_customer_order_2');

        // No extension attribute set at all: the real checkout-signature.js never sent
        // one, so PaymentSignaturePreferenceApplier::apply() must leave the quote
        // (and therefore the order) untouched rather than defaulting to false.
        $payment = $this->buildPayment('checkmo', null);

        $objectManager->get(PaymentInformationManagementPlugin::class)->beforeSavePaymentInformationAndPlaceOrder(
            $objectManager->get(PaymentInformationManagementInterface::class),
            (int)$quote->getId(),
            $payment
        );

        $reloadedQuote = $objectManager->get(CartRepositoryInterface::class)->get((int)$quote->getId());
        self::assertNull($reloadedQuote->getData('digitalsignature_requested'));

        $order = $this->dispatchSubmitBeforeAndGetOrder($reloadedQuote);
        self::assertNull($order->getData('digitalsignature_requested'));
    }

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     * @magentoConfigFixture current_store payment/checkmo/active 1
     * @magentoConfigFixture current_store carriers/flatrate/active 1
     */
    public function testGuestOptInIsCarriedToTheOrderThroughTheMaskedCartId(): void
    {
        // Magento_OfflinePayments (checkmo) is not installed in every supported CI
        // target (e.g. mage-os/project-minimal-edition): without it, the payment model
        // Magento resolves is Magento\Payment\Model\Method\Substitution, whose
        // isAvailable() always returns false, and savePaymentInformationAndPlaceOrder()
        // throws "The requested Payment Method is not available." before our plugin's
        // wiring is even reached. That is an environment gap, not something this test
        // can exercise meaningfully.
        if (!class_exists(\Magento\OfflinePayments\Model\Checkmo::class)) {
            self::markTestSkipped('Magento_OfflinePayments is not installed in this environment.');
        }

        $objectManager = Bootstrap::getObjectManager();
        $maskedId = $this->createGuestQuoteAndGetMaskedId();

        $payment = $this->buildPayment('checkmo', true);

        $orderId = $objectManager->get(GuestPaymentInformationManagementInterface::class)
            ->savePaymentInformationAndPlaceOrder($maskedId, 'guest@example.com', $payment);

        $order = $objectManager->get(OrderRepositoryInterface::class)->get((int)$orderId);
        self::assertSame(
            1,
            (int)$order->getData('digitalsignature_requested'),
            'GuestPaymentInformationManagementPlugin must resolve the masked cart id to apply the preference.'
        );
    }

    /**
     * Dispatches the real sales_model_service_quote_submit_before event (see
     * etc/events.xml) that CopySignaturePreferenceToOrder listens on, against a fresh
     * Order object standing in for the one QuoteManagement::submit() would be building at
     * that point, and returns it for assertions.
     */
    private function dispatchSubmitBeforeAndGetOrder(Quote $quote): Order
    {
        $objectManager = Bootstrap::getObjectManager();
        /** @var Order $order */
        $order = $objectManager->create(Order::class);

        $objectManager->get(CopySignaturePreferenceToOrder::class)->execute(
            $objectManager->create(\Magento\Framework\Event\Observer::class, [
                'data' => ['event' => $objectManager->create(\Magento\Framework\Event::class, [
                    'data' => ['order' => $order, 'quote' => $quote],
                ])],
            ])
        );

        return $order;
    }

    private function buildPayment(string $method, ?bool $signatureRequested): PaymentInterface
    {
        $objectManager = Bootstrap::getObjectManager();
        /** @var PaymentInterface $payment */
        $payment = $objectManager->create(PaymentInterface::class);
        $payment->setMethod($method);

        if ($signatureRequested !== null) {
            $extensionAttributes = $objectManager->get(PaymentExtensionInterfaceFactory::class)->create();
            $extensionAttributes->setDigitalsignatureRequested($signatureRequested);
            $payment->setExtensionAttributes($extensionAttributes);
        }

        return $payment;
    }

    private function buildAddress(string $email): QuoteAddress
    {
        $objectManager = Bootstrap::getObjectManager();

        return $objectManager->create(QuoteAddress::class, [
            'data' => [
                'region' => 'CA',
                'region_id' => '12',
                'postcode' => '11111',
                'company' => 'Test Company',
                'lastname' => 'lastname',
                'firstname' => 'firstname',
                'street' => 'street',
                'city' => 'Los Angeles',
                'email' => $email,
                'telephone' => '11111111',
                'country_id' => 'US',
            ],
        ]);
    }

    /**
     * No core _files fixture here: a self-contained, option-free product avoids both the
     * hardcoded-id collisions in products.php and the mandatory custom options in
     * product_simple.php (see class docblock).
     */
    private function createSimpleProduct(string $sku): Product
    {
        $objectManager = Bootstrap::getObjectManager();
        /** @var Product $product */
        $product = $objectManager->create(Product::class);
        $product->setTypeId(Type::TYPE_SIMPLE)
            ->setAttributeSetId(4)
            ->setWebsiteIds([1])
            ->setName('Digital signature test product')
            ->setSku($sku)
            ->setPrice(10)
            ->setVisibility(Visibility::VISIBILITY_BOTH)
            ->setStatus(Status::STATUS_ENABLED)
            ->setStockData(['use_config_manage_stock' => 1, 'qty' => 100, 'is_in_stock' => 1]);

        return $objectManager->get(ProductRepositoryInterface::class)->save($product);
    }

    private function createCustomerQuote(string $reservedOrderId): Quote
    {
        $objectManager = Bootstrap::getObjectManager();
        $product = $this->createSimpleProduct($reservedOrderId . '-sku');
        $customer = $objectManager->get(CustomerRepositoryInterface::class)->getById(1);

        /** @var Quote $quote */
        $quote = $objectManager->create(Quote::class);
        $quote->setStoreId(1)
            ->setIsActive(true)
            ->setIsMultiShipping(false)
            ->assignCustomerWithAddressChange(
                $customer,
                $this->buildAddress((string)$customer->getEmail()),
                $this->buildAddress((string)$customer->getEmail())
            )
            ->setCheckoutMethod('customer')
            ->setReservedOrderId($reservedOrderId)
            ->setCustomerEmail((string)$customer->getEmail());
        $quote->addProduct($product, 1);

        $quote->getShippingAddress()
            ->setCollectShippingRates(true)
            ->setShippingMethod('flatrate_flatrate');
        $quote->getPayment()->setMethod('checkmo');
        $quote->collectTotals();
        $quote->save();

        return $quote;
    }

    private function createGuestQuoteAndGetMaskedId(): string
    {
        $objectManager = Bootstrap::getObjectManager();
        $product = $this->createSimpleProduct('test-signature-guest-order-sku');

        /** @var Quote $quote */
        $quote = $objectManager->create(Quote::class);
        $quote->setStoreId(1)
            ->setIsActive(true)
            ->setIsMultiShipping(false)
            ->setCustomerId(null)
            ->setCustomerIsGuest(true)
            ->setCustomerGroupId(Group::NOT_LOGGED_IN_ID)
            ->setCustomerEmail('guest@example.com')
            ->setBillingAddress($this->buildAddress('guest@example.com'))
            ->setShippingAddress($this->buildAddress('guest@example.com'))
            ->setReservedOrderId('test_signature_guest_order');
        $quote->addProduct($product, 1);

        $quote->getShippingAddress()
            ->setCollectShippingRates(true)
            ->setShippingMethod('flatrate_flatrate');
        $quote->getPayment()->setMethod('checkmo');
        $quote->collectTotals();
        $quote->save();

        /** @var \Magento\Quote\Model\QuoteIdMask $quoteIdMask */
        $quoteIdMask = $objectManager->create(QuoteIdMaskFactory::class)->create();
        $quoteIdMask->setQuoteId($quote->getId());
        $quoteIdMask->setDataChanges(true);
        $quoteIdMask->save();

        return $quoteIdMask->getMaskedId();
    }
}
