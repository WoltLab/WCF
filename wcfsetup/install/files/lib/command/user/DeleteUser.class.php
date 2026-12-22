<?php

namespace wcf\command\user;

use wcf\command\file\DeleteFiles;
use wcf\command\textModule\DeleteTextModules;
use wcf\data\file\File;
use wcf\data\text\module\TextModule;
use wcf\data\text\module\TextModuleList;
use wcf\data\user\User;
use wcf\data\user\UserBuilder;
use wcf\event\user\UserDeleted;
use wcf\event\user\UserDeleting;
use wcf\system\attachment\AttachmentHandler;
use wcf\system\comment\CommentHandler;
use wcf\system\event\EventHandler;
use wcf\system\user\notification\UserNotificationHandler;

/**
 * Deletes a user.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteUser
{
    public function __construct(
        private readonly User $user,
    ) {}

    public function __invoke(): void
    {
        EventHandler::getInstance()->fire(new UserDeleting($this->user));

        $this->cleanup($this->user);

        UserBuilder::delete($this->user);

        EventHandler::getInstance()->fire(new UserDeleted($this->user));
    }

    private function cleanup(User $user): void
    {
        $fileIDs = \array_values(\array_filter([$user->avatarFileID, $user->coverPhotoFileID]));
        if ($fileIDs !== []) {
            $files = File::findByIDs($fileIDs);
            if ($files !== []) {
                new DeleteFiles(\array_values($files))();
            }
        }

        CommentHandler::getInstance()->deleteObjects(
            'com.woltlab.wcf.user.profileComment',
            [$user->userID]
        );

        AttachmentHandler::removeAttachments(
            'com.woltlab.wcf.user.signature',
            [$user->userID]
        );

        // Must run before the deletion, the foreign key resets the `userID` and
        // private text modules are inaccessible without their creator.
        $textModuleList = new TextModuleList();
        $textModuleList->getConditionBuilder()->add('text_module.userID = ?', [$user->userID]);
        $textModuleList->getConditionBuilder()->add('text_module.visibility = ?', [TextModule::VISIBILITY_PRIVATE]);
        $textModuleList->readObjects();
        new DeleteTextModules($textModuleList->getObjects())();

        // Must run before the deletion, the author entries of notifications
        // are removed by a foreign key on deletion.
        new MarkActivationNotificationsAsConfirmed($user)();

        UserNotificationHandler::getInstance()->removeNotifications(
            'com.woltlab.wcf.user.registration.notification',
            [$user->userID]
        );
    }
}
