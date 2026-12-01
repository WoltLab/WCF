<?php

namespace wcf\command\user\notification;

use wcf\data\user\notification\UserNotification;
use wcf\data\user\notification\UserNotificationBuilder;
use wcf\data\user\notification\UserNotificationList;
use wcf\data\user\User;
use wcf\system\user\notification\event\IUserNotificationEvent;
use wcf\system\WCF;

/**
 * Creates a notification for each recipient of a stackable event, or adds the
 * author of the event to the recipient's unconfirmed notification with the
 * same event hash.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class CreateStackableUserNotifications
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
        if ($this->recipients === []) {
            return [];
        }

        // Guests are stored as `null`.
        $authorID = $this->event->getAuthorID() ?: null;

        $existingNotifications = $this->getExistingNotifications();

        $notifications = [];
        foreach ($this->recipients as $recipient) {
            if (isset($existingNotifications[$recipient->userID])) {
                $notifications[$recipient->userID] = [
                    'isNew' => false,
                    'object' => $existingNotifications[$recipient->userID],
                ];

                continue;
            }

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
            $this->addTrigger($builder, $authorID);

            $notifications[$recipient->userID] = [
                'isNew' => true,
                'object' => $builder->create(),
            ];
        }

        // Process the notifications in the order of their primary key to
        // acquire the row locks in a consistent order.
        \uasort(
            $notifications,
            static fn(array $a, array $b) => $a['object']->notificationID <=> $b['object']->notificationID
        );

        $sql = "INSERT IGNORE INTO  wcf1_user_notification_author
                                    (notificationID, authorID, time)
                VALUES              (?, ?, ?)";
        $authorStatement = WCF::getDB()->prepare($sql);

        foreach ($notifications as $userID => $notificationData) {
            $authorStatement->execute([
                $notificationData['object']->notificationID,
                $authorID,
                \TIME_NOW,
            ]);

            if (!$notificationData['isNew']) {
                $builder = UserNotificationBuilder::forUpdate($notificationData['object']);
                $this->addTrigger($builder, $authorID);

                $notifications[$userID]['object'] = $builder->update();
            }
        }

        return $notifications;
    }

    /**
     * @return array<int, UserNotification> unconfirmed notifications with the same event hash, keyed by recipient id
     */
    private function getExistingNotifications(): array
    {
        $notificationList = new UserNotificationList();
        $notificationList->getConditionBuilder()->add("eventID = ?", [$this->event->eventID]);
        $notificationList->getConditionBuilder()->add("eventHash = ?", [$this->event->getEventHash()]);
        $notificationList->getConditionBuilder()->add("userID IN (?)", [\array_keys($this->recipients)]);
        $notificationList->getConditionBuilder()->add("confirmTime = ?", [0]);
        $notificationList->readObjects();

        $notifications = [];
        foreach ($notificationList as $notification) {
            $notifications[$notification->userID] = $notification;
        }

        return $notifications;
    }

    private function addTrigger(UserNotificationBuilder $builder, ?int $authorID): void
    {
        if ($authorID === null) {
            $builder->addGuestTrigger();
        } else {
            $builder->addUserTrigger();
        }
    }
}
