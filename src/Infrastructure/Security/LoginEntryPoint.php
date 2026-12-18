<?php
declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Sends a visitor of a protected page to /login, which starts the login with Coupée. The firewall keeps the page as the
 * target, and opens it after the login. The chat asks with fetch(), which must not follow a redirect to Coupée: a
 * request that expects JSON gets a 401, and the page sends the browser to the login itself. So does the list of
 * « Mes feuilles », fetched by the drawer (X-Requested-With).
 */
final readonly class LoginEntryPoint implements AuthenticationEntryPointInterface
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        $login = $this->urls->generate('login');
        if ('json' === $request->getPreferredFormat() || $request->isXmlHttpRequest()) {
            return new JsonResponse(['login' => $login], Response::HTTP_UNAUTHORIZED);
        }

        return new RedirectResponse($login);
    }
}
