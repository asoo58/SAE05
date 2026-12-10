<?php

namespace App\Command;

use App\Repository\RecetteRepository;
use App\Service\VecteurRecetteService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:recettes:indexer',
    description: 'Calcule et met à jour tsv_recherche et embedding (pgvector 768) pour toutes les recettes.',
)]
final class IndexerRecettesCommand extends Command
{
    public function __construct(
        private readonly RecetteRepository $recetteRepository,
        private readonly VecteurRecetteService $vecteurService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $recettes = $this->recetteRepository->findAll();
        foreach ($recettes as $recette) {
            $this->vecteurService->indexerRecette($recette);
        }

        $output->writeln(sprintf('%d recette(s) indexée(s) (TSVECTOR + VECTOR(768)).', count($recettes)));

        return Command::SUCCESS;
    }
}