<?php

namespace wcf\system\file\processor;

use CuyZ\Valinor\Mapper\MappingError;
use wcf\command\attachment\CreateAttachment;
use wcf\data\attachment\Attachment;
use wcf\data\attachment\AttachmentBuilder;
use wcf\data\attachment\AttachmentList;
use wcf\data\file\File;
use wcf\data\file\thumbnail\FileThumbnail;
use wcf\http\Helper;
use wcf\system\attachment\AttachmentHandler;
use wcf\system\WCF;
use wcf\util\FileUtil;

/**
 * @author Alexander Ebert
 * @copyright 2001-2024 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.1
 */
final class AttachmentFileProcessor extends AbstractFileProcessor
{
    /**
     * @var array<string, ?AttachmentFileProcessorContext>
     */
    private array $mappedContexts = [];

    #[\Override]
    public function getObjectTypeName(): string
    {
        return 'com.woltlab.wcf.attachment';
    }

    #[\Override]
    public function getAllowedFileExtensions(array $context): array
    {
        $attachmentHandler = $this->getAttachmentHandlerFromContext($context);
        if ($attachmentHandler === null) {
            return [];
        }

        return $attachmentHandler->getAllowedExtensions();
    }

    #[\Override]
    public function canAdopt(File $file, array $context): bool
    {
        return Attachment::findByFileID($file->fileID) === null;
    }

    #[\Override]
    public function adopt(File $file, array $context): void
    {
        $attachmentHandler = $this->getAttachmentHandlerFromContext($context);
        if ($attachmentHandler === null) {
            // This can only happen when the associated object has vanished
            // while the file was being processed. There is nothing we can
            // meaningfully do here.
            return;
        }

        $objectID = $attachmentHandler->getObjectID();
        $tmpHash = $attachmentHandler->getTmpHashes()[0] ?? '';
        if ($objectID > 0) {
            $tmpHash = '';
        }

        $showOrder = $this->getShowOrderFromContext($context);

        $builder = AttachmentBuilder::forCreate()
            ->setObjectType($attachmentHandler->getObjectType())
            ->setObjectID($objectID)
            ->setTmpHash($tmpHash)
            ->setFile($file)
            ->setUserID(WCF::getUser()->userID ?: null)
            ->setUploadTime(\TIME_NOW)
            ->setShowOrder($showOrder);

        $attachment = new CreateAttachment($builder)();

        // The temporary attachments of guests remain pending until the message is
        // submitted, see `AttachmentHandler::updateObjectID()`.
        if (!$this->isTemporaryGuestAttachment($attachment)) {
            UploaderToken::release([$file->fileID]);
        }
    }

    #[\Override]
    public function usesUploaderToken(): bool
    {
        return true;
    }

    #[\Override]
    public function acceptUpload(string $filename, int $fileSize, array $context): FileProcessorPreflightResult
    {
        $attachmentHandler = $this->getAttachmentHandlerFromContext($context);
        if ($attachmentHandler === null) {
            return FileProcessorPreflightResult::InvalidContext;
        }

        if (!$attachmentHandler->canUpload()) {
            return FileProcessorPreflightResult::InsufficientPermissions;
        }

        if ($fileSize > $attachmentHandler->getMaxSize()) {
            return FileProcessorPreflightResult::FileSizeTooLarge;
        }

        if (!FileUtil::endsWithAllowedExtension($filename, $attachmentHandler->getAllowedExtensions())) {
            return FileProcessorPreflightResult::FileExtensionNotPermitted;
        }

        return FileProcessorPreflightResult::Passed;
    }

    #[\Override]
    public function canDelete(File $file): bool
    {
        $attachment = Attachment::findByFileID($file->fileID);
        if ($attachment === null) {
            return false;
        }

        // Only the uploader can delete the temporary attachments of guests, identified by their token.
        if ($this->isTemporaryGuestAttachment($attachment)) {
            return false;
        }

        return $attachment->canDelete();
    }

    private function isTemporaryGuestAttachment(Attachment $attachment): bool
    {
        return $attachment->tmpHash !== '' && $attachment->userID === null;
    }

    #[\Override]
    public function canDownload(File $file): bool
    {
        $attachment = Attachment::findByFileID($file->fileID);
        if ($attachment === null) {
            return false;
        }

        return $attachment->canDownload();
    }

    #[\Override]
    public function getMaximumCount(array $context): int
    {
        $attachmentHandler = $this->getAttachmentHandlerFromContext($context);
        if ($attachmentHandler === null) {
            return 0;
        }

        return $attachmentHandler->getMaxCount();
    }

    #[\Override]
    public function getUploadResponse(File $file): array
    {
        $attachment = Attachment::findByFileID($file->fileID);
        if ($attachment === null) {
            return [];
        }

        return [
            'attachmentID' => $attachment->attachmentID,
            'messageObjectID' => $attachment->objectID,
        ];
    }

    public function toHtmlElement(string $objectType, int $objectID, string $tmpHash, int $parentObjectID): string
    {
        $context = [
            'objectType' => $objectType,
            'objectID' => $objectID,
            'parentObjectID' => $parentObjectID,
            'tmpHash' => $tmpHash,
        ];

        // The token of guests is derived from their secret tmpHash, because their pending
        // attachments must remain accessible when the form is rendered again.
        if (WCF::getUser()->isGuest() && $tmpHash !== '') {
            $context[UploaderToken::CONTEXT_KEY] = \substr(\hash('sha256', \explode(',', $tmpHash)[0]), 0, 32);
        }

        return FileProcessor::getInstance()->getHtmlElement($this, $context);
    }

