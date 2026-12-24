<?php

namespace wcf\system\form\builder\field;

use wcf\data\IStorableObject;
use wcf\system\file\upload\UploadField;
use wcf\system\file\upload\UploadFile;
use wcf\system\file\upload\UploadHandler;
use wcf\system\form\builder\data\processor\CustomFormDataProcessor;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\IFormDocument;
use wcf\util\ImageUtil;

/**
 * Implementation of a form field for to uploads.
 *
 * @author  Florian Gail, Joshua Ruesweg
 * @copyright   2001-2022 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since   5.2
 */
class UploadFormField extends AbstractFormField
{
    use TMaximumFormField {
        maximum as traitMaximum;
    }
    use TMinimumFormField;

    /**
     * @inheritDoc
     */
    protected $javaScriptDataHandlerModule = 'WoltLabSuite/Core/Form/Builder/Field/Value';

    /**
     * This flag indicates whether only images can uploaded via this field.
     * <strong>Attention</strong>: SVG images can contain bad code, therefore do not
     * use this option, outside the acp or check the file whether remote code is contained.
     * @var bool
     */
    protected $imageOnly = false;

    /**
     * This flag indicates whether SVG images are treated as image in the image only mode.
     * @var bool
     */
    protected $allowSvgImage = false;

    /**
     * Acceptable file types.
     * @var ?string[]
     * @since 5.3
     */
    protected $acceptableFiles;

    /**
     * maximum filesize for each uploaded file
     * @var ?int
     */
    protected $maximumFilesize;

    /**
     * minimum image width for each uploaded file
     * @var ?int
     */
    protected $minimumImageWidth;

    /**
     * maximum image width for each uploaded file
     * @var ?int
     */
    protected $maximumImageWidth;

    /**
     * minimum image height for each uploaded file
     * @var ?int
     */
    protected $minimumImageHeight;

    /**
     * maximum image height for each uploaded file
     * @var ?int
     */
    protected $maximumImageHeight;

    /**
     * @inheritDoc
     */
    protected $templateName = 'shared_uploadFormField';

    /**
     * Array of temporary values, which are assigned, after the method `populate` are called.
     * @var UploadFile[]
     */
    private $values = [];

    /**
     * Flag whether the field is already unregistered.
     * @var bool
     */
    private $cleaned = false;

    /**
     * Flag whether the field is already registered.
     * @var bool
     * @since 5.4
     */
    private $isRegistered = false;

    /**
     * List of allowed file extensions or `null` if the extension is not validated.
     *
     * @var string[]|null
     * @since 6.2
     */
    private ?array $allowedFileExtensions = null;

    /**
     * Unregisters the current field in the upload handler.
     *
     * @return void
     */
    private function unregisterField()
    {
        if (UploadHandler::getInstance()->isRegisteredFieldId($this->getPrefixedId())) {
            UploadHandler::getInstance()->unregisterUploadField($this->getPrefixedId());

            $this->isRegistered = false;
        }
    }

    /**
     * Returns `true` if the current field has already registered with the upload handler.
     *
     * @since 5.4
     */
    protected function isRegistered(): bool
    {
        return $this->isRegistered;
    }

    /**
     * Builds the UploadField class.
     *
     * @return      UploadField
     */
    protected function buildUploadField()
    {
        $uploadField = new UploadField($this->getPrefixedId());
        $uploadField->maxFiles = $this->getMaximum();
        $uploadField->setImageOnly($this->isImageOnly());
        if ($this->isImageOnly()) {
            $uploadField->setAllowSvgImage($this->svgImageAllowed());
        }
        $uploadField->setAcceptableFiles($this->getAcceptableFiles());

        return $uploadField;
    }

    /**
     * @return      UploadFile[]
     * @throws      \BadMethodCallException         if the method is called, before the field is populated
     */
    #[\Override]
    public function getValue()
    {
        if (!$this->isPopulated) {
            throw new \BadMethodCallException(
                "The field '{$this->getId()}' must be populated, before calling this method."
            );
        }

        if (!$this->isRegistered()) {
            $this->registerField();
        }

        return UploadHandler::getInstance()->getFilesByFieldId($this->getPrefixedId());
    }

