<?php

namespace wcf\acp\action;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use wcf\command\devtools\project\ImportDevtoolsProjects;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\form\builder\Psr15DialogForm;
use wcf\system\WCF;

/**
 * Handles the import of all packages within a directory as devtools projects.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DevtoolsProjectImportAction implements RequestHandlerInterface
{
    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (\ENABLE_DEVELOPER_TOOLS === 0) {
            throw new IllegalLinkException();
        }

        if (!WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage')) {
            throw new PermissionDeniedException();
        }

        $pathField = $this->getPathField();
        $form = $this->getForm($pathField);

        if ($request->getMethod() === 'GET') {
            return $form->toResponse();
        } elseif ($request->getMethod() === 'POST') {
            $response = $form->validateRequest($request);
            if ($response !== null) {
                return $response;
            }

            $projects = new ImportDevtoolsProjects($pathField->getSaveValue())();
            if ($projects === []) {
                $pathField->addValidationError(
                    new FormFieldValidationError(
                        'noPackages',
                        'wcf.acp.devtools.project.quickSetup.path.error.noPackages'
                    )
                );

                return $form->toResponse();
            }

            return new JsonResponse([
                'result' => [
                    'message' => WCF::getLanguage()->getDynamicVariable('wcf.acp.devtools.project.quickSetup.success', [
                        'count' => \count($projects),
                    ]),
                ],
            ]);
        } else {
            throw new \LogicException('Unreachable');
        }
    }

    private function getForm(TextFormField $pathField): Psr15DialogForm
    {
        $form = new Psr15DialogForm(
            static::class,
            WCF::getLanguage()->get('wcf.acp.devtools.project.quickSetup')
        );
        $form->appendChild($pathField);
        $form->build();

        return $form;
    }

    private function getPathField(): TextFormField
    {
        return TextFormField::create('path')
            ->label('wcf.acp.devtools.project.quickSetup.path')
            ->description('wcf.acp.devtools.project.quickSetup.path.description')
            ->placeholder(\WCF_DIR)
            ->required()
            ->autoFocus()
            ->addValidator(new FormFieldValidator('notFound', static function (TextFormField $field) {
                $path = $field->getSaveValue();
                if ($path !== null && $path !== '' && !\is_dir($path)) {
                    $field->addValidationError(
                        new FormFieldValidationError(
                            'notFound',
                            'wcf.acp.devtools.project.path.error.notFound'
                        )
                    );
                }
            }));
    }
}
