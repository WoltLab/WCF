<?php

namespace wcf\system\bulk\processing\user;

use wcf\data\DatabaseObject;
use wcf\data\DatabaseObjectList;
use wcf\data\user\group\UserGroup;
use wcf\data\user\User;
use wcf\data\user\UserList;
use wcf\system\bulk\processing\IFormBuilderBulkProcessingAction;
use wcf\system\form\builder\field\MultipleSelectionFormField;
use wcf\system\form\builder\IFormDocument;
use wcf\util\ArrayUtil;

/**
 * Abstract implementation of a user bulk processing action related to selecting
 * user groups.
 *
 * @author  Matthias Schmidt
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @implements IFormBuilderBulkProcessingAction<UserList>
 */
abstract class AbstractUserGroupsUserBulkProcessingAction extends AbstractUserBulkProcessingAction implements
    IFormBuilderBulkProcessingAction
{
    /**
     * list of available user groups
     * @var UserGroup[]
     */
    public $availableUserGroups = [];

    /**
     * name of the inputs used to store the selected user group ids
     * @var string
     */
    public $inputName = '';

    /**
     * ids of selected user groups
     * @var int[]
     */
    public $userGroupIDs = [];

    public function __construct(DatabaseObject $object)
    {
        parent::__construct($object);

        $this->availableUserGroups = UserGroup::getSortedAccessibleGroups(
            [],
            [UserGroup::GUESTS, UserGroup::EVERYONE, UserGroup::OWNER, UserGroup::USERS]
        );
    }

    #[\Override]
    public function executeAction(DatabaseObjectList $objectList)
    {
        $users = $this->getAccessibleUsers($objectList);

        foreach ($users as $user) {
            $this->executeUserAction($user);
        }
    }

    /**
     * Execute the action for the given user.
     *
     * @return void
     */
    abstract protected function executeUserAction(User $user);

    #[\Override]
    public function getObjectList()
    {
        $userList = parent::getObjectList();

        $this->addAccessibleUsersCondition($userList);

        return $userList;
    }

    #[\Override]
    public function getFormNodes(): array
    {
        return [
            MultipleSelectionFormField::create($this->inputName)
                ->label('wcf.acp.user.groups')
                ->options($this->availableUserGroups)
                ->required(),
        ];
    }

    #[\Override]
    public function readFormData(IFormDocument $form): void
    {
        $this->userGroupIDs = ArrayUtil::toIntegerArray($form->getFormField($this->inputName)->getValue());
    }

    #[\Override]
    public function isAvailable()
    {
        return $this->availableUserGroups !== [];
    }

    #[\Override]
    public function canRunInWorker(): bool
    {
        return true;
    }

    #[\Override]
    public function getAdditionalParameters(): array
    {
        return [
            'userGroupIDs' => $this->userGroupIDs,
        ];
    }

    #[\Override]
    public function loadAdditionalParameters(array $data): void
    {
        $this->userGroupIDs = $data['userGroupIDs'] ?? [];
    }
}
