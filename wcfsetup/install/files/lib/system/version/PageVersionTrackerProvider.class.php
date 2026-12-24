<?php

namespace wcf\system\version;

use wcf\command\page\UpdatePage;
use wcf\data\IVersionTrackerObject;
use wcf\data\page\Page;
use wcf\data\page\PageBuilder;
use wcf\data\page\PageList;
use wcf\data\page\PageVersionTracker;

/**
 * Version tracker object type provider implementation for pages.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractVersionTrackerProvider<Page>
 */
class PageVersionTrackerProvider extends AbstractVersionTrackerProvider
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.cms.page.list';

    /**
     * @inheritDoc
     */
    public $className = Page::class;

    /**
     * @inheritDoc
     */
    public $decoratorClassName = PageVersionTracker::class;

    /**
     * @inheritDoc
     */
    public $listClassName = PageList::class;

    /**
     * @inheritDoc
     */
    public $permissionCanAccess = 'admin.content.cms.canManagePage';

    /**
     * @inheritDoc
     */
    public static $defaultProperty = 'content';

    /**
     * @inheritDoc
     */
    public static $propertyLabels = [
        'content' => 'wcf.acp.page.content',
        'customURL' => 'wcf.acp.page.customURL',
        'metaDescription' => 'wcf.acp.page.metaDescription',
        'title' => 'wcf.global.title',
    ];

    /**
     * @inheritDoc
     */
    public static $trackedProperties = ['title', 'content', 'metaDescription', 'customURL'];

    #[\Override]
    public function getCurrentVersion(IVersionTrackerObject $object)
    {
        \assert($object instanceof PageVersionTracker);

        $properties = $this->getTrackedProperties();

        $payload = [];
        foreach ($object->getPageContents() as $languageID => $pageContent) {
            $payload[$languageID] = [];
            foreach ($properties as $property) {
                $payload[$languageID][$property] = $pageContent->{$property};
            }
        }

        return new VersionTrackerEntry(null, [
            'versionID' => 'current',
            'userID' => 0,
            'username' => '',
            'data' => $payload,
        ]);
    }

    #[\Override]
    public function getTrackedData(IVersionTrackerObject $object)
    {
        \assert($object instanceof PageVersionTracker);

        $data = [];
        foreach ($object->getContent() as $content) {
            $languageID = $content->languageID ?: 0;
            $data[$languageID] = [];

            foreach (static::$trackedProperties as $property) {
                $data[$languageID][$property] = $content->{$property};
            }
        }

        return $data;
    }

    #[\Override]
    public function isI18n(IVersionTrackerObject $object)
    {
        \assert($object instanceof Page);
        return $object->isMultilingual === 1;
    }

    #[\Override]
    public function revert(IVersionTrackerObject $object, VersionTrackerEntry $entry)
    {
        /** @var PageVersionTracker $object */

        $properties = $this->getTrackedProperties();
        $builder = PageBuilder::forUpdate($object->getDecoratedObject());
        foreach ($object->getPageContents() as $pageContent) {
            $payload = $entry->getPayloadForProperties($properties, $pageContent->languageID ?: 0);

            $builder->getPageContentBuilder($pageContent->languageID)
                ->setTitle($payload['title'])
                ->setContent($payload['content'])
                ->setMetaDescription($payload['metaDescription'])
                ->setCustomURL($payload['customURL']);
        }

        new UpdatePage($builder)();
    }
}
