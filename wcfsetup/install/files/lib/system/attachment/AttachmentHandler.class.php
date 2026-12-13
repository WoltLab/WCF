<?php

namespace wcf\system\attachment;

use ParagonIE\ConstantTime\Hex;
use wcf\data\attachment\AttachmentBuilder;
use wcf\data\attachment\AttachmentList;
use wcf\data\object\type\ObjectType;
use wcf\data\object\type\ObjectTypeCache;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\exception\SystemException;
use wcf\system\file\processor\AttachmentFileProcessor;
use wcf\system\file\processor\FileProcessor;
use wcf\system\file\processor\UploaderToken;
use wcf\system\session\SessionHandler;
use wcf\system\WCF;

/**
 * Handles uploaded attachments.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class AttachmentHandler implements \Countable
{
    /**
     * object type
     * @var ObjectType
     */
    protected $objectType;

    /**
     * object type
     * @var IAttachmentObjectType
     * @phpstan-ignore missingType.generics
     */
    protected $processor;

    /**
     * object id
     * @var int
     */
    protected $objectID = 0;

    /**
     * parent object id
     * @var int
     */
    protected $parentObjectID = 0;

    /**
     * list of temp hashes
     * @var string[]
     */
    protected $tmpHash = [];

    /**
     * list of attachments
     * @var ?AttachmentList
     */
    protected $attachmentList;

    private AttachmentFileProcessor $fileProcessor;

    /**
     * @throws SystemException
     */
    public function __construct(string $objectType, int $objectID, string $tmpHash = '', int $parentObjectID = 0)
    {
        if ($objectID === 0 && $tmpHash === '') {
            throw new SystemException('objectID and tmpHash cannot be empty at the same time');
        }

        $this->objectType = ObjectTypeCache::getInstance()->getObjectTypeByName(
            'com.woltlab.wcf.attachment.objectType',
            $objectType
        );
        $this->processor = $this->objectType->getProcessor();
        $this->objectID = $objectID;
        $this->parentObjectID = $parentObjectID;

        if (\strpos($tmpHash, ',') !== false) {
            $this->tmpHash = \explode(',', $tmpHash);
        } else {
            $this->tmpHash = [$tmpHash];
        }
    }

    /**
     * Returns a list of attachments.
     *
     * @return AttachmentList
     */
    public function getAttachmentList()
    {
        if ($this->attachmentList === null) {
            $this->attachmentList = new AttachmentList();
            $this->attachmentList->sqlOrderBy = 'attachment.showOrder';
            $this->attachmentList->getConditionBuilder()->add('objectTypeID = ?', [$this->objectType->objectTypeID]);
            if ($this->objectID !== 0) {
                $this->attachmentList->getConditionBuilder()->add('objectID = ?', [$this->objectID]);
            } else {
                // Attachments that belong to an object carry an empty hash, therefore a
                // blank value must never be used to look them up. Trailing whitespace is
                // ignored by the comparison of the database.
                $tmpHashes = \array_filter($this->tmpHash, static function ($tmpHash) {
                    return \trim($tmpHash) !== '';
                });

                if ($tmpHashes === []) {
                    $this->attachmentList->getConditionBuilder()->add('1 = 0');
                } else {
                    $this->attachmentList->getConditionBuilder()->add('tmpHash IN (?)', [$tmpHashes]);
                    self::addUploaderCondition($this->attachmentList->getConditionBuilder());
                }
            }
            $this->attachmentList->readObjects();
        }

        return $this->attachmentList;
    }

    #[\Override]
    public function count(): int
    {
        return \count($this->getAttachmentList());
    }

    /**
     * Sets the object id of temporary saved attachments.
     *
     * @return void
     */
    public function updateObjectID(int $objectID)
    {
        $conditions = new PreparedStatementConditionBuilder();
        $conditions->add("objectTypeID = ?", [$this->objectType->objectTypeID]);
        $conditions->add("tmpHash IN (?)", [$this->tmpHash]);
        $conditions->add("(objectID IS NULL OR objectID = 0)");
        self::addUploaderCondition($conditions);

        // Only the temporary attachments of guests are still pending, see `AttachmentFileProcessor::adopt()`.
        $fileIDs = [];
        if (WCF::getUser()->isGuest()) {
            $sql = "SELECT  fileID
                    FROM    wcf1_attachment
                    " . $conditions . "
                        AND fileID IS NOT NULL";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute($conditions->getParameters());
            $fileIDs = $statement->fetchAll(\PDO::FETCH_COLUMN);
        }

        $sql = "UPDATE  wcf1_attachment
                SET     objectID = ?,
                        tmpHash = ''
                " . $conditions;
        $statement = WCF::getDB()->prepare($sql);

        $parameters = $conditions->getParameters();
        \array_unshift($parameters, $objectID);

        $statement->execute($parameters);

        UploaderToken::release($fileIDs);
    }

    /**
     * The tmpHash of logged-in users is derived from public data, therefore it
     * must never be the sole key to claim temporary attachments.
     */
    private static function addUploaderCondition(PreparedStatementConditionBuilder $conditions): void
    {
        $userID = WCF::getUser()->userID;
        if ($userID === 0) {
            $conditions->add('userID IS NULL');
        } else {
            $conditions->add('userID = ?', [$userID]);
        }
    }

    /**
     * Returns the per-user component of a deterministic tmpHash. For logged-in users this
     * is public data, so `addUploaderCondition()` is what blocks claiming by third parties.
     *
     * Guests with on-demand sessions receive a random value, because reading the session id
     * would start a session merely by rendering the form. The form must carry that tmpHash,
     * and uploads are lost when the guest reloads the page.
     *
     * @since 6.3
     */
    public static function getTmpHashIdentifier(): string
    {
        if (!WCF::getUser()->isGuest()) {
            return (string)WCF::getUser()->userID;
        }

        if (SessionHandler::hasOnDemandGuestSessions()) {
            return Hex::encode(\random_bytes(20));
        }

        return WCF::getSession()->sessionID;
    }

    /**
     * Transfers attachments to a different object id of the same type (e.g. merging content)
     *
     * @param int[] $oldObjectIDs
     * @return void
     */
    public static function transferAttachments(string $objectType, int $newObjectID, array $oldObjectIDs)
    {
        $conditions = new PreparedStatementConditionBuilder();
        $conditions->add("objectTypeID = ?", [
            ObjectTypeCache::getInstance()->getObjectTypeByName(
                'com.woltlab.wcf.attachment.objectType',
                $objectType
            )->objectTypeID,
        ]);
        $conditions->add("objectID IN (?)", [$oldObjectIDs]);
        $parameters = $conditions->getParameters();
        \array_unshift($parameters, $newObjectID);

        $sql = "UPDATE  wcf1_attachment
                SET     objectID = ?
                " . $conditions;
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($parameters);
    }

    /**
     * Removes all attachments for given object ids by type.
     *
     * @param int[] $objectIDs
     * @return void
     */
    public static function removeAttachments(string $objectType, array $objectIDs)
    {
        $attachmentList = new AttachmentList();
        $attachmentList->getConditionBuilder()->add("objectTypeID = ?", [
            ObjectTypeCache::getInstance()->getObjectTypeByName(
                'com.woltlab.wcf.attachment.objectType',
                $objectType
            )->objectTypeID,
        ]);
        $attachmentList->getConditionBuilder()->add("objectID IN (?)", [$objectIDs]);
        $attachmentList->readObjects();

        if (\count($attachmentList) > 0) {
            AttachmentBuilder::deleteAll($attachmentList->getObjectIDs());
        }
    }

    /**
     * @return int
     */
    public function getMaxSize()
    {
        return $this->processor->getMaxSize();
    }

    /**
     * @return string[]
     */
    public function getAllowedExtensions()
    {
        $extensions = $this->processor->getAllowedExtensions();

        if (\in_array('*', $extensions, true)) {
            return $extensions;
        }

        // Check if auto scaling is enabled and is set to convert images which
        // would yield WebP.
        if (\ATTACHMENT_IMAGE_AUTOSCALE === 0 || \ATTACHMENT_IMAGE_AUTOSCALE_FILE_TYPE === 'keep') {
            return $extensions;
        }

        if (!\in_array('webp', $extensions, true)) {
            $extensions[] = 'webp';
        }

        return $extensions;
    }

    /**
     * Returns a formatted list of the allowed file extensions.
     *
     * @return string[]
     */
    public function getFormattedAllowedExtensions()
    {
        $extensions = $this->getAllowedExtensions();

        // sort
        \sort($extensions);

        // check wildcards
        for ($i = 0, $j = \count($extensions); $i < $j; $i++) {
            if (\strpos($extensions[$i], '*') !== false) {
                for ($k = $j - 1; $k > $i; $k--) {
                    if (
                        \preg_match(
                            '/^' . \str_replace('\*', '.*', \preg_quote($extensions[$i], '/')) . '$/i',
                            $extensions[$k]
                        )
                    ) {
                        \array_splice($extensions, $k, 1);
                        $j--;
                    }
                }
            }
        }

        return $extensions;
    }

    /**
     * @return int
     */
    public function getMaxCount()
    {
        return $this->processor->getMaxCount();
    }

    /**
     * Returns true if the active user has the permission to upload attachments.
     *
     * @return bool
     */
    public function canUpload()
    {
        return $this->processor->canUpload($this->objectID, $this->parentObjectID);
    }

    /**
     * Returns the object type processor.
     *
     * @return IAttachmentObjectType
     * @phpstan-ignore missingType.generics
     */
    public function getProcessor()
    {
        return $this->processor;
    }

    /**
     * Returns the temporary hashes used to identify the relevant uploaded attachments.
     *
     * @return string[]
     * @since 5.2
     */
    public function getTmpHashes()
    {
        return $this->tmpHash;
    }

    /**
     * Sets the temporary hashes used to identify the relevant uploaded attachments.
     *
     * @param string[] $tmpHash
     * @return void
     * @since 5.2
     */
    public function setTmpHashes(array $tmpHash)
    {
        $this->tmpHash = $tmpHash;
    }

    /**
     * Returns the attachment object type
     *
     * @return ObjectType
     * @since 5.2
     */
    public function getObjectType()
    {
        return $this->objectType;
    }

    /**
     * Returns the id of the object the handled attachments belong to. If the object does not
     * exist (yet), `0` is returned.
     *
     * @return int
     * @since 5.2
     */
    public function getObjectID()
    {
        return $this->objectID;
    }

    /**
     * Returns the id of the parent object of the object the handled attachments belong to.
     * If no such parent object exists, `0` is returned.
     *
     * @return int
     * @since 5.2
     */
    public function getParentObjectID()
    {
        return $this->parentObjectID;
    }

    public function getHtmlElement(): string
    {
        return $this->getFileProcessor()->toHtmlElement(
            $this->objectType->objectType,
            $this->objectID,
            \implode(',', $this->tmpHash),
            $this->parentObjectID
        );
    }

    private function getFileProcessor(): AttachmentFileProcessor
    {
        if (!isset($this->fileProcessor)) {
            $fileProcessor = FileProcessor::getInstance()->getProcessorByName('com.woltlab.wcf.attachment');
            \assert($fileProcessor instanceof AttachmentFileProcessor);
            $this->fileProcessor = $fileProcessor;
        }

        return $this->fileProcessor;
    }
}
