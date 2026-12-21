<?php

/*
 * This file is part of MODX Revolution.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

namespace MODX\Revolution\Processors\Security\Profile;

use MODX\Revolution\modUser;
use MODX\Revolution\modUserProfile;
use MODX\Revolution\Processors\Processor;

/**
 * Update a user profile
 * @package MODX\Revolution\Processors\Security\Profile
 */
class Update extends Processor
{
    /** @var modUserProfile $profile */
    public $profile;

    /**
     * @return bool
     */
    public function checkPermissions()
    {
        return $this->modx->hasPermission('change_profile');
    }

    /**
     * @return array
     */
    public function getLanguageTopics()
    {
        return ['user'];
    }

    /**
     * @return bool|string|null
     */
    public function initialize()
    {
        $this->profile = $this->modx->user->getOne('Profile');
        if ($this->profile === null) {
            return $this->modx->lexicon('user_profile_err_not_found');
        }
        return true;
    }

    /**
     * {@inheritDoc}
     * @return array|string
     */
    public function process()
    {
        if (!$this->validate()) {
            return $this->failure();
        }

        $this->prepare();

        /* save profile */
        if ($this->profile->save() === false) {
            return $this->failure($this->modx->lexicon('user_profile_err_save'));
        }

        /* log manager action */
        $this->modx->logManagerAction('save_profile', modUser::class, $this->modx->user->get('id'));

        /* Change password */
        if ($this->getProperty('newpassword') !== 'false') {
            $newPassword = $this->getProperty('password_new');
            $oldPassword = $this->getProperty('password_old');
            if (!$this->modx->user->changePassword($newPassword, $oldPassword)) {
                return $this->failure($this->modx->lexicon('user_err_password_invalid_old'));
            }

            $this->modx->logManagerAction('change_profile_password', modUser::class, $this->modx->user->get('id'));

            return $this->success($this->modx->lexicon('user_password_changed', [
                'password' => $this->getProperty('password_new')
            ]));
        }

        return $this->success($this->modx->lexicon('success'), $this->profile->toArray());
    }

    public function prepare()
    {
        $properties = $this->getProperties();

        /* format and set data */
        $dob = $this->getProperty('dob');
        if (!empty($dob)) {
            $dateFormat = $this->modx->getOption('manager_date_format', null, 'Y-m-d', true);
            $date = \DateTimeImmutable::createFromFormat($dateFormat, $dob);
            if ($date === false) {
                $this->addFieldError('dob', $this->modx->lexicon('user_err_not_specified_dob'));
            } else {
                $properties['dob'] = $date->getTimestamp();
            }
        }

        $this->profile->fromArray($properties);
    }

    public function validate()
    {
        $this->validatePrimaryEmailUniqueness();
        $this->validateBackupEmail();

        if ($this->getProperty('newpassword') !== 'false') {
            $oldPassword = $this->getProperty('password_old');
            $newPassword = $this->getProperty('password_new');
            $confirmPassword = $this->getProperty('password_confirm');

            /* if changing the password */
            if (!$this->modx->user->passwordMatches($oldPassword)) {
                $this->addFieldError('password_old', $this->modx->lexicon('user_err_password_invalid_old'));
            }
            if (empty($newPassword) || strlen($newPassword) < $this->modx->getOption('password_min_length', null, 12)) {
                $this->addFieldError('password_new', $this->modx->lexicon('user_err_password_too_short'));
            } elseif (!preg_match('/^[^\'\x3c\x3e\(\);\x22\x7b\x7d\x2f\x5c]+$/', $newPassword)) {
                $this->addFieldError('password_new', $this->modx->lexicon('user_err_password_invalid'));
            }
            if (empty($confirmPassword) || strcmp($newPassword, $confirmPassword) != 0) {
                $this->addFieldError('password_confirm', $this->modx->lexicon('user_err_password_no_match'));
            }
        }
        return !$this->hasErrors();
    }

    /**
     * Validates backup email: format, length, uniqueness, and that it differs from primary email.
     */
    private function validateBackupEmail(): void
    {
        $properties = $this->getProperties();
        /* Only touch the field when the client sent it, otherwise an API call
           without backup_email would erase the stored one. */
        if (!array_key_exists('backup_email', $properties)) {
            return;
        }
        $backupEmail = trim((string) $properties['backup_email']);
        /* Persist the trimmed value: login matches it verbatim. */
        $this->setProperty('backup_email', $backupEmail);
        if ($backupEmail === '') {
            return;
        }
        $length = function_exists('mb_strlen') ? mb_strlen($backupEmail, 'UTF-8') : strlen($backupEmail);
        if ($length > 100) {
            $this->addFieldError('backup_email', $this->modx->lexicon('user_err_not_specified_email'));
            return;
        }
        if (!filter_var($backupEmail, FILTER_VALIDATE_EMAIL)) {
            $this->addFieldError('backup_email', $this->modx->lexicon('user_err_not_specified_email'));
            return;
        }
        $primaryEmail = trim((string) $this->getProperty('email', $this->profile->get('email')));
        if (strtolower($backupEmail) === strtolower($primaryEmail)) {
            $this->addFieldError('backup_email', $this->modx->lexicon('user_err_backup_email_same'));
            return;
        }
        if (modUserProfile::isLoginEmailTaken($this->modx, $backupEmail, $this->modx->user->get('id'))) {
            $this->addFieldError('backup_email', $this->modx->lexicon('user_err_already_exists_email'));
        }
    }

    /**
     * Ensures primary email does not collide with other profiles' login addresses.
     */
    private function validatePrimaryEmailUniqueness(): void
    {
        $email = trim((string) $this->getProperty('email', ''));
        if ($email === '') {
            return;
        }
        if (strlen($email) > 100) {
            $this->addFieldError('email', $this->modx->lexicon('user_err_not_specified_email'));
            return;
        }

        $excludeId = $this->modx->user->get('id');
        if (!$this->modx->getOption('allow_multiple_emails', null, true)) {
            if (modUserProfile::isLoginEmailTaken($this->modx, $email, $excludeId)) {
                $this->addFieldError('email', $this->modx->lexicon('user_err_already_exists_email'));
            }
            return;
        }

        $criteria = $this->modx->newQuery(modUserProfile::class);
        $criteria->where([
            'backup_email:=' => $email,
            'internalKey:!=' => (int) $excludeId,
        ]);
        if ($this->modx->getCount(modUserProfile::class, $criteria) > 0) {
            $this->addFieldError('email', $this->modx->lexicon('user_err_already_exists_email'));
        }
    }
}
