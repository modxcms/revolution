<?php

namespace MODX\Revolution;

use MODX\Revolution\Hashing\modHash;
use MODX\Revolution\Hashing\modHashing;
use MODX\Revolution\Hashing\modMD5;
use MODX\Revolution\Hashing\modNative;
use MODX\Revolution\Hashing\modPBKDF2;
use MODX\Revolution\Mail\modMail;
use MODX\Revolution\Mail\modPHPMailer;
use MODX\Revolution\Registry\modDbRegister;
use MODX\Revolution\Registry\modRegistry;
use MODX\Revolution\Sources\modMediaSource;
use xPDO\xPDO;

/**
 * The core MODX user class.
 *
 * @property int                           $id            The ID of the User
 * @property string                        $username      The username for this User
 * @property string                        $password      The encrypted password for this User
 * @property string                        $cachepwd      A cached, encrypted password used when resetting the User's password or for confirmation
 * @property string                        $class_key     The class key of the user. Used for extending the modUser class.
 * @property boolean                       $active        Whether or not this user is active, and thereby able to log in
 * @property string                        $remote_key    Used for storing a remote reference key for authentication for a User
 * @property array                         $remote_data   Used for storing remote data for authentication for a User
 * @property string                        $hash_class    The hashing class used to create this User's password
 * @property string                        $salt          A salt that might have been used to create this User's password
 * @property int                           $primary_group The user primary Group
 * @property array                         $session_stale
 * @property int                           $sudo          If checked, this user will have full access to all the site and will bypass any Access Permissions checks
 * @property int                           $createdon     The user creation date
 *
 * @property modUserProfile                $Profile
 * @property modUserSetting[]              $UserSettings
 * @property modUserGroupMember[]          $UserGroupMembers
 * @property modActiveUser[]               $ActiveUsers
 * @property modDashboardWidgetPlacement[] $DashboardWidgets
 *
 * @package MODX\Revolution
 */
class modUser extends modPrincipal
{
    /**
     * A collection of contexts which the current principal is authenticated in.
     *
     * @var array
     * @access public
     */
    public $sessionContexts = [];

    /**
     * Session key holding the session token for each authenticated context, keyed by context key.
     *
     * @see modUser::getSessionToken()
     */
    public const SESSION_TOKENS_KEY = 'modx.user.sessionTokens';

    /**
     * The modUser password field is hashed automatically, and prevent sudo from being set via mass-assignment
     *
     * {@inheritdoc}
     */
    public function set($k, $v = null, $vType = '')
    {
        if (!$this->getOption(xPDO::OPT_SETUP)) {
            if ($k == 'sudo') {
                return false;
            }
        }
        if (in_array($k, ['password', 'cachepwd']) && $this->xpdo->getService('hashing', modHashing::class)) {
            if ($k === 'password' && $this->usesLegacyHashClass()) {
                /* A new password is always stored with the native hash class. A pending password in
                   cachepwd was hashed with the legacy class and can no longer be activated, so drop it. */
                parent::set('hash_class', modNative::class);
                if ($this->get('cachepwd')) {
                    parent::set('cachepwd', '');
                }
            }
            if (!$this->get('salt')) {
                $this->set('salt', md5(uniqid(rand(), true)));
            }
            $vOptions = ['salt' => $this->get('salt')];
            $v = $this->xpdo->hashing->getHash('', $this->get('hash_class'))->hash($v, $vOptions);
        }

        return parent::set($k, $v, $vType);
    }

    /**
     * Set the sudo field explicitly
     *
     * @param boolean $sudo
     *
     * @return bool
     */
    public function setSudo($sudo)
    {
        $this->_fields['sudo'] = (bool)$sudo;
        $this->setDirty('sudo');

        return true;
    }

    /**
     * Get the session token that binds an authenticated session to this user's current credentials.
     *
     * The token is derived from the stored password hash, salt, and user id, so any
     * password change produces a new token and invalidates sessions that carry the old one.
     *
     * @return string
     */
    public function getSessionToken()
    {
        $key = $this->get('password') . '|' . $this->get('salt') . '|' . $this->get('id');

        return hash_hmac('sha256', 'modx.session', $key);
    }

    /**
     * Update the session token for every context in the current session that is authenticated as this user.
     *
     * Called after this user's password changes, so that the session making the change stays logged in.
     *
     * @return void
     */
    public function refreshSessionTokens()
    {
        if (!isset($_SESSION['modx.user.contextTokens']) || !is_array($_SESSION['modx.user.contextTokens'])) {
            return;
        }
        $token = $this->getSessionToken();
        foreach ($_SESSION['modx.user.contextTokens'] as $context => $userId) {
            if ((int)$userId === (int)$this->get('id')) {
                $_SESSION[self::SESSION_TOKENS_KEY][$context] = $token;
            }
        }
    }

