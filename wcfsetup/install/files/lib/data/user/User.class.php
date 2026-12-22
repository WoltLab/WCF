<?php

namespace wcf\data\user;

use wcf\data\CollectionDatabaseObject;
use wcf\data\DatabaseObject;
use wcf\data\IPopoverObject;
use wcf\data\IUserContent;
use wcf\data\language\Language;
use wcf\data\trophy\Trophy;
use wcf\data\user\avatar\AvatarDecorator;
use wcf\data\user\group\UserGroup;
use wcf\data\user\option\UserOption;
use wcf\data\user\rank\UserRank;
use wcf\event\user\UserEmailConfirmationChecking;
use wcf\event\user\UserPrivacySettingChecking;
use wcf\page\UserPage;
use wcf\system\cache\builder\UserOptionCacheBuilder;
use wcf\system\event\EventHandler;
use wcf\system\language\LanguageFactory;
use wcf\system\request\IRouteController;
use wcf\system\request\LinkHandler;
use wcf\system\user\authentication\password\algorithm\DoubleBcrypt;
use wcf\system\user\authentication\password\PasswordAlgorithmManager;
use wcf\system\user\storage\UserStorageHandler;
use wcf\system\WCF;
use wcf\util\UserUtil;

/**
 * Represents a user.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2020 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @property-read   int     $userID                 unique id of the user
 * @property-read   string  $username               name of the user
 * @property-read   string  $email                  email address of the user
 * @property-read   string  $password               double salted hash of the user's password
 * @property-read   string  $accessToken            token used for access authentication, for example used by feed pages
 * @property-read   int     $languageID             id of the interface language used by the user
 * @property-read   int     $registrationDate       timestamp at which the user has registered/has been created
 * @property-read   int     $styleID                id of the style used by the user
 * @property-read   0|1     $banned                 is `1` if the user is banned, otherwise `0`
 * @property-read   ?string $banReason              reason why the user is banned
 * @property-read   int     $banExpires             timestamp at which the banned user is automatically unbanned
 * @property-read   int     $activationCode         flag which determines, whether the user is activated (for legacy reasons an random integer, if the user is *not* activated)
 * @property-read   ?string $emailConfirmed         code sent to the user's email address used for account activation or null if the email is confirmed
 * @property-read   int     $lastLostPasswordRequestTime    timestamp at which the user has reported that they lost their password or 0 if password has not been reported as lost
 * @property-read   ?string $lostPasswordKey        SHA-256 hash of the code used for authenticating setting new password after password loss or empty if password has not been reported as lost
 * @property-read   int     $lastUsernameChange     timestamp at which the user changed their name the last time or 0 if username has not been changed
 * @property-read   string  $newEmail               new email address of the user that has to be manually confirmed or empty if no new email address has been set
 * @property-read   string  $oldUsername            previous name of the user or empty if they have had no previous name
 * @property-read   int     $quitStarted            timestamp at which the user terminated their account
 * @property-read   int     $reactivationCode       code used for authenticating setting new email address or empty if no new email address has been set
 * @property-read   string  $registrationIpAddress  ip address of the user at the time of registration or empty if user has been created manually or if no ip address are logged
 * @property-read   ?int    $avatarID               id of the user's avatar or null if they have no avatar
 * @property-read   ?int    $avatarFileID           id of the user's avatar core file or null if they have no avatar
 * @property-read   ?string $avatarPathname         pathname of the user's avatar relative to the core itself
 * @property-read   0|1     $disableAvatar          is `1` if the user's avatar has been disabled, otherwise `0`
 * @property-read   ?string $disableAvatarReason    reason why the user's avatar is disabled
 * @property-read   int     $disableAvatarExpires   timestamp at which the user's avatar will automatically be enabled again
 * @property-read   ?string $signature              text of the user's signature
 * @property-read   0|1     $signatureEnableHtml    is `1` if HTML will rendered in the user's signature, otherwise `0`
 * @property-read   0|1     $disableSignature       is `1` if the user's signature has been disabled, otherwise `0`
 * @property-read   ?string $disableSignatureReason reason why the user's signature is disabled
 * @property-read   int     $disableSignatureExpires    timestamp at which the user's signature will automatically be enabled again
 * @property-read   int     $lastActivityTime       timestamp of the user's last activity
 * @property-read   ?int    $rankID                 id of the user's rank or null if they have no rank
 * @property-read   string  $userTitle              custom user title used instead of rank title or empty if user has no custom title
 * @property-read   ?int    $userOnlineGroupID      id of the user group whose online marking is used when printing the user's formatted name or null if no special marking is used
 * @property-read   int     $activityPoints         total number of the user's activity points
 * @property-read   string  $notificationMailToken  token used for authenticating requests by the user to disable notification emails
 * @property-read   string  $authData               data of the third party used for authentication
 * @property-read   int     $likesReceived          cumulative result of likes (counting +1) the user's contents have received
 * @property-read   ?int    $coverPhotoFileID
 * @property-read   ?string $coverPhotoHash
 * @property-read   0|1     $disableCoverPhoto      is `1` if the user's cover photo has been disabled, otherwise `0`
 * @property-read   ?string $disableCoverPhotoReason    reason why the user's cover photo is disabled
 * @property-read   int     $disableCoverPhotoExpires   timestamp at which the user's cover photo will automatically be enabled again
 * @property-read   int     $articles               number of articles written by the user
 * @property-read   string  $blacklistMatches       JSON string of an array with all matches in the blacklist, otherwise an empty string
 * @property-read   0|1     $multifactorActive      is `1` if the use has enabled a second factor, otherwise `0`
 * @property-read   int     $trophyPoints           total number of user's trophies in active categories
 * @property-read   ?string $timezone
 *
 * @extends CollectionDatabaseObject<UserCollection>
 */
