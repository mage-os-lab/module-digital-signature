<?php
declare(strict_types=1);

/**
 * colinmollenhour/cache-backend-file expects var/cache/mage-tags to already exist and
 * never creates it itself. Some integration test sandboxes don't pre-create it, so the
 * first cache tag write - triggered by saving any product, order or category, including
 * from another @magentoDataFixture - throws. Listed first in @magentoDataFixture so it
 * runs before any fixture that saves an entity: @magentoDataFixture itself is applied by
 * a PHPUnit listener before setUp()/setUpBeforeClass(), so creating the directory there
 * is too late for fixture-driven saves.
 */
\Magento\TestFramework\Helper\Bootstrap::getObjectManager()
    ->get(\Magento\Framework\Filesystem::class)
    ->getDirectoryWrite(\Magento\Framework\App\Filesystem\DirectoryList::CACHE)
    ->create('mage-tags');
