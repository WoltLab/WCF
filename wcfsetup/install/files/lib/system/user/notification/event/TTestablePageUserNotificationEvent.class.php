<?php

namespace wcf\system\user\notification\event;

use wcf\command\page\CreatePage;
use wcf\data\page\Page;
use wcf\data\page\PageBuilder;
use wcf\data\page\PageCache;
use wcf\system\cache\builder\RoutingCacheBuilder;
use wcf\system\cache\eager\PageRowCache;
use wcf\system\request\ControllerMap;
use wcf\system\user\notification\TestableUserNotificationEventHandler;
use wcf\util\StringUtil;

/**
 * Provides a method to create a page for testing user notification
 * events.
 *
 * @author  Joshua Ruesweg
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since   5.2
 */
trait TTestablePageUserNotificationEvent
{
    /**
     * Creates a moderation queue entry for a reported user.
     *
     * @return  Page
     */
    public static function getTestPage()
    {
        $builder = PageBuilder::forCreate()
            ->setGenericIdentifier()
            ->setName('Page Title')
            ->setPageType('text')
            ->setPackageID(1)
            ->setApplicationPackageID(1)
            ->setLastUpdateTime(\TIME_NOW);
        $builder->getPageContentBuilder(null)
            ->setTitle('Page Title')
            ->setContent('Page Content')
            ->setCustomURL('test-page-' . StringUtil::getRandomID());

        $page = new CreatePage($builder)();

        self::resetPageCache();

        return $page;
    }

    private static function resetPageCache(): void
    {
        // reset cache builders
        TestableUserNotificationEventHandler::getInstance()->resetCacheBuilder(RoutingCacheBuilder::getInstance());

        // reset page cache
        TestableUserNotificationEventHandler::getInstance()->resetCacheHandler(new PageRowCache());
        new PageRowCache()->rebuild();
        $reflectionClass = new \ReflectionClass(PageCache::class);
        $reflectionMethod = $reflectionClass->getMethod('init');
        $reflectionMethod->invoke(PageCache::getInstance());

        // reset controller map
        $reflectionClass = new \ReflectionClass(ControllerMap::class);
        $reflectionMethod = $reflectionClass->getMethod('init');
        $reflectionMethod->invoke(ControllerMap::getInstance());
    }
}
