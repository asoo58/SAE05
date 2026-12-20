<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client léger pour le moteur de routage OSRM (itinéraires GeoJSON et matrices de distances).
 * Les réponses sont mises en cache pendant 6 heures pour limiter les appels réseau répétés.
 */
class OsrmService
{
    private const DUREE_CACHE_SECONDES = 21600;
    private const TIMEOUT_HTTP = 5.0;
    private const DUREE_MAX_HTTP = 8.0;

    public function __construct(
        private HttpClientInterface $clientHttp,
        private CacheInterface $cache,
        #[Autowire(env: 'OSRM_URL')]
        private string $urlOsrm = 'http://osrm:5000',
    ) {
    }

    /**
     * Calcule l'itinéraire routier complet entre une liste ordonnée de points.
     * Format attendu pour chaque point : ['lat' => float, 'lng' => float].
     */
    public function calculerItineraire(array $points): array
    {
        if (count($points) < 2) {
            return [
                'distance_km' => 0.0,
                'duree_minutes' => 0,
                'duree_secondes' => 0,
                'geojson' => null,
                'etapes' => [],
            ];
        }

        $url = sprintf(
            '%s/route/v1/driving/%s?overview=full&geometries=geojson&steps=false',
            rtrim($this->urlOsrm, '/'),
            $this->formaterCoordonnees($points)
        );

        $donnees = $this->chargerReponseCachee('osrm_route_', $url);

        if (($donnees['code'] ?? '') !== 'Ok' || empty($donnees['routes'][0])) {
            throw new \RuntimeException('Impossible de calculer l\'itinéraire avec OSRM.');
        }

        $trajet = $donnees['routes'][0];
        $etapes = [];

        foreach ($trajet['legs'] ?? [] as $troncon) {
            $etapes[] = [
                'distance_km' => round(($troncon['distance'] ?? 0) / 1000, 2),
                'duree_minutes' => (int) round(($troncon['duration'] ?? 0) / 60),
            ];
        }

        return [
            'distance_km' => round(($trajet['distance'] ?? 0) / 1000, 2),
            'duree_minutes' => (int) round(($trajet['duration'] ?? 0) / 60),
            'duree_secondes' => (int) round($trajet['duration'] ?? 0),
            'geojson' => $trajet['geometry'] ?? null,
            'etapes' => $etapes,
        ];
    }

    /**
     * Récupère les matrices de distances (mètres) et de durées (secondes) entre tous les points
     * en un seul appel OSRM (/table/v1/driving), évitant N×N requêtes individuelles.
     * Format attendu pour chaque point : ['lat' => float, 'lng' => float].
     */
    public function calculerMatrice(array $points): array
    {
        if (count($points) < 2) {
            return [
                'distances' => [],
                'durees' => [],
            ];
        }

        $url = sprintf(
            '%s/table/v1/driving/%s?annotations=distance,duration',
            rtrim($this->urlOsrm, '/'),
            $this->formaterCoordonnees($points)
        );

        $donnees = $this->chargerReponseCachee('osrm_table_', $url);

        if (($donnees['code'] ?? '') !== 'Ok') {
            throw new \RuntimeException('Impossible de calculer la matrice de distances avec OSRM.');
        }

        return [
            'distances' => $donnees['distances'] ?? [],
            'durees' => $donnees['durations'] ?? [],
        ];
    }

    /**
     * OSRM attend l'ordre "longitude,latitude" (à l'inverse de Leaflet qui utilise [lat, lng]).
     */
    private function formaterCoordonnees(array $points): string
    {
        $chainePoints = array_map(
            static fn (array $point): string => sprintf('%s,%s', $point['lng'], $point['lat']),
            $points
        );

        return implode(';', $chainePoints);
    }

    /**
     * Exécute une requête GET vers OSRM avec mise en cache Symfony (clé SHA-256 de l'URL).
     */
    private function chargerReponseCachee(string $prefixe, string $url): array
    {
        return $this->cache->get($prefixe . hash('sha256', $url), function ($item) use ($url): array {
            $item->expiresAfter(self::DUREE_CACHE_SECONDES);

            return $this->clientHttp
                ->request('GET', $url, [
                    'timeout' => self::TIMEOUT_HTTP,
                    'max_duration' => self::DUREE_MAX_HTTP,
                ])
                ->toArray();
        });
    }
}
