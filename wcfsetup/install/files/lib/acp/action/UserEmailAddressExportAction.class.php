<?php

namespace wcf\acp\action;

use CuyZ\Valinor\Mapper\MappingError;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use wcf\data\user\User;
use wcf\data\user\UserList;
use wcf\http\Helper;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\form\builder\Psr15DialogForm;
use wcf\system\user\UserEmailAddressExporter;
use wcf\system\WCF;

/**
 * Exports the email addresses of one or more users. The file is assembled on
 * the server and downloaded on the client side.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UserEmailAddressExportAction implements RequestHandlerInterface
{
    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (!WCF::getSession()->hasPermission('admin.user.canEditMailAddress')) {
            throw new PermissionDeniedException();
        }

        $users = $this->getUsers($request);

        $form = $this->getForm();

        if ($request->getMethod() === 'GET') {
            return $form->toResponse();
        } elseif ($request->getMethod() === 'POST') {
            $response = $form->validateRequest($request);
            if ($response !== null) {
                return $response;
            }

            $data = $form->getData()['data'];
            $exporter = new UserEmailAddressExporter(
                $data['fileType'],
                (string)($data['separator'] ?? ''),
                (string)($data['textSeparator'] ?? ''),
            );

            return new JsonResponse([
                'result' => [
                    'filename' => $exporter->getFilename(),
                    'mimeType' => $exporter->getMimeType(),
                    'content' => $exporter->export($users)->getContents(),
                ],
            ]);
        } else {
            throw new \LogicException('Unreachable');
        }
    }

    /**
     * Returns the users sorted by their email address.
     *
     * @return array<int, User>
     */
    private function getUsers(ServerRequestInterface $request): array
    {
        try {
            $parameters = Helper::mapQueryParameters(
                $request->getQueryParams(),
                <<<'EOT'
                    array {
                        ids: non-empty-list<positive-int>
                    }
                    EOT
            );
        } catch (MappingError) {
            throw new IllegalLinkException();
        }

        $userIDs = \array_unique($parameters['ids']);

        $userList = new UserList();
        $userList->setObjectIDs($userIDs);
        $userList->sqlOrderBy = 'user_table.email';
        $userList->readObjects();
        $users = $userList->getObjects();
        if (\count($users) !== \count($userIDs)) {
            throw new IllegalLinkException();
        }

        return $users;
    }

    private function getForm(): Psr15DialogForm
    {
        $form = new Psr15DialogForm(
            static::class,
            WCF::getLanguage()->get('wcf.acp.user.exportEmailAddress')
        );
        $form->appendChildren(UserEmailAddressExporter::getFormFields());
        $form->build();

        return $form;
    }
}
