<?php

namespace wcf\command\page;

use wcf\data\page\content\PageContent;
use wcf\data\page\content\PageContentBuilder;
use wcf\data\page\Page;
use wcf\data\page\PageBuilder;
use wcf\data\page\PageEditor;
use wcf\data\page\PageVersionTracker;
use wcf\event\page\PageUpdated;
use wcf\system\event\EventHandler;
use wcf\system\version\VersionTracker;

/**
 * Updates the data of a page.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UpdatePage
{
    public function __construct(
        private readonly PageBuilder $builder,
    ) {}

    public function __invoke(): Page
    {
        // Capture the current contents before they are overwritten so that the
        // previous state can be stored as a version.
        $versionData = [];
        $hasChanges = false;
        foreach ($this->builder->pageContentBuilders as $pageContentBuilder) {
            if (!$pageContentBuilder->isUpdate()) {
                $hasChanges = true;
                continue;
            }

            $oldContent = $pageContentBuilder->getExistingObject();
            $versionData[] = $oldContent;
            if ($this->hasChanges($oldContent, $pageContentBuilder)) {
                $hasChanges = true;
            }
        }

        $page = $this->builder->update();

        if ($this->builder->pageContentBuilders !== []) {
            new ProcessPageContents($page)();
        }

        if ($hasChanges && $versionData !== []) {
            $versionTracker = new PageVersionTracker($page);
            $versionTracker->setContent($versionData);
            VersionTracker::getInstance()->add('com.woltlab.wcf.page', $versionTracker);
        }

        PageEditor::resetCache();

        EventHandler::getInstance()->fire(new PageUpdated($page, $this->builder));

        return $page;
    }

    private function hasChanges(PageContent $oldContent, PageContentBuilder $builder): bool
    {
        // The value is `null` if it is not modified by the builder.
        return ($builder->getTitle() ?? $oldContent->title) !== $oldContent->title
            || ($builder->getContent() ?? $oldContent->content ?? '') !== ($oldContent->content ?? '')
            || ($builder->getMetaDescription() ?? $oldContent->metaDescription ?? '') !== ($oldContent->metaDescription ?? '')
            || ($builder->getCustomURL() ?? $oldContent->customURL) !== $oldContent->customURL;
    }
}