    /**
     * Returns the removed files for the field.
     *
     * @return      UploadFile[]
     * @throws      \BadMethodCallException         if the method is called, before the field is populated
     */
    public function getRemovedFiles(bool $processFiles = false)
    {
        if (!$this->isPopulated) {
            throw new \BadMethodCallException(
                "The field '{$this->getId()}' must be populated, before calling the method."
            );
        }

        if (!$this->isRegistered()) {
            $this->registerField();
        }

        return UploadHandler::getInstance()->getRemovedFilesByFieldId($this->getPrefixedId(), $processFiles);
    }

    /**
     * @throws      \BadMethodCallException         if the method is called, before the field is populated
     */
    #[\Override]
    public function readValue()
    {
        if (!$this->isPopulated) {
            throw new \BadMethodCallException(
                "The field '{$this->getId()}' must be populated, before calling the method."
            );
        }

        return $this;
    }

    #[\Override]
    public function validate()
    {
        parent::validate();

        if ($this->getValue() === []) {
            if ($this->isRequired()) {
                $this->addValidationError(new FormFieldValidationError('empty'));
            }
        }

        if ($this->getMinimum() !== null && \count($this->getValue()) < $this->getMinimum()) {
            $this->addValidationError(new FormFieldValidationError(
                'minimum',
                'wcf.form.field.upload.error.minimum',
                ['minimum' => $this->getMinimum()]
            ));
        } elseif ($this->getMaximum() !== null && \count($this->getValue()) > $this->getMaximum()) {
            $this->addValidationError(new FormFieldValidationError(
                'maximum',
                'wcf.form.field.upload.error.maximum',
                ['maximum' => $this->getMaximum()]
            ));
        }

        if ($this->getMaximumFilesize() !== null) {
            foreach ($this->getValue() as $file) {
                $filesize = \filesize($file->getLocation());
                if ($filesize > $this->getMaximumFilesize()) {
                    $this->addValidationError(new FormFieldValidationError(
                        'maximumFilesize',
                        'wcf.form.field.upload.error.maximumFilesize',
                        [
                            'maximumFilesize' => $this->getMaximumFilesize(),
                            'file' => $file,
                        ]
                    ));
                }
            }
        }

        if (
            $this->getMinimumImageWidth() !== null
            || $this->getMaximumImageWidth() !== null
            || $this->getMinimumImageHeight() !== null
            || $this->getMaximumImageHeight() !== null
        ) {
            foreach ($this->getValue() as $file) {
                $imagesize = \getimagesize($file->getLocation());

                if ($this->getMinimumImageWidth() !== null && $this->getMinimumImageWidth() > $imagesize[0]) {
                    $this->addValidationError(new FormFieldValidationError(
                        'minimumImageWidth',
                        'wcf.form.field.upload.error.minimumImageWidth',
                        [
                            'minimumImageWidth' => $this->getMinimumImageWidth(),
                            'file' => $file,
                        ]
                    ));
                } elseif ($this->getMaximumImageWidth() !== null && $imagesize[0] > $this->getMaximumImageWidth()) {
                    $this->addValidationError(new FormFieldValidationError(
                        'maximumImageWidth',
                        'wcf.form.field.upload.error.maximumImageWidth',
                        [
                            'maximumImageWidth' => $this->getMaximumImageWidth(),
                            'file' => $file,
                        ]
                    ));
                }

                if ($this->getMinimumImageHeight() !== null && $this->getMinimumImageHeight() > $imagesize[1]) {
                    $this->addValidationError(new FormFieldValidationError(
                        'minimumImageHeight',
                        'wcf.form.field.upload.error.minimumImageHeight',
                        [
                            'minimumImageHeight' => $this->getMinimumImageHeight(),
                            'file' => $file,
                        ]
                    ));
                } elseif ($this->getMaximumImageHeight() !== null && $imagesize[1] > $this->getMaximumImageHeight()) {
                    $this->addValidationError(new FormFieldValidationError(
                        'maximumImageHeight',
                        'wcf.form.field.upload.error.maximumImageHeight',
                        [
                            'maximumImageHeight' => $this->getMaximumImageHeight(),
                            'file' => $file,
                        ]
                    ));
                }
            }
        }

        if ($this->allowedFileExtensions !== null) {
            // File extensions that contain a dot must be checked otherwise,
            // the function `UploadFile::getFilenameExtension()` only returns the last part of the file extension.
            //
            // For example, if the file is called `blub.tar.gz`, only `gz` is returned.
            // In this case, we check whether the file ends with `.tar.gz`.
            $lowercasedFileExtensions = \array_map(\mb_strtolower(...), $this->allowedFileExtensions);
            $specialFileExtensions = \array_filter($lowercasedFileExtensions, function ($extension) {
                return \str_contains($extension, '.');
            });
            $allowedFileExtensions = \array_filter($lowercasedFileExtensions, function ($extension) {
                return !\str_contains($extension, '.');
            });

            foreach ($this->getValue() as $file) {
                if (\in_array(\mb_strtolower($file->getFilenameExtension()), $allowedFileExtensions, true)) {
                    continue;
                }

                foreach ($specialFileExtensions as $extension) {
                    if (\str_ends_with(\mb_strtolower($file->getFilename()), ".{$extension}")) {
                        continue 2;
                    }
                }

                $this->addValidationError(
                    new FormFieldValidationError(
                        'acceptableFileExtensions',
                        'wcf.form.field.upload.error.fileExtension',
                        [
                            'allowedFileExtensions' => $this->allowedFileExtensions,
                            'filename' => $file->getFilename(),
                        ]
                    )
                );
            }
        }
    }

