<?php

namespace wcf\system\file\processor;

use wcf\data\file\File;
use wcf\data\file\FileBuilder;
use wcf\data\file\thumbnail\FileThumbnailBuilder;
use wcf\data\file\thumbnail\FileThumbnailList;
use wcf\data\object\type\ObjectType;
use wcf\data\object\type\ObjectTypeCache;
use wcf\event\file\GenerateThumbnail;
use wcf\event\file\GenerateWebpVariant;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\event\EventHandler;
use wcf\system\exception\SystemException;
use wcf\command\file\ReplaceFileSource;
use wcf\command\file\ReplaceWithWebpVariant;
use wcf\command\file\thumbnail\CreateThumbnailFromTemporaryFile;
use wcf\system\file\processor\exception\DamagedImage;
use wcf\system\image\adapter\exception\ImageNotProcessable;
use wcf\system\image\adapter\exception\ImageNotReadable;
use wcf\system\image\ImageHandler;
use wcf\system\SingletonFactory;
use wcf\system\WCF;
use wcf\util\ExifUtil;
use wcf\util\FileUtil;
use wcf\util\StringUtil;

use function wcf\functions\exception\logThrowable;

/**
 * @author Alexander Ebert
 * @copyright 2001-2024 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.1
 * @phpstan-type Context array<string, mixed>
 */
final class FileProcessor extends SingletonFactory
{
    public const MAXIMUM_NUMBER_OF_CHUNKS = 255;
    public const MAXIMUM_CHUNK_SIZE = 99_000_000;

    /**
     * @var array<string, ObjectType>
     */
    private array $objectTypes;

    #[\Override]
    public function init(): void
    {
        $this->objectTypes = ObjectTypeCache::getInstance()->getObjectTypes('com.woltlab.wcf.file');
    }

    public function getProcessorByName(string $objectType): ?IFileProcessor
    {
        return $this->getObjectType($objectType)?->getProcessor();
    }

    public function getProcessorById(?int $objectTypeID): ?IFileProcessor
    {
        if ($objectTypeID === null) {
            return null;
        }

        foreach ($this->objectTypes as $objectType) {
            if ($objectType->objectTypeID === $objectTypeID) {
                return $objectType->getProcessor();
            }
        }

        return null;
    }

    public function getObjectType(string $objectType): ?ObjectType
    {
        return $this->objectTypes[$objectType] ?? null;
    }

    /**
     * @param Context $context
     */
    public function getHtmlElement(IFileProcessor $fileProcessor, array $context): string
    {
        if ($fileProcessor->usesUploaderToken() && UploaderToken::fromContext($context) === null) {
            $context[UploaderToken::CONTEXT_KEY] = UploaderToken::generate();
        }

        $allowedFileExtensions = $fileProcessor->getAllowedFileExtensions($context);
        if (\in_array('*', $allowedFileExtensions, true)) {
            $allowedFileExtensions = '';
        } else {
            // The `accept` attribute of `input[type="file"]` is a bit weird and
            // only validates against the string to the right of the last
            // period. This means an extension `.tar.gz` can never match.
            $allowedFileExtensions = \array_unique(
                \array_map(
                    static fn(string $fileExtension) => \preg_replace('~.*?([^.]+)$~', '\\1', $fileExtension),
                    $allowedFileExtensions,
                ),
            );

            $allowedFileExtensions = \implode(
                ',',
                \array_map(
                    static fn(string $fileExtension) => ".{$fileExtension}",
                    $allowedFileExtensions
                )
            );
        }

        $maximumCount = $fileProcessor->getMaximumCount($context);
        if ($maximumCount === null) {
            $maximumCount = -1;
        }

        $maximumSize = $fileProcessor->getMaximumSize($context);
        if ($maximumSize === null) {
            $maximumSize = -1;
        }

        $cropperConfiguration = $fileProcessor->getImageCropperConfiguration();

        return \sprintf(
            <<<'HTML'
                <woltlab-core-file-upload
                    data-object-type="%s"
                    data-context="%s"
                    data-file-extensions="%s"
                    data-resize-configuration="%s"
                    %s
                    data-maximum-count="%d"
                    data-maximum-size="%d"
                ></woltlab-core-file-upload>
                HTML,
            StringUtil::encodeHTML($fileProcessor->getObjectTypeName()),
            StringUtil::encodeHTML(\json_encode($context, \JSON_THROW_ON_ERROR)),
            StringUtil::encodeHTML($allowedFileExtensions),
            StringUtil::encodeHTML(\json_encode($fileProcessor->getResizeConfiguration(), \JSON_THROW_ON_ERROR)),
            $cropperConfiguration === null ? ''
                : 'data-cropper-configuration="' . StringUtil::encodeHTML(\json_encode($cropperConfiguration, \JSON_THROW_ON_ERROR)) . '"',
            $maximumCount,
            $maximumSize,
        );
    }

