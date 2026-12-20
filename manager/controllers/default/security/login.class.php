<?php

/*
 * This file is part of MODX Revolution.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

use MODX\Revolution\modManagerController;
use MODX\Revolution\Processors\ProcessorResponse;
use MODX\Revolution\modUser;
use MODX\Revolution\modUserProfile;
use MODX\Revolution\Processors\Security\User\Update;
use MODX\Revolution\Processors\Security\User\Validation;
use MODX\Revolution\Registry\modDbRegister;
use MODX\Revolution\Registry\modRegistry;
use MODX\Revolution\Security\PasswordResetToken;

/**
 * Loads the login screen
 *
 * @package modx
 * @subpackage manager.controllers
 */
class SecurityLoginManagerController extends modManagerController
{
    public $loadHeader = false;
    public $loadFooter = false;

    public function initialize()
    {
        $this->handleLanguageChange();
        return true;
    }
    /**
     * Check for any permissions or requirements to load page
     * @return bool
     */
    public function checkPermissions()
    {
        return true;
    }

    /**
     * Register custom CSS/JS for the page
     * @return void
     */
    public function loadCustomCssJs()
    {
    }

    /**
     * Custom logic code here for setting placeholders, etc
     * @param array $scriptProperties
     * @return void
     */
    public function process(array $scriptProperties = [])
    {
        $this->handleForgotLoginHash();
        /* Only the emailed hash in the URL opens the confirmation page; a POST
           (confirm or any other login action) must not re-open it. */
        if (!$this->isPostRequest()) {
            $this->showMagicLinkConfirmation();
        }
        $this->preserveReturnUrl();

        if (!empty($this->scriptProperties)) {
            $this->handlePost();
        }

        /* invoke OnManagerLoginFormPrerender event */
        $eventInfo = $this->modx->invokeEvent('OnManagerLoginFormPrerender');
        $eventInfo = is_array($eventInfo) ? implode("\n", $eventInfo) : (string) $eventInfo;
        $this->setPlaceholder('onManagerLoginFormPrerender', $eventInfo);

        $hour = date('H') + (int)$this->modx->getOption('server_offset');
        if ($hour >= 18) {
            $greeting = $this->modx->lexicon('login_greeting_evening');
        } elseif ($hour >= 12) {
            $greeting = $this->modx->lexicon('login_greeting_afternoon');
        } elseif ($hour >= 6) {
            $greeting = $this->modx->lexicon('login_greeting_morning');
        } else {
            $greeting = $this->modx->lexicon('login_greeting_night');
        }
        $this->setPlaceholder('greeting', $greeting);

        $managerUrl = $this->modx->getOption('manager_url');

        // Define background
        $managerTheme = $this->modx->getOption('manager_theme', null, 'default');
        $background = $this->modx->getOption('login_background_image');
        if (empty($background)) {
            $background = $managerUrl . 'templates/' . $managerTheme . '/images/login/default-background.jpg';
        }
        $this->setPlaceholder('background', $background);

        $logo = $this->modx->getOption('login_logo', null, $managerUrl . 'templates/' . $managerTheme . '/images/modx-logo-color.svg', true);
        $this->setPlaceholder('logo', $logo);

        $this->setPlaceholder('siteUrl', $this->modx->getOption('site_url'));
        $this->setPlaceholder('show_help', (int)$this->modx->getOption('login_help_button'));

        $lifetime = $this->modx->getOption('session_cookie_lifetime', null, 0);
        $this->setPlaceholder('rememberme', $output = $this->modx->lexicon('login_remember', ['lifetime' => $this->getLifetimeString($lifetime)]));

        $this->checkForActiveInstallation();
        $this->checkForAllowManagerForgotPassword();

        /* invoke OnManagerLoginFormRender event */
        $eventInfo = $this->modx->invokeEvent('OnManagerLoginFormRender');
        $eventInfo = is_array($eventInfo) ? implode("\n", $eventInfo) : (string) $eventInfo;
        $eventInfo = str_replace('\'', '\\\'', $eventInfo);
        $this->setPlaceholder('onManagerLoginFormRender', $eventInfo);
    }

