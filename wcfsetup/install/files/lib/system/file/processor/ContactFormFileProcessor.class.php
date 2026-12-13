<?php

namespace wcf\system\file\processor;

use wcf\data\file\File;
use wcf\system\WCF;
use wcf\util\ArrayUtil;
use wcf\util\FileUtil;

/**
 * @author      Marcel Werk
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 */
final class ContactFormFileProcessor extends AbstractFileProcessor
{
    #[\Override]
    public function acceptUpload(string $filename, int $fileSize, array $context): FileProcessorPreflightResult
    {
        if (\CONTACT_FORM_ENABLE_ATTACHMENTS === 0) {
            return FileProcessorPreflightResult::InsufficientPermissions;
        }

        if ($fileSize > $this->getMaximumSize($context)) {
            return FileProcessorPreflightResult::FileSizeTooLarge;
        }

        if (!FileUtil::endsWithAllowedExtension($filename, $this->getAllowedFileExtensions($context))) {
            return FileProcessorPreflightResult::FileExtensionNotPermitted;
        }

        return FileProcessorPreflightResult::Passed;
    }

    #[\Override]
    public function canAdopt(File $file, array $context): bool
    {
        // Contact files are never bound to an object, a released file belongs to a submitted message.
        return UploaderToken::isPending($file);
    }

    #[\Override]
    public function adopt(File $file, array $context): void
    {
        // The files are attached to the message when the form is submitted.
    }

    #[\Override]
    public function usesUploaderToken(): bool
    {
        return true;
    }

    #[\Override]
    public function getMaximumCount(array $context): ?int
    {
        return WCF::getSession()->getPermission('user.contactForm.attachment.maxCount');
    }

    #[\Override]
    public function getAllowedFileExtensions(array $context): array
    {
        // An untrimmed list yields extensions with a trailing `\r` that can
        // never match, plus an empty element for the trailing newline that
        // would make the extension check match anything.
        $extensions = ArrayUtil::trim(
            \explode("\n", WCF::getSession()->getPermission('user.contactForm.attachment.allowedExtensions'))
        );
        \assert(\is_array($extensions));

        return \array_values($extensions);
    }

    #[\Override]
    public function getMaximumSize(array $context): ?int
    {
        return WCF::getSession()->getPermission('user.contactForm.attachment.maxSize');
    }

    #[\Override]
    public function canDelete(File $file): bool
    {
        // Only the uploader can delete a file, identified by their token.
        return false;
    }

    #[\Override]
    public function canDownload(File $file): bool
    {
        return WCF::getSession()->hasPermission('admin.contact.canManageContactForm');
    }

    #[\Override]
    public function countExistingFiles(array $context): int
    {
        $uploaderToken = UploaderToken::fromContext($context);
        if ($uploaderToken === null) {
            return 0;
        }

        return UploaderToken::countFiles($uploaderToken);
    }

    #[\Override]
    public function delete(array $fileIDs, array $thumbnailIDs): void
    {
        // The records of the uploader tokens are deleted along with the files.
    }

    #[\Override]
    public function getObjectTypeName(): string
    {
        return 'com.woltlab.wcf.contact.form';
    }
}