    /**
     * @param Context $context
     */
    public function canAdopt(IFileProcessor $fileProcessor, File $file, array $context): bool
    {
        $objectType = $this->getObjectType($fileProcessor->getObjectTypeName());
        if ($objectType->objectTypeID !== $file->objectTypeID) {
            return false;
        }

        if ($fileProcessor->usesUploaderToken()) {
            $isUploader = $this->isUploader($fileProcessor, $file, UploaderToken::fromContext($context));
            if (!$isUploader && UploaderToken::isPending($file)) {
                return false;
            }
        }

        return $fileProcessor->canAdopt($file, $context);
    }

    /**
     * Validates that the current user can delete the file, the uploader of a
     * pending file is identified by the token.
     */
    public function canDelete(File $file, ?string $uploaderToken): bool
    {
        $processor = $file->getProcessor();
        if ($processor === null) {
            return true;
        }

        if ($this->isUploader($processor, $file, $uploaderToken)) {
            return true;
        }

        return $processor->canDelete($file);
    }

    /**
     * Validates that the current user may download the file, the uploader of a
     * pending file is identified by the token.
     */
    public function canDownload(File $file, ?string $uploaderToken): bool
    {
        $processor = $file->getProcessor();
        if ($processor === null) {
            return false;
        }

        if ($this->isUploader($processor, $file, $uploaderToken)) {
            return true;
        }

        return $processor->canDownload($file);
    }

    private function isUploader(IFileProcessor $fileProcessor, File $file, ?string $uploaderToken): bool
    {
        return $fileProcessor->usesUploaderToken()
            && UploaderToken::isValid($uploaderToken)
            && UploaderToken::matches($file, $uploaderToken);
    }

    #[\NoDiscard("as the file itself could change")]
    public function generateWebpVariant(File $file): File
    {
        $newFile = $this->createWebpVariant($file);

        // The processor may have stored the pathname of the WebP variant in
        // a denormalized form, notify it whenever the variant changes.
        if ($newFile->fileHashWebp !== $file->fileHashWebp) {
            $newFile->getProcessor()?->sourceFilenameChanged($newFile);
        }

        return $newFile;
    }

    private function createWebpVariant(File $file): File
    {
        $canGenerateThumbnail = match ($file->mimeType) {
            'image/jpeg', 'image/png' => true,
            default => false,
        };

        if (!$canGenerateThumbnail) {
            if ($file->fileHashWebp !== null) {
                $pathname = $file->getPathnameWebp();
                \assert($pathname !== null);

                @\unlink($pathname);

                return FileBuilder::forUpdate($file)
                    ->setFileHashWebp(null)
                    ->update();
            }

            return $file;
        }

        if ($file->fileHashWebp !== null) {
            $pathname = $file->getPathnameWebp();
            if (\file_exists($pathname) && \hash_file('sha256', $pathname) === $file->fileHashWebp) {
                return $file;
            }
        }

        $event = new GenerateWebpVariant($file);
        EventHandler::getInstance()->fire($event);
        if ($event->sourceIsMarkedAsDamaged()) {
            throw new DamagedImage($file->fileID);
        }

        $filename = $event->getPathname();
        if ($filename === null) {
            $imageAdapter = ImageHandler::getInstance()->getAdapter();
            if (!$imageAdapter->checkMemoryLimit($file->width, $file->height, $file->mimeType)) {
                return $file;
            }

            try {
                $imageAdapter->loadSingleFrameFromFile($file->getPathname());
            } catch (SystemException | ImageNotReadable) {
                throw new DamagedImage($file->fileID);
            } catch (ImageNotProcessable $e) {
                logThrowable($e);

                return $file;
            }

            $filename = FileUtil::getTemporaryFilename(extension: 'webp');

            try {
                $imageAdapter->saveImageAs($imageAdapter->getImage(), $filename, 'webp', 80);
            } catch (\Throwable $e) {
                // The image violates the policy for the maximum width, height
                // or area. This is not actionable in any case.
                if (\str_starts_with($e->getMessage(), 'width or height exceeds limit')) {
                    return $file;
                }

                // Ignore any errors trying to save the file unless in debug mode.
                if (\ENABLE_DEBUG_MODE !== 0) {
                    throw $e;
                }

                return $file;
            }
        }

        $file = FileBuilder::forUpdate($file)
            ->setFileHashWebp(\hash_file('sha256', $filename))
            ->update();

        $pathname = $file->getPathnameWebp();
        \assert($pathname !== null);

        \rename($filename, $pathname);

        return $file;
    }

