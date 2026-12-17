<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;

/**
 * See etc/events.xml for why this runs on submit_before instead of relying
 * on etc/fieldset.xml alone.
 */
class CopySignaturePreferenceToOrder implements ObserverInterface
{
    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        $quote = $observer->getEvent()->getData('quote');
        if (!$order instanceof Order || !$quote instanceof Quote) {
            return;
        }
        $order->setData('digitalsignature_requested', $quote->getData('digitalsignature_requested'));
    }
}
