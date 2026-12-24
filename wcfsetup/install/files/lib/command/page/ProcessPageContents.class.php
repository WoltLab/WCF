<?php

namespace wcf\command\page;

use wcf\data\page\Page;
use wcf\data\page\PageEditor;
use wcf\system\html\simple\HtmlSimpleParser;
use wcf\system\search\SearchIndexManager;

/**
 * Updates the data that is derived from the contents of a page: the search
 * index, the simple placeholders embedded in raw html and the template files.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ProcessPageContents
{
    public function __construct(
        private readonly Page $page,
    ) {}

    public function __invoke(): void
    {
        foreach ($this->page->getPageContents() as $pageContent) {
            $content = $pageContent->content ?? '';

            if ($this->page->pageType === 'text' || $this->page->pageType === 'html') {
                SearchIndexManager::getInstance()->set(
                    'com.woltlab.wcf.page',
                    $pageContent->pageContentID,
                    $content,
                    $pageContent->title,
                    0,
                    null,
                    '',
                    $pageContent->languageID
                );
            }

            if ($this->page->pageType === 'html' || $this->page->pageType === 'tpl') {
                HtmlSimpleParser::getInstance()->parse(
                    'com.woltlab.wcf.page.content',
                    $pageContent->pageContentID,
                    $content
                );
            }

            if ($this->page->pageType === 'tpl') {
                new PageEditor($this->page)->updateTemplate($pageContent->languageID, $content);
            }
        }
    }
}