    public function generateThumbnails(File $file): void
    {
        if (!$file->isImage()) {
            return;
        }

        $processor = $file->getProcessor();
        if ($processor === null) {
            return;
        }

        $formats = $processor->getThumbnailFormats();
        if ($formats === []) {
            return;
        }

        $thumbnailList = new FileThumbnailList();
        $thumbnailList->getConditionBuilder()->add("fileID = ?", [$file->fileID]);
        $thumbnailList->readObjects();

        $existingThumbnails = [];
        foreach ($thumbnailList as $thumbnail) {
            $existingThumbnails[$thumbnail->identifier] = $thumbnail;
        }

        $imageAdapter = null;
        foreach ($formats as $format) {
            $existingThumbnail = $existingThumbnails[$format->identifier] ?? null;

            // Check if we the source image is larger than the dimensions of the
            // requested thumbnails.
            if ($format->width > $file->width && $format->height > $file->height) {
                // There currently is a thumbnail for this format but the
                // conditions for its existence are no longer met.
                if ($existingThumbnail !== null) {
                    FileThumbnailBuilder::deleteAll([$existingThumbnail->thumbnailID]);
                }

                continue;
            }

            if ($existingThumbnail !== null) {
                if ($existingThumbnail->needsRebuild($format)) {
                    // There currently is a thumbnail but it is no longer valid.
                    FileThumbnailBuilder::deleteAll([$existingThumbnail->thumbnailID]);
                } else {
                    // This thumbnail is still fine.
                    continue;
                }
            }

            $event = new GenerateThumbnail($file, $format);
            EventHandler::getInstance()->fire($event);
            if ($event->sourceIsMarkedAsDamaged()) {
                throw new DamagedImage($file->fileID);
            }

            $filename = $event->getPathname();
            if ($filename === null) {
                if ($imageAdapter === null) {
                    $imageAdapter = ImageHandler::getInstance()->getAdapter();
                    if (!$imageAdapter->checkMemoryLimit($file->width, $file->height, $file->mimeType)) {
                        return;
                    }

                    try {
                        $imageAdapter->loadSingleFrameFromFile($file->getPathname());
                    } catch (SystemException | ImageNotReadable $e) {
                        throw new DamagedImage($file->fileID, $e);
                    } catch (ImageNotProcessable $e) {
                        logThrowable($e);

                        return;
                    }
                }

                try {
                    $image = $imageAdapter->createThumbnail($format->width, $format->height, $format->retainDimensions);
                } catch (\Throwable $e) {
                    logThrowable($e);

                    continue;
                }

                $filename = FileUtil::getTemporaryFilename(extension: 'webp');
                $imageAdapter->saveImageAs($image, $filename, 'webp', 80);
            }

            $fileThumbnail = new CreateThumbnailFromTemporaryFile($file, $format, $filename)();
            $processor->adoptThumbnail($fileThumbnail);
        }
    }

    /**
     * @param File[] $files
     */
    public function delete(array $files): void
    {
        $fileIDs = \array_column($files, 'fileID');

        $conditions = new PreparedStatementConditionBuilder();
        $conditions->add('fileID IN (?)', [$fileIDs]);

        $sql = "SELECT  thumbnailID
                FROM    wcf1_file_thumbnail
                {$conditions}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditions->getParameters());
        $thumbnailIDs = $statement->fetchAll(\PDO::FETCH_COLUMN);