    public function getLifetimeString($diff)
    {
        $this->modx->lexicon->load('filters');

        $years = intval((floor($diff / 31536000)));
        if ($years) {
            $diff = $diff % 31536000;
        }

        $months = intval((floor($diff / 2628000)));
        if ($months) {
            $diff = $diff % 2628000;
        }

        $weeks = intval((floor($diff / 604800)));
        if ($weeks) {
            $diff = $diff % 604800;
        }

        $days = intval((floor($diff / 86400)));
        if ($days) {
            $diff = $diff % 86400;
        }

        $hours = intval((floor($diff / 3600)));
        if ($hours) {
            $diff = $diff % 3600;
        }

        $minutes = intval((floor($diff / 60)));
        if ($minutes) {
            $diff = $diff % 60;
        }

        $diff = intval($diff);
        $agoTS = [
            'years' => $years,
            'months' => $months,
            'weeks' => $weeks,
            'days' => $days,
            'hours' => $hours,
            'minutes' => $minutes,
            'seconds' => $diff,
        ];

        $ago = [];
        if (!empty($agoTS['years'])) {
            $ago[] = $this->modx->lexicon(($agoTS['years'] > 1 ? 'ago_years' : 'ago_year'), ['time' => $agoTS['years']]);
        }
        if (!empty($agoTS['months'])) {
            $ago[] = $this->modx->lexicon(
                ($agoTS['months'] > 1 ? 'ago_months' : 'ago_month'),
                ['time' => $agoTS['months']]
            );
        }
        if (!empty($agoTS['weeks']) && empty($agoTS['years'])) {
            $ago[] = $this->modx->lexicon(($agoTS['weeks'] > 1 ? 'ago_weeks' : 'ago_week'), ['time' => $agoTS['weeks']]);
        }
        if (!empty($agoTS['days']) && empty($agoTS['months']) && empty($agoTS['years'])) {
            $ago[] = $this->modx->lexicon(($agoTS['days'] > 1 ? 'ago_days' : 'ago_day'), ['time' => $agoTS['days']]);
        }
        if (!empty($agoTS['hours']) && empty($agoTS['weeks']) && empty($agoTS['months']) && empty($agoTS['years'])) {
            $ago[] = $this->modx->lexicon(($agoTS['hours'] > 1 ? 'ago_hours' : 'ago_hour'), ['time' => $agoTS['hours']]);
        }
        if (!empty($agoTS['minutes']) && empty($agoTS['days']) && empty($agoTS['weeks']) && empty($agoTS['months']) && empty($agoTS['years'])) {
            $ago[] = $this->modx->lexicon(
                $agoTS['minutes'] == 1 ? 'ago_minute' : 'ago_minutes',
                ['time' => $agoTS['minutes']]
            );
        }
        if (empty($ago)) { /* handle <1 min */
            $ago[] = $this->modx->lexicon('ago_seconds', ['time' => !empty($agoTS['seconds']) ? $agoTS['seconds'] : 0]);
        }
        $output = implode(', ', $ago);
        return $output;
    }

