<?php

namespace wcf\event\page;

use wcf\data\page\Page;
use wcf\data\page\PageBuilder;
use wcf\event\IPsr14Event;

/**
 * Indicates that a page has been created.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class PageCreated implements IPsr14Event
{
    public function __construct(
        public readonly Page $page,
        public readonly PageBuilder $builder,
    ) {}
}