        foreach ($this->objectTypes as $objectType) {
            $objectType->getProcessor()->delete($fileIDs, $thumbnailIDs);
        }
    }

    /**
     * @param Context $context
     */
    public function hasReachedUploadLimit(IFileProcessor $fileProcessor, array $context): bool
    {
        if ($fileProcessor->isSingleFile()) {
            return false;
        }

        $existingFiles = $fileProcessor->countExistingFiles($context);
        if ($existingFiles === null) {
            return false;
        }

        $maximumCount = $fileProcessor->getMaximumCount($context);
        if ($maximumCount === null) {
            return false;
        }

        // The client announces a replacement so that the file being replaced,
        // which is still present at this point, does not occupy the last slot.
        // This claim cannot be verified, therefore it grants a single extra
        // slot instead of lifting the limit. The limit is re-evaluated against
        // the persisted count on every upload, capping the abuse of this flag
        // at one file in total.
        if ((bool)($context['__replace'] ?? false)) {
            $maximumCount++;
        }

        $sql = "SELECT  COUNT(*)
                FROM    wcf1_file_temporary
                WHERE   objectTypeID = ?
                    AND context = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            $this->getObjectType($fileProcessor->getObjectTypeName())->objectTypeID,
            \json_encode($context, \JSON_THROW_ON_ERROR),
        ]);
        $numberOfTemporaryFiles = $statement->fetchSingleColumn();
        if ($existingFiles + $numberOfTemporaryFiles >= $maximumCount) {
            return true;
        }

        return false;
    }

    public function getOptimalChunkSize(): int
    {
        $postMaxSize = \ini_parse_quantity(\ini_get('post_max_size'));
        if ($postMaxSize === 0) {
            // Disabling it is fishy, assume a more reasonable limit of 99 MB.
            return self::MAXIMUM_CHUNK_SIZE;
        }

        // 99 MB is a reasonable upper limit that also plays nice with services
        // like Cloudflare that usually come with a 100 MB request limit.
        return \min(self::MAXIMUM_CHUNK_SIZE, $postMaxSize);
    }

    public function getMaximumFileSize(): int
    {
        $maximumFileSize = $this->getOptimalChunkSize() * self::MAXIMUM_NUMBER_OF_CHUNKS;
        if (\defined('ENTERPRISE_MODE_MAXIMUM_FILE_SIZE')) {
            $maximumFileSize = \min($maximumFileSize, \constant('ENTERPRISE_MODE_MAXIMUM_FILE_SIZE'));
        }

        return $maximumFileSize;
    }

    public function copy(File $oldFile, string $objectType): File
    {
        $objectTypeObj = $this->getObjectType($objectType);
        if ($objectTypeObj === null) {
            throw new \InvalidArgumentException("The object type '{$objectType}' is invalid.");
        }

        $newFile = FileBuilder::forCreate()
            ->setFilename($oldFile->filename)
            ->setFileSize($oldFile->fileSize)
            ->setFileHash($oldFile->fileHash)
            ->setFileExtension($oldFile->fileExtension)
            ->setObjectType($objectTypeObj)
            ->setMimeType($oldFile->mimeType)
            ->setDimensions($oldFile->width, $oldFile->height)
            ->setFileHashWebp($oldFile->fileHashWebp)
            ->create();

        \copy($oldFile->getPathname(), $newFile->getPathname());

        if ($oldFile->fileHashWebp !== null) {
            \copy($oldFile->getPathnameWebp(), $newFile->getPathnameWebp());
        }

        $this->copyThumbnails($oldFile->fileID, $newFile->fileID);

        return $newFile;
    }

    #[\NoDiscard("as the file itself could change")]
    public function convertImageFormat(File $file): File
    {
        switch (\IMAGE_CONVERT_FORMAT) {
            case 'keep':
                return $file;

            case 'webp':
                $newFile = new ReplaceWithWebpVariant($file)();

                // The files identity differs if the file has been replaced.
                if ($file !== $newFile) {
                    $processor = $newFile->getProcessor();
                    $processor?->sourceFilenameChanged($newFile);
                }

                return $newFile;

            default:
                throw new \LogicException("Unreachable");
        }
    }

    #[\NoDiscard("as the file itself could change")]
    public function stripExif(File $file): File
    {
        if (\IMAGE_STRIP_EXIF === 0) {
            return $file;
        }

        $fileWithoutExif = ExifUtil::getFileWithoutExifData($file->getPathname());
        if ($fileWithoutExif === null) {
            return $file;
        }

        $newFile = new ReplaceFileSource(
            $file,
            $fileWithoutExif,
            $file->filename,
            regenerateThumbnails: false,
            visuallyIdentical: true,
        )();

        // Stripping the EXIF data changes the checksum and thus the pathname
        // of the file, any denormalized copy of the pathname must be updated.
        if ($newFile->fileHash !== $file->fileHash) {
            $newFile->getProcessor()?->sourceFilenameChanged($newFile);
        }

        return $newFile;
    }

    private function copyThumbnails(int $oldFileID, int $newFileID): void
    {
        $thumbnailList = new FileThumbnailList();
        $thumbnailList->getConditionBuilder()->add("fileID = ?", [$oldFileID]);
        $thumbnailList->readObjects();

        foreach ($thumbnailList as $oldThumbnail) {
            $newThumbnail = FileThumbnailBuilder::forCreate()
                ->setFileID($newFileID)
                ->setIdentifier($oldThumbnail->identifier)
                ->setFileHash($oldThumbnail->fileHash)
                ->setFileExtension($oldThumbnail->fileExtension)
                ->setDimensions($oldThumbnail->width, $oldThumbnail->height)
                ->setFormatChecksum($oldThumbnail->formatChecksum)
                ->create();

            \copy(
                $oldThumbnail->getPath() . $oldThumbnail->getSourceFilename(),
                $newThumbnail->getPath() . $newThumbnail->getSourceFilename(),
            );
        }
    }
}
