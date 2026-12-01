<?php

namespace wcf\command\user\notification;

use wcf\data\user\notification\UserNotification;
use wcf\data\user\notification\UserNotificationBuilder;
use wcf\data\user\User;
use wcf\system\user\notification\event\IUserNotificationEvent;
use wcf\system\WCF;

/**
 * Creates a notification for each recipient of an event that does not
 * support stacking.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class CreateUserNotifications
{
    /**
     * @param mixed[] $additionalData
     * @param array<int, User> $recipients recipients from `UserNotificationEventRecipientList`, keyed by user id
     */
    public function __construct(
        private readonly IUserNotificationEvent $event,
        private readonly int $packageID,
        private readonly int $objectID,
        private readonly int $baseObjectID,
        private readonly array $additionalData,
        private readonly array $recipients,
    ) {}

    /**
     * @return array<int, array{isNew: bool, object: UserNotification}>
     */
    public function __invoke(): array
    {
        // Guests are stored as `null`.
        $authorID = $this->event->getAuthorID() ?: null;

        $notifications = [];
        foreach ($this->recipients as $recipient) {
            $builder = UserNotificationBuilder::forCreate()
                ->setPackageID($this->packageID)
                ->setEventID($this->event->eventID)
                ->setObjectID($this->objectID)
                ->setBaseObjectID($this->baseObjectID)
                ->setEventHash($this->event->getEventHash())
                ->setAuthorID($authorID)
                ->setUserID($recipient->userID)
                ->setTime(\TIME_NOW)
                ->setMailNotified(
                    $recipient->mailNotificationType === 'none' || $recipient->mailNotificationType === 'instant'
                )
                ->setAdditionalData($this->additionalData);

            if ($authorID === null) {
                $builder->addGuestTrigger();
            } else {
                $builder->addUserTrigger();
            }

            $notifications[$recipient->userID] = [
                'isNew' => true,
                'object' => $builder->create(),
            ];
        }

        $sql = "INSERT INTO wcf1_user_notification_author
                            (notificationID, authorID, time)
                VALUES      (?, ?, ?)";
        $statement = WCF::getDB()->prepare($sql);

        foreach ($notifications as $notificationData) {
            $statement->execute([
                $notificationData['object']->notificationID,
                $authorID,
                \TIME_NOW,
            ]);
        }

        return $notifications;
    }
}
