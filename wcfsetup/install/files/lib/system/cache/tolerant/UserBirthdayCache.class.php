<?php

namespace wcf\system\cache\tolerant;

use wcf\data\user\User;
use wcf\system\WCF;

/**
 * @author Olaf Braun
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 *
 * @extends AbstractTolerantCache<array<int, list<int>>>
 */
final class UserBirthdayCache extends AbstractTolerantCache
{
    public function __construct(public readonly int $month) {}

    #[\Override]
    public function getLifetime(): int
    {
        return 3600;
    }

    #[\Override]
    protected function rebuildCacheData(): array
    {
        $userOptionID = User::getUserOptionID('birthday');
        if ($userOptionID === null) {
            // birthday profile field missing; skip
            return [];
        }

        $data = [];
        $birthday = 'userOption' . $userOptionID;
        // STRAIGHT_JOIN because the optimizer underestimates how many users match
        // `activationCode = 0 AND banned = 0` and would otherwise drive the query
        // from the `activationCode` index, which is several times slower.
        $sql = "SELECT          user_option_value.userID, user_option_value." . $birthday . "
                FROM            wcf1_user_option_value user_option_value
                STRAIGHT_JOIN   wcf1_user user_table
                ON              user_table.userID = user_option_value.userID
                WHERE           user_option_value." . $birthday . " LIKE ?
                            AND user_table.activationCode = 0
                            AND user_table.banned = 0";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute(['%-' . ($this->month < 10 ? '0' : '') . $this->month . '-%']);
        while ($row = $statement->fetchArray()) {
            [,, $day] = \explode('-', $row[$birthday]);
            $data[\intval($day)][] = $row['userID'];
        }

        return $data;
    }
}
