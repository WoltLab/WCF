<?php

namespace wcf\command\page;

use wcf\data\page\Page;
use wcf\data\page\PageBuilder;
use wcf\data\page\PageEditor;
use wcf\event\page\PageCreated;
use wcf\system\event\EventHandler;

/**
 * Creates a new page.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class CreatePage
{
    public function __construct(
        private readonly PageBuilder $builder,
    ) {}

    public function __invoke(): Page
    {
        $page = $this->builder->create();

        new ProcessPageContents($page)();

        PageEditor::resetCache();

        EventHandler::getInstance()->fire(new PageCreated($page, $this->builder));

        return $page;
    }
}
