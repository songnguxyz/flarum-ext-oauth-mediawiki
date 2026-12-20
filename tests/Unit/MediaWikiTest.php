<?php

namespace Songnguxyz\OAuthMediaWiki\Tests\Unit;

use Flarum\Forum\Auth\Registration;
use Flarum\Settings\SettingsRepositoryInterface;
use FoF\OAuth\Errors\AuthenticationException;
use PHPUnit\Framework\TestCase;
use Songnguxyz\OAuthMediaWiki\OAuth2\MediaWikiResourceOwner;
use Songnguxyz\OAuthMediaWiki\Providers\MediaWiki;

class MediaWikiTest extends TestCase
{
    private function makeProvider(array $settings = []): MediaWiki
    {
        $repo = new class($settings) implements SettingsRepositoryInterface {
            /** @var array<string, mixed> */
            private array $items;

            public function __construct(array $items)
            {
                $this->items = $items;
            }

            public function all(): array
            {
                return $this->items;
            }

            public function get(string $key, mixed $default = null): mixed
            {
                return $this->items[$key] ?? $default;
            }

            public function set(string $key, mixed $value): void
            {
                $this->items[$key] = $value;
            }

            public function delete(string $keyLike): void
            {
                unset($this->items[$keyLike]);
            }
        };

        return new MediaWiki($repo);
    }

    public function testPkceIsDisabledAndAvatarUrlReturnsNull(): void
    {
        $provider = $this->makeProvider();
        $user = new MediaWikiResourceOwner([
            'sub' => '10',
            'username' => 'ExampleUser',
        ]);

        $this->assertFalse($provider->pkceEnabled());
        $this->assertNull($provider->avatarUrl($user, 'tok'));
    }

    public function testIconReturnsDefaultOrSanitizedCustomValue(): void
    {
        $defaultProvider = $this->makeProvider();
        $this->assertSame('fab fa-wikipedia-w', $defaultProvider->icon());

        $customProvider = $this->makeProvider([
            'fof-oauth.mediawiki.icon' => '  fas fa-book!! --- bad_token  ',
        ]);
        $this->assertSame('fas fa-book badtoken', $customProvider->icon());

        $invalidProvider = $this->makeProvider([
            'fof-oauth.mediawiki.icon' => '--- !!!',
        ]);
        $this->assertSame('fab fa-wikipedia-w', $invalidProvider->icon());
    }

    public function testSuggestionsProvidesTrustedEmailOnlyWhenConfirmed(): void
    {
        $provider = $this->makeProvider();

        $confirmedUser = new MediaWikiResourceOwner([
            'sub' => '10',
            'username' => 'ConfirmedUser',
            'email' => 'confirmed@example.com',
            'confirmed_email' => true,
            'blocked' => false,
        ]);

        $registration = new Registration();
        $provider->suggestions($registration, $confirmedUser, 'tok');

        $this->assertSame('confirmed@example.com', $provider->getProviderVerifiedEmail($confirmedUser, 'tok'));
        $this->assertSame('confirmed@example.com', $registration->getProvided()['email'] ?? null);
        $this->assertSame('ConfirmedUser', $registration->getSuggested()['username'] ?? null);

        $unconfirmedUser = new MediaWikiResourceOwner([
            'sub' => '11',
            'username' => 'UnconfirmedUser',
            'email' => 'unconfirmed@example.com',
            'confirmed_email' => false,
            'blocked' => false,
        ]);

        $unconfirmedReg = new Registration();
        $provider->suggestions($unconfirmedReg, $unconfirmedUser, 'tok');

        $this->assertNull($provider->getProviderVerifiedEmail($unconfirmedUser, 'tok'));
        $this->assertArrayNotHasKey('email', $unconfirmedReg->getProvided());
        $this->assertSame('unconfirmed@example.com', $unconfirmedReg->getSuggested()['email'] ?? null);
    }

    public function testSuggestionsRejectsBlockedUserWithSimpleCodeWhenNoDetails(): void
    {
        $provider = $this->makeProvider();
        $user = new MediaWikiResourceOwner([
            'sub' => '12',
            'username' => 'BlockedUser',
            'blocked' => true,
        ]);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('wiki_user_blocked');

        $provider->suggestions(new Registration(), $user, 'tok');
    }

    public function testSuggestionsFormatsIndefiniteMediaWikiBlockExpiryProperly(): void
    {
        $provider = $this->makeProvider();
        $user = new MediaWikiResourceOwner([
            'sub' => '13',
            'username' => 'IndefBlockedUser',
            'blocked' => true,
            'blockexpiry' => 'infinity',
            'blockreason' => 'Abuse',
        ]);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage(
            'Your MediaWiki account has been blocked and you cannot log in to this forum. This block is indefinite. Reason: Abuse'
        );

        $provider->suggestions(new Registration(), $user, 'tok');
    }

    public function testSuggestionsFormatsTimedBlockExpiryProperly(): void
    {
        $provider = $this->makeProvider();
        $user = new MediaWikiResourceOwner([
            'sub' => '14',
            'username' => 'TempBlockedUser',
            'blocked' => true,
            'blockexpiry' => '2027-01-01T00:00:00Z',
            'blockreason' => 'Cooldown',
        ]);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage(
            'Your MediaWiki account has been blocked and you cannot log in to this forum. Expires: 2027-01-01T00:00:00Z. Reason: Cooldown'
        );

        $provider->suggestions(new Registration(), $user, 'tok');
    }
}
