<?php

namespace wcf\command\page;

use wcf\data\box\BoxEditor;
use wcf\data\page\Page;
use wcf\system\WCF;

/**
 * Removes the custom show order of the boxes on a page.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ResetPageBoxOrder
{
    public function __construct(
        private readonly Page $page,
    ) {}

    public function __invoke(): void
    {
        $sql = "DELETE FROM wcf1_page_box_order
                WHERE       pageID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$this->page->pageID]);

        BoxEditor::resetCache();
    }
}
