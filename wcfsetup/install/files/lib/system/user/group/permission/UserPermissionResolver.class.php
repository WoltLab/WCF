<?php

namespace wcf\system\user\group\permission;

use wcf\data\user\group\option\UserGroupOption;
use wcf\data\user\group\UserGroup;
use wcf\data\user\User;
use wcf\data\user\UserProfile;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\option\user\group\BBCodeSelectUserGroupOptionType;
use wcf\system\option\user\group\IUserGroupOptionType;
use wcf\system\option\user\group\LineBreakSeparatedTextUserGroupOptionType;
use wcf\system\option\user\group\TextareaUserGroupOptionType;
use wcf\system\option\user\group\TextUserGroupOptionType;
use wcf\system\option\user\group\UserGroupsUserGroupOptionType;
use wcf\system\WCF;
use wcf\util\ArrayUtil;

/**
 * Resolves the effective permissions of a user and the user groups these
 * permissions originate from.
 *
 * The effective value is always read from the regular permission cache, the
 * raw values of the user's groups are only used to determine which groups
 * contribute to the effective value.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UserPermissionResolver
{
    private readonly UserProfile $userProfile;

    /**
     * @var list<int>
     */
    private readonly array $groupIDs;

    /**
     * Id of the owner group if the user is a member of it.
     */
    private readonly ?int $ownerGroupID;

    /**
     * Raw values per option and group, values of options that are disabled by
     * another option of the same group are already removed.
     *
     * @var ?array<string, array<int, mixed>>
     */
    private ?array $groupValues = null;

    public function __construct(
        User $user,
        private readonly UserPermissionOptionHandler $optionHandler
    ) {
        $this->userProfile = new UserProfile($user);
        $this->groupIDs = \array_values($user->getGroupIDs());

        $ownerGroupID = UserGroup::getOwnerGroupID();
        $this->ownerGroupID = \in_array($ownerGroupID, $this->groupIDs, true) ? $ownerGroupID : null;
    }

    public function resolve(UserGroupOption $option): UserPermission
    {
        $value = $this->userProfile->getPermission($option->optionName);
        $isNever = $option->optionType === 'boolean'
            && $this->userProfile->getNeverPermission($option->optionName);

        if ($this->ownerGroupID !== null && $this->isOwnerLocked($option)) {
            return new UserPermission($option, $value, $isNever, [$this->ownerGroupID], true);
        }

        $this->loadGroupValues();

        $sourceGroupIDs = [];
        $typeObject = $this->optionHandler->getTypeObject($option->optionType);
        foreach ($this->groupValues[$option->optionName] ?? [] as $groupID => $groupValue) {
            if ($this->isSource($option, $typeObject, $groupValue, $value, $isNever)) {
                $sourceGroupIDs[] = $groupID;
            }
        }

        return new UserPermission($option, $value, $isNever, $sourceGroupIDs, false);
    }

    /**
     * Returns true if the effective value of the option is enforced by the
     * owner group, regardless of the actual value of the option.
     */
    public function isOwnerLocked(UserGroupOption $option): bool
    {
        if ($this->ownerGroupID === null) {
            return false;
        }

        if ($option->optionName === 'admin.user.accessibleGroups') {
            return true;
        }

        return \in_array($option->optionName, UserGroup::getOwnerPermissions(), true);
    }

    private function isSource(
        UserGroupOption $option,
        IUserGroupOptionType $typeObject,
        mixed $groupValue,
        mixed $value,
        bool $isNever
    ): bool {
        if ($option->optionType === 'boolean') {
            if ($isNever) {
                return (int)$groupValue === -1;
            }

            return (int)$value === 1 && (int)$groupValue === 1;
        }

        // The values of these types are merged by combining the values of all
        // groups, every group that has a value contributes to the result.
        if (
            $typeObject instanceof LineBreakSeparatedTextUserGroupOptionType
            || $typeObject instanceof TextUserGroupOptionType
            || $typeObject instanceof TextareaUserGroupOptionType
            || $typeObject instanceof UserGroupsUserGroupOptionType
        ) {
            return \trim((string)$groupValue) !== '';
        }

        // The disallowed BBCodes are the intersection of the values of all
        // groups, every group that disallows exactly these BBCodes is a source.
        if ($typeObject instanceof BBCodeSelectUserGroupOptionType) {
            return $this->normalizeList((string)$groupValue) === $this->normalizeList((string)$value);
        }

        if ($value === false) {
            return false;
        }

        return (string)$groupValue === (string)$value;
    }

    /**
     * @return list<string>
     */
    private function normalizeList(string $value): array
    {
        $items = ArrayUtil::trim(\explode(',', $value));
        \sort($items);

        return $items;
    }

    private function loadGroupValues(): void
    {
        if ($this->groupValues !== null) {
            return;
        }

        $this->groupValues = [];
        if ($this->groupIDs === []) {
            return;
        }

        $conditions = new PreparedStatementConditionBuilder();
        $conditions->add("option_value.groupID IN (?)", [$this->groupIDs]);

        $sql = "SELECT      option_value.groupID,
                            option_value.optionValue,
                            option_table.optionName,
                            option_table.optionType,
                            option_table.enableOptions
                FROM        wcf1_user_group_option_value option_value
                INNER JOIN  wcf1_user_group_option option_table
                ON          option_table.optionID = option_value.optionID
                " . $conditions;
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditions->getParameters());

        $rowsByGroup = [];
        while ($row = $statement->fetchArray()) {
            $rowsByGroup[(int)$row['groupID']][$row['optionName']] = $row;
        }

        // Mirrors the handling of `enableOptions` in `UserGroupPermissionCacheBuilder`:
        // Options that are disabled by another option of the same group are ignored.
        foreach ($rowsByGroup as $groupID => $rows) {
            $disabledOptionNames = [];
            foreach ($rows as $row) {
                if ($row['enableOptions'] === null || $row['enableOptions'] === '') {
                    continue;
                }

                $typeObject = $this->optionHandler->getTypeObject($row['optionType']);
                $disabledOptionNames = \array_merge(
                    $disabledOptionNames,
                    $typeObject->getDisabledOptionNames($row['optionValue'], $row['enableOptions'])
                );
            }

            foreach ($rows as $optionName => $row) {
                if (\in_array($optionName, $disabledOptionNames, true)) {
                    continue;
                }

                $this->groupValues[$optionName][$groupID] = $row['optionValue'];
            }
        }
    }
}
