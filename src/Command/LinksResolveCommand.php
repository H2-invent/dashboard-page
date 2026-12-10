<?php

namespace App\Command;

use App\Service\LinkResolverService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Prüft app.landing_links und zeigt, welche Links eine E-Mail/IP-Kombination erhält.
 *
 *   php bin/console app:links:resolve                       # nur Konfiguration prüfen
 *   php bin/console app:links:resolve max@company-a.com 10.1.2.3
 */
#[AsCommand(name: 'app:links:resolve', description: 'Prüft die Link-Konfiguration und zeigt die Links für E-Mail und IP.')]
final class LinksResolveCommand extends Command
{
    /**
     * @param list<array<string, mixed>> $linkGroups
     */
    public function __construct(
        #[Autowire('%app.landing_links%')]
        private readonly array $linkGroups,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::OPTIONAL, 'E-Mail-Adresse des Benutzers')
            ->addArgument('ip', InputArgument::OPTIONAL, 'Client-IP (IPv4 oder IPv6)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $errors = LinkResolverService::validate($this->linkGroups);
        if ([] !== $errors) {
            $io->error($errors);

            return Command::FAILURE;
        }
        $io->success('Konfiguration app.landing_links ist gültig.');

        $email = $input->getArgument('email');
        if (!\is_string($email) || '' === $email) {
            return Command::SUCCESS;
        }

        $ip = $input->getArgument('ip');
        $result = (new LinkResolverService($this->linkGroups))->resolve($email, \is_string($ip) ? $ip : null);

        $io->definitionList(
            ['E-Mail-Gruppe' => null === $result['group'] ? 'keine' : (string) $result['group']],
            ['Netzregel' => $result['network'] ?? 'keine (Default der Gruppe)'],
        );
        $io->table(['Text', 'URL'], array_map(
            static fn (array $link): array => [$link['text'] ?? '', $link['url'] ?? ''],
            $result['links'],
        ));

        return Command::SUCCESS;
    }
}
