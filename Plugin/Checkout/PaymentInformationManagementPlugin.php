<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Plugin\Checkout;

use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use MageOS\DigitalSignature\Model\Service\PaymentSignaturePreferenceApplier;

/**
 * Logged-in customer checkout: applies the signature opt-in extension
 * attribute to the quote before the order is placed. See
 * PaymentSignaturePreferenceApplier for why this must happen here rather
 * than via the separate async checkbox save.
 */
class PaymentInformationManagementPlugin
{
    public function __construct(
        private readonly PaymentSignaturePreferenceApplier $applier
    ) {
    }

    /**
     * @param int $cartId
     * @param AddressInterface|null $billingAddress
     * @return array{0: int, 1: PaymentInterface, 2: AddressInterface|null}
     */
    public function beforeSavePaymentInformationAndPlaceOrder(
        PaymentInformationManagementInterface $subject,
        $cartId,
        PaymentInterface $paymentMethod,
        ?AddressInterface $billingAddress = null
    ): array {
        $this->applier->apply((int)$cartId, $paymentMethod);

        return [$cartId, $paymentMethod, $billingAddress];
    }
}
