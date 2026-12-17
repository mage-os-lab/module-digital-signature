<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Plugin\Checkout;

use Magento\Checkout\Api\GuestPaymentInformationManagementInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Model\QuoteIdMaskFactory;
use MageOS\DigitalSignature\Model\Service\PaymentSignaturePreferenceApplier;

/**
 * Guest checkout: same as PaymentInformationManagementPlugin, but the
 * cart id received here is the masked quote id and needs resolving to
 * the real quote entity id first.
 */
class GuestPaymentInformationManagementPlugin
{
    public function __construct(
        private readonly PaymentSignaturePreferenceApplier $applier,
        private readonly QuoteIdMaskFactory $quoteIdMaskFactory
    ) {
    }

    /**
     * @param string $cartId
     * @param string $email
     * @param AddressInterface|null $billingAddress
     * @return array{0: string, 1: string, 2: PaymentInterface, 3: AddressInterface|null}
     */
    public function beforeSavePaymentInformationAndPlaceOrder(
        GuestPaymentInformationManagementInterface $subject,
        $cartId,
        $email,
        PaymentInterface $paymentMethod,
        ?AddressInterface $billingAddress = null
    ): array {
        $quoteIdMask = $this->quoteIdMaskFactory->create()->load($cartId, 'masked_id');
        if ($quoteIdMask->getQuoteId()) {
            $this->applier->apply((int)$quoteIdMask->getQuoteId(), $paymentMethod);
        }

        return [$cartId, $email, $paymentMethod, $billingAddress];
    }
}