    /**
     * Determine and save the user cultureKey so it could be used across the whole manager
     *
     * @return string The loaded cultureKey
     */
    public function handleLanguageChange()
    {
        $languages = $this->modx->lexicon->getLanguageList('core');

        $showing = array_flip($languages);
        array_walk($showing, function (&$language, $key) {
            $language = $this->modx->lexicon->getLanguageNativeName($key);
        });

        $ml = $this->modx->sanitizeString($this->modx->getOption('manager_language', $_REQUEST));
        if (!$ml || !in_array($ml, $languages)) {
            $ml = $this->modx->getOption('manager_language', $_SESSION);
            if (!$ml) {
                // Try to detect default browser language
                $accept_languages = strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE']);
                preg_match_all('#([\w-]+)(?:[^,\d]+([\d.]+))?#', $accept_languages, $matches, PREG_SET_ORDER);
                foreach ($matches as $match) {
                    $lang = trim(explode('-', $match[1])[0]);
                    if (in_array($lang, $languages)) {
                        $ml = $lang;
                        break;
                    }
                }
            }
        }
        // Fall back to default language
        if (empty($ml)) {
            $ml = 'en';
        }
        // Save manager language to session
        $_SESSION['manager_language'] = $ml;
        // If user tried to change language - make redirect to hide it from url
        if (!empty($_GET['manager_language'])) {
            unset($_GET['manager_language']);
            $url = MODX_MANAGER_URL;
            if (!empty($_GET)) {
                $url .= '?' . urldecode(http_build_query($_GET));
            }
            $this->modx->sendRedirect($url);
        }
        // Set placeholders and load lexicons
        $this->modx->setOption('cultureKey', $ml);
        $this->modx->lexicon->load('core:login');

        $this->setPlaceholder('cultureKey', $ml);
        $this->setPlaceholder('languages', array_filter($showing));

        return $ml;
    }

    public function checkForAllowManagerForgotPassword()
    {
        $allow = $this->modx->getOption('allow_manager_login_forgot_password', null, true);
        if ($allow) {
            $this->setPlaceholder('allow_forgot_password', true);
        }
    }

    /**
     * Handle the forgot login hash, if existent
     *
     * @return void
     */
    public function handleForgotLoginHash()
    {
        // Handle new password form
        if (!empty($_GET['modhash'])) {
            $hash = $this->modx->sanitizeString($_GET['modhash']);
            $key = PasswordResetToken::storageKey($hash);
            /** @var modDbRegister $registry */
            $registry = $this->modx->getService('registry', modRegistry::class)
                ->getRegister('user', modDbRegister::class);
            $registry->connect();
            $registry->subscribe('/pwd/change/' . $key);
            $record = $registry->read(['poll_limit' => 1, 'remove_read' => false]);
            $value = !empty($record) ? reset($record) : null;
            if ($value !== null && PasswordResetToken::verify($this->modx, '/pwd/change/', $key, $value) !== null) {
                $this->scriptProperties['modhash'] = $this->modx->sanitizeString($hash);
                // Reassign lexicons to smarty so we could use system setting here
                $this->placeholders['_lang']['login_new_password_note'] = $this->modx->lexicon('login_new_password_note', [
                    'length' => $this->modx->getOption('password_min_length', null, 12)
                ]);
                $this->modx->smarty->assign('_lang', $this->placeholders['_lang']);
            } else {
                $this->modx->smarty->assign('error_message', $this->modx->lexicon('login_activation_key_err'));
            }
        }
    }

    /**
     * Build the email URL that opens the confirmation page (does not consume the token).
     *
     * @param string $hash Magic link hash
     * @return string
     */
    private function buildMagicLinkPendingUrl($hash)
    {
        return $this->getHostUrl() .
            $this->modx->getOption('manager_url', null, MODX_MANAGER_URL) .
            '?magiclink_pending=' . rawurlencode($hash);
    }

    /**
     * Absolute URL prefix (scheme and host) of this request.
     *
     * @return string
     */
    private function getHostUrl()
    {
        return $this->modx->getOption('url_scheme', null, MODX_URL_SCHEME) .
            $this->modx->getOption('http_host', null, MODX_HTTP_HOST);
    }

    /**
     * Whether the current request is a POST.
     *
     * @return bool
     */
    private function isPostRequest()
    {
        return isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST';
    }

    /**
     * Whether a URL is a local path (no scheme, host or protocol-relative target).
     *
     * @param mixed $url
     * @return bool
     */
    private function isLocalUrl($url)
    {
        return is_string($url)
            && $url !== ''
            && $url[0] === '/'
            && (!isset($url[1]) || ($url[1] !== '/' && $url[1] !== '\\'));
    }

