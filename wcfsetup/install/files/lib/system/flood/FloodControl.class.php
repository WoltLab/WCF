<?php

namespace wcf\system\flood;

use wcf\data\object\type\ObjectTypeCache;
use wcf\system\SingletonFactory;
use wcf\system\WCF;
use wcf\util\DateUtil;
use wcf\util\IpAddress;
use wcf\util\UserUtil;

/**
 * Flood control tracks the times contents are created by users.
 *
 * @author      Matthias Schmidt
 * @copyright   2001-2020 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       5.4
 */
final class FloodControl extends SingletonFactory
{
    private const PRUNE_TIME = \TIME_NOW - 31 * 86400;

    private const IDENTIFIER_PREFIX = \WCF_UUID . ':' . self::class . ':';

    /**
     * Returns the number of contents by a certain identifier type within a certain period of
     * time `($time-$interval, $time]` and the earliest time within the period at which content
     * was created.
     *
     * @return array{count: int, earliestTime: int}
     */
    private function countContentByIdentifier(
        string $objectType,
        string $identifier,
        \DateInterval $interval,
        int $time
    ): array {
        $sql = "SELECT  COUNT(*) AS count, MIN(time) AS earliestTime
                FROM    wcf1_flood_control
                WHERE   objectTypeID = ?
                        AND identifier = ?
                        AND (time > ? AND time <= ?)";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            $this->getObjectTypeID($objectType),
            $identifier,
            DateUtil::getDateTimeByTimestamp($time)->sub($interval)->getTimestamp(),
            $time,
        ]);

        return $statement->fetchSingleRow();
    }

    /**
     * Returns the number of contents the active user created of the given type within a certain
     * period of time `($time-$interval, $time]` and the earliest time within the period at which
     * content was created.
     *
     * @return array{count: int, earliestTime: int}
     */
    public function countContent(string $objectType, \DateInterval $interval, int $time = \TIME_NOW): array
    {
        if (!WCF::getUser()->isGuest()) {
            return $this->countUserContent($objectType, WCF::getUser()->userID, $interval, $time);
        } else {
            return $this->countGuestContent($objectType, UserUtil::getIpAddress(), $interval, $time);
        }
    }

    /**
     * Returns the number of contents a guest created of the given type within a certain period
     * of time `($time-$interval, $time]` and the earliest time within the period at which
     * content was created.
     *
     * @return array{count: int, earliestTime: int}
     */
    public function countGuestContent(
        string $objectType,
        string $ipAddress,
        \DateInterval $interval,
        int $time = \TIME_NOW
    ): array {
        return $this->countContentByIdentifier(
            $objectType,
            $this->getGuestIdentifier($objectType, $ipAddress),
            $interval,
            $time
        );
    }

    /**
     * Returns the number of contents a user created of the given type within a certain period
     * of time `($time-$interval, $time]` and the earliest time within the period at which
     * content was created.
     *
     * @return array{count: int, earliestTime: int}
     */
    public function countUserContent(
        string $objectType,
        int $userID,
        \DateInterval $interval,
        int $time = \TIME_NOW
    ): array {
        return $this->countContentByIdentifier(
            $objectType,
            $this->getUserIdentifier($objectType, $userID),
            $interval,
            $time
        );
    }

    /**
     * Returns the identifier used for a guest with the given ip address for content of the
     * given object type.
     */
    private function getGuestIdentifier(string $objectType, string $ipAddress): string
    {
        return \hash_hmac(
            'md5',
            'guest:' . $this->normalizeIpAddress($ipAddress),
            self::IDENTIFIER_PREFIX . $objectType,
            true
        );
    }

    /**
     * Returns the last time a guest/user with the given identifier created content of the given
     * type or `null` if they have not created such content within the stored period of time.
     */
    private function getLastTimeByIdentifier(string $objectType, string $identifier): ?int
    {
        $sql = "SELECT  MAX(time)
                FROM    wcf1_flood_control
                WHERE   objectTypeID = ?
                    AND identifier = ?";
        $statement = WCF::getDB()->prepare($sql, 1);
        $statement->execute([
            $this->getObjectTypeID($objectType),
            $identifier,
        ]);

        return $statement->fetchSingleColumn();
    }

    /**
     * Returns the last time a guest with the given ip address created content of the given type
     * or `null` if they have not created such content within the stored period of time.
     */
    public function getGuestLastTime(string $objectType, string $ipAddress): ?int
    {
        return $this->getLastTimeByIdentifier(
            $objectType,
            $this->getGuestIdentifier($objectType, $ipAddress)
        );
    }

    /**
     * Returns the last time the active user created content of the given type or `null` if they
     * have not created such content.
     */
    public function getLastTime(string $objectType): ?int
    {
        if (!WCF::getUser()->isGuest()) {
            return $this->getUserLastTime($objectType, WCF::getUser()->userID);
        } else {
            return $this->getGuestLastTime($objectType, UserUtil::getIpAddress());
        }
    }

    /**
     * Returns the id of the given flood control object type.
     *
     * @throws      \InvalidArgumentException       if the object type is invalid
     */
    private function getObjectTypeID(string $objectType): int
    {
        $objectTypeID = ObjectTypeCache::getInstance()->getObjectTypeIDByName(
            'com.woltlab.wcf.floodControl',
            $objectType
        );
        if ($objectTypeID === null) {
            throw new \InvalidArgumentException("Unknown flood control object type '{$objectType}'.");
        }

        return $objectTypeID;
    }

    /**
     * Returns the identifier used for a user with the given id for content of the given object
     * type.
     */
    private function getUserIdentifier(string $objectType, int $userID, string $scope = ''): string
    {
        $data = 'user:' . $userID;
        if ($scope !== '') {
            $data .= ':' . $scope;
        }

        return \hash_hmac(
            'md5',
            $data,
            self::IDENTIFIER_PREFIX . $objectType,
            true
        );
    }

    /**
     * Returns the last time a user with the given id created content of the given type or
     * `null` if they have not created such content within the stored period of time.
     *
     * @param string $scope only considers content that was registered with the same scope
     */
    public function getUserLastTime(string $objectType, int $userID, string $scope = ''): ?int
    {
        return $this->getLastTimeByIdentifier(
            $objectType,
            $this->getUserIdentifier($objectType, $userID, $scope)
        );
    }

    /**
     * Reduces an IPv6 address to its network part, because clients routinely have an entire
     * prefix at their disposal and could otherwise use a fresh address for every request.
     */
    private function normalizeIpAddress(string $ipAddress): string
    {
        // Callers may pass a sentinel value such as 'global' in place of an actual address.
        if (\filter_var($ipAddress, \FILTER_VALIDATE_IP) === false) {
            return $ipAddress;
        }

        return new IpAddress($ipAddress)->toMasked(32, 64)->getIpAddress();
    }

    /**
     * Removes old flood control entries.
     */
    public function prune(): void
    {
        $sql = "DELETE FROM wcf1_flood_control
                WHERE       time <= ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([static::PRUNE_TIME]);
    }

    /**
     * Creates a flood control entry.
     */
    private function registerContentByIdentifier(string $objectType, string $identifier, int $time): void
    {
        $sql = "INSERT INTO wcf1_flood_control
                            (objectTypeID, identifier, time)
                VALUES      (?, ?, ?)";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            $this->getObjectTypeID($objectType),
            $identifier,
            $time,
        ]);
    }

    /**
     * Registers content created by the active user.
     */
    public function registerContent(string $objectType, int $time = \TIME_NOW): void
    {
        if (!WCF::getUser()->isGuest()) {
            $this->registerUserContent($objectType, WCF::getUser()->userID, $time);
        } else {
            $this->registerGuestContent($objectType, UserUtil::getIpAddress(), $time);
        }
    }

    /**
     * Registers content created by a guest.
     */
    public function registerGuestContent(string $objectType, string $ipAddress, int $time = \TIME_NOW): void
    {
        $this->registerContentByIdentifier(
            $objectType,
            $this->getGuestIdentifier($objectType, $ipAddress),
            $time
        );
    }

    /**
     * Registers content created by a registered user.
     *
     * @param string $scope tracks the content separately from other content of the same type,
     *                      for example per object
     */
    public function registerUserContent(
        string $objectType,
        int $userID,
        int $time = \TIME_NOW,
        string $scope = ''
    ): void {
        $this->registerContentByIdentifier(
            $objectType,
            $this->getUserIdentifier($objectType, $userID, $scope),
            $time
        );
    }
}
