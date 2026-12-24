<?php

namespace wcf\acp\form;

use Laminas\Diactoros\Uri;
use wcf\command\package\update\server\CreatePackageUpdateServer;
use wcf\command\package\update\server\UpdatePackageUpdateServer;
use wcf\data\DatabaseObjectBuilder;
use wcf\data\package\update\server\PackageUpdateServer;
use wcf\data\package\update\server\PackageUpdateServerBuilder;
use wcf\data\package\update\server\PackageUpdateServerList;
use wcf\form\AbstractDatabaseObjectBuilderForm;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\BooleanFormField;
use wcf\system\form\builder\field\IFormField;
use wcf\system\form\builder\field\PasswordFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\UrlFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;

/**
 * Shows the server add form.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractDatabaseObjectBuilderForm<PackageUpdateServer, PackageUpdateServerBuilder>
 */
class PackageUpdateServerAddForm extends AbstractDatabaseObjectBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.package.server.add';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.configuration.package.canEditServer'];

    public string $objectEditLinkController = PackageUpdateServerEditForm::class;

    #[\Override]
    protected function getDatabaseObjectBuilder(): PackageUpdateServerBuilder
    {
        if ($this->formObject !== null) {
            return PackageUpdateServerBuilder::forUpdate($this->formObject);
        }

        return PackageUpdateServerBuilder::forCreate();
    }

    #[\Override]
    protected function getCommand(DatabaseObjectBuilder $builder): callable
    {
        if ($this->formObject !== null) {
            return new UpdatePackageUpdateServer($builder);
        }

        return new CreatePackageUpdateServer($builder);
    }

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->appendChildren([
            FormContainer::create('data')
                ->appendChildren([
                    UrlFormField::create('serverURL')
                        ->label('wcf.acp.updateServer.serverURL')
                        ->required()
                        ->autoFocus()
                        ->maximumLength(255)
                        ->saveValueCallback(static function (PackageUpdateServerBuilder $builder, UrlFormField $field) {
                            // The server URL cannot be modified.
                            if ($field->isImmutable()) {
                                return;
                            }

                            // This ensures that the URL is well-formed.
                            $builder->setServerURL((string)new Uri($field->getSaveValue()));
                        })
                        ->loadValueCallback(static function (PackageUpdateServer $object, IFormField $field) {
                            $field->value($object->serverURL);
                        })
                        ->addValidator(
                            new FormFieldValidator('serverUrlValidator', function (UrlFormField $formField) {
                                try {
                                    $url = new Uri($formField->getValue());

                                    if ($url->getHost() === '') {
                                        $formField->addValidationError(
                                            new FormFieldValidationError(
                                                'invalid',
                                                'wcf.acp.updateServer.serverURL.error.invalid'
                                            )
                                        );
                                        return;
                                    }
                                    if ($url->getHost() !== 'localhost') {
                                        if ($url->getScheme() !== 'https') {
                                            $formField->addValidationError(
                                                new FormFieldValidationError(
                                                    'invalidScheme',
                                                    'wcf.acp.updateServer.serverURL.error.invalidScheme'
                                                )
                                            );
                                            return;
                                        }
                                        if ($url->getPort() !== null) {
                                            $formField->addValidationError(
                                                new FormFieldValidationError(
                                                    'nonStandardPort',
                                                    'wcf.acp.updateServer.serverURL.error.nonStandardPort'
                                                )
                                            );
                                            return;
                                        }
                                    }
                                    if ($url->getUserInfo() !== '') {
                                        $formField->addValidationError(
                                            new FormFieldValidationError(
                                                'userinfo',
                                                'wcf.acp.updateServer.serverURL.error.userinfo'
                                            )
                                        );
                                        return;
                                    }
                                    if (\str_ends_with(\strtolower($url->getHost()), '.woltlab.com')) {
                                        $formField->addValidationError(
                                            new FormFieldValidationError(
                                                'woltlab',
                                                'wcf.acp.updateServer.serverURL.error.woltlab'
                                            )
                                        );
                                        return;
                                    }
                                } catch (\InvalidArgumentException) {
                                    $formField->addValidationError(
                                        new FormFieldValidationError(
                                            'invalid',
                                            'wcf.acp.updateServer.serverURL.error.invalid'
                                        )
                                    );
                                    return;
                                }

                                if (($duplicate = $this->findDuplicateServer((string)$url)) !== null) {
                                    $formField->addValidationError(
                                        new FormFieldValidationError(
                                            'duplicate',
                                            'wcf.acp.updateServer.serverURL.error.duplicate',
                                            ['duplicate' => $duplicate]
                                        )
                                    );
                                    return;
                                }
                            })
                        ),
                    TextFormField::create('loginUsername')
                        ->label('wcf.acp.updateServer.loginUsername')
                        ->description('wcf.acp.updateServer.loginUsername.description')
                        ->addFieldClass('medium')
                        ->maximumLength(255)
                        ->loadValueCallback(static function (PackageUpdateServer $object, IFormField $field) {
                            $field->value($object->loginUsername);
                        }),
                    PasswordFormField::create('loginPassword')
                        ->label('wcf.acp.updateServer.loginPassword')
                        ->description('wcf.acp.updateServer.loginPassword.description')
                        ->addFieldClass('medium')
                        ->passwordStrengthMeter(false)
                        ->autoComplete('off')
                        ->maximumLength(255)
                        // Saves the username too, both values are only valid together.
                        ->saveValueCallback(function (PackageUpdateServerBuilder $builder, PasswordFormField $field) {
                            $username = $field->getDocument()->getFormField('loginUsername')->getSaveValue() ?? '';
                            $password = $field->getSaveValue() ?? '';

                            // The stored password is not displayed, therefore an empty
                            // value means that it has not been changed.
                            if ($password === '' && $username === $this->formObject?->loginUsername) {
                                return;
                            }

                            $builder->setLogin($username, $password);
                        })
                        ->loadValueCallback(static function () {
                            // The stored password must never be sent to the browser.
                        }),
                    BooleanFormField::create('isDisabled')
                        ->label('wcf.acp.updateServer.isDisabled')
                        ->saveValueCallback(static function (PackageUpdateServerBuilder $builder, IFormField $field) {
                            $builder->setIsDisabled($field->getSaveValue() === 1);
                        })
                        ->loadValueCallback(static function (PackageUpdateServer $object, IFormField $field) {
                            $field->value($object->isDisabled);
                        }),
                ]),
        ]);
    }

    /**
     * Returns the first package update server with a matching serverURL.
     * @since 5.3
     */
    protected function findDuplicateServer(string $serverURL): ?PackageUpdateServer
    {
        $packageServerList = new PackageUpdateServerList();
        $packageServerList->readObjects();
        foreach ($packageServerList as $packageServer) {
            if ($packageServer->serverURL === $serverURL) {
                return $packageServer;
            }
        }

        return null;
    }
}
