<?php

namespace wcf\data\stat\daily;

use wcf\data\DatabaseObjectBuilder;
use wcf\data\object\type\ObjectType;

/**
 * Builder for creating, updating and deleting daily statistic entries.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<StatDaily>
 */
final class StatDailyBuilder extends DatabaseObjectBuilder
{
    /**
     * Sets the `com.woltlab.wcf.statDailyHandler` object type the entry belongs to.
     */
    public function setObjectType(ObjectType $objectType): static
    {
        return $this->setObjectTypeID($objectType->objectTypeID);
    }

    /**
     * Sets the id of the `com.woltlab.wcf.statDailyHandler` object type the
     * entry belongs to.
     */
    public function setObjectTypeID(int $objectTypeID): static
    {
        $this->properties['objectTypeID'] = $objectTypeID;

        return $this;
    }

    /**
     * Sets the day the entry belongs to as a `Y-m-d` date.
     *
     * @throws \InvalidArgumentException if the given value is not a valid `Y-m-d` date
     */
    public function setDate(string $date): static
    {
        $dateTime = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($dateTime === false || $dateTime->format('Y-m-d') !== $date) {
            throw new \InvalidArgumentException("Invalid date '{$date}' given.");
        }

        $this->properties['date'] = $date;

        return $this;
    }

    /**
     * Sets the count for the day.
     */
    public function setCounter(int $counter): static
    {
        $this->properties['counter'] = $counter;

        return $this;
    }

    /**
     * Sets the cumulative count up to and including the day.
     */
    public function setTotal(int $total): static
    {
        $this->properties['total'] = $total;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['objectTypeID', 'date'];
    }
}
