<?php

namespace App\Service;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client pour le moteur de routage OSRM (itinéraires GeoJSON et matrices de distances).
 * En cas d'indisponibilité d'OSRM (conteneur arrêté ou timeout), bascule automatiquement
 * sur une estimation locale par la formule de Haversine (× 1,25 à 45 km/h).
 */
class OsrmService
{
    private const DUREE_CACHE_SECONDES = 21600;
    private const COOLDOWN_INDISPO_SECONDES = 20;
    private const TIMEOUT_HTTP = 2.0;
    private const DUREE_MAX_HTTP = 3.0;
    private const RAYON_TERRE_KM = 6371.0;
    private const FACTEUR_ROUTIER = 1.25;
    private const VITESSE_MOYENNE_KMH = 45.0;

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
     * Retourne 'source' => 'osrm' (route réelle) ou 'estimation' (repli Haversine).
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
                'source' => 'osrm',
            ];
        }

        $url = sprintf(
            '%s/route/v1/driving/%s?overview=full&geometries=geojson&steps=false',
            rtrim($this->urlOsrm, '/'),
            $this->formaterCoordonnees($points)
        );

        try {
            $donnees = $this->chargerReponseCachee('osrm_route_', $url);

            if (($donnees['code'] ?? '') !== 'Ok' || empty($donnees['routes'][0])) {
                throw new \RuntimeException('Réponse OSRM invalide.');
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
                'source' => 'osrm',
            ];
        } catch (\Throwable) {
            // Repli automatique si OSRM est arrêté ou injoignable : aucune erreur 502 bloquante.
            return $this->calculerItineraireEstimation($points);
        }
    }

    /**
     * Récupère les matrices de distances (mètres) et de durées (secondes) entre tous les points
     * en un seul appel OSRM (/table/v1/driving), avec repli automatique en matrice Haversine.
     * Format attendu pour chaque point : ['lat' => float, 'lng' => float].
     */
    public function calculerMatrice(array $points): array
    {
        if (count($points) < 2) {
            return [
                'distances' => [],
                'durees' => [],
                'source' => 'osrm',
            ];
        }

        $url = sprintf(
            '%s/table/v1/driving/%s?annotations=distance,duration',
            rtrim($this->urlOsrm, '/'),
            $this->formaterCoordonnees($points)
        );

        try {
            $donnees = $this->chargerReponseCachee('osrm_table_', $url);

            if (($donnees['code'] ?? '') !== 'Ok' || empty($donnees['distances'])) {
                throw new \RuntimeException('Réponse matrice OSRM invalide.');
            }

            return [
                'distances' => $donnees['distances'] ?? [],
                'durees' => $donnees['durations'] ?? [],
                'source' => 'osrm',
            ];
        } catch (\Throwable) {
            return $this->calculerMatriceEstimation($points);
        }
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
     * Exécute une requête GET vers OSRM avec mise en cache Symfony (clé SHA-256 de l'URL)
     * et court-circuit temporaire (20 s) si OSRM vient d'échouer.
     */
    private function chargerReponseCachee(string $prefixe, string $url): array
    {
        if ($this->estEnCooldownIndispo()) {
            throw new \RuntimeException('OSRM temporairement indisponible.');
        }

        return $this->cache->get($prefixe . hash('sha256', $url), function ($item) use ($url): array {
            $item->expiresAfter(self::DUREE_CACHE_SECONDES);

            try {
                return $this->clientHttp
                    ->request('GET', $url, [
                        'timeout' => self::TIMEOUT_HTTP,
                        'max_duration' => self::DUREE_MAX_HTTP,
                    ])
                    ->toArray();
            } catch (\Throwable $erreur) {
                $this->marquerIndisponible();
                throw $erreur;
            }
        });
    }

    private function cleCooldown(): string
    {
        return 'osrm_indispo_' . hash('sha256', rtrim($this->urlOsrm, '/'));
    }

    private function estEnCooldownIndispo(): bool
    {
        if ($this->cache instanceof CacheItemPoolInterface) {
            return $this->cache->getItem($this->cleCooldown())->isHit();
        }

        return false;
    }

    private function marquerIndisponible(): void
    {
        if ($this->cache instanceof CacheItemPoolInterface) {
            $item = $this->cache->getItem($this->cleCooldown());
            $item->set(true);
            $item->expiresAfter(self::COOLDOWN_INDISPO_SECONDES);
            $this->cache->save($item);
        }
    }

    /**
     * Calcul local de repli : relie les points dans l'ordre (LineString GeoJSON)
     * et estime distance/durée par Haversine × 1,25 à 45 km/h.
     */
    private function calculerItineraireEstimation(array $points): array
    {
        $distanceTotaleKm = 0.0;
        $dureeTotaleSecondes = 0;
        $etapes = [];
        $coordonneesGeoJson = [];

        foreach ($points as $point) {
            $coordonneesGeoJson[] = [(float) $point['lng'], (float) $point['lat']];
        }

        $nbPoints = count($points);
        for ($i = 0; $i < $nbPoints - 1; $i++) {
            $distKm = $this->distanceRoutiereEstimeeKm($points[$i], $points[$i + 1]);
            $dureeSec = $this->dureeEstimeeSecondes($distKm);

            $distanceTotaleKm += $distKm;
            $dureeTotaleSecondes += $dureeSec;
            $etapes[] = [
                'distance_km' => round($distKm, 2),
                'duree_minutes' => (int) round($dureeSec / 60),
            ];
        }

        return [
            'distance_km' => round($distanceTotaleKm, 2),
            'duree_minutes' => (int) round($dureeTotaleSecondes / 60),
            'duree_secondes' => $dureeTotaleSecondes,
            'geojson' => [
                'type' => 'LineString',
                'coordinates' => $coordonneesGeoJson,
            ],
            'etapes' => $etapes,
            'source' => 'estimation',
        ];
    }

    /**
     * Génère la matrice carrée des distances (mètres) et durées (secondes) estimées par Haversine.
     */
    private function calculerMatriceEstimation(array $points): array
    {
        $nbPoints = count($points);
        $distances = [];
        $durees = [];

        for ($i = 0; $i < $nbPoints; $i++) {
            $distances[$i] = [];
            $durees[$i] = [];

            for ($j = 0; $j < $nbPoints; $j++) {
                if ($i === $j) {
                    $distances[$i][$j] = 0.0;
                    $durees[$i][$j] = 0.0;
                    continue;
                }

                $distKm = $this->distanceRoutiereEstimeeKm($points[$i], $points[$j]);
                $distances[$i][$j] = round($distKm * 1000, 1);
                $durees[$i][$j] = (float) $this->dureeEstimeeSecondes($distKm);
            }
        }

        return [
            'distances' => $distances,
            'durees' => $durees,
            'source' => 'estimation',
        ];
    }

    /**
     * Calcule la distance entre deux points GPS via la formule de Haversine,
     * multipliée par un facteur routier de 1,25 pour approcher la distance par la route.
     */
    private function distanceRoutiereEstimeeKm(array $a, array $b): float
    {
        $lat1 = deg2rad((float) $a['lat']);
        $lon1 = deg2rad((float) $a['lng']);
        $lat2 = deg2rad((float) $b['lat']);
        $lon2 = deg2rad((float) $b['lng']);

        $dLat = $lat2 - $lat1;
        $dLon = $lon2 - $lon1;

        $h = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLon / 2) ** 2;
        $distanceVolOiseauKm = 2 * self::RAYON_TERRE_KM * asin(min(1.0, sqrt($h)));

        return $distanceVolOiseauKm * self::FACTEUR_ROUTIER;
    }

    private function dureeEstimeeSecondes(float $distanceKm): int
    {
        return (int) round(($distanceKm / self::VITESSE_MOYENNE_KMH) * 3600);
    }
}