    /**
     * @throws      \BadMethodCallException         if the method is called, before the field is populated
     */
    #[\Override]
    public function getHtml()
    {
        if (!$this->isPopulated) {
            throw new \BadMethodCallException(
                "The field '{$this->getId()}' must be populated, before calling the method."
            );
        }

        if (!$this->isRegistered()) {
            $this->registerField();
        }

        return parent::getHtml();
    }

    /**
     * @throws      \BadMethodCallException         if the method is called, before the field is populated
     */
    #[\Override]
    public function getFieldHtml()
    {
        if (!$this->isPopulated) {
            throw new \BadMethodCallException(
                "The field '{$this->getId()}' must be populated, before calling the method."
            );
        }

        if (!$this->isRegistered()) {
            $this->registerField();
        }

        return parent::getFieldHtml();
    }

    /**
     * @throws \InvalidArgumentException    If the getter for the value or the object's property provides invalid values.
     */
    #[\Override]
    public function updatedObject(array $data, IStorableObject $object, bool $loadValues = true)
    {
        if ($loadValues && $this->loadValueCallback !== null) {
            ($this->loadValueCallback)($object, $this);
        } elseif ($loadValues) {
            $propertyName = \ucfirst($this->getObjectProperty());
            $className = \get_class($object);

            if (\method_exists($object, "get{$propertyName}UploadFiles")) {
                try {
                    $value = $this->readUploadFiles(
                        \call_user_func([
                            $object,
                            "get{$propertyName}UploadFiles",
                        ])
                    );
                } catch (\InvalidArgumentException | \TypeError $e) {
                    throw new \InvalidArgumentException(
                        \sprintf(
                            "The method %s must return an array of objects of class '%s' with the valid file locations for field '%s'.",
                            "{$className}::get{$propertyName}UploadFiles()",
                            UploadFile::class,
                            $this->getId()
                        ),
                        0,
                        $e
                    );
                }
            } elseif (\method_exists($object, "get{$propertyName}UploadFileLocations")) {
                try {
                    $value = $this->readUploadLocations(
                        \call_user_func([
                            $object,
                            "get{$propertyName}UploadFileLocations",
                        ])
                    );
                } catch (\InvalidArgumentException | \TypeError $e) {
                    throw new \InvalidArgumentException(
                        \sprintf(
                            "The method %s must return an array of strings with the valid file locations for field '%s'.",
                            "{$className}::get{$propertyName}UploadFileLocations()",
                            $this->getId()
                        ),
                        0,
                        $e
                    );
                }
            } elseif (\method_exists($object, "get{$propertyName}")) {
                try {
                    $value = $this->readUploadLocations(
                        \call_user_func([
                            $object,
                            "get{$propertyName}",
                        ])
                    );
                } catch (\InvalidArgumentException | \TypeError $e) {
                    throw new \InvalidArgumentException(
                        \sprintf(
                            "The method %s must return an array of strings with the valid file locations for field '%s'.",
                            "{$className}::get{$propertyName}()",
                            $this->getId()
                        ),
                        0,
                        $e
                    );
                }
            } else {
                $variableName = $this->getObjectProperty();
                try {
                    $value = $this->readUploadLocations($data[$variableName] ?? null);
                } catch (\InvalidArgumentException $e) {
                    throw new \InvalidArgumentException(
                        \sprintf(
                            "The property %s must contain an array of strings with the valid file locations for field '%s'.",
                            "{$className}::\${$variableName}",
                            $this->getId()
                        ),
                        0,
                        $e
                    );
                }
            }

            $this->value($value);
        }

        return $this;
    }