    /**
     * Show confirmation UI for a magic login hash without touching the registry.
     * Covers new emails (?magiclink_pending=) and legacy emails (?magiclink=).
     * The token is consumed only by a POST confirm_magiclink (see handlePost).
     *
     * @return void
     */
    public function showMagicLinkConfirmation()
    {
        $hash = $this->getMagicLinkHash($_GET);
        if ($hash !== '') {
            $this->setPlaceholder('magiclink_pending_hash', $hash);
        }
    }

    /**
     * Get a validated magic link hash from request data.
     *
     * @param array $request
     * @return string Empty when no valid hash is present
     */
    private function getMagicLinkHash(array $request)
    {
        $hash = $request['magiclink_pending'] ?? $request['magiclink'] ?? '';
        if (!is_string($hash) || !preg_match('/^[A-Za-z0-9_-]{16,128}$/', $hash)) {
            return '';
        }

        return $hash;
    }

    /**
     * Consume a one-time magic login hash and log the user in.
     *
     * @param string $hash Sanitized magic link hash
     * @return void
     */
    private function consumeMagicLoginLink($hash)
    {
        $key = PasswordResetToken::storageKey($hash);
        /** @var modDbRegister $register */
        $register = $this->modx->getService('registry', modRegistry::class)
            ->getRegister('user', modDbRegister::class);
        $register->connect();
        $register->subscribe('/pwd/magiclink/' . $key);

        /* Claim the token first: read() removes it, so a concurrent request
           cannot consume the same link twice. */
        $record = $register->read(['poll_limit' => 1, 'remove_read' => true]);
        $value = !empty($record) ? reset($record) : null;

        /** @var modUser $user */
        if ($value === null || !$user = PasswordResetToken::verify($this->modx, '/pwd/magiclink/', $key, $value)) {
            /* Drop the pending hash so the request form is shown again with the error. */
            $this->setPlaceholder('magiclink_pending_hash', '');
            $this->setPlaceholder('error_message', $this->modx->lexicon('login_magiclink_err'));

            return;
        }

        $this->scriptProperties['passwordgenmethod'] = 's';
        $this->scriptProperties['passwordnotifymethod'] = 'no';
        $this->scriptProperties['newPassword'] = true;
        $this->modx->lexicon->load('core:user');

        // create a temporary password and immediately use it once to login with the standard method
        $password = "tmp-password-" . bin2hex(random_bytes(16));
        $user->set('password', $password);
        $user->save();

        $this->scriptProperties['username'] = $user->get('username');
        $this->scriptProperties['password'] = $password;

        /** @var ProcessorResponse $response */
        $response = $this->modx->runProcessor(\MODX\Revolution\Processors\Security\Login::class, $this->scriptProperties);
        if (($response instanceof ProcessorResponse)) {
            if (!$response->isError()) {
                $url = !empty($this->scriptProperties['returnUrl'])
                    ? $this->scriptProperties['returnUrl']
                    : $this->modx->getOption('manager_url', null, MODX_MANAGER_URL);
                $this->modx->sendRedirect($this->getHostUrl() . rtrim($url, '/'));
            } else {
                $errors = $response->getAllErrors();
                $error_message = implode("\n", $errors);
                $this->setPlaceholder('magiclink_pending_hash', '');
                $this->setPlaceholder('error_message', $error_message);
            }
        }
    }

    /**
     * If the user is coming from a specific mgr action, preserve the return URL and redirect post-login
     * @return void
     */
    public function preserveReturnUrl()
    {
        if (!empty($_SERVER['REQUEST_URI'])) {
            $chars = ["'",'"','(',')',';','>','<','!'];
            $returnUrl = str_replace($chars, '', $_SERVER['REQUEST_URI']);
            /* One-time magic link hashes must not leak into the post-login URL. */
            $returnUrl = preg_replace('/([?&])(?:amp;)?magiclink(?:_pending)?=[^&]*/', '$1', $returnUrl);
            $returnUrl = rtrim(rtrim($returnUrl, '&'), '?');
            $this->setPlaceholder('returnUrl', $returnUrl);
        }
    }

