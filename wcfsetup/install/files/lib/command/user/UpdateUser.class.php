<?php

namespace wcf\command\user;

use wcf\data\user\User;
use wcf\data\user\UserBuilder;
use wcf\event\user\UserRenamed;
use wcf\event\user\UserUpdated;
use wcf\system\event\EventHandler;
use wcf\system\moderation\queue\ModerationQueueManager;
use wcf\system\session\SessionHandler;
use wcf\system\user\group\assignment\UserGroupAssignmentHandler;
use wcf\system\user\rename\UsernameColumn;
use wcf\system\user\storage\UserStorageHandler;
use wcf\system\WCF;

/**
 * Updates a user.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UpdateUser
{
    public function __construct(
        private readonly UserBuilder $builder,
        private readonly bool $ignoreUserGroupAssignments = false,
    ) {}

    public function __invoke(): User
    {
        $oldUser = $this->builder->getExistingObject();
        $this->builder->update();

        // The object returned by the builder lacks the changes to the user options.
        $user = new User($oldUser->userID);

        if ($user->username !== $oldUser->username) {
            $this->rename($user, $oldUser->username);
        }

        if ($this->builder->isPasswordChanged()) {
            // Reading the session ID starts a session, which a guest setting a new password lacks.
            $session = SessionHandler::getInstance();
            $session->deleteUserSessionsExcept(
                $user,
                $session->isPersisted() ? $session->sessionID : null
            );
        }

        if ($user->userID === WCF::getUser()->userID && $user->languageID !== $oldUser->languageID) {
            WCF::setLanguage($user->languageID);
        }

        if ($this->builder->getLanguageIDs() !== null) {
            UserStorageHandler::getInstance()->reset([$user->userID], 'languageIDs');
        }

        $groupsChanged = $this->builder->getGroupIDs() !== null;
        if ($groupsChanged) {
            UserStorageHandler::getInstance()->reset([$user->userID], 'groupIDs');
            $this->resetModerationQueueAssignments($user);
        }

        // The automatic group assignments and the user rank can depend on user options.
        if ($groupsChanged || $this->builder->getUserOptions() !== null) {
            if (!$this->ignoreUserGroupAssignments) {
                UserGroupAssignmentHandler::getInstance()->checkUsers([$user->userID]);
            }

            if (\MODULE_USER_RANK !== 0) {
                new RefreshUserRanks([$user])();
            }
        }

        if ($groupsChanged && \MODULE_USERS_ONLINE !== 0) {
            new RefreshUserOnlineMarkings([$user])();
        }

        if ($this->isFollowingDisallowed($user)) {
            new RemoveFollowers($user)();
        }

        EventHandler::getInstance()->fire(new UserUpdated($user, $this->builder));

        return $user;
    }

    private function isFollowingDisallowed(User $user): bool
    {
        $optionID = User::getUserOptionID('canBeFollowed');
        if ($optionID === null) {
            return false;
        }

        return isset($this->builder->getUserOptions()[$optionID]) && $user->canBeFollowed === 0;
    }

    /**
     * Removes the assignments to the moderation queue, the access to the queue
     * entries depends on the permissions of the user groups.
     */
    private function resetModerationQueueAssignments(User $user): void
    {
        $sql = "DELETE FROM wcf1_moderation_queue_to_user
                WHERE       userID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$user->userID]);

        ModerationQueueManager::getInstance()->resetModerationCount($user->userID);
    }

    /**
     * Updates the username that is stored alongside the user id in other tables.
     */
    private function rename(User $user, string $oldUsername): void
    {
        $event = new UserRenamed($user, $oldUsername);
        EventHandler::getInstance()->fire($event);

        WCF::getDB()->beginTransaction();
        foreach ([...$this->getUsernameColumns(), ...$event->getUsernameColumns()] as $column) {
            new UpdateUsernameColumn($column, $user)();
        }
        WCF::getDB()->commitTransaction();
    }

    /**
     * @return list<UsernameColumn>
     */
    private function getUsernameColumns(): array
    {
        return [
            new UsernameColumn('wcf1_article'),
            new UsernameColumn('wcf1_comment'),
            new UsernameColumn('wcf1_comment_response'),
            new UsernameColumn('wcf1_media'),
            new UsernameColumn('wcf1_modification_log'),
            new UsernameColumn('wcf1_poll'),
            new UsernameColumn('wcf1_text_module'),
            new UsernameColumn('wcf1_page_notice'),
        ];
    }
}
