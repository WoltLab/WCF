<?php

namespace wcf\command\user\notification;

use wcf\data\user\User;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\user\storage\UserStorageHandler;
use wcf\system\WCF;

/**
 * Marks all unconfirmed notifications of a user as confirmed.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class MarkAllUserNotificationsAsConfirmed
{
    public function __construct(
        private readonly User $user,
    ) {}

    public function __invoke(): void
    {
        // The IDs are fetched first, because this allows the UPDATE query to
        // leverage fine-grained locking of exact rows based off the PRIMARY KEY.
        // Updating all notifications belonging to a specific user would need
        // to prevent concurrent threads from inserting new notifications for
        // proper consistency, possibly leading to deadlocks.
        $sql = "SELECT  notificationID
                FROM    wcf1_user_notification
                WHERE   userID = ?
                    AND confirmTime = ?
                    AND time < ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            $this->user->userID,
            0,
            \TIME_NOW,
        ]);
        $notificationIDs = $statement->fetchAll(\PDO::FETCH_COLUMN);

        if ($notificationIDs !== []) {
            $condition = new PreparedStatementConditionBuilder();
            $condition->add('notificationID IN (?)', [$notificationIDs]);

            $sql = "UPDATE  wcf1_user_notification
                    SET     confirmTime = ?
                    {$condition}";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute(\array_merge([\TIME_NOW], $condition->getParameters()));

            UserStorageHandler::getInstance()->reset([$this->user->userID], 'userNotificationLastReadTime');
        }

        UserStorageHandler::getInstance()->reset([$this->user->userID], 'userNotificationCount');
    }
}
