<?php

namespace wcf\system\cache\builder;

use wcf\data\user\group\UserGroup;
use wcf\data\user\group\UserGroupList;
use wcf\system\WCF;

/**
 * Caches all user groups.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class UserGroupCacheBuilder extends AbstractCacheBuilder
{
    #[\Override]
    public function rebuild(array $parameters)
    {
        $data = [
            'types' => [],
            'groups' => [],
        ];

        // get all user groups
        $groupList = new UserGroupList();
        $groupList->readObjects();
        $groups = $groupList->getObjects();

        foreach ($groups as $group) {
            if (!isset($data['types'][$group->groupType])) {
                $data['types'][$group->groupType] = [];
            }

            $data['types'][$group->groupType][] = $group->groupID;
            $data['groups'][$group->groupID] = $group;
        }

        $data['adminGroupIDs'] = $this->getAdminGroupIDs($groups);

        return $data;
    }

    /**
     * Returns the ids of the 'Owner' group and of the user groups that can
     * access all other user groups.
     *
     * @param array<int, UserGroup> $groups
     * @return list<int>
     */
    private function getAdminGroupIDs(array $groups): array
    {
        $sql = "SELECT      option_value.groupID, option_value.optionValue
                FROM        wcf1_user_group_option_value option_value
                INNER JOIN  wcf1_user_group_option group_option
                ON          group_option.optionID = option_value.optionID
                WHERE       group_option.optionName = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute(['admin.user.accessibleGroups']);
        $accessibleGroupIDs = $statement->fetchMap('groupID', 'optionValue');

        $groupIDs = [];
        foreach ($groups as $group) {
            if ($group->groupType !== UserGroup::OWNER) {
                $groupIDs[] = $group->groupID;
            }
        }

        $adminGroupIDs = [];
        foreach ($groups as $group) {
            if ($group->groupType === UserGroup::OWNER) {
                $adminGroupIDs[] = $group->groupID;

                continue;
            }

            $values = \explode(',', (string)($accessibleGroupIDs[$group->groupID] ?? ''));
            if (\array_diff($groupIDs, $values) === []) {
                $adminGroupIDs[] = $group->groupID;
            }
        }

        return $adminGroupIDs;
    }
}
