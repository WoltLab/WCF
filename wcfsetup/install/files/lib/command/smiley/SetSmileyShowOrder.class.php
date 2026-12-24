<?php

namespace wcf\command\smiley;

use wcf\system\cache\builder\SmileyCacheBuilder;
use wcf\system\WCF;

/**
 * Sets the show order of the smilies of a category.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class SetSmileyShowOrder
{
    /**
     * @param list<int> $smileyIDs ids of the smilies in their new order
     */
    public function __construct(
        private readonly array $smileyIDs,
    ) {}

    public function __invoke(): void
    {
        $sql = "UPDATE  wcf1_smiley
                SET     showOrder = ?
                WHERE   smileyID = ?";
        $statement = WCF::getDB()->prepare($sql);

        WCF::getDB()->beginTransaction();
        foreach ($this->smileyIDs as $position => $smileyID) {
            $statement->execute([
                $position + 1,
                $smileyID,
            ]);
        }
        WCF::getDB()->commitTransaction();

        SmileyCacheBuilder::getInstance()->reset();
    }
}
