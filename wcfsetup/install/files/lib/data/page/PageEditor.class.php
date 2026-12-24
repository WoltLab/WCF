<?php

namespace wcf\data\page;

use wcf\command\page\WritePageTemplate;
use wcf\data\DatabaseObjectEditor;
use wcf\data\IEditableCachedObject;

/**
 * Provides functions to edit pages.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `PageBuilder` instead.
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

        new WritePageTemplate($this->getDecoratedObject(), $languageID ?: null, $content)();
    }

    #[\Override]
    public static function resetCache()
    {
        PageBuilder::resetCache();
    }

    /**
     * Returns true if given custom url is unique, ignoring the custom urls of
     * the page with the id `$excludedPageID`.
     *
     * @return      bool
     */
    public static function isUniqueCustomUrl(string $customURL, int $packageID = 1, int $excludedPageID = 0)
    {
        return Page::isUniqueCustomUrl($customURL, $packageID, $excludedPageID);
    }
}
