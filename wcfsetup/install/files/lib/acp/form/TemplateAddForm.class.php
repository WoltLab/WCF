<?php

namespace wcf\acp\form;

use wcf\command\template\CreateTemplate;
use wcf\command\template\UpdateTemplate;
use wcf\data\DatabaseObjectBuilder;
use wcf\data\template\group\TemplateGroup;
use wcf\data\template\group\TemplateGroupNodeTree;
use wcf\data\template\Template;
use wcf\data\template\TemplateBuilder;
use wcf\form\AbstractDatabaseObjectBuilderForm;
use wcf\system\cache\builder\TemplateGroupCacheBuilder;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\exception\IllegalLinkException;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\HiddenFormField;
use wcf\system\form\builder\field\SelectFormField;
use wcf\system\form\builder\field\SourceCodeFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\template\TemplateEngine;
use wcf\system\WCF;

/**
 * Shows the form for adding new templates.
 *
 * @author  Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractDatabaseObjectBuilderForm<Template, TemplateBuilder>
 */
class TemplateAddForm extends AbstractDatabaseObjectBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.template.add';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.template.canManageTemplate'];

    public string $objectEditLinkController = TemplateEditForm::class;

    /**
     * id of copied template
     * @var int
     */
    public int $copy = 0;

    /**
     * copied template object
     * @var Template
     */
    public Template $copiedTemplate;

    #[\Override]
    protected function getDatabaseObjectBuilder(): TemplateBuilder
    {
        if ($this->formObject !== null) {
            return TemplateBuilder::forUpdate($this->formObject);
        }

        return TemplateBuilder::forCreate()
            ->setPackageID(\PACKAGE_ID);
    }

    #[\Override]
    protected function getCommand(DatabaseObjectBuilder $builder): callable
    {
        if ($this->formObject !== null) {
            return new UpdateTemplate($builder);
        }

        return new CreateTemplate($builder);
    }

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $specialTemplateGroups = $this->getSpecialTemplateGroups();
        $fixedTemplateGroup = $this->getFixedTemplateGroup();

        $templateGroupFormField = SelectFormField::create('templateGroupID')
            ->label('wcf.acp.template.group')
            ->required()
            ->saveValueCallback(static function (TemplateBuilder $builder, SelectFormField $field) {
                $builder->setTemplateGroup(new TemplateGroup((int)$field->getSaveValue()));
            });

        $templateNameFormField = TextFormField::create('templateName')
            ->required()
            ->label('wcf.global.name')
            ->maximumLength(191)
            ->saveValueCallback(function (TemplateBuilder $builder, TextFormField $field) {
                $builder->setTemplateName($field->getSaveValue());

                if (!$builder->isUpdate()) {
                    $builder->setApplication($this->getTemplateApplication($field->getSaveValue()));
                }
            })
            ->addValidator(
                new FormFieldValidator('fileName', function (TextFormField $formField) {
                    $tplName = $formField->getSaveValue();
                    if (!\preg_match('/^[a-z0-9_\-]+$/i', $tplName)) {
                        $formField->addValidationError(
                            new FormFieldValidationError('invalid', 'wcf.acp.template.name.error.invalid')
                        );
                    }
                })
            )
            ->addValidator(
                new FormFieldValidator('systemCritical', static function (TextFormField $formField) {
                    if (Template::isSystemCritical($formField->getSaveValue())) {
                        $formField->addValidationError(
                            new FormFieldValidationError(
                                'systemCritical',
                                'wcf.acp.template.name.error.systemCritical'
                            )
                        );
                    }
                })
            );

        if ($fixedTemplateGroup !== null) {
            $templateGroupFormField
                ->choices([$fixedTemplateGroup->templateGroupID => $fixedTemplateGroup->getTitle()])
                ->immutable()
                ->value($fixedTemplateGroup->templateGroupID);

            $templateNameFormField->immutable();
            if (isset($this->copiedTemplate)) {
                // Immutable fields are not read from the request.
                $templateNameFormField->value($this->copiedTemplate->templateName);
            }
        } else {
            $templateGroupFormField->choices(
                new TemplateGroupNodeTree(0, \array_keys($specialTemplateGroups)),
                true
            );

            $templateNameFormField->addValidator(
                new FormFieldValidator('reservedPrefix', function (TextFormField $formField) {
                    if ($this->getRequiredTemplateGroup($formField->getSaveValue()) !== null) {
                        $formField->addValidationError(
                            new FormFieldValidationError(
                                'reservedPrefix',
                                'wcf.acp.template.name.error.reservedPrefix'
                            )
                        );
                    }
                })
            );
        }

        $templateNameFormField->addValidator(
            new FormFieldValidator('unique', function (TextFormField $formField) {
                $templateGroupIDFormField = $formField->getDocument()->getFormField('templateGroupID');
                $conditionBuilder = new PreparedStatementConditionBuilder();
                $conditionBuilder->add('templateName = ?', [$formField->getSaveValue()]);
                $conditionBuilder->add('templateGroupID = ?', [
                    $templateGroupIDFormField->getSaveValue()
                ]);
                $conditionBuilder->add('application = ?', [
                    $this->getTemplateApplication($formField->getSaveValue()),
                ]);

                if ($this->formObject !== null) {
                    $conditionBuilder->add('templateID <> ?', [$this->formObject->templateID]);
                }

                $sql = "SELECT  COUNT(*)
                        FROM    wcf1_template
                        " . $conditionBuilder;
                $statement = WCF::getDB()->prepare($sql);
                $statement->execute($conditionBuilder->getParameters());

                if ($statement->fetchSingleColumn() > 0) {
                    $formField->addValidationError(
                        new FormFieldValidationError(
                            'notUnique',
                            'wcf.acp.template.name.error.notUnique'
                        )
                    );
                }
            })
        );

        $this->form->appendChildren([
            FormContainer::create('general')
                ->appendChildren([
                    $templateGroupFormField,
                    $templateNameFormField,
                ]),
            FormContainer::create('source')
                ->label('wcf.acp.template.source')
                ->appendChildren([
                    SourceCodeFormField::create('templateSource')
                        ->language('smarty')
                        ->label('wcf.acp.template.source')
                        ->saveValueCallback(static function (TemplateBuilder $builder, SourceCodeFormField $field) {
                            $builder->setSource($field->getSaveValue() ?? '');
                        })
                        ->loadValueCallback(static function (Template $object, SourceCodeFormField $field) {
                            $field->value($object->getSource());
                        }),
                ]),
            HiddenFormField::create('copy')
                ->value($this->copy),
        ]);
    }

    #[\Override]
    public function readParameters()
    {
        parent::readParameters();
        $copy = (int)($_REQUEST['copy'] ?? 0);
        if ($copy !== 0) {
            $this->copy = $copy;
            $this->copiedTemplate = new Template($this->copy);
            if ($this->copiedTemplate->isNil() || !$this->copiedTemplate->canCopy()) {
                throw new IllegalLinkException();
            }
        }
    }

    #[\Override]
    public function readData(): void
    {
        parent::readData();

        if ($_POST === [] && isset($this->copiedTemplate)) {
            $templateSource = $this->form->getFormField('templateSource');
            $templateSource->value($this->copiedTemplate->getSource());

            $templateName = $this->form->getFormField('templateName');
            $templateName->value($this->copiedTemplate->templateName);
        }
    }

    #[\Override]
    public function validate(): void
    {
        // An unavailable selection is skipped entirely, which would save the
        // template without a template group, shadowing the default template.
        if (!$this->hasTemplateGroups()) {
            throw new IllegalLinkException();
        }

        parent::validate();
    }

    #[\Override]
    public function assignVariables()
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'hasTemplateGroups' => $this->hasTemplateGroups(),
        ]);
    }

    /**
     * Returns the abbreviation of the application that the template with the
     * given name belongs to.
     */
    private function getTemplateApplication(string $templateName): string
    {
        if ($this->formObject !== null) {
            return $this->formObject->application;
        }

        if (isset($this->copiedTemplate)) {
            return $this->copiedTemplate->application;
        }

        $sql = "SELECT      application
                FROM        wcf1_template
                WHERE       templateName = ?
                        AND templateGroupID IS NULL
                ORDER BY    templateID";
        $statement = WCF::getDB()->prepare($sql, 1);
        $statement->execute([$templateName]);
        $application = $statement->fetchSingleColumn();

        return $application !== false ? $application : 'wcf';
    }

    private function hasTemplateGroups(): bool
    {
        return $this->form->getFormField('templateGroupID')->isAvailable();
    }

    /**
     * Returns the template group that the template is bound to, or `null` if
     * any regular template group may be selected.
     */
    private function getFixedTemplateGroup(): ?TemplateGroup
    {
        if (isset($this->copiedTemplate)) {
            return $this->getRequiredTemplateGroup($this->copiedTemplate->templateName);
        }

        if ($this->formObject instanceof Template) {
            return $this->getSpecialTemplateGroups()[$this->formObject->templateGroupID] ?? null;
        }

        return null;
    }

    /**
     * Returns the special template group that templates with the given name
     * must be placed in, or `null` for regular templates.
     */
    private function getRequiredTemplateGroup(string $templateName): ?TemplateGroup
    {
        $folderName = match (true) {
            \str_starts_with($templateName, 'email_') => '_wcf_email/',
            TemplateEngine::isSharedTemplate($templateName) => '_wcf_shared/',
            default => null,
        };

        if ($folderName === null) {
            return null;
        }

        return \array_find(
            $this->getSpecialTemplateGroups(),
            static fn(TemplateGroup $templateGroup) => $templateGroup->templateGroupFolderName === $folderName
        );
    }

    /**
     * @return array<int, TemplateGroup>
     */
    private function getSpecialTemplateGroups(): array
    {
        return \array_filter(
            TemplateGroupCacheBuilder::getInstance()->getData(),
            static fn(TemplateGroup $templateGroup) => $templateGroup->isImmutable()
        );
    }
}