    /**
     * Reads an array of `UploadFile` objects and validates it.
     *
     * @param UploadFile[] $data
     * @return UploadFile[]
     * @throws \InvalidArgumentException
     * @since 5.5
     */
    private function readUploadFiles(array $data): array
    {
        foreach ($data as $value) {
            if (!($value instanceof UploadFile)) {
                throw new \InvalidArgumentException("At least one value is not an instance of '" . UploadFile::class . "'.");
            }
        }

        return $data;
    }

    /**
     * Reads an array of strings containing file locations and validates it.
     *
     * @param string[] $data
     * @return UploadFile[]
     * @throws \InvalidArgumentException
     * @since 5.5
     */
    private function readUploadLocations(array $data): array
    {
        foreach ($data as $key => $value) {
            if (!\is_string($value)) {
                throw new \InvalidArgumentException('At least one value is not a string.');
            }

            if (!\file_exists($value)) {
                throw new \InvalidArgumentException("File '{$value}' could not be found.");
            }

            $data[$key] = new UploadFile(
                $value,
                \basename($value),
                ImageUtil::isImage($value, \basename($value), $this->svgImageAllowed()),
                true,
                $this->svgImageAllowed()
            );
        }

        return $data;
    }

    /**
     * @param mixed $value new field value, expects an array of `UploadFile` objects
     *
     * @throws      \InvalidArgumentException       if the value is not an array
     * @throws      \InvalidArgumentException       if the value contains objects, which are not an instance of UploadFile
     */
    #[\Override]
    public function value(mixed $value)
    {
        if (!\is_array($value)) {
            throw new \InvalidArgumentException("Given value must be an array for field '{$this->getId()}'.");
        }

        $files = [];
        foreach ($value as $key => $file) {
            if (!($file instanceof UploadFile)) {
                throw new \InvalidArgumentException(
                    "All given files must be an instance of " . UploadFile::class . " for field '{$this->getId()}'."
                );
            }

            $files[$key] = $file;
        }

        if ($this->isRegistered()) {
            UploadHandler::getInstance()->registerFilesByField($this->getPrefixedId(), $files);
        } else {
            $this->values = $files;
        }

        return $this;
    }

    #[\Override]
    public function hasSaveValue()
    {
        return false;
    }

    #[\Override]
    public function cleanup(): static
    {
        if (!$this->cleaned) {
            $this->unregisterField();
            $this->cleaned = true;
        }

        return $this;
    }

    #[\Override]
    public function populate()
    {
        parent::populate();

        $this->getDocument()->getDataHandler()->addProcessor(new CustomFormDataProcessor(
            'upload',
            function (IFormDocument $document, array $parameters) {
                $parameters[$this->getObjectProperty()] = $this->getValue();
                $parameters[$this->getObjectProperty() . '_removedFiles'] = $this->getRemovedFiles(true);

                return $parameters;
            }
        ));

        return $this;
    }

