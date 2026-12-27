<?php

namespace wcf\system\form\builder\field;

use wcf\data\file\File;
use wcf\data\file\FileList;
use wcf\data\file\thumbnail\FileThumbnailList;
use wcf\data\IStorableObject;
use wcf\system\file\processor\FileProcessor;
use wcf\system\file\processor\IFileProcessor;
use wcf\system\file\processor\UploaderToken;
use wcf\system\form\builder\data\processor\CustomFormDataProcessor;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\IFormDocument;
use wcf\system\form\builder\TObjectTypeFormNode;
use wcf\system\style\IFontAwesomeIcon;
use wcf\util\ArrayUtil;
use wcf\util\ImageUtil;

/**
 * Form field for file processors.
 *
 * @author      Olaf Braun
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
final class FileProcessorFormField extends AbstractFormField
{
    use TObjectTypeFormNode;

    /**
     * @inheritDoc
     */
    protected $templateName = 'shared_fileProcessorFormField';

    /**
     * @inheritDoc
     */
    protected $javaScriptDataHandlerModule = 'WoltLabSuite/Core/Form/Builder/Field/FileProcessor';

    /**
     * @var array<string, mixed>
     */
    private array $context = [];

    /**
     * @var File[]
     */
    private array $files = [];
    private bool $singleFileUpload = false;
    private bool $bigPreview = false;
    private bool $simpleReplace = false;
    private bool $hideDeleteButton = false;
    private bool $sortable = false;
    private ?string $thumbnailSize = null;

    /**
     * secret token of the uploader if the processor opts into `IFileProcessor::usesUploaderToken()`
     */
    private ?string $uploaderToken = null;

    /**
     * @var list<array{
     *  actionName: string,
     *  title: string,
     *  icon: ?IFontAwesomeIcon,
     *  application: string,
     *  template: string,
     * }>
     */
    private array $actionButtons = [];

    #[\Override]
    public function readValue()
    {
        // The token must survive the submit, the files were uploaded with it.
        $uploaderTokenId = $this->getPrefixedId() . '_uploaderToken';
        if ($this->getDocument()->hasRequestData($uploaderTokenId)) {
            $uploaderToken = $this->getDocument()->getRequestData($uploaderTokenId);
            if (UploaderToken::isValid($uploaderToken)) {
                $this->uploaderToken = $uploaderToken;
            }
        }

        if ($this->getDocument()->hasRequestData($this->getPrefixedId())) {
            $value = $this->getDocument()->getRequestData($this->getPrefixedId());

            if ($this->isSingleFileUpload()) {
                $this->value(\intval($value));
            } else {
                $this->value(ArrayUtil::toIntegerArray($value));
            }

            // Files that cannot be adopted may belong to someone else, they must neither be
            // rendered again nor be saved.
            $fileProcessor = $this->getFileProcessor();
            $context = $this->getProcessorContext();
            foreach ($this->files as $fileID => $file) {
                if (!FileProcessor::getInstance()->canAdopt($fileProcessor, $file, $context)) {
                    unset($this->files[$fileID]);
                }
            }
            parent::value($this->isSingleFileUpload() ? \array_key_first($this->files) : \array_keys($this->files));
        }

        return $this;
    }

    #[\Override]
    public function hasSaveValue()
    {
        return $this->isSingleFileUpload();
    }

    #[\Override]
    public function getHtmlVariables()
    {
        $context = $this->getProcessorContext();

        return [
            'fileProcessorHtmlElement' => FileProcessor::getInstance()->getHtmlElement(
                $this->getFileProcessor(),
                $context
            ),
            'maxUploads' => $this->getFileProcessor()->getMaximumCount($context),
            'actionButtons' => $this->actionButtons,
            'simpleReplace' => $this->simpleReplace,
            'uploaderToken' => $this->getUploaderToken(),
        ];
    }

    #[\Override]
    public function populate()
    {
        parent::populate();

        if ($this->getFileProcessor()->usesUploaderToken()) {
            // The form data is only collected to save the form, which binds the files.
            $this->getDocument()->getDataHandler()->addProcessor(
                new CustomFormDataProcessor(
                    'fileProcessorUploaderToken',
                    function (IFormDocument $document, array $parameters) {
                        // Every file handed to the form data must be released, or it is pruned once bound. A single
                        // file is only saved when the dependencies are met, multiple files are handed over regardless.
                        if (!$this->isSingleFileUpload() || $this->checkDependencies()) {
                            UploaderToken::release(\array_keys($this->files));
                        }

                        return $parameters;
                    }
                )
            );
        }

        if ($this->isSingleFileUpload()) {
            return $this;
        }

        $this->getDocument()->getDataHandler()->addProcessor(
            new CustomFormDataProcessor(
                'fileProcessor',
                function (IFormDocument $document, array $parameters) {
                    $parameters[$this->getObjectProperty()] = $this->getValue();

                    return $parameters;
                }
            )
        );

        return $this;
    }

    #[\Override]
    public function updatedObject(array $data, IStorableObject $object, bool $loadValues = true)
    {
        $this->context['objectID'] = $object->{$object::getDatabaseTableIndexName()};

        return parent::updatedObject($data, $object, $loadValues);
    }

    public function getFileProcessor(): IFileProcessor
    {
        return $this->getObjectType()->getProcessor();
    }

    public function isSingleFileUpload(): bool
    {
        return $this->singleFileUpload;
    }

    /**
     * Sets whether only a single file can be uploaded.
     * If set to true, the value of the field will be an integer.
     * Otherwise, the value will be an array of integers.
     */
    public function singleFileUpload(bool $singleFileUpload = true): self
    {
        if (!$singleFileUpload && $this->bigPreview) {
            throw new \InvalidArgumentException(
                "Single file upload can't be disabled if the big preview is enabled for the field '{$this->getId()}'."
            );
        }

        if (!$singleFileUpload && $this->simpleReplace) {
            throw new \InvalidArgumentException(
                "Single file upload can't be disabled if the simple replace is enabled for the field '{$this->getId()}'."
            );
        }

        if ($singleFileUpload && $this->sortable) {
            throw new \InvalidArgumentException(
                "Single file upload can't be enabled if the files are sortable for the field '{$this->getId()}'."
            );
        }

        $this->singleFileUpload = $singleFileUpload;

        return $this;
    }

    /**
     * @return string
     */
    #[\Override]
    public function getObjectTypeDefinition()
    {
        return 'com.woltlab.wcf.file';
    }

    /**
     * @return File[]
     */
    public function getFiles(): array
    {
        return $this->files;
    }

    #[\Override]
    public function value(mixed $value)
    {
        $fileIDs = [];
        if ($this->isSingleFileUpload()) {
            $file = new File($value);
            if ($file->fileID === $value) {
                $this->files = [$file->fileID => $file];
                $fileIDs[] = $value;
            } else {
                $this->files = [];
                $value = null;
            }
        } else {
            if (!\is_array($value)) {
                $value = [$value];
            }

            $fileList = new FileList();
            $fileList->setObjectIDs($value);
            $fileList->readObjects();
            $files = $fileList->getObjects();

            // The order of the file IDs is significant, but the list returns the files in an
            // undefined order. This also removes obsolete file IDs from `$value`.
            $this->files = [];
            foreach ($value as $fileID) {
                $fileID = (int)$fileID;
                if (isset($files[$fileID])) {
                    $this->files[$fileID] = $files[$fileID];
                }
            }

            $fileIDs = $value = \array_keys($this->files);
        }

        if ($fileIDs !== []) {
            $thumbnailList = new FileThumbnailList();
            $thumbnailList->getConditionBuilder()->add("fileID IN (?)", [$fileIDs]);
            $thumbnailList->readObjects();
            foreach ($thumbnailList as $thumbnail) {
                $this->files[$thumbnail->fileID]->addThumbnail($thumbnail);
            }
        }

        return parent::value($value);
    }

    #[\Override]
    public function validate()
    {
        if ($this->isRequired() && $this->files === []) {
            $this->addValidationError(new FormFieldValidationError('empty'));
        }

        $fileProcessor = $this->getFileProcessor();
        $context = $this->getProcessorContext();

        $maximumCount = $fileProcessor->getMaximumCount($context);
        if ($maximumCount !== null && \count($this->files) > $maximumCount) {
            $this->addValidationError(
                new FormFieldValidationError(
                    'maximumFiles',
                    'wcf.upload.error.maximumCountReached',
                    [
                        'maximumCount' => $maximumCount,
                        'count' => \count($this->files),
                    ]
                )
            );
        }

        parent::validate();
    }

    /**
     * Adds an action button to the file processor.
     * If the button is clicked, the event `fileProcessorCustomAction` will be triggered.
     */
    public function addActionButton(
        string $actionName,
        string $title,
        string $template,
        string $application = 'wcf',
        ?IFontAwesomeIcon $icon = null
    ): self {
        $this->actionButtons[] = [
            'actionName' => $actionName,
            'title' => $title,
            'icon' => $icon,
            'application' => $application,
            'template' => $template,
        ];

        return $this;
    }

    /**
     * Returns the token of the uploader or `null` if the processor does not use it.
     */
    private function getUploaderToken(): ?string
    {
        if (!$this->getFileProcessor()->usesUploaderToken()) {
            return null;
        }

        $this->uploaderToken ??= UploaderToken::generate();

        return $this->uploaderToken;
    }

    /**
     * Returns the context that is passed to the file processor, including the
     * token of the uploader.
     *
     * @return array<string, mixed>
     */
    private function getProcessorContext(): array
    {
        $uploaderToken = $this->getUploaderToken();
        if ($uploaderToken === null) {
            return $this->context;
        }

        return [
            ...$this->context,
            UploaderToken::CONTEXT_KEY => $uploaderToken,
        ];
    }

    /**
     * Returns the context for the file processor.
     *
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * Sets the context for the file processor.
     *
     * @param array<string, mixed> $context
     */
    public function context(array $context): self
    {
        $this->context = $context;

        return $this;
    }

    /**
     * Returns whether the big preview is shown for images.
     */
    public function isBigPreview(): bool
    {
        return $this->bigPreview;
    }

    /**
     * Sets whether the big preview is shown for images.
     */
    public function bigPreview(bool $bigPreview = true): self
    {
        // The big preview displays the file itself through an `<img>`, which
        // also works for SVG images that have no thumbnails.
        if (
            $bigPreview
            && \array_diff(
                $this->getFileProcessor()->getAllowedFileExtensions($this->context),
                [...ImageUtil::IMAGE_EXTENSIONS, 'svg']
            ) !== []
        ) {
            throw new \InvalidArgumentException(
                "The big preview is only supported for images for the field '{$this->getId()}'."
            );
        }

        if ($bigPreview && !$this->singleFileUpload) {
            throw new \InvalidArgumentException(
                "The big preview is only supported for single file uploads for the field '{$this->getId()}'."
            );
        }

        $this->bigPreview = $bigPreview;

        return $this;
    }

    /**
     * Returns whether the simple replace is enabled.
     */
    public function isSimpleReplace(): bool
    {
        return $this->simpleReplace;
    }

    /**
     * Sets whether the simple replace is enabled.
     * Simple replace can only be enabled if single file upload is true.
     * If enabled, there is no replace button and the existing file is replaced when a new file is uploaded.
     */
    public function simpleReplace(bool $simpleReplace = true): self
    {
        if ($simpleReplace && !$this->singleFileUpload) {
            throw new \InvalidArgumentException(
                "Simple replace can only be enabled for single file uploads for the field '{$this->getId()}'."
            );
        }

        $this->simpleReplace = $simpleReplace;

        return $this;
    }

    /**
     * Sets whether the delete button should be hidden.
     */
    public function hideDeleteButton(bool $hideDeleteButton = true): self
    {
        $this->hideDeleteButton = $hideDeleteButton;

        return $this;
    }

    /**
     * Returns whether the delete button is hidden.
     */
    public function isHideDeleteButton(): bool
    {
        return $this->hideDeleteButton;
    }

    /**
     * Sets whether the files can be sorted by drag and drop.
     * The order of the file IDs in the value of the field matches the order of the files.
     *
     * @since 6.3
     */
    public function sortable(bool $sortable = true): self
    {
        if ($sortable && $this->singleFileUpload) {
            throw new \InvalidArgumentException(
                "Sorting is not supported for single file uploads for the field '{$this->getId()}'."
            );
        }

        $this->sortable = $sortable;

        return $this;
    }

    /**
     * Returns whether the files can be sorted by drag and drop.
     *
     * @since 6.3
     */
    public function isSortable(): bool
    {
        return $this->sortable;
    }

    /**
     * Sets the thumbnail size for the preview.
     *
     * If no size is set:
     * - And the big preview is enabled, the full size is used
     * - Otherwise, the thumbnail size `tiny` is used
     */
    public function thumbnailSize(?string $thumbnailSize): self
    {
        $this->thumbnailSize = $thumbnailSize;

        return $this;
    }

    /**
     * Returns the thumbnail size for the preview.
     */
    public function getThumbnailSize(): ?string
    {
        return $this->thumbnailSize;
    }

    #[\Override]
    public function getLabelTarget(): ?string
    {
        return null;
    }
}
