<?php

namespace wcf\system\condition;

use wcf\data\condition\Condition;
use wcf\data\DatabaseObjectList;
use wcf\data\user\User;
use wcf\data\user\UserList;
use wcf\system\exception\UserInputException;
use wcf\system\WCF;

/**
 * Condition implementation for a relative interval for the registration date of
 * a user.
 *
 * @author  Matthias Schmidt
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated  6.3 Use `wcf\system\object\filter\user\UserRegistrationDaysObjectFilter` instead.
 *
 * @implements IObjectListCondition<UserList>
 */
class UserRegistrationDateIntervalCondition extends AbstractIntegerCondition implements
    IContentCondition,
    IObjectListCondition,
    IUserCondition
{
    use TObjectListUserCondition;

    /**
     * @inheritDoc
     */
    protected $label = 'wcf.user.condition.registrationDateInterval';

    /**
     * @inheritDoc
     */
    protected $minValue = 0;

    #[\Override]
    public function addObjectListCondition(DatabaseObjectList $objectList, array $conditionData): void
    {
        if (isset($conditionData['greaterThan'])) {
            $objectList->getConditionBuilder()->add(
                'user_table.registrationDate < ?',
                [\TIME_NOW - $conditionData['greaterThan'] * 86400]
            );
        }
        if (isset($conditionData['lessThan'])) {
            $objectList->getConditionBuilder()->add(
                'user_table.registrationDate > ?',
                [\TIME_NOW - $conditionData['lessThan'] * 86400]
            );
        }
    }

    #[\Override]
    public function checkUser(Condition $condition, User $user): bool
    {
        $greaterThan = $condition->greaterThan;
        if ($greaterThan !== null && $user->registrationDate >= \TIME_NOW - $greaterThan * 86400) {
            return false;
        }

        $lessThan = $condition->lessThan;
        if ($lessThan !== null && $user->registrationDate <= \TIME_NOW - $lessThan * 86400) {
            return false;
        }

        return true;
    }

    #[\Override]
    protected function getIdentifier(): string
    {
        return 'user_registrationDateInterval';
    }

    #[\Override]
    public function showContent(Condition $condition): bool
    {
        if (WCF::getUser()->isGuest()) {
            return false;
        }

        return $this->checkUser($condition, WCF::getUser());
    }

    #[\Override]
    protected function validateConflictingValues(): void
    {
        if ($this->lessThan !== null && $this->greaterThan !== null && $this->greaterThan >= $this->lessThan) {
            $this->errorMessage = 'wcf.condition.greaterThan.error.lessThan';

            throw new UserInputException('greaterThan', 'lessThan');
        }
    }
}
