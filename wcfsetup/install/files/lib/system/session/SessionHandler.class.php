<?php

namespace wcf\system\session;

use ParagonIE\ConstantTime\Base32;
use ParagonIE\ConstantTime\Hex;
use wcf\data\session\Session as LegacySession;
use wcf\data\session\SessionEditor;
use wcf\data\user\User;
use wcf\data\user\UserBuilder;
use wcf\event\session\PreserveVariablesCollecting;
use wcf\system\cache\builder\UserGroupPermissionCacheBuilder;
use wcf\system\database\exception\DatabaseQueryExecutionException;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\event\EventHandler;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\page\PageLocationManager;
use wcf\system\request\RequestHandler;
use wcf\system\request\RouteHandler;
use wcf\system\SingletonFactory;
use wcf\system\spider\SpiderHandler;
use wcf\system\user\storage\UserStorageHandler;
use wcf\system\CLIWCF;
use wcf\system\WCF;
use wcf\system\WCFACP;
use wcf\util\CryptoUtil;
use wcf\util\HeaderUtil;
use wcf\util\UserUtil;

/**
 * Handles sessions.
 *
 * @author  Tim Duesterhus, Alexander Ebert
 * @copyright   2001-2020 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @property-read   string $sessionID      unique textual identifier of the session
 * @property-read   int $userID         id of the user the session belongs to or `0` if the session belongs to a guest
 * @property-read   int|null $pageID         id of the latest page visited
 * @property-read   int|null $pageObjectID       id of the object the latest page visited belongs to
 * @property-read   int|null $parentPageID       id of the parent page of latest page visited
 * @property-read   int|null $parentPageObjectID id of the object the parent page of latest page visited belongs to
 * @property-read   ?string $spiderIdentifier       identifier of the spider
 */
final class SessionHandler extends SingletonFactory
{
    /**
     * prevents update on shutdown
     */
    private bool $doNotUpdate = false;

    /**
     * disables page tracking
     */
    private bool $disableTracking = false;

    /**
     * prevents a guest session that has not been stored yet from being stored
     */
    private bool $disablePersistence = false;

    /**
     * group data and permissions
     * @var mixed[][]|null
     */
    private ?array $groupData = null;

    /**
     * true if within ACP or WCFSetup
     */
    private bool $isACP = false;

    /**
     * language id for active user
     */
    private int $languageID = 0;

    private string $sessionID;

    private ?LegacySession $legacySession = null;

    /**
     * user object
     */
    private User $user;

    /**
     * session variables
     * @var array<string, mixed>
     */
    private array $variables = [];

    /**
     * indicates if session variables changed and must be saved upon shutdown
     */
    private bool $variablesChanged = false;

    private bool $firstVisit = false;

    /**
     * true if guests receive a session only once something needs to be stored
     */
    private bool $onDemand = false;

    /**
     * false while the session only exists within this request
     */
    private bool $isPersisted = true;

    private string $xsrfToken;

    /**
     * true if the request carried a valid `XSRF-TOKEN` cookie
     */
    private bool $receivedXsrfCookie = false;

    /**
     * true once the token of the request was discarded, the `XSRF-TOKEN` cookie
     * must no longer be read
     */
    private bool $xsrfTokenDiscarded = false;

    /**
     * true if the request carried no session, even if one is started during the request
     */
    private bool $startedWithoutSession = false;

    /**
     * result of the spider detection for guests without a legacy session, `false` if the
     * visitor is not a spider
     */
    private string|false $detectedSpiderIdentifier;

    private const GUEST_SESSION_LIFETIME = 2 * 3600;

    private const USER_SESSION_LIFETIME = 60 * 86400;

    private const USER_SESSION_LIMIT = 30;

    private const CHANGE_USER_AFTER_MULTIFACTOR_KEY = self::class . "\0__changeUserAfterMultifactor__";

    private const PENDING_USER_LIFETIME = 15 * 60;

    private const REAUTHENTICATION_KEY = self::class . "\0__reauthentication__";

    private const REAUTHENTICATION_HARD_LIMIT = 12 * 3600;

    private const REAUTHENTICATION_SOFT_LIMIT = 2 * 3600;

    private const REAUTHENTICATION_SOFT_LIMIT_ACP = 2 * 3600;

    private const REAUTHENTICATION_GRACE_PERIOD = 15 * 60;

    /**
     * Provides access to session data.
     */
    public function __get(string $key): mixed
    {
        switch ($key) {
            case 'sessionID':
                $this->persist();

                return $this->sessionID;
            case 'userID':
                return $this->user->userID;
            case 'spiderIdentifier':
                if ($this->userID !== 0) {
                    return null;
                }

                if ($this->isACP) {
                    return null;
                }

                if ($this->legacySession !== null) {
                    return $this->legacySession->spiderIdentifier;
                }

                return $this->detectSpider();
            case 'pageID':
            case 'pageObjectID':
            case 'parentPageID':
            case 'parentPageObjectID':
                return $this->legacySession->{$key} ?? null;

            /** @deprecated 5.4 - The below values are deprecated. */
            case 'ipAddress':
                return UserUtil::getIpAddress();
            case 'userAgent':
                return UserUtil::getUserAgent();
            case 'requestURI':
                return UserUtil::getRequestURI();
            case 'requestMethod':
                return !empty($_SERVER['REQUEST_METHOD']) ? \substr($_SERVER['REQUEST_METHOD'], 0, 7) : '';
            case 'lastActivityTime':
                return \TIME_NOW;

            default:
                return null;
        }
    }

    #[\Override]
    protected function init(): void
    {
        $this->isACP = (\class_exists(WCFACP::class, false) || \PACKAGE_ID === 0);

        // The CLI authenticates after it already printed output, a session can no
        // longer be started on demand at that point. The setup relies on the session
        // existing from the start.
        $this->onDemand = \PACKAGE_ID !== 0
            && !\class_exists(CLIWCF::class, false)
            && ($this->isACP || self::hasOnDemandGuestSessions());
    }

    /**
     * Returns true if guests in the frontend receive a session only once something needs
     * to be stored. Guests in the ACP always do.
     *
     * @since 6.3
     */
    public static function hasOnDemandGuestSessions(): bool
    {
        // The option does not exist yet while the update to 6.3 is running.
        return \defined('VISITOR_ON_DEMAND_SESSION') && \VISITOR_ON_DEMAND_SESSION !== 0;
    }

    /**
     * Returns true if a guest of the current request receives a session only once something
     * needs to be stored. This applies to the ACP and, if `hasOnDemandGuestSessions()` is
     * true, to the frontend.
     *
     * @since 6.3
     */
    public function isOnDemand(): bool
    {
        return $this->onDemand;
    }

