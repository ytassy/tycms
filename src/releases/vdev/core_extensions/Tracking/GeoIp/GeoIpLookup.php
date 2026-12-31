<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\GeoIp;

use GeoIp2\Database\Reader;
use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Tracking\MaxMind\MaxMindUpdater;

/**
 * Lecture locale du fichier GeoLite2-City.mmdb.
 *
 * Le lecteur est ouvert une seule fois par requête. Une IP absente, un fichier
 * manquant ou une base corrompue ne produisent aucune erreur visible pour le
 * visiteur : la session est simplement enregistrée sans pays. Le statut
 * MaxMind de l'administration indique l'état réel du fichier.
 */
final class GeoIpLookup extends BaseHelper
{
    private ?Reader $reader = null;

    private bool $readerTried = false;

    /**
     * @return array<string, mixed> Champs disponibles selon le niveau demandé.
     */
    public function lookup(string $ip, string $detail = 'country'): array
    {
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return [];
        }

        $reader = $this->reader();
        if ($reader === null) {
            return [];
        }

        try {
            $record = $reader->city($ip);
        } catch (Throwable) {
            return [];
        }

        return self::mapRecord($record, $detail);
    }

    /**
     * Projection d'un enregistrement City selon le niveau configuré.
     *
     * Séparée du lecteur pour être vérifiable sans fichier `.mmdb`.
     *
     * @return array<string, mixed>
     */
    public static function mapRecord(object $record, string $detail = 'country'): array
    {
        $country = $record->country ?? null;
        $code = is_object($country) && is_string($country->isoCode ?? null)
            ? strtoupper(trim($country->isoCode))
            : '';
        $countryName = is_object($country) && is_string($country->name ?? null)
            ? trim($country->name)
            : '';

        $result = [
            'country_code' => $code !== '' ? mb_substr($code, 0, 2) : null,
            'country_name' => $countryName !== '' ? mb_substr($countryName, 0, 100) : null,
        ];

        if (!in_array($detail, ['region', 'city'], true)) {
            return $result;
        }

        $subdivision = $record->mostSpecificSubdivision ?? null;
        $region = is_object($subdivision) && is_string($subdivision->name ?? null)
            ? trim($subdivision->name)
            : '';
        $result['region'] = $region !== '' ? mb_substr($region, 0, 100) : null;

        if ($detail !== 'city') {
            return $result;
        }

        $city = $record->city ?? null;
        $cityName = is_object($city) && is_string($city->name ?? null) ? trim($city->name) : '';
        $result['city'] = $cityName !== '' ? mb_substr($cityName, 0, 100) : null;

        $location = $record->location ?? null;
        $result['latitude'] = is_object($location) && is_float($location->latitude ?? null)
            ? $location->latitude
            : null;
        $result['longitude'] = is_object($location) && is_float($location->longitude ?? null)
            ? $location->longitude
            : null;

        return $result;
    }

    private function reader(): ?Reader
    {
        if ($this->readerTried) {
            return $this->reader;
        }

        $this->readerTried = true;

        if (!class_exists(Reader::class)) {
            return null;
        }

        $path = MaxMindUpdater::storedFilePath();
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        try {
            $this->reader = new Reader($path);
        } catch (Throwable) {
            $this->reader = null;
        }

        return $this->reader;
    }
}
