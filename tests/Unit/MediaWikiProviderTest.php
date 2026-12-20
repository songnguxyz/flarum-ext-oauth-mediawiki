<?php

namespace Songnguxyz\OAuthMediaWiki\Tests\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\TestCase;
use Songnguxyz\OAuthMediaWiki\OAuth2\MediaWikiProvider;

class MediaWikiProviderTest extends TestCase
{
    public function testBuildsOAuthEndpointsAndUserAgentHeader(): void
    {
        $provider = new MediaWikiProvider([
            'baseUrl' => 'https://wiki.example.com/w/rest.php/',
            'clientId' => 'id',
            'clientSecret' => 'secret',
            'redirectUri' => 'https://forum.example.com/auth/mediawiki',
            'userAgent' => 'MyForum/1.0',
        ]);

        $token = new AccessToken(['access_token' => 'tok']);

        $this->assertSame('https://wiki.example.com/w/rest.php/oauth2/authorize', $provider->getBaseAuthorizationUrl());
        $this->assertSame('https://wiki.example.com/w/rest.php/oauth2/access_token', $provider->getBaseAccessTokenUrl([]));
        $this->assertSame('https://wiki.example.com/w/rest.php/oauth2/resource/profile', $provider->getResourceOwnerDetailsUrl($token));

        $request = $provider->getAuthenticatedRequest('GET', 'https://wiki.example.com/w/api.php', $token);
        $this->assertSame('MyForum/1.0', $request->getHeaderLine('User-Agent'));
        $this->assertSame('Bearer tok', $request->getHeaderLine('Authorization'));
    }

    public function testNonBlockedUserDoesNotTriggerExtraBlockInfoRequest(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'sub' => '1',
                'username' => 'Alice',
                'email' => 'alice@example.com',
                'confirmed_email' => true,
                'blocked' => false,
            ])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $provider = new MediaWikiProvider([
            'baseUrl' => 'https://wiki.example.com/w/rest.php',
            'clientId' => 'id',
            'clientSecret' => 'secret',
            'redirectUri' => 'https://forum.example.com/auth/mediawiki',
        ], [
            'httpClient' => new Client(['handler' => $stack]),
        ]);

        $owner = $provider->getResourceOwner(new AccessToken(['access_token' => 'tok']));

        $this->assertCount(1, $history);
        $this->assertFalse($owner->isBlocked());
        $this->assertSame('Alice', $owner->getUsername());
    }

    public function testBlockedUserFetchesBlockDetailsWithoutPortInBaseUrl(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'sub' => '2',
                'username' => 'Bob',
                'blocked' => true,
            ])),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'query' => [
                    'userinfo' => [
                        'blockid' => 99,
                        'blockexpiry' => '2027-01-01T00:00:00Z',
                        'blockreason' => 'Vandalism',
                    ],
                ],
            ])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $provider = new MediaWikiProvider([
            'baseUrl' => 'https://wiki.example.com/w/rest.php',
            'clientId' => 'id',
            'clientSecret' => 'secret',
            'redirectUri' => 'https://forum.example.com/auth/mediawiki',
        ], [
            'httpClient' => new Client(['handler' => $stack]),
        ]);

        $owner = $provider->getResourceOwner(new AccessToken(['access_token' => 'tok']));

        $this->assertCount(2, $history);
        $this->assertSame(
            'https://wiki.example.com/w/api.php?action=query&meta=userinfo&uiprop=blockinfo&format=json',
            (string) $history[1]['request']->getUri()
        );
        $this->assertTrue($owner->isBlocked());
        $this->assertSame('2027-01-01T00:00:00Z', $owner->getBlockExpiry());
        $this->assertSame('Vandalism', $owner->getBlockReason());
    }

    public function testBlockedUserPreservesPortAndStaysBlockedWhenApiOmitsBlockId(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'sub' => '3',
                'username' => 'Charlie',
                'blocked' => true,
            ])),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'query' => [
                    'userinfo' => [
                        'id' => 3,
                    ],
                ],
            ])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $provider = new MediaWikiProvider([
            'baseUrl' => 'https://wiki.example.com:8443/w/rest.php',
            'clientId' => 'id',
            'clientSecret' => 'secret',
            'redirectUri' => 'https://forum.example.com/auth/mediawiki',
        ], [
            'httpClient' => new Client(['handler' => $stack]),
        ]);

        $owner = $provider->getResourceOwner(new AccessToken(['access_token' => 'tok']));

        $this->assertCount(2, $history);
        $this->assertSame(
            'https://wiki.example.com:8443/w/api.php?action=query&meta=userinfo&uiprop=blockinfo&format=json',
            (string) $history[1]['request']->getUri()
        );
        $this->assertTrue($owner->isBlocked());
    }

    public function testCheckResponseHandlesNonJsonStringErrorBody(): void
    {
        $mock = new MockHandler([
            new Response(502, ['Content-Type' => 'text/html'], '<html>Bad Gateway</html>'),
        ]);
        $stack = HandlerStack::create($mock);

        $provider = new MediaWikiProvider([
            'baseUrl' => 'https://wiki.example.com/w/rest.php',
            'clientId' => 'id',
            'clientSecret' => 'secret',
            'redirectUri' => 'https://forum.example.com/auth/mediawiki',
        ], [
            'httpClient' => new Client(['handler' => $stack]),
        ]);

        $this->expectException(IdentityProviderException::class);
        $this->expectExceptionCode(502);

        $provider->getResourceOwner(new AccessToken(['access_token' => 'tok']));
    }
}
