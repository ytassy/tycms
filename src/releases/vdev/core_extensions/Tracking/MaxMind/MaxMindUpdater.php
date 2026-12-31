<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\MaxMind;

use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Tracking\Traits\TraitTrackingHelpers;
use YTassy\Tycms\Tools\CriticalSection;

/**
 * Téléchargement et remplacement atomique de GeoLite2-City.mmdb.
 *
 * Le fichier reste dans var/geoip, hors racine HTTP. Le téléchargement suit
 * uniquement des redirections HTTPS, vérifie que la connexion finale est
 * publique et borne les octets écrits. L'archive est contrôlée avant
 * extraction : chemins relatifs, liens, taille décompressée et présence d'un
 * unique fichier .mmdb. Le fichier final est vérifié par son marqueur MaxMind
 * avant de remplacer l'ancien.
 */
final class MaxMindUpdater extends BaseHelper
{
    use TraitTrackingHelpers;

    public const FILE_NAME = 'GeoLite2-City.mmdb';

    private const DOWNLOAD_URL = 'https://download.maxmind.com/geoip/databases/GeoLite2-City/download?suffix=tar.gz';

    private const MAX_ARCHIVE_BYTES = 262144000; // 250 Mio

    private const MAX_EXTRACTED_BYTES = 367001600; // 350 Mio

    private const RETRY_AFTER_SECONDS = 86400;

    /** Dossier privé, commun aux releases et jamais servi par le serveur web. */
    public static function storageDirectory(): string
    {
        $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 5);

