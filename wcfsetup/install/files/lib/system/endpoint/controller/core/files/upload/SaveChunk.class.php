<?php

namespace wcf\system\endpoint\controller\core\files\upload;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\file\CreateFileFromTemporary;
use wcf\data\file\FileBuilder;
use wcf\data\file\temporary\FileTemporary;
use wcf\data\file\temporary\FileTemporaryBuilder;
use wcf\http\Helper;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\exception\UserInputException;
use wcf\system\file\processor\exception\UploadRejected;
use wcf\system\file\processor\FileProcessor;
use wcf\system\file\processor\UploaderToken;
use wcf\system\io\File;

/**
 * Reads a chunk of a file upload.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.1
 */
#[PostRequest('/core/files/upload/{identifier}/chunk/{sequenceNo:\d+}')]
final class SaveChunk implements IController
{
    /**
     * Read data in chunks to avoid hitting the memory limit.
     * See https://stackoverflow.com/a/61997147
     */
    private const FREAD_BUFFER_SIZE = 10 * 1_024 * 1_024;

    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $fileTemporary = Helper::fetchObjectFromRequestParameter($variables['identifier'], FileTemporary::class);

        $checksum = $request->getHeaderLine('chunk-checksum-sha256');
        if ($checksum === '' || \str_contains($checksum, ',')) {
            // Reject a missing header of multiple values provided by the client.
            throw new UserInputException('chunk-checksum-sha256');
        }

        $sequenceNo = (int)$variables['sequenceNo'];

        // Check if this is a valid sequence no.
        if ($sequenceNo >= $fileTemporary->getChunkCount()) {
            throw new UserInputException('sequenceNo', 'outOfRange');
        }

        // Check if this chunk has already been written.
        if ($fileTemporary->hasChunk($sequenceNo)) {
            throw new UserInputException('sequenceNo', 'alreadyExists');
        }

        // Validate the chunk size.
        $chunkSize = $fileTemporary->getChunkSize();
        $stream = $request->getBody();
        $receivedSize = $stream->getSize();
        if ($receivedSize !== null && $receivedSize > $chunkSize) {
            throw new UserInputException('payload', 'tooLarge');
        }

        $tmpPath = $fileTemporary->getPath();
        if (!\is_dir($tmpPath)) {
            \mkdir($tmpPath, recursive: true);
        }

        $file = new File($tmpPath . $fileTemporary->getFilename(), 'cb+');
        $file->lock(\LOCK_EX);
        $file->seek($sequenceNo * $chunkSize);

        // Check if the checksum matches the received data.
        $ctx = \hash_init('sha256');
        $total = 0;
        while (!$stream->eof()) {
            // Write the chunk using a buffer to avoid blowing up the memory limit.
            // See https://stackoverflow.com/a/61997147
            $chunk = $stream->read(self::FREAD_BUFFER_SIZE);
            $total += \strlen($chunk);

            if ($total > $chunkSize) {
                throw new UserInputException('file', 'exceedsFileSize');
            }

            \hash_update($ctx, $chunk);
            $file->write($chunk);
        }
        $file->sync();
        $file->close();

        $result = \hash_final($ctx);

        if ($result !== $checksum) {
            throw new UserInputException('payload', 'checksum');
        }

        // Mark the chunk as written.
        $fileTemporary = FileTemporaryBuilder::forUpdate($fileTemporary)
            ->markChunkAsWritten($sequenceNo)
            ->update();

        // Check if we have all chunks.
        if ($fileTemporary->chunks === \str_repeat('1', $fileTemporary->getChunkCount())) {
            // Check if the final result matches the expected checksum.
            $checksum = \hash_file('sha256', $tmpPath . $fileTemporary->getFilename());
            if ($checksum !== $fileTemporary->fileHash) {
                throw new UserInputException('file', 'checksum');
            }

            $file = new CreateFileFromTemporary($fileTemporary)();

            $context = $fileTemporary->getContext();
            FileTemporaryBuilder::delete($fileTemporary);
            unset($fileTemporary);

            if ($file === null) {
                throw new UploadRejected('noImage');
            }

            $processor = $file->getProcessor();

            $uploaderToken = null;
            if ($processor !== null && $processor->usesUploaderToken()) {
                $uploaderToken = UploaderToken::fromContext($context);
            }

            // Uploads that were prepared before the update to 6.3 carry no token.
            if ($uploaderToken !== null) {
                UploaderToken::store($file, $uploaderToken);
            }

            if ($processor !== null) {
                try {
                    $processor->validateUpload($file);
                } catch (UserInputException $exception) {
                    FileBuilder::delete($file);

                    throw $this->toUploadRejected($exception);
                }

                if (FileProcessor::getInstance()->canAdopt($processor, $file, $context)) {
                    try {
                        $processor->adopt($file, $context);
                    } catch (UserInputException $exception) {
                        // A processor can reject the file while adopting it, which
                        // is reported like a rejection by `validateUpload()`.
                        if ($exception->getField() === 'validation') {
                            throw $this->toUploadRejected($exception);
                        }

                        throw $exception;
                    }
                }
            }

            $generateThumbnails = false;
            if ($processor !== null && $file->isImage()) {
                $thumbnailFormats = $processor->getThumbnailFormats();
                if ($thumbnailFormats !== []) {
                    $generateThumbnails = true;
                } else if (\IMAGE_CONVERT_FORMAT !== 'keep' || \IMAGE_STRIP_EXIF !== 0) {
                    // The action to generate thumbnails implicitly handles the
                    // format conversion and EXIF removal.
                    $generateThumbnails = true;
                }
            }

            $data = [];
            if ($processor !== null) {
                $data = $processor->getUploadResponse($file);
            }

            return new JsonResponse([
                'completed' => true,
                'generateThumbnails' => $generateThumbnails,
                'fileID' => $file->fileID,
                'objectTypeID' => $file->objectTypeID,
                'mimeType' => $file->mimeType,
                'link' => $uploaderToken === null ? $file->getLink() : $file->getLinkWithUploaderToken($uploaderToken),
                'data' => $data,
            ]);
        }

        return new JsonResponse([
            'completed' => false,
        ]);
    }

    /**
     * The message of a regular `UserInputException` is meant for developers,
     * the client must not show it to the user.
     */
    private function toUploadRejected(UserInputException $exception): UploadRejected
    {
        if ($exception instanceof UploadRejected) {
            return $exception;
        }

        return new UploadRejected($exception->getType());
    }
}
