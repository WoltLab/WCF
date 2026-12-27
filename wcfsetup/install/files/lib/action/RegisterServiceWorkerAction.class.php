<?php

namespace wcf\action;

use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\TextResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use wcf\command\service\worker\DeleteServiceWorker;
use wcf\command\service\worker\RegisterServiceWorker;
use wcf\data\service\worker\ServiceWorkerList;
use wcf\http\Helper;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\WCF;

/**
 * @author      Olaf Braun
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.1
 */
final class RegisterServiceWorkerAction implements RequestHandlerInterface
{
    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() !== 'POST') {
            return new TextResponse('Unsupported', 400);
        }
        if (WCF::getUser()->isGuest()) {
            // Notifications are not supported for guests.
            throw new PermissionDeniedException();
        }
        $parameters = Helper::mapRequestBody(
            $request->getParsedBody(),
            <<<'EOT'
                array {
                    remove: bool,
                    endpoint: non-empty-string,
                    publicKey: non-empty-string,
                    authToken: non-empty-string,
                    contentEncoding: "aesgcm" | "aes128gcm",
                }
                EOT,
        );
        if ($parameters["remove"] === true) {
            $serviceWorkerList = new ServiceWorkerList();
            $serviceWorkerList->getConditionBuilder()->add('userID = ?', [WCF::getUser()->userID]);
            $serviceWorkerList->getConditionBuilder()->add('endpoint = ?', [$parameters['endpoint']]);
            $serviceWorkerList->getConditionBuilder()->add('publicKey = ?', [$parameters['publicKey']]);
            $serviceWorkerList->getConditionBuilder()->add('authToken = ?', [$parameters['authToken']]);
            $serviceWorkerList->readObjects();
            foreach ($serviceWorkerList as $serviceWorker) {
                new DeleteServiceWorker($serviceWorker)();
            }

            return new EmptyResponse();
        }

        // Push endpoints are always https; anything else is a request forgery attempt.
        if (\strtolower((string)\parse_url($parameters['endpoint'], \PHP_URL_SCHEME)) !== 'https') {
            return new TextResponse('Unsupported', 400);
        }

        // Real subscriptions never exceed the length of the database columns.
        if (
            \strlen($parameters['endpoint']) > 65535
            || \strlen($parameters['publicKey']) > 88
            || \strlen($parameters['authToken']) > 24
        ) {
            return new TextResponse('Unsupported', 400);
        }

        new RegisterServiceWorker(
            WCF::getUser(),
            $parameters['endpoint'],
            $parameters['publicKey'],
            $parameters['authToken'],
            $parameters['contentEncoding'],
        )();

        return new EmptyResponse();
    }
}
