<?php

namespace wcf\data\user\follow;

use wcf\data\AbstractDatabaseObjectAction;
use wcf\data\IGroupedUserListAction;
use wcf\data\user\User;
use wcf\data\user\UserProfile;
use wcf\system\cache\runtime\UserProfileRuntimeCache;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\exception\UserInputException;
use wcf\system\user\activity\event\UserActivityEventHandler;
use wcf\command\user\Follow;
use wcf\command\user\Unfollow;
use wcf\system\user\GroupedUserList;
use wcf\system\user\storage\UserStorageHandler;
use wcf\system\WCF;

/**
 * Executes follower-related actions.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractDatabaseObjectAction<UserFollow, UserFollowEditor>
 * @deprecated 6.3 use the `Follow` / `Unfollow` commands or `UserFollowBuilder` instead.
 */
class UserFollowAction extends AbstractDatabaseObjectAction implements IGroupedUserListAction
{
    /**
     * @inheritDoc
     */
    protected $allowGuestAccess = ['getGroupedUserList'];

    /**
     * @var ?UserProfile
     */
    public $userProfile;

    /**
     * Validates given parameters.
     *
     * @return void
     * @deprecated 6.1 use `wcf\system\endpoint\controller\core\users\FollowUser` instead
     */
    public function validateFollow()
    {
        $this->validateTargetUser();

        if (new User($this->parameters['data']['userID'])->canBeFollowed === 0) {
            throw new PermissionDeniedException();
        }
    }

    private function validateTargetUser(): void
    {
        $this->readInteger('userID', false, 'data');

        if ($this->parameters['data']['userID'] === WCF::getUser()->userID) {
            throw new PermissionDeniedException();
        }

        // check if current user is ignored by target user
        $sql = "SELECT  ignoreID
                FROM    wcf1_user_ignore
                WHERE   userID = ?
                    AND ignoreUserID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            $this->parameters['data']['userID'],
            WCF::getUser()->userID,
        ]);

        $ignoreID = $statement->fetchSingleColumn();
        if ($ignoreID !== false) {
            throw new PermissionDeniedException();
        }
    }

    /**
     * Follows a user.
     *
     * @return array{following: 1}
     * @deprecated 6.1 use `wcf\system\endpoint\controller\core\users\FollowUser` instead
     */
    public function follow()
    {
        new Follow(WCF::getUser(), new User($this->parameters['data']['userID']))();

        return [
            'following' => 1,
        ];
    }

    /**
     * @return void
     * @deprecated 6.1 use `wcf\system\endpoint\controller\core\users\UnfollowUser` instead
     */
    public function validateUnfollow()
    {
        $this->validateTargetUser();
    }

    /**
     * Stops following a user.
     *
     * @return array{following: 0}
     * @deprecated 6.1 use `wcf\system\endpoint\controller\core\users\UnfollowUser` instead
     */
    public function unfollow()
    {
        new Unfollow(WCF::getUser(), new User($this->parameters['data']['userID']))();

        return [
            'following' => 0,
        ];
    }

    #[\Override]
    public function validateDelete()
    {
        // read objects
        if ($this->objects === []) {
            $this->readObjects();

            if ($this->objects === []) {
                throw new UserInputException('objectIDs');
            }
        }

        // validate ownership
        foreach ($this->getObjects() as $follow) {
            if ($follow->userID !== WCF::getUser()->userID) {
                throw new PermissionDeniedException();
            }
        }
    }

    #[\Override]
    public function delete()
    {
        $returnValues = parent::delete();

        $followUserIDs = [];
        foreach ($this->getObjects() as $follow) {
            $followUserIDs[] = $follow->followUserID;
            // remove activity event
            UserActivityEventHandler::getInstance()->removeEvents(
                'com.woltlab.wcf.user.recentActivityEvent.follow',
                [$follow->followUserID]
            );
        }

        // reset storage
        UserStorageHandler::getInstance()->reset($followUserIDs, 'followerUserIDs');
        UserStorageHandler::getInstance()->reset([WCF::getUser()->userID], 'followingUserIDs');

        return $returnValues;
    }

    #[\Override]
    /**
     * @deprecated 6.3 No longer in use.
     */
    public function validateGetGroupedUserList()
    {
        $this->readInteger('pageNo');
        $this->readInteger('userID');

        $this->userProfile = UserProfileRuntimeCache::getInstance()->getObject($this->parameters['userID']);
        if ($this->userProfile === null) {
            throw new UserInputException('userID');
        }
        if ($this->userProfile->isProtected()) {
            throw new PermissionDeniedException();
        }

        if ($this->parameters['pageNo'] < 1) {
            throw new UserInputException('pageNo');
        }
    }

    #[\Override]
    /**
     * @deprecated 6.3 No longer in use.
     */
    public function getGroupedUserList()
    {
        // resolve page count
        $sql = "SELECT  COUNT(*)
                FROM    wcf1_user_follow
                WHERE   followUserID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$this->parameters['userID']]);
        $pageCount = (int)\ceil($statement->fetchSingleColumn() / 20);

        // get user ids
        $sql = "SELECT  userID
                FROM    wcf1_user_follow
                WHERE   followUserID = ?";
        $statement = WCF::getDB()->prepare($sql, 20, ($this->parameters['pageNo'] - 1) * 20);
        $statement->execute([$this->parameters['userID']]);
        $userIDs = $statement->fetchAll(\PDO::FETCH_COLUMN);

        // create group
        $group = new GroupedUserList();
        $group->addUserIDs($userIDs);

        // load user profiles
        GroupedUserList::loadUsers();

        return [
            'pageCount' => $pageCount,
            'template' => WCF::getTPL()->render('wcf', 'groupedUserList', [
                'groupedUsers' => [$group],
            ]),
        ];
    }
}