final class User extends CollectionDatabaseObject implements IPopoverObject, IRouteController, IUserContent, \Stringable
{
    /**
     * list of group ids
     * @var int[]|null
     */
    protected ?array $groupIDs = null;

    /**
     * true, if user has access to the ACP
     */
    protected ?bool $hasAdministrativePermissions = null;

    /**
     * list of language ids
     * @var int[]|null
     */
    protected ?array $languageIDs = null;

    /**
     * date time zone object
     */
    protected ?\DateTimeZone $timezoneObj = null;

    private string $link;

    /**
     * list of user options
     * @var UserOption[]|null
     */
    protected static ?array $userOptions = null;

    /**
     * access levels of the privacy settings
     * @since 6.3
     */
    public const ACCESS_EVERYONE = 0;
    public const ACCESS_REGISTERED = 1;
    public const ACCESS_FOLLOWING = 2;
    public const ACCESS_NOBODY = 3;

    const REGISTER_ACTIVATION_NONE = 0;

    const REGISTER_ACTIVATION_USER = 1;

    const REGISTER_ACTIVATION_ADMIN = 2;

    const REGISTER_ACTIVATION_USER_AND_ADMIN = self::REGISTER_ACTIVATION_USER | self::REGISTER_ACTIVATION_ADMIN;

    public function __construct(null|string|int $id, ?array $row = null, ?DatabaseObject $object = null)
    {
        if ($id !== null) {
            $sql = "SELECT      user_option_value.*, user_table.*
                    FROM        wcf1_user user_table
                    LEFT JOIN   wcf1_user_option_value user_option_value
                    ON          user_option_value.userID = user_table.userID
                    WHERE       user_table.userID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([$id]);
            $row = $statement->fetchArray();

            // enforce data type 'array'
            if ($row === false) {
                $row = [];
            }
        }

        parent::__construct(null, $row, $id !== null ? null : $object);
    }

    /**
     * Returns true if the given password is the correct password for this user.
     */
    public function checkPassword(
        #[\SensitiveParameter]
        string $password
    ): bool {
        $isValid = false;

        $manager = PasswordAlgorithmManager::getInstance();

        // Compatibility for WoltLab Suite < 5.4.
        if (DoubleBcrypt::isLegacyDoubleBcrypt($this->password)) {
            $algorithmName = 'DoubleBcrypt';
            $hash = $this->password;
        } else {
            [$algorithmName, $hash] = \explode(':', $this->password, 2);
        }

        $algorithm = $manager->getAlgorithmFromName($algorithmName);

        $isValid = $algorithm->verify($password, $hash);

        if (!$isValid) {
            return false;
        }

        $defaultAlgorithm = $manager->getDefaultAlgorithm();
        if (\get_class($algorithm) !== \get_class($defaultAlgorithm) || $algorithm->needsRehash($hash)) {
            UserBuilder::forUpdate($this)
                ->setPassword($password)
                ->update();
        }

        // $isValid is always true at this point. However we intentionally use a variable
        // that defaults to false to prevent accidents during refactoring.
        // @phpstan-ignore function.alreadyNarrowedType
        \assert($isValid);

        return $isValid;
    }

