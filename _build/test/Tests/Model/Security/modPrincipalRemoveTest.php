<?php

/*
 * This file is part of the MODX Revolution package.
 *
 * Copyright (c) MODX, LLC
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 *
 * @package modx-test
 */

namespace MODX\Revolution\Tests\Model\Security;

use MODX\Revolution\modAccessContext;
use MODX\Revolution\modUser;
use MODX\Revolution\modUserGroup;
use MODX\Revolution\modUserGroupMember;
use MODX\Revolution\modUserProfile;
use MODX\Revolution\MODxTestCase;

/**
 * Tests for the ACL cleanup performed when removing a principal.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Security
 * @group modPrincipal
 */
class modPrincipalRemoveTest extends MODxTestCase
{
    /** @var int[] */
    private $aclIds = [];

    /**
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        $this->modx->eventMap = [];
        $this->aclIds = [];
        $this->cleanupFixtures();
    }

    /**
     * @after
     */
    public function tearDownFixtures()
    {
        $this->cleanupFixtures();
        parent::tearDownFixtures();
    }

    private function cleanupFixtures()
    {
        foreach ($this->aclIds as $aclId) {
            $acl = $this->modx->getObject(modAccessContext::class, $aclId);
            if ($acl) {
                $acl->remove();
            }
        }
        $this->aclIds = [];
        $groups = $this->modx->getCollection(modUserGroup::class, ['name:LIKE' => 'Unit Test Principal%']);
        foreach ($groups as $group) {
            $group->remove();
        }
        $users = $this->modx->getCollection(modUser::class, ['username:LIKE' => 'unit-test-principal%']);
        foreach ($users as $user) {
            $user->remove();
        }
    }

    private function createGroup($name, $parent = 0)
    {
        $group = $this->modx->newObject(modUserGroup::class);
        $group->fromArray(['name' => $name, 'parent' => $parent], '', true);
        $this->assertTrue($group->save(), 'Could not create the test user group.');
        return $group;
    }

    private function createAcl($principal, $principalClass = modUserGroup::class)
    {
        $acl = $this->modx->newObject(modAccessContext::class);
        $acl->fromArray([
            'target' => 'web',
            'principal_class' => $principalClass,
            'principal' => $principal,
            'authority' => 9999,
            'policy' => 3,
        ], '', true);
        $this->assertTrue($acl->save(), 'Could not create the test ACL.');
        $this->aclIds[] = $acl->get('id');
        return $acl;
    }

    private function createUser($username)
    {
        $user = $this->modx->newObject(modUser::class);
        $user->fromArray(['username' => $username, 'active' => 1, 'password' => 'unittest'], '', true);
        $profile = $this->modx->newObject(modUserProfile::class);
        $profile->fromArray(['email' => $username . '@example.com'], '', true);
        $user->addOne($profile, 'Profile');
        $this->assertTrue($user->save(), 'Could not create the test user.');
        $profile->save();
        return $user;
    }

    /**
     * Removing a user must not delete the ACLs of the group it belongs to.
     */
    public function testRemoveUserKeepsGroupAcl()
    {
        $group = $this->createGroup('Unit Test Principal Group');
        $acl = $this->createAcl($group->get('id'));
        $user = $this->createUser('unit-test-principal-user');
        $member = $this->modx->newObject(modUserGroupMember::class);
        $member->fromArray(['user_group' => $group->get('id'), 'member' => $user->get('id'), 'role' => 1], '', true);
        $member->save();

        $loaded = $this->modx->getObject(modUser::class, $user->get('id'));
        $this->assertTrue($loaded->remove(), 'Removing the user failed.');

        $this->assertNull($this->modx->getObject(modUser::class, $user->get('id')), 'The user was not removed.');
        $this->assertNotNull(
            $this->modx->getObject(modAccessContext::class, $acl->get('id')),
            'The ACL of the group must survive the user removal.'
        );
    }

    /**
     * Removing a group deletes its ACLs.
     */
    public function testRemoveGroupDeletesAcl()
    {
        $group = $this->createGroup('Unit Test Principal Group 2');
        $acl = $this->createAcl($group->get('id'));

        $loaded = $this->modx->getObject(modUserGroup::class, $group->get('id'));
        $this->assertTrue($loaded->remove(), 'Removing the group failed.');

        $this->assertNull($this->modx->getObject(modUserGroup::class, $group->get('id')), 'The group was not removed.');
        $this->assertNull(
            $this->modx->getObject(modAccessContext::class, $acl->get('id')),
            'The ACL of the group was not removed.'
        );
    }

    /**
     * Removing a parent group cascades into child groups without nested transaction errors.
     */
    public function testRemoveParentGroupWithChildGroups()
    {
        $parent = $this->createGroup('Unit Test Principal Parent');
        $child = $this->createGroup('Unit Test Principal Child', $parent->get('id'));
        $parentAcl = $this->createAcl($parent->get('id'));
        $childAcl = $this->createAcl($child->get('id'));

        $loaded = $this->modx->getObject(modUserGroup::class, $parent->get('id'));
        $this->assertTrue($loaded->remove(), 'Removing the parent group failed.');

        $this->assertNull(
            $this->modx->getObject(modUserGroup::class, $parent->get('id')),
            'The parent group was not removed.'
        );
        $this->assertNull(
            $this->modx->getObject(modUserGroup::class, $child->get('id')),
            'The child group was not removed.'
        );
        $this->assertNull(
            $this->modx->getObject(modAccessContext::class, $parentAcl->get('id')),
            'The ACL of the parent group was not removed.'
        );
        $this->assertNull(
            $this->modx->getObject(modAccessContext::class, $childAcl->get('id')),
            'The ACL of the child group was not removed.'
        );
    }

    /**
     * remove() must be usable inside an outer transaction without nesting one.
     */
    public function testRemoveInsideOuterTransaction()
    {
        $group = $this->createGroup('Unit Test Principal Transaction');

        $this->assertTrue($this->modx->beginTransaction(), 'Could not begin the outer transaction.');
        try {
            $this->assertTrue($group->remove(), 'Removing the group inside a transaction failed.');
            $this->assertTrue($this->modx->commit(), 'Could not commit the outer transaction.');
        } catch (\Throwable $e) {
            $this->modx->rollBack();
            throw $e;
        }

        $this->assertNull($this->modx->getObject(modUserGroup::class, $group->get('id')), 'The group was not removed.');
    }

    /**
     * ACLs stored for another principal class with the same numeric id are not deleted.
     */
    public function testRemoveDoesNotDeleteAclOfAnotherPrincipalClass()
    {
        $group = $this->createGroup('Unit Test Principal Shared Id');
        $groupAcl = $this->createAcl($group->get('id'));
        $otherAcl = $this->createAcl($group->get('id'), modUser::class);

        $group->remove();

        $this->assertNull(
            $this->modx->getObject(modAccessContext::class, $groupAcl->get('id')),
            'The ACL of the group was not removed.'
        );
        $this->assertNotNull(
            $this->modx->getObject(modAccessContext::class, $otherAcl->get('id')),
            'The ACL of another principal class was deleted.'
        );
    }
}
