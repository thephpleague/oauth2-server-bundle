# Revoking credentials

Revoking credentials invalidates the tokens and codes that were issued to a user or to a client, before they expire.
A revoked access token is rejected when it's used to call your API, and a revoked refresh token can no longer be exchanged for a new access token.

Common use cases:
- signing a user out of every device, for example after they change their password or when their account is disabled
- cutting off a client whose secret has leaked

The bundle provides this through the `League\Bundle\OAuth2ServerBundle\Service\CredentialsRevokerInterface` service.

## Examples

### Revoking a user's credentials

Inject the service and call `revokeCredentialsForUser()` with the user:

```php
<?php

namespace App\Service;

use League\Bundle\OAuth2ServerBundle\Service\CredentialsRevokerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class UserSignOut
{
    public function __construct(
        private readonly CredentialsRevokerInterface $credentialsRevoker,
    ) {
    }

    public function signOutEverywhere(UserInterface $user): void
    {
        $this->credentialsRevoker->revokeCredentialsForUser($user);
    }
}
```

### Revoking a client's credentials

Call `revokeCredentialsForClient()` with the client, for example one loaded with `League\Bundle\OAuth2ServerBundle\Manager\ClientManagerInterface::find()`.
This revokes what was issued to the client for all of its users:

```php
<?php

namespace App\Service;

use League\Bundle\OAuth2ServerBundle\Model\AbstractClient;
use League\Bundle\OAuth2ServerBundle\Service\CredentialsRevokerInterface;

final class ClientSignOut
{
    public function __construct(
        private readonly CredentialsRevokerInterface $credentialsRevoker,
    ) {
    }

    public function signOutAllUsers(AbstractClient $client): void
    {
        $this->credentialsRevoker->revokeCredentialsForClient($client);
    }
}
```

Revoking doesn't disable the client: it can still request new tokens.
To stop that too, deactivate the client with `setActive(false)` and save it with `ClientManagerInterface::save()`.

## What is revoked

With the Doctrine persistence, the revoker marks the following as revoked:
- access tokens, and the refresh tokens issued together with them (only when `persist_access_token` is enabled; otherwise access tokens aren't stored, and neither of them is revoked)
- authorization codes
- device codes (only when the device code grant is enabled)

Tokens are matched to the user by the value of `UserInterface::getUserIdentifier()`, so it must return the same value as when the tokens were issued.

When using custom persistence managers, the revoker is your own implementation, see [Using custom persistence managers](using-custom-persistence-managers.md).

## Known issue: refresh tokens that can't be revoked

The revoker doesn't look up refresh tokens directly: it finds them through the access token each one was issued with.
This breaks when the access token no longer exists.

The `league:oauth2-server:clear-expired-tokens` command deletes expired access tokens from the database.
Access tokens usually expire within minutes or hours, while refresh tokens last much longer (one month by default).
Once an access token is deleted, its refresh token is no longer linked to it, so the revoker can't find it.
That refresh token still works until it expires, so the user stays signed in on that device even after their credentials were revoked.

To avoid this, keep expired access tokens in the database until their refresh tokens have expired too.
Run the command for access tokens with the `--expire-cleanup-delay` option (available since 2.1), set to at least your `refresh_token_ttl` (`P1M` by default), and clean up the other token types separately:

```sh
php bin/console league:oauth2-server:clear-expired-tokens --access-tokens --expire-cleanup-delay=P1M
php bin/console league:oauth2-server:clear-expired-tokens --refresh-tokens --auth-codes
```

Before 2.1, the command has no delay option, so run only the second command and don't clear expired access tokens.