    #[\Override]
    public function getResizeConfiguration(): ResizeConfiguration
    {
        if (\ATTACHMENT_IMAGE_AUTOSCALE === 0) {
            return ResizeConfiguration::unbounded();
        }

        return new ResizeConfiguration(
            \ATTACHMENT_IMAGE_AUTOSCALE_MAX_WIDTH,
            \ATTACHMENT_IMAGE_AUTOSCALE_MAX_HEIGHT,
            ResizeFileType::fromString(\ATTACHMENT_IMAGE_AUTOSCALE_FILE_TYPE),
            80
        );
    }

    #[\Override]
    public function getThumbnailFormats(): array
    {
        return [
            new ThumbnailFormat(
                '',
                \ATTACHMENT_THUMBNAIL_HEIGHT,
                \ATTACHMENT_THUMBNAIL_WIDTH,
                \ATTACHMENT_RETAIN_DIMENSIONS !== 0,
            ),
            new ThumbnailFormat(
                'tiny',
                144,
                144,
                false,
            ),
        ];
    }

    #[\Override]
    public function adoptThumbnail(FileThumbnail $thumbnail): void
    {
        $attachment = Attachment::findByFileID($thumbnail->fileID);
        if ($attachment === null) {
            // The associated attachment (or file) has vanished while the
            // thumbnail was being created. There is nothing to do here, it will
            // cleaned up eventually.
            return;
        }

        AttachmentBuilder::forUpdate($attachment)
            ->setThumbnail($thumbnail)
            ->update();
    }

    #[\Override]
    public function delete(array $fileIDs, array $thumbnailIDs): void
    {
        $attachmentList = new AttachmentList();
        $attachmentList->getConditionBuilder()->add("fileID IN (?)", [$fileIDs]);
        $attachmentList->readObjects();

        if ($attachmentList->count() === 0) {
            return;
        }

        AttachmentBuilder::deleteAll($attachmentList->getObjectIDs());
    }

    #[\Override]
    public function trackDownload(File $file): void
    {
        $attachment = Attachment::findByFileID($file->fileID);
        if ($attachment === null) {
            return;
        }

        // Side effect: Renew the lifetime of a temporary attachment in case
        //              the user is still writing their message, preventing it
        //              from vanishing prematurely.
        if ($attachment->tmpHash !== '') {
            AttachmentBuilder::forUpdate($attachment)
                ->setUploadTime(\TIME_NOW)
                ->update();

            // Do not update the download counter for temporary attachments.
            return;
        }

        AttachmentBuilder::forUpdate($attachment)
            ->incrementDownloads(1)
            ->setLastDownloadTime(\TIME_NOW)
            ->update();
    }

    #[\Override]
    public function getFileCacheDuration(File $file): FileCacheDuration
    {
        $attachment = Attachment::findByFileID($file->fileID);
        if ($attachment?->tmpHash === '') {
            return FileCacheDuration::oneYear();
        }

        return FileCacheDuration::shortLived();
    }

    #[\Override]
    public function countExistingFiles(array $context): ?int
    {
        $attachmentHandler = $this->getAttachmentHandlerFromContext($context);
        return $attachmentHandler?->count();
    }

    #[\Override]
    public function getMaximumSize(array $context): ?int
    {
        $attachmentHandler = $this->getAttachmentHandlerFromContext($context);
        return $attachmentHandler?->getMaxSize();
    }

    /**
     * @param array<string, mixed> $context
     */
    private function getAttachmentHandlerFromContext(array $context): ?AttachmentHandler
    {
        $parameters = $this->mapContext($context);
        if ($parameters === null) {
            return null;
        }

        // The handler caches the attachment list and must not be shared between calls.
        return new AttachmentHandler(
            $parameters->objectType,
            $parameters->objectID,
            $parameters->tmpHash,
            $parameters->parentObjectID,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function getShowOrderFromContext(array $context): int
    {
        return $this->mapContext($context)->showOrder ?? 0;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function mapContext(array $context): ?AttachmentFileProcessorContext
    {
        // Rendering the upload field alone queries the context three times.
        $key = \serialize($context);
        if (!\array_key_exists($key, $this->mappedContexts)) {
            try {
                $parameters = Helper::mapQueryParameters($context, AttachmentFileProcessorContext::class);
                \assert($parameters instanceof AttachmentFileProcessorContext);
            } catch (MappingError) {
                $parameters = null;
            }

            $this->mappedContexts[$key] = $parameters;
        }

        return $this->mappedContexts[$key];
    }
}

/** @internal */
final class AttachmentFileProcessorContext
{
    public function __construct(
        /** @var non-empty-string */
        public readonly string $objectType,

        /** @var non-negative-int */
        public readonly int $objectID,

        /** @var non-negative-int */
        public readonly int $parentObjectID,

        public readonly string $tmpHash,

        /** @var non-negative-int */
        public readonly int $showOrder = 0,
    ) {}
}
