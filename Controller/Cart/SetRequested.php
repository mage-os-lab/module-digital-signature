<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Controller\Cart;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use Psr\Log\LoggerInterface;

/**
 * Persists on the quote the customer's choice "I want the contract to sign".
 * Called via AJAX (POST, form key) from the Luma and Hyva checkbox on cart/
 * minicart/checkout. The final validation remains server-side at order placement.
 */
class SetRequested implements HttpPostActionInterface
{
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly CartRepositoryInterface $quoteRepository,
        private readonly JsonFactory $resultJsonFactory,
        private readonly \Magento\Framework\App\RequestInterface $request,
        private readonly LoggerInterface $logger,
        private readonly QuoteResource $quoteResource
    ) {
    }

    public function execute(): ResultInterface
    {
        $result = $this->resultJsonFactory->create();
        $requested = $this->request->getParam('requested');
        $requested = ($requested === '1' || $requested === 1 || $requested === true || $requested === 'true');

        try {
            $quote = $this->checkoutSession->getQuote();
            if (!$quote->getId()) {
                return $result->setData(['success' => false, 'message' => __('Cart not available.')]);
            }
            $value = $requested ? 1 : 0;
            $quote->setData('digitalsignature_requested', $value);
            $this->quoteRepository->save($quote);
            $this->forcePersistRequestedFlag($quote, $value);

            return $result->setData(['success' => true, 'requested' => $requested]);
        } catch (\Exception $e) {
            $this->logger->error('DigitalSignature: error saving signature opt-in: ' . $e->getMessage());

            return $result->setData(['success' => false, 'message' => __('Unable to save your choice.')]);
        }
    }

    /**
     * Workaround for a Magento/Mage-OS core defect: Magento\Quote\Model\ResourceModel\Quote
     * extends VersionControl\AbstractDb, whose change-detection
     * (VersionControl\Snapshot::isModified()) compares old and new column values with a
     * loose "!=" instead of a type-aware check. In PHP, `0 != null` is false, so a
     * NULL -> 0 transition on this nullable column is never recognised as a change; if
     * it is the only field touched in a given save (exactly this controller's case),
     * Magento silently skips the whole UPDATE. Writing the column directly, independent
     * of that broken change-detection, guarantees persistence regardless of the
     * quote's prior value. See docs/internal/report-versioncontrol-snapshot-null-zero.md
     * for the full root-cause analysis and a minimal, module-independent reproduction.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param int $value
     * @return void
     */
    private function forcePersistRequestedFlag(\Magento\Quote\Model\Quote $quote, int $value): void
    {
        $this->quoteResource->getConnection()->update(
            $this->quoteResource->getMainTable(),
            ['digitalsignature_requested' => $value],
            [$this->quoteResource->getIdFieldName() . ' = ?' => $quote->getId()]
        );
    }
}
