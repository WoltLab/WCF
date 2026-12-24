<?php

namespace wcf\command\page;

use wcf\data\page\Page;
use wcf\data\page\PageBuilder;
use wcf\event\page\PageDeleted;
use wcf\event\page\PageDeleting;
use wcf\system\comment\CommentHandler;
use wcf\system\event\EventHandler;
use wcf\system\message\embedded\object\MessageEmbeddedObjectManager;
use wcf\system\search\SearchIndexManager;

/**
 * Deletes a page and all of its associated data.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeletePage
{
    public function __construct(
        private readonly Page $page,
    ) {}

    public function __invoke(): void
    {
        EventHandler::getInstance()->fire(new PageDeleting($this->page));

        // The contents are removed by the foreign key.
        $pageContentIDs = $templateFiles = [];
        foreach ($this->page->getPageContents() as $pageContent) {
            $pageContentIDs[] = $pageContent->pageContentID;

            if ($this->page->pageType === 'tpl') {
                $templateFiles[] = \WCF_DIR . 'templates/' . $this->page->getTplName($pageContent->languageID) . '.tpl';
            }
        }

        PageBuilder::delete($this->page);

        foreach ($templateFiles as $templateFile) {
            if (\file_exists($templateFile)) {
                @\unlink($templateFile);
            }
        }

        CommentHandler::getInstance()->deleteObjects('com.woltlab.wcf.page', [$this->page->pageID]);

        if ($pageContentIDs !== []) {
            SearchIndexManager::getInstance()->delete('com.woltlab.wcf.page', $pageContentIDs);
            MessageEmbeddedObjectManager::getInstance()->removeObjects('com.woltlab.wcf.page.content', $pageContentIDs);
        }

        PageBuilder::resetCache();

        EventHandler::getInstance()->fire(new PageDeleted($this->page));
    }
}
