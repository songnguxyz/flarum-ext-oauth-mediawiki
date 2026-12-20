<?php

/*
 * This file is part of songnguxyz/oauth-mediawiki.
 *
 * Copyright (c) 2024 songnguxyz.
 *
 *  For the full copyright and license information, please view the LICENSE.md
 *  file that was distributed with this source code.
 */

namespace Songnguxyz\OAuthMediaWiki\OAuth2;

use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use League\OAuth2\Client\Tool\BearerAuthorizationTrait;
use Psr\Http\Message\ResponseInterface;

class MediaWikiProvider extends AbstractProvider
{
    use BearerAuthorizationTrait;

    /**
     * @var string
     */
    protected $baseUrl = '';

    /**
     * @var string|null
     */
    protected $userAgent;

    /**
     * @param array $options
     * @param array $collaborators
     */
    public function __construct(array $options = [], array $collaborators = [])
    {
        parent::__construct($options, $collaborators);

        if (isset($options['baseUrl'])) {
            $this->baseUrl = rtrim((string) $options['baseUrl'], '/');
        }

        if (!empty($options['userAgent'])) {
            $this->userAgent = (string) $options['userAgent'];
        }
    }

    /**
     * Returns the base URL for authorizing a client.
     *
     * @return string
     */
    public function getBaseAuthorizationUrl()
    {
        return $this->baseUrl . '/oauth2/authorize';
    }

    /**
     * Returns the base URL for requesting an access token.
     *
     * @param array $params
     * @return string
     */
    public function getBaseAccessTokenUrl(array $params)
    {
        return $this->baseUrl . '/oauth2/access_token';
    }

    /**
     * Returns the URL for requesting the resource owner's details.
     *
     * @param AccessToken $token
     * @return string
     */
    public function getResourceOwnerDetailsUrl(AccessToken $token)
    {
        return $this->baseUrl . '/oauth2/resource/profile';
    }

    /**
     * Returns the default scopes used by this provider.
     *
     * @return array
     */
    protected function getDefaultScopes()
    {
        return [];
    }

    /**
     * Checks a provider response for errors.
     *
     * @param ResponseInterface $response
     * @param array|string $data
     * @throws IdentityProviderException
     */
    protected function checkResponse(ResponseInterface $response, $data)
    {
        if ($response->getStatusCode() >= 400) {
            if (is_array($data)) {
                $message = $data['error_description']
                    ?? $data['message']
                    ?? $data['error']
                    ?? $response->getReasonPhrase()
                    ?: 'Unknown error';
            } else {
                $message = trim((string) $data) !== ''
                    ? (string) $data
                    : ($response->getReasonPhrase() ?: 'Unknown error');
            }

            throw new IdentityProviderException(
                (string) $message,
                $response->getStatusCode(),
                $response
            );
        }
    }

    /**
     * Generates a resource owner object from a successful resource owner details request.
     *
     * @param array $response
     * @param AccessToken $token
     * @return MediaWikiResourceOwner
     */
    protected function createResourceOwner(array $response, AccessToken $token)
    {
        // Only query MediaWiki Action API for block details when the profile indicates
        // the user is blocked, avoiding an unnecessary extra HTTP request on normal logins
        // and never overwriting a blocked=true status with false.
        if (!empty($response['blocked'])) {
            $blockInfo = $this->fetchBlockInfo($token);

            if ($blockInfo !== null) {
                $blockInfo['blocked'] = true;
                $response = array_merge($response, $blockInfo);
            }
        }

        return new MediaWikiResourceOwner($response);
    }

    /**
     * Build the MediaWiki Action API URL derived from the configured REST base URL.
     *
     * @return string|null
     */
    protected function buildActionApiUrl(): ?string
    {
        $parsedUrl = parse_url($this->baseUrl);

        if ($parsedUrl === false || empty($parsedUrl['host'])) {
            return null;
        }

        $path = $parsedUrl['path'] ?? '';

        // Replace /rest.php with /api.php if present, otherwise append /api.php
        if (strpos($path, '/rest.php') !== false) {
            $path = str_replace('/rest.php', '/api.php', $path);
        } else {
            $path = rtrim($path, '/') . '/api.php';
        }

        $port = !empty($parsedUrl['port']) ? ':' . $parsedUrl['port'] : '';

        return ($parsedUrl['scheme'] ?? 'https') . '://'
            . $parsedUrl['host']
            . $port
            . $path;
    }

    /**
     * Fetch block information for the authenticated user from MediaWiki API.
     *
     * @param AccessToken $token
     * @return array|null
     */
    protected function fetchBlockInfo(AccessToken $token)
    {
        try {
            $apiUrl = $this->buildActionApiUrl();

            if ($apiUrl === null) {
                return null;
            }

            $url = $apiUrl . '?' . http_build_query([
                'action' => 'query',
                'meta' => 'userinfo',
                'uiprop' => 'blockinfo',
                'format' => 'json',
            ]);

            $request = $this->getAuthenticatedRequest('GET', $url, $token);
            $response = $this->getParsedResponse($request);

            // Extract block information from the response
            if (is_array($response) && isset($response['query']['userinfo'])) {
                $userinfo = $response['query']['userinfo'];

                return [
                    'blocked' => isset($userinfo['blockid']),
                    'blockexpiry' => $userinfo['blockexpiry'] ?? null,
                    'blockreason' => $userinfo['blockreason'] ?? null,
                ];
            }
        } catch (IdentityProviderException $e) {
            // Authentication or API errors (e.g. consumer lacks API grants)
            // Fall back to the blocked flag already present in the OAuth2 profile response
        } catch (\Throwable $e) {
            // Network or parsing errors; fall back to the profile's blocked flag
        }

        return null;
    }

    /**
     * Returns the default headers used by this provider.
     *
     * @return array
     */
    protected function getDefaultHeaders()
    {
        $headers = parent::getDefaultHeaders();

        if ($this->userAgent !== null) {
            $headers['User-Agent'] = $this->userAgent;
        }

        return $headers;
    }
}
