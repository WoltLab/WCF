<?php

namespace wcf\util;

use Laminas\Diactoros\Stream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use wcf\system\application\ApplicationHandler;
use wcf\system\event\EventHandler;
use wcf\system\request\RequestHandler;
use wcf\system\request\RouteHandler;
use wcf\system\session\SessionHandler;
use wcf\system\WCF;

/**
 * Contains header-related functions.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
final class HeaderUtil
{
    /**
     * @deprecated 5.4 - gzip support was removed.
     */
    const GZIP_LEVEL = 1;

    /**
     * output HTML
     */
    public static string $output = '';

    /**
     * Alias to php setcookie() function.
     */
    public static function setCookie(string $name, string $value = '', int $expire = 0): void
    {
        $cookieDomain = self::getCookieDomain();

        @\header(
            'Set-Cookie: ' . \rawurlencode(\COOKIE_PREFIX . $name) . '=' . \rawurlencode($value) . ($expire !== 0 ? '; expires=' . \gmdate(
                'D, d-M-Y H:i:s',
                $expire
            ) . ' GMT; max-age=' . ($expire - \TIME_NOW) : '') . '; path=/' . ($cookieDomain !== null ? '; domain=' . $cookieDomain : '') . (RouteHandler::secureConnection() ? '; secure' : '') . '; HttpOnly',
            false
        );
    }

    /**
     * Returns the cookie domain for the active application or 'null' if no domain should be specified.
     */
    public static function getCookieDomain(): ?string
    {
        $application = ApplicationHandler::getInstance()->getActiveApplication();
        $addDomain = (!\str_contains(
            $application->cookieDomain,
            '.'
        ) || \str_ends_with(
            $application->cookieDomain,
            '.lan'
        ) || \str_ends_with($application->cookieDomain, '.local')) ? false : true;

        if (!$addDomain) {
            return null;
        }

        $cookieDomain = $application->cookieDomain;
        if (\strpos($cookieDomain, ':') !== false) {
            $cookieDomain = \explode(':', $cookieDomain, 2)[0];
        }

        return $cookieDomain;
    }

    /**
     * Sends the headers of a page.
     */
    public static function sendHeaders(): void
    {
        // send content type
        @\header('Content-Type: text/html; charset=UTF-8');

        // send no cache headers
        if (WCF::getSession()->spiderIdentifier === null) {
            self::sendNoCacheHeaders();
        }

        \ob_start([self::class, 'parseOutput']);
    }

    /**
     * Sends no cache headers.
     */
    public static function sendNoCacheHeaders(): void
    {
        @\header('Last-Modified: ' . \gmdate('D, d M Y H:i:s') . ' GMT');
        @\header('Cache-Control: max-age=0, no-cache, no-store, must-revalidate');
    }

    /**
     * Returns an response matching the given response with headers preventing in-browser
     * caching attached.
     *
     * @since 5.5
     */
    public static function withNoCacheHeaders(ResponseInterface $response): ResponseInterface
    {
        return $response
            ->withHeader(
                'cache-control',
                [
                    'max-age=0',
                    'no-cache',
                    'no-store',
                    'must-revalidate',
                ]
            )
            ->withHeader(
                'last-modified',
                \gmdate('D, d M Y H:i:s') . ' GMT'
            );
    }

    /**
     * @deprecated 5.4 - This method is a no-op, as gzip support was removed.
     */
    public static function exceptionDisableGzip(): void {}

    /**
     * Parses the rendered output.
     */
    public static function parseOutput(string $output): string
    {
        self::$output = $output;

        if (RequestHandler::getInstance()->isACPRequest()) {
            // force javascript relocation
            $eagerFlag = ' data-eager="true"';
            self::$output = \preg_replace_callback('~<script(?<attributes>[^>]*)>~', static function (array $matches) use ($eagerFlag) {
                ['attributes' => $attributes] = $matches;

                if (\str_starts_with($attributes, $eagerFlag)) {
                    $attributes = \substr($attributes, \strlen($eagerFlag));

                    // Add an attribute to disable Cloudflare's Rocket Loader
                    if (!\str_contains($attributes, 'data-cfasync="false"')) {
                        $attributes = ' data-cfasync="false"' . $attributes;
                    }

                    return '<script' . $attributes . '>';
                }

                return '<script data-relocate="true"' . $attributes . '>';
            }, self::$output);
        }

        // Move script tags to the bottom of the page. This splits up the output
        // into chunks that effectively end with `</script>`. This allows us to
        // use a simple regex to find the start of the script tag and treating
        // everything inbetween as the content of the script.
        //
        // The previous approach used a lazy match for the script content which
        // could hit the backtracking limit for extremely large payloads.
        $javascript = [];
        $segments = \preg_split('~</script>~s', self::$output, flags: \PREG_SPLIT_NO_EMPTY);

        self::$output = '';
        foreach ($segments as $segment) {
            $hasMatch = false;

            self::$output .= \preg_replace_callback(
                '~<script data-relocate="true"(?<attributes>[^>]*+)>(?<script>.*+)$~s',
                static function ($matches) use (&$javascript, &$hasMatch) {
                    // Add an attribute to disable Cloudflare's Rocket Loader
                    if (!\str_contains($matches['attributes'], 'data-cfasync="false"')) {
                        $matches['attributes'] = ' data-cfasync="false"' . $matches['attributes'];
                    }

                    $javascript[] = '<script' . $matches['attributes'] . '>' . $matches['script'] . '</script>';

                    $hasMatch = true;

                    return '';
                },
                $segment,
                limit: 1
            );

            if (!$hasMatch && \str_contains($segment, '<script')) {
                self::$output .= '</script>';
            }
        }

        $placeholder = '<!-- ' . WCF::getRequestNonce('JAVASCRIPT_RELOCATE_POSITION') . ' -->';
        if (($placeholderPosition = \strrpos(self::$output, $placeholder)) !== false) {
            self::$output = \substr(self::$output, 0, $placeholderPosition)
                . \implode("\n", $javascript)
                . \substr(self::$output, $placeholderPosition + \strlen($placeholder));
        }

        // 3rd party plugins may differ the actual output before it is sent to the browser
        // please be aware, that $eventObj is not available here due to this being a static
        // class. Use HeaderUtil::$output to modify it.
        EventHandler::getInstance()->fireAction(self::class, 'parseOutput');

        return self::$output;
    }

    /**
     * Applies parseOutput to the stream contents and returns a new stream.
     *
     * Note: The full stream contents will be loaded into memory as a string.
     *
     * @see HeaderUtil::parseOutput()
     */
    public static function parseOutputStream(StreamInterface $input): StreamInterface
    {
        $output = new Stream(\fopen('php://temp', 'r+'));
        $output->write(self::parseOutput((string)$input));
        $output->rewind();

        return $output;
    }

    /**
     * Redirects the user agent to given location.
     */
    public static function redirect(string $location, bool $sendStatusCode = false, bool $temporaryRedirect = true): void
    {
        // https://github.com/WoltLab/WCF/issues/2568
        // On-demand sessions must not be started by a redirect, a guest without
        // a stored session remains on their first visit anyway.
        if (!SessionHandler::getInstance()->isOnDemand() && SessionHandler::getInstance()->isFirstVisit()) {
            SessionHandler::getInstance()->register('__wcfIsFirstVisit', true);
        }

        if ($sendStatusCode) {
            if ($temporaryRedirect) {
                @\header('HTTP/1.1 307 Temporary Redirect');
            } else {
                @\header('HTTP/1.1 301 Moved Permanently');
            }
        }

        \header('cache-control: private');
        \header('Location: ' . $location);
    }

    /**
     * Does a delayed redirect.
     */
    public static function delayedRedirect(
        string $location,
        string $message,
        int $delay = 5,
        string $status = 'success',
        bool $authFlowRedirect = false
    ): void {
        $templateName = $authFlowRedirect ? 'authFlowRedirect' : 'redirect';

        WCF::getTPL()->assign([
            'url' => $location,
            'message' => $message,
            'wait' => $delay,
            'templateName' => $templateName,
            'templateNameApplication' => 'wcf',
            'status' => $status,
        ]);
        WCF::getTPL()->display($templateName);
    }

    /**
     * Forbid creation of HeaderUtil objects.
     */
    private function __construct()
    {
        // does nothing
    }
}
