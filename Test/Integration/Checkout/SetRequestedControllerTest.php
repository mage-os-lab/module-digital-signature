<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Test\Integration\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\DigitalSignature\Controller\Cart\SetRequested;
use MageOS\DigitalSignature\Test\Integration\EnsuresCacheTagsDirectory;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Covers the workaround for a Magento/Mage-OS core defect:
 * Magento\Quote\Model\ResourceModel\Quote extends VersionControl\AbstractDb, whose
 * change-detection (VersionControl\Snapshot::isModified()) compares the old and new
 * value of every column with a loose "!=" instead of a type-aware check. In PHP,
 * `0 != null` is false, so a NULL -> 0 transition on the nullable
 * digitalsignature_requested column is never recognised as a change; if it is the
 * only field touched in that save (exactly this controller's case), the whole UPDATE
 * is silently skipped. See docs/internal/report-versioncontrol-snapshot-null-zero.md
 * for the full root-cause analysis and a minimal, module-independent reproduction.
 *
 * @magentoAppArea frontend
 * @magentoDbIsolation enabled
 */
class SetRequestedControllerTest extends TestCase
{
    use EnsuresCacheTagsDirectory;

    /**
     * @magentoDataFixture MageOS_DigitalSignature::Test/Integration/_files/ensure_cache_tags_directory.php
     */
    public function testDeselectingPersistsZeroWhenFieldStartsAsNull(): void
    {
        $objectManager = Bootstrap::getObjectManager();

        $createdQuote = $this->createGuestQuoteWithNullSignatureFlag();

        // Reload fresh, as a real new HTTP request would via CheckoutSession->getQuote():
        // the quote object the controller sees must not be the same long-lived PHP
        // object collectTotals() just finished mutating in memory, or it can trigger
        // unrelated changes elsewhere on the entity and mask the bug under test.
        /** @var CartRepositoryInterface $quoteRepository */
        $quoteRepository = $objectManager->create(CartRepositoryInterface::class);
        $quote = $quoteRepository->get((int) $createdQuote->getId());
        $this->assertNull(
            $quote->getData('digitalsignature_requested'),
            'Precondition: the column must start out NULL for this test to prove anything.'
        );

        $checkoutSession = $objectManager->get(CheckoutSession::class);
        $checkoutSession->replaceQuote($quote);

        $controller = $this->createController($objectManager, 'requested', '0');
        $result = $controller->execute();

        /** @var \Magento\Framework\App\Response\Http $response */
        $response = $objectManager->create(\Magento\Framework\App\Response\Http::class);
        $result->renderResult($response);
        $data = json_decode((string) $response->getBody(), true);

        $this->assertTrue($data['success'] ?? null, 'Controller must report success.');
        $this->assertFalse($data['requested'] ?? null, 'Controller must echo back the deselected state.');

        /** @var CartRepositoryInterface $quoteRepository */
        $quoteRepository = $objectManager->create(CartRepositoryInterface::class);
        $reloaded = $quoteRepository->get((int) $quote->getId());

        $this->assertNotNull(
            $reloaded->getData('digitalsignature_requested'),
            'digitalsignature_requested must be persisted, not left as NULL, after deselecting.'
        );
        $this->assertEquals(
            0,
            $reloaded->getData('digitalsignature_requested'),
            'digitalsignature_requested must be persisted as 0 after deselecting.'
        );
    }

    /**
     * Saves through CartRepositoryInterface, exactly like the controller does, so the
     * fixture's own save already runs collectTotals() once and "settles" every field
     * collectTotals() would otherwise touch for the first time (customer group/tax
     * class resolution, totals, trigger_recollect, ...). Settling those here isolates
     * the controller's own save to a genuine single-field change - digitalsignature_
     * requested going from NULL to 0 - which is exactly the real-world shape of the
     * bug (an already-settled cart, the user only ever toggles this one checkbox).
     * A direct $quote->save() here would skip collectTotals() entirely, so the
     * controller's save would be its first run instead and would legitimately change
     * other fields too, masking this specific NULL -> 0 defect.
     */
    private function createGuestQuoteWithNullSignatureFlag(): Quote
    {
        $objectManager = Bootstrap::getObjectManager();

        /** @var Quote $quote */
        $quote = $objectManager->create(Quote::class);
        $quote->setStoreId(1)
            ->setIsActive(true)
            ->setCustomerIsGuest(true);

        /** @var CartRepositoryInterface $quoteRepository */
        $quoteRepository = $objectManager->create(CartRepositoryInterface::class);
        $quoteRepository->save($quote);

        return $quote;
    }

    private function createController(
        \Magento\Framework\ObjectManagerInterface $objectManager,
        string $paramName,
        string $paramValue
    ): SetRequested {
        $request = new class ($paramName, $paramValue) implements RequestInterface {
            public function __construct(private string $name, private string $value)
            {
            }

            public function getParam($key, $defaultValue = null)
            {
                return $key === $this->name ? $this->value : $defaultValue;
            }

            public function setParams(array $params)
            {
                return $this;
            }

            public function getParams()
            {
                return [$this->name => $this->value];
            }

            public function getCookie($name, $default)
            {
                return $default;
            }

            public function isSecure()
            {
                return false;
            }

            public function getModuleName()
            {
                return '';
            }

            public function setModuleName($name)
            {
                return $this;
            }

            public function getActionName()
            {
                return '';
            }

            public function setActionName($name)
            {
                return $this;
            }
        };

        return new SetRequested(
            $objectManager->get(CheckoutSession::class),
            $objectManager->create(CartRepositoryInterface::class),
            $objectManager->get(JsonFactory::class),
            $request,
            $objectManager->get(LoggerInterface::class)
        );
    }
}