    /**
     * Check to see if there's an active installation in process; if so, notify the user.
     * @return void
     */
    public function checkForActiveInstallation()
    {
        if (isset($this->scriptProperties['installGoingOn'])) {
            $installGoingOn = $this->modx->sanitizeString($this->scriptProperties['installGoingOn']);
        }
        if (isset($installGoingOn)) {
            switch ($installGoingOn) {
                case 1:
                    $this->setPlaceholder('login_message', $this->modx->lexicon('login_cancelled_install_in_progress') . $this->modx->lexicon('login_message'));
                    break;
                case 2:
                    $this->setPlaceholder('login_message', $this->modx->lexicon('login_cancelled_site_was_updated') . $this->modx->lexicon('login_message'));
                    break;
            }
        }
    }

    /**
     * Handle and sanitize any POST actions that come through
     *
     * @return void
     */
    public function handlePost()
    {
        $san = ["'",'"','(',')',';','>','<','../'];
        foreach ($this->scriptProperties as $k => $v) {
            if (!in_array($k, ['returnUrl'])) {
                $this->scriptProperties[$k] = str_replace($san, '', $v);
            } else {
                $chars = ["'",'"','(',')',';','>','<','!','../'];
                $this->scriptProperties[$k] = str_replace($chars, '', $v);
            }
        }

        /* returnUrl is client-controlled: allow local paths only */
        if (isset($this->scriptProperties['returnUrl']) && !$this->isLocalUrl($this->scriptProperties['returnUrl'])) {
            unset($this->scriptProperties['returnUrl']);
        }

        /* handle login */
        if (!empty($this->scriptProperties['login'])) {
            $this->handleLogin();
        } elseif (!empty($this->scriptProperties['forgotlogin']) && $this->modx->getOption('allow_manager_login_forgot_password', null, true)) {
            $this->handleForgotLogin();
        } elseif ($this->isPostRequest() && !empty($this->scriptProperties['confirm_magiclink'])) {
            $hash = $this->getMagicLinkHash(['magiclink' => $this->scriptProperties['magiclink'] ?? '']);
            if ($hash !== '') {
                $this->consumeMagicLoginLink($hash);
            }
        } elseif (!empty($this->scriptProperties['passwordless_login_email']) && $this->modx->getOption('passwordless_activated', null, false)) {
            $this->handlePasswordlessLoginRequest();
        }
        $this->setPlaceholder('_post', $this->scriptProperties);
    }


    /**
     * Handle when a user attempts to log in or change password
     *
     * @return void
     */
    public function handleLogin()
    {
        $hash = $this->modx->sanitizeString($this->scriptProperties['modhash']);
        if (!empty($hash)) {
            $key = PasswordResetToken::storageKey($hash);
            /** @var modDbRegister $registry */
            $registry = $this->modx->getService('registry', modRegistry::class)
                ->getRegister('user', modDbRegister::class);
            $registry->connect();
            $registry->subscribe('/pwd/change/' . $key);
            $record = $registry->read(['poll_limit' => 1, 'remove_read' => false]);
            $value = !empty($record) ? reset($record) : null;
            /** @var modUser $user */
            if ($value === null || !$user = PasswordResetToken::verify($this->modx, '/pwd/change/', $key, $value)) {
                $this->modx->smarty->assign('error_message', $this->modx->lexicon('login_activation_key_err'));

                return;
            }
            /** @var modUserProfile $profile */
            $profile = $user->getOne('Profile');
            $this->scriptProperties['passwordgenmethod'] = 's';
            $this->scriptProperties['passwordnotifymethod'] = 'no';
            $this->scriptProperties['newPassword'] = true;
            $this->modx->lexicon->load('core:user');

            $processor = new Update($this->modx, $this->scriptProperties);
            $processor->modx->error->reset();
            $validator = new Validation($processor, $user, $profile);
            $password = $validator->checkPassword();
            if ($processor->hasErrors()) {
                $error = reset($processor->modx->error->getErrors(true))['msg'];
                $this->modx->smarty->assign('error_message', $error);

                return;
            }
            $user->set('password', $password);
            $user->save();

            $this->scriptProperties['username'] = $user->get('username');
            $this->scriptProperties['password'] = $password;
            $registry->read(['poll_limit' => 1, 'remove_read' => true]);
        }

        /** @var ProcessorResponse $response */
        $response = $this->modx->runProcessor(\MODX\Revolution\Processors\Security\Login::class, $this->scriptProperties);
        if (($response instanceof ProcessorResponse)) {
            if (!$response->isError()) {
                $url = !empty($this->scriptProperties['returnUrl'])
                    ? $this->scriptProperties['returnUrl']
                    : $this->modx->getOption('manager_url', null, MODX_MANAGER_URL);
                $this->modx->sendRedirect($this->getHostUrl() . rtrim($url, '/'));
            } else {
                $errors = $response->getAllErrors();
                $error_message = implode("\n", $errors);
                $this->setPlaceholder('error_message', $error_message);
            }
        }
    }

