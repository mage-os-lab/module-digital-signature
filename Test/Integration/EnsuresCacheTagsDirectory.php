<?php
declare(strict_types=1);

namespace MageOS\DigitalSignature\Test\Integration;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\TestFramework\Helper\Bootstrap;

/**
 * colinmollenhour/cache-backend-file, Magento's default file cache backend, expects
 * var/cache/mage-tags to already exist and never creates it itself. Some integration
 * test sandboxes (seen on magento/project-community-edition:2.4.7-p10 in CI) don't
 * pre-create it, so the first cache tag write - triggered by saving any product, order
 * or category - throws a stream of "fopen(.../var/cache/mage-tags/...): Failed to open
 * stream" warnings, which PHPUnit promotes to errors. Not specific to this module: any
 * integration test that saves one of those entities in that sandbox hits it.
 */
trait EnsuresCacheTagsDirectory
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        Bootstrap::getObjectManager()
            ->get(Filesystem::class)
            ->getDirectoryWrite(DirectoryList::CACHE)
            ->create('mage-tags');
    }
}
