<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * Après connexion : la page demandée avant la connexion si elle existe,
 * sinon l'espace correspondant au rôle (administrateur vers /admin, voyageur vers /voyageur).
 */
final class RedirectionApresConnexion implements AuthenticationSuccessHandlerInterface
{
    use TargetPathTrait;

    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): RedirectResponse
    {
        $firewall = $token instanceof PostAuthenticationToken
            ? $token->getFirewallName()
            : 'main';

        if ($request->hasSession()) {
            $cible = $this->getTargetPath($request->getSession(), $firewall);
            if ($cible !== null) {
                $this->removeTargetPath($request->getSession(), $firewall);

                return new RedirectResponse($cible);
            }
        }

        return new RedirectResponse($this->urlGenerator->generate(self::routeEspace($token->getRoleNames())));
    }

    /**
     * Route de l'espace personnel selon les rôles.
     *
     * @param list<string> $roles
     */
    public static function routeEspace(array $roles): string
    {
        return \in_array('ROLE_ADMIN', $roles, true) ? 'app_admin_dashboard' : 'app_voyageur_espace';
    }
}