    /**
     * Whether the session token stored for one context matches this user.
     *
     * Each authenticated context carries its own copy. A missing token in that
     * context is not valid, so sessions created before this check existed
     * require a new login.
     *
     * @param string $context The context key to test.
     *
     * @return bool
     */
    public function isSessionTokenValid($context)
    {
        if (!is_string($context) || $context === '') {
            return false;
        }
        $presented = null;
        if (isset($_SESSION[self::SESSION_TOKENS_KEY]) && is_array($_SESSION[self::SESSION_TOKENS_KEY])) {
            $presented = $_SESSION[self::SESSION_TOKENS_KEY][$context] ?? null;
        }

        return is_string($presented) && $presented !== '' && hash_equals($this->getSessionToken(), $presented);
    }

    /**
     * Overrides xPDOObject::save to fire modX-specific events
     *
     * {@inheritDoc}
     */
    public function save($cacheFlag = false)
    {
        $isNew = $this->isNew();
        $passwordChanged = !$isNew && $this->isDirty('password');
        if ($isNew && ($this->get('createdon') < 1)) {
            $this->set('createdon', time());
        }

        if ($this->xpdo instanceof modX) {
            $this->xpdo->invokeEvent('OnUserBeforeSave', [
                'mode' => $isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD,
                'user' => &$this,
                'cacheFlag' => $cacheFlag,
            ]);
        }

        $saved = parent:: save($cacheFlag);

        if ($saved && $passwordChanged) {
            $this->refreshSessionTokens();
        }

        if ($saved && $this->xpdo instanceof modX) {
            $this->xpdo->invokeEvent('OnUserSave', [
                'mode' => $isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD,
                'user' => &$this,
                'cacheFlag' => $cacheFlag,
            ]);
        }

        return $saved;
    }

    /**
     * Overrides xPDOObject::remove to fire modX-specific events
     *
     * {@inheritDoc}
     */
    public function remove(array $ancestors = [])
    {
        if ($this->xpdo instanceof modX) {
            $this->xpdo->invokeEvent('OnUserBeforeRemove', [
                'user' => &$this,
                'ancestors' => $ancestors,
            ]);
        }

        $removed = parent:: remove($ancestors);

        if ($this->xpdo instanceof modX) {
            $this->xpdo->invokeEvent('OnUserRemove', [
                'user' => &$this,
                'ancestors' => $ancestors,
            ]);
        }

        return $removed;
    }

    /**
     * Loads the principal attributes that define a modUser security profile.
     *
     * {@inheritdoc}
     */
    public function loadAttributes($target, $context = '', $reload = false)
    {
        $context = !empty($context) ? $context : $this->xpdo->context->get('key');
        $id = $this->get('id') ? (string)$this->get('id') : '0';
        if ($this->get('id') && !$reload) {
            $staleContexts = $this->get('session_stale');
            $staleContexts = !empty($staleContexts) ? $staleContexts : [];
            $stale = array_search($context, $staleContexts);
            if ($stale !== false) {
                $reload = true;
                $staleContexts = array_diff($staleContexts, [$context]);
                $this->set('session_stale', $staleContexts);
                $this->save();
            }
        }
        if ($this->_attributes === null || $reload) {
            $this->_attributes = [];
            $_SESSION = isset($_SESSION) ? $_SESSION : [];
            if (isset($_SESSION["modx.user.{$id}.attributes"])) {
                if ($reload) {
                    unset($_SESSION["modx.user.{$id}.attributes"]);
                } else {
                    $this->_attributes = $_SESSION["modx.user.{$id}.attributes"];
                }
            }
        }
        if (!isset($this->_attributes[$context])) {
            $this->_attributes[$context] = [];
        }
        $target = (array)$target;
        foreach ($target as $t) {
            if (!isset($this->_attributes[$context][$t])) {
                $this->_attributes[$context][$t] = $this->xpdo->call(
                    $t,
                    'loadAttributes',
                    [&$this->xpdo, $context, $this->get('id')]
                );
                if (!isset($this->_attributes[$context][$t]) || !is_array($this->_attributes[$context][$t])) {
                    $this->_attributes[$context][$t] = [];
                }
            }
        }
        $_SESSION["modx.user.{$id}.attributes"] = $this->_attributes;
    }

    /**
     * Determines if this user is authenticated in a specific context.
     *
     * Separate session contexts can allow users to login/out of specific sub-sites
     * individually (or in collections).
     *
     * @access public
     *
     * @param string $sessionContext The context to determine if the user is
     *                               authenticated in.
     *
     * @return boolean true, if the user is authenticated in the specified
     * context, false otherwise.
     */
    public function isAuthenticated($sessionContext = 'web')
    {
        $isAuthenticated = false;
        if (!empty ($sessionContext) && is_string($sessionContext)) {
            if ($this->hasSessionContext($sessionContext)) {
                $isAuthenticated = true;
            } elseif (isset ($_SESSION[$sessionContext . "Validated"])) {
                $isAuthenticated = ($_SESSION[$sessionContext . "Validated"] == 1);
            }
        }

        return $isAuthenticated;
    }

