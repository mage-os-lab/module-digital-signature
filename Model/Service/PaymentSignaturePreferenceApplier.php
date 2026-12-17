<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Model\Service;

use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Psr\Log\LoggerInterface;

/**
 * Applies the signature opt-in choice carried as a payment extension
 * attribute (see etc/extension_attributes.xml) to the quote, synchronously,
 * inside the same request that places the order. This is the authoritative
 * write: unlike the separate async AJAX save triggered by the checkbox
 * (SetRequested controller), it cannot race with order placement because it
 * runs in a "before" plugin on the very method that converts the quote to
 * an order.
 */
class PaymentSignaturePreferenceApplier
{
    public function __construct(
        private readonly CartRepositoryInterface $cartRepository,
        private readonly LoggerInterface $logger
    ) {
    }

    public function apply(int $quoteId, PaymentInterface $paymentMethod): void
    {
        $extensionAttributes = $paymentMethod->getExtensionAttributes();
        if ($extensionAttributes === null || $extensionAttributes->getDigitalsignatureRequested() === null) {
            return;
        }

        try {
            $quote = $this->cartRepository->get($quoteId);
            $quote->setData(
                'digitalsignature_requested',
                $extensionAttributes->getDigitalsignatureRequested() ? 1 : 0
            );
            $this->cartRepository->save($quote);
        } catch (\Exception $e) {
            $this->logger->error('DigitalSignature: error applying signature preference to quote: ' . $e->getMessage());
        }
    }
}
