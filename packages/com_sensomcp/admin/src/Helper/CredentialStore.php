<?php
/**
 * @copyright (C) 2026 Sensomedia. All rights reserved.
 * @license   GNU General Public License version 2 or later
 */

namespace Sensomedia\Component\Sensomcp\Administrator\Helper;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

\defined('_JEXEC') or die;

/**
 * Coffre à identifiants des connexions externes (clé de compte de service Google…).
 *
 * - Le secret est chiffré avec `sodium_crypto_secretbox`, sous une clé dérivée du `$secret` de
 *   configuration.php : une base ou une sauvegarde de base volée seule ne suffit pas à le lire.
 *   Si `$secret` change, le secret devient illisible (get() renvoie null, status() le signale).
 * - Les métadonnées (`meta`) ne sont PAS secrètes (e-mail du compte, propriétés autorisées…) :
 *   elles s'affichent dans l'écran Réglages et peuvent être modifiées sans ressaisir le secret.
 * - Aucune méthode ne renvoie le secret vers l'interface : get() est réservé au code serveur
 *   (appels sortants vers l'API tierce).
 *
 * @since 1.8.0
 */
final class CredentialStore
{
    private const TABLE   = '#__sensomcp_credentials';
    private const CONTEXT = 'sensomcp-credentials-v1';

    /**
     * Enregistre (ou remplace) le secret et les métadonnées d'un fournisseur.
     *
     * @param array<string,mixed> $meta métadonnées NON secrètes
     */
    public static function put(string $provider, string $plaintext, array $meta, int $userId): void
    {
        $provider = self::checkProvider($provider);
        $db       = self::db();
        $now      = Factory::getDate()->toSql();
        $cipher   = self::encrypt($plaintext);
        $metaJson = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';

        sodium_memzero($plaintext);

        if (self::exists($provider)) {
            $q = $db->getQuery(true)
                ->update($db->quoteName(self::TABLE))
                ->set($db->quoteName('ciphertext') . ' = :c')
                ->set($db->quoteName('meta') . ' = :m')
                ->set($db->quoteName('created_by') . ' = :u')
                ->set($db->quoteName('modified') . ' = :d')
                ->where($db->quoteName('provider') . ' = :p')
                ->bind(':c', $cipher)
                ->bind(':m', $metaJson)
                ->bind(':u', $userId, ParameterType::INTEGER)
                ->bind(':d', $now)
                ->bind(':p', $provider);
        } else {
            $q = $db->getQuery(true)
                ->insert($db->quoteName(self::TABLE))
                ->columns($db->quoteName(['provider', 'ciphertext', 'meta', 'created_by', 'created']))
                ->values(':p, :c, :m, :u, :d')
                ->bind(':p', $provider)
                ->bind(':c', $cipher)
                ->bind(':m', $metaJson)
                ->bind(':u', $userId, ParameterType::INTEGER)
                ->bind(':d', $now);
        }

        $db->setQuery($q)->execute();
    }

    /** Secret en clair, ou null (absent ou illisible : `$secret` du site modifié). Code serveur uniquement. */
    public static function get(string $provider): ?string
    {
        $row = self::row($provider);

        return $row === null ? null : self::decrypt((string) $row['ciphertext']);
    }

    /**
     * Métadonnées non secrètes, ou null si aucun identifiant.
     *
     * @return array<string,mixed>|null
     */
    public static function meta(string $provider): ?array
    {
        $row = self::row($provider);

        if ($row === null) {
            return null;
        }

        $meta = json_decode((string) ($row['meta'] ?? ''), true);

        return \is_array($meta) ? $meta : [];
    }

    /**
     * Remplace les métadonnées sans toucher au secret.
     *
     * @param array<string,mixed> $meta
     */
    public static function setMeta(string $provider, array $meta): void
    {
        $provider = self::checkProvider($provider);
        $db       = self::db();
        $metaJson = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
        $now      = Factory::getDate()->toSql();

        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName(self::TABLE))
                ->set($db->quoteName('meta') . ' = :m')
                ->set($db->quoteName('modified') . ' = :d')
                ->where($db->quoteName('provider') . ' = :p')
                ->bind(':m', $metaJson)
                ->bind(':d', $now)
                ->bind(':p', $provider)
        )->execute();
    }

    public static function delete(string $provider): void
    {
        $provider = self::checkProvider($provider);
        $db       = self::db();

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName(self::TABLE))
                ->where($db->quoteName('provider') . ' = :p')
                ->bind(':p', $provider)
        )->execute();
    }

    public static function exists(string $provider): bool
    {
        return self::row($provider) !== null;
    }

    /**
     * État pour l'écran Réglages (jamais le secret).
     *
     * @return array{configured:bool, readable:bool, created_by:int, created:string, modified:string}
     */
    public static function status(string $provider): array
    {
        $row = self::row($provider);

        if ($row === null) {
            return ['configured' => false, 'readable' => false, 'created_by' => 0, 'created' => '', 'modified' => ''];
        }

        $plain    = self::decrypt((string) $row['ciphertext']);
        $readable = $plain !== null;

        if ($plain !== null) {
            sodium_memzero($plain);
        }

        return [
            'configured' => true,
            'readable'   => $readable,
            'created_by' => (int) $row['created_by'],
            'created'    => (string) $row['created'],
            'modified'   => (string) ($row['modified'] ?? ''),
        ];
    }

    // ---------------------------------------------------------------------

    /** @return array<string,mixed>|null */
    private static function row(string $provider): ?array
    {
        $provider = self::checkProvider($provider);
        $db       = self::db();

        try {
            $row = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['ciphertext', 'meta', 'created_by', 'created', 'modified']))
                    ->from($db->quoteName(self::TABLE))
                    ->where($db->quoteName('provider') . ' = :p')
                    ->bind(':p', $provider)
            )->loadAssoc();
        } catch (\Throwable) {
            // Table absente (mise à jour du schéma non appliquée) : traité comme « non configuré ».
            return null;
        }

        return \is_array($row) ? $row : null;
    }

    private static function encrypt(string $plaintext): string
    {
        $key   = self::key();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box   = sodium_crypto_secretbox($plaintext, $nonce, $key);

        sodium_memzero($key);

        return base64_encode($nonce . $box);
    }

    private static function decrypt(string $stored): ?string
    {
        $raw = base64_decode($stored, true);

        if ($raw === false || \strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }

        $key   = self::key();
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $key
        );

        sodium_memzero($key);

        return $plain === false ? null : $plain;
    }

    private static function key(): string
    {
        $secret = (string) Factory::getApplication()->get('secret', '');

        if ($secret === '') {
            throw new \RuntimeException('Site secret ($secret in configuration.php) is empty: cannot protect credentials.');
        }

        return sodium_crypto_generichash(self::CONTEXT . $secret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    private static function checkProvider(string $provider): string
    {
        if (!preg_match('/^[a-z0-9_]{2,50}$/', $provider)) {
            throw new \InvalidArgumentException('Invalid credential provider id.');
        }

        return $provider;
    }

    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