    /**
     * Ends a user session completely, including all contexts.
     *
     * @access public
     */
    public function endSession()
    {
        $this->removeLocks();
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }
        session_destroy();
    }

    /**
     * Determines if the provided password matches the hashed password stored for the user.
     *
     * @param string $password The password to determine if it matches.
     * @param array  $options  Optional settings for the hashing process.
     *
     * @return boolean True if the provided password matches the stored password for the user.
     */
    public function passwordMatches($password, array $options = [])
    {
        $match = false;
        if ($this->xpdo->getService('hashing', modHashing::class)) {
            $options = array_merge(['salt' => $this->get('salt')], $options);

            /** @var modHash $hasher */
            $hasher = $this->xpdo->hashing->getHash('', $this->get('hash_class'));
            $match = $hasher->verify($password, $this->get('password'), $options);
        }

        return $match;
    }

    /**
     * Whether this user's password is stored with one of the legacy modMD5 or modPBKDF2 hash classes.
     *
     * @return boolean
     */
    protected function usesLegacyHashClass(): bool
    {
        if (!$this->xpdo->getService('hashing', modHashing::class)) {
            return false;
        }
        $hasher = $this->xpdo->hashing->getHash('', $this->get('hash_class'));

        return $hasher instanceof modMD5 || $hasher instanceof modPBKDF2;
    }

    /**
     * Rehash the user's password if the stored hash is outdated.
     *
     * Passwords stored with the legacy modMD5 or modPBKDF2 hash classes are moved to modNative, and
     * modNative hashes are regenerated when PHP's PASSWORD_DEFAULT algorithm or cost has changed.
     * Other hash classes are left alone, unless they report that they need a rehash themselves.
     *
     * The password is verified against the stored hash before anything is changed, so this method
     * only changes how the current password is stored, never which password is valid.
     *
     * @param string $password The plain text password.
     *
     * @return boolean True if the password was rehashed and saved.
     */
    public function rehashPassword($password): bool
    {
        if (!is_string($password) || $password === '' || $this->isNew()) {
            return false;
        }
        if (!$this->xpdo->getService('hashing', modHashing::class)) {
            return false;
        }

        /** @var modHash $hasher */
        $hasher = $this->xpdo->hashing->getHash('', $this->get('hash_class'));
        if (!$hasher) {
            return false;
        }

        if ($this->usesLegacyHashClass()) {
            /* A pending password stored in cachepwd is hashed with the current hash class;
               leave the migration for a later login so that it can still be activated. */
            if ($this->get('cachepwd')) {
                return false;
            }
        } elseif (!$hasher->needsRehash($this->get('password'), ['salt' => $this->get('salt')])) {
            return false;
        }

        if (!$this->passwordMatches($password)) {
            return false;
        }

        /* set() moves a legacy hash class to modNative */
        $this->set('password', $password);
        if (!$this->save()) {
            $this->xpdo->log(xPDO::LOG_LEVEL_ERROR, "Could not save the rehashed password for user {$this->get('id')}", '', __METHOD__, __FILE__, __LINE__);

            return false;
        }

        return true;
    }

    /**
     * Activate a reset user password if the proper activation key is provided.
     *
     * {@internal This does not mark the user active, but rather moves the cachepwd to the
     * password field if the activation key matches.}
     *
     * @param string $key The activation key provided to the user and stored in the registry for matching.
     *
     * @return boolean|integer True if the activation was successful, false if unsuccessful,
     * and -1 if there is no activation to perform.
     */
    public function activatePassword($key)
    {
        $activated = -1;
        if ($this->get('cachepwd')) {
            if ($this->xpdo->getService('registry', modRegistry::class)
                && $this->xpdo->registry->getRegister('user', modDbRegister::class)) {
                if ($this->xpdo->registry->user->connect()) {
                    $activated = false;
                    $this->xpdo->registry->user->subscribe('/pwd/reset/' . md5($this->get('username')));
                    $msgs = $this->xpdo->registry->user->read(['poll_limit' => 1]);
                    if (!empty($msgs)) {
                        if ($key === reset($msgs)) {
                            $this->_setRaw('password', $this->get('cachepwd'));
                            $this->_setRaw('cachepwd', '');
                            $activated = $this->save();
                        }
                    }
                }
            }
            if ($activated === false) {
                $this->_setRaw('cachepwd', '');
                $this->save();
            }
        }

        return $activated;
    }

    /**
     * Change the user password.
     *
     * @access public
     *
     * @param string  $newPassword         Password to set.
     * @param string  $oldPassword         Current password for validation.
     * @param boolean $validateOldPassword Current password validation required flag.
     *
     * @return boolean Indicates if password was successfully changed.
     * @todo   Add support for configurable password encoding.
     */
    public function changePassword($newPassword, $oldPassword, $validateOldPassword = true)
    {
        $changed = false;
        $changePassword = $validateOldPassword ? $this->passwordMatches($oldPassword) : true;
        if ($changePassword) {
            if (!empty ($newPassword)) {
                $this->set('password', $newPassword);
                $changed = $this->save();
                if ($changed) {
                    $this->xpdo->invokeEvent('OnUserChangePassword', [
                        'user' => &$this,
                        'newpassword' => $newPassword,
                        'oldpassword' => $oldPassword,
                        'userid' => $this->get('id'),/* deprecated */
                        'username' => $this->get('username'),/* deprecated */
                        'userpassword' => $newPassword,/* deprecated */
                    ]);
                }
            }
        }

        return $changed;
    }

    /**
     * Returns an array of user session context keys.
     *
     * @access public
     * @return array An array of session contexts.
     */
    public function getSessionContexts()
    {
        if (!is_array($this->sessionContexts) || empty ($this->sessionContexts)) {
            $this->sessionContexts = [];
            if (isset ($_SESSION['modx.user.contextTokens'])) {
                $this->sessionContexts = $_SESSION['modx.user.contextTokens'];
            } else {
                $legacyContextTokens = [];
                if (isset ($_SESSION["webValidated"]) && $_SESSION["webValidated"] == 1) {
                    $legacyContextTokens[] = 'web';
                }
                if (isset ($_SESSION["mgrValidated"]) && $_SESSION["mgrValidated"] == 1) {
                    $legacyContextTokens[] = 'mgr';
                }
                foreach ($legacyContextTokens as $token) {
                    $this->addSessionContext($token);
                }
            }
            $_SESSION['modx.user.contextTokens'] = $this->sessionContexts;
        }

        return $this->sessionContexts;
    }

    /**
     * Adds a new context to the user session context array.
     *
     * @access public
     *
     * @param string $context The context to add to the user session.
     */
    public function addSessionContext($context)
    {
        if (!$this->xpdo->startSession()) {
            $this->xpdo->log(xPDO::LOG_LEVEL_ERROR, "Attempt to start a session failed", '', __METHOD__, __FILE__,
                __LINE__);

            return;
        }
        if (!empty($context)) {
            $this->getSessionContexts();
            session_regenerate_id(true);

            $this->getOne('Profile');
            if ($this->Profile && $this->Profile instanceof modUserProfile) {
                $ua = &$this->Profile;
                if ($ua && !isset ($this->sessionContexts[$context]) || $this->sessionContexts[$context] != $this->get('id')) {
                    $ua->set('failedlogincount', 0);
                    $ua->set('logincount', $ua->logincount + 1);
                    $ua->set('lastlogin', $ua->thislogin);
                    $ua->set('thislogin', time());
                    $ua->save();
                }
            }
            $this->sessionContexts[$context] = $this->get('id');

            $_SESSION['modx.user.contextTokens'] = $this->sessionContexts;

            if (!isset($_SESSION["modx.{$context}.user.token"]) || empty($_SESSION["modx.{$context}.user.token"])) {
                $_SESSION["modx.{$context}.user.token"] = $this->generateToken($context);
            }
            if (!isset($_SESSION[self::SESSION_TOKENS_KEY]) || !is_array($_SESSION[self::SESSION_TOKENS_KEY])) {
                $_SESSION[self::SESSION_TOKENS_KEY] = [];
            }
            $_SESSION[self::SESSION_TOKENS_KEY][$context] = $this->getSessionToken();
        } else {
            $this->xpdo->log(xPDO::LOG_LEVEL_ERROR, "Attempt to login to a context with an empty key", '', __METHOD__, __FILE__, __LINE__);
        }
    }

    /**
     * Generate a specific authentication token for this user for accessing the MODX manager
     *
     * @param string $salt Ignored
     *
     * @return string
     */
    public function generateToken($salt)
    {
        return uniqid($this->xpdo->site_id . '_' . $this->get('id'), true);
    }

    /**
     * Get the user token for the user
     *
     * @param string $ctx
     *
     * @return string
     */
    public function getUserToken($ctx = '')
    {
        if (empty($ctx)) {
            $ctx = $this->xpdo->context->get('key');
        }

        return isset($_SESSION['modx.' . $ctx . '.user.token']) ? $_SESSION['modx.' . $ctx . '.user.token'] : '';
    }

    /**
     * Removes a user session context.
     *
     * @access public
     *
     * @param string|array $context The context key or an array of context keys.
     */
    public function removeSessionContext($context)
    {
        if ($this->getSessionContexts()) {
            $contextToken = [];
            if (is_array($context)) {
                foreach ($context as $ctx) {
                    $contextToken[$ctx] = $this->get('id');
                    $this->removeSessionContextVars($ctx);
                }
            } else {
                $contextToken[$context] = $this->get('id');
                $this->removeSessionContextVars($context);
            }
            $this->sessionContexts = array_diff_assoc($this->sessionContexts, $contextToken);
            if (empty($this->sessionContexts)) {
                $this->endSession();
            } else {
                $_SESSION['modx.user.contextTokens'] = $this->sessionContexts;
            }
        }
    }

    /**
     * Removes the session vars associated with a specific context.
     *
     * @access public
     *
     * @param string $context The context key.
     */
    public function removeSessionContextVars($context)
    {
        if (is_string($context) && !empty ($context)) {
            unset($_SESSION["modx.{$context}.user.token"]);
            unset($_SESSION["modx.{$context}.user.config"]);
            unset($_SESSION["modx.{$context}.session.cookie.lifetime"]);
            if (isset($_SESSION[self::SESSION_TOKENS_KEY]) && is_array($_SESSION[self::SESSION_TOKENS_KEY])) {
                unset($_SESSION[self::SESSION_TOKENS_KEY][$context]);
                if (empty($_SESSION[self::SESSION_TOKENS_KEY])) {
                    unset($_SESSION[self::SESSION_TOKENS_KEY]);
                }
            }
        }
    }

    /**
     * Removes a session cookie for a user.
     *
     * TODO Implement this.
     *
     * @access public
     *
     * @param string $context The context to remove.
     */
    public function removeSessionCookie($context)
    {
    }

    /**
     * Checks if the user has a specific session context.
     *
     * @access public
     *
     * @param mixed $context Either a name of a context or array of context
     *                       names to check against.
     *
     * @return boolean True if the user has the context(s) specified.
     */
    public function hasSessionContext($context)
    {
        $hasContext = false;
        if ($this->getSessionContexts()) {
            $contextTokens = [];
            if (is_array($context)) {
                foreach ($context as $ctx) {
                    $contextTokens[$ctx] = $this->get('id');
                }
            } elseif (is_string($context)) {
                $contextTokens[$context] = $this->get('id');
            }
            $hasContext = (count(array_intersect_assoc($contextTokens,
                    $this->sessionContexts)) == count($contextTokens));
        }

        return $hasContext;
    }

    /**
     * Gets a count of {@link modUserMessage} objects ascribed to the user.
     *
     * @access public
     *
     * @param mixed $read
     *
     * @return integer The number of messages.
     */
    public function countMessages($read = '')
    {
        if ($read == 'read') {
            $read = 1;
        } elseif ($read == 'unread') {
            $read = 0;
        }
        $criteria = ['recipient' => $this->get('id')];
        if ($read) {
            $criteria['messageread'] = $read;
        }

        return $this->xpdo->getCount(modUserMessage::class, $criteria);
    }

    /**
     * Gets all user settings in array format.
     *
     * @access public
     * @return array A key -> value array of settings.
     */
    public function getSettings()
    {
        $settings = $this->getUserGroupSettings();
        $uss = $this->getMany('UserSettings');
        /** @var modUserSetting $us */
        foreach ($uss as $us) {
            $settings[$us->get('key')] = $us->get('value');
        }
        $this->settings = $settings;

        return $settings;
    }

    /**
     * Get all group settings for the user in array format.
     *
     * Preference is set by group rank + member rank, with primary_group having
     * highest priority.
     *
     * @return array An associative array of group settings.
     */
    public function getUserGroupSettings()
    {
        $settings = [];
        $primary = [];
        $query = $this->xpdo->newQuery(modUserGroupSetting::class);
        $query->innerJoin(modUserGroup::class, 'UserGroup', ['UserGroup.id = modUserGroupSetting.group']);
        $query->innerJoin(modUserGroupMember::class, 'Member', ['Member.member' => $this->get('id'), 'UserGroup.id = Member.user_group']);
        $query->sortby('UserGroup.rank', 'DESC');
        $query->sortby('Member.rank', 'DESC');
        $ugss = $this->xpdo->getCollection(modUserGroupSetting::class, $query);
        /** @var modUserGroupSetting $ugs */
        foreach ($ugss as $ugs) {
            if ($ugs->get('group') === $this->get('primary_group')) {
                $primary[$ugs->get('key')] = $ugs->get('value');
            } else {
                $settings[$ugs->get('key')] = $ugs->get('value');
            }
        }

        return array_merge($settings, $primary);
    }

    /**
     * Gets all Resource Groups this user is assigned to. This may not work in
     * the new model.
     *
     * @access public
     *
     * @param string $ctx The context in which to peruse for Resource Groups
     *
     * @return array An array of Resource Group names.
     */
    public function getResourceGroups($ctx = '')
    {
        if (empty($ctx) && is_object($this->xpdo->context)) {
            $ctx = $this->xpdo->context->get('key');
        }
        $resourceGroups = [];
        $id = $this->get('id') ? (string)$this->get('id') : '0';
        if (isset($_SESSION["modx.user.{$id}.resourceGroups"][$ctx])) {
            $resourceGroups = $_SESSION["modx.user.{$id}.resourceGroups"][$ctx];
        } else {
            $this->loadAttributes([modAccessResourceGroup::class], $ctx, true);
            if (isset($_SESSION["modx.user.{$id}.resourceGroups"][$ctx])) {
                $resourceGroups = $_SESSION["modx.user.{$id}.resourceGroups"][$ctx];
            }
        }

        return $resourceGroups;
    }

    /**
     * Gets all the User Group IDs of the groups this user belongs to.
     *
     * @access public
     * @return array An array of User Group IDs.
     */
    public function getUserGroups()
    {
        $groups = [];
        $id = $this->get('id') ? (string)$this->get('id') : '0';
        if (isset($_SESSION["modx.user.{$id}.userGroups"]) && $this->xpdo->user->get('id') == $this->get('id')) {
            $groups = $_SESSION["modx.user.{$id}.userGroups"];
        } else {
            $memberGroups = $this->xpdo->getCollectionGraph(modUserGroup::class, '{"UserGroupMembers":{}}',
                ['UserGroupMembers.member' => $this->get('id')]);
            if ($memberGroups) {
                /** @var modUserGroup $group */
                foreach ($memberGroups as $group) {
                    $groups[] = $group->get('id');
                }
            }
            $_SESSION["modx.user.{$id}.userGroups"] = $groups;
        }

        return $groups;
    }

    /**
     * Return the Primary Group of this User
     *
     * @return modUserGroup|null
     */
    public function getPrimaryGroup()
    {
        if (!$this->isAuthenticated($this->xpdo->context->get('key'))) {
            return null;
        }
        /** @var modUserGroup $userGroup */
        $userGroup = $this->getOne('PrimaryGroup');
        if (!$userGroup) {
            $c = $this->xpdo->newQuery(modUserGroup::class);
            $c->innerJoin(modUserGroupMember::class, 'UserGroupMembers');
            $c->where([
                'UserGroupMembers.member' => $this->get('id'),
            ]);
            $c->sortby('UserGroupMembers.rank', 'ASC');
            $userGroup = $this->xpdo->getObject(modUserGroup::class, $c);
        }

        return $userGroup;
    }

    /**
     * Gets all the User Group names of the groups this user belongs to.
     *
     * @access public
     * @return array An array of User Group names.
     */
    public function getUserGroupNames()
    {
        $groupNames = [];
        $id = $this->get('id') ? (string)$this->get('id') : '0';
        if (isset($_SESSION["modx.user.{$id}.userGroupNames"]) && $this->xpdo->user->get('id') == $this->get('id')) {
            $groupNames = $_SESSION["modx.user.{$id}.userGroupNames"];
        } else {
            $memberGroups = $this->xpdo->getCollectionGraph(modUserGroup::class, '{"UserGroupMembers":{}}',
                ['UserGroupMembers.member' => $this->get('id')]);
            if ($memberGroups) {
                /** @var modUserGroup $group */
                foreach ($memberGroups as $group) {
                    $groupNames[] = $group->get('name');
                }
            }
            $_SESSION["modx.user.{$id}.userGroupNames"] = $groupNames;
        }

        return $groupNames;
    }

    /**
     * States whether a user is a member of a group or groups. You may specify
     * either a string name of the group, or an array of names.
     *
     * @access public
     *
     * @param string|array $groups   Either a string of a group name or an array
     *                               of names.
     * @param boolean      $matchAll If true, requires the user to be a member of all
     *                               the groups specified. If false, the user can be a member of only one to
     *                               pass. Defaults to false.
     *
     * @return boolean True if the user is a member of any of the groups
     * specified.
     */
    public function isMember($groups, $matchAll = false)
    {
        $isMember = false;
        $groupNames = $this->getUserGroupNames();
        if ($groupNames) {
            if (is_array($groups)) {
                if ($matchAll) {
                    $matches = array_diff($groups, $groupNames);
                    $isMember = empty($matches);
                } else {
                    $matches = array_intersect($groups, $groupNames);
                    $isMember = !empty($matches);
                }
            } else {
                $isMember = (array_search($groups, $groupNames) !== false);
            }
        }

        return $isMember;
    }

    /**
     * Join a User Group, and optionally assign a Role.
     *
     * @access public
     *
     * @param mixed   $groupId Either the name or ID of the User Group to join.
     * @param mixed   $roleId  Optional. Either the name or ID of the Role to
     * @param integer $rank    Optional.
     *                         assign to for the group.
     *
     * @return boolean True if successful.
     */
    public function joinGroup($groupId, $roleId = null, $rank = null)
    {
        $joined = false;

        $groupPk = is_string($groupId) ? ['name' => $groupId] : $groupId;
        /** @var modUserGroup $userGroup */
        $userGroup = $this->xpdo->getObject(modUserGroup::class, $groupPk);
        if (empty($userGroup)) {
            $this->xpdo->log(xPDO::LOG_LEVEL_ERROR, 'User Group not found with key: ' . $groupId);

            return $joined;
        }

        /** @var modUserGroupRole $role */
        if (!empty($roleId)) {
            $rolePk = is_string($roleId) ? ['name' => $roleId] : $roleId;
            $role = $this->xpdo->getObject(modUserGroupRole::class, $rolePk);
            if (empty($role)) {
                $this->xpdo->log(xPDO::LOG_LEVEL_ERROR, 'Role not found with key: ' . $roleId);

                return $joined;
            }
        }

        /** @var modUserGroupMember $member */
        $member = $this->xpdo->getObject(modUserGroupMember::class, [
            'member' => $this->get('id'),
            'user_group' => $userGroup->get('id'),
        ]);
        if (empty($member)) {
            if ($rank == null) {
                $rank = count($this->getMany('UserGroupMembers'));
            }
            $member = $this->xpdo->newObject(modUserGroupMember::class);
            $member->set('member', $this->get('id'));
            $member->set('user_group', $userGroup->get('id'));
            $member->set('rank', $rank);
            if (!empty($role)) {
                $member->set('role', $role->get('id'));
            }
            $joined = $member->save();
            if (!$joined) {
                $this->xpdo->log(xPDO::LOG_LEVEL_ERROR,
                    'An unknown error occurred preventing adding the User to the User Group.');
            } else {
                unset($_SESSION["modx.user.{$this->get('id')}.userGroupNames"],
                    $_SESSION["modx.user.{$this->get('id')}.userGroups"]);
            }
        } else {
            $joined = true;
        }

        return $joined;
    }

    /**
     * Removes the User from the specified User Group.
     *
     * @access public
     *
     * @param mixed $groupId Either the name or ID of the User Group to leave.
     *
     * @return boolean True if successful.
     */
    public function leaveGroup($groupId)
    {
        $left = false;

        $c = $this->xpdo->newQuery(modUserGroupMember::class);
        $c->innerJoin(modUserGroup::class, 'UserGroup');
        $c->where(['member' => $this->get('id')]);

        $fk = is_string($groupId) ? 'name' : 'id';
        $c->where([
            'member' => $this->get('id'),
            'UserGroup.' . $fk => $groupId,
        ]);

        /** @var modUserGroupMember $member */
        $member = $this->xpdo->getObject(modUserGroupMember::class, $c);
        if (empty($member)) {
            $this->xpdo->log(xPDO::LOG_LEVEL_ERROR, 'User could not leave group with key "' . $groupId . '" because the User was not a part of that group.');
        } else {
            $left = $member->remove();
            if (!$left) {
                $this->xpdo->log(xPDO::LOG_LEVEL_ERROR, 'An unknown error occurred preventing removing the User from the User Group.');
            } else {
                unset($_SESSION["modx.user.{$this->get('id')}.userGroupNames"],
                    $_SESSION["modx.user.{$this->get('id')}.userGroups"]);
            }
        }

        return $left;
    }

    /**
     * Remove any locks held by the user.
     *
     * @param array $options An array of options for controlling removal of specific locks or lock
     *                       types.
     *
     * @return boolean True if the process was successful, or false if an error was encountered.
     */
    public function removeLocks(array $options = [])
    {
        $removed = false;
        if ($this->xpdo instanceof modX) {
            if ($this->xpdo->getService('registry', modRegistry::class)) {
                $this->xpdo->registry->addRegister('locks', modDbRegister::class, ['directory' => 'locks']);
                $this->xpdo->registry->locks->connect();

                $this->xpdo->registry->locks->subscribe('/resource/');
                if ($msgs = $this->xpdo->registry->locks->read(['remove_read' => false, 'poll_limit' => 1])) {
                    foreach ($msgs as $resource => $user) {
                        if ($user == $this->get('id')) {
                            $this->xpdo->registry->locks->subscribe('/resource/' . md5($resource));
                            $this->xpdo->registry->locks->read(['remove_read' => true, 'poll_limit' => 1]);
                        }
                    }
                }
                $removed = true;
            }
        }

        return $removed;
    }

    /**
     * Returns a randomly generated password
     *
     * @param integer $length The length of the password
     * @param array   $options
     *
     * @return string The newly generated password
     */
    public function generatePassword($length = null, array $options = [])
    {
        if ($length === null) {
            $length = (int)$this->xpdo->getOption('password_generated_length', null, 16, true);
        }

        $passwordMinimumLength = (int)$this->xpdo->getOption('password_min_length', null, 12, true);
        if ($length < $passwordMinimumLength) {
            $length = $passwordMinimumLength;
        }

        if (empty($options['allowable_characters'])) {
            $options['allowable_characters'] = 'abcdefghjkmnpqrstuvxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        }

        $allowableCharactersLength = strlen($options['allowable_characters']);

        $randomBytes = random_bytes($length);

        $pass = '';
        for ($i = 0; $i < $length; $i++) {
            $randomIndex = ord($randomBytes[$i]) % $allowableCharactersLength;
            $pass .= $options['allowable_characters'][$randomIndex];
        }

        return $pass;
    }

    /**
     * Send an email to the user
     *
     * @param string $message The body of the email
     * @param array  $options An array of options
     *
     * @return boolean True if successful
     */
    public function sendEmail($message, array $options = [])
    {
        if (!($this->xpdo instanceof modX)) {
            return false;
        }
        /** @var modUserProfile $profile */
        $profile = $this->getOne('Profile');
        /** @var modPHPMailer $mail */
        $mail = $this->xpdo->getService('mail', modPHPMailer::class);

        if (!$profile || !$mail) {
            return false;
        }
        $mail->set(modMail::MAIL_BODY, $message);
        $mail->set(modMail::MAIL_FROM, $this->xpdo->getOption('from', $options, $this->xpdo->getOption('emailsender')));
        $mail->set(modMail::MAIL_FROM_NAME,
            $this->xpdo->getOption('fromName', $options, $this->xpdo->getOption('site_name')));
        $mail->set(modMail::MAIL_SENDER,
            $this->xpdo->getOption('sender', $options, $this->xpdo->getOption('emailsender')));
        $mail->set(modMail::MAIL_SUBJECT,
            $this->xpdo->getOption('subject', $options, $this->xpdo->lexicon('emailsubject')));
        $mail->address('to', $profile->get('email'), $profile->get('fullname'));
        $mail->address('reply-to', $this->xpdo->getOption('sender', $options, $this->xpdo->getOption('emailsender')));
        $mail->setHTML($this->xpdo->getOption('html', $options, true));
        if (!$sent = $mail->send()) {
            $err = $this->xpdo->lexicon('error_sending_email_to') . $profile->get('email') . ': ' . $mail->mailer->ErrorInfo;
            $this->xpdo->log(xPDO::LOG_LEVEL_ERROR, $err);
        }
        $mail->reset();

        return $sent;
    }


    /**
     * Get the dashboard for this user
     *
     * @return modDashboard
     */
    public function getDashboard()
    {
        /** @var modUserGroup $userGroup */
        $userGroup = $this->getPrimaryGroup();
        if ($userGroup) {
            /** @var modDashboard $dashboard */
            $dashboard = $userGroup->getOne('Dashboard');
            if (empty($dashboard)) {
                $dashboard = modDashboard::getDefaultDashboard($this->xpdo);
            }
        } else {
            $dashboard = modDashboard::getDefaultDashboard($this->xpdo);
        }

        return $dashboard;
    }

    /**
     * Wrapper method to retrieve this user image
     *
     * @param int    $width   The desired photo width
     * @param int    $height  The desired photo height (if applicable)
     * @param string $default An optional default photo URL
     *
     * @return string The photo URL
     */
    public function getPhoto($width = 128, $height = 128, $default = '')
    {
        $img = $default;

        if ($this->Profile->photo) {
            $img = $this->getProfilePhoto($width, $height);
        } elseif ($this->xpdo->getOption('enable_gravatar')) {
            $img = $this->getGravatar($width);
        }

        return $img;
    }

    /**
     * Retrieve the profile photo, if any
     *
     * @param int $width  The desired photo width
     * @param int $height The desired photo height
     *
     * @return string The photo URL
     */
    public function getProfilePhoto($width = 128, $height = 128)
    {
        if (empty($this->Profile->photo)) {
            return '';
        }
        /** @var modMediaSource $source */
        $source = modMediaSource::getDefaultSource($this->xpdo, $this->xpdo->getOption('photo_profile_source'));

        $thumb_param = [
            "zc" => 1,
            "h" => $height,
            "w" => $width,
            "src" => $this->Profile->photo,
            "source" => $source->id
        ];

        return $this->xpdo->getOption('connectors_url', null, MODX_CONNECTORS_URL)
            . "system/phpthumb.php?" . http_build_query($thumb_param);
    }

    /**
     * Compute the Gravatar photo URL
     *
     * @param int    $size    The desired image size
     * @param string $default The default Gravatar photo
     *
     * @return string The Gravatar photo URL
     */
    public function getGravatar($size = 128, $default = 'retro')
    {
        $gravemail = md5(
            strtolower(
                trim($this->Profile->email)
            )
        );

        return 'https://www.gravatar.com/avatar/'
            . $gravemail . "?s={$size}&d={$default}";
    }
}
