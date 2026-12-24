<?php

namespace wcf\acp\form;

use wcf\command\bbcode\media\provider\CreateBBCodeMediaProvider;
use wcf\command\bbcode\media\provider\UpdateBBCodeMediaProvider;
use wcf\data\bbcode\media\provider\BBCodeMediaProvider;
use wcf\data\bbcode\media\provider\BBCodeMediaProviderBuilder;
use wcf\data\DatabaseObjectBuilder;
use wcf\form\AbstractDatabaseObjectBuilderForm;
use wcf\system\bbcode\media\provider\IBBCodeMediaProvider;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\BooleanFormField;
use wcf\system\form\builder\field\ClassNameFormField;
use wcf\system\form\builder\field\IFormField;
use wcf\system\form\builder\field\MultilineTextFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\Regex;
use wcf\util\StringUtil;

/**
 * Shows the BBCode media provider add form.
 *
 * @author      Olaf Braun, Tim Duesterhus
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractDatabaseObjectBuilderForm<BBCodeMediaProvider, BBCodeMediaProviderBuilder>
 */
class BBCodeMediaProviderAddForm extends AbstractDatabaseObjectBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.bbcode.mediaProvider.add';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.content.bbcode.canManageBBCode'];

    /**
     * @inheritDoc
     */
    public $templateName = 'bbcodeMediaProviderAdd';

    public string $objectEditLinkController = BBCodeMediaProviderEditForm::class;

    #[\Override]
    protected function getDatabaseObjectBuilder(): BBCodeMediaProviderBuilder
    {
        if ($this->formObject !== null) {
            return BBCodeMediaProviderBuilder::forUpdate($this->formObject);
        }

        return BBCodeMediaProviderBuilder::forCreate()
            ->setPackageID(\PACKAGE_ID);
    }

    #[\Override]
    protected function getCommand(DatabaseObjectBuilder $builder): callable
    {
        if ($this->formObject !== null) {
            return new UpdateBBCodeMediaProvider($builder);
        }

        return new CreateBBCodeMediaProvider($builder);
    }

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->appendChildren([
            FormContainer::create('general')
                ->appendChildren([
                    TextFormField::create('title')
                        ->label('wcf.acp.bbcode.mediaProvider.title')
                        ->required()
                        ->maximumLength(255)
                        ->saveValueCallback(static function (BBCodeMediaProviderBuilder $builder, IFormField $field) {
                            $builder->setTitle($field->getSaveValue());
                        })
                        ->loadValueCallback(static function (BBCodeMediaProvider $object, IFormField $field) {
                            $field->value($object->title);
                        }),
                    BooleanFormField::create('isDisabled')
                        ->label('wcf.global.button.disable')
                        ->saveValueCallback(static function (BBCodeMediaProviderBuilder $builder, IFormField $field) {
                            $builder->setIsDisabled($field->getSaveValue() === 1);
                        })
                        ->loadValueCallback(static function (BBCodeMediaProvider $object, IFormField $field) {
                            $field->value($object->isDisabled);
                        }),
                    MultilineTextFormField::create('regex')
                        ->label('wcf.acp.bbcode.mediaProvider.regex')
                        ->description('wcf.acp.bbcode.mediaProvider.regex.description')
                        ->required()
                        ->saveValueCallback(static function (BBCodeMediaProviderBuilder $builder, IFormField $field) {
                            $builder->setRegex($field->getSaveValue());
                        })
                        ->loadValueCallback(static function (BBCodeMediaProvider $object, IFormField $field) {
                            $field->value($object->regex);
                        })
                        ->addValidator(
                            new FormFieldValidator('regexValidator', function (MultilineTextFormField $formField) {
                                $lines = \explode("\n", StringUtil::unifyNewlines($formField->getValue()));

                                foreach ($lines as $line) {
                                    if (!Regex::compile($line)->isValid()) {
                                        $formField->addValidationError(
                                            new FormFieldValidationError(
                                                'invalid',
                                                'wcf.acp.bbcode.mediaProvider.regex.error.invalid'
                                            )
                                        );
                                    }
                                }
                            })
                        ),
                    MultilineTextFormField::create('html')
                        ->label('wcf.acp.bbcode.mediaProvider.html')
                        ->description('wcf.acp.bbcode.mediaProvider.html.description')
                        ->saveValueCallback(static function (BBCodeMediaProviderBuilder $builder, IFormField $field) {
                            $builder->setHtml($field->getSaveValue() ?? '');
                        })
                        ->loadValueCallback(static function (BBCodeMediaProvider $object, IFormField $field) {
                            $field->value($object->html);
                        })
                        ->addValidator(
                            new FormFieldValidator('emptyValidator', function (MultilineTextFormField $formField) {
                                $classNameFormField = $formField->getDocument()->getFormField('className');

                                if (
                                    (string)$formField->getValue() === ''
                                    && (string)$classNameFormField->getValue() === ''
                                ) {
                                    $formField->addValidationError(
                                        new FormFieldValidationError('empty')
                                    );
                                }
                            })
                        ),
                    ClassNameFormField::create('className')
                        ->label('wcf.acp.bbcode.mediaProvider.className')
                        ->implementedInterface(IBBCodeMediaProvider::class)
                        ->saveValueCallback(static function (BBCodeMediaProviderBuilder $builder, IFormField $field) {
                            $builder->setClassName($field->getSaveValue() ?? '');
                        })
                        ->loadValueCallback(static function (BBCodeMediaProvider $object, IFormField $field) {
                            $field->value($object->className);
                        }),
                ]),
        ]);
    }
}
