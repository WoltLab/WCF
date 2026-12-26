<?php

namespace wcf\acp\form;

use wcf\data\language\Language;
use wcf\data\language\LanguageEditor;
use wcf\data\package\Package;
use wcf\data\package\PackageCache;
use wcf\form\AbstractForm;
use wcf\form\AbstractFormBuilderForm;
use wcf\system\exception\IllegalLinkException;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\BooleanFormField;
use wcf\system\form\builder\field\SelectFormField;
use wcf\system\language\LanguageFactory;
use wcf\system\WCF;

/**
 * Shows the language export form.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractFormBuilderForm<null>
 */
final class LanguageExportForm extends AbstractFormBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.language.list';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.language.canManageLanguage'];

    private ?Language $preselectedLanguage = null;

    #[\Override]
    public function readParameters(): void
    {
        parent::readParameters();

        if (isset($_GET['id'])) {
            $this->preselectedLanguage = LanguageFactory::getInstance()->getLanguage((int)$_GET['id']);
            if ($this->preselectedLanguage === null) {
                throw new IllegalLinkException();
            }
        }
    }

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->appendChild(
            FormContainer::create('general')
                ->appendChildren([
                    SelectFormField::create('languageID')
                        ->label('wcf.user.language')
                        ->choices(LanguageFactory::getInstance()->getLanguages())
                        ->value(
                            $this->preselectedLanguage->languageID
                                ?? LanguageFactory::getInstance()->getDefaultLanguageID()
                        )
                        ->required(),
                    SelectFormField::create('packageID')
                        ->label('wcf.acp.language.export.package')
                        ->description('wcf.acp.language.export.package.description')
                        ->choices($this->getPackageChoices())
                        ->required(),
                    BooleanFormField::create('exportCustomValues')
                        ->label('wcf.acp.language.export.customValues'),
                ])
        );
    }

    /**
     * @return array<int, string>
     */
    private function getPackageChoices(): array
    {
        $packages = PackageCache::getInstance()->getPackages();
        $collator = new \Collator(WCF::getLanguage()->getLocale());
        \uasort(
            $packages,
            static fn(Package $a, Package $b) => $collator->compare($a->getName(), $b->getName())
        );

        return \array_map(
            static fn(Package $package) => \sprintf('%s (%s)', $package->getName(), $package->package),
            $packages
        );
    }

    #[\Override]
    public function save(): void
    {
        AbstractForm::save();

        $language = LanguageFactory::getInstance()->getLanguage(
            (int)$this->form->getFormField('languageID')->getValue()
        );
        \assert($language !== null);

        $package = PackageCache::getInstance()->getPackage(
            (int)$this->form->getFormField('packageID')->getValue()
        );
        \assert($package !== null);

        \header('Content-Type: text/xml; charset=UTF-8');
        \header(\sprintf(
            'Content-Disposition: attachment; filename="%s_%s.xml"',
            $package->package,
            $language->languageCode
        ));

        new LanguageEditor($language)->export(
            $package->packageID,
            $this->form->getFormField('exportCustomValues')->getValue() === true
        );

        // The parent method would rebuild the form, which is never shown again.
        AbstractForm::saved();

        exit;
    }
}
