<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Domain\Model\User;
use App\Infrastructure\Security\CoupeePassportListener;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * The login with Coupée, the SSO of the CDV Ardennes. The OIDC authenticator of the firewall handles /oidc/start and
 * /oidc/check (config/packages/security.yaml).
 */
final class LoginController extends AbstractController
{
    use TargetPathTrait;

    /**
     * "_target_path" is the page to come back to after the login: the chat sends the visitor here with the page of
     * the question they asked. Only a path of Layline is kept, never another site.
     */
    #[Route('/login', name: 'login', methods: ['GET'])]
    public function login(Request $request, #[CurrentUser] ?User $user): RedirectResponse
    {
        $target = $request->query->getString('_target_path');
        $local = str_starts_with($target, '/') && !str_starts_with($target, '//') && !str_contains($target, '\\');
        if (null !== $user) {
            return $this->redirect($local ? $target : $this->generateUrl('chat_new'));
        }
        if ($local) {
            $this->saveTargetPath($request->getSession(), 'main', $target);
        }

        return $this->redirectToRoute('_oidc_login_start_main');
    }

    /**
     * Layline's own reason gets its message. Any other error of the flow (an expired state, a refusal of Coupée...)
     * gets a generic one, because its text is meant for developers.
     */
    #[Route('/connexion/echec', name: 'login_failed', methods: ['GET'])]
    public function failed(AuthenticationUtils $authenticationUtils): Response
    {
        $error = $authenticationUtils->getLastAuthenticationError();

        return $this->render('security/login_failed.html.twig', [
            'email_not_verified' => $error instanceof CustomUserMessageAuthenticationException
                && CoupeePassportListener::EMAIL_NOT_VERIFIED === $error->getMessageKey(),
        ]);
    }
}
