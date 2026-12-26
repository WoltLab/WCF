<?php

namespace wcf\command\application;

use wcf\data\application\Application;
use wcf\data\application\ApplicationBuilder;
use wcf\data\page\Page;
use wcf\system\cache\builder\RoutingCacheBuilder;
use wcf\system\cache\eager\ApplicationCache;
use wcf\system\cache\eager\PageRowCache;
use wcf\system\style\StyleHandler;

/**
 * Sets the landing page of an app, `null` restores the default landing page.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class SetLandingPage
{
    public function __construct(
        public readonly Application $application,
        public readonly ?Page $landingPage,
    ) {}

    public function __invoke(): void
    {
        ApplicationBuilder::forUpdate($this->application)
            ->setLandingPage($this->landingPage)
            ->update();

        new ApplicationCache()->rebuild();
        new PageRowCache()->rebuild();
        RoutingCacheBuilder::getInstance()->reset();
        StyleHandler::resetStylesheets();
    }
}
