<?php

namespace wcf\acp\form;

use wcf\data\style\Style;
use wcf\data\style\StyleEditor;
use wcf\form\AbstractForm;
use wcf\form\AbstractFormBuilderForm;
use wcf\http\Helper;
use wcf\system\form\builder\button\FormButton;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\BooleanFormField;

/**
 * Shows the style export form.
 *
 * @author      Alexander Ebert, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractFormBuilderForm<Style>
 */
final class StyleExportForm extends AbstractFormBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.style.list';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.style.canManageStyle'];

    #[\Override]
    public function readParameters(): void
    {
        parent::readParameters();

        $this->formObject = Helper::fetchObjectFromQueryParameter(Style::class);
    }

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $canExportTemplates = $this->formObject->templateGroupID !== null;

        $this->form->addDefaultButton(false);
        $this->form->addButton(
            FormButton::create('submitButton')
                ->label('wcf.acp.style.button.exportStyle')
                ->accessKey('s')
                ->submit()
                ->addClass('buttonPrimary')
        );

        $this->form->appendChildren([
            FormContainer::create('components')
                ->label('wcf.acp.style.exportStyle.components')
                ->description('wcf.acp.style.exportStyle.components.description', ['style' => $this->formObject])
                ->appendChild(
                    BooleanFormField::create('exportTemplates')
                        ->label('wcf.acp.style.exportTemplates')
                        ->value($canExportTemplates)
                        ->immutable(!$canExportTemplates)
                ),
            FormContainer::create('asPackage')
                ->label('wcf.acp.style.exportStyle.asPackage')
                ->description('wcf.acp.style.exportStyle.asPackage.description', ['style' => $this->formObject])
                ->available($this->formObject->packageName !== '')
                ->appendChild(
                    BooleanFormField::create('exportAsPackage')
                        ->label('wcf.acp.style.exportAsPackage')
                ),
        ]);
    }

    #[\Override]
    public function save(): void
    {
        AbstractForm::save();

        $exportTemplates = $this->form->getFormField('exportTemplates')->getValue() === true;
        $exportAsPackage = $this->form->getFormField('exportAsPackage')->getValue() === true;

        if ($exportAsPackage) {
            $filename = $this->formObject->packageName . '.tar.gz';
        } else {
            $filename = $this->getSanitizedStyleName() . '-style.tgz';
        }

        \header('Content-Type: application/gzip');
        \header('Content-Disposition: attachment; filename="' . $filename . '"');

        new StyleEditor($this->formObject)->export(
            $exportTemplates,
            true,
            $exportAsPackage ? $this->formObject->packageName : ''
        );

        // The parent method would rebuild the form, which is never shown again.
        AbstractForm::saved();

        exit;
    }

    private function getSanitizedStyleName(): string
    {
        return \str_replace(' ', '-', \preg_replace(
            '/[^a-z0-9 _-]/',
            '',
            \mb_strtolower($this->formObject->styleName)
        ));
    }
}
