<?php

namespace wcf\system\form\builder\field\tag;

use wcf\data\IStorableObject;
use wcf\data\tag\Tag;
use wcf\system\form\builder\data\processor\CustomFormDataProcessor;
use wcf\system\form\builder\exception\InvalidFormFieldValue;
use wcf\system\form\builder\field\AbstractFormField;
use wcf\system\form\builder\field\IAttributeFormField;
use wcf\system\form\builder\field\ICensorshipFormField;
use wcf\system\form\builder\field\IMultipleFormField;
use wcf\system\form\builder\field\TCensorshipFormField;
use wcf\system\form\builder\field\TDefaultIdFormField;
use wcf\system\form\builder\field\TInputAttributeFormField;
use wcf\system\form\builder\field\TMultipleFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\IFormDocument;
use wcf\system\form\builder\IObjectTypeFormNode;
use wcf\system\form\builder\TObjectTypeFormNode;
use wcf\system\tagging\TagEngine;
use wcf\util\ArrayUtil;

/**
 * Implementation of a form field for tags.
 *
 * This field uses the `wcf.tagging.tags` and `wcf.tagging.tags.description` language
 * item as the default form field label and description, respectively. The default id
 * of fields of this class is `tags`.
 *
 * @author  Matthias Schmidt
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since   5.2
 */
final class TagFormField extends AbstractFormField implements
    IAttributeFormField,
    ICensorshipFormField,
    IMultipleFormField,
    IObjectTypeFormNode
{
    use TCensorshipFormField;
    use TInputAttributeFormField;
    use TDefaultIdFormField;
    use TMultipleFormField;
    use TObjectTypeFormNode;

    /**
     * @inheritDoc
     */
    protected $javaScriptDataHandlerModule = 'WoltLabSuite/Core/Form/Builder/Field/Tag';

    /**
     * @inheritDoc
     */
    protected $templateName = 'shared_tagFormField';

    private bool $restricted = false;

    public function __construct()
    {
        $this->description('wcf.tagging.tags.description');
        $this->label('wcf.tagging.tags');
        $this->censorship();
        $this->multiple();
    }

    /**
     * Sets whether the input only offers existing tags instead of accepting arbitrary values.
     *
     * This only affects the input element, the existence of the submitted tags must be validated separately.
     *
     * @since 6.3
     */
    public function restricted(bool $restricted = true): static
    {
        $this->restricted = $restricted;

        return $this;
    }

    /**
     * @since 6.3
     */
    public function isRestricted(): bool
    {
        return $this->restricted;
    }

    #[\Override]
    public function getObjectTypeDefinition()
    {
        return 'com.woltlab.wcf.tagging.taggableObject';
    }

    #[\Override]
    public function hasSaveValue()
    {
        return false;
    }

    #[\Override]
    public function updatedObject(array $data, IStorableObject $object, bool $loadValues = true)
    {
        if ($loadValues) {
            if ($this->loadValueCallback !== null) {
                ($this->loadValueCallback)($object, $this);
            } elseif (isset($data[$this->getObjectProperty()])) {
                $this->value($data[$this->getObjectProperty()]);
            } else {
                $objectID = $object->{$object::getDatabaseTableIndexName()};

                if ($objectID === null) {
                    throw new \UnexpectedValueException(
                        "Cannot read object id from object of class '" . \get_class($object) . "' for field '{$this->getId()}'."
                    );
                }

                $languageIDs = [];

                if (isset($data['languageID'])) {
                    $languageIDs[] = $data['languageID'];
                }

                $tags = TagEngine::getInstance()->getObjectTags(
                    $this->getObjectType()->objectType,
                    $objectID,
                    $languageIDs
                );

                $this->value = [];
                foreach ($tags as $tag) {
                    $this->value[] = $tag->name;
                }
            }
        }

        return $this;
    }

    #[\Override]
    public function populate()
    {
        parent::populate();

        $this->getDocument()->getDataHandler()->addProcessor(new CustomFormDataProcessor(
            'tags',
            function (IFormDocument $document, array $parameters) {
                if ($this->checkDependencies() && $this->getValue() !== null && !empty($this->getValue())) {
                    $parameters[$this->getObjectProperty()] = $this->getValue();
                }

                return $parameters;
            }
        ));

        return $this;
    }

    #[\Override]
    public function readValue()
    {
        if ($this->getDocument()->hasRequestData($this->getPrefixedId())) {
            $value = $this->getDocument()->getRequestData($this->getPrefixedId());

            if (\is_array($value)) {
                $this->value = ArrayUtil::trim(\array_filter($value, \is_string(...)));
            }
        }

        return $this;
    }

    #[\Override]
    public function validate()
    {
        $value = $this->getValue() ?? [];
        $count = \count($value);

        if ($this->isRequired() && $count === 0) {
            $this->addValidationError(new FormFieldValidationError('empty'));
        } elseif ($count < $this->getMinimumMultiples()) {
            $this->addValidationError(new FormFieldValidationError(
                'minimumMultiples',
                'wcf.form.field.itemList.error.minimumMultiples',
                [
                    'minimumCount' => $this->getMinimumMultiples(),
                    'count' => $count,
                ]
            ));
        } elseif (
            $this->getMaximumMultiples() !== IMultipleFormField::NO_MAXIMUM_MULTIPLES
            && $count > $this->getMaximumMultiples()
        ) {
            $this->addValidationError(new FormFieldValidationError(
                'maximumMultiples',
                'wcf.form.field.itemList.error.maximumMultiples',
                [
                    'maximumCount' => $this->getMaximumMultiples(),
                    'count' => $count,
                ]
            ));
        }

        if ($value !== []) {
            $this->validateCensorship(\implode(', ', $value));
        }

        parent::validate();
    }

    #[\Override]
    public function value(mixed $value)
    {
        if (!\is_array($value)) {
            throw new InvalidFormFieldValue($this, 'array', \gettype($value));
        }

        $stringTags = [];
        $stringValues = null;

        foreach ($value as $tag) {
            if (\is_string($tag)) {
                if ($stringValues === null) {
                    $stringValues = true;
                }

                if ($stringValues === false) {
                    throw new \InvalidArgumentException(
                        "Given value array contains mixed values, all values have to be either strings or `" . Tag::class . "` objects for field '{$this->getId()}'."
                    );
                }

                $stringTags[] = $tag;
            } elseif ($tag instanceof Tag) {
                if ($stringValues === null) {
                    $stringValues = false;
                }

                if ($stringValues === true) {
                    throw new \InvalidArgumentException(
                        "Given value array contains mixed values, all values have to be either strings or `" . Tag::class . "` objects for field '{$this->getId()}'."
                    );
                }

                $stringTags[] = $tag->name;
            } else {
                throw new \InvalidArgumentException(
                    "Given value array contains invalid value of type " . \gettype($tag) . " for field '{$this->getId()}'."
                );
            }
        }

        return parent::value($stringTags);
    }

    #[\Override]
    protected static function getDefaultId(): string
    {
        return 'tags';
    }
}