    /**
     * Handles the action when a user forgets their login
     *
     * @return void
     */
    public function handleForgotLogin()
    {
        $c = $this->modx->newQuery(modUser::class);
        $c->select(['modUser.*', 'Profile.email', 'Profile.fullname']);
        $c->innerJoin(modUserProfile::class, 'Profile');
        $c->where([
            'modUser.username' => $this->scriptProperties['username_reset'],
            'OR:Profile.email:=' => $this->scriptProperties['username_reset'],
        ]);
        /** @var modUser $user */
        $user = $this->modx->getObject(modUser::class, $c);
        if ($user) {
            $activationHash = $this->setActivationHash($user);

            // Send activation email
            $message = $this->modx->lexicon('login_forgot_email');
            $placeholders = array_merge($this->modx->config, $user->toArray());
            $placeholders['hash'] = $activationHash;
            // Store previous placeholders
            $ph = $this->modx->placeholders;
            // now set those useful for modParser
            $this->modx->setPlaceholders($placeholders);
            $this->modx->getParser()->processElementTags('', $message, true, false, '[[', ']]', [], 10);
            $this->modx->getParser()->processElementTags('', $message, true, true, '[[', ']]', [], 10);
            // Then restore previous placeholders to prevent any breakage
            $this->modx->placeholders = $ph;

            $this->modx->smarty->assign('config', $this->modx->config);
            $this->modx->smarty->assign('content', $message);
            $message = $this->modx->smarty->fetch('email/default.tpl');
            $sent = $user->sendEmail($message, [
                'from' => $this->modx->getOption('emailsender'),
                'fromName' => $this->modx->getOption('site_name'),
                'sender' => $this->modx->getOption('emailsender'),
                'subject' => $this->modx->lexicon('login_email_subject'),
                'html' => true,
            ]);
            if (!$sent) {
                $this->setPlaceholder('error_message', $this->modx->lexicon(
                    'mail_to_err_server_error',
                    ['recipient' => $this->scriptProperties['username_reset']]
                ));
            } else {
                $this->setPlaceholder('success_message', $this->modx->lexicon('login_password_reset_act_sent'));
            }
        } else {
            $this->setPlaceholder('success_message', $this->modx->lexicon('login_user_err_nf_email'));
        }
    }


    /**
     * Creates, sets and returns activation/magic-login hash for a user.
     *
     * @param $user
     *
     * @return string
     */
    private function setActivationHash($user, $ttl = 86400, $topic = '/pwd/change/')
    {
        $hash = bin2hex(random_bytes(32));

        /** @var modRegistry $registry */
        $registry = $this->modx->getService('registry', modRegistry::class);
        /** @var modDbRegister $register */
        $register = $registry->getRegister('user', modDbRegister::class);
        $register->connect();
        $register->subscribe($topic);

        $key = PasswordResetToken::storageKey($hash);
        $register->send($topic, [
            $key => PasswordResetToken::sign($user, $topic, $key)
        ], [
            'ttl' => $ttl
        ]);

        return $hash;
    }

