<?php

namespace wcf\data\user\online;

use wcf\data\option\OptionAction;
use wcf\data\session\SessionList;
use wcf\data\user\group\UserGroup;
use wcf\data\user\User;
use wcf\data\user\UserProfile;
use wcf\system\event\EventHandler;
use wcf\system\user\UserProfileHandler;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Represents a list of currently online users.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends SessionList<UserOnline>
 */
class UsersOnlineList extends SessionList
{
    /**
     * @inheritDoc
     */
    public $sqlOrderBy = 'user_table.username';

    /**
     * users online stats
     * @var array{total: int, invisible: int, members: int, guests: int}
     */
    public $stats = [
        'total' => 0,
        'invisible' => 0,
        'members' => 0,
        'guests' => 0,
    ];

    /**
     * users online markings
     * @var ?string[]
     */
    public $usersOnlineMarkings;

    public function __construct()
    {
        parent::__construct();

        $this->sqlSelects .= "user_option_value.*, user_group.userOnlineMarking, user_table.*";

        $this->sqlConditionJoins .= "
            LEFT JOIN   wcf1_user user_table
            ON          user_table.userID = session.userID";
        $this->sqlJoins .= "
            LEFT JOIN   wcf1_user user_table
            ON          user_table.userID = session.userID
            LEFT JOIN   wcf1_user_option_value user_option_value
            ON          user_option_value.userID = user_table.userID
            LEFT JOIN   wcf1_user_group user_group
            ON          user_group.groupID = user_table.userOnlineGroupID";

        $this->getConditionBuilder()->add('session.lastActivityTime > ?', [\TIME_NOW - \USER_ONLINE_TIMEOUT]);
    }

    #[\Override]
    public function readObjects()
    {
        parent::readObjects();

        $objects = $this->objects;
        $this->indexToObject = $this->objects = [];

        foreach ($objects as $object) {
            // @phpstan-ignore argument.type
            $object = new UserOnline(new User(null, null, $object));
            if ($object->isGuest() || self::isVisibleUser($object)) {
                $this->objects[$object->sessionID] = $object;
                $this->indexToObject[] = $object->sessionID;
            }
        }
        $this->objectIDs = $this->indexToObject;
        $this->rewind();
    }

    /**
     * Fetches users online stats.
     *
     * @return void
     */
    public function readStats()
    {
        $conditionBuilder = clone $this->getConditionBuilder();
        $conditionBuilder->add('session.spiderIdentifier IS NULL');

        // Guests are only counted, because loading them would exhaust the memory if there are
        // tens of thousands of them. The option values are joined for conditions added by plugins.
        $sql = "SELECT      COUNT(*) AS total, COUNT(session.userID) AS members
                FROM        wcf1_session session
                LEFT JOIN   wcf1_user_option_value user_option_value
                ON          user_option_value.userID = session.userID
                {$conditionBuilder}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditionBuilder->getParameters());
        $row = $statement->fetchSingleRow();

        $this->stats['total'] = $row['total'];
        $this->stats['members'] = $row['members'];
        $this->stats['guests'] = $row['total'] - $row['members'];
        $this->stats['invisible'] = 0;

        // `isVisibleUser()` lets this permission see every user.
        if ($this->stats['members'] === 0 || WCF::getSession()->hasPermission('admin.user.canViewInvisible')) {
            return;
        }

        // The option is stored as text, members without a value are visible to everyone.
        $optionColumn = 'user_option_value.userOption' . User::getUserOptionID('canViewOnlineStatus');
        $conditionBuilder->add('session.userID IS NOT NULL');
        $conditionBuilder->add("{$optionColumn} <> ?", [(string)UserProfile::ACCESS_EVERYONE]);

