<?php

namespace wcf\system\user\authentication;

use wcf\system\application\ApplicationHandler;
use wcf\system\request\LinkHandler;
use wcf\system\request\RequestHandler;
use wcf\system\WCF;
use wcf\util\HeaderUtil;

/**
 * Manages the URL to which the user should be redirected after login.
 *
 * @author      Marcel Werk
 * @copyright   2001-2023 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.1
 */
final class LoginRedirect
{
    public const SESSION_VAR_KEY = 'login__redirect__url';

    private const COOKIE_NAME = 'login_redirect';

    /**
     * Upper bound for the encoded URL, browsers reject cookies above 4 KB including their attributes.
     */
    private const COOKIE_MAXIMUM_LENGTH = 2048;

    private static bool $cookieSent = false;

    public static function setUrl(string $url): void
    {
        // Discard URL if it is not an absolute URL of local content.
        if (!ApplicationHandler::getInstance()->isInternalURL($url)) {
            return;
        }

        if (WCF::getSession()->isPersisted()) {
            WCF::getSession()->register(self::SESSION_VAR_KEY, $url);

            return;
        }

        // The cookie is read by the frontend login, which must not redirect into the ACP.
        // The ACP login carries the URL in its form action instead.
        if (RequestHandler::getInstance()->isACPRequest()) {
            return;
        }

        if (\strlen(\rawurlencode($url)) > self::COOKIE_MAXIMUM_LENGTH) {
            // A URL from an earlier visit must not take the place of the discarded one. Expiring
            // the cookie instead would make the next request fail the cookie support check.
            self::ensureCookie();

            return;
        }

        HeaderUtil::setCookie(self::COOKIE_NAME, $url);
        self::$cookieSent = true;
    }

    /**
     * Sends the cookie with the landing page as the redirect URL for a guest without a
     * session, unless `setUrl()` already sent it during this request. This replaces a URL
     * left over from an earlier visit and lets the next request prove that cookies work.
     *
     * @since 6.3
     */
    public static function ensureCookie(): void
    {
        if (WCF::getSession()->isPersisted() || self::$cookieSent) {
            return;
        }

        // Inside the ACP the link would point to the ACP, the frontend login reads the value.
        HeaderUtil::setCookie(self::COOKIE_NAME, LinkHandler::getInstance()->getLink(null, ['forceFrontend' => true]));
        self::$cookieSent = true;
    }

    public static function getUrl(): string
    {
        $cookieUrl = null;
        if (self::hasCookie()) {
            $value = $_COOKIE[\COOKIE_PREFIX . self::COOKIE_NAME];
            // The cookie stores a URL of the frontend, which must not leak into the ACP login,
            // just like the session variables of both are kept apart.
            if (
                !RequestHandler::getInstance()->isACPRequest()
                && \is_string($value)
                && ApplicationHandler::getInstance()->isInternalURL($value)
            ) {
                $cookieUrl = $value;
            }

            self::expireCookie();
        }

        $url = WCF::getSession()->getVar(self::SESSION_VAR_KEY) ?? $cookieUrl;
        if ($url === null) {
            if (RequestHandler::getInstance()->isACPRequest()) {
                $application = ApplicationHandler::getInstance()->getActiveApplication();

                return $application->getPageURL() . 'acp/';
            }

            return LinkHandler::getInstance()->getLink();
        }

        WCF::getSession()->unregister(self::SESSION_VAR_KEY);

        return $url;
    }

    /**
     * Returns true if the request carried the cookie that stores the redirect URL for
     * guests without a session.
     *
     * @since 6.3
     */
    public static function hasCookie(): bool
    {
        return isset($_COOKIE[\COOKIE_PREFIX . self::COOKIE_NAME]);
    }

    private static function expireCookie(): void
    {
        HeaderUtil::setCookie(self::COOKIE_NAME, '', \TIME_NOW - 86400);
    }
}
