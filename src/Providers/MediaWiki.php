<?php

/*
 * This file is part of songnguxyz/oauth-mediawiki.
 *
 * Copyright (c) 2024 songnguxyz.
 *
 *  For the full copyright and license information, please view the LICENSE.md
 *  file that was distributed with this source code.
 */

namespace Songnguxyz\OAuthMediaWiki\Providers;

use Flarum\Forum\Auth\Registration;
use FoF\OAuth\Errors\AuthenticationException;
use FoF\OAuth\Provider;
use League\OAuth2\Client\Provider\AbstractProvider;
use Songnguxyz\OAuthMediaWiki\OAuth2\MediaWikiProvider;
use Songnguxyz\OAuthMediaWiki\OAuth2\MediaWikiResourceOwner;

class MediaWiki extends Provider
{
    private const ICON_TOKEN_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/i';

    protected ?MediaWikiProvider $provider = null;

    public function name(): string
    {
        return 'mediawiki';
    }

    public function link(): string
    {
        return 'https://www.mediawiki.org/wiki/OAuth/For_Developers';
    }

    public function icon(): string
    {
        $customIcon = $this->getSetting('icon');

        if ($customIcon !== '') {
            $customIcon = $this->sanitizeIcon($customIcon);

            if ($customIcon !== '') {
                return $customIcon;
            }
        }

        return 'fab fa-wikipedia-w';
    }

    public function fields(): array
    {
        return [
            'base_url'      => 'required',
            'client_id'     => 'required',
            'client_secret' => 'required',
            'user_agent'    => '',
            'icon'          => '',
        ];
    }

    public function provider(string $redirectUri): AbstractProvider
    {
        return $this->provider = new MediaWikiProvider([
            'baseUrl'      => $this->getSetting('base_url'),
            'clientId'     => $this->getSetting('client_id'),
            'clientSecret' => $this->getSetting('client_secret'),
            'redirectUri'  => $redirectUri,
            'userAgent'    => $this->getSetting('user_agent'),
        ]);
    }

    public function pkceEnabled(): bool
    {
        return false;
    }

    public function options(): array
    {
        return ['scope' => []];
    }

    /**
     * @param MediaWikiResourceOwner $user
     */
    public function suggestions(Registration $registration, mixed $user, string $token): void
    {
        // Check if the user is blocked in the wiki
        if ($user->isBlocked()) {
            $expiry = $user->getBlockExpiry();
            $reason = $user->getBlockReason();

            // If we have detailed block information, build a detailed message
            // Note: The error message will be automatically escaped by Blade's {{ }} syntax
            // when rendered in the error template, preventing XSS attacks
            if ($expiry || $reason) {
                $message = 'Your MediaWiki account has been blocked and you cannot log in to this forum.';

                if ($expiry && !$this->isIndefiniteExpiry($expiry)) {
                    $message .= ' Expires: ' . $expiry . '.';
                } else {
                    $message .= ' This block is indefinite.';
                }

                if ($reason) {
                    $message .= ' Reason: ' . $reason;
                }
            } else {
                // Use the simple error code that will be translated via locale
                $message = 'wiki_user_blocked';
            }

            throw new AuthenticationException($message);
        }

        $this->verifyEmail($email = $user->getEmail());

        if ($this->getProviderVerifiedEmail($user, $token) !== null) {
            $registration->provideTrustedEmail($email);
        } else {
            $registration->suggestEmail($email);
        }

        $registration
            ->suggestUsername($user->getUsername() ?: '')
            ->setPayload($user->toArray());
    }

    /**
     * MediaWiki does not expose a standard user avatar URL in its OAuth2 profile.
     * Returning null explicitly avoids FoF OAuth re-running suggestions() on account link.
     *
     * @param MediaWikiResourceOwner $user
     */
    public function avatarUrl(mixed $user, string $token): ?string
    {
        return null;
    }

    /**
     * Return the user's email address only when MediaWiki confirms it is verified.
     *
     * @param MediaWikiResourceOwner $user
     */
    public function getProviderVerifiedEmail(mixed $user, string $token): ?string
    {
        if (!$user instanceof MediaWikiResourceOwner || !$user->isEmailConfirmed()) {
            return null;
        }

        return $user->getEmail();
    }

    protected function isIndefiniteExpiry(string $expiry): bool
    {
        return in_array(strtolower(trim($expiry)), ['infinity', 'indefinite', 'infinite'], true);
    }

    protected function sanitizeIcon(string $icon): string
    {
        $tokens = preg_split('/\s+/', trim($icon));

        if ($tokens === false) {
            return '';
        }

        $tokens = array_values(
            array_filter(
                array_map(
                    static function ($token) {
                        $token = (string) preg_replace('/[^a-z0-9-]/i', '', $token);

                        return preg_match(self::ICON_TOKEN_PATTERN, $token) === 1 ? $token : null;
                    },
                    $tokens
                )
            )
        );

        return implode(' ', $tokens);
    }
}
