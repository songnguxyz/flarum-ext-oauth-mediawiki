<?php

namespace Songnguxyz\OAuthMediaWiki\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Songnguxyz\OAuthMediaWiki\OAuth2\MediaWikiResourceOwner;

class MediaWikiResourceOwnerTest extends TestCase
{
    public function testExtractsStandardMediaWikiProfileFields(): void
    {
        $owner = new MediaWikiResourceOwner([
            'sub' => '42',
            'username' => 'ExampleUser',
            'realname' => 'Example User',
            'email' => 'user@example.com',
            'confirmed_email' => true,
            'blocked' => false,
            'editcount' => 123,
            'groups' => ['*', 'user'],
            'rights' => ['read', 'edit'],
            'grants' => ['mwoauth-authonlyprivate'],
            'registered' => '20240101000000',
        ]);

        $this->assertSame('42', $owner->getId());
        $this->assertSame('ExampleUser', $owner->getUsername());
        $this->assertSame('Example User', $owner->getRealName());
        $this->assertSame('user@example.com', $owner->getEmail());
        $this->assertTrue($owner->isEmailConfirmed());
        $this->assertFalse($owner->isBlocked());
        $this->assertSame(123, $owner->getEditCount());
        $this->assertSame(['*', 'user'], $owner->getGroups());
        $this->assertSame(['read', 'edit'], $owner->getRights());
        $this->assertSame(['mwoauth-authonlyprivate'], $owner->getGrants());
        $this->assertSame('20240101000000', $owner->getRegistered());
    }

    public function testNormalizesEmptyEmailAndStrictEmailVerificationFlags(): void
    {
        $emptyEmail = new MediaWikiResourceOwner([
            'email' => '',
            'confirmed_email' => false,
        ]);
        $this->assertNull($emptyEmail->getEmail());
        $this->assertFalse($emptyEmail->isEmailConfirmed());

        $stringFalse = new MediaWikiResourceOwner([
            'email' => 'user@example.com',
            'confirmed_email' => 'false',
        ]);
        $this->assertFalse($stringFalse->isEmailConfirmed());

        $oidcVerified = new MediaWikiResourceOwner([
            'email' => 'user@example.com',
            'email_verified' => true,
        ]);
        $this->assertTrue($oidcVerified->isEmailConfirmed());
    }

    public function testStrictBlockedFlagHandling(): void
    {
        $blocked = new MediaWikiResourceOwner([
            'blocked' => true,
            'blockexpiry' => 'infinity',
            'blockreason' => 'Spam',
        ]);
        $this->assertTrue($blocked->isBlocked());
        $this->assertSame('infinity', $blocked->getBlockExpiry());
        $this->assertSame('Spam', $blocked->getBlockReason());

        $stringFalse = new MediaWikiResourceOwner([
            'blocked' => 'false',
        ]);
        $this->assertFalse($stringFalse->isBlocked());
    }
}