    /**
     * @since 5.4
     * @throws \BadMethodCallException if the field is already registered
     */
    protected function registerField(): void
    {
        if ($this->isRegistered) {
            throw new \BadMethodCallException("The field '{$this->getId()}' is already registered.");
        }

        if (!$this->isPopulated) {
            throw new \BadMethodCallException("The field '{$this->getId()}' is not populated yet.");
        }

        UploadHandler::getInstance()->registerUploadField(
            $this->buildUploadField(),
            $this->getDocument()->getRequestData()
        );

        if ($this->values !== []) {
            UploadHandler::getInstance()->registerFilesByField($this->getPrefixedId(), $this->values);
        }

        $this->isRegistered = true;
    }

    /**
     * @return static
     * @throws \LogicException if the field has already been initialized
     */
    public function maximum(?int $maximum = null)
    {
        if ($this->isRegistered()) {
            throw new \LogicException(
                "The field '{$this->getId()}' has already been registered. Therefore no modifications are allowed."
            );
        }

        return $this->traitMaximum($maximum);
    }

    /**
     * Sets the maximum filesize for each upload. If `null` is passed, the
     * maximum filesize is removed.
     *
     * @return static this field
     *
     * @throws \InvalidArgumentException if the given maximum filesize is no number or otherwise invalid
     */
    public function maximumFilesize(?int $maximumFilesize = null)
    {
        if ($maximumFilesize !== null) {
            // @phpstan-ignore function.alreadyNarrowedType
            if (!\is_numeric($maximumFilesize)) {
                throw new \InvalidArgumentException(
                    "Given maximum filesize is no int, '" . \gettype($maximumFilesize) . "' given for field '{$this->getId()}'."
                );
            }
        }

        $this->maximumFilesize = $maximumFilesize;

        return $this;
    }

    /**
     * Returns the maximum filesize of each file or `null` if no maximum filesize
     * has been set.
     *
     * @return ?int
     */
    public function getMaximumFilesize()
    {
        return $this->maximumFilesize;
    }

    /**
     * Sets the minimum image width for each uploaded file. If `null` is passed, the
     * minimum image width is removed.
     *
     * @return static this field
     *
     * @throws \InvalidArgumentException if the given mimimum image width is no number or otherwise invalid
     * @throws \LogicException if the form field is not marked as image only
     */
    public function minimumImageWidth(?int $minimumImageWidth = null)
    {
        if (!$this->isImageOnly()) {
            throw new \LogicException("The field '{$this->getId()}' must be image only to set a minimum image width.");
        }

        if ($minimumImageWidth !== null) {
            // @phpstan-ignore function.alreadyNarrowedType
            if (!\is_numeric($minimumImageWidth)) {
                throw new \InvalidArgumentException(
                    "Given minimum image width is no int, '" . \gettype($minimumImageWidth) . "' given for field '{$this->getId()}'."
                );
            }

            $maximumImageWidth = $this->getMaximumImageWidth();
            if ($maximumImageWidth !== null && $minimumImageWidth > $maximumImageWidth) {
                throw new \InvalidArgumentException(
                    "Minimum image width ({$minimumImageWidth}) cannot be greater than maximum image width ({$maximumImageWidth}) for field '{$this->getId()}'."
                );
            }
        }

        $this->minimumImageWidth = $minimumImageWidth;

        return $this;
    }

    /**
     * Returns the mimimum image width of each file or `null` if no mimimum image width
     * has been set.
     *
     * @return ?int
     */
    public function getMinimumImageWidth()
    {
        return $this->minimumImageWidth;
    }

    /**
     * Sets the maximum image width for each uploaded file. If `null` is passed, the
     * maximum image width is removed.
     *
     * @return static this field
     *
     * @throws \InvalidArgumentException if the given mimimum image width is no number or otherwise invalid
     * @throws \LogicException if the form field is not marked as image only
     */
    public function maximumImageWidth(?int $maximumImageWidth = null)
    {
        if (!$this->isImageOnly()) {
            throw new \LogicException("The field '{$this->getId()}' must be image only to set a maximum image width.");
        }

        if ($maximumImageWidth !== null) {
            // @phpstan-ignore function.alreadyNarrowedType
            if (!\is_numeric($maximumImageWidth)) {
                throw new \InvalidArgumentException(
                    "Given maximum image width is no int, '" . \gettype($maximumImageWidth) . "' given for field '{$this->getId()}'."
                );
            }

            $minimumImageWidth = $this->getMinimumImageWidth();
            if ($minimumImageWidth !== null && $minimumImageWidth > $maximumImageWidth) {
                throw new \InvalidArgumentException(
                    "Maximum image width ({$maximumImageWidth}) cannot be smaller than minimum image width ({$minimumImageWidth}) for field '{$this->getId()}'."
                );
            }
        }

        $this->maximumImageWidth = $maximumImageWidth;

        return $this;
    }

