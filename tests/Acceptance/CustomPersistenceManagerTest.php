<?php

declare(strict_types=1);

namespace League\Bundle\OAuth2ServerBundle\Tests\Acceptance;

use League\Bundle\OAuth2ServerBundle\Event\UserResolveEvent;
use League\Bundle\OAuth2ServerBundle\Manager\AccessTokenManagerInterface;
use League\Bundle\OAuth2ServerBundle\Manager\AuthorizationCodeManagerInterface;
use League\Bundle\OAuth2ServerBundle\Manager\ClientManagerInterface;
use League\Bundle\OAuth2ServerBundle\Manager\DeviceCodeManagerInterface;
use League\Bundle\OAuth2ServerBundle\Manager\RefreshTokenManagerInterface;
use League\Bundle\OAuth2ServerBundle\Model\AccessToken;
use League\Bundle\OAuth2ServerBundle\Model\AuthorizationCode;
use League\Bundle\OAuth2ServerBundle\Model\Client;
use League\Bundle\OAuth2ServerBundle\Model\RefreshToken;
use League\Bundle\OAuth2ServerBundle\OAuth2Events;
use League\Bundle\OAuth2ServerBundle\Service\CredentialsRevokerInterface;
use League\Bundle\OAuth2ServerBundle\Tests\Fixtures\FixtureFactory;
use League\Bundle\OAuth2ServerBundle\Tests\Fixtures\Manager\FakeAccessTokenManager;
use League\Bundle\OAuth2ServerBundle\Tests\Fixtures\Manager\FakeAuthorizationCodeManager;
use League\Bundle\OAuth2ServerBundle\Tests\Fixtures\Manager\FakeClientManager;
use League\Bundle\OAuth2ServerBundle\Tests\Fixtures\Manager\FakeDeviceCodeManager;
use League\Bundle\OAuth2ServerBundle\Tests\Fixtures\Manager\FakeRefreshTokenManager;
use League\Bundle\OAuth2ServerBundle\Tests\Fixtures\Service\FakeCredentialsRevoker;
use League\Bundle\OAuth2ServerBundle\Tests\TestHelper;
use League\Bundle\OAuth2ServerBundle\ValueObject\RedirectUri;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

class CustomPersistenceManagerTest extends AbstractAcceptanceTestCase
{
    use ClockSensitiveTrait;

    private ClockInterface $clock;

    protected function setUp(): void
    {
        $this->client = self::createClient(['environment' => 'custom_persistence']);
        $this->clock = static::mockTime(true);
        $this->application = new Application($this->client->getKernel());
    }

    public function testRegisteredServices(): void
    {
        static::assertInstanceOf(FakeAccessTokenManager::class, $this->client->getContainer()->get(AccessTokenManagerInterface::class));
        static::assertInstanceOf(FakeAuthorizationCodeManager::class, $this->client->getContainer()->get(AuthorizationCodeManagerInterface::class));
        static::assertInstanceOf(FakeClientManager::class, $this->client->getContainer()->get(ClientManagerInterface::class));
        static::assertInstanceOf(FakeRefreshTokenManager::class, $this->client->getContainer()->get(RefreshTokenManagerInterface::class));
        static::assertInstanceOf(FakeCredentialsRevoker::class, $this->client->getContainer()->get(CredentialsRevokerInterface::class));
        static::assertInstanceOf(FakeDeviceCodeManager::class, $this->client->getContainer()->get(DeviceCodeManagerInterface::class));
    }

    public function testSuccessfulClientCredentialsRequest(): void
    {
        $accessTokenManager = $this->createMock(AccessTokenManagerInterface::class);
        $accessTokenManager->expects(self::atLeastOnce())->method('find')->willReturn(null);
        $accessTokenManager->expects(self::atLeastOnce())->method('save');
        $this->client->getContainer()->set('test.access_token_manager', $accessTokenManager);

        $hashedSecret = $this->client->getContainer()->get('league.oauth2_server.password_hasher')->hash('secret');
        $clientManager = $this->createMock(ClientManagerInterface::class);
        $clientManager->expects(self::atLeastOnce())->method('find')->with('foo')->willReturn(new Client('name', 'foo', $hashedSecret));
        $this->client->getContainer()->set('test.client_manager', $clientManager);

        $this->client->request('POST', '/token', [
            'client_id' => 'foo',
            'client_secret' => 'secret',
            'grant_type' => 'client_credentials',
        ]);

        $this->client->getResponse();
        static::assertResponseIsSuccessful();
    }

