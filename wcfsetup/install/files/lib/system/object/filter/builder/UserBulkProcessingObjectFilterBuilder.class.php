<?php

namespace wcf\system\object\filter\builder;

use wcf\data\object\type\ObjectType;
use wcf\data\object\type\ObjectTypeCache;
use wcf\data\user\User;
use wcf\data\user\UserList;
use wcf\event\user\bulk\processing\UserBulkProcessingObjectFilterCollecting;
use wcf\system\event\EventHandler;
use wcf\system\object\filter\IObjectListFilter;
use wcf\system\object\filter\ObjectFilterHandler;
use wcf\system\object\filter\ObjectListFilterHandler;
use wcf\system\object\filter\user\UserActivatedObjectFilter;
use wcf\system\object\filter\user\UserAvatarObjectFilter;
use wcf\system\object\filter\user\UserBannedObjectFilter;
use wcf\system\object\filter\user\UserCoverPhotoObjectFilter;
use wcf\system\object\filter\user\UserEmailConfirmedObjectFilter;
use wcf\system\object\filter\user\UserEmailObjectFilter;
use wcf\system\object\filter\user\UserGroupObjectFilter;
use wcf\system\object\filter\user\UserIntegerPropertyObjectFilter;
use wcf\system\object\filter\user\UserLanguageObjectFilter;
use wcf\system\object\filter\user\UserLastActivityTimeObjectFilter;
use wcf\system\object\filter\user\UserNotInGroupObjectFilter;
use wcf\system\object\filter\user\UserNoTrophyObjectFilter;
use wcf\system\object\filter\user\UserOptionObjectFilterFactory;
use wcf\system\object\filter\user\UserRegistrationDateObjectFilter;
use wcf\system\object\filter\user\UserRegistrationDaysObjectFilter;
use wcf\system\object\filter\user\UserSignatureObjectFilter;
use wcf\system\object\filter\user\UserTrophyObjectFilter;
use wcf\system\object\filter\user\UserUsernameObjectFilter;

/**
 * Provides the filters for the conditions of the user bulk processing.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends AbstractObjectFilterBuilder<User, IObjectListFilter<User, mixed>, ObjectListFilterHandler<User>>
 */
final class UserBulkProcessingObjectFilterBuilder extends AbstractObjectFilterBuilder
{
    #[\Override]
    protected function createFilters(): array
    {
        $event = new UserBulkProcessingObjectFilterCollecting();
        $event->register(new UserUsernameObjectFilter());
        $event->register(new UserEmailObjectFilter());
        $event->register(new UserGroupObjectFilter());
        $event->register(new UserNotInGroupObjectFilter());
        $event->register(new UserLanguageObjectFilter());
        $event->register(new UserRegistrationDateObjectFilter());
        $event->register(new UserRegistrationDaysObjectFilter());
        $event->register(new UserLastActivityTimeObjectFilter());
        $event->register(new UserAvatarObjectFilter());
        $event->register(new UserSignatureObjectFilter());
        $event->register(new UserCoverPhotoObjectFilter());
        $event->register(new UserBannedObjectFilter());
        $event->register(new UserActivatedObjectFilter());
        $event->register(new UserEmailConfirmedObjectFilter());
        $event->register(new UserIntegerPropertyObjectFilter('activityPoints', 'wcf.user.condition.activityPoints'));
        $event->register(new UserIntegerPropertyObjectFilter('likesReceived', 'wcf.user.condition.likesReceived'));
        $event->register(new UserIntegerPropertyObjectFilter('trophyPoints', 'wcf.user.condition.trophyPoints'));
        $event->register(new UserTrophyObjectFilter());
        $event->register(new UserNoTrophyObjectFilter());
        foreach (new UserOptionObjectFilterFactory()->getFilters() as $filter) {
            $event->register($filter);
        }

        EventHandler::getInstance()->fire($event);

        return $event->getFilters();
    }

    #[\Override]
    protected function createHandler(array $filters): ObjectFilterHandler
    {
        return new ObjectListFilterHandler($filters);
    }

    #[\Override]
    public function getIdentifier(): string
    {
        return 'com.woltlab.wcf.userBulkProcessing';
    }

    #[\Override]
    public function isAccessible(): bool
    {
        $actions = ObjectTypeCache::getInstance()->getObjectTypes('com.woltlab.wcf.bulkProcessing.user.action');

        return \array_any(
            $actions,
            static fn(ObjectType $action) => $action->validateOptions() && $action->validatePermissions()
        );
    }

    /**
     * Adds the given filters to the given user list. Returns whether any active
     * filter has been applied.
     *
     * No users are matched if there are no active filters.
     */
    public function applyFilters(?string $conditions, UserList $userList): bool
    {
        return $this->getHandler()->applyFilters($userList, $conditions);
    }
}
