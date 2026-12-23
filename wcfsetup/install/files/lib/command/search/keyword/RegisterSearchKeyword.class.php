<?php

namespace wcf\command\search\keyword;

use wcf\data\user\User;
use wcf\system\flood\FloodControl;
use wcf\system\WCF;

/**
 * Counts the search of a user for a keyword. Repeated searches of the same user for
 * the same keyword are ignored for as long as the flood control keeps its entries.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class RegisterSearchKeyword
{
    private const FLOOD_CONTROL = 'com.woltlab.wcf.search.keyword';

    public function __construct(
        private readonly string $keyword,
        private readonly User $user,
    ) {}

    public function __invoke(): void
    {
        WCF::getDB()->beginTransaction();
        $committed = false;
        try {
            $keywordID = $this->getLockedKeywordID();

            // The collation of the keyword ignores case and accents, using the text
            // as the scope would count each spelling of the same keyword separately.
            $scope = (string)$keywordID;

            $lastTime = FloodControl::getInstance()->getUserLastTime(
                self::FLOOD_CONTROL,
                $this->user->userID,
                $scope
            );
            if ($lastTime === null) {
                $this->incrementSearches($keywordID);

                FloodControl::getInstance()->registerUserContent(
                    self::FLOOD_CONTROL,
                    $this->user->userID,
                    scope: $scope
                );
            }

            WCF::getDB()->commitTransaction();
            $committed = true;
        } finally {
            if (!$committed) {
                WCF::getDB()->rollBackTransaction();
            }
        }
    }

    /**
     * Returns the id of the keyword, which is created if it does not exist yet.
     */
    private function getLockedKeywordID(): int
    {
        $keyword = \mb_substr($this->keyword, 0, 191);

        // The update changes nothing, but locks an existing row. This serializes
        // parallel searches, which otherwise could be counted more than once.
        $sql = "INSERT INTO             wcf1_search_keyword
                                        (keyword)
                VALUES                  (?)
                ON DUPLICATE KEY UPDATE keywordID = keywordID";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$keyword]);

        $sql = "SELECT  keywordID
                FROM    wcf1_search_keyword
                WHERE   keyword = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$keyword]);

        return $statement->fetchSingleColumn();
    }

    private function incrementSearches(int $keywordID): void
    {
        $sql = "UPDATE  wcf1_search_keyword
                SET     searches = searches + 1,
                        lastSearchTime = ?
                WHERE   keywordID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([\TIME_NOW, $keywordID]);
    }
}
