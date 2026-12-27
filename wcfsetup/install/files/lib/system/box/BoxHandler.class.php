<?php

namespace wcf\system\box;

use wcf\data\box\Box;
use wcf\data\box\BoxList;
use wcf\data\box\content\BoxContent;
use wcf\data\box\content\BoxContentList;
use wcf\command\box\CreateBoxCondition;
use wcf\command\box\CreateBoxToPageAssignments;
use wcf\system\cache\eager\BoxCache;
use wcf\system\event\EventHandler;
use wcf\system\request\RequestHandler;
use wcf\system\SingletonFactory;
use wcf\system\WCF;

/**
 * Handles boxes.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class BoxHandler extends SingletonFactory
{
    /**
     * boxes with box id as key
     * @var Box[]
     */
    protected $boxes = [];

    /**
     * identifier to boxes
     * @var Box[]
     */
    protected $boxesByIdentifier = [];

    /**
     * boxes grouped by position
     * @var Box[][]
     */
    protected $boxesByPosition = [];

    /**
     * @var bool
     */
    protected static $disablePageLayout = false;

    #[\Override]
    protected function init()
    {
        $pageID = 0;
        if (!self::$disablePageLayout) {
            $pageID = RequestHandler::getInstance()->getActivePageID() ?: 0;
        }

        $this->boxesByPosition = self::loadBoxes($pageID, !RequestHandler::getInstance()->isACPRequest());
        foreach ($this->boxesByPosition as $boxes) {
            foreach ($boxes as $box) {
                $this->boxes[$box->boxID] = $box;
                $this->boxesByIdentifier[$box->identifier] = $box;
            }
        }
    }

    /**
     * Creates a new condition for an existing box.
     *
     * Note: The primary use of this method is to be used during package installation.
     *
     * @param mixed[] $conditionData
     * @return void
     * @throws  \InvalidArgumentException
     * @deprecated 6.1 use `CreateBoxCondition` instead
     */
    public function createBoxCondition(string $boxIdentifier, string $conditionDefinition, string $conditionObjectType, array $conditionData)
    {
        new CreateBoxCondition($boxIdentifier, $conditionDefinition, $conditionObjectType, $conditionData)();
    }

    /**
     * Returns the box with the given id or `null` if it does not exist.
     *
     * @return  Box|null
     */
    public function getBox(int $boxID)
    {
        return $this->boxes[$boxID] ?? null;
    }

    /**
     * Returns boxes for the given position.
     *
     * @return  Box[]
     */
    public function getBoxes(string $position)
    {
        return $this->boxesByPosition[$position] ?? [];
    }

    /**
     * Returns the box with given identifier or `null` if there is no such box.
     *
     * @return  Box|null
     */
    public function getBoxByIdentifier(string $identifier)
    {
        return $this->boxesByIdentifier[$identifier] ?? null;
    }

    /**
     * Assigns pages to a certain box.
     *
     * Note: The primary use of this method is to be used during package installation.
     *
     * @param string[] $pageIdentifiers
     * @return void
     * @throws \InvalidArgumentException
     * @deprecated 6.1 use `CreateBoxCondition` instead
     */
    public function addBoxToPageAssignments(string $boxIdentifier, array $pageIdentifiers, bool $visible = true)
    {
        new CreateBoxToPageAssignments($boxIdentifier, $pageIdentifiers, $visible)();
    }

    /**
     * Returns true if the left sidebar contains at least one visible menu.
     *
     * @return      bool
     */
    public function sidebarLeftHasMenu()
    {
        foreach ($this->getBoxes('sidebarLeft') as $box) {
            if ($box->getMenu() !== null && $box->getMenu()->hasContent()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Disables the loading of the box layout for the active page.
     *
     * @return void
     */
    public static function disablePageLayout()
    {
        self::$disablePageLayout = true;
    }

    /**
     * Returns the list of boxes sorted by their global and page-local show order.
     *
     * @param bool $forDisplay enables content loading and removes inaccessible boxes from view
     * @return      Box[][]
     */
    public static function loadBoxes(int $pageID, bool $forDisplay)
    {
        if ($forDisplay) {
            $cache = new BoxCache(WCF::getLanguage()->languageID)->getCache();

            $showOrders = $cache['showOrders'][$pageID] ?? [];

            $boxList = $boxContents = [];
            foreach ($cache['boxes'] as $boxID => $row) {
                // An explicit assignment to the page takes precedence over `visibleEverywhere`.
                if (!($cache['pageVisibility'][$pageID][$boxID] ?? ($row['visibleEverywhere'] === 1))) {
                    continue;
                }

                $box = new Box(null, $row);
                if (isset($cache['boxContents'][$boxID])) {
                    $boxContent = new BoxContent(null, $cache['boxContents'][$boxID]);
                    $box->setBoxContents([$boxContent->languageID ?? 0 => $boxContent]);
                    $boxContents[] = $boxContent;
                }

                $boxList[$boxID] = $box;
            }
            BoxContentList::loadImages($boxContents);
            BoxContentList::loadEmbeddedObjects($boxContents);
        } else {
            $boxList = new BoxList();
            if ($pageID !== 0) {
                $boxList->getConditionBuilder()->add(
                    '
                    (
                        (box.visibleEverywhere = ?
                        AND boxID NOT IN (
                            SELECT  boxID
                            FROM    wcf1_box_to_page
                            WHERE   pageID = ?
                                AND visible = ?
                        )) OR
                        boxID IN (
                            SELECT  boxID
                            FROM    wcf1_box_to_page
                            WHERE   pageID = ?
                                AND visible = ?
                        )
                    )',
                    [1, $pageID, 0, $pageID, 1]
                );
            } else {
                $boxList->getConditionBuilder()->add('box.visibleEverywhere = ?', [1]);
            }
            $boxList->readObjects();

            $showOrders = [];
            if ($pageID !== 0) {
                $sql = "SELECT  boxID, showOrder
                        FROM    wcf1_page_box_order
                        WHERE   pageID = ?";
                $statement = WCF::getDB()->prepare($sql);
                $statement->execute([$pageID]);
                while ($row = $statement->fetchArray()) {
                    $showOrders[$row['boxID']] = $row['showOrder'];
                }
            }
        }

        $boxes = [];
        foreach ($boxList as $box) {
            if (!$forDisplay || ($box->isAccessible() && $box->isVisible())) {
                $virtualShowOrder = (isset($showOrders[$box->boxID])) ? $showOrders[$box->boxID] : ($box->showOrder + 1000);
                $box->setVirtualShowOrder($virtualShowOrder);

                if (!isset($boxes[$box->position])) {
                    $boxes[$box->position] = [];
                }
                $boxes[$box->position][] = $box;
            }
        }

        $parameters = [
            'boxes' => $boxes,
            'forDisplay' => $forDisplay,
            'pageID' => $pageID,
        ];

        EventHandler::getInstance()->fireAction(static::class, 'loadBoxes', $parameters);

        if (!isset($parameters['boxes']) || !\is_array($parameters['boxes'])) {
            throw new \UnexpectedValueException("'boxes' parameter is no longer an array.");
        }

        $boxes = $parameters['boxes'];

        foreach ($boxes as &$positionBoxes) {
            \usort($positionBoxes, static function ($a, $b) {
                if ($a->virtualShowOrder === $b->virtualShowOrder) {
                    return 0;
                }

                return ($a->virtualShowOrder < $b->virtualShowOrder) ? -1 : 1;
            });
        }
        unset($positionBoxes);

        return $boxes;
    }

    /**
     * Returns true if provided page id uses a custom box show order.
     *
     * @return      bool         true if there is a custom show order for boxes
     */
    public static function hasCustomShowOrder(int $pageID)
    {
        $sql = "SELECT  COUNT(*) AS count
                FROM    wcf1_page_box_order
                WHERE   pageID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$pageID]);

        return $statement->fetchSingleColumn() > 0;
    }
}
