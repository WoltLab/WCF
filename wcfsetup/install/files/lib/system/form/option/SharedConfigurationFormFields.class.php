<?php

namespace wcf\system\form\option;

use wcf\event\form\option\SharedConfigurationFormFieldCollecting;
use wcf\system\bbcode\BBCodeHandler;
use wcf\system\event\EventHandler;
use wcf\system\form\builder\field\AbstractNumericFormField;
use wcf\system\form\builder\field\BooleanFormField;
use wcf\system\form\builder\field\FilterableSelectFormField;
use wcf\system\form\builder\field\FloatFormField;
use wcf\system\form\builder\field\IFormField;
use wcf\system\form\builder\field\IntegerFormField;
use wcf\system\form\builder\field\SelectFormField;
use wcf\system\form\builder\field\SelectOptionsFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\Regex;

/**
 * Provides the available shared configuration form fields.
 *
 * @author      Marcel Werk
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 */
final class SharedConfigurationFormFields
{
    /**
     * @var array<string, IFormField>
     */
    private array $formFields;

    public function __construct()
    {
        $this->formFields = \array_merge($this->getDefaultFormFields(), $this->getEventFormFields());
    }

    /**
     * @return array<string, IFormField>
     */
    private function getDefaultFormFields(): array
    {
        return [
            'currency' => TextFormField::create('currency')
                ->label('wcf.form.option.shared.currency')
                ->value('EUR')
                ->addFieldClass('short')
                ->required(),
            'defaultTextValue' => TextFormField::create('defaultTextValue')
                ->label('wcf.form.option.shared.defaultValue')
                ->addFieldClass('medium'),
            'maxLength' => IntegerFormField::create('maxLength')
                ->label('wcf.form.option.shared.maxLength')
                ->suffix('wcf.acp.option.suffix.chars')
                ->nullable()
                ->minimum(1),
            'minIntegerValue' => IntegerFormField::create('minIntegerValue')
                ->label('wcf.form.option.shared.minValue')
                ->nullable(),
            'maxIntegerValue' => IntegerFormField::create('maxIntegerValue')
                ->label('wcf.form.option.shared.maxValue')
                ->nullable()
                ->addValidator($this->getMaximumValueValidator('minIntegerValue')),
            'minFloatValue' => FloatFormField::create('minFloatValue')
                ->label('wcf.form.option.shared.minValue')
                ->nullable(),
            'maxFloatValue' => FloatFormField::create('maxFloatValue')
                ->label('wcf.form.option.shared.maxValue')
                ->nullable()
                ->addValidator($this->getMaximumValueValidator('minFloatValue')),
            'selectOptions' => SelectOptionsFormField::create('selectOptions')
                ->label('wcf.form.option.shared.selectOptions')
                ->required(),
            'required' => BooleanFormField::create('required')
                ->label('wcf.form.option.shared.required')
                ->value(false),
            'sourceCodeLanguage' => FilterableSelectFormField::create('sourceCodeLanguage')
                ->label('wcf.form.option.shared.sourceCodeLanguage')
                ->description('wcf.form.option.shared.sourceCodeLanguage.description')
                ->choices($this->getSourceCodeLanguageOptions()),
            'unit' => TextFormField::create('unit')
                ->label('wcf.form.option.shared.unit')
                ->addFieldClass('short'),
            'urlLinkText' => TextFormField::create('urlLinkText')
                ->label('wcf.form.option.shared.urlLinkText')
                ->maximumLength(80)
                ->minimumLength(2),
            'urlDisplayStyle' => SelectFormField::create('urlDisplayStyle')
                ->label('wcf.form.option.shared.urlDisplayStyle')
                ->phraseChoices([
                    'link' => 'wcf.form.option.shared.urlDisplayStyle.link',
                    'button' => 'wcf.form.option.shared.urlDisplayStyle.button',
                    'buttonPrimary' => 'wcf.form.option.shared.urlDisplayStyle.buttonPrimary',
                ])
                ->defaultValue('link'),
            'profileNamePattern' => TextFormField::create('profileNamePattern')
                ->label('wcf.form.option.shared.profileNamePattern')
                ->description('wcf.form.option.shared.profileNamePattern.description')
                ->addFieldClass('long')
                ->addValidator(new FormFieldValidator('regex', static function (TextFormField $formField) {
                    $value = (string)$formField->getValue();
                    if ($value !== '' && !Regex::compile($value)->isValid()) {
                        $formField->addValidationError(new FormFieldValidationError(
                            'invalid',
                            'wcf.form.option.shared.profileNamePattern.error.invalid'
                        ));
                    }
                })),
            'profileUrlPattern' => TextFormField::create('profileUrlPattern')
                ->label('wcf.form.option.shared.profileUrlPattern')
                ->description('wcf.form.option.shared.profileUrlPattern.description')
                ->addFieldClass('long')
                ->required()
                ->addValidator(new FormFieldValidator('profileUrl', static function (TextFormField $formField) {
                    $value = (string)$formField->getValue();
                    if (\substr_count($value, '%s') !== 1) {
                        $formField->addValidationError(new FormFieldValidationError(
                            'invalid',
                            'wcf.form.option.shared.profileUrlPattern.error.invalid'
                        ));
                    } elseif (!\preg_match('~^https?://~i', $value)) {
                        $formField->addValidationError(new FormFieldValidationError(
                            'invalidScheme',
                            'wcf.form.option.shared.profileUrlPattern.error.invalidScheme'
                        ));
                    }
                })),
        ];
    }

    /**
     * Returns the list of available syntax highlighters.
     *
     * @return array<string, string>
     */
    private function getSourceCodeLanguageOptions(): array
    {
        $options = [];
        foreach (BBCodeHandler::getInstance()->getHighlighterMeta() as $identifier => $data) {
            $options[$identifier] = $data['title'] . (\strtolower($data['title']) !== $identifier ? ' (' . $identifier . ')' : '');
        }

        \asort($options);

        return $options;
    }

    /**
     * Returns a validator that ensures that the maximum value of a form field is not
     * smaller than the minimum value provided by the form field with the given id.
     */
    private function getMaximumValueValidator(string $minimumFieldId): FormFieldValidator
    {
        return new FormFieldValidator(
            'maximumValue',
            static function (AbstractNumericFormField $formField) use ($minimumFieldId) {
                $maximum = $formField->getValue();
                if ($maximum === null) {
                    return;
                }

                $minimumFormField = $formField->getDocument()->getNodeById($minimumFieldId);
                \assert($minimumFormField === null || $minimumFormField instanceof AbstractNumericFormField);

                $minimum = $minimumFormField?->getValue();
                if ($minimum === null) {
                    return;
                }

                if ($minimum > $maximum) {
                    $formField->addValidationError(
                        new FormFieldValidationError(
                            'minimum',
                            'wcf.form.option.shared.maxValue.error.minimum',
                            ['minimum' => $minimum]
                        )
                    );
                }
            }
        );
    }

    /**
     * @return array<string, IFormField>
     */
    private function getEventFormFields(): array
    {
        $event = new SharedConfigurationFormFieldCollecting();
        EventHandler::getInstance()->fire($event);

        return $event->getFormFields();
    }

    /**
     * @return array<string, IFormField>
     */
    public function getFormFields(): array
    {
        return $this->formFields;
    }

    public function getFormField(string $identifier): ?IFormField
    {
        return $this->formFields[$identifier] ?? null;
    }
}