    /**
     * Returns an array with all the groups in which the actual user is a member.
     *
     * @return int[]
     */
    public function getGroupIDs(bool $skipCache = false): array
    {
        if ($this->groupIDs === null || $skipCache) {
            if ($this->isGuest()) {
                // user is a guest, use default guest group
                $this->groupIDs = UserGroup::getGroupIDsByType([UserGroup::GUESTS, UserGroup::EVERYONE]);
            } else {
                // get group ids
                $data = UserStorageHandler::getInstance()->getField('groupIDs', $this->userID);

                // cache does not exist or is outdated
                if ($data === null || $skipCache) {
                    $sql = "SELECT  groupID
                            FROM    wcf1_user_to_group
                            WHERE   userID = ?";
                    $statement = WCF::getDB()->prepare($sql);
                    $statement->execute([$this->userID]);
                    $this->groupIDs = $statement->fetchAll(\PDO::FETCH_COLUMN);

                    // update storage data
                    if (!$skipCache) {
                        UserStorageHandler::getInstance()->update(
                            $this->userID,
                            'groupIDs',
                            \serialize($this->groupIDs)
                        );
                    }
                } else {
                    $this->groupIDs = \unserialize($data);
                }
            }

            \sort($this->groupIDs, \SORT_NUMERIC);
        }

        return $this->groupIDs;
    }

    /**
     * Returns a list of language ids for this user.
     *
     * @return int[]
     */
    public function getLanguageIDs(): array
    {
        if ($this->languageIDs === null) {
            $this->languageIDs = [];

            if (!$this->isGuest()) {
                // get language ids
                $data = UserStorageHandler::getInstance()->getField('languageIDs', $this->userID);

                // cache does not exist or is outdated
                if ($data === null) {
                    $sql = "SELECT  languageID
                            FROM    wcf1_user_to_language
                            WHERE   userID = ?";
                    $statement = WCF::getDB()->prepare($sql);
                    $statement->execute([$this->userID]);
                    $this->languageIDs = $statement->fetchAll(\PDO::FETCH_COLUMN);

                    // update storage data
                    UserStorageHandler::getInstance()->update(
                        $this->userID,
                        'languageIDs',
                        \serialize($this->languageIDs)
                    );
                } else {
                    $this->languageIDs = \unserialize($data);
                }
            } else {
                $this->languageIDs = LanguageFactory::getInstance()->getContentLanguageIDs();
            }
        }

        return $this->languageIDs;
    }

    /**
     * Returns the avatar of this user.
     *
     * @since 6.3
     */
    public function getAvatar(): AvatarDecorator
    {
        return $this->getCollection()->getAvatar($this);
    }

    /**
     * Returns the rank of this user or null if they have no rank.
     *
     * @since 6.3
     */
    public function getRank(): ?UserRank
    {
        return $this->getCollection()->getRank($this);
    }

    /**
     * Returns the custom user title or the title of the rank of this user.
     *
     * @since 6.3
     */
    public function getUserTitle(): string
    {
        return $this->getCollection()->getUserTitle($this);
    }

    /**
     * Returns true if this user is online and the active user can see the
     * online status.
     *
     * @since 6.3
     */
    public function isOnline(): bool
    {
        return $this->getCollection()->isOnline($this);
    }

    /**
     * Returns the special trophies of this user.
     *
     * @return Trophy[]
     * @since 6.3
     */
    public function getSpecialTrophies(): array
    {
        return $this->getCollection()->getSpecialTrophies($this);
    }

