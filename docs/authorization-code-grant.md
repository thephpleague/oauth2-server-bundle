# Authorization code grant handling

With the authorization code grant, the `/authorize` endpoint (route `oauth2_authorize`) asks the **logged-in user** to approve or deny the access requested by a client.

The bundle does not ship a consent screen. Right before it completes the request, it dispatches the `OAuth2Events::AUTHORIZATION_REQUEST_RESOLVE` event, and your application has to answer it in one of two ways:

* call `resolveAuthorization()` on the event with `true` (approve) or `false` (deny), or
* call `setResponse()` on the event with a response (typically a redirect to your own consent page). The bundle returns that response as is and does not complete the request.

If no listener does either, the request is **denied** (the default resolution is `AuthorizationRequestResolveEvent::AUTHORIZATION_DENIED`). So you must register a listener, as shown below, for any request to be approved.

> [!IMPORTANT]
> Make sure `/authorize` is only reachable by logged-in users, see [the security configuration](index.md#post-installation).

## Example

The flow below stores the user's decision in the session:

1. The client sends the user to `/authorize?...`.
2. The listener finds no decision in the session, so it redirects the user to `/consent`, keeping the original query string.
3. The user clicks "Allow" or "Deny". The `/consent` controller stores the decision in the session and redirects back to `/authorize` with the same query string.
4. The listener now finds the decision, removes it from the session and resolves the request.

### Event subscriber

```php
<?php

namespace App\EventSubscriber;

use League\Bundle\OAuth2ServerBundle\Event\AuthorizationRequestResolveEvent;
use League\Bundle\OAuth2ServerBundle\OAuth2Events;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class AuthorizationRequestResolverSubscriber implements EventSubscriberInterface
{
    public const SESSION_AUTHORIZATION_RESULT = '_app.oauth2.authorization_result';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            OAuth2Events::AUTHORIZATION_REQUEST_RESOLVE => 'onAuthorizationRequestResolve',
        ];
    }

    public function onAuthorizationRequestResolve(AuthorizationRequestResolveEvent $event): void
    {
        $request = $this->requestStack->getCurrentRequest();
        $session = $request->getSession();

        if ($session->has(self::SESSION_AUTHORIZATION_RESULT)) {
            $event->resolveAuthorization($session->get(self::SESSION_AUTHORIZATION_RESULT));
            $session->remove(self::SESSION_AUTHORIZATION_RESULT);

            return;
        }

        $event->setResponse(new RedirectResponse(
            $this->urlGenerator->generate('app_consent', $request->query->all())
        ));
    }
}
```

### Controller

```php
<?php

namespace App\Controller;

use App\EventSubscriber\AuthorizationRequestResolverSubscriber;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ConsentController extends AbstractController
{
    #[Route('/consent', name: 'app_consent')]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function consent(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('oauth2_consent', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $request->getSession()->set(
                AuthorizationRequestResolverSubscriber::SESSION_AUTHORIZATION_RESULT,
                $request->request->has('accept')
            );

            return $this->redirectToRoute('oauth2_authorize', $request->query->all());
        }

        return $this->render('oauth2/consent.html.twig');
    }
}
```

### Template

```twig
{# templates/oauth2/consent.html.twig #}
<form method="post">
    <input type="hidden" name="_token" value="{{ csrf_token('oauth2_consent') }}">
    <button type="submit" name="accept">Allow</button>
    <button type="submit" name="deny">Deny</button>
</form>
```

The form posts to the current URL, so the original `/authorize` query string (`client_id`, `redirect_uri`, `scope`, `state`, `code_challenge`, ...) is kept and passed back to `oauth2_authorize`.

You can show the client and the requested scopes on the consent page by reading them from the event in the subscriber (`getClient()`, `getScopes()`) and storing what you need in the session before redirecting.
