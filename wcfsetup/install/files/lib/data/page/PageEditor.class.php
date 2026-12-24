<?php

namespace wcf\data\page;

use wcf\data\box\BoxEditor;
use wcf\data\DatabaseObjectEditor;
use wcf\data\IEditableCachedObject;
use wcf\data\package\PackageCache;
use wcf\system\cache\builder\MenuCacheBuilder;
use wcf\system\cache\builder\RoutingCacheBuilder;
use wcf\system\cache\eager\PageRowCache;
use wcf\system\request\ControllerMap;
use wcf\system\WCF;
use wcf\util\FileUtil;

/**
 * Provides functions to edit pages.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @mixin       Page
 * @extends DatabaseObjectEditor<Page>
 * @implements IEditableCachedObject<Page>
 */
class PageEditor extends DatabaseObjectEditor implements IEditableCachedObject
{
    /**
     * @inheritDoc
     */
    protected static $baseClass = Page::class;

    /**
     * Creates or updates the page's template file.
     *
     * @return void
     */
    public function updateTemplate(?int $languageID, string $content)
    {
        if ($this->pageType !== 'tpl') {
            throw new \RuntimeException("Only tpl-type pages support template files.");
        }

        $filename = \WCF_DIR . 'templates/' . $this->getTplName(($languageID ?: null)) . '.tpl';
        \file_put_contents($filename, $content);
        WCF::resetZendOpcache($filename);
    }

    #[\Override]
    public static function resetCache()
    {
        RoutingCacheBuilder::getInstance()->reset();
        new PageRowCache()->rebuild();
        MenuCacheBuilder::getInstance()->reset();

        // Pages carry the box assignments and custom box show order.
        BoxEditor::resetCache();
    }

    /**
     * Returns true if given custom url is unique, ignoring the custom urls of
     * the page with the id `$excludedPageID`.
     *
     * @return      bool
     */
    public static function isUniqueCustomUrl(string $customURL, int $packageID = 1, int $excludedPageID = 0)
    {
        // check controller
        $package = PackageCache::getInstance()->getPackage($packageID);
        $packageDir = FileUtil::addTrailingSlash(FileUtil::getRealPath(\WCF_DIR . $package->packageDir));

        $files = \array_merge(
            \glob($packageDir . 'lib/action/*.php'),
            \glob($packageDir . 'lib/form/*.php'),
            \glob($packageDir . 'lib/page/*.php')
        );
        foreach ($files as $file) {
            $filename = \preg_replace('/(Action|Page|Form)(\.class)?\.php$/', '', \basename($file));
            if ($customURL === ControllerMap::transformController($filename)) {
                return false;
            }
        }

        // check custom controller urls
        $sql = "SELECT  COUNT(*) AS count
                FROM    wcf1_page
                WHERE   controllerCustomURL = ?
                    AND applicationPackageID = ?
                    AND pageID <> ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$customURL, $packageID, $excludedPageID]);
        if ($statement->fetchSingleColumn() > 0) {
            return false;
        }

        // check custom urls
        $sql = "SELECT  COUNT(*) AS count
                FROM    wcf1_page_content
                WHERE   customURL = ?
                    AND pageID IN (
                        SELECT  pageID
                        FROM    wcf1_page
                        WHERE   applicationPackageID = ?
                            AND pageID <> ?
                    )";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$customURL, $packageID, $excludedPageID]);
        if ($statement->fetchSingleColumn() > 0) {
            return false;
        }

        return true;
    }
}
