<?php

namespace wcf\command\user;

use wcf\data\user\User;
use wcf\system\cache\runtime\UserRuntimeCache;
use wcf\system\WCF;

/**
 * Removes all followers of a user.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class RemoveFollowers
{
    public function __construct(
        private readonly User $user,
    ) {}

    public function __invoke(): void
    {
        $sql = "SELECT  userID
                FROM    wcf1_user_follow
                WHERE   followUserID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$this->user->userID]);
        $followerIDs = $statement->fetchAll(\PDO::FETCH_COLUMN);

        foreach (UserRuntimeCache::getInstance()->getObjects($followerIDs) as $follower) {
            if ($follower !== null) {
                new Unfollow($follower, $this->user)();
            }
        }
    }
}