    /**
     * Parses the session cookie value, returning an array with the stored fields.
     *
     * The return array is guaranteed to have a `sessionId` key.
     *
     * @return array{sessionId: string}&array<string, mixed>
     */
    private function parseCookie(string $value): array
    {
        $length = \mb_strlen($value, '8bit');
        if ($length < 1) {
            throw new \InvalidArgumentException(\sprintf(
                'Expected at least 1 Byte, %d given.',
                $length
            ));
        }

        $version = \unpack('Cversion', $value)['version'];
        switch ($version) {
            case 1:
                if ($length !== 22) {
                    throw new \InvalidArgumentException(\sprintf(
                        'Expected exactly 22 Bytes, %d given.',
                        $length
                    ));
                }
                $data = \unpack('Cversion/a20sessionId/Ctimestep', $value);
                \assert($data['version'] === 1);
                \assert(\strlen($data['sessionId']) === 20);
                $data['sessionId'] = Hex::encode($data['sessionId']);

                return $data;

            case 2:
                if ($length !== 42) {
                    throw new \InvalidArgumentException(\sprintf(
                        'Expected exactly 42 Bytes, %d given.',
                        $length
                    ));
                }
                $data = \unpack('Cversion/a40sessionId/Ctimestep', $value);
                \assert($data['version'] === 2);
                \assert(\strlen($data['sessionId']) === 40);

                return $data;

            default:
                throw new \InvalidArgumentException(\sprintf(
                    'Unknown version %d',
                    $version
                ));
        }
    }

    /**
     * Extracts the data from the session cookie.
     *
     * @return array{sessionId: string}&array<string, mixed>
     * @see SessionHandler::parseCookie()
     * @since 5.4
     */
    private function getParsedCookieData(): ?array
    {
        $cookieName = \COOKIE_PREFIX . "user_session";

        if (!empty($_COOKIE[$cookieName])) {
            if (\PACKAGE_ID === 0) {
                return [
                    'sessionId' => $_COOKIE[$cookieName],
                ];
            }

            $cookieData = CryptoUtil::getValueFromSignedString($_COOKIE[$cookieName]);

            // Check whether the sessionId was correctly signed.
            if ($cookieData === null) {
                return null;
            }

            try {
                return $this->parseCookie($cookieData);
            } catch (\InvalidArgumentException $e) {
                return null;
            }
        }

        return null;
    }

    /**
     * Returns the session ID stored in the session cookie or `null`.
     *
     * @param ?(array{sessionId: string}&array<string, mixed>) $cookieData
     */
    private function getSessionIdFromCookie(?array $cookieData): ?string
    {
        if ($cookieData !== null) {
            return $cookieData['sessionId'];
        }

        return null;
    }

    /**
     * Returns the current time step. The time step changes
     * every 24 hours.
     */
    private function getCookieTimestep(): int
    {
        $window = (24 * 3600);

        // @phpstan-ignore function.alreadyNarrowedType, smaller.alwaysTrue
        \assert((self::USER_SESSION_LIFETIME / $window) < 0xFF);

        return \intdiv(\TIME_NOW, $window) & 0xFF;
    }

    /**
     * Returns the signed session data for use in a cookie.
     */
    private function getCookieValue(): string
    {
        if (\PACKAGE_ID === 0) {
            return $this->sessionID;
        }

        return CryptoUtil::createSignedString(\pack(
            'Ca40C',
            2,
            $this->sessionID,
            $this->getCookieTimestep()
        ));
    }

    /**
     * Returns true if client provided a valid session cookie.
     */
    public function hasValidCookie(): bool
    {
        if (!$this->isPersisted) {
            return false;
        }

        return $this->getSessionIdFromCookie($this->getParsedCookieData()) === $this->sessionID;
    }

    /**
     * Returns false if the session was not stored yet, because guests receive a session
     * only once something needs to be stored.
     *
     * @since 6.3
     */
    public function isPersisted(): bool
    {
        return $this->isPersisted;
    }

    /**
     * @deprecated 5.4 - Sessions are managed automatically. Use loadFromCookie().
     */
    public function load(string $sessionEditorClassName, string $sessionID): void
    {
        $hasSession = false;
        if (!empty($sessionID)) {
            $hasSession = $this->getExistingSession($sessionID);
        }

        if (!$hasSession) {
            $this->create();
        }
    }

    /**
     * Loads the session matching the session cookie.
     */
    public function loadFromCookie(): void
    {
        $cookieData = $this->getParsedCookieData();
        $sessionID = $this->getSessionIdFromCookie($cookieData);

        $hasSession = false;
        if ($sessionID !== null && $sessionID !== '') {
            $hasSession = $this->getExistingSession($sessionID);
        }

        if ($hasSession) {
            $this->maybeRefreshCookie($cookieData);
        } elseif ($this->onDemand) {
            $this->initGuest();
            $this->startedWithoutSession = true;

            // Nothing replaces the cookie of a session that no longer exists, it would
            // otherwise remain until it expires and cost a lookup on every request.
            if (isset($_COOKIE[\COOKIE_PREFIX . 'user_session'])) {
                $this->expireCookie();
            }
        } else {
            $this->create();
        }
    }

    /**
     * Refreshes the session cookie, extending the expiry.
     *
     * @param array{timestep?: int} $cookieData
     */
    private function maybeRefreshCookie(array $cookieData): void
    {
        // Guests use short-lived sessions with an actual session cookie.
        if ($this->user->isGuest()) {
            return;
        }

        // No refresh is needed if the timestep matches up.
        if (isset($cookieData['timestep']) && $cookieData['timestep'] === $this->getCookieTimestep()) {
            return;
        }

        // Refresh the cookie.
        HeaderUtil::setCookie(
            'user_session',
            $this->getCookieValue(),
            \TIME_NOW + (self::USER_SESSION_LIFETIME + (7 * 86400))
        );
    }

    /**
     * Initializes session system.
     */
    public function initSession(): void
    {
        // assign language
        $languageID = $this->getVar('languageID') ?: $this->user->languageID;
        $this->languageID = $languageID ?: 0;

        // https://github.com/WoltLab/WCF/issues/2568
        if ($this->getVar('__wcfIsFirstVisit') === true) {
            $this->firstVisit = true;
            $this->unregister('__wcfIsFirstVisit');
        }
    }

    /**
     * Disables update on shutdown.
     */
    public function disableUpdate(bool $unlessVariablesHaveChanged = false): void
    {
        if ($unlessVariablesHaveChanged && $this->variablesChanged) {
            return;
        }

        $this->doNotUpdate = true;
    }

    /**
     * Disables page tracking.
     */
    public function disableTracking(): void
    {
        $this->disableTracking = true;
    }

    /**
     * Prevents a guest session that has not been stored yet from being stored during this
     * request. Variables can still be registered, but they only exist within the request
     * and no cookie is sent. Intended for requests that the client issues in the background.
     *
     * @since 6.3
     */
    public function disablePersistence(): void
    {
        if (!$this->isPersisted) {
            $this->disablePersistence = true;
        }
    }

