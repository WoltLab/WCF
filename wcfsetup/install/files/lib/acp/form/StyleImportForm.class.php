<?php

namespace wcf\acp\form;

use Laminas\Diactoros\Response\RedirectResponse;
use wcf\data\style\StyleEditor;
use wcf\form\AbstractForm;
use wcf\form\AbstractFormBuilderForm;
use wcf\system\cache\eager\StyleCache;
use wcf\system\exception\SystemException;
use wcf\system\exception\UserInputException;
use wcf\system\file\upload\UploadFile;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\UploadFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\package\PackageArchive;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;
use wcf\util\FileUtil;

/**
 * Shows the style import form.
 *
 * @author      Alexander Ebert, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractFormBuilderForm<null>
 */
final class StyleImportForm extends AbstractFormBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.style.import';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.style.canManageStyle'];

    public ?StyleEditor $style = null;

    private bool $isStylePackage = false;

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->appendChild(
            FormContainer::create('sourceContainer')
                ->label('wcf.acp.style.import.source')
                ->appendChild(
                    UploadFormField::create('source')
                        ->label('wcf.acp.style.import.source.upload')
                        ->description('wcf.acp.style.import.source.upload.description')
                        ->required()
                        ->maximum(1)
                        ->addValidator(new FormFieldValidator(
                            'sourceValidator',
                            $this->validateSource(...)
                        ))
                )
        );
    }

    private function validateSource(UploadFormField $formField): void
    {
        $file = $this->getUploadedFile($formField);
        if ($file === null) {
            return;
        }

        $archive = $this->openPackageArchive($file);
        if ($archive !== null) {
            if (!$this->canInstallPackage()) {
                $formField->addValidationError(new FormFieldValidationError(
                    'isPackageNoPermission',
                    'wcf.acp.style.import.source.error.isPackageNoPermission'
                ));

                return;
            }

            if ($this->containsStyle($archive)) {
                $this->isStylePackage = true;

                return;
            }
        }

        try {
            StyleEditor::getStyleData($file->getLocation());
        } catch (\Exception) {
            $this->addImportFailedError($formField);
        }
    }

    private function getUploadedFile(UploadFormField $formField): ?UploadFile
    {
        return \array_values($formField->getValue())[0] ?? null;
    }

    /**
     * Returns `null` if the uploaded file is not a package.
     */
    private function openPackageArchive(UploadFile $file): ?PackageArchive
    {
        try {
            $archive = new PackageArchive($file->getLocation());
            $archive->openArchive();

            return $archive;
        } catch (SystemException) {
            return null;
        }
    }

    private function canInstallPackage(): bool
    {
        if (!WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage')) {
            return false;
        }

        return \ENABLE_ENTERPRISE_MODE === 0 || WCF::getUser()->hasOwnerAccess();
    }

    private function containsStyle(PackageArchive $archive): bool
    {
        if ($archive->getPackageInfo('isApplication') === 1) {
            return false;
        }

        return \in_array('style', \array_column($archive->getInstallInstructions(), 'pip'), true);
    }

    private function addImportFailedError(UploadFormField $formField): void
    {
        $formField->addValidationError(new FormFieldValidationError(
            'importFailed',
            'wcf.acp.style.import.source.error.importFailed'
        ));
    }

    #[\Override]
    public function save(): void
    {
        AbstractForm::save();

        $formField = $this->form->getFormField('source');
        \assert($formField instanceof UploadFormField);
        $file = $this->getUploadedFile($formField);
        \assert($file !== null);

        if ($this->isStylePackage) {
            $this->startPackageInstallation($file);

            return;
        }

        try {
            $this->style = StyleEditor::import($file->getLocation());
        } catch (\Exception $e) {
            // The validation does not cover the nested archives.
            \wcf\functions\exception\logThrowable($e);

            $this->addImportFailedError($formField);

            throw new UserInputException('source', 'importFailed');
        }

        new StyleCache()->rebuild();

        @\unlink($file->getLocation());

        $this->saved();
    }

    private function startPackageInstallation(UploadFile $file): void
    {
        $filename = FileUtil::getTemporaryFilename(
            'package_',
            \preg_replace('!^.*(?=\.(?:tar\.gz|tgz|tar)$)!i', '', \basename($file->getFilename()))
        );
        \rename($file->getLocation(), $filename);

        WCF::getSession()->register('stylePackageImportLocation', $filename);

        $this->setPsr7Response(new RedirectResponse(
            LinkHandler::getInstance()->getControllerLink(PackageStartInstallForm::class, [
                'action' => 'install',
            ]),
            303
        ));
    }
}
