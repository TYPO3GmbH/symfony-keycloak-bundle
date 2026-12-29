<?php
declare(strict_types=1);

/*
 * This file is part of the package t3g/symfony-keycloak-bundle.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace T3G\Bundle\Keycloak\Service;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2ClientInterface;
use League\OAuth2\Client\Token\AccessToken;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use T3G\Bundle\Keycloak\Security\KeyCloakAuthenticator;

class TokenService
{
    public const CLIENT_ROLE_PREFIX = 'ROLE_CLIENT_';
    private OAuth2ClientInterface $client;
    private SessionInterface $session;
    private ?string $clientId;

    public function __construct(ClientRegistry $clientRegistry, RequestStack $requestStack, ?string $clientId = null)
    {
        $this->client = $clientRegistry->getClient('keycloak');
        $this->session = $requestStack->getSession();
        $this->clientId = $clientId;
    }

    /**
     * @return array{realm_access?: ?array{roles: ?string[]}, resource_access?: ?array<string, array{roles?: ?string[]}>, name?: ?string, preferred_username: string, email?: ?string}
     */
    public function fetchUserData(): array
    {
        $accessToken = $this->getAccessTokenFromSession();

        if (null !== $accessToken) {
            return $this->client->fetchUserFromToken($accessToken)?->toArray();
        }

        return [];
    }

    public function getScopes(): array
    {
        $accessToken = $this->getAccessTokenFromSession();
        if (null === $accessToken) {
            return [];
        }

        $scopes = explode(' ', $accessToken->getValues()['scope'] ?? '');

        return array_map(static fn (string $scope) => 'ROLE_SCOPE_' . strtoupper(str_replace('.', '_', $scope)), $scopes);
    }

    /**
     * Maps the client roles of the configured client to Symfony roles, e.g. `feature.suite` to
     * `ROLE_CLIENT_FEATURE_SUITE`. The prefix keeps them apart from the roles of `role_mapping`, so a client role can
     * never grant a role such as `ROLE_ADMIN`. Roles of other clients are ignored.
     *
     * @param array $userData The user data as returned by fetchUserData()
     * @return string[]
     */
    public function getClientRoles(array $userData): array
    {
        if (null === $this->clientId || '' === $this->clientId) {
            return [];
        }

        $clientRoles = $userData['resource_access'][$this->clientId]['roles'] ?? [];
        if (!is_array($clientRoles)) {
            return [];
        }

        $roles = [];
        foreach ($clientRoles as $clientRole) {
            if (is_string($clientRole) && '' !== $clientRole) {
                $roles[] = self::CLIENT_ROLE_PREFIX . strtoupper(str_replace(['.', '-'], '_', $clientRole));
            }
        }

        return array_values(array_unique($roles));
    }

    public function getAccessTokenFromSession(): ?AccessToken
    {
        if ($this->session->has(KeyCloakAuthenticator::SESSION_KEYCLOAK_ACCESS_TOKEN)) {
            return $this->session->get(KeyCloakAuthenticator::SESSION_KEYCLOAK_ACCESS_TOKEN);
        }

        return null;
    }
}
