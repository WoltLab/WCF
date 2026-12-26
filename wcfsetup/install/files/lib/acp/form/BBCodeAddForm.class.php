<?php

namespace wcf\acp\form;

use wcf\command\bbcode\CreateBBCode;
use wcf\command\bbcode\UpdateBBCode;
use wcf\data\bbcode\attribute\BBCodeAttribute;
use wcf\data\bbcode\BBCode;
use wcf\data\bbcode\BBCodeBuilder;
use wcf\data\DatabaseObjectBuilder;
use wcf\form\AbstractDatabaseObjectBuilderForm;
use wcf\system\bbcode\IBBCode;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\bbcode\BBCodeAttributesFormField;
use wcf\system\form\builder\field\BooleanFormField;
use wcf\system\form\builder\field\ClassNameFormField;
use wcf\system\form\builder\field\dependency\NonEmptyFormFieldDependency;
use wcf\system\form\builder\field\dependency\ValueFormFieldDependency;
use wcf\system\form\builder\field\IconFormField;
use wcf\system\form\builder\field\IFormField;
use wcf\system\form\builder\field\RadioButtonFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;

/**
 * Shows the bbcode add form.
 *
 * @author      Tim Duesterhus, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractDatabaseObjectBuilderForm<BBCode, BBCodeBuilder>
 */