    /**
     * Returns true if the user with the given id can access the data protected
     * by the privacy setting `$name` of this user. Checks the access of the
     * active user if no user id is given.
     *
     * @since 6.3
     */
    public function isAccessible(string $name, ?int $userID = null): bool
    {
        $userID ??= WCF::getUser()->userID;

        $accessible = match ((int)$this->{$name}) {
            self::ACCESS_EVERYONE => true,
            self::ACCESS_REGISTERED => $userID !== 0,
            self::ACCESS_FOLLOWING => $userID !== 0
                && ($userID === $this->userID || $this->getCollection()->isFollowing($this, $userID)),
            self::ACCESS_NOBODY => false,
            default => true,
        };

        $event = new UserPrivacySettingChecking($this, $name, $userID, $accessible);
        EventHandler::getInstance()->fire($event);

        return $event->isAccessible();
    }

    /**
     * Returns the value of the user option with the given name.
     *
     * @param string $name user option name
     * @param bool $filterDisabled suppress values for disabled options
     */
    public function getUserOption(string $name, bool $filterDisabled = false): mixed
    {
        $optionID = self::getUserOptionID($name);
        if ($optionID === null) {
            return null;
        } elseif ($filterDisabled && self::$userOptions[$name]->isDisabled !== 0) {
            return null;
        }

        return $this->data['userOption' . $optionID] ?? null;
    }

    /**
     * Fetches all user options from cache.
     */
    protected static function getUserOptionCache(): void
    {
        self::$userOptions = UserOptionCacheBuilder::getInstance()->getData([], 'options');
    }

    /**
     * Returns the id of a user option.
     */
    public static function getUserOptionID(string $name): ?int
    {
        // get user option cache if necessary
        if (self::$userOptions === null) {
            self::getUserOptionCache();
        }

        if (!isset(self::$userOptions[$name])) {
            return null;
        }

        return self::$userOptions[$name]->optionID;
    }

    #[\Override]
    public function __get(string $name): mixed
    {
        return $this->data[$name] ?? $this->getUserOption($name);
    }