    /**
     * Handles the action when a user requests a magic login link.
     *
     * @return void
     * @throws Exception
     */
    public function handlePasswordlessLoginRequest()
    {

        $c = $this->modx->newQuery(modUser::class);
        $c->select(['modUser.*', 'Profile.email', 'Profile.fullname']);
        $c->innerJoin(modUserProfile::class, 'Profile');
        $c->where([
            'Profile.email:=' => $this->scriptProperties['passwordless_login_email'],
        ]);

        /** @var modUser $user */
        $user = $this->modx->getObject(modUser::class, $c);

        if ($user) {
            /** @disregard P1009 */
            $this->modx->log(modX::LOG_LEVEL_DEBUG, "Sending out magic login link for user " . $user->get('id'));

            // Create activation email
            $placeholders = array_merge($this->modx->config, $user->toArray());

            // create the magic login hash
            $placeholders['hash'] = $this->setActivationHash($user, $this->modx->getOption('passwordless_expiration'), '/pwd/magiclink/');
            $placeholders['magic_login_url'] = $this->buildMagicLinkPendingUrl($placeholders['hash']);
            $placeholders['expiration'] = $this->getLifetimeString($this->modx->getOption('passwordless_expiration')); //date('D, d M Y H:i',time() + $this->modx->getOption('passwordless_expiration'));
            $message = $this->modx->lexicon('login_magiclink_email', $placeholders);

            // Store previous placeholders
            $ph = $this->modx->placeholders;
            // now set those useful for modParser
            $this->modx->setPlaceholders($placeholders);
            $this->modx->getParser()->processElementTags('', $message, true, false, '[[', ']]', [], 10);
            $this->modx->getParser()->processElementTags('', $message, true, true, '[[', ']]', [], 10);
            // Then restore previous placeholders to prevent any breakage
            $this->modx->placeholders = $ph;

            // Non-EN lexicons may still hardcode ?magiclink=; rewrite to the pending URL.
            $message = preg_replace('/([?&](?:amp;)?)magiclink=/', '$1magiclink_pending=', $message);

            $this->modx->smarty->assign('config', $this->modx->config);
            $this->modx->smarty->assign('content', $message);
            $message = $this->modx->smarty->fetch('email/default.tpl');
            $sent = $user->sendEmail($message, [
                'from' => $this->modx->getOption('emailsender'),
                'fromName' => $this->modx->getOption('site_name'),
                'sender' => $this->modx->getOption('emailsender'),
                'subject' => $this->modx->lexicon('login_magiclink_subject'),
                'html' => true,
            ]);
            if (!$sent) {
                $this->setPlaceholder('error_message', $this->modx->lexicon('login_magiclink_error_msg'));
            } else {
                $this->setPlaceholder('success_message', $this->modx->lexicon('login_magiclink_default_msg', [
                    'email' => $this->scriptProperties['passwordless_login_email']
                ]));
            }
        } else {
            // this logline can be used to feed fail2ban to blog continuing failures from an IP
            /** @disregard P1009 */
            $this->modx->log(modX::LOG_LEVEL_WARN, "Magic login link failure. User with email '" .
                $this->scriptProperties['passwordless_login_email'] . "' does not exist. IP: " . $_SERVER["REMOTE_ADDR"]);
            $this->setPlaceholder('success_message', $this->modx->lexicon('login_magiclink_default_msg', [
                'email' => $this->scriptProperties['passwordless_login_email'],
            ]));
        }
    }

    /**
     * Return the pagetitle
     *
     * @return string
     */
    public function getPageTitle()
    {
        return $this->modx->lexicon('login');
    }

    /**
     * Return the location of the template file
     * @return string
     */
    public function getTemplateFile()
    {
        return 'security/login.tpl';
    }

    /**
     * Specify the language topics to load
     * @return array
     */
    public function getLanguageTopics()
    {
        return ['login'];
    }
}
