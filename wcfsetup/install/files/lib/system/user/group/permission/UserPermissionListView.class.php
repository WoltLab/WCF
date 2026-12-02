<?php

namespace wcf\system\user\group\permission;

use wcf\acp\action\UserPermissionEditAction;
use wcf\data\user\group\option\UserGroupOption;
use wcf\data\user\group\UserGroup;
use wcf\data\user\User;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;

/**
 * Provides the data for the overview of the effective permissions of a user.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UserPermissionListView
{
    private readonly UserPermissionOptionHandler $optionHandler;
    private readonly UserPermissionResolver $resolver;
    private readonly UserPermissionValueFormatter $formatter;

    public function __construct(
        public readonly User $user
    ) {
        $this->optionHandler = new UserPermissionOptionHandler(false);
        $this->optionHandler->init();
        $this->resolver = new UserPermissionResolver($user, $this->optionHandler);
        $this->formatter = new UserPermissionValueFormatter();
    }

    /**
     * Returns the tree of the options that are visible to the active user.
     *
     * @return array<mixed>
     */
    public function getOptionTree(): array
    {
        return $this->optionHandler->getOptionTree();
    }

    /**
     * Returns the option with the given id if it is visible to the active user.
     */
    public function getOption(int $optionID): ?UserGroupOption
    {
        foreach ($this->optionHandler->options as $option) {
            if ($option->optionID === $optionID) {
                return $option;
            }
        }

        return null;
    }

    /**
     * Returns the visible options whose state can change when the value of
     * the given option changes, including the option itself.
     *
     * @return list<UserGroupOption>
     */
    public function getAffectedOptions(UserGroupOption $option): array
    {
        $options = [$option];
        if ($option->enableOptions === null || $option->enableOptions === '') {
            return $options;
        }

        $optionNames = \array_map(
            static fn(string $optionName) => \ltrim(\trim($optionName), '!'),
            \explode(',', $option->enableOptions)
        );
        foreach (\array_unique($optionNames) as $optionName) {
            $affectedOption = $this->optionHandler->options[$optionName] ?? null;
            if ($affectedOption instanceof UserGroupOption && $affectedOption !== $option) {
                $options[] = $affectedOption;
            }
        }

        return $options;
    }

    /**
     * Returns the groups of the user in their regular display order.
     *
     * @return array<int, UserGroup>
     */
    public function getGroups(): array
    {
        $groupIDs = $this->user->getGroupIDs();

        return \array_filter(
            UserGroup::getSortedGroupsByType(),
            static fn(UserGroup $group) => \in_array($group->groupID, $groupIDs, true)
        );
    }

    /**
     * Returns the groups of the user whose value of the given option can be
     * edited by the active user.
     *
     * @return array<int, UserGroup>
     */
    public function getEditableGroups(UserGroupOption $option): array
    {
        if (!WCF::getSession()->hasPermission('admin.user.canEditGroup')) {
            return [];
        }

        $isOwnerLocked = $this->resolver->isOwnerLocked($option);

        return \array_filter(
            $this->getGroups(),
            static fn(UserGroup $group) => $group->isAccessible()
                && !($isOwnerLocked && $group->isOwner())
                && !($option->usersOnly !== 0 && $group->groupType === UserGroup::GUESTS)
        );
    }

    public function canEdit(UserGroupOption $option): bool
    {
        return $this->getEditableGroups($option) !== [];
    }

    /**
     * Renders the list item of the given option.
     */
    public function renderItem(UserGroupOption $option): string
    {
        $permission = $this->resolver->resolve($option);

        return WCF::getTPL()->render('wcf', 'userPermissionListItem', [
            'canEdit' => $this->canEdit($option),
            'editLink' => LinkHandler::getInstance()->getControllerLink(UserPermissionEditAction::class, [
                'id' => $this->user->userID,
                'optionID' => $option->optionID,
            ]),
            'formattedValue' => $this->formatter->format($option, $permission->value, $permission->isNever),
            'permission' => $permission,
            'sourceGroups' => UserGroup::getGroupsByIDs($permission->sourceGroupIDs),
        ]);
    }
}