    /**
     * Returns the maximum image width of each file or `null` if no maximum image width
     * has been set.
     *
     * @return ?int
     */
    public function getMaximumImageWidth()
    {
        return $this->maximumImageWidth;
    }

    /**
     * Sets the minimum image height for each uploaded file. If `null` is passed, the
     * minimum image height is removed.
     *
     * @return static this field
     *
     * @throws \InvalidArgumentException if the given mimimum image height is no number or otherwise invalid
     * @throws \LogicException if the form field is not marked as image only
     */
    public function minimumImageHeight(?int $minimumImageHeight = null)
    {
        if (!$this->isImageOnly()) {
            throw new \LogicException(
                "The field '{$this->getId()}' must be image only to set a minimum image height."
            );
        }

        if ($minimumImageHeight !== null) {
            // @phpstan-ignore function.alreadyNarrowedType
            if (!\is_numeric($minimumImageHeight)) {
                throw new \InvalidArgumentException(
                    "Given minimum image height is no int, '" . \gettype($minimumImageHeight) . "' given for field '{$this->getId()}'."
                );
            }

            $maximumImageHeight = $this->getMaximumImageHeight();
            if ($maximumImageHeight !== null && $minimumImageHeight > $maximumImageHeight) {
                throw new \InvalidArgumentException(
                    "Minimum image height ({$minimumImageHeight}) cannot be greater than maximum image height ({$maximumImageHeight}) for field '{$this->getId()}'."
                );
            }
        }

        $this->minimumImageHeight = $minimumImageHeight;

        return $this;
    }

    /**
     * Returns the mimimum image height of each file or `null` if no mimimum image height
     * has been set.
     *
     * @return ?int
     */
    public function getMinimumImageHeight()
    {
        return $this->minimumImageHeight;
    }

    /**
     * Sets the maximum image height for each uploaded file. If `null` is passed, the
     * maximum image height is removed.
     *
     * @return static this field
     *
     * @throws \InvalidArgumentException if the given mimimum image height is no number or otherwise invalid
     * @throws \LogicException if the form field is not marked as image only
     */
    public function maximumImageHeight(?int $maximumImageHeight = null)
    {
        if (!$this->isImageOnly()) {
            throw new \LogicException(
                "The field '{$this->getId()}' must be image only to set a maximum image height."
            );
        }

        if ($maximumImageHeight !== null) {
            // @phpstan-ignore function.alreadyNarrowedType
            if (!\is_numeric($maximumImageHeight)) {
                throw new \InvalidArgumentException(
                    "Given maximum image height is no int, '" . \gettype($maximumImageHeight) . "' given for field '{$this->getId()}'."
                );
            }

            $minimumImageHeight = $this->getMinimumImageHeight();
            if ($minimumImageHeight !== null && $minimumImageHeight > $maximumImageHeight) {
                throw new \InvalidArgumentException(
                    "Maximum image height ({$maximumImageHeight}) cannot be smaller than minimum image height ({$minimumImageHeight}) for field '{$this->getId()}'."
                );
            }
        }

        $this->maximumImageHeight = $maximumImageHeight;

        return $this;
    }

    /**
     * Returns the maximum image height of each file or `null` if no maximum image height
     * has been set.
     *
     * @return ?int
     */
    public function getMaximumImageHeight()
    {
        return $this->maximumImageHeight;
    }

