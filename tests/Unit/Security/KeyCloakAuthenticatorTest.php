<?php declare(strict_types=1);

/*
 * This file is part of the package t3g/symfony-keycloak-bundle.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace T3G\Bundle\Keycloak\Tests\Unit\Security;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2Client;
use League\OAuth2\Client\Provider\GenericResourceOwner;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\RouterInterface;
use T3G\Bundle\Keycloak\Security\KeyCloakAuthenticator;
use T3G\Bundle\Keycloak\Security\KeyCloakUserProvider;
use T3G\Bundle\Keycloak\Service\RedirectService;
use T3G\Bundle\Keycloak\Service\TokenService;

class KeyCloakAuthenticatorTest extends TestCase
{
    private const CLIENT_ID = 'my-typo3-org';
    private const ROLE_MAPPING = ['admin' => 'ROLE_ADMIN', 'my_role' => 'ROLE_MY_ROLE'];
    private const BASE_ROLES = ['ROLE_SCOPE_OPENID', 'ROLE_SCOPE_ROLES', 'ROLE_USER', 'ROLE_OAUTH_USER'];

    public function testClientRolesOfConfiguredClientAreAddedToRealmRoles(): void
    {
        $roles = $this->authenticate([
            'realm_access' => ['roles' => ['my-role']],
            'resource_access' => [
                self::CLIENT_ID => ['roles' => ['feature.suite']],
                'other-client' => ['roles' => ['feature.other']],
            ],
        ]);

        self::assertEqualsCanonicalizing(['ROLE_MY_ROLE', 'ROLE_CLIENT_FEATURE_SUITE', ...self::BASE_ROLES], $roles);
    }

    public function testMissingResourceAccessGivesNoExtraRoles(): void
    {
        $roles = $this->authenticate(['realm_access' => ['roles' => ['my-role']]]);

        self::assertEqualsCanonicalizing(['ROLE_MY_ROLE', ...self::BASE_ROLES], $roles);
    }

    public function testClientRoleNamedLikeMappedRealmRoleDoesNotGrantMappedRole(): void
    {
        $roles = $this->authenticate([
            'realm_access' => ['roles' => []],
            'resource_access' => [self::CLIENT_ID => ['roles' => ['admin', 'my-role']]],
        ]);

        self::assertNotContains('ROLE_ADMIN', $roles);
        self::assertNotContains('ROLE_MY_ROLE', $roles);
        self::assertEqualsCanonicalizing(['ROLE_CLIENT_ADMIN', 'ROLE_CLIENT_MY_ROLE', ...self::BASE_ROLES], $roles);
    }

    /**
     * @return string[]
     */
    private function authenticate(array $userData): array
    {
        $userData['preferred_username'] = 'oelie.boelie';

        $client = $this->createMock(OAuth2Client::class);
        $client->method('getAccessToken')->willReturn(new AccessToken(['access_token' => 'token', 'scope' => 'openid roles']));
        $client->method('fetchUserFromToken')->willReturn(new GenericResourceOwner($userData, 'sub'));
        $clientRegistry = $this->createMock(ClientRegistry::class);
        $clientRegistry->method('getClient')->with('keycloak')->willReturn($client);

        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $authenticator = new KeyCloakAuthenticator(
            $clientRegistry,
            $requestStack,
            $this->createMock(RouterInterface::class),
            new KeyCloakUserProvider(self::ROLE_MAPPING),
            new TokenService($clientRegistry, $requestStack, self::CLIENT_ID),
            $this->createMock(RedirectService::class)
        );

        return $authenticator->authenticate($request)->getUser()->getRoles();
    }
}
