<?php

namespace wcf\action;

use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\Utility\String\StringFormatterError;
use FastRoute\ConfigureRoutes;
use FastRoute\Dispatcher\Result\MethodNotAllowed;
use FastRoute\Dispatcher\Result\NotMatched;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use wcf\event\endpoint\ControllerCollecting;
use wcf\http\attribute\AllowHttpMethod;
use wcf\http\middleware\CheckForForceLogin;
use wcf\system\cache\builder\ApiEndpointCacheBuilder;
use wcf\system\endpoint\AvailableDuringForceLogin;
use wcf\system\endpoint\exception\AcpReauthenticationRequired;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequestFailure;
use wcf\system\endpoint\RequestType;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\event\EventHandler;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\exception\UserInputException;
use wcf\system\request\RouteHandler;
use wcf\util\FileUtil;

use function FastRoute\cachedDispatcher;
use function wcf\functions\exception\logThrowable;

/**
 * Resolves and forwards API requests to the responsible controllers, exposing
 * a unified JSON-based response with a clearly defined behavior.
 *
 * @author Alexander Ebert
 * @copyright 2001-2024 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.1
 */
#[AllowHttpMethod('DELETE')]
final class ApiAction implements RequestHandlerInterface
{
    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $isSupportedVerb = match ($request->getMethod()) {
            'DELETE', 'GET', 'POST' => true,
            default => false,
        };

        if (!$isSupportedVerb) {
            return $this->toErrorResponse(RequestFailure::MethodNotAllowed, 'unacceptable_method');
        }

        $endpoint = $this->getEndpointFromPathInfo(RouteHandler::getPathInfo());
        if ($endpoint === null) {
            return $this->toErrorResponse(RequestFailure::UnknownEndpoint, 'missing_endpoint');
        }

        $dispatcher = cachedDispatcher(
            function (ConfigureRoutes $r) {
                foreach ($this->getControllers() as $controller) {
                    $reflectionClass = new \ReflectionClass($controller);
                    $attribute = current($reflectionClass->getAttributes(RequestType::class, \ReflectionAttribute::IS_INSTANCEOF));
                    \assert($attribute !== false);

                    $apiController = $attribute->newInstance();

                    // Storing the class name avoids loading every controller class when the
                    // routes are read from the cache. Controllers that take constructor
                    // arguments may carry state and are therefore kept as an instance, as
                    // are those with a non-public constructor that cannot be called later.
                    $constructor = $reflectionClass->getConstructor();
                    if (
                        $constructor !== null
                        && (!$constructor->isPublic() || $constructor->getNumberOfParameters() > 0)
                    ) {
                        $handler = $controller;
                    } else {
                        $handler = $controller::class;
                    }

                    $r->addRoute($apiController->method->toString(), $apiController->uri, $handler);
                }
            },
            [
                'cacheKey' => self::class,
                'cacheDriver' => ApiEndpointCacheBuilder::getInstance(),
            ]
        );

        $result = $dispatcher->dispatch($request->getMethod(), $endpoint);

        if ($result instanceof NotMatched) {
            return $this->toErrorResponse(RequestFailure::UnknownEndpoint, 'unknown_endpoint');
        }

        if ($result instanceof MethodNotAllowed) {
            return $this->toErrorResponse(RequestFailure::MethodNotAllowed, 'endpoint_does_not_allow_method');
        }

        if (\is_string($result->handler)) {
            $className = $result->handler;
            $controller = new $className();
        } else {
            $controller = $result->handler;
        }
        \assert($controller instanceof IController);

        if (
            CheckForForceLogin::appliesToActiveUser()
            && new \ReflectionClass($controller)->getAttributes(AvailableDuringForceLogin::class) === []
        ) {
            return $this->toErrorResponse(RequestFailure::PermissionDenied, 'force_login');
        }

        try {
            RequiresAcpAuthentication::enforce($controller);

            return $controller($request, $result->variables);
        } catch (MappingError $e) {
            return $this->toErrorResponse(RequestFailure::ValidationFailed, 'mapping_error', $e->getMessage());
        } catch (AcpReauthenticationRequired $e) {
            return $this->toErrorResponse(
                RequestFailure::PermissionDenied,
                'acp_reauthentication_required',
                $e->getMessage()
            );
        } catch (PermissionDeniedException) {
            return $this->toErrorResponse(RequestFailure::PermissionDenied, 'permission_denied');
        } catch (UserInputException $e) {
            return $this->toErrorResponse(RequestFailure::ValidationFailed, $e->getType(), $e->getMessage(), $e->getField());
        } catch (IllegalLinkException) {
            return $this->toErrorResponse(RequestFailure::ValidationFailed, 'assertion_failed');
        } catch (StringFormatterError) {
            return $this->toErrorResponse(RequestFailure::InternalError, 'malformed_utf8');
        } catch (\Throwable $e) {
            logThrowable($e);

            // The message of an unexpected exception can contain sensitive data,
            // such as the query of a failed database statement.
            return $this->toErrorResponse(
                RequestFailure::InternalError,
                'unknown_exception',
                \ENABLE_DEBUG_MODE !== 0 ? $e->getMessage() : ''
            );
        }
    }

    private function getEndpointFromPathInfo(string $pathInfo): ?string
    {
        $pathInfo = FileUtil::removeLeadingSlash($pathInfo);
        if (!\str_starts_with($pathInfo, 'api/rpc/')) {
            return null;
        }

        $endpoint = \mb_substr($pathInfo, \strlen('api/rpc/') - 1);

        // The namespace and the primary object are always required.
        if (\substr_count($endpoint, '/') < 2 || \str_ends_with($endpoint, '/')) {
            return null;
        }

        return $endpoint;
    }

    private function toErrorResponse(
        RequestFailure $reason,
        string $code,
        string $message = '',
        string $param = ''
    ): ResponseInterface {
        return new JsonResponse([
            'type' => $reason->toString(),
            'code' => $code,
            'message' => $message,
            'param' => $param,
        ], $reason->toStatusCode());
    }

    /**
     * @return array<string, IController>
     */
    private function getControllers(): array
    {
        $controllers = [];
        $directory = \WCF_DIR . 'lib/system/endpoint/controller/';
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile() || !\str_ends_with($file->getFilename(), '.class.php')) {
                continue;
            }

            $relativePath = \substr($file->getPathname(), \strlen($directory));
            $className = 'wcf\\system\\endpoint\\controller\\' . \str_replace('/', '\\', \substr($relativePath, 0, -\strlen('.class.php')));

            if (!\class_exists($className)) {
                continue;
            }

            $reflectionClass = new \ReflectionClass($className);
            if ($reflectionClass->isInstantiable() && $reflectionClass->implementsInterface(IController::class)) {
                $controllers[$className] = $reflectionClass->newInstance();
            }
        }

        $event = new ControllerCollecting();
        EventHandler::getInstance()->fire($event);

        foreach ($event->getControllers() as $controller) {
            $className = \get_class($controller);
            if (!isset($controllers[$className])) {
                $controllers[$className] = $controller;
            }
        }

        return $controllers;
    }
}