    /**
     * Returns the user with the given username.
     */
    public static function getUserByUsername(string $username): self
    {
        $sql = "SELECT      user_option_value.*, user_table.*
                FROM        wcf1_user user_table
                LEFT JOIN   wcf1_user_option_value user_option_value
                ON          user_option_value.userID = user_table.userID
                WHERE       user_table.username = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$username]);
        $row = $statement->fetchArray();
        if ($row === false) {
            $row = [];
        }

        return new self(null, $row);
    }

    /**
     * Returns the user with the given email.
     */
    public static function getUserByEmail(string $email): self
    {
        $sql = "SELECT      user_option_value.*, user_table.*
                FROM        wcf1_user user_table
                LEFT JOIN   wcf1_user_option_value user_option_value
                ON          user_option_value.userID = user_table.userID
                WHERE       user_table.email = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$email]);
        $row = $statement->fetchArray();
        if ($row === false) {
            $row = [];
        }

        return new self(null, $row);
    }

    /**
     * Returns the user with the given authData.
     */
    public static function getUserByAuthData(string $authData): self
    {
        $sql = "SELECT      user_option_value.*, user_table.*
                FROM        wcf1_user user_table
                LEFT JOIN   wcf1_user_option_value user_option_value
                ON          user_option_value.userID = user_table.userID
                WHERE       user_table.authData = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$authData]);
        $row = $statement->fetchArray();
        if ($row === false) {
            $row = [];
        }

        return new self(null, $row);
    }

    /**
     * Returns 3rd party auth provider name.
     *
     * @since 5.2
     */
    public function getAuthProvider(): string
    {
        if ($this->authData === '') {
            return '';
        }

        return \mb_substr($this->authData, 0, \mb_strpos($this->authData, ':'));
    }

    /**
     * Returns true if this user is marked.
     */
    public function isMarked(): int
    {
        $markedUsers = WCF::getSession()->getVar('markedUsers');
        if ($markedUsers !== null) {
            if (\in_array($this->userID, $markedUsers)) {
                return 1;
            }
        }

        return 0;
    }

    /**
     * Returns true if the email is confirmed.
     *
     * @since 5.3
     */
    public function isEmailConfirmed(): bool
    {
        return $this->emailConfirmed === null;
    }

    /**
     * Returns the time zone of this user.
     */
    public function getTimeZone(): \DateTimeZone
    {
        if ($this->timezoneObj === null) {
            if ($this->timezone !== null && $this->timezone !== '') {
                $this->timezoneObj = new \DateTimeZone($this->timezone);
            } else {
                $this->timezoneObj = new \DateTimeZone(\TIMEZONE);
            }
        }

        return $this->timezoneObj;
    }

    /**
     * Applies the user's timezone to the given timestamp.
     */
    public function getLocalDate(int $timestamp): \DateTimeImmutable
    {
        $dateTime = (new \DateTimeImmutable('@' . $timestamp));
        $dateTime = $dateTime->setTimezone($this->getTimeZone());

        return $dateTime;
    }

    /**
     * Returns a list of users.
     *
     * @param int[] $userIDs
     * @return User[]
     */
    public static function getUsers(array $userIDs): array
    {
        $userList = new UserList();
        $userList->setObjectIDs($userIDs);
        $userList->readObjects();

        return $userList->getObjects();
    }

    /**
     * Returns the username.
     */
    #[\Override]
    public function __toString(): string
    {
        return $this->getTitle();
    }

    #[\Override]
    public static function getDatabaseTableAlias(): string
    {
        return 'user_table';
    }

    #[\Override]
    public function getTitle(): string
    {
        return $this->username ?: '';
    }

    /**
     * Returns the language of this user.
     */
    public function getLanguage(): Language
    {
        $language = null;

        if ($this->languageID !== 0) {
            $language = LanguageFactory::getInstance()->getLanguage($this->languageID);
        }

        if ($language === null) {
            $language = LanguageFactory::getInstance()->getLanguage(LanguageFactory::getInstance()->getDefaultLanguageID());
        }

        return $language;
    }

    /**
     * Returns true if the active user can edit this user.
     */
    public function canEdit(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canEditUser') && UserGroup::isAccessibleGroup($this->getGroupIDs());
    }

    /**
     * Returns true if all groups of this user are accessible to the active user
     * and, unless `$allowSelf` is set, this user is not the active user.
     *
     * @since 6.3
     */
    public function isManageable(bool $allowSelf = false): bool
    {
        if (!$allowSelf && $this->userID === WCF::getUser()->userID) {
            return false;
        }

        return UserGroup::isAccessibleGroup($this->getGroupIDs());
    }

    /**
     * Returns true if the active user can enable or disable this user.
     *
     * @since 6.3
     */
    public function canEnable(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canEnableUser')
            && $this->isManageable();
    }

    /**
     * Returns true if the active user can confirm or unconfirm the email
     * address of this user.
     *
     * @since 6.3
     */
    public function canConfirmEmail(): bool
    {
        $event = new UserEmailConfirmationChecking($this, $this->canEnable());
        EventHandler::getInstance()->fire($event);

        return $event->isAllowed();
    }

    /**
     * Returns true if the active user can ban or unban this user.
     *
     * @since 6.3
     */
    public function canBan(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canBanUser')
            && $this->isManageable();
    }

    /**
     * Returns true if the active user can disable or enable the avatar of
     * this user.
     *
     * @since 6.3
     */
    public function canDisableAvatar(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canDisableAvatar')
            && $this->isManageable();
    }

    /**
     * Returns true if the active user can disable or enable the cover photo of
     * this user.
     *
     * @since 6.3
     */
    public function canDisableCoverPhoto(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canDisableCoverPhoto')
            && $this->isManageable();
    }

    /**
     * Returns true if the active user can disable or enable the signature of
     * this user.
     *
     * @since 6.3
     */
    public function canDisableSignature(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canDisableSignature')
            && $this->isManageable();
    }

    /**
     * Returns true if the active user can send a link to set a new password to
     * this user, which is not possible for users that log in via a third party
     * provider.
     *
     * @since 6.3
     */
    public function canSendNewPassword(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canEditPassword')
            && $this->authData === ''
            && $this->isManageable();
    }

    /**
     * Returns true if the active user can remove the connection of this user
     * to a third party login provider.
     *
     * @since 6.3
     */
    public function canDisconnectThirdPartyLogin(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canEditPassword')
            && $this->authData !== ''
            && $this->isManageable();
    }

    /**
     * Returns true if the active user can completely disable the multi-factor
     * authentication of this user.
     *
     * @since 6.3
     */
    public function canDisableMultifactor(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canEditPassword')
            && $this->multifactorActive !== 0
            && $this->isManageable();
    }

    /**
     * Returns true if the active user can resend the activation mail to this user.
     *
     * @since 6.3
     */
    public function canResendActivationMail(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canEnableUser')
            && $this->canEmailConfirm()
            && $this->isManageable();
    }

    /**
     * Returns true if the active user can delete this user and its content.
     *
     * @since 6.3
     */
    public function canDelete(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canDeleteUser')
            && $this->isManageable();
    }

    /**
     * Returns true if the active user can export the GDPR data of this user.
     *
     * @since 6.3
     */
    public function canExportGdpr(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canExportGdprData')
            && $this->isManageable(true);
    }

    /**
     * Returns true if the active user can send an email to this user.
     *
     * @since 6.3
     */
    public function canMail(): bool
    {
        return WCF::getSession()->hasPermission('admin.user.canMailUser')
            && $this->userID !== WCF::getUser()->userID;
    }

    /**
     * Returns true, if this user has access to the ACP.
     */
    public function hasAdministrativeAccess(): bool
    {
        if ($this->hasAdministrativePermissions === null) {
            $this->hasAdministrativePermissions = false;

            if (!$this->isGuest()) {
                foreach (UserGroup::getGroupsByIDs($this->getGroupIDs()) as $group) {
                    if ($group->isAdminGroup()) {
                        $this->hasAdministrativePermissions = true;
                        break;
                    }
                }
            }
        }

        return $this->hasAdministrativePermissions;
    }

    /**
     * Returns true, if this user is a member of the owner group.
     *
     * @since 5.2
     */
    public function hasOwnerAccess(): bool
    {
        foreach (UserGroup::getGroupsByIDs($this->getGroupIDs()) as $group) {
            if ($group->isOwner()) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function getUserID(): int
    {
        return $this->userID;
    }

    #[\Override]
    public function getUsername(): string
    {
        return $this->username ?? '';
    }

    #[\Override]
    public function getTime(): int
    {
        return $this->registrationDate ?? 0;
    }

    #[\Override]
    public function getLink(): string
    {
        return $this->link ??= LinkHandler::getInstance()->getControllerLink(UserPage::class, [
            'object' => $this,
        ]);
    }

    /**
     * Returns the registration ip address, attempts to convert to IPv4.
     */
    public function getRegistrationIpAddress(): string
    {
        if ($this->registrationIpAddress !== '') {
            return UserUtil::convertIPv6To4($this->registrationIpAddress);
        }

        return '';
    }

    /**
     * Returns true, if this user can purchase paid subscriptions.
     */
    public function canPurchasePaidSubscriptions(): bool
    {
        return !$this->isGuest() && !$this->pendingActivation();
    }

    /**
     * Returns the list of fields that had matches in the blacklist. An empty list is
     * returned if the user has been approved, regardless of any known matches.
     *
     * @return string[]
     * @since 5.2
     */
    public function getBlacklistMatches(): array
    {
        if ($this->pendingActivation() && $this->blacklistMatches !== '') {
            return \json_decode($this->blacklistMatches, true, flags: \JSON_THROW_ON_ERROR);
        }

        return [];
    }

    /**
     * Returns a human readable list of fields that have positive matches against the
     * blacklist. If you require the raw field names, please use `getBlacklistMatches()`
     * instead.
     *
     * @return string[]
     * @since 5.2
     */
    public function getBlacklistMatchesTitle(): array
    {
        return \array_map(static function ($field) {
            if ($field === 'ip') {
                $field = 'ipAddress';
            }

            return WCF::getLanguage()->get('wcf.user.' . $field);
        }, $this->getBlacklistMatches());
    }

    /**
     * Returns true if this user is not activated.
     */
    public function pendingActivation(): bool
    {
        return $this->activationCode !== 0;
    }

    /**
     * Returns true if this user requires activation by the user.
     *
     * @since       5.3
     */
    public function requiresEmailActivation(): bool
    {
        return ((int)\REGISTER_ACTIVATION_METHOD & self::REGISTER_ACTIVATION_USER) !== 0
            && $this->pendingActivation()
            && !$this->isEmailConfirmed();
    }

    /**
     * Returns true if this user requires the activation by an admin.
     *
     * @since       5.3
     */
    public function requiresAdminActivation(): bool
    {
        return ((int)\REGISTER_ACTIVATION_METHOD & self::REGISTER_ACTIVATION_ADMIN) !== 0 && $this->pendingActivation();
    }

    /**
     * Returns true if this user can confirm the email themself.
     *
     * @since       5.3
     */
    public function canEmailConfirm(): bool
    {
        return ((int)\REGISTER_ACTIVATION_METHOD & self::REGISTER_ACTIVATION_USER) !== 0 && !$this->isEmailConfirmed();
    }

    /**
     * Returns true, if the user must confirm his email by themself.
     *
     * @since       5.3
     */
    public function mustSelfEmailConfirm(): bool
    {
        return ((int)\REGISTER_ACTIVATION_METHOD & self::REGISTER_ACTIVATION_USER) !== 0;
    }

    /**
     * Returns true if the user is a member of a user group that requires
     * multi-factor authentication to be enabled.
     *
     * @since   5.4
     */
    public function requiresMultifactor(): bool
    {
        foreach (UserGroup::getGroupsByIDs($this->getGroupIDs()) as $group) {
            if ($group->requireMultifactor !== 0) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function getPopoverLinkClass(): string
    {
        return 'userLink';
    }

    /**
     * Returns the value for the access token link parameter.
     *
     * @since 6.2
     */
    public function getAccessToken(): string
    {
        return \sprintf('%d-%s', $this->userID, $this->accessToken);
    }

    /**
     * @since 6.3
     */
    public function isGuest(): bool
    {
        return $this->userID === 0;
    }

    /**
     * Returns a user object for a guest with the given username.
     *
     * Such objects can also be used in situations where the relevant user has been deleted
     * but their original username is still known.
     *
     * Every property is populated: the non-nullable ones receive the default value of their
     * database column, while the nullable ones implicitly resolve to `null`. Reading any
     * property is therefore safe and yields a value of the documented type. The `userID` is
     * always `0`, thus `isGuest()` returns `true` for these objects.
     *
     * The `password` is set to the invalid hash `invalid:`, matching the default of the
     * database column, therefore `checkPassword()` will never succeed.
     *
     * `disableAvatar`, `disableSignature` and `disableCoverPhoto` deliberately deviate from
     * the default of their database column and are set to `1`. A guest can never own any of
     * these assets and the checks guarding them compare the `userID` against the one of the
     * active user, which matches for a guest viewing a guest. The disabled state is what
     * prevents `UserProfile::canEditAvatar()` and `UserProfile::canEditCoverPhoto()` from
     * falling through to the permission check in that case. Do not change these values to
     * the default of their database column.
     *
     * @since 6.3
     */
    public static function getGuestUser(string $username = ''): User
    {
        return new self(null, [
            'userID' => 0,
            'username' => $username,
            'email' => '',
            'password' => 'invalid:',
            'accessToken' => '',
            'languageID' => 0,
            'registrationDate' => 0,
            'styleID' => 0,
            'banned' => 0,
            'banExpires' => 0,
            'activationCode' => 0,
            'lastLostPasswordRequestTime' => 0,
            'lastUsernameChange' => 0,
            'newEmail' => '',
            'oldUsername' => '',
            'quitStarted' => 0,
            'reactivationCode' => 0,
            'registrationIpAddress' => '',
            'disableAvatar' => 1,
            'disableAvatarExpires' => 0,
            'signatureEnableHtml' => 0,
            'disableSignature' => 1,
            'disableSignatureExpires' => 0,
            'lastActivityTime' => 0,
            'userTitle' => '',
            'activityPoints' => 0,
            'notificationMailToken' => '',
            'authData' => '',
            'likesReceived' => 0,
            'disableCoverPhoto' => 1,
            'disableCoverPhotoExpires' => 0,
            'articles' => 0,
            'blacklistMatches' => '',
            'multifactorActive' => 0,
            'trophyPoints' => 0,
        ]);
    }
}
