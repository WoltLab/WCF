<?php

namespace wcf\system\condition;

use wcf\data\condition\Condition;
use wcf\data\DatabaseObjectList;
use wcf\data\user\User;
use wcf\data\user\UserList;
use wcf\system\exception\UserInputException;
use wcf\system\WCF;

/**
 * Condition implementation for the registration date of a user.
 *
 * @author  Matthias Schmidt
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated  6.3 Use `wcf\system\object\filter\user\UserRegistrationDateObjectFilter` instead.
 *
 * @implements IObjectListCondition<UserList>
 */
class UserRegistrationDateCondition extends AbstractSingleFieldCondition implements
    IContentCondition,
    IObjectListCondition,
    IUserCondition
{
    use TObjectListUserCondition;

    /**
     * @inheritDoc
     */
    protected $label = 'wcf.user.condition.registrationDate';

    /**
     * registration start date
     * @var string
     */
    protected $registrationDateEnd = '';

    /**
     * registration start date
     * @var string
     */
    protected $registrationDateStart = '';

    #[\Override]
    public function addObjectListCondition(DatabaseObjectList $objectList, array $conditionData)
    {
        if (isset($conditionData['registrationDateEnd'])) {
            $registrationDateEnd = \DateTime::createFromFormat(
                'Y-m-d',
                $conditionData['registrationDateEnd'],
                new \DateTimeZone(\TIMEZONE)
            );
            $registrationDateEnd->setTime(23, 59, 59);
            $objectList->getConditionBuilder()->add(
                'user_table.registrationDate < ?',
                [$registrationDateEnd->getTimestamp()]
            );
        }
        if (isset($conditionData['registrationDateStart'])) {
            $registrationDateStart = \DateTime::createFromFormat(
                'Y-m-d',
                $conditionData['registrationDateStart'],
                new \DateTimeZone(\TIMEZONE)
            );
            $registrationDateStart->setTime(0, 0, 0);
            $objectList->getConditionBuilder()->add(
                'user_table.registrationDate >= ?',
                [$registrationDateStart->getTimestamp()]
            );
        }
    }

    #[\Override]
    public function checkUser(Condition $condition, User $user)
    {
        $dateStart = $condition->registrationDateStart;
        if ($dateStart !== null) {
            $registrationDateStart = \DateTime::createFromFormat(
                'Y-m-d',
                $dateStart,
                new \DateTimeZone(\TIMEZONE)
            );
            if ($registrationDateStart !== false) {
                $registrationDateStart->setTime(0, 0, 0);
                if ($user->registrationDate < $registrationDateStart->getTimestamp()) {
                    return false;
                }
            }
        }

        $dateEnd = $condition->registrationDateEnd;
        if ($dateEnd !== null) {
            $registrationDateEnd = \DateTime::createFromFormat(
                'Y-m-d',
                $dateEnd,
                new \DateTimeZone(\TIMEZONE)
            );
            if ($registrationDateEnd !== false) {
                $registrationDateEnd->setTime(23, 59, 59);
                if ($user->registrationDate >= $registrationDateEnd->getTimestamp()) {
                    return false;
                }
            }
        }

        return true;
    }

    #[\Override]
    public function getData()
    {
        $data = [];

        if (\strlen($this->registrationDateStart) > 0) {
            $data['registrationDateStart'] = $this->registrationDateStart;
        }
        if (\strlen($this->registrationDateEnd) > 0) {
            $data['registrationDateEnd'] = $this->registrationDateEnd;
        }

        if ($data !== []) {
            return $data;
        }

        return null;
    }

    #[\Override]
    protected function getFieldElement()
    {
        $start = WCF::getLanguage()->get('wcf.date.period.start');
        $end = WCF::getLanguage()->get('wcf.date.period.end');

        return <<<HTML
<input type="date" id="registrationDateStart" name="registrationDateStart" value="{$this->registrationDateStart}" placeholder="{$start}">
<input type="date" id="registrationDateEnd" name="registrationDateEnd" value="{$this->registrationDateEnd}" placeholder="{$end}">
HTML;
    }

    #[\Override]
    public function readFormParameters()
    {
        if (isset($_POST['registrationDateEnd'])) {
            $this->registrationDateEnd = $_POST['registrationDateEnd'];
        }
        if (isset($_POST['registrationDateStart'])) {
            $this->registrationDateStart = $_POST['registrationDateStart'];
        }
    }

    #[\Override]
    public function reset()
    {
        $this->registrationDateEnd = '';
        $this->registrationDateStart = '';
    }

    #[\Override]
    public function setData(Condition $condition)
    {
        $registrationDateEnd = $condition->registrationDateEnd;
        if ($registrationDateEnd !== null) {
            $this->registrationDateEnd = $registrationDateEnd;
        }

        $registrationDateStart = $condition->registrationDateStart;
        if ($registrationDateStart !== null) {
            $this->registrationDateStart = $registrationDateStart;
        }
    }

    #[\Override]
    public function validate()
    {
        $registrationDateEnd = $registrationDateStart = null;
        if (\strlen($this->registrationDateStart) > 0) {
            $registrationDateStart = \DateTime::createFromFormat(
                'Y-m-d',
                $this->registrationDateStart,
                new \DateTimeZone(\TIMEZONE)
            );
            if ($registrationDateStart === false) {
                $this->errorMessage = 'wcf.condition.timestamp.error.invalidStart';

                throw new UserInputException('registrationDate', 'invalidStart');
            }
        }
        if (\strlen($this->registrationDateEnd) > 0) {
            $registrationDateEnd = \DateTime::createFromFormat(
                'Y-m-d',
                $this->registrationDateEnd,
                new \DateTimeZone(\TIMEZONE)
            );
            if ($registrationDateEnd === false) {
                $this->errorMessage = 'wcf.condition.timestamp.error.invalidEnd';

                throw new UserInputException('registrationDate', 'invalidEnd');
            }
        }

        if (
            $registrationDateEnd !== null
            && $registrationDateStart !== null
            && $registrationDateEnd < $registrationDateStart
        ) {
            $this->errorMessage = 'wcf.condition.timestamp.error.endBeforeStart';

            throw new UserInputException('registrationDate', 'endBeforeStart');
        }
    }

    #[\Override]
    public function showContent(Condition $condition)
    {
        if (WCF::getUser()->isGuest()) {
            return false;
        }

        return $this->checkUser($condition, WCF::getUser());
    }
}