    /**
     * Sets the flag for `imageOnly`. This flag indicates whether only images
     * can uploaded via this field. Other file types will be rejected during upload.
     *
     * If set to `true` will also set the acceptable types to `image/*`. If set to
     * false it will clear the acceptable types if they are `image/*`.
     *
     * @return static this field
     *
     * @throws \InvalidArgumentException if the field is not set to images only and a minimum/maximum width/height is set
     */
    public function imageOnly(bool $imageOnly = true)
    {
        if (!$imageOnly) {
            if ($this->getMinimumImageWidth() !== null) {
                throw new \InvalidArgumentException(
                    "The field '{$this->getId()}' must be image only, because a minimum image width is set."
                );
            }

            if ($this->getMaximumImageWidth() !== null) {
                throw new \InvalidArgumentException(
                    "The field '{$this->getId()}' must be image only, because a maximum image width is set."
                );
            }

            if ($this->getMinimumImageHeight() !== null) {
                throw new \InvalidArgumentException(
                    "The field '{$this->getId()}' must be image only, because a minimum image height is set."
                );
            }

            if ($this->getMaximumImageHeight() !== null) {
                throw new \InvalidArgumentException(
                    "The field '{$this->getId()}' must be image only, because a maximum image height is set."
                );
            }
        }

        $this->imageOnly = $imageOnly;
        if ($imageOnly) {
            $this->setAcceptableFiles(['image/*']);
        } else {
            // Using == here is safe, because we match a single element array containing
            // a scalar value.
            if ($this->getAcceptableFiles() === ['image/*']) {
                $this->setAcceptableFiles(null);
            }
        }

        return $this;
    }

    /**
     * Sets the flag for `allowSvgImage`. This flag indicates whether
     * SVG images should be handled as image, if the upload field is
     * image only (if this field is not image only, this method will
     * throw an exception).
     *
     * <strong>Attention</strong>: SVG images can contain bad code, therefore do not
     * use this option, outside the acp or check the file whether remote code is contained.
     *
     * @return static this field
     *
     * @throws \BadMethodCallException if the imageOnly flag isn't set to true
     */
    public function allowSvgImage(bool $allowSvgImages = true)
    {
        if (!$this->isImageOnly()) {
            throw new \BadMethodCallException(
                "Allowing SVG images is only relevant, if the `imageOnly` flag is set to `true` for field '{$this->getId()}'."
            );
        }

        $this->allowSvgImage = $allowSvgImages;

        return $this;
    }

    /**
     * Returns `true` if only images can be uploaded via this field and returns `false` otherwise.
     *
     * @return bool
     */
    public function isImageOnly()
    {
        return $this->imageOnly;
    }

    /**
     * Returns true, if the field can contain svg images in the image only mode.
     *
     * @return bool
     */
    public function svgImageAllowed()
    {
        return $this->allowSvgImage;
    }

    /**
     * Specifies acceptable file types. Use null to not specify any restrictions.
     *
     * <strong>Attention</strong>: This feature is used to improve user experience, by removing
     * unacceptable files from the file picker. It does not validate the type of the uploaded
     * file. You are responsible to perform (proper) validation on the server side.
     *
     * Valid values are specified as "Unique file type specifiers":
     * - A case insensitive file extension starting with a dot.
     * - A mime type.
     * - `audio/*`
     * - `image/*`
     * - `video/*`
     *
     * @see https://developer.mozilla.org/en-US/docs/Web/HTML/Element/input/file#Unique_file_type_specifiers
     * @param ?string[] $acceptableFiles
     * @return $this
     * @since 5.3
     */
    public function setAcceptableFiles(?array $acceptableFiles = null)
    {
        $this->acceptableFiles = $acceptableFiles;

        return $this;
    }

    /**
     * Returns the acceptable file types.
     *
     * @return ?string[]
     * @since 5.3
     */
    public function getAcceptableFiles()
    {
        return $this->acceptableFiles;
    }

    /**
     * Returns the allowed file extensions or `null` if the extension is not validated.
     *
     * @return string[]
     * @since  6.2
     */
    public function getAllowedFileExtensions(): ?array
    {
        return $this->allowedFileExtensions;
    }

    /**
     * Specifies the allowed file extensions or `null` if the extension is not to be validated.
     *
     * @param string[]|null $allowedFileExtensions
     * @since  6.2
     */
    public function setAllowedFileExtensions(?array $allowedFileExtensions = null): static
    {
        $this->allowedFileExtensions = $allowedFileExtensions;

        return $this;
    }

    #[\Override]
    public function getLabelTarget(): ?string
    {
        return null;
    }
}
