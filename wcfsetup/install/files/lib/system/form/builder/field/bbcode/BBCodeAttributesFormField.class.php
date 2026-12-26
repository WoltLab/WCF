<?php

namespace wcf\system\form\builder\field\bbcode;

use wcf\data\bbcode\attribute\BBCodeAttribute;
use wcf\system\form\builder\exception\InvalidFormFieldValue;
use wcf\system\form\builder\field\AbstractFormField;
use wcf\system\form\builder\field\TDefaultIdFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\IFormFieldValidationError;
use wcf\system\Regex;

/**
 * Implementation of a form field for the attributes of a bbcode.
 *
 * The value is a list of attributes, the index is the number of the attribute.
 *
 * @author  Matthias Schmidt
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since   5.2
 */
final class BBCodeAttributesFormField extends AbstractFormField
{
    use TDefaultIdFormField;

    /**
     * @inheritDoc
     */
    protected $templateName = 'shared_bbcodeAttributesFormField';

    /**
     * @inheritDoc
     */
    protected $value = [];

    #[\Override]
    protected static function getDefaultId(): string
    {
        return 'attributes';
    }

    #[\Override]
    public function readValue()
    {
        // Nothing is submitted if all attributes have been removed.
        $value = [];
        if ($this->getDocument()->hasRequestData($this->getPrefixedId())) {
            $value = $this->getDocument()->getRequestData($this->getPrefixedId());
        }

        return $this->value(\is_array($value) ? $value : []);
    }

    /**
     * Accepts `BBCodeAttribute` objects and arrays with the same keys, missing
     * keys are filled with their default value.
     */
    #[\Override]
    public function value(mixed $value)
    {
        if (!\is_array($value)) {
            throw new InvalidFormFieldValue($this, 'array', \gettype($value));
        }

        $attributes = [];
        foreach ($value as $attribute) {
            if ($attribute instanceof BBCodeAttribute) {
                $attribute = $attribute->getData();
            } elseif (!\is_array($attribute)) {
                continue;
            }

            $attributes[] = [
                'attributeHtml' => self::getString($attribute, 'attributeHtml'),
                'validationPattern' => self::getString($attribute, 'validationPattern'),
                'required' => (int)(self::getString($attribute, 'required') === '1'),
                'useText' => (int)(self::getString($attribute, 'useText') === '1'),
            ];
        }

        return parent::value($attributes);
    }

    /**
     * @param array<array-key, mixed> $attribute
     */
    private static function getString(array $attribute, string $key): string
    {
        $value = $attribute[$key] ?? '';

        return \is_scalar($value) ? (string)$value : '';
    }

    #[\Override]
    public function validate()
    {
        foreach ($this->getValue() as $attributeNumber => $attribute) {
            foreach (['attributeHtml', 'validationPattern'] as $property) {
                if (\mb_strlen($attribute[$property]) > 255) {
                    $this->addValidationError(
                        new FormFieldValidationError(
                            $this->getErrorType($property, $attributeNumber),
                            'wcf.form.field.text.error.maximumLength',
                            [
                                'language' => null,
                                'length' => \mb_strlen($attribute[$property]),
                                'maximumLength' => 255,
                            ]
                        )
                    );
                }
            }

            if (
                $attribute['validationPattern'] !== ''
                && !Regex::compile($attribute['validationPattern'])->isValid()
            ) {
                $this->addValidationError(
                    new FormFieldValidationError(
                        $this->getErrorType('validationPattern', $attributeNumber),
                        'wcf.acp.bbcode.attribute.validationPattern.error.invalid'
                    )
                );
            }
        }

        parent::validate();
    }

    private function getErrorType(string $property, int $attributeNumber): string
    {
        return \sprintf('%s_%s_%d', $this->getPrefixedId(), $property, $attributeNumber);
    }

    #[\Override]
    public function getHtmlVariables()
    {
        $errorTypes = \array_map(
            static fn(IFormFieldValidationError $error) => $error->getType(),
            $this->getValidationErrors()
        );

        $rows = [];
        foreach ($this->getValue() as $attributeNumber => $attribute) {
            $rows[] = [
                ...$attribute,
                'invalidProperties' => \array_values(\array_filter(
                    ['attributeHtml', 'validationPattern'],
                    fn(string $property) => \in_array(
                        $this->getErrorType($property, $attributeNumber),
                        $errorTypes,
                        true
                    )
                )),
            ];
        }

        return [
            'attributeRows' => $rows,
        ];
    }

    #[\Override]
    public function getLabelTarget(): ?string
    {
        return null;
    }
}
