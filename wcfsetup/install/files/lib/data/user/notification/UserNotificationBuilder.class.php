<?php

namespace wcf\data\user\notification;

use wcf\data\DatabaseObjectBuilder;

/**
 * Builder for creating, updating and deleting user notifications.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<UserNotification>
 */
final class UserNotificationBuilder extends DatabaseObjectBuilder
{
    /**
     * Sets the id of the package the notification belongs to. The column is
     * deprecated, but must still be populated.
     */
    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    /**
     * Sets the id of the user notification event the notification belongs to.
     */
    public function setEventID(int $eventID): static
    {
        $this->properties['eventID'] = $eventID;

        return $this;
    }

    /**
     * Sets the id of the object that triggered the notification.
     */
    public function setObjectID(int $objectID): static
    {
        $this->properties['objectID'] = $objectID;

        return $this;
    }

    /**
     * Sets the id of a generic base object of the object that triggered the
     * notification or `0` if there is no such base object.
     */
    public function setBaseObjectID(int $baseObjectID): static
    {
        $this->properties['baseObjectID'] = $baseObjectID;

        return $this;
    }

    /**
     * Sets the hash of the event that is used to stack notifications.
     */
    public function setEventHash(string $eventHash): static
    {
        $this->properties['eventHash'] = $eventHash;

        return $this;
    }

    /**
     * Sets the id of the user who triggered the notification or `null` if it
     * was triggered by a guest.
     */
    public function setAuthorID(?int $authorID): static
    {
        $this->properties['authorID'] = $authorID;

        return $this;
    }

    /**
     * Sets the id of the user who receives the notification.
     */
    public function setUserID(int $userID): static
    {
        $this->properties['userID'] = $userID;

        return $this;
    }

    /**
     * Sets the time at which the notification has been created.
     */
    public function setTime(int $time): static
    {
        $this->properties['time'] = $time;

        return $this;
    }

    /**
     * Sets whether the recipient has been notified by email about the
     * notification or does not need to be.
     */
    public function setMailNotified(bool $mailNotified): static
    {
        $this->properties['mailNotified'] = $mailNotified ? 1 : 0;

        return $this;
    }

    /**
     * Sets the time at which the notification has been marked as confirmed or
     * `0` if it is unconfirmed.
     */
    public function setConfirmTime(int $confirmTime): static
    {
        $this->properties['confirmTime'] = $confirmTime;

        return $this;
    }

    /**
     * Sets the additional data of the notification event.
     *
     * @param mixed[] $additionalData
     */
    public function setAdditionalData(array $additionalData): static
    {
        $this->properties['additionalData'] = \serialize($additionalData);

        return $this;
    }

    /**
     * Counts one more trigger of the notification by a registered user.
     */
    public function addUserTrigger(): static
    {
        $this->incrementProperties['timesTriggered'] = ($this->incrementProperties['timesTriggered'] ?? 0) + 1;

        return $this;
    }

    /**
     * Counts one more trigger of the notification by a guest. Guest triggers
     * are part of the total number of triggers.
     */
    public function addGuestTrigger(): static
    {
        $this->incrementProperties['timesTriggered'] = ($this->incrementProperties['timesTriggered'] ?? 0) + 1;
        $this->incrementProperties['guestTimesTriggered'] = ($this->incrementProperties['guestTimesTriggered'] ?? 0) + 1;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['packageID', 'eventID', 'userID'];
    }
}