        return $root . '/var/geoip';
    }

    public static function storedFilePath(): string
    {
        return self::storageDirectory() . '/' . self::FILE_NAME;
    }

    public function directory(): string
    {
        return self::storageDirectory();
    }

    public function filePath(): string
    {
        return self::storedFilePath();
    }

    public function statePath(): string
    {
        return $this->directory() . '/state.json';
    }

    /**
     * État lisible par l'administration et par le CRON.
     *
     * Aucun secret n'est renvoyé : la clé est seulement signalée comme
     * enregistrée et lisible, ou non.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $account = '';
        $keyStored = false;
        $autoUpdate = false;
        $interval = 7;
        $licenseReadable = false;
        $licenseError = '';

        try {
            $settings = $this->trackingMaxMindSettings;
            $account = $settings->accountId();
            $keyStored = $settings->hasStoredLicenseKey();
            $autoUpdate = $settings->autoUpdate();
            $interval = $settings->intervalDays();

            if ($keyStored) {
                try {
                    $settings->licenseKey();
                    $licenseReadable = true;
                } catch (Throwable $exception) {
                    $licenseError = $this->safeError($exception);
                }
            }
        } catch (Throwable $exception) {
            $licenseError = $this->safeError($exception);
        }

        $file = $this->filePath();
        $exists = is_file($file);
        $size = $exists ? (filesize($file) ?: 0) : 0;
        $modified = $exists ? (filemtime($file) ?: null) : null;
        $ageDays = $modified !== null ? (int) floor((time() - $modified) / 86400) : null;
        $state = $this->readState();

        return [
            'configured' => $account !== '' && $keyStored && $licenseReadable,
            'account_id_set' => $account !== '',
            'license_key_set' => $keyStored,
            'license_readable' => $licenseReadable,
            'license_error' => $licenseError,
            'file_exists' => $exists,
            'file_size' => $size,
            'modified_at' => $modified !== null ? gmdate('c', $modified) : null,
            'age_days' => $ageDays,
            'stale' => !$exists || ($ageDays !== null && $ageDays >= $interval),
            'auto_update' => $autoUpdate,
            'interval_days' => $interval,
            'last_attempt_at' => $state['last_attempt_at'] ?? null,
            'last_success_at' => $state['last_success_at'] ?? null,
            'last_error' => (string) ($state['last_error'] ?? ''),
        ];
    }

    /**
     * Mise à jour demandée par ROOT.
     *
     * @return array<string, mixed>
     */
    public function update(bool $manual): array
    {
        $started = false;
        $lock = new CriticalSection('tracking_maxmind_update');

        try {
            return $lock->execute(function () use (&$started, $manual): array {
                $started = true;

                return $this->runUpdate($manual);
            }, false);
        } catch (Throwable $exception) {
            if (!$started) {
                $this->logWarning(
                    'Une mise à jour GeoLite2 est déjà en cours.',
                    [],
                    'TRACKING_MAXMIND_UPDATE_BUSY',
                    'tracking',
                );

                return [
                    'ok' => false,
                    'message' => 'Une mise à jour GeoLite2 est déjà en cours. Réessayez dans quelques minutes.',
                    'status' => $this->status(),
                ];
            }

            throw $exception;
        }
    }

    /**
     * Mise à jour automatique appelée par le CRON horaire.
     *
     * @return array<string, mixed>
     */
    public function updateIfDue(): array
    {
        try {
            $settings = $this->trackingMaxMindSettings;

            if (!$settings->autoUpdate()) {
                return ['ok' => false, 'skipped' => 'auto_disabled'];
            }

            if (!$settings->isConfigured()) {
                return ['ok' => false, 'skipped' => 'not_configured'];
            }

            // Une clé enregistrée mais illisible (secret changé) ne doit pas
            // provoquer un nouvel essai réseau à chaque heure.
            try {
                $settings->licenseKey();
            } catch (Throwable $exception) {
                return [
                    'ok' => false,
                    'skipped' => 'license_unreadable',
                    'message' => $this->safeError($exception),
                    'status' => $this->status(),
                ];
            }

            $status = $this->status();
            if (!$status['stale']) {
                return ['ok' => true, 'skipped' => 'fresh', 'status' => $status];
            }

            // Un échec récent ne doit pas marteler MaxMind à chaque heure.
            $state = $this->readState();
            if ((string) ($state['last_error'] ?? '') !== '' && isset($state['last_attempt_at'])) {
                $lastAttempt = strtotime((string) $state['last_attempt_at']);
                if ($lastAttempt !== false && time() - $lastAttempt < self::RETRY_AFTER_SECONDS) {
                    return ['ok' => false, 'skipped' => 'retry_later', 'status' => $status];
                }
            }

            return $this->update(false);
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'message' => $this->safeError($exception),
                'status' => $this->status(),
            ];
        }
    }

    /** @return array<string, mixed> */
    private function runUpdate(bool $manual): array
    {
        $settings = $this->trackingMaxMindSettings;
        if (!$settings->isConfigured()) {
            throw new RuntimeException('Renseignez l’identifiant de compte et la clé MaxMind avant de lancer la mise à jour.');
        }

        $accountId = $settings->accountId();
        $licenseKey = $settings->licenseKey();
        $source = $manual ? 'manual' : 'cron';

        $this->ensureDirectory();

        $token = bin2hex(random_bytes(8));
        $archive = $this->directory() . '/.download-' . $token . '.tar.gz';
        $extractDirectory = $this->directory() . '/.extract-' . $token;
        $startedAt = microtime(true);

        $this->writeState(['last_attempt_at' => gmdate('c'), 'source' => $source]);

        try {
            $this->download($accountId, $licenseKey, $archive);
            $mmdb = $this->extractAndValidate($archive, $extractDirectory);
            $this->replaceFile($mmdb);

            $bytes = filesize($this->filePath()) ?: 0;
            $duration = (int) round(microtime(true) - $startedAt);

            $this->writeState([
                'last_attempt_at' => gmdate('c'),
                'last_success_at' => gmdate('c'),
                'last_error' => '',
                'bytes' => $bytes,
                'source' => $source,
                'duration_sec' => $duration,
            ]);

            $this->logInfo(
                'Le fichier GeoLite2-City a été mis à jour.',
                ['bytes' => $bytes, 'source' => $source, 'duration_sec' => $duration],
                'TRACKING_MAXMIND_UPDATE_OK',
                'tracking',
            );

            return [
                'ok' => true,
                'message' => 'Le fichier GeoLite2-City a été mis à jour.',
                'status' => $this->status(),
            ];
        } catch (Throwable $exception) {
            $this->writeState([
                'last_attempt_at' => gmdate('c'),
                'last_error' => $this->safeError($exception),
                'source' => $source,
            ]);

            $this->logWarning(
                'La mise à jour GeoLite2 a échoué.',
                ['reason' => $this->safeError($exception), 'source' => $source],
                'TRACKING_MAXMIND_UPDATE_FAILED',
                'tracking',
            );

            throw $exception;
        } finally {
            @unlink($archive);
            $this->removeDirectory($extractDirectory);
        }
    }

    private function download(string $accountId, string $licenseKey, string $target): void
    {
        $handle = fopen($target, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Impossible de préparer le fichier temporaire de GeoLite2.');
        }

        $written = 0;

        $curl = curl_init(self::DOWNLOAD_URL);
        if ($curl === false) {
            fclose($handle);
            throw new RuntimeException('Impossible d’initialiser le téléchargement GeoLite2.');
        }

        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'TyCMS GeoLite2 updater',
            // Les identifiants ne sont envoyés qu'à l'hôte d'origine ; une
            // redirection vers un CDN pré-signé ne les reçoit pas.
            CURLOPT_USERPWD => $accountId . ':' . $licenseKey,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use ($handle, &$written): int {
                $length = strlen($chunk);
                $written += $length;

                if ($written > self::MAX_ARCHIVE_BYTES) {
                    return 0;
                }

                return fwrite($handle, $chunk) === $length ? $length : 0;
            },
        ]);

        try {
            $result = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $primaryIp = (string) curl_getinfo($curl, CURLINFO_PRIMARY_IP);
            $error = curl_error($curl);
        } finally {
            fclose($handle);
            unset($curl);
        }

        if ($result === false || $error !== '') {
            @unlink($target);
            throw new RuntimeException('Le téléchargement GeoLite2 a échoué' . ($status > 0 ? ' (HTTP ' . $status . ').' : '.'));
        }

        if ($status !== 200) {
            @unlink($target);
            throw new RuntimeException('Le téléchargement GeoLite2 a été refusé (HTTP ' . $status . '). Vérifiez le compte et la clé MaxMind.');
        }

        if ($written < 1024 || $written > self::MAX_ARCHIVE_BYTES) {
            @unlink($target);
            throw new RuntimeException('Le fichier GeoLite2 téléchargé est vide ou trop volumineux.');
        }

        if ($primaryIp !== ''
            && filter_var($primaryIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            @unlink($target);
            throw new RuntimeException('La connexion GeoLite2 a abouti à une adresse réseau interne.');
        }

        $prefix = file_get_contents($target, false, null, 0, 2);
        if ($prefix !== "\x1f\x8b") {
            @unlink($target);
            throw new RuntimeException('Le fichier GeoLite2 téléchargé n’est pas une archive gzip.');
        }
    }

    private function extractAndValidate(string $archive, string $extractDirectory): string
    {
        if (!extension_loaded('phar')) {
            throw new RuntimeException('L’extension PHP phar est nécessaire pour extraire GeoLite2.');
        }

        try {
            $phar = new PharData($archive);
        } catch (Throwable $exception) {
            throw new RuntimeException('L’archive GeoLite2 est illisible.', 0, $exception);
        }

        $total = 0;
        $mmdbCount = 0;

        foreach (new RecursiveIteratorIterator($phar, RecursiveIteratorIterator::SELF_FIRST) as $file) {
            if ($file->isLink()) {
                throw new RuntimeException('L’archive GeoLite2 contient un lien symbolique refusé.');
            }

            if ($file->isDir()) {
                continue;
            }

            $relative = $this->archiveRelativePath($file->getPathname(), $archive);
            $this->assertSafeRelativePath($relative);

            $total += (int) $file->getSize();
            if ($total > self::MAX_EXTRACTED_BYTES) {
                throw new RuntimeException('L’archive GeoLite2 dépasse la taille décompressée autorisée.');
            }

            if (str_ends_with(strtolower($relative), '.mmdb')) {
                $mmdbCount++;
            }
        }

        if ($mmdbCount !== 1) {
            throw new RuntimeException('L’archive GeoLite2 doit contenir exactement un fichier .mmdb.');
        }

        if (!mkdir($extractDirectory, 0750, true) && !is_dir($extractDirectory)) {
            throw new RuntimeException('Impossible de créer le dossier temporaire de GeoLite2.');
        }

        try {
            $phar->extractTo($extractDirectory, null, true);
        } catch (Throwable $exception) {
            throw new RuntimeException('L’extraction de GeoLite2 a échoué.', 0, $exception);
        } finally {
            unset($phar);
        }

        $found = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($extractDirectory, RecursiveDirectoryIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->isLink()) {
                throw new RuntimeException('Le fichier GeoLite2 extrait contient un lien refusé.');
            }

            if ($file->isFile() && $file->getFilename() === self::FILE_NAME) {
                $found[] = $file->getPathname();
            }
        }

        if (count($found) !== 1) {
            throw new RuntimeException('Le fichier GeoLite2-City.mmdb attendu est absent ou ambigu.');
        }

        $this->assertMmdb($found[0]);

        return $found[0];
    }

    private function assertMmdb(string $path): void
    {
        $size = filesize($path);
        if ($size === false || $size < 1048576) {
            throw new RuntimeException('Le fichier GeoLite2-City.mmdb est absent ou trop petit.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Le fichier GeoLite2-City.mmdb ne peut pas être lu.');
        }

        try {
            fseek($handle, max(0, $size - 131072));
            $tail = stream_get_contents($handle);
        } finally {
            fclose($handle);
        }

        if (!is_string($tail) || !str_contains($tail, "\xab\xcd\xefMaxMind.com")) {
            throw new RuntimeException('Le fichier GeoLite2-City.mmdb ne porte pas la signature MaxMind attendue.');
        }
    }

    private function replaceFile(string $source): void
    {
        $target = $this->filePath();
        $backup = $target . '.bak';

        if (is_file($backup)) {
            @unlink($backup);
        }

        if (is_file($target) && !@rename($target, $backup)) {
            throw new RuntimeException('Impossible de sauvegarder l’ancien fichier GeoLite2.');
        }

        if (!@rename($source, $target)) {
            if (is_file($backup)) {
                @rename($backup, $target);
            }

            throw new RuntimeException('Impossible de remplacer le fichier GeoLite2.');
        }

        @unlink($backup);
        @chmod($target, 0640);
    }

    private function ensureDirectory(): void
    {
        $directory = $this->directory();

        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Impossible de créer le dossier var/geoip.');
        }

        if (!is_writable($directory)) {
            throw new RuntimeException('Le dossier var/geoip n’est pas accessible en écriture.');
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($directory);
    }

    /** @return array<string, mixed> */
    private function readState(): array
    {
        $path = $this->statePath();
        if (!is_file($path)) {
            return [];
        }

        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $state = json_decode($raw, true);

        return is_array($state) ? $state : [];
    }

    /** @param array<string, mixed> $values */
    private function writeState(array $values): void
    {
        $this->ensureDirectory();

        $state = array_replace($this->readState(), $values);
        $json = json_encode(
            $state,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ) . "\n";

        $path = $this->statePath();
        $temporary = $path . '.tmp-' . bin2hex(random_bytes(4));

        if (file_put_contents($temporary, $json, LOCK_EX) === false || !@rename($temporary, $path)) {
            @unlink($temporary);
            throw new RuntimeException('Impossible d’enregistrer l’état de la mise à jour GeoLite2.');
        }
    }

    private function archiveRelativePath(string $pathname, string $archive): string
    {
        $prefix = 'phar://' . $archive . '/';
        if (str_starts_with($pathname, $prefix)) {
            return substr($pathname, strlen($prefix));
        }

        $marker = '.tar.gz/';
        $position = strpos($pathname, $marker);
        if ($position === false) {
            throw new RuntimeException('Entrée d’archive GeoLite2 illisible.');
        }

        return substr($pathname, $position + strlen($marker));
    }

    private function assertSafeRelativePath(string $relative): void
    {
        $relative = str_replace('\\', '/', $relative);

        if ($relative === '' || str_starts_with($relative, '/') || str_contains($relative, "\0")) {
            throw new RuntimeException('L’archive GeoLite2 contient un chemin absolu ou vide.');
        }

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('L’archive GeoLite2 contient une remontée de dossier.');
            }
        }
    }

    private function safeError(Throwable $exception): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $exception->getMessage()) ?? '');

        return mb_substr($message !== '' ? $message : 'Erreur inconnue.', 0, 300);
    }
}
