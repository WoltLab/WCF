<?php

namespace wcf\system\attachment;

use wcf\data\user\group\UserGroup;
use wcf\data\user\UserProfile;
use wcf\system\cache\runtime\UserProfileRuntimeCache;
use wcf\system\WCF;
use wcf\util\ArrayUtil;

/**
 * Attachment object type implementation for posts.
 *
 * @author  Joshua Ruesweg
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       5.2
 *
 * @extends AbstractAttachmentObjectType<UserProfile>
 */
class SignatureAttachmentObjectType extends AbstractAttachmentObjectType
{
    #[\Override]
    public function canDownload(int $objectID)
    {
        if (\MODULE_USER_SIGNATURE === 0) {
            return false;
        }
        if ($objectID !== 0) {
            $userProfile = UserProfileRuntimeCache::getInstance()->getObject($objectID);

            if ($this->canEditUser($userProfile)) {
                return true;
            }
            if ($userProfile->disableSignature !== 0) {
                return false;
            }
            if ($userProfile->banned !== 0) {
                return false;
            }

            return true;
        }

        return $this->canAddUser();
    }

    #[\Override]
    public function canViewPreview(int $objectID)
    {
        return $this->canDownload($objectID);
    }

    #[\Override]
    public function canUpload(int $objectID, int $parentObjectID = 0)
    {
        if (\MODULE_USER_SIGNATURE === 0) {
            return false;
        }

        if ($objectID === 0) {
            return $this->canAddUser();
        }
        $userProfile = UserProfileRuntimeCache::getInstance()->getObject($objectID);
        if ($this->canEditUser($userProfile)) {
            return true;
        }

        if ($objectID !== WCF::getUser()->userID) {
            return false;
        }

        if ($userProfile->disableSignature !== 0) {
            return false;
        }
        if (!$userProfile->hasPermission('user.signature.attachment.canUpload')) {
            return false;
        }

        return true;
    }

    #[\Override]
    public function canDelete(int $objectID)
    {
        return $this->canUpload($objectID);
    }

    #[\Override]
    public function cacheObjects(array $objectIDs)
    {
        $this->setCachedObjects(UserProfileRuntimeCache::getInstance()->getObjects($objectIDs));
    }

    #[\Override]
    public function getMaxSize()
    {
        return WCF::getSession()->getPermission('user.signature.attachment.maxSize');
    }

    #[\Override]
    public function getAllowedExtensions()
    {
        return ArrayUtil::trim(\explode(
            "\n",
            WCF::getSession()->getPermission('user.signature.attachment.allowedExtensions')
        ));
    }

    #[\Override]
    public function getMaxCount()
    {
        return WCF::getSession()->getPermission('user.signature.attachment.maxCount');
    }

    #[\Override]
    public function setPermissions(array $attachments)
    {
        $objectIDs = [];
        foreach ($attachments as $attachment) {
            // set default permissions
            $attachment->setPermissions([
                'canDownload' => false,
                'canViewPreview' => false,
            ]);

            if ($attachment->objectID !== null && $this->getObject($attachment->objectID) === null) {
                $objectIDs[] = $attachment->objectID;
            }
        }

        if ($objectIDs !== []) {
            $this->cacheObjects($objectIDs);
        }

        foreach ($attachments as $attachment) {
            $userProfile = $attachment->objectID !== null ? $this->getObject($attachment->objectID) : null;
            if ($userProfile !== null) {
                if (!$userProfile->showSignature() && $attachment->userID !== WCF::getUser()->userID) {
                    continue;
                }

                $attachment->setPermissions([
                    'canDownload' => true,
                    'canViewPreview' => true,
                ]);
            }
        }
    }

    private function canAddUser(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canAddUser');
    }

    private function canEditUser(UserProfile $userProfile): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canEditUser')
            && UserGroup::isAccessibleGroup($userProfile->getGroupIDs())
            && WCF::getSession()->hasPermission('user.signature.attachment.canUpload');
    }
}
