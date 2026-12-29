<?php declare(strict_types=1);

/*
 * This file is part of the package t3g/symfony-keycloak-bundle.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace T3G\Bundle\Keycloak\Tests\Unit\Service;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use T3G\Bundle\Keycloak\Service\TokenService;

class TokenServiceTest extends TestCase
{
    public function testClientRolesOfConfiguredClientAreMapped(): void
    {
        $userData = [
            'resource_access' => [
                'my-typo3-org' => ['roles' => ['feature.suite', 'beta-tester', 'Feature.Mixed-Case']],
            ],
        ];

        self::assertSame(
            ['ROLE_CLIENT_FEATURE_SUITE', 'ROLE_CLIENT_BETA_TESTER', 'ROLE_CLIENT_FEATURE_MIXED_CASE'],
            $this->createTokenService('my-typo3-org')->getClientRoles($userData)
        );
    }

    public function testClientRolesOfOtherClientsAreIgnored(): void
    {
        $userData = [
            'resource_access' => [
                'account' => ['roles' => ['manage-account']],
                'my-typo3-org' => ['roles' => ['feature.suite']],
                'other-client' => ['roles' => ['feature.other']],
            ],
        ];

        self::assertSame(['ROLE_CLIENT_FEATURE_SUITE'], $this->createTokenService('my-typo3-org')->getClientRoles($userData));
    }

    #[DataProvider('noClientRolesDataProvider')]
    public function testNoClientRolesGiveNoRoles(array $userData): void
    {
        self::assertSame([], $this->createTokenService('my-typo3-org')->getClientRoles($userData));
    }

    public static function noClientRolesDataProvider(): \Iterator
    {
        yield 'resource_access missing' => [['preferred_username' => 'oelie.boelie', 'realm_access' => ['roles' => ['admin']]]];
        yield 'resource_access null' => [['resource_access' => null]];
        yield 'configured client missing' => [['resource_access' => ['account' => ['roles' => ['manage-account']]]]];
        yield 'roles missing' => [['resource_access' => ['my-typo3-org' => []]]];
        yield 'roles not a list' => [['resource_access' => ['my-typo3-org' => ['roles' => 'feature.suite']]]];
        yield 'roles empty or not strings' => [['resource_access' => ['my-typo3-org' => ['roles' => ['', null, 42, ['nested']]]]]];
    }

    public function testDuplicatesAfterNormalisationAreRemoved(): void
    {
        $userData = ['resource_access' => ['my-typo3-org' => ['roles' => ['feature.suite', 'feature-suite']]]];

        self::assertSame(['ROLE_CLIENT_FEATURE_SUITE'], $this->createTokenService('my-typo3-org')->getClientRoles($userData));
    }

    public function testNoClientRolesWithoutConfiguredClient(): void
    {
        $userData = ['resource_access' => ['my-typo3-org' => ['roles' => ['feature.suite']]]];

        self::assertSame([], $this->createTokenService(null)->getClientRoles($userData));
        self::assertSame([], $this->createTokenService('')->getClientRoles($userData));
    }

    private function createTokenService(?string $clientId): TokenService
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $clientRegistry = $this->createMock(ClientRegistry::class);
        $clientRegistry->method('getClient')->with('keycloak')->willReturn($this->createMock(OAuth2Client::class));

        return new TokenService($clientRegistry, $requestStack, $clientId);
    }
}
