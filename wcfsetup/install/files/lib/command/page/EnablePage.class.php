<?php

namespace wcf\command\page;

use wcf\data\page\Page;
use wcf\data\page\PageBuilder;
use wcf\event\page\PageEnabled;
use wcf\system\event\EventHandler;

/**
 * Enables a page.
 *
 * @author Olaf Braun
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
final class EnablePage
{
    public function __construct(private readonly Page $page) {}

    public function __invoke(): void
    {
        $page = PageBuilder::forUpdate($this->page)
            ->setIsDisabled(false)
            ->update();

        PageBuilder::resetCache();

        $event = new PageEnabled($page);
        EventHandler::getInstance()->fire($event);
    }
}