    public function testSuccessfulPasswordRequest(): void
    {
        $accessTokenManager = $this->createMock(AccessTokenManagerInterface::class);
        $accessTokenManager->expects(self::atLeastOnce())->method('find')->willReturn(null);
        $accessTokenManager->expects(self::atLeastOnce())->method('save');
        $this->client->getContainer()->set('test.access_token_manager', $accessTokenManager);

        $hashedSecret = $this->client->getContainer()->get('league.oauth2_server.password_hasher')->hash('secret');
        $clientManager = $this->createMock(ClientManagerInterface::class);
        $clientManager->expects(self::atLeastOnce())->method('find')->with('foo')->willReturn(new Client('name', 'foo', $hashedSecret));
        $this->client->getContainer()->set('test.client_manager', $clientManager);

        $eventDispatcher = $this->client->getContainer()->get('event_dispatcher');
        $eventDispatcher->addListener(OAuth2Events::USER_RESOLVE, static function (UserResolveEvent $event): void {
            $event->setUser(FixtureFactory::createUser());
        });

        $this->client->request('POST', '/token', [
            'client_id' => 'foo',
            'client_secret' => 'secret',
            'grant_type' => 'password',
            'username' => 'user',
            'password' => 'pass',
        ]);

        $this->client->getResponse();
        static::assertResponseIsSuccessful();
    }

    public function testSuccessfulRefreshTokenRequest(): void
    {
        $hashedSecret = $this->client->getContainer()->get('league.oauth2_server.password_hasher')->hash('secret');
        $client = new Client('name', 'foo', $hashedSecret);
        $accessToken = new AccessToken('access_token', $this->clock->now()->modify('+1 hour'), $client, 'user', []);
        $refreshToken = new RefreshToken('refresh_token', $this->clock->now()->modify('+1 month'), $accessToken);

        $refreshTokenManager = $this->createMock(RefreshTokenManagerInterface::class);
        $refreshTokenManager->expects(self::atLeastOnce())->method('find')->willReturn($refreshToken, null, null);
        $this->client->getContainer()->set('test.refresh_token_manager', $refreshTokenManager);

        $accessTokenManager = $this->createMock(AccessTokenManagerInterface::class);
        $accessTokenManager->expects(self::atLeastOnce())->method('find')->willReturn($accessToken, null, null);
        $accessTokenManager->expects(self::atLeastOnce())->method('save');
        $this->client->getContainer()->set('test.access_token_manager', $accessTokenManager);

        $clientManager = $this->createMock(ClientManagerInterface::class);
        $clientManager->expects(self::atLeastOnce())->method('find')->with('foo')->willReturn($client);
        $this->client->getContainer()->set('test.client_manager', $clientManager);

        $this->client->request('POST', '/token', [
            'client_id' => 'foo',
            'client_secret' => 'secret',
            'grant_type' => 'refresh_token',
            'refresh_token' => TestHelper::generateEncryptedPayload($refreshToken),
        ]);

        $this->client->getResponse();
        static::assertResponseIsSuccessful();
    }

    public function testSuccessfulAuthorizationCodeRequest(): void
    {
        $hashedSecret = $this->client->getContainer()->get('league.oauth2_server.password_hasher')->hash('secret');
        $client = new Client('name', 'foo', $hashedSecret);
        $client->setRedirectUris(new RedirectUri('https://example.org/oauth2/redirect-uri'));
        $authCode = new AuthorizationCode('authorization_code', $this->clock->now()->modify('+2 minute'), $client, 'user', []);

        $authCodeManager = $this->createMock(AuthorizationCodeManagerInterface::class);
        $authCodeManager->expects(self::atLeastOnce())->method('find')->willReturn($authCode, null);
        $this->client->getContainer()->set('test.authorization_code_manager', $authCodeManager);

        $accessTokenManager = $this->createMock(AccessTokenManagerInterface::class);
        $accessTokenManager->expects(self::atLeastOnce())->method('find')->willReturn(null);
        $accessTokenManager->expects(self::atLeastOnce())->method('save');
        $this->client->getContainer()->set('test.access_token_manager', $accessTokenManager);

        $clientManager = $this->createMock(ClientManagerInterface::class);
        $clientManager->expects(self::atLeastOnce())->method('find')->with('foo')->willReturn($client);
        $this->client->getContainer()->set('test.client_manager', $clientManager);

        $this->client->request('POST', '/token', [
            'client_id' => 'foo',
            'client_secret' => 'secret',
            'grant_type' => 'authorization_code',
            'redirect_uri' => 'https://example.org/oauth2/redirect-uri',
            'code' => TestHelper::generateEncryptedAuthCodePayload($authCode),
        ]);

        $this->client->getResponse();
        static::assertResponseIsSuccessful();
    }

    public function testSuccessfullDeviceCodeRequest(): void
    {
        $client = new Client('name', 'foo', 'secret');

        $deviceCodeManager = $this->createMock(DeviceCodeManagerInterface::class);
        $deviceCodeManager->expects(self::atLeastOnce())->method('find')->willReturn(null);
        $deviceCodeManager->expects(self::atLeastOnce())->method('save');
        $this->client->getContainer()->set('test.device_code_manager', $deviceCodeManager);

        $clientManager = $this->createMock(ClientManagerInterface::class);
        $clientManager->expects(self::atLeastOnce())->method('find')->with('foo')->willReturn($client);
        $this->client->getContainer()->set('test.client_manager', $clientManager);

        $this->client->request('POST', '/device-code', [
            'client_id' => $client->getIdentifier(),
        ]);

        $this->client->getResponse();
        static::assertResponseIsSuccessful();
    }
}