    /**
     * Initializes security token.
     */
    private function initSecurityToken(): void
    {
        $xsrfToken = '';
        if (!$this->xsrfTokenDiscarded && !empty($_COOKIE['XSRF-TOKEN'])) {
            // We intentionally do not extract the signed value and instead just verify the correctness.
            //
            // The reason is that common JavaScript frameworks can use the contents of the `XSRF-TOKEN` cookie as-is,
            // without performing any processing on it, improving interoperability. Leveraging this JavaScript framework
            // feature requires the author of the controller to check the value within the `X-XSRF-TOKEN` request header
            // instead of the WoltLab Suite specific `t` parameter, though.
            //
            // The only reason we sign the cookie is that an XSS vulnerability or a rogue application on a subdomain
            // is not able to create a valid `XSRF-TOKEN`, e.g. by setting the `XSRF-TOKEN` cookie to the static
            // value `1234`, possibly allowing later exploitation.
            if (
                \PACKAGE_ID === 0
                || CryptoUtil::getValueFromSignedString($_COOKIE['XSRF-TOKEN']) !== null
            ) {
                $xsrfToken = $_COOKIE['XSRF-TOKEN'];
                $this->receivedXsrfCookie = true;
            }
        }

        if ($xsrfToken === '') {
            if (\PACKAGE_ID !== 0) {
                $xsrfToken = CryptoUtil::createSignedString(\random_bytes(16));
            } else {
                $xsrfToken = Hex::encode(\random_bytes(16));
            }

            // Guests without a session are protected by `isSameOriginRequest()` instead,
            // the cookie is sent once the session is persisted.
            if ($this->isPersisted) {
                $this->sendXsrfCookie($xsrfToken);
            }
        }

        $this->xsrfToken = $xsrfToken;
    }

    /**
     * Discards the token, the next call to `getSecurityToken()` generates a new one.
     */
    private function discardSecurityToken(): void
    {
        unset($this->xsrfToken);
        $this->receivedXsrfCookie = false;
        $this->xsrfTokenDiscarded = true;
    }

    private function expireXsrfCookie(): void
    {
        \header(
            'set-cookie: XSRF-TOKEN=; path=/; max-age=0' . (RouteHandler::secureConnection() ? '; secure' : ''),
            false
        );
    }

    private function sendXsrfCookie(string $xsrfToken): void
    {
        // We construct the cookie manually instead of using HeaderUtil::setCookie(), because:
        // 1) We don't want the prefix. The `XSRF-TOKEN` cookie name is a standard name across applications
        //    and it is supported by default in common JavaScript frameworks.
        // 2) We want to set the SameSite=lax parameter.
        // 3) We don't want the HttpOnly parameter.

        $sameSite = '; SameSite=lax';

        // Workaround for WebKit Bug #255524.
        // https://bugs.webkit.org/show_bug.cgi?id=255524
        $sameSite = '';

        \header(
            'set-cookie: XSRF-TOKEN=' . \rawurlencode($xsrfToken) . '; path=/' . (RouteHandler::secureConnection() ? '; secure' : '') . $sameSite,
            false
        );
    }

    /**
     * Returns security token.
     */
    public function getSecurityToken(): string
    {
        if (!isset($this->xsrfToken)) {
            $this->initSecurityToken();
        }

        return $this->xsrfToken;
    }

    /**
     * Validates the given security token, returns false if
     * given token is invalid.
     */
    public function checkSecurityToken(string $token): bool
    {
        // The output of CryptoUtil::createSignedString() is not url-safe. For compatibility
        // reasons the SECURITY_TOKEN in URLs might not be encoded, turning the '+' into a space.
        // Convert it back before comparing.
        $token = \str_replace(' ', '+', $token);

        if (\hash_equals($this->getSecurityToken(), $token)) {
            return true;
        }

        if ($this->startedWithoutSession && !$this->receivedXsrfCookie) {
            return $this->isSameOriginRequest();
        }

        return false;
    }

    /**
     * Returns true if the browser reports that the request was issued by this site.
     *
     * Requests lacking both `Sec-Fetch-Site` and `Origin` are rejected, the check must
     * fail closed. `same-site` is not sufficient, it includes other subdomains.
     */
    private function isSameOriginRequest(): bool
    {
        // Links and images in user generated content are same-origin too, only methods
        // that links and images cannot issue may pass.
        if (!\in_array($_SERVER['REQUEST_METHOD'] ?? '', ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return false;
        }

        $fetchSite = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
        if ($fetchSite !== '') {
            return $fetchSite === 'same-origin';
        }

        // Browsers without Fetch Metadata still send the origin with unsafe requests.
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin === '') {
            return false;
        }

        return \strtolower($origin) === \strtolower(RouteHandler::getHost());
    }

    /**
     * Registers a session variable.
     */
    public function register(string $key, mixed $value): void
    {
        $scope = $this->isACP ? 'acp' : 'frontend';

        // Only scalars can be skipped safely: objects, also inside arrays, are compared
        // by identity and an instance that was modified in place must still be written.
        if (
            (\is_scalar($value) || $value === null)
            && \array_key_exists($key, $this->variables[$scope] ?? [])
            && $this->variables[$scope][$key] === $value
        ) {
            return;
        }

        $this->variables[$scope][$key] = $value;
        $this->variablesChanged = true;

        $this->persist();
    }

    /**
     * Unsets a session variable.
     */
    public function unregister(string $key): void
    {
        $scope = $this->isACP ? 'acp' : 'frontend';

        if (!\array_key_exists($key, $this->variables[$scope] ?? [])) {
            return;
        }

        unset($this->variables[$scope][$key]);
        $this->variablesChanged = true;
    }

    /**
     * Returns the value of a session variable or `null` if the session
     * variable does not exist.
     */
    public function getVar(string $key): mixed
    {
        $scope = $this->isACP ? 'acp' : 'frontend';

        return $this->variables[$scope][$key] ?? null;
    }

    /**
     * Returns the user object of this session.
     */
    public function getUser(): User
    {
        return $this->user;
    }

    /**
     * Returns the session tracked for the users online list or `null` if there is none,
     * which applies to the ACP and to guests with on-demand sessions.
     *
     * @since 6.3
     */
    public function getLegacySession(): ?LegacySession
    {
        return $this->legacySession;
    }

