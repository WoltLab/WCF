<?php

namespace wcf\system\cache\eager;

use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\WCF;

/**
 * Eager cache of the database rows of the enabled boxes, their contents in a
 * specific language and their placement on pages. It consists of plain arrays
 * only, which allows the OPcache to keep it in shared memory, the `Box` objects
 * are created by `BoxHandler`.
 *
 * Images and embedded objects of the box contents are not part of the cache,
 * because they can change independently of the boxes.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 *
 * @extends AbstractEagerCache<array{
 *     boxes: array<int, array<string, mixed>>,
 *     boxContents: array<int, array<string, mixed>>,
 *     pageVisibility: array<int, array<int, bool>>,
 *     showOrders: array<int, array<int, int>>,
 * }>
 */
final class BoxCache extends AbstractEagerCache
{
    public function __construct(
        public readonly int $languageID
    ) {}

    #[\Override]
    protected function getCacheData(): array
    {
        $boxes = [];
        $sql = "SELECT  *
                FROM    wcf1_box
                WHERE   isDisabled = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([0]);
        while ($row = $statement->fetchArray()) {
            $boxes[$row['boxID']] = $row;
        }

        if ($boxes === []) {
            return [
                'boxes' => [],
                'boxContents' => [],
                'pageVisibility' => [],
                'showOrders' => [],
            ];
        }

        $conditions = new PreparedStatementConditionBuilder();
        $conditions->add('boxID IN (?)', [\array_keys($boxes)]);
        $conditions->add('(languageID IS NULL OR languageID = ?)', [$this->languageID]);

        $boxContents = [];
        $sql = "SELECT  *
                FROM    wcf1_box_content
                {$conditions}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditions->getParameters());
        while ($row = $statement->fetchArray()) {
            $boxContents[$row['boxID']] = $row;
        }

        $pageVisibility = [];
        $sql = "SELECT  boxID, pageID, visible
                FROM    wcf1_box_to_page";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute();
        while ($row = $statement->fetchArray()) {
            if (isset($boxes[$row['boxID']])) {
                $pageVisibility[$row['pageID']][$row['boxID']] = $row['visible'] === 1;
            }
        }

        $showOrders = [];
        $sql = "SELECT  pageID, boxID, showOrder
                FROM    wcf1_page_box_order";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute();
        while ($row = $statement->fetchArray()) {
            if (isset($boxes[$row['boxID']])) {
                $showOrders[$row['pageID']][$row['boxID']] = $row['showOrder'];
            }
        }

        return [
            'boxes' => $boxes,
            'boxContents' => $boxContents,
            'pageVisibility' => $pageVisibility,
            'showOrders' => $showOrders,
        ];
    }
}
