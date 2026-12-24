<?php

namespace wcf\acp\form;

use wcf\command\smiley\CreateSmiley;
use wcf\command\smiley\UpdateSmiley;
use wcf\data\DatabaseObjectBuilder;
use wcf\data\smiley\category\SmileyCategory;
use wcf\data\smiley\Smiley;
use wcf\data\smiley\SmileyBuilder;
use wcf\data\smiley\SmileyCache;
use wcf\data\smiley\SmileyList;
use wcf\form\AbstractDatabaseObjectBuilderForm;
use wcf\system\file\upload\UploadFile;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\IFormField;
use wcf\system\form\builder\field\IntegerFormField;
use wcf\system\form\builder\field\MultilineTextFormField;
use wcf\system\form\builder\field\SelectFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\TitleFormField;
use wcf\system\form\builder\field\UploadFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\util\FileUtil;
use wcf\util\StringUtil;

/**
 * Shows the smiley add form.
 *
 * @author      Tim Duesterhus, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractDatabaseObjectBuilderForm<Smiley, SmileyBuilder>
 */
class SmileyAddForm extends AbstractDatabaseObjectBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.smiley.add';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.content.smiley.canManageSmiley'];

    /**
     * @inheritDoc
     */
    public $neededModules = ['MODULE_SMILEY'];

    /**
     * @inheritDoc
     */
    public string $objectEditLinkController = SmileyEditForm::class;

    #[\Override]
    protected function getDatabaseObjectBuilder(): SmileyBuilder
    {
        if ($this->formObject !== null) {
            return SmileyBuilder::forUpdate($this->formObject);
        }

        return SmileyBuilder::forCreate()
            ->setPackageID(1);
    }

    #[\Override]
    protected function getCommand(DatabaseObjectBuilder $builder): callable
    {
        if ($this->formObject !== null) {
            return new UpdateSmiley($builder);
        }

        return new CreateSmiley($builder);
    }

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->appendChildren([
            FormContainer::create('generalSection')
                ->appendChildren([
                    TitleFormField::create('smileyTitle')
                        ->required()
                        ->autoFocus()
                        ->maximumLength(255)
                        ->l10n()
                        ->saveValueCallback(static function (SmileyBuilder $builder, TitleFormField $field) {
                            $builder->setSmileyTitle($field->getL10nValues());
                        })
                        ->loadValueCallback(static function (Smiley $object, IFormField $field) {
                            $field->value($object->getL10nValues('smileyTitle'));
                        }),
                    SelectFormField::create('categoryID')
                        ->label('wcf.global.category')
                        ->choices(\array_map(
                            static fn(SmileyCategory $category) => $category->getTitle(),
                            SmileyCache::getInstance()->getCategories()
                        ))
                        ->defaultValue(0)
                        ->saveValueCallback(static function (SmileyBuilder $builder, IFormField $field) {
                            $categoryID = (int)$field->getSaveValue();
                            $builder->setCategoryID($categoryID !== 0 ? $categoryID : null);
                        })
                        ->loadValueCallback(static function (Smiley $object, IFormField $field) {
                            $field->value($object->categoryID ?? 0);
                        }),
                    TextFormField::create('smileyCode')
                        ->label('wcf.acp.smiley.smileyCode')
                        ->required()
                        ->maximumLength(191)
                        ->addFieldClass('medium')
                        ->addValidator(new FormFieldValidator('uniqueness', $this->validateSmileyCode(...)))
                        ->saveValueCallback(static function (SmileyBuilder $builder, IFormField $field) {
                            $builder->setSmileyCode($field->getSaveValue());
                        })
                        ->loadValueCallback(static function (Smiley $object, IFormField $field) {
                            $field->value($object->smileyCode);
                        }),
                    MultilineTextFormField::create('aliases')
                        ->label('wcf.acp.smiley.aliases')
                        ->rows(10)
                        ->addValidator(new FormFieldValidator('uniqueness', $this->validateAliases(...)))
                        ->saveValueCallback(static function (SmileyBuilder $builder, MultilineTextFormField $field) {
                            $builder->setAliases(self::getAliases($field));
                        })
                        ->loadValueCallback(static function (Smiley $object, IFormField $field) {
                            $field->value($object->aliases);
                        }),
                    TextFormField::create('emoji')
                        ->label('wcf.acp.smiley.emoji')
                        ->description('wcf.acp.smiley.emoji.description')
                        ->maximumLength(64)
                        ->addFieldClass('short')
                        ->saveValueCallback(static function (SmileyBuilder $builder, IFormField $field) {
                            $builder->setEmoji($field->getSaveValue() ?? '');
                        })
                        ->loadValueCallback(static function (Smiley $object, IFormField $field) {
                            $field->value($object->emoji);
                        }),
                    IntegerFormField::create('showOrder')
                        ->label('wcf.global.showOrder')
                        ->minimum(0)
                        ->value(0)
                        ->saveValueCallback(static function (SmileyBuilder $builder, IFormField $field) {
                            $builder->setShowOrder((int)$field->getSaveValue());
                        })
                        ->loadValueCallback(static function (Smiley $object, IFormField $field) {
                            $field->value($object->showOrder);
                        }),
                ]),
            FormContainer::create('smileyFileSection')
                ->label('wcf.acp.smiley.smileyFile')
                ->appendChildren([
                    $this->createUploadFormField('fileUpload')
                        ->saveValueCallback(static function (SmileyBuilder $builder, UploadFormField $field) {
                            $file = self::getUploadedFile($field);
                            if ($file !== null) {
                                $builder->setImageFile($file->getLocation(), $file->getFilenameExtension());
                            }
                        }),
                    $this->createPathFormField('smileyPath')
                        ->addValidator(new FormFieldValidator('requiredWithoutUpload', $this->validateSmileyPath(...)))
                        ->saveValueCallback(static function (SmileyBuilder $builder, TextFormField $field) {
                            $builder->setSmileyPath(self::getPath($field));
                        })
                        ->loadValueCallback(static function (Smiley $object, IFormField $field) {
                            $field->value($object->smileyPath);
                        }),
                ]),
            FormContainer::create('smileyFile2xSection')
                ->label('wcf.acp.smiley.smileyFile2x')
                ->description('wcf.acp.smiley.smileyFile2x.description')
                ->appendChildren([
                    $this->createUploadFormField('fileUpload2x')
                        ->saveValueCallback(static function (SmileyBuilder $builder, UploadFormField $field) {
                            $file = self::getUploadedFile($field);
                            if ($file !== null) {
                                $builder->setImageFile2x($file->getLocation(), $file->getFilenameExtension());
                            }
                        }),
                    $this->createPathFormField('smileyPath2x')
                        ->addValidator(new FormFieldValidator('fileExists', $this->validateSmileyPath2x(...)))
                        ->saveValueCallback(static function (SmileyBuilder $builder, TextFormField $field) {
                            $builder->setSmileyPath2x(self::getPath($field));
                        })
                        ->loadValueCallback(static function (Smiley $object, IFormField $field) {
                            $field->value($object->smileyPath2x);
                        }),
                ]),
        ]);
    }

    private function createUploadFormField(string $id): UploadFormField
    {
        return UploadFormField::create($id)
            ->label('wcf.acp.smiley.fileUpload')
            ->description('wcf.acp.smiley.fileUpload.description')
            ->maximum(1)
            ->imageOnly()
            ->setAllowedFileExtensions(['gif', 'jpg', 'jpeg', 'png', 'webp'])
            // The existing image is represented by the path only.
            ->loadValueCallback(static function (Smiley $object, IFormField $field) {});
    }

    private function createPathFormField(string $id): TextFormField
    {
        return TextFormField::create($id)
            ->label('wcf.acp.smiley.smileyPath')
            ->description('wcf.acp.smiley.smileyPath.description')
            ->maximumLength(255);
    }

    private function validateSmileyCode(TextFormField $field): void
    {
        if (\in_array(\mb_strtolower($field->getValue()), $this->getExistingSmileyCodes(), true)) {
            $field->addValidationError(new FormFieldValidationError(
                'notUnique',
                'wcf.acp.smiley.smileyCode.error.notUnique'
            ));
        }
    }

    private function validateAliases(MultilineTextFormField $field): void
    {
        $aliases = \array_map(\mb_strtolower(...), self::getAliases($field));
        if (\array_intersect($aliases, $this->getExistingSmileyCodes()) !== []) {
            $field->addValidationError(new FormFieldValidationError(
                'notUnique',
                'wcf.acp.smiley.aliases.error.notUnique'
            ));
        }
    }

    private function validateSmileyPath(TextFormField $field): void
    {
        if ($this->hasUploadedFile('fileUpload')) {
            return;
        }

        if (self::getPath($field) === '') {
            $field->addValidationError(new FormFieldValidationError('empty'));

            return;
        }

        $this->validatePath($field);
    }

    private function validateSmileyPath2x(TextFormField $field): void
    {
        if ($this->hasUploadedFile('fileUpload2x') || self::getPath($field) === '') {
            return;
        }

        $this->validatePath($field);
    }

    private function validatePath(TextFormField $field): void
    {
        if (!\is_file(\WCF_DIR . self::getPath($field))) {
            $field->addValidationError(new FormFieldValidationError(
                'notFound',
                'wcf.acp.smiley.smileyPath.error.notFound'
            ));
        }
    }

    /**
     * Returns the lowercased codes and aliases of all other smilies.
     *
     * @return list<string>
     */
    private function getExistingSmileyCodes(): array
    {
        $smileyList = new SmileyList();
        if ($this->formObject !== null) {
            $smileyList->getConditionBuilder()->add('smileyID <> ?', [$this->formObject->smileyID]);
        }
        $smileyList->readObjects();

        $smileyCodes = [];
        foreach ($smileyList as $smiley) {
            $smileyCodes[] = \mb_strtolower($smiley->smileyCode);
            foreach ($smiley->getAliases() as $alias) {
                $smileyCodes[] = \mb_strtolower($alias);
            }
        }

        return $smileyCodes;
    }

    private function hasUploadedFile(string $fieldId): bool
    {
        $field = $this->form->getFormField($fieldId);
        \assert($field instanceof UploadFormField);

        return self::getUploadedFile($field) !== null;
    }

    private static function getUploadedFile(UploadFormField $field): ?UploadFile
    {
        return \array_values($field->getValue())[0] ?? null;
    }

    private static function getPath(TextFormField $field): string
    {
        return FileUtil::removeLeadingSlash($field->getValue() ?? '');
    }

    /**
     * @return list<string>
     */
    private static function getAliases(MultilineTextFormField $field): array
    {
        $aliases = \array_map(
            StringUtil::trim(...),
            \explode("\n", StringUtil::unifyNewlines($field->getValue() ?? ''))
        );

        return \array_values(\array_filter($aliases, static fn(string $alias) => $alias !== ''));
    }
}
