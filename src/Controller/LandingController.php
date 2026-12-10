<?php

namespace App\Controller;

use App\Security\KeycloakUser;
use App\Service\LinkResolverService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;

class LandingController extends AbstractController
{
    public function __construct(
        private readonly LinkResolverService $linkResolver,
        #[Autowire('%app.landing_header%')]
        private readonly array $landingHeader,
    ) {
    }

    #[Route('/', name: 'app_landing', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->getUser();

        return $this->render('landing/index.html.twig', [
            'header' => $this->landingHeader,
            // Client-IP der aktuellen Anfrage; hinter Reverse-Proxy nur korrekt mit TRUSTED_PROXIES.
            'links' => $this->linkResolver->resolveForUser($user, $request->getClientIp()),
            'user' => $user,
            'personalGreeting' => $this->buildPersonalGreeting($user),
        ]);
    }

    private function buildPersonalGreeting(?UserInterface $user): string
    {
        $hour = (int) (new \DateTimeImmutable())->format('G');
        $salutation = match (true) {
            $hour >= 5 && $hour < 12 => 'Guten Morgen',
            $hour >= 12 && $hour < 18 => 'Guten Tag',
            $hour >= 18 && $hour < 22 => 'Guten Abend',
            default => 'Hallo',
        };

        $name = match (true) {
            $user instanceof KeycloakUser && '' !== trim($user->getDisplayName()) => $user->getDisplayName(),
            $user instanceof UserInterface => $user->getUserIdentifier(),
            default => 'schön, dass du da bist',
        };

        return sprintf('%s, %s!', $salutation, $name);
    }
}