        $sql = "SELECT      {$optionColumn} AS canViewOnlineStatus, session.userID
                FROM        wcf1_session session
                LEFT JOIN   wcf1_user_option_value user_option_value
                ON          user_option_value.userID = session.userID
                {$conditionBuilder}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditionBuilder->getParameters());

        while ($row = $statement->fetchArray()) {
            if (!self::isVisibleUser(new UserOnline(new User(null, $row)))) {
                $this->stats['invisible']++;
            }
        }
    }

    /**
     * Returns a list of the users online markings.
     *
     * @return string[]
     */
    public function getUsersOnlineMarkings()
    {
        if ($this->usersOnlineMarkings === null) {
            $this->usersOnlineMarkings = $priorities = [];

            // get groups
            foreach (UserGroup::getGroupsByType() as $group) {
                if ($group->userOnlineMarking !== '%s') {
                    $priorities[] = $group->priority;
                    $this->usersOnlineMarkings[] = \str_replace(
                        '%s',
                        StringUtil::encodeHTML(WCF::getLanguage()->get($group->groupName)),
                        $group->userOnlineMarking
                    );
                }
            }

            // sort list
            \array_multisort($priorities, \SORT_DESC, $this->usersOnlineMarkings);
        }

        return $this->usersOnlineMarkings;
    }

    /**
     * Checks the users online record.
     *
     * @return void
     */
    public function checkRecord()
    {
        $usersOnlineTotal = $this->stats['members'];
        if ($usersOnlineTotal > \USERS_ONLINE_RECORD) {
            // save new record
            $optionAction = new OptionAction([], 'import', [
                'data' => [
                    'users_online_record' => $usersOnlineTotal,
                    'users_online_record_time' => \TIME_NOW,
                ],
            ]);
            $optionAction->executeAction();
        }
    }

    /**
     * Checks the 'canViewOnlineStatus' setting.
     *
     * @return  bool
     * @deprecated  5.3             Use `isVisibleUser` instead
     */
    public static function isVisible(int $userID, int $canViewOnlineStatus)
    {
        if (WCF::getSession()->hasPermission('admin.user.canViewInvisible') || $userID === WCF::getUser()->userID) {
            return true;
        }

        $data = [
            'result' => false,
            'userID' => $userID,
            'canViewOnlineStatus' => $canViewOnlineStatus,
        ];

        switch ($canViewOnlineStatus) {
            case UserProfile::ACCESS_EVERYONE:
                $data['result'] = true;
                break;

            case UserProfile::ACCESS_REGISTERED:
                if (!WCF::getUser()->isGuest()) {
                    $data['result'] = true;
                }
                break;

            case UserProfile::ACCESS_FOLLOWING:
                if (UserProfileHandler::getInstance()->isFollower($userID)) {
                    $data['result'] = true;
                }
                break;
        }

        EventHandler::getInstance()->fireAction(static::class, 'isVisible', $data);

        return $data['result'];
    }

    /**
     * Checks the 'canViewOnlineStatus' setting for the given user.
     *
     * @param UserOnline $userOnline
     * @return      bool
     * @since       5.3
     */
    public static function isVisibleUser(UserOnline $userOnline)
    {
        if (WCF::getSession()->hasPermission('admin.user.canViewInvisible') || $userOnline->userID === WCF::getUser()->userID) {
            return true;
        }

        $data = [
            'result' => false,
            'userOnline' => $userOnline,
        ];

        switch ($userOnline->canViewOnlineStatus) {
            case UserProfile::ACCESS_EVERYONE:
                $data['result'] = true;
                break;

            case UserProfile::ACCESS_REGISTERED:
                if (!WCF::getUser()->isGuest()) {
                    $data['result'] = true;
                }
                break;

            case UserProfile::ACCESS_FOLLOWING:
                if (UserProfileHandler::getInstance()->isFollower($userOnline->userID)) {
                    $data['result'] = true;
                }
                break;
        }

        EventHandler::getInstance()->fireAction(static::class, 'isVisibleUser', $data);

        return $data['result'];
    }
}
