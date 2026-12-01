<?php

namespace wcf\command\user\notification;

use wcf\data\user\notification\UserNotification;
use wcf\data\user\notification\UserNotificationBuilder;
use wcf\system\user\storage\UserStorageHandler;

/**
 * Deletes user notifications.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteUserNotifications
{
    /**
     * @param UserNotification[] $notifications
     */
    public function __construct(
        private readonly array $notifications,
    ) {}

    public function __invoke(): void
    {
        if ($this->notifications === []) {
            return;
        }

        UserNotificationBuilder::deleteAll(\array_values(\array_map(
            static fn(UserNotification $notification) => $notification->notificationID,
            $this->notifications
        )));

        $userIDs = \array_unique(\array_map(
            static fn(UserNotification $notification) => $notification->userID,
            $this->notifications
        ));
        UserStorageHandler::getInstance()->reset(\array_values($userIDs), 'userNotificationCount');
    }
}