    /**
     * Tries to read existing session identified by the given session id. Returns whether
     * a session could be found.
     */
    private function getExistingSession(string $sessionID): bool
    {
        // The user and the legacy session of a logged-in user are fetched along with
        // the session to save the queries, the columns are split up by their table.
        if ($this->isACP) {
            $sql = "SELECT      user_session.*, user_option_value.*, user_table.*
                    FROM        wcf1_user_session user_session
                    LEFT JOIN   wcf1_user user_table
                    ON          user_table.userID = user_session.userID
                    LEFT JOIN   wcf1_user_option_value user_option_value
                    ON          user_option_value.userID = user_table.userID
                    WHERE       user_session.sessionID = ?";
        } else {
            $sql = "SELECT      user_session.*, user_option_value.*, user_table.*, legacy_session.*
                    FROM        wcf1_user_session user_session
                    LEFT JOIN   wcf1_user user_table
                    ON          user_table.userID = user_session.userID
                    LEFT JOIN   wcf1_user_option_value user_option_value
                    ON          user_option_value.userID = user_table.userID
                    LEFT JOIN   wcf1_session legacy_session
                    ON          legacy_session.userID = user_session.userID
                    WHERE       user_session.sessionID = ?";
        }
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            $sessionID,
        ]);
        $tables = $statement->fetchSingleRowByTable();

        if ($tables === false) {
            return false;
        }

        $row = $tables['user_session'];

        // Check whether the session technically already expired.
        $lifetime = ($row['userID'] !== null ? self::USER_SESSION_LIFETIME : self::GUEST_SESSION_LIFETIME);
        if ($row['lastActivityTime'] < (\TIME_NOW - $lifetime)) {
            return false;
        }

        try {
            $variables = \unserialize($row['sessionVariables']);

            // Check whether the session variables became corrupted.
            if (!\is_array($variables)) {
                return false;
            }
        } catch (\Throwable $e) {
            return false;
        }

        $this->sessionID = $sessionID;
        $this->user = $row['userID'] === null
            ? User::getGuestUser()
            : new User(null, [...$tables['user_option_value'], ...$tables['user_table']]);
        $this->variables = $variables;
        $this->isPersisted = true;

        // Update ipAddress, userAgent and lastActivityTime only once per minute to
        // reduce write traffic to the hot 'user_session' table.
        //
        // The former two fields are not going to rapidly change and the latter is just
        // used for session expiry, where accuracy to the second is not required.
        if ($row['lastActivityTime'] < (\TIME_NOW - 60)) {
            $sql = "UPDATE  wcf1_user_session
                    SET     ipAddress = ?,
                            userAgent = ?,
                            lastActivityTime = ?
                    WHERE   sessionID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([
                UserUtil::getIpAddress(),
                UserUtil::getUserAgent(),
                \TIME_NOW,
                $this->sessionID,
            ]);
        }

        // Guests with on-demand sessions are not tracked in the users online list.
        if (!$this->isACP && ($row['userID'] !== null || !$this->onDemand)) {
            if ($row['userID'] !== null) {
                $this->legacySession = $tables['legacy_session']['sessionID'] !== null
                    ? new LegacySession(null, $tables['legacy_session'])
                    : null;
            } else {
                $this->legacySession = $this->fetchLegacySession($row['userID'], $row['sessionID']);
            }

            // The legacy session already stores the spider identifier, the detection is only
            // required without one. Spiders share a single legacy session that can belong to
            // a different session id.
            $spiderIdentifier = null;
            if ($this->legacySession === null && $row['userID'] === null) {
                $spiderIdentifier = SpiderHandler::getInstance()->getIdentifier(UserUtil::getUserAgent());
                if ($spiderIdentifier !== null) {
                    $this->legacySession = $this->getSpiderLegacySession($spiderIdentifier);
                }
            }

            if ($this->legacySession === null) {
                try {
                    $this->legacySession = $this->createLegacySession($spiderIdentifier);
                } catch (DatabaseQueryExecutionException $e) {
                    // Creation of the legacy session might fail due to duplicate key errors for
                    // concurrent requests.
                    if ((int)$e->getCode() === 23000 && (int)$e->getDriverCode() === 1062) {
                        // Attempt to load the legacy session once again. If the legacy session for some
                        // reason *still* is null then we simply continue without a legacy session. It is
                        // not required for proper request processing and consumers of the values stored
                        // within the legacy session (`page*`) cannot rely on any (valid) values being stored
                        // anyway.
                        $this->legacySession = $this->fetchLegacySession($row['userID'], $row['sessionID']);
                    } else {
                        throw $e;
                    }
                }
            }
        }

        return true;
    }

    /**
     * Creates a new session.
     *
     * @param int $cookieExpires expiry of the session cookie, `0` for a cookie that ends with the browser session
     */
    private function create(int $cookieExpires = 0): void
    {
        $this->initGuest();
        $this->store($cookieExpires);
    }

    /**
     * Initializes a guest session that only exists within this request.
     */
    private function initGuest(): void
    {
        $this->variables = [
            'frontend' => [],
            'acp' => [],
        ];
        $this->user = User::getGuestUser();
        $this->firstVisit = true;
        $this->legacySession = null;
        $this->isPersisted = false;
    }

    /**
     * Stores the session and sends the session cookie, unless this already happened.
     *
     * Sessions are stored implicitly once a variable is registered or the session id is
     * read. Call this method only if a later request depends on the session cookie being
     * present, without anything being stored yet.
     *
     * @throws \LogicException if the headers were already sent
     * @since 6.3
     */
    public function persist(): void
    {
        $this->store(0);
    }

    /**
     * @param int $cookieExpires expiry of the session cookie, `0` for a cookie that ends with the browser session
     */
    private function store(int $cookieExpires): void
    {
        if ($this->isPersisted) {
            return;
        }

        if ($this->disablePersistence) {
            // Code reading the session id still receives one, it is just never stored.
            $this->sessionID ??= $this->generateSessionID();

            return;
        }

        if ($this->onDemand && \headers_sent($file, $line)) {
            throw new \LogicException(\sprintf(
                "Unable to start the session, output was already sent at %s:%d.",
                $file,
                $line
            ));
        }

        $this->sessionID = $this->generateSessionID();

        // Maintain legacy session table for users online list.
        $trackGuest = !$this->isACP && !$this->onDemand;

        $spiderIdentifier = null;
        if ($trackGuest) {
            $spiderIdentifier = SpiderHandler::getInstance()->getIdentifier(UserUtil::getUserAgent());
            if ($spiderIdentifier !== null) {
                $this->legacySession = $this->getSpiderLegacySession($spiderIdentifier);
            }
        }

        // Committing both sessions at once saves a log flush for every new visitor.
        WCF::getDB()->beginTransaction();
        try {
            $sql = "INSERT INTO wcf1_user_session
                                (sessionID, ipAddress, userAgent, creationTime, lastActivityTime, sessionVariables)
                    VALUES      (?, ?, ?, ?, ?, ?)";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([
                $this->sessionID,
                UserUtil::getIpAddress(),
                UserUtil::getUserAgent(),
                \TIME_NOW,
                \TIME_NOW,
                \serialize($this->variables),
            ]);

            if ($trackGuest && $this->legacySession === null) {
                $this->legacySession = $this->createLegacySession($spiderIdentifier);
            }

            WCF::getDB()->commitTransaction();
        } catch (\Throwable $e) {
            WCF::getDB()->rollBackTransaction();

            throw $e;
        }

        HeaderUtil::setCookie(
            "user_session",
            $this->getCookieValue(),
            $cookieExpires
        );

        // Read before the session counts as persisted, otherwise `initSecurityToken()` would send the cookie a second time.
        $xsrfToken = $this->getSecurityToken();
        if (!$this->receivedXsrfCookie) {
            $this->sendXsrfCookie($xsrfToken);
        }

        $this->isPersisted = true;

        // The variables were written by the insert above.
        $this->variablesChanged = false;

        if ($this->onDemand && \ENABLE_DEBUG_MODE !== 0) {
            \header('x-session-started-by: ' . $this->getSessionStarter(), false);
        }
    }

    /**
     * Returns the method that caused the session to be started on demand.
     */
    private function getSessionStarter(): string
    {
        $trace = \debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS);
        for ($i = 0, $length = \count($trace) - 1; $i < $length; $i++) {
            if (($trace[$i]['class'] ?? '') === self::class && ($trace[$i + 1]['class'] ?? '') !== self::class) {
                $caller = $trace[$i + 1];

                return isset($caller['class']) ? $caller['class'] . '::' . $caller['function'] : $caller['function'];
            }
        }

        return 'unknown';
    }

    /**
     * Generates a session ID that starts with its creation time, keeping inserts into
     * the primary key of `wcf1_user_session` close to sequential.
     *
     * Format: 4 bytes of seconds and 1 byte of 1/256 second steps as Base16, followed by
     * 17 random bytes (136 bits) as Base32 and the format version `V2`.
     */
    private function generateSessionID(): string
    {
        // Both parts must come from the same clock reading, `TIME_NOW` is fixed at
        // the start of the request and would break the ordering within a second.
        $now = \microtime(true);
        $seconds = (int)$now;

        return Hex::encode(\pack('NC', $seconds, (int)(($now - $seconds) * 256)))
            . \substr(Base32::encode(\random_bytes(17)), 0, 28)
            . 'V2';
    }

    /**
     * Returns the existing legacy session that is shared by all guest sessions of the given spider.
     */
    private function getSpiderLegacySession(string $spiderIdentifier): ?LegacySession
    {
        // Order by lastActivityTime to maintain a stable selection in case duplicates exist for some reason.
        $sql = "SELECT      *
                FROM        wcf1_session
                WHERE       spiderIdentifier = ?
                        AND userID IS NULL
                ORDER BY    lastActivityTime DESC";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$spiderIdentifier]);

        return $statement->fetchSingleObject(LegacySession::class);
    }

    /**
     * Returns the legacy session of the given user, or of the given session for guests.
     */
    private function fetchLegacySession(?int $userID, string $sessionID): ?LegacySession
    {
        $condition = new PreparedStatementConditionBuilder();

        if ($userID !== null) {
            // The `userID IS NOT NULL` condition technically is redundant, but is added for
            // clarity and consistency with the guest case below.
            $condition->add('userID IS NOT NULL');
            $condition->add('userID = ?', [$userID]);
        } else {
            $condition->add('userID IS NULL');
            $condition->add('sessionID = ?', [$sessionID]);
        }

        $sql = "SELECT  *
                FROM    wcf1_session
                {$condition}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($condition->getParameters());

        return $statement->fetchSingleObject(LegacySession::class);
    }

    private function createLegacySession(?string $spiderIdentifier): LegacySession
    {
        // save session
        $sessionData = [
            'sessionID' => $this->sessionID,
            'userID' => $this->user->isGuest() ? null : $this->user->userID,
            'ipAddress' => UserUtil::getIpAddress(),
            'userAgent' => UserUtil::getUserAgent(),
            'lastActivityTime' => \TIME_NOW,
            'requestURI' => UserUtil::getRequestURI(),
            'requestMethod' => !empty($_SERVER['REQUEST_METHOD']) ? \substr($_SERVER['REQUEST_METHOD'], 0, 7) : '',
            'spiderIdentifier' => $spiderIdentifier,
        ];

        // The values are already truncated to fit their columns; reading the row
        // back would only yield the same data at the cost of another query.
        SessionEditor::fastCreate($sessionData);

        return new LegacySession(null, $sessionData);
    }

    /**
     * Returns the value of the permission with the given name.
     */
    public function getPermission(string $permission): mixed
    {
        $this->loadGroupData();

        if (!isset($this->groupData[$permission])) {
            return false;
        }

        return $this->groupData[$permission];
    }

    /**
     * Returns true if the active user has the given permission.
     * Only works for boolean permisions.
     *
     * @throws \BadMethodCallException
     * @since 6.3
     */
    public function hasPermission(string $permission): bool
    {
        $result = $this->getPermission($permission);
        if ($result === true || $result === 1 || $result === '1') {
            return true;
        } else if ($result === false || $result === 0 || $result === '0') {
            return false;
        }

        throw new \BadMethodCallException("'{$permission}' is not a boolean permission");
    }

    /**
     * Returns true if a permission was set to 'Never'. This is required to preserve
     * compatibility, while preventing ACLs from overruling a 'Never' setting.
     */
    public function getNeverPermission(string $permission): bool
    {
        $this->loadGroupData();

        return isset($this->groupData['__never'][$permission]);
    }

    /**
     * Checks if the active user has the given permissions and throws a
     * PermissionDeniedException if that isn't the case.
     *
     * @param non-empty-list<string> $permissions list of permissions where each one must pass
     * @throws PermissionDeniedException
     */
    public function checkPermissions(array $permissions): void
    {
        foreach ($permissions as $permission) {
            if (!$this->hasPermission($permission)) {
                throw new PermissionDeniedException();
            }
        }
    }

    /**
     * Loads group data from cache.
     */
    private function loadGroupData(): void
    {
        if ($this->groupData !== null) {
            return;
        }

        // work-around for setup process (package wcf does not exist yet)
        if (\PACKAGE_ID === 0) {
            $sql = "SELECT  groupID
                    FROM    wcf1_user_to_group
                    WHERE   userID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([$this->user->userID]);
            $groupIDs = $statement->fetchAll(\PDO::FETCH_COLUMN);
        } else {
            $groupIDs = $this->user->getGroupIDs();
        }

        // get group data from cache
        $this->groupData = UserGroupPermissionCacheBuilder::getInstance()->getData($groupIDs);
    }

    /**
     * @return int[]
     * @deprecated 6.0 Use User::getLanguageIDs() instead.
     */
    public function getLanguageIDs(): array
    {
        if ($this->user->isGuest()) {
            return [];
        }

        return $this->user->getLanguageIDs();
    }

    /**
     * If multi-factor authentication is enabled for the given user then
     * - the userID will be stored in the session variables, and
     * - `true` is returned.
     * Otherwise,
     * - `changeUser()` will be called, and
     * - `false` is returned.
     *
     * If `true` is returned you should perform a redirect to `MultifactorAuthenticationForm`.
     *
     * @since 5.4
     */
    public function changeUserAfterMultifactorAuthentication(User $user): bool
    {
        if ($user->multifactorActive !== 0) {
            $this->register(self::CHANGE_USER_AFTER_MULTIFACTOR_KEY, [
                'userId' => $user->userID,
                'expires' => \TIME_NOW + self::PENDING_USER_LIFETIME,
            ]);
            $this->setLanguageID($user->languageID);

            return true;
        } else {
            $this->changeUser($user);

            return false;
        }
    }

    /**
     * Applies the pending user change, calling `changeUser()` for the user returned
     * by `getPendingUserChange()`.
     *
     * As a safety check you must provide the `$expectedUser` as a parameter, it must match the
     * data stored within the session.
     *
     * @throws \RuntimeException If the `$expectedUser` does not match.
     * @throws \BadMethodCallException If `getPendingUserChange()` returns `null`.
     * @see SessionHandler::getPendingUserChange()
     * @since 5.4
     */
    public function applyPendingUserChange(User $expectedUser): void
    {
        $user = $this->getPendingUserChange();
        $this->clearPendingUserChange();

        if ($user === null) {
            throw new \BadMethodCallException('No pending user change.');
        }

        if ($user->userID !== $expectedUser->userID) {
            throw new \RuntimeException('Mismatching expectedUser.');
        }

        $this->changeUser($user);
    }

    /**
     * Returns the pending user change initiated by `changeUserAfterMultifactorAuthentication()`.
     *
     * @see SessionHandler::changeUserAfterMultifactorAuthentication()
     * @since 5.4
     */
    public function getPendingUserChange(): ?User
    {
        $data = $this->getVar(self::CHANGE_USER_AFTER_MULTIFACTOR_KEY);
        if ($data === null) {
            return null;
        }

        $userId = $data['userId'];
        $expires = $data['expires'];

        if ($expires < \TIME_NOW) {
            return null;
        }

        $user = new User($userId);

        if ($user->isGuest()) {
            return null;
        }

        return $user;
    }

    /**
     * Clears a pending user change, reverses the effects of `changeUserAfterMultifactorAuthentication()`.
     *
     * @see SessionHandler::changeUserAfterMultifactorAuthentication()
     * @since 5.4
     */
    public function clearPendingUserChange(): void
    {
        $this->unregister(self::CHANGE_USER_AFTER_MULTIFACTOR_KEY);
    }

    /**
     * Stores a new user object in this session, e.g. a user was guest because not
     * logged in, after the login his old session is used to store his full data.
     *
     * @param $hideSession if true, database won't be updated
     */
    public function changeUser(User $user, bool $hideSession = false): void
    {
        $eventParameters = ['user' => $user, 'hideSession' => $hideSession];

        EventHandler::getInstance()->fireAction($this, 'beforeChangeUser', $eventParameters);

        $user = $eventParameters['user'];
        $hideSession = $eventParameters['hideSession'];

        // skip changeUserVirtual, if session will not be persistent anyway
        if ($hideSession !== true) {
            $this->changeUserVirtual($user);
        }

        // update user reference
        $this->user = $user;

        // reset caches
        $this->groupData = null;
        $this->languageID = $this->user->languageID ?: 0;

        // change language
        WCF::setLanguage($this->languageID ?: 0);

        // in some cases the language id can be stuck in the session variables
        $this->unregister('languageID');

        EventHandler::getInstance()->fireAction($this, 'afterChangeUser');
    }

    /**
     * Changes the user stored in the session.
     */
    private function changeUserVirtual(User $user): void
    {
        $event = new PreserveVariablesCollecting();
        EventHandler::getInstance()->fire($event);

        $saveVars = [];
        foreach ($event->keys as $key) {
            if ($this->getVar($key) === null) {
                continue;
            }

            $saveVars[$key] = $this->getVar($key);
        }

        // We must delete the old session to not carry over any state across different users.
        // On login the cookies are replaced below, expiring them would only add redundant
        // headers.
        $this->deleteSession($user->isGuest());

        // If the target user is a registered user ...
        if (!$user->isGuest()) {
            // ... we rotate the XSRF token, a token known before the login must not remain valid ...
            $this->discardSecurityToken();

            // ... we create a new session with a new session ID and a long-lived cookie ...
            $this->create(\TIME_NOW + (self::USER_SESSION_LIFETIME + (7 * 86400)));

            // ... delete the newly created legacy session ...
            $sql = "DELETE FROM wcf1_session
                    WHERE       sessionID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([$this->sessionID]);

            // ... perform the login ...
            $sql = "UPDATE  wcf1_user_session
                    SET     userID = ?
                    WHERE   sessionID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([
                $user->userID,
                $this->sessionID,
            ]);

            // ... delete any user sessions exceeding the limit ...
            $sql = "SELECT  all_sessions.sessionID
                    FROM    wcf1_user_session all_sessions
                    LEFT JOIN (
                        SELECT      sessionID
                        FROM        wcf1_user_session
                        WHERE       userID = ?
                        ORDER BY    lastActivityTime DESC
                        LIMIT       ?
                    ) newest_sessions
                    ON      newest_sessions.sessionID = all_sessions.sessionID
                    WHERE   all_sessions.userID = ?
                        AND newest_sessions.sessionID IS NULL";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([
                $user->userID,
                self::USER_SESSION_LIMIT,
                $user->userID,
            ]);
            foreach ($statement->fetchAll(\PDO::FETCH_COLUMN) as $sessionID) {
                $this->deleteUserSession($sessionID);
            }

            // ... and reload the session with the updated information.
            $hasSession = $this->getExistingSession($this->sessionID);

            if (!$hasSession) {
                throw new \LogicException('Unreachable');
            }

            foreach ($saveVars as $key => $value) {
                $this->register($key, $value);
            }
        }
    }

    /**
     * Checks whether the user needs to authenticate themselves once again
     * to access a security critical area.
     *
     * If `true` is returned you should perform a redirect to `ReAuthenticationForm`,
     * otherwise the user is sufficiently authenticated and may proceed.
     *
     * @throws \BadMethodCallException If the current user is a guest.
     * @since 5.4
     */
    public function needsReauthentication(): bool
    {
        if ($this->getUser()->isGuest()) {
            throw new \BadMethodCallException('The current user is a guest.');
        }

        // Reauthentication for third party authentication is not supported.
        if ($this->getUser()->authData !== '') {
            return false;
        }

        $data = $this->getVar(self::REAUTHENTICATION_KEY);

        // Request a new authentication if no stored information is available.
        if ($data === null) {
            return true;
        }

        $lastAuthentication = $data['lastAuthentication'];
        $lastCheck = $data['lastCheck'];

        // Request a new authentication if the hard limit since the last authentication
        // is exceeded.
        if ($lastAuthentication < (\TIME_NOW - self::REAUTHENTICATION_HARD_LIMIT)) {
            return true;
        }

        $softLimit = self::REAUTHENTICATION_SOFT_LIMIT;
        if ($this->isACP) {
            $softLimit = $this->getAcpReauthenticationSoftLimit();
        }

        // Request a new authentication if the soft limit since the last authentication
        // is exceeded ...
        if ($lastAuthentication < (\TIME_NOW - $softLimit)) {
            // ... and the grace period since the last check is also exceeded.
            if ($_POST === [] || $lastCheck < (\TIME_NOW - self::REAUTHENTICATION_GRACE_PERIOD)) {
                return true;
            }

            // Check if the current request is a POST request against the
            // ACP's ReauthenticationForm which must ignore the soft limit
            // to allow a reauthentication.
            //
            // Without this exception the user will end up in a loop where
            // the POST to submit the reauthentication will determine that
            // no reauthentication is required and redirect to the admin
            // panel instead. This in turn will be a GET request, asking
            // for a reauthentication again and thus close the loop.
            $className = RequestHandler::getInstance()->getActiveRequest()?->getClassName();
            if ($className !== null && \is_subclass_of($className, \wcf\form\ReauthenticationForm::class)) {
                return true;
            }
        }

        // If we reach this point we determined that a new authentication is not necessary.
        \assert(
            ($lastAuthentication >= \TIME_NOW - $softLimit)
                || ($lastAuthentication >= \TIME_NOW - self::REAUTHENTICATION_HARD_LIMIT
                    && $lastCheck >= \TIME_NOW - self::REAUTHENTICATION_GRACE_PERIOD)
        );

        // Update the lastCheck timestamp to make sure that the grace period works properly.
        //
        // The grace period allows the user to complete their action if the soft limit
        // expires between loading a form and actually submitting that form, provided that
        // the user does not take longer than the grace period to fill in the form.
        $data['lastCheck'] = \TIME_NOW;
        $this->register(self::REAUTHENTICATION_KEY, $data);

        return false;
    }

    /**
     * Checks whether the user needs to authenticate themselves once again for
     * the ACP, regardless of whether the active request is an ACP request.
     *
     * API requests are processed as frontend requests even if they were sent by a
     * page of the ACP, `needsReauthentication()` would evaluate the independent
     * reauthentication of the frontend instead.
     *
     * @throws \BadMethodCallException If the current user is a guest.
     * @see SessionHandler::needsReauthentication()
     * @since 6.3
     */
    public function needsAcpReauthentication(): bool
    {
        if ($this->getUser()->isGuest()) {
            throw new \BadMethodCallException('The current user is a guest.');
        }

        // Reauthentication for third party authentication is not supported.
        if ($this->getUser()->authData !== '') {
            return false;
        }

        $data = $this->variables['acp'][self::REAUTHENTICATION_KEY] ?? null;
        if ($data === null) {
            return true;
        }

        if ($data['lastAuthentication'] < (\TIME_NOW - self::REAUTHENTICATION_HARD_LIMIT)) {
            return true;
        }

        if ($data['lastAuthentication'] < (\TIME_NOW - $this->getAcpReauthenticationSoftLimit())) {
            // The grace period applies to all requests, because a page that is already open
            // can follow up on an action with further requests, such as refreshing a list.
            // It is not extended by these requests to keep it from being prolonged forever.
            return $data['lastCheck'] < (\TIME_NOW - self::REAUTHENTICATION_GRACE_PERIOD);
        }

        // Storing the session variables overwrites the changes of concurrent requests,
        // the accuracy of the last check does not warrant doing this for every request.
        if ($data['lastCheck'] < (\TIME_NOW - 60)) {
            $this->variables['acp'][self::REAUTHENTICATION_KEY]['lastCheck'] = \TIME_NOW;
            $this->variablesChanged = true;
        }

        return false;
    }

    private function getAcpReauthenticationSoftLimit(): int
    {
        // If both the debug mode and the developer tools are enabled the
        // reauthentication soft limit within the ACP matches the hard limit.
        //
        // This allows for a continous access to the ACP and specifically the
        // developer tools within a single workday without needing to re-login
        // just because one spent 15 minutes within the IDE.
        if (\ENABLE_DEBUG_MODE !== 0 && \ENABLE_DEVELOPER_TOOLS !== 0) {
            return self::REAUTHENTICATION_HARD_LIMIT;
        }

        return self::REAUTHENTICATION_SOFT_LIMIT_ACP;
    }

    /**
     * Registers that the user performed reauthentication successfully.
     *
     * This method should be considered to be semi-public and is intended to be used
     * by `ReAuthenticationForm` only.
     *
     * @throws \BadMethodCallException If the current user is a guest.
     * @see SessionHandler::needsReauthentication()
     * @since 5.4
     */
    public function registerReauthentication(): void
    {
        if ($this->getUser()->isGuest()) {
            throw new \BadMethodCallException('The current user is a guest.');
        }

        $this->register(self::REAUTHENTICATION_KEY, [
            'lastAuthentication' => \TIME_NOW,
            'lastCheck' => \TIME_NOW,
        ]);
    }

    /**
     * Clears that the user performed reauthentication successfully.
     *
     * After this method is called `needsReauthentication()` will return true until
     * `registerReauthentication()` is called again.
     *
     * @throws \BadMethodCallException If the current user is a guest.
     * @see SessionHandler::needsReauthentication()
     * @see SessionHandler::registerReauthentication()
     * @since 5.4
     */
    public function clearReauthentication(): void
    {
        if ($this->getUser()->isGuest()) {
            throw new \BadMethodCallException('The current user is a guest.');
        }

        $this->unregister(self::REAUTHENTICATION_KEY);
    }

    /**
     * Updates user session on shutdown.
     */
    public function update(): void
    {
        if ($this->doNotUpdate || !$this->isPersisted) {
            return;
        }

        if ($this->variablesChanged) {
            $sql = "UPDATE  wcf1_user_session
                    SET     sessionVariables = ?
                    WHERE   sessionID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([
                \serialize($this->variables),
                $this->sessionID,
            ]);

            // Reset the flag, because the variables are no longer dirty.
            $this->variablesChanged = false;
        }

        // The page location is only stored in the legacy session, resolving it loads the page cache.
        if ($this->legacySession === null) {
            return;
        }

        $data = [
            'ipAddress' => UserUtil::getIpAddress(),
            'userAgent' => UserUtil::getUserAgent(),
            'requestURI' => UserUtil::getRequestURI(),
            'requestMethod' => !empty($_SERVER['REQUEST_METHOD']) ? \substr($_SERVER['REQUEST_METHOD'], 0, 7) : '',
            'lastActivityTime' => \TIME_NOW,
            'sessionID' => $this->sessionID,
        ];
        if (!\class_exists('wcf\system\CLIWCF', false) && !$this->disableTracking) {
            $pageLocations = PageLocationManager::getInstance()->getLocations();
            if (isset($pageLocations[0])) {
                $data['pageID'] = $pageLocations[0]['pageID'];
                $data['pageObjectID'] = ($pageLocations[0]['pageObjectID'] ?: null);
                $data['parentPageID'] = null;
                $data['parentPageObjectID'] = null;

                for ($i = 1, $length = \count($pageLocations); $i < $length; $i++) {
                    if (!empty($pageLocations[$i]['useAsParentLocation'])) {
                        $data['parentPageID'] = $pageLocations[$i]['pageID'];
                        $data['parentPageObjectID'] = ($pageLocations[$i]['pageObjectID'] ?: null);
                        break;
                    }
                }
            }
        }

        if ($this->legacySessionNeedsUpdate($data)) {
            $sessionEditor = new SessionEditor($this->legacySession);
            $sessionEditor->update($data);
        }
    }

    /**
     * Returns whether the legacy session must be written to reflect the given data.
     *
     * Columns other than the session id and the page location are only informational
     * and may lag behind by up to one minute, reducing the write traffic in the same
     * way as for `wcf1_user_session`.
     *
     * @param array<string, mixed> $data
     */
    private function legacySessionNeedsUpdate(array $data): bool
    {
        \assert($this->legacySession !== null);

        if ($this->legacySession->lastActivityTime < (\TIME_NOW - 60)) {
            return true;
        }

        // The session id must be kept in sync for spiders sharing a single legacy session,
        // otherwise every request of theirs has to look it up by the spider identifier.
        foreach (['sessionID', 'pageID', 'pageObjectID', 'parentPageID', 'parentPageObjectID'] as $column) {
            if (\array_key_exists($column, $data) && $data[$column] !== $this->legacySession->{$column}) {
                return true;
            }
        }

        return false;
    }

    /**
     * Deletes this session and its related data.
     */
    public function delete(): void
    {
        $this->deleteSession(true);
    }

    private function deleteSession(bool $expireCookies): void
    {
        // clear storage
        if (!$this->user->isGuest()) {
            self::resetSessions([$this->user->userID]);

            // update last activity time
            UserBuilder::forUpdate($this->user)
                ->setLastActivityTime(\TIME_NOW)
                ->update();
        }

        if ($this->isPersisted) {
            $this->deleteUserSession($this->sessionID);

            if ($this->onDemand && $expireCookies) {
                $this->expireCookie();
                $this->expireXsrfCookie();
                $this->discardSecurityToken();
            }
        }

        if ($this->onDemand) {
            // A session that is started later in this request must not inherit the state
            // of the deleted one.
            $this->variables = [
                'frontend' => [],
                'acp' => [],
            ];
            $this->variablesChanged = false;
            $this->legacySession = null;
            $this->isPersisted = false;
        }
    }

    /**
     * Instructs the client to delete the session cookie.
     */
    private function expireCookie(): void
    {
        HeaderUtil::setCookie('user_session', '', \TIME_NOW - 86400);
    }

    /**
     * Prunes expired sessions.
     */
    public function prune(): void
    {
        $sql = "DELETE FROM wcf1_user_session
                WHERE       (lastActivityTime < ? AND userID IS NULL)
                         OR (lastActivityTime < ? AND userID IS NOT NULL)";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            \TIME_NOW - self::GUEST_SESSION_LIFETIME,
            \TIME_NOW - self::USER_SESSION_LIFETIME,
        ]);

        // Legacy sessions live 120 minutes, they will be re-created on demand.
        $sql = "DELETE FROM wcf1_session
                WHERE       lastActivityTime < ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            \TIME_NOW - (3600 * 2),
        ]);
    }

    /**
     * Deletes this session if:
     * - it is newly created in this request, and
     * - it belongs to a guest.
     *
     * This method is useful if you have controllers that are likely to be
     * accessed by a user agent that is not going to re-use sessions (e.g.
     * curl in a cronjob). It immediately remove the session that was created
     * just for that request and that is not going to be used ever again.
     *
     * @since 5.2
     */
    public function deleteIfNew(): void
    {
        if ($this->isFirstVisit() && $this->getUser()->isGuest()) {
            $this->delete();
        }
    }

    /**
     * Returns currently active language id.
     */
    public function getLanguageID(): int
    {
        return $this->languageID;
    }

    /**
     * Sets the currently active language id.
     */
    public function setLanguageID(int $languageID): void
    {
        $this->languageID = $languageID;

        // Spiders follow the links of the language chooser, each of them would start a session.
        if (!$this->isPersisted && $this->detectSpider() !== null) {
            return;
        }

        $this->register('languageID', $this->languageID);
    }

    /**
     * Guests with on-demand sessions have no legacy session that stores the identifier.
     */
    private function detectSpider(): ?string
    {
        if (!isset($this->detectedSpiderIdentifier)) {
            $this->detectedSpiderIdentifier = SpiderHandler::getInstance()->getIdentifier(UserUtil::getUserAgent()) ?? false;
        }

        return $this->detectedSpiderIdentifier === false ? null : $this->detectedSpiderIdentifier;
    }

    /**
     * Resets session-specific storage data.
     *
     * @param int[] $userIDs
     * @deprecated 6.1 see https://github.com/WoltLab/WCF/pull/3767
     */
    public static function resetSessions(array $userIDs = []): void
    {
        if ($userIDs !== []) {
            UserStorageHandler::getInstance()->reset($userIDs, 'groupIDs');
            UserStorageHandler::getInstance()->reset($userIDs, 'languageIDs');
        } else {
            UserStorageHandler::getInstance()->resetAll('groupIDs');
            UserStorageHandler::getInstance()->resetAll('languageIDs');
        }
    }

    /**
     * Returns true if this is a new session.
     */
    public function isFirstVisit(): bool
    {
        return $this->firstVisit;
    }

    /**
     * Returns all sessions for a specific user.
     *
     * @return      Session[]
     * @throws      \InvalidArgumentException if the given user is a guest.
     * @since       5.4
     */
    public function getUserSessions(User $user): array
    {
        if ($user->isGuest()) {
            throw new \InvalidArgumentException("The given user is a guest.");
        }

        $sql = "SELECT  *
                FROM    wcf1_user_session
                WHERE   userID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$user->userID]);

        $sessions = [];
        while ($row = $statement->fetchArray()) {
            $sessions[] = new Session($row);
        }

        return $sessions;
    }

    /**
     * Deletes the sessions for a specific user, except the session with the given session id.
     *
     * If the given session id is `null` or unknown, all sessions of the user will be deleted.
     *
     * @throws      \InvalidArgumentException if the given user is a guest.
     * @since       5.4
     */
    public function deleteUserSessionsExcept(User $user, ?string $sessionID = null): void
    {
        if ($user->isGuest()) {
            throw new \InvalidArgumentException("The given user is a guest.");
        }

        $conditionBuilder = new PreparedStatementConditionBuilder();
        $conditionBuilder->add('userID = ?', [$user->userID]);

        if ($sessionID !== null) {
            $conditionBuilder->add('sessionID <> ?', [$sessionID]);
        }

        $sql = "DELETE FROM wcf1_user_session
                {$conditionBuilder}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditionBuilder->getParameters());

        // Delete legacy session.
        $sql = "DELETE FROM wcf1_session
                {$conditionBuilder}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditionBuilder->getParameters());
    }

    /**
     * Deletes a session with the given session ID.
     *
     * @since       5.4
     */
    public function deleteUserSession(string $sessionID): void
    {
        WCF::getDB()->beginTransaction();
        try {
            $sql = "DELETE FROM wcf1_user_session
                    WHERE       sessionID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([$sessionID]);

            // Delete legacy session.
            $sql = "DELETE FROM wcf1_session
                    WHERE       sessionID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([$sessionID]);

            WCF::getDB()->commitTransaction();
        } catch (\Throwable $e) {
            WCF::getDB()->rollBackTransaction();

            throw $e;
        }
    }

    /**
     * Returns the session variables.
     *
     * @return array<string, mixed>
     * @since 6.1
     */
    public function getVariables(): array
    {
        $scope = $this->isACP ? 'acp' : 'frontend';

        return $this->variables[$scope] ?? [];
    }
}
