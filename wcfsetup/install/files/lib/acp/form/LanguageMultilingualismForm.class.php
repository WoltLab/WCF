<?php

namespace wcf\acp\form;

use wcf\data\language\LanguageEditor;
use wcf\form\AbstractForm;
use wcf\form\AbstractFormBuilderForm;
use wcf\system\cache\eager\LanguageCache;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\BooleanFormField;
use wcf\system\form\builder\field\dependency\NonEmptyFormFieldDependency;
use wcf\system\form\builder\field\MultipleSelectionFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\form\builder\IFormDocument;
use wcf\system\language\LanguageFactory;

/**
 * Shows the language multilingualism form.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractFormBuilderForm<null>
 */
final class LanguageMultilingualismForm extends AbstractFormBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.language.multilingualism';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.language.canManageLanguage'];

    /**
     * indicates that this page is only accessible to owners in enterprise mode
     */
    const BLACKLISTED_IN_ENTERPRISE_MODE = true;

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->formMode(IFormDocument::FORM_MODE_UPDATE);

        $contentLanguageIDs = LanguageFactory::getInstance()->getContentLanguageIDs();

        $this->form->appendChild(
            FormContainer::create('general')
                ->appendChildren([
                    BooleanFormField::create('enable')
                        ->label('wcf.acp.language.multilingualism.enable')
                        ->description('wcf.acp.language.multilingualism.enable.description')
                        ->value(\count($contentLanguageIDs) > 1),
                    MultipleSelectionFormField::create('languageIDs')
                        ->label('wcf.acp.language.multilingualism.languages')
                        ->choices(LanguageFactory::getInstance()->getLanguages())
                        ->value($this->withDefaultLanguage($contentLanguageIDs))
                        ->addDependency(
                            NonEmptyFormFieldDependency::create('enable')
                                ->fieldId('enable')
                        )
                        ->addValidator(new FormFieldValidator(
                            'minimumLanguages',
                            function (MultipleSelectionFormField $formField) {
                                if (\count($this->getSelectedLanguageIDs($formField)) < 2) {
                                    $formField->addValidationError(new FormFieldValidationError(
                                        'empty',
                                        'wcf.acp.language.multilingualism.languages.error.empty'
                                    ));
                                }
                            }
                        )),
                ])
        );
    }

    /**
     * @return list<int>
     */
    private function getSelectedLanguageIDs(MultipleSelectionFormField $formField): array
    {
        return $this->withDefaultLanguage(\array_map(\intval(...), $formField->getValue()));
    }

    /**
     * @param int[] $languageIDs
     * @return list<int>
     */
    private function withDefaultLanguage(array $languageIDs): array
    {
        return \array_values(\array_unique([
            LanguageFactory::getInstance()->getDefaultLanguageID(),
            ...$languageIDs,
        ]));
    }

    #[\Override]
    public function save(): void
    {
        AbstractForm::save();

        $languageIDs = [];
        if ($this->form->getFormField('enable')?->getValue() === true) {
            $formField = $this->form->getFormField('languageIDs');
            \assert($formField instanceof MultipleSelectionFormField);

            $languageIDs = $this->getSelectedLanguageIDs($formField);
            $formField->value($languageIDs);
        }

        LanguageEditor::enableMultilingualism($languageIDs);

        new LanguageCache()->rebuild();

        $this->saved();
    }

    #[\Override]
    public function saved(): void
    {
        AbstractForm::saved();

        // The form must not be rebuilt, `LanguageFactory` still returns the previous languages in this request.
        $this->form->showSuccessMessage();
    }
}