class BBCodeAddForm extends AbstractDatabaseObjectBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.bbcode.add';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.content.bbcode.canManageBBCode'];

    /**
     * @inheritDoc
     */
    public $templateName = 'bbcodeAdd';

    /**
     * @inheritDoc
     */
    public string $objectEditLinkController = BBCodeEditForm::class;

    #[\Override]
    protected function getDatabaseObjectBuilder(): BBCodeBuilder
    {
        if ($this->formObject !== null) {
            return BBCodeBuilder::forUpdate($this->formObject);
        }

        return BBCodeBuilder::forCreate()
            ->setPackageID(1);
    }

    #[\Override]
    protected function getCommand(DatabaseObjectBuilder $builder): callable
    {
        if ($this->formObject !== null) {
            return new UpdateBBCode($builder);
        }

        return new CreateBBCode($builder);
    }

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->appendChildren([
            FormContainer::create('general')
                ->appendChildren([
                    TextFormField::create('bbcodeTag')
                        ->label('wcf.acp.bbcode.bbcodeTag')
                        ->required()
                        ->autoFocus()
                        ->maximumLength(191)
                        ->addFieldClass('medium')
                        ->addValidator(new FormFieldValidator('tag', $this->validateBBCodeTag(...)))
                        ->saveValueCallback(static function (BBCodeBuilder $builder, IFormField $field) {
                            $builder->setBbcodeTag(\mb_strtolower($field->getSaveValue()));
                        }),
                    TextFormField::create('htmlOpen')
                        ->label('wcf.acp.bbcode.htmlOpen')
                        ->maximumLength(255)
                        ->saveValueCallback(static function (BBCodeBuilder $builder, IFormField $field) {
                            $builder->setHtmlOpen($field->getSaveValue() ?? '');
                        }),
                    TextFormField::create('htmlClose')
                        ->label('wcf.acp.bbcode.htmlClose')
                        ->maximumLength(255)
                        ->saveValueCallback(static function (BBCodeBuilder $builder, IFormField $field) {
                            $builder->setHtmlClose($field->getSaveValue() ?? '');
                        }),
                    BooleanFormField::create('isBlockElement')
                        ->label('wcf.acp.bbcode.isBlockElement')
                        ->description('wcf.acp.bbcode.isBlockElement.description')
                        ->saveValueCallback(static function (BBCodeBuilder $builder, IFormField $field) {
                            $builder->setIsBlockElement($field->getSaveValue() === 1);
                        }),
                    BooleanFormField::create('isSourceCode')
                        ->label('wcf.acp.bbcode.isSourceCode')
                        ->description('wcf.acp.bbcode.isSourceCode.description')
                        ->saveValueCallback(static function (BBCodeBuilder $builder, IFormField $field) {
                            $builder->setIsSourceCode($field->getSaveValue() === 1);
                        }),
                    ClassNameFormField::create()
                        ->label('wcf.acp.bbcode.className')
                        ->implementedInterface(IBBCode::class)
                        ->maximumLength(255)
                        ->saveValueCallback(static function (BBCodeBuilder $builder, IFormField $field) {
                            $builder->setClassName($field->getSaveValue() ?? '');
                        }),
                    ...$this->getButtonFormFields(),
                ]),
            FormContainer::create('attributesContainer')
                ->label('wcf.acp.bbcode.attributes')
                ->appendChildren([
                    BBCodeAttributesFormField::create()
                        ->saveValueCallback(
                            static function (BBCodeBuilder $builder, BBCodeAttributesFormField $field) {
                                $builder->setAttributes(\array_map(
                                    static fn(array $attribute) => [
                                        'attributeHtml' => $attribute['attributeHtml'],
                                        'validationPattern' => $attribute['validationPattern'],
                                        'required' => $attribute['required'] === 1,
                                        'useText' => $attribute['useText'] === 1,
                                    ],
                                    $field->getValue()
                                ));
                            }
                        )
                        ->loadValueCallback(static function (BBCode $object, IFormField $field) {
                            $field->value(BBCodeAttribute::getAttributesByBBCode($object));
                        }),
                ]),
        ]);
    }

    /**
     * Returns the form fields for the button in the editor toolbar.
     *
     * The values of the label and the icon are skipped by their dependencies
     * while the button is disabled, which preserves the previous values.
     *
     * @return list<IFormField>
     */
    protected function getButtonFormFields(): array
    {
        return [
            BooleanFormField::create('showButton')
                ->label('wcf.acp.bbcode.showButton')
                ->saveValueCallback(static function (BBCodeBuilder $builder, IFormField $field) {
                    $builder->setShowButton($field->getSaveValue() === 1);
                }),
            TextFormField::create('buttonLabel')
                ->label('wcf.acp.bbcode.buttonLabel')
                ->required()
                ->maximumLength(255)
                ->l10n()
                ->addDependency(
                    NonEmptyFormFieldDependency::create('showButton')
                        ->fieldId('showButton')
                )
                ->saveValueCallback(static function (BBCodeBuilder $builder, TextFormField $field) {
                    $builder->setButtonLabel($field->getL10nValues());
                })
                ->loadValueCallback(static function (BBCode $object, IFormField $field) {
                    $field->value($object->getL10nValues('buttonLabel'));
                }),
            RadioButtonFormField::create('iconType')
                ->label('wcf.acp.pip.bbcode.iconType')
                ->addClass('floated')
                ->phraseChoices([
                    'filePath' => 'wcf.acp.pip.bbcode.iconType.filePath',
                    'fontAwesome' => 'wcf.acp.pip.bbcode.iconType.fontAwesome',
                ])
                ->required()
                ->value('fontAwesome')
                ->addDependency(
                    NonEmptyFormFieldDependency::create('showButton')
                        ->fieldId('showButton')
                )
                ->loadValueCallback(static function (BBCode $object, IFormField $field) {
                    $field->value(self::usesIconPath($object) ? 'filePath' : 'fontAwesome');
                }),
            TextFormField::create('iconPath')
                ->label('wcf.acp.pip.bbcode.iconPath')
                ->description('wcf.acp.pip.bbcode.iconPath.description', ['path' => \WCF_DIR . 'icon/'])
                ->required()
                ->maximumLength(255)
                ->addValidator(new FormFieldValidator('fileExists', static function (TextFormField $field) {
                    if (!\is_file(\WCF_DIR . 'icon/' . $field->getValue())) {
                        $field->addValidationError(new FormFieldValidationError(
                            'fileDoesNotExist',
                            'wcf.acp.pip.bbcode.iconPath.error.fileDoesNotExist'
                        ));
                    }
                }))
                ->addDependency(
                    ValueFormFieldDependency::create('iconType')
                        ->fieldId('iconType')
                        ->values(['filePath'])
                )
                ->saveValueCallback(static function (BBCodeBuilder $builder, IFormField $field) {
                    $builder->setWysiwygIcon($field->getSaveValue());
                })
                ->loadValueCallback(static function (BBCode $object, IFormField $field) {
                    $field->value(self::usesIconPath($object) ? $object->wysiwygIcon : '');
                }),
            IconFormField::create('fontAwesomeIcon')
                ->label('wcf.acp.pip.bbcode.wysiwygIcon')
                ->required()
                ->addDependency(
                    ValueFormFieldDependency::create('iconType')
                        ->fieldId('iconType')
                        ->values(['fontAwesome'])
                )
                ->saveValueCallback(static function (BBCodeBuilder $builder, IFormField $field) {
                    $builder->setWysiwygIcon($field->getSaveValue());
                })
                ->loadValueCallback(static function (BBCode $object, IFormField $field) {
                    $field->value(self::usesIconPath($object) ? '' : $object->wysiwygIcon);
                }),
        ];
    }

    private static function usesIconPath(BBCode $bbcode): bool
    {
        return $bbcode->wysiwygIcon !== '' && !\str_contains($bbcode->wysiwygIcon, ';');
    }

    private function validateBBCodeTag(TextFormField $field): void
    {
        $bbcodeTag = \mb_strtolower($field->getValue());

        // `all` and `none` have a special meaning in the user group options.
        if (
            \preg_match('~^[a-z0-9]+$~D', $bbcodeTag) !== 1
            || $bbcodeTag === 'all'
            || $bbcodeTag === 'none'
        ) {
            $field->addValidationError(new FormFieldValidationError(
                'invalid',
                'wcf.acp.bbcode.bbcodeTag.error.invalid'
            ));

            return;
        }

        if ($bbcodeTag === $this->formObject?->bbcodeTag) {
            return;
        }

        if (!BBCode::getBBCodeByTag($bbcodeTag)->isNil()) {
            $field->addValidationError(new FormFieldValidationError(
                'inUse',
                'wcf.acp.bbcode.bbcodeTag.error.inUse'
            ));
        }
    }
}
