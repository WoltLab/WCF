<?php

namespace wcf\command\page;

use wcf\data\box\BoxEditor;
use wcf\data\page\Page;
use wcf\system\WCF;

/**
 * Sets the custom show order of the boxes on a page.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class SetPageBoxOrder
{
    /**
     * @param array<string, list<int>> $positions ids of the boxes in their new order, grouped by box position
     */
    public function __construct(
        private readonly Page $page,
        private readonly array $positions,
    ) {}

    public function __invoke(): void
    {
        WCF::getDB()->beginTransaction();

        $sql = "DELETE FROM wcf1_page_box_order
                WHERE       pageID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$this->page->pageID]);

        $sql = "INSERT INTO wcf1_page_box_order
                            (pageID, boxID, showOrder)
                VALUES      (?, ?, ?)";
        $statement = WCF::getDB()->prepare($sql);
        foreach ($this->positions as $boxIDs) {
            foreach ($boxIDs as $showOrder => $boxID) {
                $statement->execute([
                    $this->page->pageID,
                    $boxID,
                    $showOrder,
                ]);
            }
        }

        WCF::getDB()->commitTransaction();

        BoxEditor::resetCache();
    }
}
